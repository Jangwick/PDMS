<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Hr1Referral;
use App\Models\IntegrationMessage;
use App\Models\JobPosition;
use App\Services\GatewayClient;
use App\Services\GatewaySync;
use Illuminate\Http\Request;
use Throwable;

/**
 * The Admin side of the central-gateway integration: connection status and the
 * last sync, "Sync now", the nightly cron call, and posting a vacancy to HR1's
 * careers page (POST /hrms/jobs, integration plan flow 3).
 */
class GatewayController extends Controller
{
    public function status(Request $request, GatewayClient $gateway)
    {
        $this->requireManagerOrHigher($request);

        $last = AuditLog::where('action', 'gateway_sync')->latest('id')->first();

        return response()->json([
            'configured' => $gateway->configured(),
            'url' => config('services.gateway.url'),
            'account' => GatewayClient::account() ?: null,
            'nightly' => filled(config('services.gateway.cron_secret')),
            'last_sync' => $last ? [
                'at' => $last->created_at?->toIso8601ZuluString(),
                'status' => $last->status,
                'results' => $last->metadata,
            ] : null,
            'linked' => [
                'departments' => Department::whereNotNull('gateway_id')->count(),
                'positions' => JobPosition::whereNotNull('gateway_id')->count(),
                'employees' => Employee::whereNotNull('gateway_id')->count(),
            ],
            'inbox' => IntegrationMessage::latest('id')->limit(15)
                ->get(['id', 'source', 'type', 'status', 'record_count', 'accepted', 'created_at']),
        ]);
    }

    public function sync(Request $request, GatewayClient $gateway, GatewaySync $sync)
    {
        $this->requireManagerOrHigher($request);
        abort_unless($gateway->configured(), 422, 'The gateway account is not set yet (PDMS_GATEWAY_EMAIL and PDMS_GATEWAY_PASSWORD).');

        return response()->json(['results' => $sync->run($request->user())]);
    }

    /** Vercel Cron: GET with "Authorization: Bearer <CRON_SECRET>". */
    public function cron(Request $request, GatewayClient $gateway, GatewaySync $sync)
    {
        $secret = (string) config('services.gateway.cron_secret');
        abort_unless($secret !== '' && hash_equals($secret, (string) $request->bearerToken()), 401, 'Invalid cron secret.');

        if (! $gateway->configured()) {
            return response()->json(['skipped' => 'The gateway account is not set.']);
        }

        return response()->json(['results' => $sync->run()]);
    }

    /** HR1's open job postings, live from the public GET /hrms/jobs, with who PDMS already put forward. */
    public function hr1Jobs(Request $request, GatewayClient $gateway)
    {
        $this->requireManagerOrHigher($request);

        try {
            $jobs = collect($gateway->publicCall('get', '/hrms/jobs'))
                ->filter(fn ($job) => is_array($job) && isset($job['id']) && strcasecmp((string) ($job['status'] ?? 'Open'), 'Open') === 0)
                ->values();
        } catch (Throwable $e) {
            return response()->json(['message' => 'Could not load HR1 job openings. '.$e->getMessage()], 502);
        }

        $referrals = Hr1Referral::with('employee.user:id,name')->whereIn('job_posting_id', $jobs->pluck('id'))->get()->groupBy('job_posting_id');

        return response()->json(['data' => $jobs->map(fn ($job) => [
            ...collect($job)->only(['id', 'title', 'department_name', 'position_title', 'job_type', 'location', 'description', 'requirements', 'salary_min', 'salary_max', 'created_at'])->all(),
            'referrals' => ($referrals[$job['id']] ?? collect())->map(fn ($r) => [
                'employee_id' => $r->employee_id,
                'name' => $r->employee?->user?->name,
                'referred_at' => $r->created_at?->toIso8601ZuluString(),
            ])->values(),
        ])]);
    }

    /**
     * Put an employee forward for an HR1 opening: the public POST /hrms/applicants with
     * their name, work email and the phone the Admin typed. Once per opening and employee.
     */
    public function referToHr1(Request $request, string $jobPostingId, GatewayClient $gateway)
    {
        $this->requireManagerOrHigher($request);
        abort_unless(preg_match('/^[A-Za-z0-9-]{1,64}$/', $jobPostingId), 404);

        $data = $request->validate([
            'employee_id' => 'required|integer|exists:employees,id',
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+()\-\s]{7,30}$/'],
            'job_title' => 'nullable|string|max:255',
        ], ['phone.regex' => 'Enter a phone number using digits, spaces, +, - or brackets.']);

        $employee = Employee::with('user')->findOrFail($data['employee_id']);
        $name = trim((string) $employee->user?->name);
        abort_if(Hr1Referral::where('job_posting_id', $jobPostingId)->where('employee_id', $employee->id)->exists(), 409, "{$name} was already put forward for this opening.");

        $parts = preg_split('/\s+/', $name);
        $first = array_shift($parts) ?: $name;

        try {
            $applicant = $gateway->publicCall('post', '/hrms/applicants', [
                'jobPostingId' => $jobPostingId,
                'firstName' => $first,
                'lastName' => implode(' ', $parts) ?: $first,
                'email' => $employee->user?->email,
                'phone' => trim($data['phone']),
            ]);
        } catch (Throwable $e) {
            return response()->json(['message' => 'HR1 did not accept the application. '.$e->getMessage()], 502);
        }

        $referral = Hr1Referral::create([
            'job_posting_id' => $jobPostingId,
            'job_title' => $data['job_title'] ?? null,
            'employee_id' => $employee->id,
            'applicant_id' => isset($applicant['id']) ? (string) $applicant['id'] : null,
            'referred_by' => $request->user()->id,
        ]);

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'hr1_referral',
            'entity_type' => 'hr1_referrals',
            'entity_id' => $referral->id,
            'status' => 'success',
            'method' => 'POST',
            'description' => "Put {$name} forward to HR1 for ".($data['job_title'] ?? "job {$jobPostingId}"),
            'metadata' => ['job_posting_id' => $jobPostingId, 'applicant_id' => $referral->applicant_id],
        ]);

        return response()->json(['message' => "{$name} was sent to HR1 as an applicant.", 'referral' => $referral], 201);
    }

    public function postVacancy(Request $request, JobPosition $jobPosition, GatewayClient $gateway)
    {
        $this->requireManagerOrHigher($request);
        abort_unless($gateway->configured(), 422, 'The gateway account is not set yet (PDMS_GATEWAY_EMAIL and PDMS_GATEWAY_PASSWORD).');
        abort_unless($jobPosition->vacancies > 0, 422, 'Only a vacant position can be posted.');
        abort_if($jobPosition->gateway_job_id !== null, 409, 'Already posted to HR1 on '.$jobPosition->gateway_job_posted_at?->timezone(config('app.business_timezone'))->format('M j, Y').'.');

        $jobPosition->load(['department', 'qualifications.competency', 'qualifications.skill', 'qualifications.training']);
        abort_unless($jobPosition->gateway_id && $jobPosition->department?->gateway_id, 422, 'This position is not linked to HR1 yet. Run the gateway sync first.');

        $requirements = collect([
            $jobPosition->education_requirement,
            $jobPosition->experience_years_required ? "At least {$jobPosition->experience_years_required} year(s) of experience." : null,
            ...$jobPosition->qualifications->map(fn ($q) => $q->label.($q->min_level ? " (level {$q->min_level})" : '').($q->is_required ? '' : ', preferred')),
        ])->filter()->implode("\n");

        try {
            $job = $gateway->post('/hrms/jobs', [
                'title' => $jobPosition->title,
                'departmentId' => $jobPosition->department->gateway_id,
                'positionId' => $jobPosition->gateway_id,
                'jobType' => 'Full-Time',
                'description' => $jobPosition->description ?: "{$jobPosition->vacancies} opening(s) for {$jobPosition->title}.",
                'requirements' => $requirements,
                'status' => 'Open',
            ]);
        } catch (Throwable $e) {
            return response()->json(['message' => 'HR1 did not accept the job posting: '.$e->getMessage()], 502);
        }

        $jobPosition->forceFill([
            'gateway_job_id' => (string) (data_get($job, 'id') ?? data_get($job, 'job.id') ?? 'posted'),
            'gateway_job_posted_at' => now(),
        ])->save();

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'gateway_job_posted',
            'entity_type' => 'job_positions',
            'entity_id' => $jobPosition->id,
            'status' => 'success',
            'method' => 'POST',
            'description' => "Posted {$jobPosition->title} to HR1 careers",
            'metadata' => ['gateway_job_id' => $jobPosition->gateway_job_id],
        ]);

        return response()->json($jobPosition->only(['id', 'gateway_job_id', 'gateway_job_posted_at']));
    }
}
