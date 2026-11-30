# PDMS Database Guide

## Current database

PDMS is currently running on **Neon PostgreSQL** (Lakebase Postgres). The previous local SQLite file at `backend/database/database.sqlite` is still present but is no longer the active database.

## Connection

Configured in `backend/.env`:

```ini
DB_CONNECTION=pgsql
DB_HOST=<your-neon-host>.<region>.aws.neon.tech
DB_PORT=5432
DB_DATABASE=neondb
DB_USERNAME=neondb_owner
DB_PASSWORD='endpoint=<endpoint-id>$<password>'
DB_SSLMODE=require
```

The `endpoint=<endpoint-id>$` prefix in the password is the Neon workaround for older PostgreSQL clients that do not send the endpoint ID via SNI.

## Schema overview

The complete column-by-column reference, with keys, relationships and diagrams per module, is in
[DATABASE-SCHEMA.md](DATABASE-SCHEMA.md), and the same schema as a PostgreSQL script is in
[pdms-schema.sql](pdms-schema.sql) (run it on an empty database instead of `php artisan migrate`). The overview below is a summary.

### Laravel default tables

- `users` — authentication, profiles
- `password_reset_tokens` — password reset tokens
- `failed_jobs` — queued job failures
- `personal_access_tokens` — Sanctum tokens
- `cache`, `cache_locks` — framework cache
- `jobs`, `job_batches` — queued jobs
- `sessions` — database-backed sessions

### Spatie permission tables

- `roles`, `permissions`
- `model_has_roles`
- `model_has_permissions`
- `role_has_permissions`

### PDMS domain tables

| Entity | Tables |
|---|---|
| Organization | `departments`, `job_positions`, `employees` |
| Performance | `goals`, `goal_assignees`, `goal_updates`, `kpis`, `kpi_measurements`, `performance_cycles`, `performance_reviews`, `review_assessors`, `feedbacks`, `performance_improvement_plans` |
| Competencies | `competency_categories`, `competencies`, `competency_level_criteria`, `employee_competencies`, `skills`, `employee_skills` |
| Learning | `courses`, `course_modules`, `lessons`, `enrollments`, `progress` (`quizzes` dropped — replaced by `exams`) |
| Training | `trainings`, `training_sessions`, `attendance`, `evaluations` |
| Trainers & exams | `trainer_profiles`, `exams`, `exam_questions`, `exam_attempts` |
| Recognition | `recognition_categories`, `badges`, `recognitions`, `points` |
| Succession | `succession_positions`, `successor_pools`, `career_development_plans` |
| Vacancies & integration | `position_qualifications`, `workforce_records`, `integration_clients`, `integration_messages` |
| Machine learning | `ml_predictions` |
| AI | `ai_scores`, `recommendations` |
| System | `notifications`, `audit_logs` |

## Entity relationship highlights

- `departments` may have a `manager_id` → `users`
- `job_positions` → `departments`
- `employees` → `users`, `departments`, `job_positions`
- `goals` → `employees`, `users` (created_by), `users` (manager)
- `goal_assignees` → `goals`, `employees`
- `goal_updates` → `goals`, `employees`
- `kpis` → `departments`
- `kpi_measurements` → `kpis`, `employees`

`kpis.source` is `manual` or a module metric key from `Kpi::SOURCES`. For a sourced KPI, `kpi_measurements` holds one calculated row per employee per period (`measured_at` is the period start), written by `KpiCalculator`. `kpis.calculated_at` is the last full calculation; when it is older than the current period start, the next read or change recalculates the KPI for everyone. `kpi_measurements.ai_insight` / `ai_insight_at` store the AI note for that value and are cleared when the value or the KPI's target or direction changes. `kpis.direction` is `higher` or `lower` (met by staying at or under the target). `training_sessions.start_time` / `end_time` and `attendance.check_in` are UTC instants; the seeder converts its office clock times (`PDMS_TIMEZONE`).
- `performance_reviews` → `performance_cycles`, `employees`, `users` (manager)
- `review_assessors` → `performance_reviews`, `users`
- `feedbacks` → `performance_reviews`, `users` (from/to)
- `competencies` → `competency_categories`
- `competency_level_criteria` → `competencies` — one row per level 1–5 (`label`, `criteria`, `evidence_examples`); a competency cannot be active until all five rows have non-empty criteria
- `employee_competencies` → `employees`, `competencies`, `users` (assessed_by); `notes` is the required evidence, `suggested_level` keeps the skill-average hint, `criteria_version` is a hash of the criteria at assessment time
- `skills` → `competencies`
- `employee_skills` → `employees`, `skills`, `users` (assessed_by) — unique per employee/skill, level 1–5 with required evidence
- `courses` → `users` (created_by)
- `course_modules` → `courses`
- `lessons` → `course_modules`
- `quizzes` → `lessons`, `courses`
- `enrollments` → `employees`, `courses`
- `progress` → `enrollments`, `lessons`
- `training_sessions` → `trainings`
- `attendance` → `training_sessions`, `employees`
- `evaluations` → `training_sessions`, `employees`
- `trainer_profiles` → `users` (unique), `employees` nullable (internal trainers) — `is_external` marks outside trainers
- `trainings.trainer_id` / `courses.trainer_id` → `users` (the assigned trainer account; `trainings.trainer` free text stays as fallback)
- `exams` → polymorphic `examinable` → `trainings` | `courses`
- `exam_questions` → `exams` — 4 types, `options`/`correct` JSON, `sort_order`
- `exam_attempts` → `exams`, `employees`, `users` (`graded_by`) — `answers` JSON incl. `_order` (shuffled question order) and `_marks` (human marks); `status` in_progress → submitted → graded
- `job_positions` carries staffing: `headcount`, `vacancies` (>0 = vacant), `vacant_since`, `education_requirement`, `experience_years_required`
- `position_qualifications` → `job_positions` + nullable `competency_id`/`skill_id`/`training_id` per `type` — `min_level`, `is_required`, `weight`; archivable
- `workforce_records` → `employees` — monthly HR2 figures (presence/lateness/leave/overtime/disciplinary), `source` hr2_api|csv_import|manual|demo, dedup unique `(employee_id, period_start, period_end, source)`, `raw` keeps the submitted row
- `integration_clients` — external systems' credentials: `token_hash` (never the token), `abilities` JSON, `is_active`, `last_used_at`
- `departments.gateway_id`, `job_positions.gateway_id`, `employees.gateway_id` — the row's uuid in the central gateway (HRMS), set by the gateway sync; `job_positions.gateway_job_id` / `gateway_job_posted_at` — the HR1 job posting made with "Post to HR1"
- `gateway_exports` — PDMS rows already created in the gateway's PDMS module: `model_type` (competencies, kpis, goals, reviews, recognitions), `model_id`, `gateway_id`; unique per type and row
- `hr1_referrals` → `employees`, `users` (referred_by) — an employee put forward for an HR1 job opening (`job_posting_id` from the gateway, `applicant_id` HR1 returned); unique per opening and employee
- `integration_messages` → nullable `integration_clients` — inbox of `POST /api/integrations/receive`: `source`, `type`, `status` (processed|stored), `record_count`, `accepted`, `rejected` JSON, `payload` JSON (the rows as sent)
- `successor_pools` also carries `basis` JSON (the calculated readiness breakdown), `basis_calculated_at`, `override_reason`
- `ml_predictions` → nullable `employees` — every surfaced ML suggestion: `model` (m1|m2), `model_version`, `predicted_label`, `probabilities`/`top_features` JSON, `followed` (null until the Admin's decision can be compared)
- `succession_positions` → `job_positions`
- `successor_pools` → `succession_positions`, `employees`
- `career_development_plans` → `employees`, `job_positions`
- `recognitions` → `employees` (from/to), `recognition_categories`, `badges`, `users` (approved_by)
- `points` → `employees`
- `notifications` → `users`
- `audit_logs` → `users`
- `ai_scores` → `employees`
- `recommendations` → `employees`

## Migrations

Migrations live in `backend/database/migrations/`. Because PostgreSQL enforces foreign keys during table creation, parent tables must be migrated before child tables. The `backend/reorder_migrations.ps1` script renames migration files into a topologically correct order.

## Seeding

Run the full seed set with:

```powershell
cd backend
php artisan migrate:fresh --seed
```

Current seeders:

- `RolesAndPermissionsSeeder` — creates roles and permissions
- `UsersSeeder` — creates demo users and links them to employees
- `DepartmentsSeeder`
- `JobPositionsSeeder`
- `EmployeesSeeder`
- `CompetencyCategoriesSeeder`
- `CompetenciesSeeder`
- `WorkEthicsSeeder` — adds the Work Ethics category and its six competencies with five criteria rows each; safe to run again, it never resets existing data
- `SkillSeeder` — seeds 3–4 skills under every competency; idempotent
- `TrainerDemoSeeder` — `trainer.one@pdms.ph` (Trainer role) with a profile, linked employee and one assigned training + course; idempotent
- `ExamDemoSeeder` — a published 5-question exam on the demo training + one graded (passed) attempt, and a second exam on a course with a submitted attempt awaiting grading; idempotent
- `VacancyDemoSeeder` — two vacant positions with qualification rows; idempotent
- `WorkforceDemoSeeder` — 12 monthly `demo`-source workforce records per demo employee; idempotent
- `SkillsDemoSeeder` — deterministic skill ratings per demo employee (competency suggestions + ML features); idempotent

## Migration to Neon

1. Enable `pdo_pgsql` and `pgsql` in `php.ini`.
2. Create a Neon project at https://console.neon.tech.
3. Copy `backend/.env.neon` to `backend/.env` and fill in credentials.
4. Use a direct (non-pooled) connection for migrations.
5. Run `php artisan migrate:fresh --seed`.

See [ADR-002: SQLite to Neon PostgreSQL](ADRs/ADR-002-sqlite-to-neon.md) for the full rationale.
