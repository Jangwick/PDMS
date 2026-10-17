# HRMS cluster integration outline

How the four subsystems of the Human Resource Management System (HRMS / HCM) cluster exchange data.
Checked against the PDMS code on 2026-10-17 (commit `fbf6d0a`). Anything about the other three subsystems is a
**proposed contract**: those systems are built by other groups and are not in this repository.

## 1. The cluster

The labels HR1–HR4 follow the order of the cluster sheet. The panel called Workforce Management "HR2", which matches
that order; confirm the other three labels with your class.

| Label | Group | Subsystem | Modules |
|---|---|---|---|
| HR1 | 5 | Recruitment & Onboarding + Core HR | Applicant Management, Recruitment Management, New Hire Onboarding, Core Human Capital Management (HCM), Employee Self-Service (ESS), Employee Records Management |
| HR2 | 8 | Workforce Management | Time and Attendance, Shift and Schedule Management, Timesheet Management, Leave Management, Workforce Analytics |
| HR3 | 1 | Performance & Development (**PDMS**, this repository) | Performance Management, Competency Management, Learning Management, Training Management, Succession Planning, Social Recognition |
| HR4 | 9 | Payroll & Benefits | Payroll Management, Compensation Planning, Claims and Reimbursement, HMO & Benefits Administration, HR Analytics Dashboard |

## 2. Who owns which data

Each kind of data has exactly one owner. Other subsystems keep a copy that the owner updates, and never edit it themselves.

| Data | Owner | Copied to |
|---|---|---|
| Employee master: `employee_code`, name, email, department, position, hire date, status, manager | HR1 Core HCM | HR2, HR3, HR4 |
| Organization: departments (`code`), job positions (`code`, title, level, headcount) | HR1 Core HCM | HR2, HR3, HR4 |
| Applicants, requisitions, offers, onboarding checklists | HR1 | — |
| 201 file / employee records (documents, certificates on file) | HR1 Employee Records | — |
| Schedules, shifts, attendance, lateness, timesheets, overtime, leave | HR2 | HR3 (monthly summary), HR4 (per pay period) |
| Performance reviews and KPI results, competency levels and skills, courses, trainings, exams, certificates, succession pools, recognition | HR3 PDMS | HR1, HR2, HR4 (the parts each needs, §4) |
| Position qualifications (competency, skill, training, tenure requirements) and vacancy readiness | HR3 PDMS | HR1 Recruitment |
| Pay, salary grades, compensation decisions, claims, HMO and benefit enrollments | HR4 | HR1 (status on the employee record) |

The shared key for a person is **`employee_code`**; for organization data it is the department `code` and the job position
`code` (both unique in PDMS today).

## 3. One way to connect (same pattern for every flow)

This is the pattern PDMS already uses for the HR2 feed, so the other groups can copy a working example
(`docs/INTEGRATION-HR2.md`, `app/Http/Controllers/IntegrationIngestController.php`).

1. **The receiver owns the endpoint.** Each subsystem exposes `POST /api/integrations/<sender>/<resource>` for data it receives.
2. **The receiver issues the sender a client token** (`Authorization: Bearer <token>`), stored hashed, with abilities per kind of
   data (e.g. `workforce:write`). Tokens are not user logins.
3. **Batches:** `{ "records": [ … ] }`, at most 500 rows, each row validated on its own; the reply is always
   `{ "accepted": n, "rejected": [ { "row": i, "reason": "…" } ] }`.
4. **Idempotent upserts** on the business key (+ period for summaries), so resending is safe.
5. **Formats:** dates `YYYY-MM-DD`, timestamps ISO 8601 in UTC, business time zone `Asia/Manila`, money as integer centavos.
6. **Limits and audit:** 120 requests per minute per client; every call, accepted or rejected, goes to the receiver's audit log.
7. **Fallback:** the same columns as a CSV file, imported by an Admin with a preview before commit.
8. **Pull for look-ups:** read-only `GET /api/integrations/<resource>` endpoints with a read ability, for screens that need
   another system's data on demand.

## 4. Data flows

Status: **Built** = working in PDMS today. **To build (PDMS)** = PDMS must add it. **Other team** = between other subsystems.

### HR1 Recruitment & Onboarding / Core HR

| # | From → To | What | When | Status |
|---|---|---|---|---|
| 1 | HR1 → HR2, HR3, HR4 | Employee master: create, update, transfer, promotion, resignation/termination | On every change, plus a nightly full sync | To build (PDMS): `POST /api/integrations/hr1/employees`. Today Admins create employees inside PDMS (`POST /employees`), which must stop once HR1 is live; a terminated employee is archived (PDMS already archives with `POST /employees/{id}/archive`) |
| 2 | HR1 → HR2, HR3, HR4 | Departments and job positions | On change, plus nightly | To build (PDMS): `POST /api/integrations/hr1/org-units`. PDMS keeps its own qualifications, vacancy count and sort order on top |
| 3 | HR3 → HR1 Recruitment | Vacant positions with qualifications and the employees who already qualify (internal candidates) | On demand | To build (PDMS): read access for a client token to what `GET /job-positions/vacant`, `/job-positions/{id}/qualifications` and `/job-positions/{id}/qualified-employees` already return to signed-in users |
| 4 | HR1 Onboarding → HR3 | Mandatory courses and trainings for a new hire | When the new hire's record is created | To build (PDMS): `POST /api/integrations/hr1/enrollments` (same rules as `POST /learning/enroll`) |
| 5 | HR3 → HR1 Onboarding, Employee Records | Course and training completions, exam results, certificates granted | When granted | To build (PDMS): outbound push to HR1's endpoint |
| 6 | HR1 ESS ↔ HR3 | An employee's own goals, trainings, courses, certificates, recognition | On demand | PDMS already has employee self-service pages; ESS links to them. Showing them inside ESS needs a read endpoint (to build) |
| 7 | HR1 → HR3 | User accounts for PDMS | With flow 1 | To build (PDMS): create the account with a temporary password and `must_change_password` (the same mechanism PDMS's Admin password reset uses) |

### HR2 Workforce Management

| # | From → To | What | When | Status |
|---|---|---|---|---|
| 8 | HR2 → HR3 | Monthly workforce summary per employee: scheduled days, present, absent, late count and minutes, overtime, leave days, unexcused absences, disciplinary actions | Monthly (any period works) | **Built**: `POST /api/integrations/hr2/workforce-records`, ability `workforce:write`, plus CSV import. Feeds the succession readiness basis (20 % of the score) and the ML features |
| 9 | HR3 → HR2 | Training sessions (start, end, location) and who attended | When a session is scheduled, changed, cancelled or its attendance is taken | To build (PDMS): outbound push, so HR2 counts training as official time instead of absence and shows it on the schedule |
| 10 | HR2 → HR4 | Attendance, lateness, overtime, night differential, approved leave with pay / without pay | Per payroll cut-off (e.g. 1–15 and 16–end of month) | Other team |
| 11 | HR2 → HR3 | Approved leave dates | On approval | Optional, to build (PDMS): avoid scheduling an employee into a training while on leave |

### HR3 Performance & Development (PDMS)

| # | From → To | What | When | Status |
|---|---|---|---|---|
| 12 | HR3 → HR4 Compensation Planning | Final review score and rating per employee per performance cycle, KPI attainment, goal completion | When a performance cycle closes | To build (PDMS): outbound push or a read endpoint by cycle |
| 13 | HR3 → HR4 Payroll | Recognition awards that carry money or points convertible to pay | When approved | Only if the company pays recognition; otherwise skip |
| 14 | HR3 → HR1 Core HCM | Succession outcomes: candidate ready for a position | When a candidate is marked ready | To build (PDMS). The promotion itself is recorded in HR1 and comes back through flow 1 |
| 15 | HR3 → HR4 Claims | Training costs to be reimbursed (fees, travel) | When a training ends | Optional, to build if PDMS starts recording training costs (it does not today) |

### HR4 Payroll & Benefits

| # | From → To | What | When | Status |
|---|---|---|---|---|
| 16 | HR4 → HR1 | Pay grade, salary changes, benefit and HMO enrollment status for the employee record | On change | Other team |
| 17 | HR1 → HR4 | Dependents and beneficiaries for HMO and benefits | On change | Other team |
| 18 | HR4 → Financial Management cluster (General Ledger, Disbursement) | Payroll journal and net pay disbursements | Per payroll run | Other cluster |

### Analytics

| # | From → To | What | When | Status |
|---|---|---|---|---|
| 19 | HR1, HR2, HR3, HR4 → HR4 HR Analytics Dashboard | Summary figures: headcount, turnover and time-to-hire (HR1); attendance rate and overtime (HR2); review score distribution, training hours, certifications, succession coverage, recognition (HR3); payroll cost (HR4) | Daily | To build (PDMS): `GET /api/integrations/analytics/summary?from=&to=` computed from what `/reports/dashboard` and `/reports/charts` already show |
| 20 | HR2 Workforce Analytics | Uses HR2's own data plus the employee master (flow 1) | — | Other team |

## 5. What PDMS has and lacks today

Has:
- One inbound integration (flow 8) with hashed client tokens, abilities, 120/min limit, per-row validation, idempotent upsert,
  audit of every call, and a CSV fallback (`POST /workforce-records/import/preview`, `POST /workforce-records/import`).
- `employee_code` (unique) on employees, and a unique `code` on departments and job positions, ready to be the shared keys.
- Archive (no deletes), which is how a terminated employee from HR1 should be handled.

Lacks:
- Any inbound feed from HR1. PDMS is still its own employee and organization master.
- Any outbound push. Every other PDMS API needs a signed-in PDMS user, so other systems cannot read from PDMS yet.
- A screen to manage integration clients. Tokens are created in `php artisan tinker` (the steps are in `docs/INTEGRATION-HR2.md`).

## 6. Suggested order of work for PDMS

1. Flows 1, 2 and 7 (employees, organization, accounts from HR1). Everything else keys on them.
2. Flow 9 (training schedule to HR2) and flow 12 (performance results to HR4): the two outputs other groups most depend on.
3. Flow 3 (vacancies and qualifications for recruitment) and flow 19 (analytics summary).
4. Flows 4 and 5 (onboarding enrollments and completions), then the optional ones (11, 13, 15).

## 7. To agree with the other groups

- The HR1/HR3/HR4 labels (only HR2 is confirmed by the panel).
- Each group's base URL and the token each group issues to the others.
- Payroll cut-off periods (flow 10) and the performance cycle dates (flow 12).
- Whether recognition is ever paid (flow 13) and whether PDMS should record training costs (flow 15).
- Whether a shared sign-in is wanted later. Today each subsystem has its own login; flow 7 creates PDMS accounts from HR1's data.
