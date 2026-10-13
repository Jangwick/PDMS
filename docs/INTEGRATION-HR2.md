# HR2 → PDMS Workforce Integration

PDMS accepts workforce figures (attendance, lateness, leave, overtime) from HR2
over one push endpoint. The data feeds the readiness basis shown on succession
candidates (see `app/Services/ReadinessService.php`).

## Endpoint

```
POST /api/integrations/hr2/workforce-records
```

Not a user session: the route sits outside `auth:sanctum` and authenticates by
**client token** only. Rate limit: **120 requests/minute**.

```
Authorization: Bearer pdms_<token>
Content-Type: application/json
```

The token is minted by an Admin via tinker (the management UI was removed —
the demo `hr2-demo` client is seeded):

```php
$token = 'pdms_'.Str::random(48);
IntegrationClient::create(['name' => '…', 'system_code' => '…',
    'token_hash' => hash('sha256', $token), 'abilities' => ['workforce:write']]);
```

Only its sha256 hash is stored, and it is shown **once** — copy it when it is
issued. A client can be deactivated by setting `is_active=false` on the row;
there is no delete, so the audit trail of who pushed what is kept.

Every call — accepted or rejected — is written to `audit_logs`.

### Errors

| Status | Meaning |
|---|---|
| `401` | Missing, wrong or deactivated token |
| `403` | Valid client that lacks the `workforce:write` ability |
| `422` | `records` missing/not an array/over 500 rows |
| `429` | Over the 120/minute limit |

## Payload

```json
{
  "records": [
    {
      "employee_code": "EMP001",
      "period_start": "2026-09-01",
      "period_end": "2026-09-30",
      "scheduled_days": 22,
      "days_present": 21,
      "days_absent": 1,
      "late_count": 2,
      "total_late_minutes": 35,
      "overtime_hours": 4.5,
      "leave_days": 1,
      "unexcused_absences": 0,
      "disciplinary_actions": 0,
      "external_ref": "HR2-2026-09-EMP001"
    }
  ]
}
```

Up to 500 rows per call. Each row is validated **independently** — one bad row
never rejects the rest of the batch.

| Field | Required | Type | Notes |
|---|---|---|---|
| `employee_code` | yes | string | `employees.employee_code` |
| `period_start` | yes | `Y-m-d` | |
| `period_end` | yes | `Y-m-d` | `>= period_start` |
| `scheduled_days` | yes | int 0–366 | working days in the period |
| `days_present` | no (→0) | int | `<= scheduled_days` |
| `days_absent` | no (→0) | int | `<= scheduled_days` |
| `late_count` | no (→0) | int | |
| `total_late_minutes` | no (→0) | int | |
| `overtime_hours` | no (→0) | number | <= 744 |
| `leave_days` | no (→0) | int | `<= scheduled_days` |
| `unexcused_absences` | no (→0) | int | `<= days_absent` |
| `disciplinary_actions` | no (→0) | int | |
| `external_ref` | no | string ≤255 | your reference, stored verbatim |

`attendance_rate` is computed server-side
(`days_present / scheduled_days * 100`, 2 decimals); `received_at` is stamped
and the submitted row is kept in `raw`.

### HR2 module mapping

| HR2 module | Fields it fills |
|---|---|
| Time and Attendance | `days_present`, `days_absent`, `late_count`, `total_late_minutes`, `unexcused_absences`, `disciplinary_actions` |
| Leave Management | `leave_days` |
| Shift and Schedule | `scheduled_days` |
| Timesheet | `overtime_hours` |

## Response

```json
{
  "accepted": 3,
  "rejected": [
    { "row": 2, "reason": "Unknown employee_code 'XYZ9'." }
  ]
}
```

Always `200` once the client is authenticated — `row` is the 0-based index in
`records`, `reason` the first validation failure for that row.

## Idempotency

Rows upsert on **`(employee_id, period_start, period_end, source='hr2_api')`**
(the `workforce_records_dedup` unique key). Re-sending the same period updates
the existing row — replays and retries never duplicate. Send `external_ref` if
you need to correlate rows back to HR2.

## curl

```bash
curl -X POST http://localhost:8000/api/integrations/hr2/workforce-records \
  -H "Authorization: Bearer pdms_xxxxxxxxxxxxxxxx" \
  -H "Content-Type: application/json" \
  -d '{
    "records": [
      {
        "employee_code": "EMP001",
        "period_start": "2026-09-01",
        "period_end": "2026-09-30",
        "scheduled_days": 22,
        "days_present": 21,
        "days_absent": 1,
        "late_count": 2,
        "total_late_minutes": 35,
        "overtime_hours": 4.5,
        "leave_days": 1,
        "unexcused_absences": 0,
        "disciplinary_actions": 0,
        "external_ref": "HR2-2026-09-EMP001"
      }
    ]
  }'
```

## CSV fallback

Admins can also load the same data from a file (Succession Planning → Import
workforce data): `POST /api/workforce-records/import/preview` validates without
writing, `POST /api/workforce-records/import` commits. Same columns, same
rules, `source='csv_import'`.
