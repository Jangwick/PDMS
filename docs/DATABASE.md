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
| Competencies | `competency_categories`, `competencies`, `employee_competencies` |
| Learning | `courses`, `course_modules`, `lessons`, `quizzes`, `enrollments`, `progress` |
| Training | `trainings`, `training_sessions`, `attendance`, `evaluations` |
| Recognition | `recognition_categories`, `badges`, `recognitions`, `points` |
| Succession | `succession_positions`, `successor_pools`, `career_development_plans` |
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
- `employee_competencies` → `employees`, `competencies`, `users` (assessed_by)
- `courses` → `users` (created_by)
- `course_modules` → `courses`
- `lessons` → `course_modules`
- `quizzes` → `lessons`, `courses`
- `enrollments` → `employees`, `courses`
- `progress` → `enrollments`, `lessons`
- `training_sessions` → `trainings`
- `attendance` → `training_sessions`, `employees`
- `evaluations` → `training_sessions`, `employees`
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

## Migration to Neon

1. Enable `pdo_pgsql` and `pgsql` in `php.ini`.
2. Create a Neon project at https://console.neon.tech.
3. Copy `backend/.env.neon` to `backend/.env` and fill in credentials.
4. Use a direct (non-pooled) connection for migrations.
5. Run `php artisan migrate:fresh --seed`.

See [ADR-002: SQLite to Neon PostgreSQL](ADRs/ADR-002-sqlite-to-neon.md) for the full rationale.
