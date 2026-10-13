<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesArchive;
use App\Models\Attendance;
use App\Models\Evaluation;
use App\Models\Exam;
use App\Models\TrainingSession;
use App\Services\NotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class TrainingSessionController extends Controller
{
    use HandlesArchive;

    protected string $archiveModel = TrainingSession::class;

    public function index(Request $request)
    {
        // Sessions under an archived training go with it.
        $listQuery = TrainingSession::query()->whereHas('training');
        $listQuery = $this->applyArchivedFilter($listQuery, $request);

        // A Trainer only ever sees the sessions of their own trainings.
        if ($this->isTrainer($request)) {
            $listQuery->whereHas('training', fn (Builder $q) => $q->where('trainer_id', $request->user()->id));
        }

        if ($request->filled('training_id')) {
            $listQuery->where('training_id', $request->input('training_id'));
        }

        if ($request->filled('status')) {
            $listQuery->where('status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $search = '%'.strtolower(trim((string) $request->input('search'))).'%';
            // Searching by attendee name would tell an employee which sessions a colleague attended.
            $byAttendee = $this->isAdmin($request);
            $listQuery->where(function (Builder $q) use ($search, $byAttendee) {
                $q->whereHas('training', fn (Builder $training) => $training->whereRaw('LOWER(title) LIKE ?', [$search]))
                    ->when($byAttendee, fn (Builder $q) => $q->orWhereHas('attendances.employee.user', fn (Builder $employee) => $employee->whereRaw('LOWER(name) LIKE ?', [$search])));
            });
        }

        $summary = $this->summary($listQuery);

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $sessions = $listQuery->with(['training', 'attendances' => $this->attendanceRows($request), 'attendances.employee', 'evaluations' => $this->ownRows($request)])->orderBy('start_time')->paginate($perPage);

        return response()->json([
            ...$sessions->toArray(),
            'summary' => $summary,
        ]);
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'training_id' => 'required|exists:trainings,id',
            'start_time' => 'required|date',
            'end_time' => 'required|date|after_or_equal:start_time',
            'capacity' => 'nullable|integer|min:0',
            'status' => 'nullable|string|in:scheduled,ongoing,completed,cancelled',
        ]);

        $validated['status'] = $validated['status'] ?? 'scheduled';
        // An empty capacity field arrives as null; the column means "no limit" as 0.
        $validated['capacity'] ??= 0;

        $session = TrainingSession::create($validated);

        return response()->json($session->load('training'), 201);
    }

    public function show(Request $request, TrainingSession $trainingSession)
    {
        abort_if($this->isTrainer($request) && (int) $trainingSession->training?->trainer_id !== (int) $request->user()->id, 404);

        return response()->json($trainingSession->load([
            'training',
            'attendances' => $this->attendanceRows($request),
            'attendances.employee',
            'evaluations' => $this->ownRows($request),
            'evaluations.employee',
        ]));
    }

    public function update(Request $request, TrainingSession $trainingSession)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'training_id' => 'sometimes|exists:trainings,id',
            'start_time' => 'sometimes|date',
            'end_time' => 'sometimes|date|after_or_equal:start_time',
            'capacity' => 'nullable|integer|min:0',
            'status' => 'nullable|string|in:scheduled,ongoing,completed,cancelled',
        ]);

        if (array_key_exists('capacity', $validated)) {
            $validated['capacity'] ??= 0;
        }

        $trainingSession->update($validated);

        return response()->json($trainingSession->load(['training', 'attendances.employee']));
    }

    public function getAttendees(Request $request, TrainingSession $trainingSession)
    {
        abort_if($this->isTrainer($request) && (int) $trainingSession->training?->trainer_id !== (int) $request->user()->id, 404);

        $attendees = $trainingSession->attendances()->tap($this->attendanceRows($request))->with('employee')->get();
        $examStatus = $trainingSession->training ? Exam::examStatusMap($trainingSession->training, $attendees->pluck('employee_id')) : [];

        return response()->json($attendees->map(
            fn (Attendance $row) => $row->setAttribute('exam_status', $examStatus[$row->employee_id] ?? null)
        ));
    }

    public function markAttendance(Request $request, TrainingSession $trainingSession)
    {
        $this->requireAdminOrAssignedTrainer($request, $trainingSession->training?->trainer_id);

        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'status' => 'required|string|in:present,absent,late,excused',
            'check_in' => 'nullable|date',
            'notes' => 'nullable|string',
        ]);

        $attendance = Attendance::updateOrCreate(
            [
                'training_session_id' => $trainingSession->id,
                'employee_id' => $validated['employee_id'],
            ],
            $validated
        );

        // A certificate cannot outlive the attendance it was granted for.
        if ($attendance->certificate_granted_at && ! in_array($attendance->status, Attendance::ATTENDED, true)) {
            $attendance->certificate_granted_at = null;
            $attendance->certificate_granted_by = null;
            $attendance->save();
        }
        $attendance->load('employee');

        if ($attendance->wasRecentlyCreated && $attendance->employee?->user) {
            app(NotificationService::class)->forEmployee(
                $attendance->employee,
                'training_attendance_marked',
                'Training attendance recorded',
                "You have been marked as {$attendance->status} for a training session.",
                ['attendance_id' => $attendance->id, 'training_session_id' => $attendance->training_session_id]
            );
        }

        return response()->json($attendance, 201);
    }

    public function submitEvaluation(Request $request, TrainingSession $trainingSession)
    {
        // An employee evaluates as themselves, whatever employee id the request names.
        if (! $this->isAdmin($request)) {
            $request->merge(['employee_id' => $this->ownEmployeeId($request)]);
        }

        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'rating' => 'required|integer|min:1|max:5',
            'comments' => 'nullable|string',
            'evaluated_at' => 'nullable|date',
        ]);

        $validated['training_session_id'] = $trainingSession->id;
        // The column is required; the form does not have to send it.
        $validated['evaluated_at'] ??= now();

        $evaluation = Evaluation::create($validated);

        return response()->json($evaluation->load(['employee']), 201);
    }

    /**
     * Admin's decision to certify an employee who attended a session that has ended.
     */
    public function grantCertificate(Request $request, Attendance $attendance)
    {
        $this->requireManagerOrHigher($request);
        $attendance->load(['employee', 'session.training']);
        abort_unless(
            $attendance->isEligibleForCertificate(),
            422,
            'A certificate can be granted once the session has ended, to employees who attended it.'
        );

        // A published exam on the training must also be passed (Phase 4).
        $training = $attendance->session?->training;
        if ($training && $attendance->employee && ($blocker = Exam::publishedExamBlocker($attendance->employee, $training))) {
            abort(422, $blocker);
        }

        // Granting twice keeps the original date and does not notify again.
        if (! $attendance->certificate_granted_at) {
            $attendance->certificate_granted_at = now();
            $attendance->certificate_granted_by = $request->user()->id;
            $attendance->save();

            app(NotificationService::class)->forEmployee(
                $attendance->employee,
                'certificate_earned',
                'Certificate earned',
                'You were granted a certificate for '.($attendance->session->training?->title ?? 'a training').'.',
                ['attendance_id' => $attendance->id, 'training_session_id' => $attendance->training_session_id]
            );
        }

        return response()->json($attendance->only(['id', 'employee_id', 'status', 'certificate_granted_at']));
    }

    public function revokeCertificate(Request $request, Attendance $attendance)
    {
        $this->requireManagerOrHigher($request);

        $attendance->certificate_granted_at = null;
        $attendance->certificate_granted_by = null;
        $attendance->save();

        return response()->json($attendance->only(['id', 'employee_id', 'status', 'certificate_granted_at']));
    }

    /**
     * Training certificates the caller has been granted, newest first.
     */
    public function myCertificates(Request $request)
    {
        $certificates = Attendance::where('employee_id', (int) $request->user()->employee?->id)
            ->whereNotNull('certificate_granted_at')
            ->with('session.training')
            ->get()
            ->sortByDesc(fn (Attendance $attendance) => $attendance->session->end_time)
            ->map(fn (Attendance $attendance) => [
                'attendance_id' => $attendance->id,
                'certificate_number' => $this->certificateNumber($attendance),
                'training_title' => $attendance->session->training?->title,
                'completed_at' => $attendance->session->end_time,
            ])
            ->values();

        return response()->json($certificates);
    }

    /**
     * The certificate for attending a completed training session.
     */
    public function certificate(Request $request, Attendance $attendance)
    {
        $user = $request->user();
        abort_unless(
            $user->hasAnyRole(['Admin']) || (int) $user->employee?->id === (int) $attendance->employee_id,
            403,
            'You can only access your own certificates.'
        );

        $attendance->load(['employee.user', 'session.training']);
        abort_unless($attendance->certificate_granted_at, 404, 'No certificate has been granted for this training yet.');

        $session = $attendance->session;
        $minutes = (int) $session->start_time->diffInMinutes($session->end_time);

        return response()->json([
            'certificate_number' => $this->certificateNumber($attendance),
            'employee_name' => $attendance->employee?->user?->name,
            'course_title' => $session->training?->title,
            'trainer' => $session->training?->trainer,
            'location' => $session->training?->location,
            // Self-paced sessions span weeks; a duration only means something within a day.
            'duration_minutes' => $minutes <= 1440 ? $minutes : null,
            'completed_at' => $session->end_time,
        ]);
    }

    // ponytail: as with course certificates, the attendance record carries the grant and the
    // number is derived from it. Add a certificates table when they need expiry or a history.
    private function certificateNumber(Attendance $attendance): string
    {
        return sprintf('AN-T-%s-%06d', $attendance->session->end_time->format('Y'), $attendance->id);
    }

    private function summary(Builder $query): array
    {
        $statusCounts = (clone $query)
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $sessionIds = (clone $query)->select('id');

        return [
            'total' => (int) $statusCounts->sum(),
            'scheduled' => (int) ($statusCounts['scheduled'] ?? 0),
            'ongoing' => (int) ($statusCounts['ongoing'] ?? 0),
            'completed' => (int) ($statusCounts['completed'] ?? 0),
            'cancelled' => (int) ($statusCounts['cancelled'] ?? 0),
            'attendees' => (int) Attendance::whereIn('training_session_id', $sessionIds)->count(),
        ];
    }
}
