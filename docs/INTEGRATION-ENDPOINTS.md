# PDMS integration endpoints

The API endpoints the Performance & Development Management System (PDMS, HR3) uses to receive data from and send data
to the other subsystems, following the HRMS cluster integration outline (`docs/INTEGRATION-HRMS.md`; flow numbers below
refer to its section 4).

**Start with section 3:** two general endpoints, one to send data to PDMS and one to get data from PDMS, both used with
the same shared Bearer key. They are Live. Sections 4 and 5 are the original per-flow plan.

**Status:** **Live** means it works today. **Planned** means it is in the integration plan but not built yet: do not call
it until it is marked Live. Endpoints hosted by other subsystems are proposals that the owning group builds.

## 1. Subsystem addresses

| Subsystem | Group | Address | Exchanges data with PDMS |
|---|---|---|---|
| HR3 Performance & Development (PDMS) | 1 | `https://pdms.archonnellincorporated.com` | (this system) |
| HR1 Recruitment & Onboarding + Core HR | 5 | `https://hrms.archonnellincorporated.com` (to confirm) | Yes |
| HR2 Workforce Management | 8 | `https://wfm.archonnellincorporated.com` | Yes |
| HR4 Payroll & Benefits (incl. HR Analytics Dashboard) | 9 | `https://payroll.archonnellincorporated.com` | Yes |
| Financial Management | 10 | `https://finance.archonnellincorporated.com` | No direct exchange (gets payroll from HR4, flow 18) |
| Supply Chain & Inventory | 7 | `https://smartchain.archonnellincorporated.com` | No |
| Fleet & Transportation | 6 | `https://fleet.archonnellincorporated.com` | No |
| E-Commerce Support, Finance & Administration | 3 | `https://esfa.archonnellincorporated.com` | No |
| (to confirm) | | `https://logitrack.archonnellincorporated.com` | No |
| Company site | | `https://archonnellincorporated.com` | No |

`hrms` is taken to be HR1 because the other HR subsystems have their own names (`wfm`, `pdms`, `payroll`); confirm with
Group 5. The plan has no flows between PDMS and the non-HR systems; they would use the same rules (section 2) if one is added.

## 2. Rules for every integration endpoint

- **Base URL:** `https://<subsystem>.archonnellincorporated.com/api/integrations/...`
- **The receiver owns the endpoint and issues the token.** The sender calls with
  `Authorization: Bearer <token>`, `Content-Type: application/json`, `Accept: application/json`.
  Tokens belong to a system, not a person, and carry abilities (e.g. `workforce:write`). PDMS tokens start with `pdms_`
  and only their SHA-256 hash is stored.
- **Sending data (POST):** body `{ "records": [ ... ] }`, at most 500 rows. Each row is checked on its own; one bad row
  never rejects the rest. The answer is always `200` once the token is accepted:
  ```json
  { "accepted": 3, "rejected": [ { "row": 2, "reason": "Unknown employee_code 'XYZ9'." } ] }
  ```
  `row` is the 0-based position in `records`.
- **Idempotent:** every row has a business key (listed per endpoint). Sending the same row again updates it, never duplicates it.
- **Reading data (GET):** JSON, paginated with `?page=` and `?per_page=` (max 100) like the rest of the PDMS API.
- **Keys shared by all systems:** a person is `employee_code`; a department is its `code`; a job position is its `code`.
- **Formats:** dates `YYYY-MM-DD`; date-times ISO 8601 in UTC (`2026-11-19T01:00:00Z`); business time zone `Asia/Manila`.
- **Limits and errors:** 120 requests per minute per token. `401` missing or wrong token, `403` token lacks the ability,
  `422` body not valid, `429` over the limit (retry after the `Retry-After` header).
- **Audit:** the receiver logs every call, accepted or rejected.
- **Fallback:** the same columns as a CSV file, imported by an Admin with a preview before commit.

## 3. General endpoints: one key, receive and send — Live

Every subsystem uses the same two endpoints with the same key. Ask the PDMS team for the shared key and send it on every call:

```
Authorization: Bearer pdms_<shared key>
Content-Type: application/json
Accept: application/json
```

### Receive: send data to PDMS

`POST https://pdms.archonnellincorporated.com/api/integrations/receive`

```json
{ "source": "wfm", "type": "workforce-records", "records": [ { "employee_code": "EMP001", "period_start": "2026-10-01", "period_end": "2026-10-31", "scheduled_days": 22, "days_present": 21, "days_absent": 1 } ] }
```

- `source`: your subsystem's short name: `hrms`, `wfm`, `payroll`, `finance`, `logitrack`, `esfa`, `fleet` or `smartchain`.
  The key is shared, so this field is how PDMS knows who sent the batch.
- `type`: what the rows are, lower case with dashes, for example `workforce-records`, `employees`, `org-units`, `leaves`.
- `records`: 1 to 500 objects.

PDMS keeps every batch it receives. A type PDMS understands is applied at once (`"status": "processed"`); any other type
is kept for later (`"status": "stored"`), so a team can start sending before PDMS uses the data.

| type | What PDMS does | Row fields |
|---|---|---|
| `workforce-records` | Applied: one row per employee and period, feeds the succession readiness score | as R1 in section 4 |
| any other type (`employees`, `org-units`, `enrollments`, `leaves`, ...) | Stored, applied once PDMS supports it | as R2 to R5 in section 4, or your own fields |

```json
{ "message_id": 41, "type": "workforce-records", "status": "processed", "accepted": 1,
  "rejected": [ { "row": 1, "reason": "Unknown employee_code 'XYZ9'." } ] }
```

For a stored type, `accepted` is the number of rows kept and `rejected` is empty. Sending a `workforce-records` row again
updates it; a stored type is kept once per batch sent.

### Send: get data from PDMS

`GET https://pdms.archonnellincorporated.com/api/integrations/send?type=<type>&page=1&per_page=50`

| type | Each row | For |
|---|---|---|
| `employees` | `employee_code`, `name`, `email`, `department_code`, `job_position_code`, `job_title`, `status`, `hire_date` | every system (matching employee codes) |
| `vacancies` | open position (`position_code`, `title`, `vacancies`, `vacant_since`, ...) with its `qualifications` and `qualified_employees` (internal candidates who meet every required qualification, best fit first) | HR1 |
| `courses` | published online course: `id`, `title`, `category`, `start_date`, `end_date`, `duration_minutes` | HR1 |
| `trainings` | `id`, `title`, `location`, `is_mandatory`, `course_id` | HR1 |
| `training-sessions` | `session_ref`, `training_title`, `location`, `start_time`, `end_time`, `status`, `attendees` (code, status, check-in, certificate) | HR2 |
| `course-completions` | `ref`, `employee_code`, `course_id`, `course_title`, `completed_at`, `certificate_granted_at` | HR1 |
| `succession-readiness` | `employee_code`, `position_code`, `readiness_level`, `match_score`, `status`, `updated_at` | HR1 |
| `performance-results` | `cycle`, `employee_code`, `overall_score`, `review_status`, `updated_at`; add `&cycle_id=` for one cycle | HR4 |
| `recognition-awards` | `external_ref`, `employee_code`, `title`, `badge`, `points`, `recognized_at` | HR4 |
| `development` | one record (add `&employee_code=`): the employee's `goals`, `courses`, `trainings`, `competencies`, `recognition` | HR1 ESS |
| `analytics-summary` | one record (optional `&from=` / `&to=`, office dates, default this month): headcount, reviews completed and average score, training sessions and hours, courses completed, certificates, critical positions, critical positions with a ready successor, recognitions | HR4 Analytics |

```json
{ "type": "employees",
  "data": [ { "employee_code": "EMP012", "name": "Mark Cruz", "email": "mark.cruz@archonnellincorporated.com", "department_code": "ENG",
              "job_position_code": "PS-001", "job_title": "Production Supervisor", "status": "active", "hire_date": "2024-01-15" } ],
  "meta": { "page": 1, "per_page": 50, "total": 28, "last_page": 1 } }
```

`per_page` is at most 100. Ask for the next `page` until it reaches `meta.last_page`. `development` and
`analytics-summary` answer one object in `data` without `meta`. An unknown `type` answers `422` with the list of types.

### Try it

```bash
curl -X POST "https://pdms.archonnellincorporated.com/api/integrations/receive" \
  -H "Authorization: Bearer $PDMS_KEY" -H "Content-Type: application/json" -H "Accept: application/json" \
  -d '{"source":"wfm","type":"workforce-records","records":[{"employee_code":"EMP001","period_start":"2026-10-01","period_end":"2026-10-31","scheduled_days":22,"days_present":21,"days_absent":1}]}'

curl "https://pdms.archonnellincorporated.com/api/integrations/send?type=employees&per_page=100" \
  -H "Authorization: Bearer $PDMS_KEY" -H "Accept: application/json"
```

Errors follow section 2: `401` missing or wrong key, `403` key without the ability, `422` body not valid, `429` more than
120 requests a minute.

### The shared key

One key for every subsystem; PDMS stores only its SHA-256 hash, so it cannot be looked up again. Keep it in your server's
environment settings, never in front-end code or a public repository. If it leaks, the PDMS team runs
`php artisan pdms:integration-key`: it issues a new key and the old one stops working at once, so every team has to switch.
The same key also works on R1.

## 3a. The central gateway — Live in PDMS, waiting for its account

The cluster's central gateway, `https://api.archonnellincorporated.com/api/v1` (docs at `/api/docs`), serves HRMS (HR1),
WFM (HR2), Payroll (HR4), Shop, Fleet and stubs for Finance and Supply Chain. It has no fixed API key: a caller signs in
with `POST /auth/login` (email + password) and sends the JWT it gets back. PDMS uses its own **service account** on the
gateway, set on the PDMS server as `PDMS_GATEWAY_EMAIL` and `PDMS_GATEWAY_PASSWORD`; it renews the token by itself.

| Plan flow | Gateway endpoint | What PDMS does |
|---|---|---|
| 2 | `GET /hrms/departments`, `GET /hrms/positions` | Adds and updates departments (matched by `code`) and job positions (matched by title within the department). PDMS's own fields (qualifications, vacancies, headcount, order) are never overwritten |
| 1, 7 | `GET /hrms/employees` | Adds and updates employees (matched by email); a new one gets a PDMS sign-in with the Employee role. A resigned or terminated employee is archived and can no longer sign in |
| 7 | `POST /auth/login`, `GET /auth/me` | **Gateway sign-in:** an employee who came from HR1 signs in to PDMS with their gateway password. PDMS accepts it only when the gateway profile is linked to that same HR1 employee, so a gateway customer account with the same email does not work. Admins still get the emailed code |
| 8 | `POST /pdms/workforce-records/sync-from-wfm`, then `GET /pdms/workforce-records` | PDMS first asks the gateway to fold this month's live WFM attendance into its PDMS workforce records, then takes every record (same fields and upsert as R1, matched by `employee_code`), feeding the succession readiness score |
| PDMS module | `POST /pdms/competencies`, `/pdms/kpis`, `/pdms/goals`, `/pdms/performance-reviews`, `/pdms/recognitions` | PDMS sends its active competencies and KPIs, goals, reviews and approved recognitions to the gateway's PDMS module, each row **once** (the gateway can create but not update; `gateway_exports` keeps the gateway id), up to 100 per type per run. Goals, reviews and recognitions wait until their employee is linked to HR1 by the employee sync |
| 3 | `POST /hrms/jobs` | An Admin clicks **Post to HR1** on a vacant position (Succession Planning → Vacancies) to publish it on HR1's careers page, once |
| 3 | `GET /hrms/jobs`, `POST /hrms/applicants` (public, **no account needed, works today**) | Succession Planning → Vacancies → **HR1 job openings** lists HR1's open jobs live. An Admin puts an employee forward with **Put forward an employee** (name, work email and a typed phone go to HR1 as an applicant), once per opening and employee (`hr1_referrals`) |

The sync runs every night at 02:00 Manila time (Vercel Cron, needs `CRON_SECRET` on Vercel) and from **Integrations →
Sync now** (Admin). The Integrations page shows the last result per step and the batches received on
`/api/integrations/receive`.

The gateway documents the responses of its PDMS routes; for HRMS it documents only request bodies, so PDMS reads those
fields under their likely names (snake_case as `/hrms/jobs` returns, camelCase as the request bodies use). The first sync
with the real account is the check: any row PDMS could not read is listed on the Integrations page with the reason.
The gateway's own PDMS module is a separate copy in the gateway's database, not this PDMS; its reads (`GET /pdms/goals`,
`/pdms/dashboard`, ...) return what PDMS and others sent there.

Not possible through the gateway today, so other teams read these from PDMS's send endpoint instead: training sessions
(S1), completions (S2), succession readiness (S3), performance results (S4), recognition (S5), the analytics summary (Q5)
and an employee's development record (Q3). The gateway has no leave or onboarding-enrolment endpoints, so R4 and R5 still
come in through `receive`.

## 4. Endpoints PDMS hosts (other systems call these)

Base: `https://pdms.archonnellincorporated.com`

| # | Method and path | Called by | Flow | Ability | Status |
|---|---|---|---|---|---|
| R1 | `POST /api/integrations/hr2/workforce-records` | HR2 (wfm) | 8 | `workforce:write` | **Live** |
| R2 | `POST /api/integrations/hr1/employees` | HR1 (hrms) | 1, 7 | `employees:write` | **Covered by the gateway sync** (section 3a); a push via receive is stored |
| R3 | `POST /api/integrations/hr1/org-units` | HR1 (hrms) | 2 | `org:write` | **Covered by the gateway sync** (section 3a); a push via receive is stored |
| R4 | `POST /api/integrations/hr1/enrollments` | HR1 (hrms) | 4 | `enrollments:write` | Planned; send now via receive, `type: enrollments` (stored) |
| R5 | `POST /api/integrations/hr2/leaves` | HR2 (wfm) | 11 (optional) | `leave:write` | Planned; send now via receive, `type: leaves` (stored) |
| Q1 | `GET /api/integrations/vacancies` | HR1 (hrms) | 3 | `vacancies:read` | **Live as** `send?type=vacancies` (with internal candidates) |
| Q2 | `GET /api/integrations/learning-catalog` | HR1 (hrms) | 4 | `catalog:read` | **Live as** `send?type=courses` and `send?type=trainings` |
| Q3 | `GET /api/integrations/employees/{employee_code}/development` | HR1 ESS | 6 | `ess:read` | **Live as** `send?type=development&employee_code=` |
| Q4 | `GET /api/integrations/performance-results?cycle_id=` | HR4 (payroll) | 12 | `performance:read` | **Live as** `send?type=performance-results` |
| Q5 | `GET /api/integrations/analytics/summary?from=&to=` | HR4 Analytics | 19 | `analytics:read` | **Live as** `send?type=analytics-summary&from=&to=` |
| H | `GET /api/health` (no token) | anyone | | | **Live** |

The key for all of these is the shared key from section 3.

### R1. Workforce records from HR2 — Live

Monthly (or any period) attendance summary per employee. Feeds the succession readiness score (20 %) and the AI models.
Key: `employee_code` + `period_start` + `period_end`. Full field rules: `docs/INTEGRATION-HR2.md`.

```json
{ "records": [ {
  "employee_code": "EMP001", "period_start": "2026-10-01", "period_end": "2026-10-31",
  "scheduled_days": 22, "days_present": 21, "days_absent": 1, "late_count": 2, "total_late_minutes": 35,
  "overtime_hours": 4.5, "leave_days": 1, "unexcused_absences": 0, "disciplinary_actions": 0,
  "external_ref": "HR2-2026-10-EMP001"
} ] }
```

### R2. Employees from HR1 — Planned

New hires, changes, transfers, promotions and separations. Key: `employee_code`.
A new employee also gets a PDMS sign-in with a temporary password that must be changed at first sign-in (flow 7).
`status: terminated` archives the employee and blocks the sign-in.

```json
{ "records": [ {
  "employee_code": "EMP031", "name": "Ana Reyes", "email": "ana.reyes@archonnellincorporated.com",
  "department_code": "OPS", "job_position_code": "POP-001", "hire_date": "2026-11-17",
  "status": "active", "manager_employee_code": "EMP004"
} ] }
```

`status` is one of `active`, `inactive`, `terminated`. `manager_employee_code` is optional.

### R3. Departments and job positions from HR1 — Planned

Key: `code`. PDMS keeps its own fields on positions (qualifications, vacancies, list order) and does not overwrite them.

```json
{ "records": [
  { "type": "department", "code": "OPS", "name": "Operations", "description": "Plant floor operations", "manager_employee_code": "EMP004" },
  { "type": "job_position", "code": "POP-001", "title": "Production Operator", "level": "Junior", "department_code": "OPS", "headcount": 12 }
] }
```

### R4. Onboarding enrollments from HR1 — Planned

Enrols a new hire in mandatory courses or trainings. Take the ids from Q2. Key: `employee_code` + `course_id` / `training_id`.

```json
{ "records": [
  { "employee_code": "EMP031", "course_id": 7, "reason": "onboarding" },
  { "employee_code": "EMP031", "training_id": 3, "reason": "onboarding" }
] }
```

### R5. Approved leave from HR2 — Planned, optional

Lets PDMS warn before scheduling someone into a training while on leave. Key: `external_ref`.

```json
{ "records": [ { "employee_code": "EMP001", "start_date": "2026-12-01", "end_date": "2026-12-03", "leave_type": "vacation", "external_ref": "LV-2026-0412" } ] }
```

### Q1. Vacancies and internal candidates — Planned

Vacant positions with their qualifications and the employees who already qualify (PDMS's fit score).

```json
{ "data": [ {
  "position_code": "QCA-001", "title": "Quality Control Analyst", "vacancies": 1, "vacant_since": "2026-10-20",
  "qualifications": [ { "type": "competency", "name": "Quality Assurance", "min_level": 3, "is_required": true } ],
  "qualified_employees": [ { "employee_code": "EMP012", "name": "Mark Cruz", "fit_percent": 82.5, "meets_required": true } ]
} ] }
```

### Q2. Learning catalogue — Planned

Published courses and active trainings, so HR1 can pick ids for R4.

```json
{ "data": [
  { "type": "course", "id": 7, "title": "Plant Safety Basics", "start_date": "2026-12-01", "end_date": "2026-12-05" },
  { "type": "training", "id": 3, "title": "Forklift Operation", "is_mandatory": true }
] }
```

### Q3. An employee's development record (for ESS) — Planned

```json
{ "employee_code": "EMP012",
  "goals": [ { "title": "Cut rework rate by 10%", "status": "active", "progress": 60, "due_date": "2026-12-31" } ],
  "courses": [ { "title": "Plant Safety Basics", "status": "completed", "completed_at": "2026-10-10T08:00:00Z", "certificate": true } ],
  "trainings": [ { "title": "Forklift Operation", "attended_sessions": 2, "exam_passed": true, "certificate": true } ],
  "competencies": [ { "name": "Quality Assurance", "level": 4, "certified": true } ],
  "recognition": { "total_points": 120, "badges": [ "Safety Champion" ] } }
```

### Q4. Performance results for compensation — Planned

Final results of a closed performance cycle. HR4 may pull this, or PDMS pushes the same data (S4).

```json
{ "cycle": { "id": 5, "name": "H2 2026", "start_date": "2026-07-01", "end_date": "2026-12-31", "status": "closed" },
  "data": [ { "employee_code": "EMP012", "overall_score": 88.5, "review_status": "completed",
              "kpi_attainment_percent": 94.2, "goals_completed": 4, "goals_total": 5 } ] }
```

`review_status` is one of `pending`, `self_review`, `manager_review`, `completed`.

### Q5. Analytics summary — Planned

```json
{ "from": "2026-10-01", "to": "2026-10-31",
  "average_review_score": 82.1, "reviews_completed": 40, "training_hours": 316,
  "trainings_completed": 58, "courses_completed": 33, "certificates_granted": 71,
  "critical_positions": 6, "positions_with_ready_successor": 4, "recognitions": 25 }
```

## 5. Endpoints PDMS calls (other systems host these)

PDMS sends a batch when the event happens and retries on failure. Each receiving group builds its endpoint (same rules as
section 2), issues PDMS a token, and confirms the path below. All are **Planned** on the PDMS side. Until then the
receiver can fetch the same data from section 3: S1 `training-sessions`, S2 `course-completions`,
S3 `succession-readiness`, S4 `performance-results`, S5 `recognition-awards`.

| # | Method and URL | Receiver | Flow | When PDMS sends |
|---|---|---|---|---|
| S1 | `POST https://wfm.archonnellincorporated.com/api/integrations/pdms/training-sessions` | HR2 | 9 | A training session is scheduled, changed or cancelled, and when attendance is taken |
| S2 | `POST https://hrms.archonnellincorporated.com/api/integrations/pdms/completions` | HR1 | 5 | A course or training is completed or a certificate is granted |
| S3 | `POST https://hrms.archonnellincorporated.com/api/integrations/pdms/succession-readiness` | HR1 | 14 | A candidate's readiness for a position changes |
| S4 | `POST https://payroll.archonnellincorporated.com/api/integrations/pdms/performance-results` | HR4 | 12 | A performance cycle is closed |
| S5 | `POST https://payroll.archonnellincorporated.com/api/integrations/pdms/recognition-awards` | HR4 | 13 (optional) | A recognition with points is approved, if points are paid out |

### S1. Training sessions and attendance → HR2

Lets HR2 count training as official time instead of absence. Key: `session_ref`.

```json
{ "records": [ {
  "session_ref": "PDMS-TS-24", "training_title": "Forklift Operation", "location": "Warehouse B",
  "start_time": "2026-11-20T01:00:00Z", "end_time": "2026-11-20T09:00:00Z", "status": "scheduled",
  "attendees": [ { "employee_code": "EMP012", "status": "present", "check_in": "2026-11-20T00:55:00Z" } ]
} ] }
```

Session `status`: `scheduled`, `ongoing`, `completed`, `cancelled`. Attendee `status`: `present`, `absent`, `late`, `excused`.

### S2. Completions and certificates → HR1

For the employee's 201 file and onboarding checklist. Key: `type` + `ref` + `employee_code`.

```json
{ "records": [ {
  "employee_code": "EMP031", "type": "course", "ref": "PDMS-C-7", "title": "Plant Safety Basics",
  "completed_at": "2026-12-05T09:00:00Z", "certificate_granted_at": "2026-12-05T10:00:00Z", "exam_percent": null
} ] }
```

`type` is one of `course`, `training`, `competency`.

### S3. Succession readiness → HR1

Key: `employee_code` + `position_code`. The promotion itself is recorded in HR1 and comes back through R2.

```json
{ "records": [ { "employee_code": "EMP012", "position_code": "PS-001", "readiness_level": "ready",
                 "match_score": 84.0, "updated_at": "2026-11-18T06:00:00Z" } ] }
```

`readiness_level` is one of `not_ready`, `high_potential`, `ready`.

### S4. Performance results → HR4

Same content as Q4, sent as `records` (one per employee) with the cycle on each row. Key: `cycle_id` + `employee_code`.

### S5. Recognition awards → HR4 (optional)

Key: `external_ref`.

```json
{ "records": [ { "employee_code": "EMP012", "title": "Safety Champion", "points": 50,
                 "recognized_at": "2026-11-15T03:00:00Z", "external_ref": "PDMS-R-88" } ] }
```

## 6. Next steps

1. Groups confirm their address (especially HR1 = `hrms`) and the paths in section 5.
2. The PDMS team hands each group the shared key (section 3); groups start sending with receive and reading with send.
3. PDMS applies the stored types in the plan's order: `employees` + `org-units` first (everything keys on employees and
   positions), then `enrollments`, then `leaves`. Each one is marked "Applied" in section 3 when it works.
