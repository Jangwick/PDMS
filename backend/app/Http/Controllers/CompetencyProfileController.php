<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesArchive;
use App\Models\CompetencyLevelCriteria;
use App\Models\Employee;
use App\Models\EmployeeCompetency;
use App\Services\NotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CompetencyProfileController extends Controller
{
    use HandlesArchive;

    protected string $archiveModel = EmployeeCompetency::class;

    public function index(Request $request)
    {
        $user = $request->user();
        $listQuery = EmployeeCompetency::query()
            ->whereHas('employee')
            ->whereHas('competency');

        if (! $user->hasAnyRole(['Admin'])) {
            $employeeId = $user->employee?->id;
            if ($employeeId) {
                $listQuery->where('employee_id', $employeeId);
            }
        }

        if ($request->filled('employee_id')) {
            $listQuery->where('employee_id', $request->input('employee_id'));
        }

        if ($request->filled('competency_id')) {
            $listQuery->where('competency_id', $request->input('competency_id'));
        }

        if ($request->filled('proficiency_level')) {
            $listQuery->where('proficiency_level', $request->input('proficiency_level'));
        }

        if ($request->filled('search')) {
            $search = '%'.strtolower(trim((string) $request->input('search'))).'%';
            $listQuery->where(function (Builder $q) use ($search) {
                $q->whereHas('employee.user', fn (Builder $employee) => $employee->whereRaw('LOWER(name) LIKE ?', [$search]))
                    ->orWhereHas('competency', fn (Builder $competency) => $competency->whereRaw('LOWER(name) LIKE ?', [$search]))
                    ->orWhereHas('competency.category', fn (Builder $category) => $category->whereRaw('LOWER(name) LIKE ?', [$search]));
            });
        }

        $summary = $this->summary($listQuery);

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $profiles = $this->applyArchivedFilter($listQuery, $request)
            ->with(['employee.user', 'competency.category', 'assessor'])
            ->latest('assessed_at')
            ->paginate($perPage);

        return response()->json([
            ...$profiles->toArray(),
            'summary' => $summary,
        ]);
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'competency_id' => 'required|exists:competencies,id',
            'proficiency_level' => 'required|integer|min:1|max:5',
            'assessed_at' => 'nullable|date',
            'notes' => 'required|string|min:10',
            'suggested_level' => 'nullable|integer|min:1|max:5',
        ]);

        $validated['assessed_by'] = Auth::id();
        $validated['criteria_version'] = $this->criteriaVersion((int) $validated['competency_id'], (int) $validated['proficiency_level']);

        $competency = EmployeeCompetency::create($validated);

        return response()->json($competency->load(['employee.user', 'competency.category', 'assessor']), 201);
    }

    public function show(Request $request, EmployeeCompetency $competencyProfile)
    {
        $this->requireAdminOrOwner($request, $competencyProfile->employee_id);

        return response()->json($competencyProfile->load(['employee.user', 'competency.category', 'assessor']));
    }

    public function update(Request $request, EmployeeCompetency $competencyProfile)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'proficiency_level' => 'sometimes|integer|min:1|max:5',
            'assessed_at' => 'nullable|date',
            'notes' => 'sometimes|string|min:10',
            'suggested_level' => 'nullable|integer|min:1|max:5',
        ]);

        if (! empty($validated)) {
            $validated['assessed_by'] = Auth::id();
        }

        // A certificate vouches for one assessed level, so a new level needs a new decision.
        if (isset($validated['proficiency_level']) && (int) $validated['proficiency_level'] !== $competencyProfile->proficiency_level) {
            $competencyProfile->certified_at = null;
            $competencyProfile->certified_by = null;
            $validated['criteria_version'] = $this->criteriaVersion($competencyProfile->competency_id, (int) $validated['proficiency_level']);
        }

        $competencyProfile->update($validated);

        return response()->json($competencyProfile->load(['employee.user', 'competency.category', 'assessor']));
    }

    /**
     * Admin's decision to certify an assessment that is at a certifiable level.
     */
    public function grantCertificate(Request $request, EmployeeCompetency $competencyProfile)
    {
        $this->requireManagerOrHigher($request);
        abort_if(
            $competencyProfile->proficiency_level < EmployeeCompetency::CERTIFIABLE_LEVEL,
            422,
            'A certificate of competency needs an assessed level of '.EmployeeCompetency::CERTIFIABLE_LEVEL.' or higher.'
        );

        // Granting twice keeps the original date and does not notify again.
        if (! $competencyProfile->certified_at) {
            $competencyProfile->certified_at = now();
            $competencyProfile->certified_by = Auth::id();
            $competencyProfile->save();

            $competencyProfile->load(['employee', 'competency']);
            app(NotificationService::class)->forEmployee(
                $competencyProfile->employee,
                'certificate_earned',
                'Certificate earned',
                'You were granted a certificate of competency in '.($competencyProfile->competency?->name ?? 'a competency').'.',
                ['competency_profile_id' => $competencyProfile->id]
            );
        }

        return response()->json($competencyProfile->load(['employee.user', 'competency.category', 'assessor']));
    }

    public function revokeCertificate(Request $request, EmployeeCompetency $competencyProfile)
    {
        $this->requireManagerOrHigher($request);

        $competencyProfile->certified_at = null;
        $competencyProfile->certified_by = null;
        $competencyProfile->save();

        return response()->json($competencyProfile->load(['employee.user', 'competency.category', 'assessor']));
    }

    /**
     * The certificate of competency, for the certified employee or an Admin.
     */
    public function certificate(Request $request, EmployeeCompetency $competencyProfile)
    {
        $user = $request->user();
        abort_unless(
            $user->hasAnyRole(['Admin']) || (int) $user->employee?->id === (int) $competencyProfile->employee_id,
            403,
            'You can only access your own certificates.'
        );
        abort_unless($competencyProfile->certified_at, 404, 'No certificate has been granted for this assessment.');

        $competencyProfile->load(['employee.user', 'competency.category', 'certifier']);

        $levelCriteria = $this->levelCriteria($competencyProfile->competency_id, $competencyProfile->proficiency_level);

        return response()->json([
            'certificate_number' => sprintf('AN-C-%s-%06d', $competencyProfile->certified_at->format('Y'), $competencyProfile->id),
            'employee_name' => $competencyProfile->employee?->user?->name,
            'course_title' => $competencyProfile->competency?->name,
            'course_category' => $competencyProfile->competency?->category?->name,
            'proficiency_level' => $competencyProfile->proficiency_level,
            'level_criteria' => $levelCriteria?->only(['level', 'label', 'criteria']),
            'certified_by' => $competencyProfile->certifier?->name,
            'completed_at' => $competencyProfile->certified_at,
        ]);
    }

    public function forEmployee(Request $request, Employee $employee)
    {
        $this->requireAdminOrOwner($request, $employee->id);

        $competencies = $this->applyArchivedFilter(
            EmployeeCompetency::where('employee_id', $employee->id)->whereHas('competency'),
            $request
        )->with(['competency.category', 'assessor'])->paginate(20);

        return response()->json($competencies);
    }

    /**
     * The criteria row for one level of a competency — what the assessor was shown.
     */
    private function levelCriteria(int $competencyId, int $level): ?CompetencyLevelCriteria
    {
        return CompetencyLevelCriteria::where('competency_id', $competencyId)->where('level', $level)->first();
    }

    /**
     * Fingerprint of the criteria text shown at assessment time, so editing it
     * later does not rewrite what the assessment meant.
     */
    private function criteriaVersion(int $competencyId, int $level): string
    {
        return hash('sha256', $competencyId.':'.$level.':'.($this->levelCriteria($competencyId, $level)?->criteria ?? ''));
    }

    private function summary(Builder $query): array
    {
        $counts = (clone $query)
            ->selectRaw('proficiency_level, count(*) as aggregate')
            ->groupBy('proficiency_level')
            ->pluck('aggregate', 'proficiency_level');

        return [
            'total' => (int) $counts->sum(),
            'level_1' => (int) ($counts[1] ?? 0),
            'level_2' => (int) ($counts[2] ?? 0),
            'level_3' => (int) ($counts[3] ?? 0),
            'level_4' => (int) ($counts[4] ?? 0),
            'level_5' => (int) ($counts[5] ?? 0),
            'average' => round((float) (clone $query)->avg('proficiency_level'), 2),
        ];
    }
}
