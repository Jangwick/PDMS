<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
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
