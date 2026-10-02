<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Kpi;
use App\Models\KpiMeasurement;
use App\Services\KpiAdvisor;
use App\Services\KpiCalculator;
use App\Services\KpiForecast;
use App\Services\KpiInsightService;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class KpiController extends Controller
{
    public function index(Request $request)
    {
        $employeeId = $this->visibleEmployeeId($request);
        $visible = $this->visibleMeasurements($employeeId);

        $baseQuery = Kpi::query();
        $listQuery = clone $baseQuery;

        if ($request->filled('search')) {
            $search = '%'.strtolower(trim((string) $request->input('search'))).'%';
            $listQuery->where(function (Builder $query) use ($search) {
                $query->whereRaw('LOWER(name) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$search]);
            });
        }

        if ($request->filled('department_id')) {
            $listQuery->where('department_id', $request->integer('department_id'));
        }

        if ($request->filled('is_active')) {
            $listQuery->where('is_active', $request->boolean('is_active'));
        }

        if ($request->filled('frequency')) {
            $listQuery->where('frequency', $request->input('frequency'));
        }

        $summary = $this->summary($baseQuery, $visible);
        $perPage = min(max((int) $request->input('per_page', 12), 1), 100);
        $kpis = $listQuery
            ->with($employeeId === null ? ['department', 'latestMeasurement.employee.user'] : ['department'])
            ->withCount(['measurements' => $visible])
            ->latest()
            ->paginate($perPage);

        // With no scheduler, the first read in a new period is what starts it.
        $calculator = app(KpiCalculator::class);
        $kpis->each(fn (Kpi $kpi) => $calculator->ensureCurrent($kpi));

        if ($employeeId === null) {
            $this->attachCurrentAverages($kpis->getCollection()->filter->isSourced());
        } else {
            // An employee's "latest" is their own latest, not the newest row of any colleague.
            $own = KpiMeasurement::where('employee_id', $employeeId)
                ->whereIn('kpi_id', $kpis->pluck('id'))
                ->orderBy('measured_at')
                ->orderBy('id')
                ->get()
                ->keyBy('kpi_id');
            $kpis->each(function (Kpi $kpi) use ($own, $calculator) {
                $latest = $own->get($kpi->id);
                // For a sourced KPI only the current period's row is the value; older rows are history.
                $isCurrent = $latest && (! $kpi->isSourced() || $latest->measured_at->equalTo($calculator->periodStart($kpi)));
                $kpi->setRelation('latestMeasurement', $isCurrent ? $latest : null);
            });
        }

        return response()->json([
            ...$kpis->toArray(),
            'summary' => $summary,
            'sources' => collect(Kpi::SOURCES)->map(fn ($source, $key) => ['key' => $key, ...$source])->values(),
        ]);
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'department_id' => 'nullable|exists:departments,id',
            'target_value' => 'required|numeric|min:0',
            'direction' => ['sometimes', Rule::in(Kpi::DIRECTIONS)],
            'unit' => 'nullable|string|max:50',
            'frequency' => 'required|string|in:daily,weekly,monthly,quarterly,yearly',
            'source' => ['sometimes', Rule::in(['manual', ...array_keys(Kpi::SOURCES)])],
        ]);

        $validated['is_active'] = true;
        if (isset(Kpi::SOURCES[$validated['source'] ?? ''])) {
            $validated['unit'] = Kpi::SOURCES[$validated['source']]['unit'];
            // Every automatic source is a share or a level: more is always better.
            $validated['direction'] = 'higher';
        }
        $kpi = Kpi::create($validated);
        app(KpiCalculator::class)->backfill($kpi);

        return response()->json($kpi->load('department'), 201);
    }

    public function show(Request $request, Kpi $kpi)
    {
        $visible = $this->visibleMeasurements($this->visibleEmployeeId($request));
        app(KpiCalculator::class)->ensureCurrent($kpi);

        // ponytail: newest 300 rows only; paginate the history if anyone needs to go further back.
        $kpi->load([
            'department',
            'measurements' => fn ($query) => $visible($query)->with('employee.user')->latest('measured_at')->latest('id')->limit(300),
        ]);

        return response()->json([
            ...$kpi->toArray(),
            'current_period_start' => $kpi->isSourced() ? app(KpiCalculator::class)->periodStart($kpi) : null,
            // Keyed by employee id; an employee with too little history has none.
            'forecasts' => (object) $kpi->measurements
                ->groupBy('employee_id')
                ->map(fn ($history) => KpiForecast::for($kpi, $history))
                ->filter()
                ->all(),
        ]);
    }

    public function update(Request $request, Kpi $kpi)
    {
        $this->requireManagerOrHigher($request);

        // Changing the source would mix two formulas in one measurement history.
        abort_if(
            $request->filled('source') && $request->input('source') !== $kpi->source,
            422,
            'The data source of a KPI cannot be changed. Create a new KPI instead.'
        );
        // The frequency defines the periods of a sourced KPI's history.
        abort_if(
            $kpi->isSourced() && $request->filled('frequency') && $request->input('frequency') !== $kpi->frequency,
            422,
            'The frequency of an automatic KPI cannot be changed. Create a new KPI instead.'
        );

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'department_id' => 'nullable|exists:departments,id',
            'target_value' => 'sometimes|required|numeric|min:0',
            'direction' => ['sometimes', Rule::in(Kpi::DIRECTIONS)],
            'unit' => 'nullable|string|max:50',
            'frequency' => 'sometimes|required|string|in:daily,weekly,monthly,quarterly,yearly',
            'is_active' => 'sometimes|boolean',
        ]);

        if ($kpi->isSourced()) {
            unset($validated['unit'], $validated['direction']);
        }

        $kpi->update($validated);
        if ($kpi->wasChanged(['target_value', 'direction'])) {
            // Stored AI notes judge the value against the old target.
            $kpi->measurements()->whereNotNull('ai_insight')->update(['ai_insight' => null, 'ai_insight_at' => null]);
        }
        app(KpiCalculator::class)->backfill($kpi);

        return response()->json($kpi->load(['department', 'latestMeasurement.employee.user']));
    }

    public function destroy(Request $request, Kpi $kpi)
    {
        $this->requireManagerOrHigher($request);
        $kpi->delete();

        return response()->json(['message' => 'KPI deleted successfully.']);
    }

    public function addMeasurement(Request $request, Kpi $kpi)
    {
        $this->requireManagerOrHigher($request);
        abort_if($kpi->isSourced(), 422, 'This KPI is calculated automatically and cannot be measured by hand.');

        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'measured_value' => 'required|numeric|min:0',
            'measured_at' => 'required|date',
            'notes' => 'nullable|string|max:2000',
        ]);

        $validated['kpi_id'] = $kpi->id;
        $measurement = KpiMeasurement::create($validated);

        return response()->json($measurement->load('employee.user'), 201);
    }

    /**
     * Recalculate a sourced KPI for everyone it applies to. Values normally
     * follow module changes on their own; this is the manual catch-up.
     */
    public function recalculate(Request $request, Kpi $kpi)
    {
        $this->requireManagerOrHigher($request);
        abort_unless($kpi->isSourced(), 422, 'Only automatically calculated KPIs can be recalculated.');

        app(KpiCalculator::class)->backfill($kpi);

        return $this->show($request, $kpi);
    }

    /**
     * The AI note on an employee's current value. Generated on request,
     * stored on the measurement and reused until the value changes.
     */
    public function insight(Request $request, Kpi $kpi, Employee $employee)
    {
        $visibleEmployeeId = $this->visibleEmployeeId($request);
        abort_unless(
            $visibleEmployeeId === null || $visibleEmployeeId === $employee->id,
            403,
            'You can only request AI notes on your own KPIs.'
        );

        $calculator = app(KpiCalculator::class);
        $calculator->ensureCurrent($kpi);

        $measurement = $kpi->measurements()
            ->where('employee_id', $employee->id)
            // A sourced KPI's value is its current-period row; earlier rows are history.
            ->when($kpi->isSourced(), fn ($query) => $query->where('measured_at', $calculator->periodStart($kpi)))
            ->latest('measured_at')
            ->latest('id')
            ->first();
        abort_unless($measurement, 404, 'This employee has no value for this KPI yet.');

        if (! $measurement->ai_insight || $request->boolean('refresh')) {
            $note = app(KpiInsightService::class)->explain($measurement);

            // The call takes seconds: store the note only if it still describes the value it was written for.
            $stored = KpiMeasurement::whereKey($measurement->id)
                ->where('measured_value', $measurement->measured_value)
                ->update(['ai_insight' => $note, 'ai_insight_at' => now()]);
            abort_unless($stored, 409, 'This value changed while the note was being written. Ask again.');
            $measurement->refresh();
        }

        return response()->json([
            'measurement_id' => $measurement->id,
            'insight' => $measurement->ai_insight,
            'generated_at' => $measurement->ai_insight_at,
        ]);
    }

    /**
     * Automatic KPIs the department does not track yet, with targets worked
     * out from its current values. Nothing is created: the Admin accepts a
     * proposal into the normal KPI form.
     */
    public function suggest(Request $request, KpiAdvisor $advisor)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate(['department_id' => 'nullable|exists:departments,id']);

        return response()->json($advisor->suggest(Department::find($validated['department_id'] ?? null)));
    }

    /**
     * A question about the KPIs, answered from their current values. Reads
     * only, and keeps nothing: the conversation lives in the browser.
     */
    public function ask(Request $request, KpiAdvisor $advisor)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'question' => 'required|string|max:500',
            'history' => 'sometimes|array|max:8',
            'history.*.role' => 'required|in:user,assistant',
            'history.*.content' => 'required|string|max:4000',
        ]);

        return response()->json(['answer' => $advisor->ask($validated['question'], $validated['history'] ?? [])]);
    }

    /**
     * Null for an Admin, who sees every employee's measurements; otherwise the
     * caller's own employee id (0, matching nothing, without an employee profile).
     */
    private function visibleEmployeeId(Request $request): ?int
    {
        $user = $request->user();

        return $user->hasAnyRole(['Admin']) ? null : (int) $user->employee?->id;
    }

    private function visibleMeasurements(?int $employeeId): Closure
    {
        return fn ($query) => $query->when($employeeId !== null, fn ($scoped) => $scoped->where('employee_id', $employeeId));
    }

    /**
     * A sourced KPI has one current value per employee, so the newest row is
     * just whoever changed last. Give the list their current-period average.
     */
    private function attachCurrentAverages($kpis): void
    {
        if ($kpis->isEmpty()) {
            return;
        }

        $calculator = app(KpiCalculator::class);
        $recent = KpiMeasurement::whereIn('kpi_id', $kpis->pluck('id'))
            ->where('measured_at', '>=', now()->startOfYear()->subWeek())
            ->get()
            ->groupBy('kpi_id');

        foreach ($kpis as $kpi) {
            $periodStart = $calculator->periodStart($kpi);
            $values = ($recent->get($kpi->id) ?? collect())
                ->filter(fn (KpiMeasurement $measurement) => $measurement->measured_at->equalTo($periodStart))
                ->pluck('measured_value');

            $kpi->setAttribute('current_average', $values->isEmpty() ? null : round($values->avg(), 2));
            $kpi->setAttribute('current_count', $values->count());
        }
    }

    private function summary(Builder $query, Closure $visible): array
    {
        return [
            'total' => (clone $query)->count(),
            'active' => (clone $query)->where('is_active', true)->count(),
            'inactive' => (clone $query)->where('is_active', false)->count(),
            'measured' => (clone $query)->whereHas('measurements', $visible)->count(),
        ];
    }
}
