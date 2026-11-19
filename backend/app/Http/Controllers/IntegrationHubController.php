<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ValidatesWorkforceRows;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Employee;
use App\Models\Enrollment;
use App\Models\IntegrationClient;
use App\Models\IntegrationMessage;
use App\Models\JobPosition;
use App\Models\PerformanceReview;
use App\Models\Recognition;
use App\Models\SuccessorPool;
use App\Models\Training;
use App\Models\TrainingSession;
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
        ], ['type.in' => 'Unknown type. Use one of: '.implode(', ', self::SEND_TYPES).'.']);

        $type = $request->input('type');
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

    private static function date($value): ?string
    {
        return $value ? Carbon::parse($value)->toDateString() : null;
    }

    private static function instant($value): ?string
    {
        return $value ? Carbon::parse($value)->utc()->toIso8601ZuluString() : null;
    }
}
