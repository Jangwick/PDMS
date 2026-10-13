# Panel revisions — plan and Devin prompt

The panel's 11 revisions plus the machine-learning findings, turned into (A) a plan you can follow and check, and
(B) a prompt for Devin. Everything in part B was checked against the code on 2026-10-13 (commit `2ef293e`), so Devin
starts from facts, not guesses.

**Two things only you can fill in before sending part B** (search for `>>> YOU:`):
1. The exact wording of the **two objectives from the thesis document that the panel said are not met** (section B-7).
   Without them Devin will build the two models described there, which are my best reading of the findings.
2. Whether trainers are also employees of the company, or outside people (section B-5). Default: either, chosen per account.

---

## Part A — Plan

### A.1 What each panel item means for this code

| # | Panel said | What exists today | What will change |
|---|---|---|---|
| 1 | Add admin security in email and pass | Login = email + password; emailed code only for accounts with a bound email; password rule is "8 characters"; email can be changed on Settings with no check; public `POST /register` still exists | Every Admin must use the emailed code; strong password rules; changing email needs the password and a code sent to the new address; changing the password signs out other devices; registration endpoint removed |
| 2 | Proficiency level → dropdown | The assessment form already has a dropdown; the **competency form** asks for level names as comma-separated text | Every level input in the system is a dropdown of the 5 fixed levels; the competency form becomes a 5-row level editor |
| 3 | Add "Work Ethics" category | 12 seeded categories, no Work Ethics | New category with 6 competencies, added to existing databases without a reset |
| 4 | Criteria basis for competency levels | A level is a number 1–5 with a label only | Each competency gets written criteria for each level; the assessor sees them while picking the level and must note the evidence |
| 5, 7 | Archive on all modules; replace Delete with Archive | 22 controllers delete rows for real; no archive anywhere | Every module gets Archive / Restore with an "Archived" view; Delete buttons and endpoints are removed |
| 6 | Trainer account (profile, specialization, schedules, modules, grading) | Only Admin and Employee roles; the trainer is a text field on a training | New Trainer role with a profile; trainers are assigned to trainings and courses, see their schedule, manage their course modules, mark attendance, build and grade exams |
| 8 | Vacant positions and qualifications | Positions have no vacancy count and no qualifications | Positions carry vacancies and a qualification list (competency levels, skills, experience, education, trainings); the system lists who qualifies |
| 9 | Examination in Training Management with automatic checking | No exams; a `quizzes` table exists but is unused | Exams with auto-checked questions for trainings **and** courses; passing is required for the certificate |
| 10 | Add skills to Competency Management | Competencies only | Skills under each competency; employees are rated per skill; the competency level is suggested from the skills |
| 11 | Succession planning basis from HR2 (Workforce Management) | Readiness is typed in by the Admin; the match score blends competency, performance and engagement | Attendance, tardiness, leave and tenure from HR2 become part of the readiness basis, through an API and a CSV import, and the basis is shown on screen |
| ML | No training sets, no data basis, no machine learning, 2 objectives not met | Rule-based scoring (`AiEngineService`); Gemini only writes wording | Real models trained on documented datasets, with reported accuracy, used for readiness and performance predictions; an "AI Models" page shows the basis |

### A.2 Order of work (one pull request each)

| PR | Covers | Why this order |
|---|---|---|
| 1 | Archive everywhere (5, 7) | Touches every module; later features must be built on it |
| 2 | Admin security (1) | Independent; small |
| 3 | Competency levels, criteria, Work Ethics, skills (2, 3, 4, 10) | One area, shared tables |
| 4 | Trainer role and exams (6, 9) | Exams need the trainer; both touch Training and Learning |
| 5 | Vacant positions, qualifications, HR2 basis (8, 11) | Qualifications need skills (PR 3); readiness needs HR2 data |
| 6 | Machine learning (datasets, training, models, AI Models page) | Needs the features from PRs 3–5 as model inputs |
| 7 | Documentation and the panel evidence pack | After everything is in |

### A.3 How you check each PR

- Devin's PR description must list: what changed, the migrations added, the commands it ran, and a short "how to see it" for each panel item.
- Backend: `php artisan test` green (166 tests today; the count must go up). Frontend: `npm run lint` and `npm run build` green.
- Try it on a local copy with SQLite before merging. Never on the shared Supabase database.
- After merging to `main`, Vercel deploys by itself. Then run the new migrations against Supabase from your machine:
  `php artisan migrate:status`, `php artisan migrate --pretend`, then `php artisan migrate` (never `migrate:fresh`), and the
  idempotent seeders the PR names (e.g. `php artisan db:seed --class=WorkEthicsSeeder`).
- Model files (PR 6) are committed to the repository, so hosted predictions work without any server-side training.

### A.4 Decisions you may want to make now

1. The two unmet objectives (exact text).
2. Trainer accounts: employees, outsiders, or both (default both).
3. The Work Ethics competencies: the prompt proposes six; replace them if the company has its own list.
4. HR2: if the Workforce Management team can give you their API or a sample CSV, add it to the prompt; otherwise Devin builds to
   the contract in B-6 and ships a CSV import and a demo dataset.
5. Dataset for the models: Devin builds the feature dataset from the system's own records plus a clearly labelled synthetic
   set. If the company can give real historical records (anonymised), or you want a public HR dataset for the thesis, say so.

### A.5 Risks

- Archive is a wide change; expect the most review time there (lists, counts, reports, certificates must ignore archived rows).
- The machine-learning part is the only one with a library addition (`rubix/ml`, pure PHP). Devin must prove it installs on
  the hosted PHP 8.4 image before building on it.
- HR2 integration can only be tested against the contract; real HR2 data arrives when that team is ready.

---

## Part B — Prompt for Devin

Copy from the next line to the end of the file into Devin as the task description. Attach nothing else: the repository has
everything Devin needs.

---

# Task: implement the panel's revisions on PDMS (Archon Nell)

## 0. Read these first, in the repository

1. `AGENTS.md` — how to run, test and deploy; the database rules.
2. `docs/DESIGN.md` — the design system. Every new screen must use it exactly (class strings, components, states).
3. `docs/TECH-STACK.md` — versions, API conventions, hosting constraints.
4. `docs/API.md`, `docs/DATABASE.md`, `docs/ADRs/ADR-004-rule-based-ai.md`.

## 1. Rules (all mandatory)

1. **Database safety.** Develop and test on SQLite only (`DB_CONNECTION=sqlite`). Never run `migrate:fresh`, `db:wipe`, or any
   seeder against a PostgreSQL connection. The project's `.env` points at a shared production database; do not touch it, do not
   read its credentials into logs, and do not add `.env` files to commits.
2. **Migrations are additive and idempotent.** Only new migration files (never edit existing ones), parent tables before child
   tables, every new table ends with `DB::statement('ALTER TABLE <t> ENABLE ROW LEVEL SECURITY')` guarded by
   `if (DB::getDriverName() === 'pgsql')`, exactly like the existing migrations. Data migrations and seeders use
   `firstOrCreate`/`updateOrInsert` so they can run on a database that already has data. `down()` must work.
3. **Branches and PRs.** Work on branches named `panel/<nn>-<topic>` off `main`. One PR per phase in section 8. Never push to
   `main` and never run `vercel`: a push to `main` deploys production.
4. **Green before PR.** `cd backend && php artisan test` (all tests, including the new ones), `cd frontend && npm run lint && npm run build`.
   The suite has 166 passing tests today; add tests for every endpoint, rule and model you build.
5. **Design.** Follow `docs/DESIGN.md` exactly: page anatomy, cards, tables, pills, modals, confirm dialog, notices,
   loading/empty/error states, CSV export, no new UI libraries, icons, fonts or colors.
6. **No dead ends.** Complete files, no placeholders or TODOs. When something is unspecified, pick the option most consistent with
   the existing code, do it, and record it in `docs/DECISIONS-PANEL.md`.
7. **Secrets** never in code. New settings go through `config/` + `env()` with defaults, documented in `backend/.env.example`.
8. **Hosting limits** (Vercel container, see TECH-STACK §4): no `php artisan` on the server, read-only filesystem except `/tmp`,
   `CACHE_STORE=array`, request bodies ≤ 4.5 MB. Anything the hosted app needs at runtime (model files, datasets) must be in the
   repository.

## 2. Facts about the code today (verified)

- Roles: only `Admin` and `Employee` (`database/seeders/RolesAndPermissionsSeeder.php`); permissions are `"<action> <module>"`.
  `Controller::requireManagerOrHigher()` means "Admin".
- Auth (`app/Http/Controllers/AuthController.php`): Sanctum tokens; failed-attempt lockout (`LoginLockout`); emailed 6-digit code
  (`LoginChallenge`, `users.otp_email`, `config('app.login_otp')` = `off|bound|all`); `PUT /profile` changes name/email with only
  `unique` validation; `POST /change-password` needs the current password and `min:8`; `POST /register` is public and unused by
  the frontend. Settings page: `frontend/src/pages/Settings.jsx` (Profile, Security, Roles & Permissions sections).
- Competency: `competency_categories` (12 seeded in `CompetencyCategoriesSeeder`), `competencies`
  (`proficiency_levels` JSON of free-text labels, `is_active`), `employee_competencies` (= "competency profiles";
  `proficiency_level` tinyint 1–5, `assessed_at`, `assessed_by`, `notes`, `certified_at/by`; `EmployeeCompetency::CERTIFIABLE_LEVEL = 4`).
  Frontend: `components/competency/CompetencyForm.jsx` has a comma-separated text input for level labels;
  `CompetencyProfileForm.jsx` already uses a `<select>`; `lib/competencies.js` holds `proficiencyLevels` 1–5
  (Beginner, Basic, Intermediate, Advanced, Expert).
- Deleting: 22 controllers have `destroy` (resources in `routes/api.php` via `apiResource`, plus explicit `Route::delete` for
  modules, materials, lessons, enrollments, sessions, successor candidates, notifications, certificate revocations). No soft
  deletes or archive anywhere.
- Training: `trainings` (`trainer` is free text), `training_sessions` (UTC instants), `attendance` (present/absent/late/excused),
  certificate granted by Admin after a session ends to employees who attended (`TrainingSessionController::grantCertificate`),
  `evaluations` (rating + feedback). Frontend `pages/Training.jsx`, `components/training/*`.
- Learning: `courses` → `course_modules` → `lessons` + `module_materials`; `enrollments`, `progress`, `course_attendances`;
  certificate rule = course ended + all lessons done + attended every daily session (`LearningController::certificateBlocker`).
  A `quizzes` table and `app/Models/Quiz.php` exist but have no controller, routes or UI.
- Succession: `succession_positions` (`job_position_id`, `is_critical`, `readiness_required`, `status`, `urgency`, `target_date`),
  `successor_pools` (`readiness`, `match_score`, `readiness_level` not_ready|high_potential|ready, `status`), `career_development_plans`.
  `app/Services/AiEngineService.php` is rule-based: `analyze()` and `successorMatch()` (0.40 competency + 0.35 performance +
  0.25 engagement). Tables `ai_scores` and `recommendations` exist. Routes `GET /ai/analyze/{employee}`, `GET /ai/successor/{employee}/{position}`.
- Employees: `employees` (`user_id`, `department_id`, `job_position_id`, `employee_code`, `hire_date`, `status`); the Employees
  page is view-only; `job_positions` has `sort_order` and the company's 18 plant roles.
- Integration pattern already in the codebase for other systems: none yet; Sanctum tokens are user tokens only.
- Frontend: React 19 + Vite 8, TanStack Query, Zustand auth store, Axios (`lib/api.js`), Tailwind 3, Chart.js, Font Awesome 7.
  Pages lazy-load inside `MainLayout`; forms open in `components/ui/Modal`; destructive actions use `ConfirmDialog`.
- Tests: PHPUnit on in-memory SQLite (`backend/tests/Feature`); when a test switches users, create all users and tokens first and
  call `$this->app['auth']->forgetGuards()` before each switch.

## 3. Phase 1 — Archive on every module; Delete becomes Archive (panel items 5 and 7)

**Backend**
- Migration: add `archived_at` (nullable timestamp), `archived_by` (nullable FK users), `archive_reason` (nullable string 255)
  to: `departments`, `job_positions`, `employees`, `competency_categories`, `competencies`, `employee_competencies`, `goals`,
  `kpis`, `performance_cycles`, `performance_reviews`, `feedbacks`, `courses`, `course_modules`, `lessons`, `module_materials`,
  `enrollments`, `trainings`, `training_sessions`, `recognitions`, `recognition_categories`, `badges`, `succession_positions`,
  `successor_pools`, `career_development_plans`, `users` (= deactivated account). Index `archived_at`.
- `app/Models/Concerns/Archivable.php` trait: global scope that hides archived rows; `withArchived()`, `onlyArchived()`,
  `archive(User $by, ?string $reason)`, `restore()`, `isArchived()`. Apply to every model above.
- Archiving a parent hides its children in every list (course → modules/lessons/materials/enrollments; training → sessions;
  category → competencies). Counts, summaries, dashboard numbers, reports, KPI calculations, certificate rules and the AI
  features must ignore archived rows (grep every `->count()`, `->sum()`, `withCount` and report query and check).
- Routes: for every resource, `POST /<resource>/{id}/archive` (body `reason` optional) and `POST /<resource>/{id}/restore`
  (Admin only); lists accept `?archived=0|1|all` (default `0`). Remove every `DELETE` route and `destroy` method except:
  `DELETE /notifications/{id}` (a user's own inbox), the certificate revocations, and `DELETE /successors/candidate/{id}`
  (becomes an archive of the pool row). Archived parents cannot receive new children (422 "This course is archived.").
- A row that is archived cannot be edited (422) until restored. Employees: archiving an employee also deactivates their user
  (cannot sign in: 403 "This account is deactivated.") and hides them from pickers; restoring reverses both.
- Audit log entries `archived` / `restored` with the reason.
- Tests: for every resource — archive hides from list and show (404), appears with `?archived=1`, restore brings it back, edit
  while archived is refused, children hidden, counts exclude archived, non-Admin cannot restore.

**Frontend**
- Every "Delete" button (trash icon) becomes "Archive" (`fa-box-archive`), with the confirm dialog in `warning` variant and an
  optional reason field; the notice says "… archived. You can restore it from the Archived view."
- Every list gets a filter `Active | Archived | All` (segmented tabs pattern from DESIGN.md §5.12) and archived rows show a
  neutral pill "Archived" plus a "Restore" icon button (Admin). Summary cards count active rows only.
- `docs/API.md`: replace the delete rows with archive/restore.

## 4. Phase 2 — Admin account security (panel item 1)

- Remove `POST /register` and its controller method (the frontend never calls it); keep the audit of "registered" events readable.
- Password policy (Laravel `Password` rule) for change-password, Admin-created accounts and resets: minimum 12 characters,
  upper + lower case, a number, a symbol, not containing the user's name or email local part, not equal to any of the user's
  last 5 passwords (new table `password_histories`). Error messages list exactly what is missing. The frontend shows the rule
  list under the field with live check marks (DESIGN.md hint pattern).
- Emailed sign-in code is **mandatory for every user with the Admin role**, whatever `PDMS_LOGIN_OTP` says: add mode handling
  `config('app.login_otp')` ∈ `off|bound|all|admins` (new default `admins`), and in `otpDestination()` always return
  `otp_email ?: email` for Admins. An Admin whose email cannot be reached (mail failure) sees the existing 502 message. Tests.
- Changing the email (`PUT /profile`): requires `current_password`; the new address gets a 6-digit confirmation code (reuse
  `LoginChallenge` with a `purpose` column `login|email_change`, storing `pending_email`); the email changes only when
  `POST /profile/email/confirm` receives the right code within 10 minutes; the old address gets a notice email. Frontend: a
  two-step dialog in Settings → Profile.
- Changing the password: keep the current-password check, then delete all other tokens of the user (other devices sign out),
  email a "your password was changed" notice, write an audit entry.
- Admin "Users" management (needed by Phases 4 and 5 too): new Admin page `/users` (sidebar "Users", `fa-user-shield`, Admin only):
  list users with role pills and status (active/deactivated/locked), create a user with role(s), reset password (generates a
  temporary one shown once and forces a change at next sign-in: `users.must_change_password`), unlock (`LoginLockout::clear`),
  attach/detach the verification email, archive/restore (= deactivate). The login page handles `must_change_password` by
  opening a "Set a new password" step before entering the app. Endpoints under `/users`, Admin only, tests.
- Settings → Security shows: 2-step status (required for Admins), last password change, active sessions count with "Sign out
  other devices".

## 5. Phase 3 — Competency levels, criteria, Work Ethics and skills (panel items 2, 3, 4, 10)

**Levels and criteria (2, 4)**
- The scale is fixed at five levels (1 Beginner, 2 Basic, 3 Intermediate, 4 Advanced, 5 Expert). New table
  `competency_level_criteria` (`competency_id`, `level` 1–5, `label`, `criteria` text — the observable behaviors that earn the
  level, `evidence_examples` text nullable; unique `competency_id + level`). Migration seeds the five rows for every existing
  competency from its `proficiency_levels` labels (or the defaults) with empty criteria; `competencies.proficiency_levels` is kept
  for compatibility but no longer edited.
- `CompetencyForm.jsx`: replace the comma-separated text input with a 5-row **level editor**: each row = level number, label
  (dropdown of the five standard labels, "Other…" allows a custom label), criteria textarea (required), evidence examples
  (optional). Validation: all five criteria present before a competency can be activated.
- Every proficiency input in the app is a `<select>` showing "N – Label" (grep `proficiency` in `frontend/src`; filters included).
  In `CompetencyProfileForm.jsx`, picking a level shows that level's criteria under the field (DESIGN.md hint pattern) and the
  `notes` field is renamed "Evidence" and becomes required (min 10 characters). Store `criteria_version` (the criteria text hash)
  on `employee_competencies` so a later edit of the criteria does not rewrite history.
- Competency card/detail shows the level table (level, label, criteria). Certificates (competency) print the criteria of the
  certified level.
- Tests: criteria required to activate; assessment requires evidence; API returns criteria with competencies.

**Work Ethics (3)**
- `WorkEthicsSeeder` (idempotent, `firstOrCreate` by name) adds category "Work Ethics" — "Integrity, accountability, discipline
  and professionalism at work" — with competencies: Integrity and Honesty; Accountability and Ownership; Punctuality and
  Attendance; Professionalism and Conduct; Safety and Compliance Discipline; Teamwork and Respect. Each gets five written
  criteria rows. Add it to `DatabaseSeeder` and name it in the PR so it can be run on the shared database.

**Skills (10)**
- New tables `skills` (`competency_id`, `name`, `description`, `is_active`, archive columns) and `employee_skills`
  (`employee_id`, `skill_id`, `level` 1–5, `assessed_at`, `assessed_by`, `evidence`, unique employee + skill).
- Competency Management gets a **Skills** tab: skills grouped by competency (Admin CRUD + archive), and a **Skill assessments**
  section (Admin rates an employee per skill with the level dropdown and evidence; employees see their own).
- The assessment form for a competency shows the employee's skill levels for that competency and a **suggested level**
  = rounded average of skill levels (Admin may pick another level; the difference is kept as `suggested_level`).
- Employee profile (`EmployeeDetails.jsx`) shows skills with level pills. Seed 3–5 skills per existing competency.
- Endpoints: `/skills`, `/skills/{id}`, `/employee-skills`, `/employee-skills/{id}` (+ archive/restore), filters by competency
  and employee. Tests.

## 6. Phase 4 — Trainer accounts and examinations (panel items 6 and 9)

**Trainer role (6)**
- Role `Trainer` in `RolesAndPermissionsSeeder` with permissions: view dashboard, view/edit trainings and courses **they are
  assigned to**, view employees (names only, for attendance and grading), view competencies, view reports (own trainings only).
  Everything else forbidden; existing tests for Admin/Employee stay as they are.
- Table `trainer_profiles`: `user_id` (unique), `employee_id` nullable (an internal trainer is also an employee; an external
  trainer has none — `>>> YOU: both allowed by default`), `specializations` (JSON list of strings), `bio`, `years_experience`,
  `certifications` (JSON list), `availability_notes`, `is_external`, archive columns.
- `trainings.trainer_id` and `courses.trainer_id` (nullable FK users with the Trainer role); keep `trainings.trainer` text for
  outsiders without an account; the UI shows the account's name when set.
- Admin: a **Trainers** tab in Training Management (list, create account + profile in one form, assign to trainings/courses,
  archive). The user is created through the Phase 2 users endpoints with a temporary password.
- Trainer experience: sidebar items Dashboard, Learning Management (own courses only), Training Management (own trainings only),
  Settings. Trainer dashboard: next sessions (today, this week), trainees to grade, pass rates per training.
  **Schedule**: a "My schedule" section listing their training sessions and course daily sessions by date, with CSV export.
  **Modules**: trainers add/edit/archive modules, lessons and materials of their courses (reuse the existing forms; authorization
  checks `course.trainer_id === user.id` or Admin). **Attendance**: trainers mark attendance for their sessions.
  **Grading**: see Exams below.
- Authorization tests: a trainer cannot see or change another trainer's training/course; cannot reach Admin pages or endpoints.

**Examinations with automatic checking (9)** — one engine for trainings and courses
- Tables: `exams` (`examinable_type` + `examinable_id` polymorphic → Training or Course; `title`, `instructions`,
  `passing_percent` 1–100, `time_limit_minutes` nullable, `max_attempts` default 2, `shuffle_questions` bool, `available_from`
  / `available_until` nullable, `is_published`, `created_by`, archive columns), `exam_questions` (`exam_id`, `type`
  multiple_choice | multiple_select | true_false | short_answer, `prompt`, `options` JSON `[{key,text}]`, `correct` JSON
  (keys; for short_answer a list of accepted answers, compared case-insensitively and trimmed), `points` default 1, `explanation`,
  `sort_order`), `exam_attempts` (`exam_id`, `employee_id`, `attempt_no`, `started_at`, `submitted_at`, `answers` JSON,
  `score_points`, `max_points`, `percent`, `passed`, `graded_by` nullable, `graded_at`, `status` in_progress | submitted | graded).
- Automatic checking: on submit, every question except ungraded short answers is scored at once; percent and `passed`
  (percent ≥ passing_percent) are computed when nothing is pending. Short answers that match an accepted answer are auto-marked;
  others wait for the trainer/Admin, who grades them in a **Grading** view with the auto score pre-filled.
- Who may take it: employees enrolled in the course, or marked present/late in at least one session of the training;
  attempts limited by `max_attempts`; the time limit is enforced on the server (`started_at + limit`); questions are shuffled per
  attempt when enabled; correct answers are never sent to the client before submission.
- Results: the employee sees score, percent, pass/fail and per-question feedback after grading; the trainer/Admin sees a results
  table (employee, attempt, score, status) with CSV export and summary cards (Taken, Passed, Pass rate, Average).
- Qualification: when a training or course has a published exam, the certificate rules (`TrainingSessionController::grantCertificate`
  and `LearningController::certificateBlocker`) also require a passed attempt; the blocker text says "Exam not passed yet".
  The enrolled-employees list shows an "Exam" column (not taken / failed / passed).
- Drop or migrate the unused `quizzes` table (migration: copy any rows into `exams`/`exam_questions` if present, then drop).
- Exam builder UI (trainer/Admin): questions list with reorder, question form per type, preview, publish toggle.
  Taking UI (employee): one page, timer, autosave of answers every 15 s, submit with confirm.
- Tests: scoring of every question type, partial credit rules (multiple_select: all-or-nothing by default, documented),
  attempt limits, time limit, shuffle, access rules, certificate gate, grading flow.

## 7. Phase 5 — Vacant positions, qualifications, and the HR2 basis for succession (panel items 8 and 11)

**Vacant positions and qualifications (8)**
- `job_positions`: add `headcount` (int, default 1), `vacancies` (int, default 0), `vacant_since` (date nullable),
  `education_requirement` (string nullable), `experience_years_required` (int nullable). A position is **vacant** when
  `vacancies > 0`; Admin sets this on the position (the Employees page keeps its view-only directory).
- Table `position_qualifications` (`job_position_id`, `type` competency | skill | training | certification | education | experience | other,
  `competency_id` / `skill_id` / `training_id` nullable, `min_level` 1–5 nullable, `description`, `is_required`, `weight` 1–5,
  archive columns).
- **Vacancies** tab in Succession Planning: vacant positions with their qualification list, and for each a **Qualified
  employees** panel: every active employee scored against the qualifications (required items must all be met; optional items
  add weighted points) → "Meets requirements (n/m) — fit 82 %". From there: "Add as successor candidate" (creates the
  succession position if missing, with urgency from `vacant_since`).
- Reports: vacancy count on the dashboard and a "Positions and vacancies" chart.
- Tests: fit computation with required/optional items, vacancy flag, Admin-only writes.

**HR2 / Workforce Management basis for succession (11)**
- Table `workforce_records` (`employee_id`, `period_start`, `period_end`, `scheduled_days`, `days_present`, `days_absent`,
  `late_count`, `total_late_minutes`, `overtime_hours`, `leave_days`, `unexcused_absences`, `disciplinary_actions` int,
  `attendance_rate` computed % , `source` hr2_api | csv_import | manual | demo, `external_ref`, `received_at`, `raw` JSON;
  unique `employee_id + period_start + period_end + source`).
- **Inbound integration**: table `integration_clients` (`name`, `system_code`, `token_hash`, `abilities` JSON, `is_active`,
  `last_used_at`) managed on the Users page (Admin, token shown once). Route `POST /api/integrations/hr2/workforce-records`
  with `Authorization: Bearer <client token>`, ability `workforce:write`, body = list of records keyed by `employee_code`
  (idempotent upsert per employee+period), 120 requests/minute, every call audited. Response lists accepted/rejected rows with reasons.
  Document the contract in `docs/INTEGRATION-HR2.md` with the field mapping to HR2's modules (Time and Attendance → presence,
  lateness; Leave Management → leave days; Shift and Schedule → scheduled days; Timesheet → overtime) and a curl example.
- **CSV import** (Admin, Succession Planning → "Import workforce data"): same columns, same validation, preview then commit.
  **Demo data**: `WorkforceDemoSeeder` generates 12 monthly records per demo employee with plausible, varied values and
  `source = demo`.
- **Readiness basis**: `app/Services/ReadinessService.php` computes, per candidate and position, a score 0–100 with a
  transparent breakdown: competency fit vs the position's qualifications 40 %, performance (goal + KPI score from
  `AiEngineService`) 25 %, workforce reliability from the last 12 months of `workforce_records` 20 % (attendance rate 60 % of it,
  tardiness 25 %, unexcused absences 15 %, with documented thresholds), tenure and experience vs the requirement 15 %. Missing
  workforce data → the 20 % is marked "no HR2 data" and the score is reported "partial". Suggested readiness level: ≥ 80 ready,
  60–79 high potential, else not ready. The Admin may keep or override the level; an override stores `override_reason`.
- Succession UI: each candidate shows "Readiness basis" (expandable): the four parts, the HR2 figures used (period, attendance,
  lateness), the data source and date; a "Recalculate" button; the readiness pill shows "(overridden)" when applicable.
  `successor_pools` gets `basis` JSON, `basis_calculated_at`, `override_reason`.
- Tests: scoring with and without workforce data, idempotent API upserts, token abilities, CSV validation.

## 8. Phase 6 — Machine learning with datasets and an accuracy basis (panel findings)

`>>> YOU: paste the exact text of the two thesis objectives the panel marked as not met here:`
`Objective A: …`
`Objective B: …`
Build the two models below so that each objective is met in a demonstrable way; if the objectives differ from these models, keep
the engine and change the target variables to match them.

**Library and placement**
- Add `rubix/ml` (pure PHP, ^2.5). First confirm it installs and runs on the hosted image (`dunglas/frankenphp:1-php8.4-alpine`,
  see `backend/Dockerfile.vercel`) and on PHP 8.2 locally; record versions in `docs/DECISIONS-PANEL.md`. No Python service.
- Everything lives in `backend/ml/`: `datasets/` (CSV + `DATA-DICTIONARY.md`), `models/` (serialized models + `*.metrics.json`),
  committed to git so the hosted app can predict without training.

**Datasets ("training sets")**
- Feature builder `php artisan pdms:ml-dataset` writes `ml/datasets/employee-features.csv` from the live records: one row per
  employee per completed performance cycle with, at that cycle's end date: competency average level, competency fit to current
  position (Phase 5), skills average (Phase 3), goal completion %, KPI attainment %, trainings attended, exams passed / taken,
  courses completed, recognitions received, attendance rate, late count, unexcused absences, leave days (Phase 5 workforce
  records), tenure months, department, position level. Labels: `readiness_level` (from `successor_pools` decisions at that time)
  and `next_performance_band` (the next cycle's review score banded needs_attention < 60, on_track 60–79, strong ≥ 80).
- Because the demo database is small, add `php artisan pdms:ml-synthesize --rows=3000 --seed=42` that generates a **clearly
  labelled synthetic dataset** (`ml/datasets/synthetic-v1.csv`, `source=synthetic`) from documented rules with noise (the rules
  are written in `DATA-DICTIONARY.md` so the panel can read the basis). Also support importing an external labelled CSV with the
  same columns (`pdms:ml-import <file>`), for real historical data when the company provides it. Never invent "real" data.
- Train/test discipline: stratified 80/20 split with a fixed seed plus 5-fold cross-validation; the test rows are never used for
  training; class balance reported.

**Models**
- **M1 Readiness classifier** (succession): predicts `readiness_level` from the features. Algorithm: Random Forest
  (fallback Logistic Regression), chosen by cross-validated macro F1. Output: class + probabilities + top contributing features.
- **M2 Performance-band predictor** (development planning): predicts `next_performance_band`; used to flag employees likely to
  need attention and to rank training recommendations (gap competencies → courses/trainings that address them).
- `php artisan pdms:ml-train {m1|m2} [--dataset=…]` trains, evaluates on the held-out set, writes `ml/models/<model>-v<N>.rbx`
  and `<model>-v<N>.metrics.json` (accuracy, macro precision/recall/F1, confusion matrix, per-class report, feature importances,
  dataset name, rows, split, seed, trained_at, library version) and updates `ml/models/manifest.json` (active version per model).
- `app/Services/Ml/MlPredictor.php` loads the active model once per process, validates the feature vector, and returns the
  prediction with probabilities and "why" (top features). `MlAiDriver` implements the interface promised in ADR-004 next to the
  rule engine; `config('ai.driver')` = `ml|rules` (`PDMS_AI_DRIVER`, default `ml` when a model exists, otherwise `rules` with a
  visible notice). The succession readiness suggestion (Phase 5) and the employee analysis use M1/M2 when the driver is `ml`.
- Guardrails: every prediction shows the model version and its held-out accuracy; a prediction is a **suggestion** — Admin
  decisions remain the stored values; predictions and their inputs are logged in `ml_predictions` for later evaluation.

**AI Models page (Admin, sidebar "AI Models", `fa-brain`)**
- Per model: active version, trained at, dataset (name, rows, source mix real/synthetic), split and CV settings, accuracy, macro
  P/R/F1, confusion matrix (table), per-class scores, feature importances (bar chart), a "How this model is used" note, and the
  prediction log with a "was the suggestion followed?" rate. This page is the **accuracy basis** the panel asked for.
- Training is **not** run on the hosted server; the page shows the committed metrics. Local workflow documented in
  `docs/MACHINE-LEARNING.md` (dataset → synthesize/import → train → commit → deploy).

**Tests**
- Deterministic training on a small fixture dataset reaches accuracy ≥ 0.75 and macro F1 ≥ 0.70 on its held-out rows (seeded).
- Predictor loads the committed model, rejects malformed features, returns probabilities summing to 1.
- Driver switch `rules|ml`; AI endpoints include model version and accuracy; prediction logging.
- `docs/ADRs/ADR-006-machine-learning-models.md` records the decision and partly supersedes ADR-004.

## 9. Phase 7 — Documentation and the panel evidence pack

- Update `docs/API.md`, `docs/DATABASE.md`, `AGENTS.md` (roles, archive, exams, HR2, ML commands), `backend/.env.example`.
- `docs/PANEL-REVISIONS.md`: a table — panel item → what was built → where to see it (menu path) → endpoints → tests → the
  commit; plus the two objectives with the evidence that each is now met (screens, metrics, commands).
- Seeders: `php artisan migrate --seed` on a fresh SQLite database produces a complete demo (trainer accounts, exams with
  attempts, skills, criteria, Work Ethics, vacancies with qualifications, workforce records, trained model metrics shown).
  Demo accounts (password `password`): existing ones plus `trainer.one@example.com` (Trainer). All Admin demo accounts need the
  emailed code: in development set `MAIL_MAILER=log` and read the code from `storage/logs/laravel.log`; document this.

## 10. Definition of done for every phase

1. All rules in section 1 followed; PR opened from `panel/<nn>-<topic>` to `main` with the description in A.3.
2. Backend tests green (count increased), lint and build green, no console errors on the touched pages.
3. New migrations run on a database that already has data (test by seeding the old state, then migrating).
4. Screens match `docs/DESIGN.md`; archived rows, loading, empty and error states handled.
5. `docs/DECISIONS-PANEL.md` updated with every choice you made.
