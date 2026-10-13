<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesArchive;
use App\Models\Course;
use App\Models\ExamAttempt;
use App\Models\TrainerProfile;
use App\Models\Training;
use App\Models\TrainingSession;
use App\Models\User;
use App\Support\PasswordPolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Phase 4 trainer accounts. `{trainer}` binds to TrainerProfile — a
 * "trainer" in the UI is a user account plus its trainer profile.
 * Admins manage the accounts; the /me/* endpoints are the signed-in
 * trainer's own schedule and dashboard.
 */
class TrainerController extends Controller
{
    use HandlesArchive;

    protected string $archiveModel = TrainerProfile::class;

    public function index(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $query = TrainerProfile::with('user.roles', 'employee');

        if ($request->filled('search')) {
            $search = '%'.strtolower(trim((string) $request->input('search'))).'%';
            $query->whereHas('user', function (Builder $q) use ($search) {
                $q->whereRaw('LOWER(name) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$search]);
            });
        }

        $query = $this->applyArchivedFilter($query, $request);

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);

        return response()->json($query->latest()->paginate($perPage));
    }

    // Creates the user account (temporary password) plus the profile in one call.
    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $rules = [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email',
            'employee_id' => 'nullable|exists:employees,id',
            'is_external' => 'nullable|boolean',
            'specializations' => 'nullable|array',
            'specializations.*' => 'string|max:255',
            'certifications' => 'nullable|array',
            'certifications.*' => 'string|max:255',
            'bio' => 'nullable|string',
            'availability_notes' => 'nullable|string',
            'years_experience' => 'nullable|integer|min:0|max:70',
        ];
        if ($request->filled('password')) {
            $rules['password'] = PasswordPolicy::rule([
                'name' => (string) $request->input('name'),
                'email' => (string) $request->input('email'),
            ]);
        }
        $validated = $request->validate($rules);

        // No password given: a temporary one is generated, answered here once
        // and never stored as text; the user sets their own at first sign-in.
        $temporary = $request->filled('password') ? null : Str::password(16);

        [$user, $profile] = DB::transaction(function () use ($validated, $temporary) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $temporary ?? $validated['password'],
                'must_change_password' => $temporary !== null,
            ]);
            $user->assignRole('Trainer');

            $profile = TrainerProfile::create([
                'user_id' => $user->id,
                'is_external' => $validated['is_external'] ?? false,
                ...Arr::only($validated, [
                    'employee_id',
                    'specializations',
                    'certifications',
                    'bio',
                    'availability_notes',
                    'years_experience',
                ]),
            ]);

            return [$user, $profile];
        });

        $body = [
            'user' => $user->load('roles'),
            'trainer_profile' => $profile,
        ];
        if ($temporary !== null) {
            $body['temporary_password'] = $temporary;
        }

        return response()->json($body, 201);
    }

    public function show(Request $request, TrainerProfile $trainer)
    {
        $this->requireManagerOrHigher($request);

        return response()->json([
            ...$trainer->load(['user.roles', 'employee'])->toArray(),
            'trainings' => Training::where('trainer_id', $trainer->user_id)->get(['id', 'title']),
            'courses' => Course::where('trainer_id', $trainer->user_id)->get(['id', 'title']),
        ]);
    }

    public function update(Request $request, TrainerProfile $trainer)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'employee_id' => 'nullable|exists:employees,id',
            'is_external' => 'sometimes|boolean',
            'specializations' => 'nullable|array',
            'specializations.*' => 'string|max:255',
            'certifications' => 'nullable|array',
            'certifications.*' => 'string|max:255',
            'bio' => 'nullable|string',
            'availability_notes' => 'nullable|string',
            'years_experience' => 'nullable|integer|min:0|max:70',
        ]);

        DB::transaction(function () use ($validated, $trainer) {
            if (isset($validated['name'])) {
                $trainer->user->update(['name' => $validated['name']]);
            }

            $trainer->update(Arr::only($validated, [
                'employee_id',
                'is_external',
                'specializations',
                'certifications',
                'bio',
                'availability_notes',
                'years_experience',
            ]));
        });

        return response()->json($trainer->fresh()->load(['user.roles', 'employee']));
    }

    // The signed-in trainer's sessions, by date; ?format=csv exports.
    public function mySchedule(Request $request)
    {
        $user = $request->user();
        abort_unless($user->hasRole('Trainer'), 403, 'This action requires a trainer role.');

        $entries = $this->scheduleEntries($user);

        if ($request->query('format') === 'csv') {
            return $this->scheduleCsv($entries);
        }

        return response()->json($entries);
    }

    public function myDashboard(Request $request)
    {
        $user = $request->user();
        abort_unless($user->hasRole('Trainer'), 403, 'This action requires a trainer role.');

        $tz = config('app.business_timezone');
        $today = Carbon::now($tz);
        $todayRange = [$today->copy()->startOfDay()->utc(), $today->copy()->endOfDay()->utc()];
        $weekRange = [$today->copy()->startOfWeek()->utc(), $today->copy()->endOfWeek()->utc()];

        $sessions = fn () => TrainingSession::whereHas('training', fn (Builder $q) => $q->where('trainer_id', $user->id))
            ->with('training:id,title,location')
            ->orderBy('start_time');

        $row = fn (TrainingSession $session) => [
            'id' => $session->id,
            'title' => $session->training->title,
            'location' => $session->training->location,
            'start' => $session->start_time,
            'end' => $session->end_time,
            'status' => $session->status,
        ];

        // Attempts on exams of this trainer's trainings and courses.
        $ownExams = fn (Builder $q) => $q->whereMorphRelation(
            'examinable', [Training::class, Course::class], 'trainer_id', $user->id
        );

        $traineesToGrade = ExamAttempt::where('status', 'submitted')->whereHas('exam', $ownExams)->count();

        $passRates = ExamAttempt::where('status', 'graded')
            ->whereHas('exam', $ownExams)
            ->with('exam.examinable')
            ->get(['id', 'exam_id', 'passed'])
            ->groupBy(fn (ExamAttempt $attempt) => $attempt->exam->examinable_type.'#'.$attempt->exam->examinable_id)
            ->map(function ($attempts) {
                $graded = $attempts->count();
                $passed = $attempts->where('passed', true)->count();

                return [
                    'title' => $attempts->first()->exam->examinable?->title,
                    'graded' => $graded,
                    'passed' => $passed,
                    'rate' => $graded ? round($passed / $graded * 100, 1) : 0,
                ];
            })
            ->values();

        return response()->json([
            'today_sessions' => $sessions()->whereBetween('start_time', $todayRange)->get()->map($row)->values(),
            'week_sessions' => $sessions()->whereBetween('start_time', $weekRange)->get()->map($row)->values(),
            'trainees_to_grade' => $traineesToGrade,
            'pass_rates' => $passRates,
        ]);
    }

    /**
     * One row per training session of this trainer, plus one date-range row per
     * scheduled course (its daily sessions live between start_date and end_date
     * in the office time zone). Sorted by start.
     */
    private function scheduleEntries(User $user): Collection
    {
        $tz = config('app.business_timezone');

        $entries = TrainingSession::whereHas('training', fn (Builder $q) => $q->where('trainer_id', $user->id))
            ->with('training:id,title,location')
            ->orderBy('start_time')
            ->get()
            ->map(fn (TrainingSession $session) => [
                'type' => 'training',
                'title' => $session->training->title,
                'location' => $session->training->location,
                'start' => $session->start_time,
                'end' => $session->end_time,
            ]);

        Course::where('trainer_id', $user->id)
            ->whereNotNull('start_date')
            ->whereNotNull('end_date')
            ->get(['id', 'title', 'start_date', 'end_date', 'session_start_time', 'session_end_time'])
            ->each(function (Course $course) use ($entries, $tz) {
                $entries->push([
                    'type' => 'course',
                    'title' => $course->title,
                    'location' => null,
                    'start' => Carbon::parse($course->start_date->format('Y-m-d').' '.($course->session_start_time ?? '00:00'), $tz),
                    'end' => Carbon::parse($course->end_date->format('Y-m-d').' '.($course->session_end_time ?? '23:59'), $tz),
                ]);
            });

        return $entries->sortBy('start')->values();
    }

    private function scheduleCsv(Collection $entries)
    {
        return response()->streamDownload(function () use ($entries) {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['Date', 'Training/Course', 'Title', 'Location', 'Start', 'End']);

            foreach ($entries as $entry) {
                $start = $entry['start']->setTimezone(config('app.business_timezone'));
                $end = $entry['end']->setTimezone(config('app.business_timezone'));
                // A multi-day course shows its range in the Date column.
                $date = $start->format('Y-m-d');
                if ($end->toDateString() !== $start->toDateString()) {
                    $date .= ' - '.$end->format('Y-m-d');
                }

                fputcsv($stream, [
                    $date,
                    ucfirst($entry['type']),
                    $this->csvCell($entry['title']),
                    $this->csvCell($entry['location']),
                    $start->format('H:i'),
                    $end->format('H:i'),
                ]);
            }

            fclose($stream);
        }, 'my-schedule-'.now()->format('Y-m-d').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function csvCell(mixed $value): string
    {
        $cell = (string) ($value ?? '');

        return preg_match('/^[=+\-@\t\r]/', $cell) ? "'".$cell : $cell;
    }
}
