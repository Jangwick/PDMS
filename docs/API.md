# PDMS API Reference

Base URL: `http://localhost:8000/api`

Authentication: `Authorization: Bearer <sanctum-token>`

## Public endpoints

| Method | Path | Description |
|---|---|---|
| `POST` | `/login` | Authenticate and receive a token, or `otp_required` with a `challenge` when the account needs an emailed code. Accounts flagged `must_change_password` get a token but must change the password before entering the app |
| `POST` | `/login/otp` | Complete the sign-in: `challenge` and the 6-digit `code`. Returns the user and token. 422 for a wrong code, 410 once the sign-in has expired or used its five tries |
| `POST` | `/login/otp/resend` | Email a fresh code for a waiting sign-in (`challenge`). 429 within 60 seconds of the last one |
| `GET`  | `/health` | Health check |

There is no public registration. Accounts are created by an Admin (`POST /users`, or `POST /employees` for an employee + login pair).

**Lockout.** Failed sign-in attempts are counted per sign-in email (lower case, whether or not an account uses it). The first five cost nothing, and each refusal says how many remain (`attempts_left`); the sixth locks sign-in for 5 minutes, the seventh for 10 and the eighth and every later one for 24 hours. A locked email is answered 429 with `retry_after` in seconds and a `Retry-After` header, even with the right password, and tries during a lock do not count. A wrong emailed code counts as a failed attempt. The count starts over after a completed sign-in or 24 hours without a failed attempt (`login_lockouts`). `php artisan pdms:unlock <sign-in email>` lifts a lock.

**Sign-in codes.** Every account with the `Admin` role signs in through an emailed 6-digit code unless the mode is `off` — `off` means off for everyone (the no-mailer bypass). In every other mode `PDMS_LOGIN_OTP` governs only the non-admins: `admins` (default) nobody else, `bound` the accounts that have a verification email attached (`users.otp_email`), `all` everyone — with the code going to the attached email or else to the sign-in email. Attaching an email changes neither the sign-in email nor the password: `php artisan pdms:otp-email <sign-in email> <where codes go>` (leave the second out to detach). For such an account `POST /login` answers `{otp_required, challenge, sent_to, expires_in}` and no token; the code is valid for 10 minutes and works once. Only hashes of the challenge and the code are stored (`login_challenges`). If the email cannot be sent the sign-in answers 502 and nothing is kept. Sending needs a real mailer (`MAIL_*`).

**Passwords.** New passwords (`POST /change-password`, admin-created accounts, admin resets) must be 12+ characters with upper- and lower-case letters, a number and a symbol, must not contain the user's name or email local part, and must not repeat any of the user's last 5 passwords (`password_histories`). Changing a password revokes the account's other tokens, emails a notice, writes an audit entry, and stamps `users.password_changed_at`. Admin resets issue a temporary password, force `must_change_password`, and revoke all of the account's tokens.

## Auth

| Method | Path | Description |
|---|---|---|
| `GET`  | `/profile` | Get authenticated user, roles, permissions, token |
| `PUT`  | `/profile` | Update name; an `email` change also needs `current_password` and answers `email_confirmation_required` with a `challenge` — the address changes only after `POST /profile/email/confirm` |
| `POST` | `/profile/email/confirm` | `challenge` + 6-digit `code` sent to the new address; applies the email change and notifies the old address |
| `GET`  | `/profile/security` | Two-step status and destination, `password_changed_at`, active session count, `must_change_password` |
| `POST` | `/change-password` | `current_password` + `password` (policy + `password_confirmation`); signs out other devices |
| `POST` | `/logout` | Revoke current token |
| `POST` | `/logout-others` | Revoke every token but the current one |
| `POST` | `/refresh` | Refresh token |
| `GET`  | `/user` | Authenticated user from Sanctum |

## Users (Admin)

| Method | Path | Description |
|---|---|---|
| `GET`  | `/users` | List accounts with roles and status (`active`/`locked`/`deactivated`); `?search=`, `?archived=` |
| `POST` | `/users` | Create an account with `roles[]`; omit `password` to get a `temporary_password` (shown once) that forces a change at first sign-in |
| `PUT`  | `/users/{id}` | Update name and/or roles |
| `POST` | `/users/{id}/reset-password` | Issue a temporary password (shown once), force a change, revoke the account's tokens |
| `POST` | `/users/{id}/unlock` | Lift a sign-in lock (`LoginLockout`) |
| `PUT`  | `/users/{id}/otp-email` | Attach or clear the verification email (`otp_email`, null detaches) |
| `POST` | `/users/{id}/archive` | Deactivate the account (422 for your own) |
| `POST` | `/users/{id}/restore` | Reactivate a deactivated account |

## Archiving

Deletes were replaced by archives (panel revisions, Phase 1). Every business resource answers `POST /<resource>/{id}/archive` (Admin; optional JSON `reason` up to 255 chars) and `POST /<resource>/{id}/restore` (Admin only). Every list endpoint takes `?archived=0|1|all` — `0` (default) hides archived rows, `1` lists only archived ones, `all` lists both. Archived rows carry `archived_at`, `archived_by` and `archive_reason` fields.

An archived row is invisible everywhere else: `GET`/`PUT`/`PATCH` on it answer 404, it is dropped from counts, summaries, reports, charts, pickers and AI suggestions, and its children hide with it (a course takes its modules, lessons, materials and enrollments; a training its sessions; a category its competencies). Creating children under an archived parent answers `422` ("This course is archived."). Archiving an employee also deactivates the linked login (sign-in answers `403 This account is deactivated.`); restoring reverses both. Every archive and restore is written to the audit log as `archived`/`restored` with the reason.

Real deletes remain only where a row is meant to vanish: `DELETE /notifications/{id}`, the certificate revocations, and `DELETE /successors/candidate/{id}` (which internally archives the pool row).

## Dashboard & reports

| Method | Path | Description |
|---|---|---|
| `GET`  | `/reports/dashboard` | Dashboard counts (`counts.vacant_positions`, `counts.open_vacancies` included) and average performance score; `positions_vacancies` ([{label, headcount, vacancies}]) also lands here and on `/reports/charts` |

## Employees, departments, job positions

| Method | Path | Description |
|---|---|---|
| `GET`  | `/departments` | List departments |
| `POST` | `/departments` | Create department |
| `GET`  | `/departments/{id}` | Get department |
| `PUT`  | `/departments/{id}` | Update department |
| `POST` | `/departments/{id}/archive` | Archive department (Admin; body may carry `reason`) |
| `POST` | `/departments/{id}/restore` | Restore department (Admin only) |
| `GET`  | `/job-positions` | List job positions |
| `POST` | `/job-positions` | Create job position |
| `GET`  | `/job-positions/{id}` | Get job position |
| `PUT`  | `/job-positions/{id}` | Update job position |
| `POST` | `/job-positions/{id}/archive` | Archive job position (Admin; body may carry `reason`) |
| `POST` | `/job-positions/{id}/restore` | Restore job position (Admin only) |
| `GET`  | `/job-positions/vacant` | Positions with `vacancies > 0`, each with its `qualifications` (any role) |
| `GET`  | `/job-positions/{id}/qualified-employees` | Every active employee scored against the position's qualifications (Admin only) |
| `POST` | `/job-positions/{id}/successor-candidates` | `{employee_id}` — creates the succession position if missing (urgency from `vacant_since` age) and pools the employee (Admin; 201 new, 200 already there) |
| `GET`  | `/job-positions/{id}/qualifications` | The position's qualifications (Admin; `?archived`) |
| `POST` | `/job-positions/{id}/qualifications` | Add a qualification (Admin) |
| `PUT`  | `/position-qualifications/{id}` | Update a qualification (Admin) |
| `POST` | `/position-qualifications/{id}/archive` / `restore` | Archive/restore a qualification (Admin) |
| `GET`  | `/employees` | List employees |
| `POST` | `/employees` | Create employee |
| `GET`  | `/employees/{id}` | Get employee |
| `PUT`  | `/employees/{id}` | Update employee |
| `POST` | `/employees/{id}/archive` | Archive employee — also deactivates the linked login (Admin; body may carry `reason`) |
| `POST` | `/employees/{id}/restore` | Restore employee and reactivate the login (Admin only) |

**Vacancies and qualifications.** A position carries `headcount`, `vacancies`, `vacant_since`, `education_requirement` and `experience_years_required`; it is *vacant* when `vacancies > 0` (`is_vacant`). `position_qualifications` rows have a `type` (`competency` | `skill` | `training` | `certification` | `education` | `experience` | `other`), the matching ref (`competency_id`/`skill_id`/`training_id` as required by type), `min_level` 1–5 for competency/skill, `is_required` and `weight` 1–5. The qualified-employees list scores every active employee through `PositionFitService`: each item is `met`, `unmet` or `manual_check` (education/other — nothing on the employee to check against); `required_met`/`required_total` is the "Meets requirements (n/m)" number and `fit_percent` the weighted score over auto-checkable items. Manual-check items are excluded from that denominator but counted in `manual_checks` for human review.

## Goals & KPIs

| Method | Path | Description |
|---|---|---|
| `GET`  | `/goals` | List goals |
| `POST` | `/goals` | Create goal |
| `GET`  | `/goals/{id}` | Get goal |
| `PUT`  | `/goals/{id}` | Update goal |
| `POST` | `/goals/{id}/archive` | Archive goal (Admin; body may carry `reason`) |
| `POST` | `/goals/{id}/restore` | Restore goal (Admin only) |
| `POST` | `/goals/{id}/updates` | Add progress update |
| `GET`  | `/kpis` | List KPIs |
| `POST` | `/kpis` | Create KPI |
| `GET`  | `/kpis/{id}` | Get KPI |
| `PUT`  | `/kpis/{id}` | Update KPI |
| `POST` | `/kpis/{id}/archive` | Archive KPI (Admin; body may carry `reason`) |
| `POST` | `/kpis/{id}/restore` | Restore KPI (Admin only) |
| `POST` | `/kpis/{id}/measurements` | Add KPI measurement (manual KPIs only; 422 for a sourced KPI) |
| `POST` | `/kpis/{id}/recalculate` | Admin: recalculate a sourced KPI for every employee it applies to |
| `POST` | `/kpis/{id}/employees/{employeeId}/insight` | AI note on that employee's current value. Stored and reused; send `refresh: true` to regenerate. Admin, or the employee themselves. Throttled to 10 per minute. |
| `POST` | `/kpis/suggestions` | Admin: propose automatic KPIs for `department_id` (omit for the whole organisation). Creates nothing. Throttled to 10 per minute. |
| `POST` | `/kpis/ask` | Admin: answer a `question` (max 500 characters) about the KPIs; optional `history` of up to 8 `{role, content}` turns. Read only, stores nothing. Throttled to 10 per minute. |

**Goals: people and tasks.** `POST /goals` and `PUT /goals/{id}` accept `assignee_ids` (the other employees involved; they see the goal and are notified) and `tasks` (`[{id?, title, employee_id?}]`, the whole list each time: a row with an `id` is updated, one without is created, the rest are removed). A task's `employee_id` must be one of the involved employees; anything else, or none, means the goal's owner. `PUT /goals/{id}/tasks/{taskId}` with `is_done` ticks a task: Admins and the owner may tick any task, an involved employee only their own (403 otherwise). A goal with tasks takes its progress from them, the share that is done, written as a progress update so status and the goal KPIs follow; `POST /goals/{id}/updates` answers 422 for such a goal. `weight` (0 to 100) is the goal's urgency: the app offers Low (25), Medium (50) and High (75), and it is also how much the goal counts in the Goal progress KPI.

**KPI sources.** `POST /kpis` accepts `source`: `manual` (default) or one of `goals.progress`, `goals.completed`, `competency.avg_level`, `learning.courses_completed`, `learning.lessons_completed`, `training.attendance_rate`. A sourced KPI takes its unit from the source, cannot change source or frequency later, and gets one measurement per employee per period (`measured_at` is the period start; the current period's row is the current value), calculated when the module's records change and on the first read of a new period. `GET /kpis` returns the list as `sources`, plus `current_average` and `current_count` on sourced KPIs for an Admin. Non-admins only ever receive their own measurements. The insight endpoint calls the Gemini Interactions API; it returns 503 when `PDMS_GEMINI_API_KEY` is not set or rejected, 429 when the model is busy, 409 when the value changed while the note was being written, and 404 when the employee has no current value. A 429 whose message says the daily request limit was reached is the Gemini key's own quota (20 requests a day on the free tier), not a busy model. See [ADR-005](ADRs/ADR-005-llm-for-kpi-narrative.md).

**Direction.** A KPI's `direction` is `higher` (default) or `lower`. A `lower` KPI (a cost, a response time) is met by staying at or under its target; sourced KPIs are always `higher`. Changing the target or the direction clears the stored AI notes.

**Forecast.** `GET /kpis/{id}` returns `forecasts`, keyed by employee id: `periods`, `trend_per_period`, `projected_next`, `projected_percent_of_target` and `at_risk`. It is a straight line through the employee's last six values (`KpiForecast`), so an employee with fewer than three values has none. `at_risk` means the projected value misses the target. The AI note receives the same forecast and words it as "on the current trend".

**Suggestions.** `POST /kpis/suggestions` returns `proposals` for every source the department does not track yet and has records for: `source`, `label`, `module`, `unit`, `current_average`, `employees_measured`, `target_value` (the next step above the average: a multiple of five for percentages, half a level for proficiency), `frequency`, `name` and `rationale`. The numbers are calculated in PHP; the model only writes `name` and `rationale`. When the model is unavailable the proposals still arrive with plain wording, `ai_written: false` and the reason in `ai_message`. The Admin accepts one by saving it through `POST /kpis`.

**Questions.** `POST /kpis/ask` sends the model every active KPI with each employee's current value, attainment and forecast. Employees are sent as references (`Employee#12`); names typed in the question or carried in `history` are swapped for references before sending and swapped back in the `answer`, so no name leaves the server. Errors are the same as for the insight endpoint.

## Performance reviews & feedback

| Method | Path | Description |
|---|---|---|
| `GET`  | `/performance-reviews` | List reviews |
| `POST` | `/performance-reviews` | Create review |
| `GET`  | `/performance-reviews/{id}` | Get review |
| `PUT`  | `/performance-reviews/{id}` | Update review |
| `POST` | `/performance-reviews/{id}/archive` | Archive review (Admin; body may carry `reason`) |
| `POST` | `/performance-reviews/{id}/restore` | Restore review (Admin only) |
| `POST` | `/performance-reviews/{id}/assessors` | Add assessor |
| `POST` | `/performance-reviews/{id}/feedbacks` | Submit feedback |
| `GET`  | `/feedbacks` | List feedback |
| `POST` | `/feedbacks` | Create feedback |
| `GET`  | `/feedbacks/{id}` | Get feedback |
| `PUT`  | `/feedbacks/{id}` | Update feedback |
| `POST` | `/feedbacks/{id}/archive` | Archive feedback (Admin; body may carry `reason`) |
| `POST` | `/feedbacks/{id}/restore` | Restore feedback (Admin only) |

## Access rules

There are two roles, `Admin` and `Employee`. Every write that changes shared data is Admin only (403 otherwise).

Row-level rules are enforced in the controllers, not in the database: the API connects to PostgreSQL as one privileged role, which bypasses row level security. RLS is enabled on every table with no policies, which only closes Supabase's public Data API. `tests/Feature/EmployeeAccessTest.php` calls every GET route as an employee and fails if any returns another employee's records.

| An employee can read | Rule |
|---|---|
| Their own goals, reviews, assessments, enrollments, lesson progress, attendance, evaluations, certificates, KPI values, career plans, notifications, AI analysis | Own rows only; someone else's id answers 403 |
| Feedback | Only what they wrote or received |
| Catalogues: courses, trainings and sessions, competencies, departments, job positions, badges, KPIs, the recognition feed, report totals | Shared |
| Employee directory (`/employees`) | Name, department, position, email; a colleague's assessments are left out |
| Succession positions | The positions only; the candidates are for Admins |
| `/successors`, `/combined/*`, `/ai/successor/...`, `/audit-logs`, `/employees/export`, `/learning/courses/{id}/enrollments` | Admin only |

## Competencies

| Method | Path | Description |
|---|---|---|
| `GET`  | `/competency-categories` | List categories |
| `POST` | `/competency-categories` | Create category |
| `GET`  | `/competency-categories/{id}` | Get category |
| `PUT`  | `/competency-categories/{id}` | Update category |
| `POST` | `/competency-categories/{id}/archive` | Archive category (Admin; body may carry `reason`) |
| `POST` | `/competency-categories/{id}/restore` | Restore category (Admin only) |
| `GET`  | `/competencies` | List competencies (includes `level_criteria`) |
| `POST` | `/competencies` | Create competency — optional `criteria[]` rows `{level, label, criteria, evidence_examples}`; activating requires all 5 non-empty |
| `GET`  | `/competencies/{id}` | Get competency |
| `PUT`  | `/competencies/{id}` | Update competency — `criteria[]` upserts by level, never duplicates |
| `POST` | `/competencies/{id}/archive` | Archive competency (Admin; body may carry `reason`) |
| `POST` | `/competencies/{id}/restore` | Restore competency (Admin only) |
| `GET`  | `/skills` | List skills — `?competency_id`, `?is_active`, `?search`, `?archived` |
| `POST` | `/skills` | Create skill under a competency (Admin) |
| `GET`  | `/skills/{id}` | Get skill |
| `PUT`  | `/skills/{id}` | Update skill (Admin) |
| `POST` | `/skills/{id}/archive` | Archive skill (Admin; body may carry `reason`) |
| `POST` | `/skills/{id}/restore` | Restore skill (Admin only) |
| `GET`  | `/employee-skills` | List skill assessments — `?employee_id`, `?skill_id`, `?competency_id`, `?archived` (Admin sees all; employee sees own) |
| `POST` | `/employee-skills` | Assess an employee skill — `level` 1–5, `evidence` required min 10 (Admin) |
| `PUT`  | `/employee-skills/{id}` | Update assessment (Admin) |
| `POST` | `/employee-skills/{id}/archive` | Archive assessment (Admin; body may carry `reason`) |
| `POST` | `/employee-skills/{id}/restore` | Restore assessment (Admin only) |
| `GET`  | `/competency-profiles` | List competency profiles |
| `POST` | `/competency-profiles` | Create profile — `notes` is the required evidence (min 10 chars); `suggested_level` optional |
| `GET`  | `/competency-profiles/{id}` | Get profile |
| `GET`  | `/competency-profiles/employee/{id}` | Profile for employee |
| `PUT`  | `/competency-profiles/{id}` | Update profile |
| `POST` | `/competency-profiles/{id}/archive` | Archive profile (Admin; body may carry `reason`) |
| `POST` | `/competency-profiles/{id}/restore` | Restore profile (Admin only) |
| `POST` | `/competency-profiles/{id}/certificate` | Grant a certificate of competency (Admin only; 422 below level 4) |
| `DELETE` | `/competency-profiles/{id}/certificate` | Revoke the certificate (Admin only) |
| `GET`  | `/competency-profiles/{id}/certificate` | Certificate data (the assessed employee or Admin only; 404 until granted) |

**Certificates of competency.** An Admin may grant one for an assessment at proficiency level 4 (Advanced) or 5 (Expert); it is never automatic. The grant is stored on the assessment (`certified_at`, `certified_by`), the employee is notified, and changing the assessment's level clears it so it has to be granted again. The number is `AN-C-<year certified>-<assessment id, 6 digits>` and the printable page is the frontend route `/certificates/competency/{assessmentId}`. The certificate payload includes `level_criteria` — the criteria row for the certified level — so the printed page shows what the level means.

**Competency assessments.** `notes` on a profile create/update is the written evidence for the assessed level and is required (min 10 chars). Each save stamps `criteria_version` (a hash of the competency's current criteria) so later criteria edits do not rewrite assessment history. `suggested_level` — normally the rounded average of the employee's skill levels for that competency — may be submitted alongside the chosen `level`; the difference between the two is preserved.

## Learning

| Method | Path | Description |
|---|---|---|
| `GET`  | `/courses` | List courses |
| `POST` | `/courses` | Create course |
| `GET`  | `/courses/{id}` | Get course |
| `PUT`  | `/courses/{id}` | Update course |
| `POST` | `/courses/{id}/archive` | Archive course — its modules, lessons, materials and enrollments hide too (Admin; body may carry `reason`) |
| `POST` | `/courses/{id}/restore` | Restore course and its children (Admin only) |
| `GET`  | `/courses/{id}/modules` | List modules |
| `POST` | `/courses/{id}/modules` | Add module (`title`; it is placed after the existing ones) |
| `POST` | `/courses/{id}/modules/{moduleId}/materials` | Admin: add a learning material, either a `file` upload (multipart) or a video `url` |
| `POST` | `/courses/{id}/modules/{moduleId}/archive` | Archive a module (Admin; body may carry `reason`) |
| `POST` | `/courses/{id}/modules/{moduleId}/restore` | Restore a module (Admin only) |
| `POST` | `/courses/{id}/modules/{moduleId}/materials/{materialId}/archive` | Archive a material (Admin; body may carry `reason`) |
| `POST` | `/courses/{id}/modules/{moduleId}/materials/{materialId}/restore` | Restore a material (Admin only) |
| `POST` | `/courses/{id}/modules/{moduleId}/lessons/{lessonId}/archive` | Archive a lesson (Admin; body may carry `reason`) |
| `POST` | `/courses/{id}/modules/{moduleId}/lessons/{lessonId}/restore` | Restore a lesson (Admin only) |
| `GET`  | `/learning/materials/{materialId}/download` | Download an uploaded material (any signed-in user) |
| `GET`  | `/learning/courses` | Available courses |
| `POST` | `/learning/enroll` | Enroll in a course |
| `POST` | `/learning/complete-lesson` | Mark lesson complete. Learner or Admin only; the lesson must belong to the enrollment's course. Completing the last lesson completes the course and notifies the learner. |
| `GET`  | `/learning/progress` | Learning progress (learner or Admin only) |
| `GET`  | `/learning/enrollments` | Enrollments. Non-admins only receive their own. |
| `GET`  | `/learning/courses/{id}/enrollments` | Everyone enrolled in a course with lessons completed, progress percent and certificate state (Admin only) |
| `GET`  | `/learning/courses/{id}/attendance` | The course's attendance sheet: enrolled employees and every mark logged, by session day (Admin only) |
| `POST` | `/learning/courses/{id}/attendance` | Log or correct one daily session: `session_date` (`Y-m-d`) and `records` of `employee_id` + `status` (`present`, `late`, `absent`, `excused`). Admin only; 422 for a future day, a day outside the course, or an employee who is not enrolled |
| `POST` | `/learning/enrollments/{id}/certificate` | Grant the certificate (Admin only; 422 with the reason while something is missing) |
| `DELETE` | `/learning/enrollments/{id}/certificate` | Revoke the certificate (Admin only) |
| `GET`  | `/learning/enrollments/{id}/certificate` | Certificate data (learner or Admin only; 404 until granted) |
| `POST` | `/learning/enrollments/{id}/archive` | Archive an enrollment (Admin; body may carry `reason`) |
| `POST` | `/learning/enrollments/{id}/restore` | Restore an enrollment (Admin only) |

**Course duration.** `duration_minutes` is not entered: whenever a course has a daily time slot it is set to the length of that session on save. A course certificate reports the total over all days.

**Course schedule.** A course may have `start_date`, `end_date` and a daily time slot (`session_start_time`, `session_end_time`, sent as `HH:MM`). There is then a session every day in that range; the days are derived in the frontend (`courseSessionDays`), not stored. Attendance for a session is kept in `course_attendances`, keyed by course, employee and day; full attendance is one of the conditions for the certificate (see Certificates below). `has_ended` on every course is true once the last session on the end date is over, or the end date itself when there is no time slot. These are clock times at the office, so they are read in `PDMS_TIMEZONE` (default `Asia/Manila`), not in UTC.

**Module materials.** Every module in a course payload carries `materials`: `id`, `type` (`file` or `link`), `title`, `url`, `file_name`, `mime_type`, `size_bytes`. Files may be PDF, Word, PowerPoint, Excel, CSV, text, PNG, JPEG, GIF or ZIP, up to 4 MB (the hosted platform refuses request bodies over 4.5 MB). Their bytes are stored in the `module_materials` table, since the hosted server has no lasting file system, and are only ever sent by the download endpoint, always as an attachment. A link must be an `http` or `https` address.

**Certificates.** Completing a course does not issue a certificate on its own: an Admin grants it from the course's enrolled-employees list, and the learner is notified then. A course with dates asks for three things: its last session is over (`has_ended`), every lesson is completed, and the employee was marked present or late at every daily session; a dated course with no lessons is finished by attending it, and the grant then marks the enrollment completed. A course without dates can be certified as soon as it is completed. `GET /learning/courses/{id}/enrollments` returns `sessions_total` and, per enrollment, `certificate_blocker`: null when the certificate can be granted, otherwise the reason, which is also the 422 message of the grant. The same list offers a CSV summary of every enrolled employee's progress. There is no certificates table; the grant is stored on the enrollment (`certificate_granted_at`, `certificate_granted_by`). The number is `AN-<year completed>-<enrollment id, 6 digits>` and the date is the first completion, which later lesson re-marks do not change. The branded, printable page is the frontend route `/certificates/{enrollmentId}`. Training certificates are described under Training below.

## Training

| Method | Path | Description |
|---|---|---|
| `GET`  | `/trainings` | List trainings |
| `POST` | `/trainings` | Create training |
| `GET`  | `/trainings/{id}` | Get training |
| `PUT`  | `/trainings/{id}` | Update training |
| `POST` | `/trainings/{id}/archive` | Archive training — its sessions hide too (Admin; body may carry `reason`) |
| `POST` | `/trainings/{id}/restore` | Restore training and its sessions (Admin only) |
| `GET`  | `/trainings/{id}/sessions` | List sessions |
| `POST` | `/trainings/{id}/sessions` | Add session (422 on an archived training) |
| `POST` | `/trainings/{id}/sessions/{sessionId}/archive` | Archive a session (Admin; body may carry `reason`) |
| `POST` | `/trainings/{id}/sessions/{sessionId}/restore` | Restore a session (Admin only) |
| `GET`  | `/training-sessions` | List training sessions |
| `POST` | `/training-sessions` | Create training session |
| `GET`  | `/training-sessions/{id}` | Get session |
| `PUT`  | `/training-sessions/{id}` | Update session |
| `POST` | `/training-sessions/{id}/archive` | Archive session (Admin; body may carry `reason`) |
| `POST` | `/training-sessions/{id}/restore` | Restore session (Admin only) |
| `POST` | `/training-sessions/{id}/attendance` | Mark attendance |
| `GET`  | `/training-certificates` | Training certificates the caller has earned |
| `GET`  | `/training-attendance/{id}/certificate` | Certificate data for one attendance record (attendee or Admin only; 404 until granted) |
| `POST` | `/training-attendance/{id}/certificate` | Grant the certificate (Admin only; 422 unless the employee attended and the session has ended) |
| `DELETE` | `/training-attendance/{id}/certificate` | Revoke the certificate (Admin only) |
| `GET`  | `/training-sessions/{id}/attendees` | Get attendees |
| `POST` | `/training-sessions/{id}/evaluations` | Submit evaluation |

**Training certificates.** Never automatic. A session runs from `start_time` to `end_time`, which may be weeks apart. An employee marked `present` or `late` is *eligible* once the session has ended (`has_ended` on every session: the end has passed and it is not cancelled); the Admin then grants the certificate, and the employee is notified. Marking the employee absent or excused afterwards takes the certificate back. The grant is stored on the attendance row (`certificate_granted_at`, `certificate_granted_by`); certificates earned under the old automatic rule were kept as granted. The number is `AN-T-<year of the session>-<attendance id, 6 digits>` and the date is the session's end. The printable page is the frontend route `/certificates/training/{attendanceId}`.

`GET /trainings` returns each session's attendees (an employee only gets their own row), which the Training page shows in its "Sessions & attendees" modal. Once a session has ended the modal shows an attendance summary and a CSV download, built in the browser from that payload.

Session times are sent as exact instants (ISO 8601 with a zone). Sessions saved before 2026-10-02 hold clock times with no zone and display shifted by the viewer's UTC offset.

## Trainers

| Method | Path | Description |
|---|---|---|
| `GET`  | `/trainers` | List trainer profiles — `?search`, `?archived` (Admin only) |
| `POST` | `/trainers` | Create the account and profile in one step (Admin only). Omit `password` to generate a temporary one, returned once as `temporary_password` and forcing a change at first sign-in; `employee_id` links an internal trainer, `is_external` marks an outside one |
| `GET`  | `/trainers/{id}` | Profile with the account, linked employee and assigned trainings/courses (Admin only) |
| `PUT`  | `/trainers/{id}` | Update profile fields and the account name (Admin only) |
| `POST` | `/trainers/{id}/archive` | Archive the profile (Admin; body may carry `reason`) |
| `POST` | `/trainers/{id}/restore` | Restore the profile (Admin only) |
| `GET`  | `/trainers/me/schedule` | The signed-in trainer's sessions — training sessions plus dated course ranges — `?format=csv` downloads it (Trainer only) |
| `GET`  | `/trainers/me/dashboard` | `{today_sessions, week_sessions, trainees_to_grade, pass_rates}` for the signed-in trainer |

**The Trainer role.** A trainer sees only what they are assigned to: `GET /trainings`, `/courses`, their sessions and attendance are filtered to rows where `trainer_id` is their user id; another trainer's rows answer 404 on read and 403 on write. Trainers may edit their own trainings/courses (but never `trainer_id` — assignment is Admin-only), manage modules/lessons/materials on their own courses, and mark attendance on their own sessions. `GET /employees` answers name-only rows for them (attendance and grading pickers); every Admin surface stays forbidden. `trainings.trainer` free text remains as the display fallback when no account is linked.

## Exams

One engine for trainings and courses: an exam's `examinable` is a `training` or `course` (the API spells the type in lowercase).

| Method | Path | Description |
|---|---|---|
| `GET`  | `/exams` | List — `?training_id`, `?course_id`, `?archived`. Employees see only published exams they are eligible for, in the availability window, with their own attempt summary |
| `POST` | `/exams` | Create (Admin or the trainer who owns the parent): `title`, `passing_percent` 1–100, `time_limit_minutes`, `max_attempts` (default 2), `shuffle_questions`, `available_from`/`until`, `is_published` |
| `GET`  | `/exams/{id}` | Staff get the exam with questions incl. correct answers; eligible employees get the published exam without `correct` plus their attempts |
| `PUT`  | `/exams/{id}` | Update fields incl. `is_published` — publishing an exam with no questions answers 422 |
| `POST` | `/exams/{id}/archive` / `restore` | Archive/restore (Admin or owning trainer; archive body may carry `reason`) |
| `POST` | `/exams/{id}/questions` | Add a question — `type` `multiple_choice`/`multiple_select`/`true_false`/`short_answer`, `options` `[{key,text}]`, `correct`, `points`, `explanation` |
| `PUT`/`DELETE` | `/exam-questions/{id}` | Edit or remove a question (hard delete — questions are exam children) |
| `POST` | `/exams/{id}/questions/reorder` | `{order: [question ids]}` rewrites `sort_order` |
| `POST` | `/exams/{id}/attempts` | Start (or resume the in-progress) attempt — 422 unless eligible: enrolled in the course, or present/late at ≥1 session of the training; published, in window, under `max_attempts` |
| `GET`  | `/exam-attempts/{id}` | The attempt with questions (no `correct`) and saved answers; graded attempts add per-question feedback |
| `PUT`  | `/exam-attempts/{id}` | Autosave `answers` (the frontend sends every 15 s); 422 `Time limit exceeded` once `started_at + time_limit_minutes` has passed — the submit below still scores what was saved |
| `POST` | `/exam-attempts/{id}/submit` | Score now: mc/tf exact match, multiple_select all-or-nothing, short answers auto-match case-insensitively against accepted answers; unmatched short answers leave the attempt `submitted` for grading, otherwise it lands `graded` with `percent`/`passed` |
| `POST` | `/exam-attempts/{id}/grade` | Human grading (Admin or owning trainer): `{marks: [{question_id, points}]}` must cover every pending question and may override auto scores; recomputes percent/passed |
| `GET`  | `/exams/{id}/results` | `{rows, summary:{taken, submitted, graded, passed, pass_rate, average_percent}}`; `?format=csv` downloads it (Admin or owning trainer) |
| `GET`  | `/exams/{id}/grading` | The pending queue: submitted attempts with their short answers and the accepted answers to compare against |

**Exams and certificates.** When a training or course has a published exam, its certificate requires a passed attempt on **every** published exam — the roster's `certificate_blocker` and the grant's 422 say `Exam not passed yet`. Enrolled/roster and attendee payloads carry `exam_status`: `passed` | `failed` | `not_taken` (null when the parent has no published exam). The old unused `quizzes` table is gone.

## Recognition

| Method | Path | Description |
|---|---|---|
| `GET`  | `/badges` | List badges |
| `POST` | `/badges` | Create badge |
| `GET`  | `/badges/{id}` | Get badge |
| `PUT`  | `/badges/{id}` | Update badge |
| `POST` | `/badges/{id}/archive` | Archive badge (Admin; body may carry `reason`) |
| `POST` | `/badges/{id}/restore` | Restore badge (Admin only) |
| `GET`  | `/recognitions` | List recognitions |
| `POST` | `/recognitions` | Create recognition |
| `GET`  | `/recognitions/{id}` | Get recognition |
| `PUT`  | `/recognitions/{id}` | Update recognition |
| `POST` | `/recognitions/{id}/archive` | Archive recognition (Admin; body may carry `reason`) |
| `POST` | `/recognitions/{id}/restore` | Restore recognition (Admin only) |
| `POST` | `/recognitions/{id}/approve` | Approve recognition |
| `POST` | `/recognitions/{id}/reject` | Reject recognition |

**Granting.** `POST /recognitions` with `status: approved` and a `badge_id` or a `recognition_category_id` grants that award to `to_employee_id` in one step: `title` and `points` default to the award's own, `from_employee_id` to the Admin's employee profile (422 if the account has none), and it is approved on the spot. A badge may be granted without a category. `GET /recognitions?mine=1` lists what the caller received, and `GET /employees/{id}` returns the approved ones as `awards`, which is what the profile and the dashboard show.

## Succession

| Method | Path | Description |
|---|---|---|
| `GET`  | `/succession-positions` | List critical positions |
| `POST` | `/succession-positions` | Create position |
| `GET`  | `/succession-positions/{id}` | Get position |
| `PUT`  | `/succession-positions/{id}` | Update position |
| `POST` | `/succession-positions/{id}/archive` | Archive position (Admin; body may carry `reason`) |
| `POST` | `/succession-positions/{id}/restore` | Restore position (Admin only) |
| `GET`  | `/succession-positions/{id}/match` | Match candidates |
| `GET`  | `/successors` | List successors |
| `POST` | `/successors` | Create successor record |
| `POST` | `/successors/candidate` | Add candidate |
| `GET`  | `/successors/{id}` | Get successor |
| `PUT`  | `/successors/{id}` | Update successor |
| `PUT`  | `/successors/{id}/readiness` | Update readiness (Admin; picking a level different from `basis.level` needs `override_reason`, matching clears it) |
| `POST` | `/successors/{id}/recalculate-readiness` | Compute and store the readiness basis (Admin) |
| `POST` | `/successors/{id}/archive` | Archive a candidate row (Admin; body may carry `reason`) |
| `POST` | `/successors/{id}/restore` | Restore a candidate row (Admin only) |
| `DELETE` | `/successors/candidate/{id}` | Remove candidate (archives the pool row; restorable) |
| `GET`  | `/career-plans` | List career plans |
| `POST` | `/career-plans` | Create career plan (Admin). Fields: `employee_id`, `title`, `objectives`, `target_job_position_id`, `status` (`active`, `completed`, `cancelled`), `progress` (0-100) |
| `GET`  | `/career-plans/{id}` | Get career plan |
| `PUT`  | `/career-plans/{id}` | Update career plan |
| `POST` | `/career-plans/{id}/archive` | Archive career plan (Admin; body may carry `reason`) |
| `POST` | `/career-plans/{id}/restore` | Restore career plan (Admin only) |

When `PDMS_AI_DRIVER` resolves `ml` and a committed M1 model exists, the basis also carries `rule_level` plus an `ml` block — `{level, probabilities, model_version, accuracy, top_features}` — and the suggested `level` is the model's class. Every ML suggestion is logged to `ml_predictions`; when the Admin then stores a level, `followed` records whether the decision matched.

**Readiness basis.** `recalculate-readiness` stores a transparent `basis` JSON on the pool row (`basis_calculated_at` alongside): `score` 0–100 from four weighted parts — competency fit vs the position's qualifications 40 % (`PositionFitService`), performance 25 % (goal progress + KPI attainment via `AiEngineService`, 50 when unassessed), workforce reliability 20 % (last 12 months of `workforce_records`: attendance rate 60 % of the part, tardiness 25 %, unexcused absences 15 %) and tenure/experience vs the requirement 15 % — plus the suggested `level` (≥ 80 `ready`, 60–79 `high_potential`, else `not_ready`). With no HR2 records the workforce part scores null, `partial` is true and `coverage` reports 80. An Admin choosing a different level stores `override_reason` and the row shows as overridden until the level matches the suggestion again.

## Integrations (HR2)

| Method | Path | Description |
|---|---|---|
| `GET`  | `/integration-clients` | List integration clients (Admin; token hash is never returned) |
| `POST` | `/integration-clients` | Create a client `{name, system_code}` — the `pdms_…` bearer token appears once in the response (Admin) |
| `PUT`  | `/integration-clients/{id}` | Update `{is_active, abilities?}` — deactivation keeps the audit trail (Admin) |
| `GET`  | `/workforce-records` | Paginated records, filters `employee_id`, `period_from`, `period_to`, `source` (Admin) |
| `POST` | `/workforce-records/import/preview` | Multipart CSV `file` → `{summary, rows[{line,data,errors}]}` with nothing written (Admin) |
| `POST` | `/workforce-records/import` | Same file → `{imported, skipped[{line,reason}]}`; dedup on employee+period+`csv_import` (Admin) |
| `POST` | `/integrations/hr2/workforce-records` | **Not a user route** — `Authorization: Bearer pdms_<token>`, ability `workforce:write`, 120/min, outside `auth:sanctum`. Body `{records[…]}` keyed by `employee_code`; each row validated independently → `{accepted, rejected[{row,reason}]}`; idempotent upsert on employee+period+`hr2_api`. Contract: `docs/INTEGRATION-HR2.md` |

`workforce_records` carries `scheduled_days`, `days_present`, `days_absent`, `late_count`, `total_late_minutes`, `overtime_hours`, `leave_days`, `unexcused_absences`, `disciplinary_actions`, a server-computed `attendance_rate`, `source` (`hr2_api` | `csv_import` | `manual` | `demo`), `external_ref`, `received_at` and the original `raw` row.

## AI & analytics

| Method | Path | Description |
|---|---|---|
| `GET`  | `/ai-models` | Trained-model metrics: version, dataset, split/CV/seed, accuracy, macro P/R/F1, per-class report, confusion matrix, feature importances (Admin) |
| `GET`  | `/ai-models/predictions` | Paginated `ml_predictions` log + `followed_rate` — how often the stored decision matched the suggestion (Admin) |
|---|---|---|
| `GET`  | `/ai/analyze/{employee}` | Analyze employee performance (response carries `driver`; when it resolves `ml`, an `ml` block adds the predicted next-cycle band, probabilities, model version, held-out accuracy and `attention_risk`) |
| `GET`  | `/ai/successor/{employee}/{successionPosition}` | Score successor fit |

## Notifications

| Method | Path | Description |
|---|---|---|
| `GET`  | `/notifications` | List notifications |
| `GET`  | `/notifications/unread-count` | Get unread count |
| `PATCH` | `/notifications/mark-all-as-read` | Mark all as read |
| `PATCH` | `/notifications/{id}/read` | Mark as read |
| `DELETE` | `/notifications/{id}` | Delete notification |

## Common response patterns

All API responses are JSON. Successful CRUD actions typically return the created or updated resource. Collection endpoints return arrays.

Authentication errors return `401 Unauthorized`. Validation errors return `422 Unprocessable Entity` with a `message` and `errors` object.

## Example login request

```bash
curl -X POST http://localhost:8000/api/login \
  -H "Content-Type: application/json" \
  -d '{"email":"hr.admin@example.com","password":"password"}'
```

## Example authenticated request

```bash
curl http://localhost:8000/api/employees \
  -H "Authorization: Bearer <token>"
```
