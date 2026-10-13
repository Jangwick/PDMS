<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ValidatesWorkforceRows;
use App\Models\AuditLog;
use App\Models\IntegrationClient;
use Illuminate\Http\Request;

/**
 * POST /integrations/hr2/workforce-records — authenticated by the
 * integration client's bearer token (ability workforce:write), not by
 * a user session, so the route sits outside auth:sanctum.
 *
 * Rows are upserted on (employee, period, source='hr2_api'), which makes the
 * endpoint idempotent: replaying the same payload updates rows in place.
 * Every call — including rejected ones, via the audit.log middleware — is
 * written to audit_logs.
 */
class IntegrationIngestController extends Controller
{
    use ValidatesWorkforceRows;

    public function store(Request $request)
    {
        $client = $this->clientFromToken($request);
        abort_if($client === null, 401, 'Invalid or inactive integration token.');
        abort_unless($client->hasAbility('workforce:write'), 403, 'This integration client lacks the workforce:write ability.');

        $request->validate([
            'records' => 'required|array|min:1|max:500',
        ]);

        $records = $request->input('records');
        $employeeIds = $this->workforceEmployeeMap(
            collect($records)->pluck('employee_code')->filter()->unique()->values()->all()
        );

        $accepted = 0;
        $rejected = [];
        foreach ($records as $i => $row) {
            if (! is_array($row)) {
                $rejected[] = ['row' => $i, 'reason' => 'Row must be an object.'];

                continue;
            }

            [$data, $error] = $this->validateWorkforceRow($row, $employeeIds->get($row['employee_code'] ?? null));

            if ($error !== null) {
                $rejected[] = ['row' => $i, 'reason' => $error];

                continue;
            }

            $this->persistWorkforceRow($data, 'hr2_api', $row);
            $accepted++;
        }

        $client->forceFill(['last_used_at' => now()])->save();

        // The audit.log middleware only records reads and failed mutations, so
        // the successful batch is logged here with its outcome.
        AuditLog::create([
            'user_id' => null,
            'action' => 'hr2_workforce_ingest',
            'entity_type' => 'workforce_records',
            'entity_id' => null,
            'old_values' => null,
            'new_values' => null,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'status' => 'success',
            'method' => 'POST',
            'description' => "HR2 ingest from {$client->system_code}: {$accepted} accepted, ".count($rejected).' rejected.',
            'metadata' => [
                'client' => $client->system_code,
                'accepted' => $accepted,
                'rejected' => count($rejected),
                'rejected_rows' => $rejected,
            ],
        ]);

        return response()->json([
            'accepted' => $accepted,
            'rejected' => $rejected,
        ]);
    }

    /**
     * The bearer token identifies the client: its sha256 must match a stored,
     * active token hash. No user session is involved.
     */
    private function clientFromToken(Request $request): ?IntegrationClient
    {
        $token = $request->bearerToken();

        if (! $token) {
            return null;
        }

        return IntegrationClient::where('token_hash', hash('sha256', $token))
            ->where('is_active', true)
            ->first();
    }
}
