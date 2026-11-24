<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ValidatesWorkforceRows;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Employee;
use App\Models\EmployeeCompetency;
use App\Models\Enrollment;
use App\Models\Goal;
use App\Models\IntegrationClient;
use App\Models\IntegrationMessage;
use App\Models\JobPosition;
use App\Models\PerformanceReview;
use App\Models\Point;
use App\Models\Recognition;
use App\Models\SuccessionPosition;
use App\Models\SuccessorPool;
use App\Models\Training;
use App\Models\TrainingSession;
use App\Services\PositionFitService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * The two general endpoints every subsystem uses with the shared cluster key
 * (`php artisan pdms:integration-key`), outside auth:sanctum like the HR2 ingest:
 *
 *   POST /integrations/receive  { source, type, records[] }  any type is kept in the
 *        integration_messages inbox; the types in PROCESSED_TYPES are applied at once.
 *   GET  /integrations/send?type=  PDMS data of one type, paginated.
 *
 * The key is shared, so `source` in the body is the only thing that says who sent a batch.
 */
class IntegrationHubController extends Controller
{
    use ValidatesWorkforceRows;

    public const SEND_TYPES = [
        'employees', 'vacancies', 'courses', 'trainings', 'training-sessions',
        'course-completions', 'succession-readiness', 'performance-results', 'recognition-awards',
        'development', 'analytics-summary',
    ];

    public function receive(Request $request)
    {
        $client = $this->client($request, 'integration:receive');

        $request->validate([
            'source' => 'required|string|max:50|alpha_dash',
            'type' => 'required|string|max:100|alpha_dash',
            'records' => 'required|array|min:1|max:500',
        ]);

        $source = strtolower($request->input('source'));
        $type = strtolower($request->input('type'));
        $records = array_values($request->input('records'));

        // Add a type here once PDMS can apply it; until then it waits in the inbox.
        [$status, $accepted, $rejected] = match ($type) {
            'workforce-records' => ['processed', ...$this->ingestWorkforceRecords($records, 'hr2_api')],
            default => ['stored', count($records), []],
        };

        $message = IntegrationMessage::create([
            'integration_client_id' => $client->id,
            'source' => $source,
            'type' => $type,
            'status' => $status,
            'record_count' => count($records),
            'accepted' => $accepted,
            'rejected' => $rejected ?: null,
            'payload' => $records,
            'ip_address' => $request->ip(),
        ]);

        // audit.log only records reads and failed mutations, so log the batch here.
        AuditLog::create([
            'user_id' => null,
            'action' => 'integration_receive',
            'entity_type' => 'integration_messages',
            'entity_id' => $message->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'status' => 'success',
            'method' => 'POST',
            'description' => "Integration receive from {$source} ({$type}): {$accepted} accepted, ".count($rejected)." rejected, {$status}.",
            'metadata' => ['client' => $client->system_code, 'source' => $source, 'type' => $type, 'status' => $status],
        ]);

        return response()->json([
            'message_id' => $message->id,
            'type' => $type,
            'status' => $status,
            'accepted' => $accepted,
            'rejected' => $rejected,
        ]);
    }

    public function send(Request $request)
    {
        $this->client($request, 'integration:send');

        $request->validate([
            'type' => ['required', Rule::in(self::SEND_TYPES)],
            'per_page' => 'nullable|integer|min:1|max:100',
            'cycle_id' => 'nullable|integer',
            'employee_code' => 'required_if:type,development|nullable|string|max:50',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
        ], ['type.in' => 'Unknown type. Use one of: '.implode(', ', self::SEND_TYPES).'.']);

        $type = $request->input('type');

        // One record, not a list.
        if ($type === 'development') {
            return response()->json(['type' => $type, 'data' => $this->development($request->input('employee_code'))]);
        }
        if ($type === 'analytics-summary') {
            return response()->json(['type' => $type, 'data' => $this->analytics($request)]);
        }

        $page = $this->query($type, $request)->paginate($request->integer('per_page', 50));

        return response()->json([
            'type' => $type,
            'data' => collect($page->items())->map(fn ($row) => $this->row($type, $row))->values(),
            'meta' => [
                'page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    private function client(Request $request, string $ability): IntegrationClient
    {
        $client = IntegrationClient::fromBearer($request->bearerToken());
        abort_if($client === null, 401, 'Invalid or inactive integration token.');
        abort_unless($client->hasAbility($ability), 403, "This integration key lacks the {$ability} ability.");

        $client->forceFill(['last_used_at' => now()])->save();

        return $client;
    }

    private function query(string $type, Request $request): Builder
    {
        return (match ($type) {
            'employees' => Employee::with(['user:id,name,email', 'department:id,code', 'jobPosition:id,code,title']),
            'vacancies' => JobPosition::where('vacancies', '>', 0)->with(['department:id,code', 'qualifications.competency', 'qualifications.skill', 'qualifications.training']),
            'courses' => Course::where('is_published', true),
            'trainings' => Training::query(),
            'training-sessions' => TrainingSession::with(['training:id,title,location', 'attendances.employee:id,employee_code']),
            'course-completions' => Enrollment::where('status', 'completed')->with(['employee:id,employee_code', 'course:id,title']),
            'succession-readiness' => SuccessorPool::with(['employee:id,employee_code', 'successionPosition.jobPosition:id,code,title']),
            'performance-results' => PerformanceReview::with(['employee:id,employee_code', 'cycle'])
                ->when($request->filled('cycle_id'), fn ($q) => $q->where('performance_cycle_id', $request->integer('cycle_id'))),
            'recognition-awards' => Recognition::where('status', 'approved')->with(['toEmployee:id,employee_code', 'badge:id,name']),
        })->orderBy('id');
    }

    private function row(string $type, $m): array
    {
        return match ($type) {
            'employees' => [
                'employee_code' => $m->employee_code,
                'name' => $m->user?->name,
                'email' => $m->user?->email,
                'department_code' => $m->department?->code,
                'job_position_code' => $m->jobPosition?->code,
                'job_title' => $m->jobPosition?->title,
                'status' => $m->status,
                'hire_date' => self::date($m->hire_date),
            ],
            'vacancies' => [
                'position_code' => $m->code,
                'title' => $m->title,
                'department_code' => $m->department?->code,
                'level' => $m->level,
                'headcount' => $m->headcount,
                'vacancies' => $m->vacancies,
                'vacant_since' => self::date($m->vacant_since),
                'education_requirement' => $m->education_requirement,
                'experience_years_required' => $m->experience_years_required,
                'qualifications' => $m->qualifications->map(fn ($q) => [
                    'type' => $q->type, 'name' => $q->label, 'min_level' => $q->min_level, 'is_required' => (bool) $q->is_required,
                ])->values(),
                'qualified_employees' => $this->internalCandidates($m),
            ],
            'courses' => [
                'id' => $m->id,
                'title' => $m->title,
                'category' => $m->category,
                'start_date' => self::date($m->start_date),
                'end_date' => self::date($m->end_date),
                'duration_minutes' => $m->duration_minutes,
            ],
            'trainings' => [
                'id' => $m->id,
                'title' => $m->title,
                'location' => $m->location,
                'is_mandatory' => (bool) $m->is_mandatory,
                'course_id' => $m->course_id,
            ],
            'training-sessions' => [
                'session_ref' => 'PDMS-TS-'.$m->id,
                'training_title' => $m->training?->title,
                'location' => $m->training?->location,
                'start_time' => self::instant($m->start_time),
                'end_time' => self::instant($m->end_time),
                'status' => $m->status,
                'attendees' => $m->attendances->filter->employee->map(fn ($a) => [
                    'employee_code' => $a->employee->employee_code,
                    'status' => $a->status,
                    'check_in' => self::instant($a->check_in),
                    'certificate_granted_at' => self::instant($a->certificate_granted_at),
                ])->values(),
            ],
            'course-completions' => [
                'ref' => 'PDMS-E-'.$m->id,
                'employee_code' => $m->employee?->employee_code,
                'course_id' => $m->course_id,
                'course_title' => $m->course?->title,
                'completed_at' => self::instant($m->completed_at),
                'certificate_granted_at' => self::instant($m->certificate_granted_at),
            ],
            'succession-readiness' => [
                'employee_code' => $m->employee?->employee_code,
                'position_code' => $m->successionPosition?->jobPosition?->code,
                'position_title' => $m->successionPosition?->jobPosition?->title,
                'readiness_level' => $m->readiness_level,
                'match_score' => $m->match_score === null ? null : (float) $m->match_score,
                'status' => $m->status,
                'updated_at' => self::instant($m->updated_at),
            ],
            'performance-results' => [
                'cycle' => $m->cycle ? [
                    'id' => $m->cycle->id,
                    'name' => $m->cycle->name,
                    'start_date' => self::date($m->cycle->start_date),
                    'end_date' => self::date($m->cycle->end_date),
                    'status' => $m->cycle->status,
                ] : null,
                'employee_code' => $m->employee?->employee_code,
                'overall_score' => $m->overall_score === null ? null : (float) $m->overall_score,
                'review_status' => $m->status,
                'updated_at' => self::instant($m->updated_at),
            ],
            'recognition-awards' => [
                'external_ref' => 'PDMS-R-'.$m->id,
                'employee_code' => $m->toEmployee?->employee_code,
                'title' => $m->title,
                'badge' => $m->badge?->name,
                'points' => $m->points,
                'recognized_at' => self::instant($m->recognized_at ?? $m->approved_at),
            ],
        };
    }

    /** Active employees who meet every required qualification, best fit first (flow 3). */
    private function internalCandidates(JobPosition $position): array
    {
        $employees = Employee::with('user:id,name')->where('status', 'active')->get();
        $scores = app(PositionFitService::class)->forEmployees($position, $employees);

        return $employees
            ->filter(fn ($e) => $scores[$e->id]['required_met'] === $scores[$e->id]['required_total'])
            ->map(fn ($e) => [
                'employee_code' => $e->employee_code,
                'name' => $e->user?->name,
                'fit_percent' => $scores[$e->id]['fit_percent'],
                'manual_checks' => $scores[$e->id]['manual_checks'],
            ])
            ->sortByDesc('fit_percent')->take(10)->values()->all();
    }

    /** One employee's development record for HR1's self-service (flow 6). */
    private function development(string $code): array
    {
        $employee = Employee::with('user:id,name')->where('employee_code', $code)->first();
        abort_if($employee === null, 404, "Unknown employee_code '{$code}'.");

        $attendance = Attendance::with('session.training:id,title')->where('employee_id', $employee->id)->get();

        return [
            'employee_code' => $employee->employee_code,
            'name' => $employee->user?->name,
            'goals' => Goal::where('employee_id', $employee->id)->orderBy('due_date')->get()->map(fn ($g) => [
                'title' => $g->title, 'status' => $g->status, 'due_date' => self::date($g->due_date),
            ])->values(),
            'courses' => Enrollment::with('course:id,title')->where('employee_id', $employee->id)->get()->map(fn ($e) => [
                'title' => $e->course?->title, 'status' => $e->status,
                'completed_at' => self::instant($e->completed_at), 'certificate' => $e->certificate_granted_at !== null,
            ])->values(),
            'trainings' => $attendance->groupBy(fn ($a) => $a->session?->training?->title ?? 'Training')->map(fn ($rows, $title) => [
                'title' => $title,
                'attended_sessions' => $rows->whereIn('status', ['present', 'late'])->count(),
                'certificate' => $rows->contains(fn ($a) => $a->certificate_granted_at !== null),
            ])->values(),
            'competencies' => EmployeeCompetency::with('competency:id,name')->where('employee_id', $employee->id)->get()->map(fn ($c) => [
                'name' => $c->competency?->name, 'level' => $c->proficiency_level,
            ])->values(),
            'recognition' => [
                'total_points' => (int) Point::where('employee_id', $employee->id)->sum('points'),
                'badges' => Recognition::with('badge:id,name')->where('to_employee_id', $employee->id)->where('status', 'approved')
                    ->get()->pluck('badge.name')->filter()->unique()->values(),
            ],
        ];
    }

    /** HR3's figures for HR4's analytics dashboard over [from, to], office dates (flow 19). */
    private function analytics(Request $request): array
    {
        $tz = config('app.business_timezone', 'Asia/Manila');
        $from = Carbon::parse($request->input('from', now($tz)->startOfMonth()->toDateString()), $tz)->startOfDay()->utc();
        $to = Carbon::parse($request->input('to', now($tz)->toDateString()), $tz)->endOfDay()->utc();
        $range = [$from, $to];

        $reviews = PerformanceReview::where('status', 'completed')->whereBetween('updated_at', $range);
        $sessions = TrainingSession::whereBetween('start_time', $range)
            ->withCount(['attendances as attended' => fn ($q) => $q->whereIn('status', ['present', 'late'])])->get();

        return [
            'from' => $from->copy()->timezone($tz)->toDateString(),
            'to' => $to->copy()->timezone($tz)->toDateString(),
            'headcount' => Employee::where('status', 'active')->count(),
            'reviews_completed' => (clone $reviews)->count(),
            'average_review_score' => round((float) (clone $reviews)->avg('overall_score'), 2),
            'training_sessions' => $sessions->count(),
            'trainings_completed' => $sessions->where('status', 'completed')->count(),
            'training_hours' => round($sessions->sum(fn ($s) => $s->attended * ($s->start_time && $s->end_time ? max(0, $s->start_time->diffInMinutes($s->end_time)) : 0) / 60), 1),
            'courses_completed' => Enrollment::whereBetween('completed_at', $range)->count(),
            'certificates_granted' => Enrollment::whereBetween('certificate_granted_at', $range)->count()
                + Attendance::whereBetween('certificate_granted_at', $range)->count(),
            'critical_positions' => SuccessionPosition::where('is_critical', true)->count(),
            'positions_with_ready_successor' => SuccessionPosition::where('is_critical', true)->whereHas('successors', fn ($q) => $q->where('readiness_level', 'ready'))->count(),
            'recognitions' => Recognition::where('status', 'approved')->whereBetween('approved_at', $range)->count(),
        ];
    }

    private static function date($value): ?string
    {
        return $value ? Carbon::parse($value)->toDateString() : null;
    }

    private static function instant($value): ?string
    {
        return $value ? Carbon::parse($value)->utc()->toIso8601ZuluString() : null;
    }
}
