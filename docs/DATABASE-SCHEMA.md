# PDMS database schema

Every table, column, key and relationship of the Performance & Development Management System (PDMS) database, generated on 2026-11-07 from the 74 migrations in `backend/database/migrations` at commit `69d1a33`. **68 tables, 708 columns, 132 foreign keys.**

Types are the PostgreSQL types the migrations create on Supabase. To regenerate after a schema change, run the migrations on an empty SQLite database and read its structure, together with the column types declared in the migration files.

## Conventions

- Every table has an `id` primary key (`bigint`, auto-increment) unless noted, and most have `created_at` / `updated_at` (`timestamp`).
- Foreign keys are `bigint` columns named `<table>_id` (or a role such as `manager_id`, `assessed_by`) and reference `id`.
- **Archive instead of delete:** tables with `archived_at` (+ `archived_by`, `archive_reason`) hide archived rows from every list; nothing is hard-deleted from the app.
- Status-like columns are `varchar(255)`; where the migration restricts them, the allowed values are listed under Notes (on PostgreSQL they are enforced by a CHECK constraint).
- Instants are stored in UTC; date-only columns are `date`. Business time zone: `Asia/Manila`.
- Row-level security: on the Supabase database it was enabled on every table (the app connects as the owner and is unaffected). Migrations written since 2 October 2026 enable it themselves; a database built from scratch has it only on those tables.
- "On delete" shows what happens to a row when the row it points to is removed: `cascade` (removed too), `set null`, or `restrict`/`no action` (removal refused).

## Contents

- **Accounts, security and audit:** [`users`](#users), [`personal_access_tokens`](#personal-access-tokens), [`login_challenges`](#login-challenges), [`login_lockouts`](#login-lockouts), [`password_histories`](#password-histories), [`password_reset_tokens`](#password-reset-tokens), [`sessions`](#sessions), [`roles`](#roles), [`permissions`](#permissions), [`model_has_roles`](#model-has-roles), [`model_has_permissions`](#model-has-permissions), [`role_has_permissions`](#role-has-permissions), [`integration_clients`](#integration-clients), [`audit_logs`](#audit-logs), [`notifications`](#notifications)
- **Organization:** [`departments`](#departments), [`job_positions`](#job-positions), [`employees`](#employees), [`position_qualifications`](#position-qualifications)
- **Competency management:** [`competency_categories`](#competency-categories), [`competencies`](#competencies), [`competency_level_criteria`](#competency-level-criteria), [`skills`](#skills), [`employee_competencies`](#employee-competencies), [`employee_skills`](#employee-skills)
- **Goals, KPIs and performance:** [`goals`](#goals), [`goal_assignees`](#goal-assignees), [`goal_tasks`](#goal-tasks), [`goal_updates`](#goal-updates), [`kpis`](#kpis), [`kpi_measurements`](#kpi-measurements), [`performance_cycles`](#performance-cycles), [`performance_reviews`](#performance-reviews), [`review_assessors`](#review-assessors), [`feedbacks`](#feedbacks), [`performance_improvement_plans`](#performance-improvement-plans)
- **Learning management:** [`courses`](#courses), [`course_modules`](#course-modules), [`lessons`](#lessons), [`module_materials`](#module-materials), [`enrollments`](#enrollments), [`progress`](#progress), [`course_attendances`](#course-attendances)
- **Training management:** [`trainings`](#trainings), [`training_sessions`](#training-sessions), [`attendance`](#attendance), [`evaluations`](#evaluations), [`trainer_profiles`](#trainer-profiles), [`exams`](#exams), [`exam_questions`](#exam-questions), [`exam_attempts`](#exam-attempts)
- **Succession planning and workforce data:** [`succession_positions`](#succession-positions), [`successor_pools`](#successor-pools), [`career_development_plans`](#career-development-plans), [`workforce_records`](#workforce-records)
- **Social recognition:** [`recognition_categories`](#recognition-categories), [`badges`](#badges), [`recognitions`](#recognitions), [`points`](#points)
- **AI and machine learning:** [`ai_scores`](#ai-scores), [`recommendations`](#recommendations), [`ml_predictions`](#ml-predictions)
- **Framework tables:** [`migrations`](#migrations), [`cache`](#cache), [`cache_locks`](#cache-locks), [`jobs`](#jobs), [`job_batches`](#job-batches), [`failed_jobs`](#failed-jobs)

## Accounts, security and audit

```mermaid
erDiagram
    permissions ||--o{ model_has_permissions : "permission_id"
    permissions ||--o{ role_has_permissions : "permission_id"
    roles ||--o{ model_has_roles : "role_id"
    roles ||--o{ role_has_permissions : "role_id"
    users ||--o{ audit_logs : "user_id"
    users ||--o{ login_challenges : "user_id"
    users ||--o{ notifications : "user_id"
    users ||--o{ password_histories : "user_id"
```

### users

Sign-in accounts: name, email, hashed password, the email that receives sign-in codes (`otp_email`), forced password change, archive (= deactivated).

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `name` | varchar(255) | no |  |  |
| `email` | varchar(255) | no |  | unique |
| `email_verified_at` | timestamp | yes |  |  |
| `password` | varchar(255) | no |  |  |
| `remember_token` | varchar(100) | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `otp_email` | varchar(255) | yes |  |  |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |
| `must_change_password` | boolean | no | `false` |  |
| `password_changed_at` | timestamp | yes |  |  |

Keys and indexes: Index (archived_at).

### personal_access_tokens

Sanctum bearer tokens, one per signed-in browser or device.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `tokenable_type` | varchar(255) | no |  |  |
| `tokenable_id` | bigint | no |  |  |
| `name` | text | no |  |  |
| `token` | varchar(64) | no |  | unique |
| `abilities` | text | yes |  |  |
| `last_used_at` | timestamp | yes |  |  |
| `expires_at` | timestamp | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

Keys and indexes: Index (expires_at); Index (tokenable_type, tokenable_id).

### login_challenges

Emailed 6-digit codes waiting to be entered (hashed code, attempts, expiry); also used to confirm an email change.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `user_id` | bigint | no |  | FK → `users.id` (on delete cascade) |
| `token_hash` | char(64) | no |  | unique |
| `code_hash` | varchar(255) | no |  |  |
| `attempts` | smallint | no | `0` |  |
| `expires_at` | timestamp | no |  |  |
| `last_sent_at` | timestamp | no |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `purpose` | varchar(20) | no | `'login'` |  |
| `pending_email` | varchar(255) | yes |  |  |

### login_lockouts

Failed sign-in count and lock-until time per email address.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `email` | varchar(255) | no |  | unique |
| `failed_attempts` | smallint | no | `0` |  |
| `locked_until` | timestamp | yes |  |  |
| `last_failed_at` | timestamp | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### password_histories

Hashes of previous passwords, for the "none of your last 5" rule.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `user_id` | bigint | no |  | FK → `users.id` (on delete cascade) |
| `password_hash` | varchar(255) | no |  |  |
| `created_at` | timestamp | no | `CURRENT_TIMESTAMP` |  |

Keys and indexes: Index (user_id, created_at).

### password_reset_tokens

Laravel default password-reset tokens.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `email` | varchar(255) | no |  | PK |
| `token` | varchar(255) | no |  |  |
| `created_at` | timestamp | yes |  |  |

### sessions

Laravel default session table (the API itself uses tokens).

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | varchar(255) | no |  | PK |
| `user_id` | bigint | yes |  |  |
| `ip_address` | varchar(45) | yes |  |  |
| `user_agent` | text | yes |  |  |
| `payload` | text | no |  |  |
| `last_activity` | integer | no |  |  |

Keys and indexes: Index (last_activity); Index (user_id).

### roles

Spatie roles: Admin, Employee, Trainer.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `name` | varchar(255) | no |  |  |
| `guard_name` | varchar(255) | no |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

Keys and indexes: Unique (name, guard_name).

### permissions

Spatie permissions, named "<action> <module>" (e.g. `view goals`).

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `name` | varchar(255) | no |  |  |
| `guard_name` | varchar(255) | no |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

Keys and indexes: Unique (name, guard_name).

### model_has_roles

Spatie: which user has which role.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `role_id` | bigint | no |  | PK; FK → `roles.id` (on delete cascade) |
| `model_type` | varchar(255) | no |  | PK |
| `model_id` | bigint | no |  | PK |

Keys and indexes: Primary key (role_id, model_id, model_type); Index (model_id, model_type).

### model_has_permissions

Spatie: permissions given directly to a user.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `permission_id` | bigint | no |  | PK; FK → `permissions.id` (on delete cascade) |
| `model_type` | varchar(255) | no |  | PK |
| `model_id` | bigint | no |  | PK |

Keys and indexes: Primary key (permission_id, model_id, model_type); Index (model_id, model_type).

### role_has_permissions

Spatie: which role grants which permission.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `permission_id` | bigint | no |  | PK; FK → `permissions.id` (on delete cascade) |
| `role_id` | bigint | no |  | PK; FK → `roles.id` (on delete cascade) |

Keys and indexes: Primary key (permission_id, role_id).

### integration_clients

Other systems allowed to push data in (hashed token, abilities such as `workforce:write`), e.g. HR2.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `name` | varchar(255) | no |  |  |
| `system_code` | varchar(255) | no |  | unique |
| `token_hash` | varchar(255) | no |  |  |
| `abilities` | json | no |  |  |
| `is_active` | boolean | no | `true` |  |
| `last_used_at` | timestamp | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### audit_logs

Every write: who, what action, which record, old and new values, IP and browser.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `user_id` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `action` | varchar(255) | no |  |  |
| `entity_type` | varchar(255) | no |  |  |
| `entity_id` | bigint | yes |  |  |
| `old_values` | json | yes |  |  |
| `new_values` | json | yes |  |  |
| `ip_address` | varchar(45) | yes |  |  |
| `user_agent` | text | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `status` | varchar(20) | no | `'success'` |  |
| `method` | varchar(10) | no | `'GET'` |  |
| `description` | text | yes |  |  |
| `metadata` | json | yes |  |  |

Keys and indexes: Index (action, created_at); Index (created_at); Index (entity_type, created_at); Index (status, created_at); Index (user_id, created_at).

### notifications

In-app notifications per user (bell), read or unread.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `user_id` | bigint | no |  | FK → `users.id` (on delete cascade) |
| `type` | varchar(255) | no |  |  |
| `title` | varchar(255) | no |  |  |
| `message` | text | no |  |  |
| `data` | json | yes |  |  |
| `is_read` | boolean | no | `false` |  |
| `read_at` | timestamp | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

Keys and indexes: Index (is_read, created_at); Index (user_id, is_read, created_at).

## Organization

```mermaid
erDiagram
    departments ||--o{ employees : "department_id"
    departments ||--o{ job_positions : "department_id"
    job_positions ||--o{ employees : "job_position_id"
    job_positions ||--o{ position_qualifications : "job_position_id"
```

### departments

Departments with their code and manager.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `name` | varchar(255) | no |  | unique |
| `code` | varchar(255) | no |  | unique |
| `description` | text | yes |  |  |
| `manager_id` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `is_active` | boolean | no | `true` |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |

Keys and indexes: Index (archived_at).

### job_positions

Job positions: title, code, level, list order, headcount, vacancies and requirements.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `department_id` | bigint | yes |  | FK → `departments.id` (on delete set null) |
| `title` | varchar(255) | no |  |  |
| `code` | varchar(255) | no |  | unique |
| `description` | text | yes |  |  |
| `level` | varchar(255) | yes |  |  |
| `is_active` | boolean | no | `true` |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `sort_order` | smallint | no | `0` |  |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |
| `headcount` | smallint | no | `1` |  |
| `vacancies` | smallint | no | `0` |  |
| `vacant_since` | date | yes |  |  |
| `education_requirement` | varchar(255) | yes |  |  |
| `experience_years_required` | smallint | yes |  |  |

Keys and indexes: Index (archived_at).

### employees

Employee records, one per user: employee code, department, position, hire date, status.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `user_id` | bigint | no |  | FK → `users.id` (on delete cascade); unique |
| `department_id` | bigint | no |  | FK → `departments.id` (on delete cascade) |
| `job_position_id` | bigint | no |  | FK → `job_positions.id` (on delete cascade) |
| `employee_code` | varchar(255) | no |  | unique |
| `hire_date` | date | no |  |  |
| `status` | varchar(255) | no | `'active'` | one of: `active`, `inactive`, `terminated` |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |

Keys and indexes: Index (archived_at); Index (department_id, status); Index (job_position_id, status); Index (status).

### position_qualifications

Requirements of a position (competency or skill level, training, certification, education, experience) used to score who qualifies.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `job_position_id` | bigint | no |  | FK → `job_positions.id` (on delete cascade) |
| `type` | varchar(255) | no |  |  |
| `competency_id` | bigint | yes |  | FK → `competencies.id` (on delete set null) |
| `skill_id` | bigint | yes |  | FK → `skills.id` (on delete set null) |
| `training_id` | bigint | yes |  | FK → `trainings.id` (on delete set null) |
| `min_level` | smallint | yes |  |  |
| `description` | varchar(255) | yes |  |  |
| `is_required` | boolean | no | `true` |  |
| `weight` | smallint | no | `1` |  |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

Keys and indexes: Index (archived_at); Index (job_position_id).

## Competency management

```mermaid
erDiagram
    competencies ||--o{ competency_level_criteria : "competency_id"
    competencies ||--o{ employee_competencies : "competency_id"
    competencies ||--o{ skills : "competency_id"
    competency_categories ||--o{ competencies : "competency_category_id"
    skills ||--o{ employee_skills : "skill_id"
```

### competency_categories

Groups of competencies (e.g. Technical Skills, Work Ethics).

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `name` | varchar(255) | no |  |  |
| `description` | text | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |

Keys and indexes: Index (archived_at).

### competencies

Competencies, each in a category, optionally tied to a position.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `competency_category_id` | bigint | no |  | FK → `competency_categories.id` (on delete cascade) |
| `name` | varchar(255) | no |  |  |
| `description` | text | yes |  |  |
| `proficiency_levels` | json | yes |  |  |
| `is_active` | boolean | no | `true` |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |

Keys and indexes: Index (archived_at).

### competency_level_criteria

The five levels of a competency (Beginner to Expert) with the observable criteria for each.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `competency_id` | bigint | no |  | FK → `competencies.id` (on delete cascade) |
| `level` | smallint | no |  |  |
| `label` | varchar(255) | no |  |  |
| `criteria` | text | no | `''` |  |
| `evidence_examples` | text | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

Keys and indexes: Unique (competency_id, level).

### skills

Skills that make up a competency.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `competency_id` | bigint | no |  | FK → `competencies.id` (on delete cascade) |
| `name` | varchar(255) | no |  |  |
| `description` | text | yes |  |  |
| `is_active` | boolean | no | `true` |  |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

Keys and indexes: Index (archived_at).

### employee_competencies

Assessed competency level per employee (with evidence, assessor, suggested level, certification).

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `employee_id` | bigint | no |  | FK → `employees.id` (on delete cascade) |
| `competency_id` | bigint | no |  | FK → `competencies.id` (on delete cascade) |
| `proficiency_level` | smallint | yes |  |  |
| `assessed_at` | timestamp | yes |  |  |
| `assessed_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `notes` | text | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `certified_at` | timestamp | yes |  |  |
| `certified_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |
| `criteria_version` | varchar(64) | yes |  |  |
| `suggested_level` | smallint | yes |  |  |

Keys and indexes: Index (archived_at).

### employee_skills

Rated skill level (1-5) per employee, with evidence.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `employee_id` | bigint | no |  | FK → `employees.id` (on delete cascade) |
| `skill_id` | bigint | no |  | FK → `skills.id` (on delete cascade) |
| `level` | smallint | no |  |  |
| `assessed_at` | timestamp | yes |  |  |
| `assessed_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `evidence` | text | no |  |  |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

Keys and indexes: Index (archived_at); Unique (employee_id, skill_id).

## Goals, KPIs and performance

```mermaid
erDiagram
    goals ||--o{ goal_assignees : "goal_id"
    goals ||--o{ goal_tasks : "goal_id"
    goals ||--o{ goal_updates : "goal_id"
    kpis ||--o{ kpi_measurements : "kpi_id"
    performance_cycles ||--o{ performance_reviews : "performance_cycle_id"
    performance_reviews ||--o{ feedbacks : "performance_review_id"
    performance_reviews ||--o{ review_assessors : "performance_review_id"
```

### goals

Goals with owner, urgency (weight), due date, status and progress.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `title` | varchar(255) | no |  |  |
| `description` | text | yes |  |  |
| `employee_id` | bigint | no |  | FK → `employees.id` (on delete cascade) |
| `manager_id` | bigint | no |  | FK → `users.id` (on delete cascade) |
| `status` | varchar(255) | no | `'draft'` | one of: `draft`, `active`, `completed`, `cancelled` |
| `due_date` | date | yes |  |  |
| `weight` | numeric(5,2) | no | `0` |  |
| `created_by` | bigint | no |  | FK → `users.id` (on delete cascade) |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |

Keys and indexes: Index (archived_at); Index (due_date); Index (employee_id, status); Index (manager_id, status); Index (status).

### goal_assignees

Employees involved in a goal.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `goal_id` | bigint | no |  | FK → `goals.id` (on delete cascade) |
| `employee_id` | bigint | no |  | FK → `employees.id` (on delete cascade) |
| `contribution` | numeric(5,2) | no | `0` |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

Keys and indexes: Unique (goal_id, employee_id).

### goal_tasks

Tasks of a goal; completing them drives the goal progress.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `goal_id` | bigint | no |  | FK → `goals.id` (on delete cascade) |
| `employee_id` | bigint | yes |  | FK → `employees.id` (on delete set null) |
| `title` | varchar(255) | no |  |  |
| `is_done` | boolean | no | `false` |  |
| `done_at` | timestamp | yes |  |  |
| `done_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### goal_updates

Progress check-ins on a goal.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `goal_id` | bigint | no |  | FK → `goals.id` (on delete cascade) |
| `employee_id` | bigint | no |  | FK → `employees.id` (on delete cascade) |
| `progress_percent` | numeric(5,2) | no | `0` |  |
| `note` | text | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### kpis

KPIs: target, unit, direction (higher or lower is better), source module, frequency.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `name` | varchar(255) | no |  |  |
| `description` | text | yes |  |  |
| `department_id` | bigint | yes |  | FK → `departments.id` (on delete set null) |
| `target_value` | numeric(10,2) | no | `0` |  |
| `unit` | varchar(255) | yes |  |  |
| `frequency` | varchar(255) | yes |  |  |
| `is_active` | boolean | no | `true` |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `source` | varchar(255) | no | `'manual'` |  |
| `calculated_at` | timestamp | yes |  |  |
| `direction` | varchar(10) | no | `'higher'` |  |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |

Keys and indexes: Index (archived_at).

### kpi_measurements

Measured KPI values per employee and date, with the AI note and the data points behind automatic values.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `kpi_id` | bigint | no |  | FK → `kpis.id` (on delete cascade) |
| `employee_id` | bigint | no |  | FK → `employees.id` (on delete cascade) |
| `measured_value` | numeric(10,2) | no | `0` |  |
| `measured_at` | timestamp | no |  |  |
| `notes` | text | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `ai_insight` | text | yes |  |  |
| `ai_insight_at` | timestamp | yes |  |  |
| `data_points` | integer | yes |  |  |

### performance_cycles

Review periods (e.g. a quarter or year).

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `name` | varchar(255) | no |  |  |
| `start_date` | date | no |  |  |
| `end_date` | date | no |  |  |
| `status` | varchar(255) | no | `'planning'` | one of: `planning`, `active`, `closed` |
| `created_by` | bigint | no |  | FK → `users.id` (on delete cascade) |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |

Keys and indexes: Index (archived_at).

### performance_reviews

One review per employee per cycle: reviewer, status, overall score.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `performance_cycle_id` | bigint | no |  | FK → `performance_cycles.id` (on delete cascade) |
| `employee_id` | bigint | no |  | FK → `employees.id` (on delete cascade) |
| `manager_id` | bigint | no |  | FK → `users.id` (on delete cascade) |
| `status` | varchar(255) | no | `'pending'` | one of: `pending`, `self_review`, `manager_review`, `completed` |
| `overall_score` | numeric(5,2) | yes |  |  |
| `summary` | text | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |

Keys and indexes: Index (archived_at); Index (employee_id, status); Index (manager_id, status); Unique (performance_cycle_id, employee_id); Index (status).

### review_assessors

Individual assessments inside a review (self, manager, peer), with score and comments.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `performance_review_id` | bigint | no |  | FK → `performance_reviews.id` (on delete cascade) |
| `assessor_id` | bigint | no |  | FK → `users.id` (on delete cascade) |
| `assessment_type` | varchar(255) | no |  | one of: `self`, `manager`, `peer` |
| `score` | numeric(5,2) | yes |  |  |
| `comments` | text | yes |  |  |
| `completed_at` | timestamp | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

Keys and indexes: Unique (performance_review_id, assessor_id).

### feedbacks

Feedback given from one user to another, optionally anonymous, optionally tied to a review.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `performance_review_id` | bigint | no |  | FK → `performance_reviews.id` (on delete cascade) |
| `from_user_id` | bigint | no |  | FK → `users.id` (on delete cascade) |
| `to_user_id` | bigint | no |  | FK → `users.id` (on delete cascade) |
| `feedback_type` | varchar(255) | no |  |  |
| `content` | text | no |  |  |
| `is_anonymous` | boolean | no | `false` |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |

Keys and indexes: Index (archived_at).

### performance_improvement_plans

Improvement plans for an employee: objectives, dates, status, progress.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `employee_id` | bigint | no |  | FK → `employees.id` (on delete cascade) |
| `manager_id` | bigint | no |  | FK → `users.id` (on delete cascade) |
| `title` | varchar(255) | no |  |  |
| `reason` | text | no |  |  |
| `objectives` | text | no |  |  |
| `start_date` | date | no |  |  |
| `end_date` | date | no |  |  |
| `status` | varchar(255) | no | `'active'` | one of: `active`, `completed`, `cancelled` |
| `progress` | integer | no | `0` |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

## Learning management

```mermaid
erDiagram
    course_modules ||--o{ lessons : "course_module_id"
    course_modules ||--o{ module_materials : "course_module_id"
    courses ||--o{ course_attendances : "course_id"
    courses ||--o{ course_modules : "course_id"
    courses ||--o{ enrollments : "course_id"
    enrollments ||--o{ progress : "enrollment_id"
    lessons ||--o{ progress : "lesson_id"
```

### courses

Courses: schedule (dates and daily session times), trainer, linked competency, published flag.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `title` | varchar(255) | no |  |  |
| `description` | text | yes |  |  |
| `category` | varchar(255) | yes |  |  |
| `thumbnail` | varchar(255) | yes |  |  |
| `duration_minutes` | integer | no | `0` |  |
| `is_published` | boolean | no | `false` |  |
| `created_by` | bigint | no |  | FK → `users.id` (on delete cascade) |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `start_date` | date | yes |  |  |
| `end_date` | date | yes |  |  |
| `session_start_time` | time | yes |  |  |
| `session_end_time` | time | yes |  |  |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |
| `trainer_id` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `competency_id` | bigint | yes |  | FK → `competencies.id` (on delete set null) |

Keys and indexes: Index (archived_at).

### course_modules

Modules of a course, in order.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `course_id` | bigint | no |  | FK → `courses.id` (on delete cascade) |
| `title` | varchar(255) | no |  |  |
| `order_index` | integer | no | `0` |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |

Keys and indexes: Index (archived_at).

### lessons

Lessons of a module (content, video link, duration, order).

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `course_module_id` | bigint | no |  | FK → `course_modules.id` (on delete cascade) |
| `title` | varchar(255) | no |  |  |
| `content` | text | yes |  |  |
| `video_url` | varchar(255) | yes |  |  |
| `order_index` | integer | no | `0` |  |
| `duration_minutes` | integer | no | `0` |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |

Keys and indexes: Index (archived_at).

### module_materials

Files and video links attached to a module (files stored in the database, up to 4 MB).

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `course_module_id` | bigint | no |  | FK → `course_modules.id` (on delete cascade) |
| `type` | varchar(10) | no |  |  |
| `title` | varchar(255) | no |  |  |
| `url` | varchar(2000) | yes |  |  |
| `file_name` | varchar(255) | yes |  |  |
| `mime_type` | varchar(150) | yes |  |  |
| `size_bytes` | integer | yes |  |  |
| `content` | text | yes |  |  |
| `created_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |

Keys and indexes: Index (archived_at).

### enrollments

Employee enrolments in courses, status and certificate grant.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `employee_id` | bigint | no |  | FK → `employees.id` (on delete cascade) |
| `course_id` | bigint | no |  | FK → `courses.id` (on delete cascade) |
| `status` | varchar(255) | no | `'enrolled'` | one of: `enrolled`, `in_progress`, `completed`, `dropped` |
| `enrolled_at` | timestamp | no |  |  |
| `completed_at` | timestamp | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `certificate_granted_at` | timestamp | yes |  |  |
| `certificate_granted_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |

Keys and indexes: Index (archived_at); Index (course_id, status); Unique (employee_id, course_id); Index (employee_id, status); Index (status).

### progress

Lesson completion per enrolment.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `enrollment_id` | bigint | no |  | FK → `enrollments.id` (on delete cascade) |
| `lesson_id` | bigint | no |  | FK → `lessons.id` (on delete cascade) |
| `is_completed` | boolean | no | `false` |  |
| `completed_at` | timestamp | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

Keys and indexes: Unique (enrollment_id, lesson_id).

### course_attendances

Attendance of each daily course session.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `course_id` | bigint | no |  | FK → `courses.id` (on delete cascade) |
| `employee_id` | bigint | no |  | FK → `employees.id` (on delete cascade) |
| `session_date` | date | no |  |  |
| `status` | varchar(20) | no |  |  |
| `recorded_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

Keys and indexes: Unique (course_id, employee_id, session_date).

## Training management

```mermaid
erDiagram
    exams ||--o{ exam_attempts : "exam_id"
    exams ||--o{ exam_questions : "exam_id"
    training_sessions ||--o{ attendance : "training_session_id"
    training_sessions ||--o{ evaluations : "training_session_id"
    trainings ||--o{ training_sessions : "training_id"
```

### trainings

Training programmes: trainer (account or name), location, mandatory flag, linked course and competency.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `title` | varchar(255) | no |  |  |
| `description` | text | yes |  |  |
| `trainer` | varchar(255) | yes |  |  |
| `location` | varchar(255) | yes |  |  |
| `is_mandatory` | boolean | no | `false` |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |
| `trainer_id` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `course_id` | bigint | yes |  | FK → `courses.id` (on delete set null) |
| `competency_id` | bigint | yes |  | FK → `competencies.id` (on delete set null) |

Keys and indexes: Index (archived_at).

### training_sessions

Scheduled sessions of a training (start, end, capacity, status).

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `training_id` | bigint | no |  | FK → `trainings.id` (on delete cascade) |
| `start_time` | timestamp | no |  |  |
| `end_time` | timestamp | no |  |  |
| `capacity` | integer | no | `0` |  |
| `status` | varchar(255) | no | `'scheduled'` | one of: `scheduled`, `ongoing`, `completed`, `cancelled` |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |

Keys and indexes: Index (archived_at).

### attendance

Attendance per session and employee, with check-in time and certificate grant.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `training_session_id` | bigint | no |  | FK → `training_sessions.id` (on delete cascade) |
| `employee_id` | bigint | no |  | FK → `employees.id` (on delete cascade) |
| `status` | varchar(255) | no | `'present'` | one of: `present`, `absent`, `late`, `excused` |
| `check_in` | timestamp | yes |  |  |
| `notes` | text | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `certificate_granted_at` | timestamp | yes |  |  |
| `certificate_granted_by` | bigint | yes |  | FK → `users.id` (on delete set null) |

Keys and indexes: Unique (training_session_id, employee_id).

### evaluations

Trainees' rating and feedback of a session.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `training_session_id` | bigint | no |  | FK → `training_sessions.id` (on delete cascade) |
| `employee_id` | bigint | no |  | FK → `employees.id` (on delete cascade) |
| `rating` | smallint | no | `0` |  |
| `feedback` | text | yes |  |  |
| `evaluated_at` | timestamp | no |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

Keys and indexes: Unique (training_session_id, employee_id).

### trainer_profiles

Profile of a trainer account: specializations, bio, experience, certifications, internal or external.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `user_id` | bigint | no |  | FK → `users.id` (on delete cascade); unique |
| `employee_id` | bigint | yes |  | FK → `employees.id` (on delete set null) |
| `specializations` | json | yes |  |  |
| `bio` | text | yes |  |  |
| `years_experience` | smallint | yes |  |  |
| `certifications` | json | yes |  |  |
| `availability_notes` | text | yes |  |  |
| `is_external` | boolean | no | `false` |  |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

Keys and indexes: Index (archived_at).

### exams

Exams attached to a training: pass mark, time limit, attempts, availability, prerequisite course.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `examinable_type` | varchar(255) | no |  |  |
| `examinable_id` | bigint | no |  |  |
| `title` | varchar(255) | no |  |  |
| `instructions` | text | yes |  |  |
| `passing_percent` | smallint | no |  |  |
| `time_limit_minutes` | integer | yes |  |  |
| `max_attempts` | smallint | no | `2` |  |
| `shuffle_questions` | boolean | no | `false` |  |
| `available_from` | timestamp | yes |  |  |
| `available_until` | timestamp | yes |  |  |
| `is_published` | boolean | no | `false` |  |
| `created_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `prerequisite_course_id` | bigint | yes |  | FK → `courses.id` (on delete set null) |

Keys and indexes: Index (archived_at); Index (examinable_type, examinable_id).

### exam_questions

Questions of an exam: type, options, correct answer, points.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `exam_id` | bigint | no |  | FK → `exams.id` (on delete cascade) |
| `type` | varchar(255) | no |  |  |
| `prompt` | text | no |  |  |
| `options` | json | yes |  |  |
| `correct` | json | yes |  |  |
| `points` | smallint | no | `1` |  |
| `explanation` | text | yes |  |  |
| `sort_order` | smallint | no | `0` |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### exam_attempts

Attempts by employees: answers, score, percent, passed, grading.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `exam_id` | bigint | no |  | FK → `exams.id` (on delete cascade) |
| `employee_id` | bigint | no |  | FK → `employees.id` (on delete cascade) |
| `attempt_no` | smallint | no |  |  |
| `started_at` | timestamp | no |  |  |
| `submitted_at` | timestamp | yes |  |  |
| `answers` | json | yes |  |  |
| `score_points` | numeric(8,2) | yes |  |  |
| `max_points` | numeric(8,2) | yes |  |  |
| `percent` | numeric(5,2) | yes |  |  |
| `passed` | boolean | yes |  |  |
| `graded_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `graded_at` | timestamp | yes |  |  |
| `status` | varchar(255) | no | `'in_progress'` |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

Keys and indexes: Index (exam_id, employee_id).

## Succession planning and workforce data

```mermaid
erDiagram
    succession_positions ||--o{ successor_pools : "succession_position_id"
```

### succession_positions

Positions being planned for: critical flag, urgency, readiness required, status.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `job_position_id` | bigint | no |  | FK → `job_positions.id` (on delete cascade) |
| `is_critical` | boolean | no | `false` |  |
| `readiness_required` | integer | no | `0` |  |
| `potential_successors` | integer | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `status` | varchar(255) | no | `'active'` |  |
| `urgency` | varchar(255) | yes |  |  |
| `notes` | text | yes |  |  |
| `target_date` | date | yes |  |  |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |

Keys and indexes: Index (archived_at); Index (is_critical).

### successor_pools

Candidates for a succession position: readiness level, match score and the readiness basis behind it.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `succession_position_id` | bigint | no |  | FK → `succession_positions.id` (on delete cascade) |
| `employee_id` | bigint | no |  | FK → `employees.id` (on delete cascade) |
| `readiness` | integer | no | `0` |  |
| `match_score` | numeric(5,2) | no | `0` |  |
| `notes` | text | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `readiness_level` | varchar(255) | no | `'not_ready'` |  |
| `status` | varchar(255) | no | `'active'` |  |
| `added_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |
| `basis` | json | yes |  |  |
| `basis_calculated_at` | timestamp | yes |  |  |
| `override_reason` | varchar(255) | yes |  |  |

Keys and indexes: Index (archived_at); Unique (succession_position_id, employee_id).

### career_development_plans

Career plans per employee towards a target position.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `employee_id` | bigint | no |  | FK → `employees.id` (on delete cascade) |
| `title` | varchar(255) | no |  |  |
| `objectives` | text | yes |  |  |
| `target_job_position_id` | bigint | yes |  | FK → `job_positions.id` (on delete set null) |
| `status` | varchar(255) | no | `'active'` | one of: `active`, `completed`, `cancelled` |
| `progress` | integer | no | `0` |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |

Keys and indexes: Index (archived_at).

### workforce_records

Attendance, lateness, leave and overtime per employee per period, received from HR2 (API or CSV).

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `employee_id` | bigint | no |  | FK → `employees.id` (on delete cascade) |
| `period_start` | date | no |  |  |
| `period_end` | date | no |  |  |
| `scheduled_days` | smallint | no | `0` |  |
| `days_present` | smallint | no | `0` |  |
| `days_absent` | smallint | no | `0` |  |
| `late_count` | smallint | no | `0` |  |
| `total_late_minutes` | integer | no | `0` |  |
| `overtime_hours` | numeric(6,2) | no | `0` |  |
| `leave_days` | smallint | no | `0` |  |
| `unexcused_absences` | smallint | no | `0` |  |
| `disciplinary_actions` | smallint | no | `0` |  |
| `attendance_rate` | numeric(5,2) | yes |  |  |
| `source` | varchar(255) | no |  |  |
| `external_ref` | varchar(255) | yes |  |  |
| `received_at` | timestamp | yes |  |  |
| `raw` | json | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

Keys and indexes: Unique (employee_id, period_start, period_end, source); Index (employee_id, period_start).

## Social recognition

```mermaid
erDiagram
    badges ||--o{ recognitions : "badge_id"
    recognition_categories ||--o{ recognitions : "recognition_category_id"
```

### recognition_categories

Kinds of recognition (e.g. Teamwork, Innovation).

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `name` | varchar(255) | no |  |  |
| `description` | text | yes |  |  |
| `points` | integer | no | `0` |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |

Keys and indexes: Index (archived_at).

### badges

Badges that can be awarded, with points.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `name` | varchar(255) | no |  | unique |
| `description` | text | yes |  |  |
| `icon` | varchar(255) | yes |  |  |
| `criteria` | text | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `points` | integer | no | `0` |  |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |

Keys and indexes: Index (archived_at).

### recognitions

Recognition given from one employee to another: category or badge, points, approval status.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `from_employee_id` | bigint | no |  | FK → `employees.id` (on delete cascade) |
| `to_employee_id` | bigint | no |  | FK → `employees.id` (on delete cascade) |
| `recognition_category_id` | bigint | yes |  | FK → `recognition_categories.id` (on delete cascade) |
| `badge_id` | bigint | yes |  | FK → `badges.id` (on delete set null) |
| `message` | text | yes |  |  |
| `points` | integer | no | `0` |  |
| `status` | varchar(255) | no | `'pending'` | one of: `pending`, `approved`, `rejected` |
| `approved_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `approved_at` | timestamp | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `title` | varchar(255) | yes |  |  |
| `description` | text | yes |  |  |
| `recognized_at` | timestamp | yes |  |  |
| `archived_at` | timestamp | yes |  |  |
| `archived_by` | bigint | yes |  | FK → `users.id` (on delete set null) |
| `archive_reason` | varchar(255) | yes |  |  |

Keys and indexes: Index (archived_at); Index (from_employee_id, status); Index (recognized_at); Index (status); Index (to_employee_id, status).

### points

Points earned per employee and where they came from.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `employee_id` | bigint | no |  | FK → `employees.id` (on delete cascade) |
| `points` | integer | no | `0` |  |
| `source_type` | varchar(255) | no |  |  |
| `source_id` | bigint | no |  |  |
| `description` | text | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

## AI and machine learning

### ai_scores

Rule-based scores per employee (performance, competency, engagement) and the factors behind them.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `employee_id` | bigint | no |  | FK → `employees.id` (on delete cascade) |
| `metric_type` | varchar(255) | no |  | one of: `performance`, `competency`, `engagement` |
| `score` | numeric(5,2) | no | `0` |  |
| `factors` | json | yes |  |  |
| `calculated_at` | timestamp | no |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### recommendations

Suggested trainings, courses, goals or career steps per employee, accepted or dismissed.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `employee_id` | bigint | no |  | FK → `employees.id` (on delete cascade) |
| `type` | varchar(255) | no |  | one of: `training`, `goal`, `successor`, `career` |
| `title` | varchar(255) | no |  |  |
| `description` | text | yes |  |  |
| `confidence` | numeric(5,2) | no | `0` |  |
| `reason` | text | yes |  |  |
| `is_accepted` | boolean | no | `false` |  |
| `accepted_at` | timestamp | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `competency_id` | bigint | yes |  | FK → `competencies.id` (on delete set null) |
| `course_id` | bigint | yes |  | FK → `courses.id` (on delete set null) |
| `training_id` | bigint | yes |  | FK → `trainings.id` (on delete set null) |
| `dismissed_at` | timestamp | yes |  |  |

### ml_predictions

Predictions of the trained models: model and version, predicted label, probabilities, top features, whether it was followed.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `employee_id` | bigint | yes |  | FK → `employees.id` (on delete set null) |
| `model` | varchar(4) | no |  |  |
| `model_version` | varchar(255) | no |  |  |
| `predicted_label` | varchar(255) | no |  |  |
| `probabilities` | json | yes |  |  |
| `top_features` | json | yes |  |  |
| `followed` | boolean | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

Keys and indexes: Index (model, created_at).

## Framework tables

### migrations

Which migrations have run.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | integer | no |  | PK, auto-increment |
| `migration` | varchar(255) | no |  |  |
| `batch` | integer | no |  |  |

### cache

Cache store when `CACHE_STORE=database`.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `key` | varchar(255) | no |  | PK |
| `value` | text | no |  |  |
| `expiration` | integer | no |  |  |

Keys and indexes: Index (expiration).

### cache_locks

Cache locks.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `key` | varchar(255) | no |  | PK |
| `owner` | varchar(255) | no |  |  |
| `expiration` | integer | no |  |  |

Keys and indexes: Index (expiration).

### jobs

Queued jobs (the app runs jobs immediately).

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `queue` | varchar(255) | no |  |  |
| `payload` | text | no |  |  |
| `attempts` | smallint | no |  |  |
| `reserved_at` | integer | yes |  |  |
| `available_at` | integer | no |  |  |
| `created_at` | integer | no |  |  |

Keys and indexes: Index (queue).

### job_batches

Queued job batches.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | varchar(255) | no |  | PK |
| `name` | varchar(255) | no |  |  |
| `total_jobs` | integer | no |  |  |
| `pending_jobs` | integer | no |  |  |
| `failed_jobs` | integer | no |  |  |
| `failed_job_ids` | text | no |  |  |
| `options` | text | yes |  |  |
| `cancelled_at` | integer | yes |  |  |
| `created_at` | integer | no |  |  |
| `finished_at` | integer | yes |  |  |

### failed_jobs

Jobs that failed.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| `id` | bigint | no |  | PK, auto-increment |
| `uuid` | varchar(255) | no |  | unique |
| `connection` | text | no |  |  |
| `queue` | text | no |  |  |
| `payload` | text | no |  |  |
| `exception` | text | no |  |  |
| `failed_at` | timestamp | no | `CURRENT_TIMESTAMP` |  |
