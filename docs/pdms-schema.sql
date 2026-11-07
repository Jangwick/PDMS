-- PDMS (Performance & Development Management System) — PostgreSQL schema
-- Generated 2026-11-07 from the 74 Laravel migrations in backend/database/migrations (commit 8e4ca34).
-- These are the exact statements the migrations run on PostgreSQL, in order, as produced by Laravel's
-- PostgreSQL grammar. Running this file on an empty database gives the same schema as `php artisan migrate`.
--
-- 68 tables, 459 statements. Left out on purpose:
--   * 8 data statements (selects/updates that adjust existing rows; an empty database has none).
--   * the old "quizzes" table, which one migration creates and a later one drops (3 statements).
-- At the end, every migration is recorded in Laravel's "migrations" table as already run, and
-- row-level security is turned on for the tables whose migrations do not do it themselves,
-- matching the Supabase database. Remove that section if your database does not use RLS.
--
-- Usage:   psql "<connection string>" -v ON_ERROR_STOP=1 -f pdms-schema.sql
-- Demo data is not included; load it with `php artisan db:seed` after the schema exists.

BEGIN;

-- (Laravel) migrations table
create table "migrations" ("id" serial not null primary key, "migration" varchar(255) not null, "batch" integer not null);

-- 0001_01_01_000000_create_users_table.php
create table "users" ("id" bigserial not null primary key, "name" varchar(255) not null, "email" varchar(255) not null, "email_verified_at" timestamp(0) without time zone null, "password" varchar(255) not null, "remember_token" varchar(100) null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "users" add constraint "users_email_unique" unique ("email");
create table "password_reset_tokens" ("email" varchar(255) not null, "token" varchar(255) not null, "created_at" timestamp(0) without time zone null);
alter table "password_reset_tokens" add primary key ("email");
create table "sessions" ("id" varchar(255) not null, "user_id" bigint null, "ip_address" varchar(45) null, "user_agent" text null, "payload" text not null, "last_activity" integer not null);
alter table "sessions" add primary key ("id");
create index "sessions_user_id_index" on "sessions" ("user_id");
create index "sessions_last_activity_index" on "sessions" ("last_activity");

-- 0001_01_01_000001_create_cache_table.php
create table "cache" ("key" varchar(255) not null, "value" text not null, "expiration" integer not null);
alter table "cache" add primary key ("key");
create index "cache_expiration_index" on "cache" ("expiration");
create table "cache_locks" ("key" varchar(255) not null, "owner" varchar(255) not null, "expiration" integer not null);
alter table "cache_locks" add primary key ("key");
create index "cache_locks_expiration_index" on "cache_locks" ("expiration");

-- 0001_01_01_000002_create_jobs_table.php
create table "jobs" ("id" bigserial not null primary key, "queue" varchar(255) not null, "payload" text not null, "attempts" smallint not null, "reserved_at" integer null, "available_at" integer not null, "created_at" integer not null);
create index "jobs_queue_index" on "jobs" ("queue");
create table "job_batches" ("id" varchar(255) not null, "name" varchar(255) not null, "total_jobs" integer not null, "pending_jobs" integer not null, "failed_jobs" integer not null, "failed_job_ids" text not null, "options" text null, "cancelled_at" integer null, "created_at" integer not null, "finished_at" integer null);
alter table "job_batches" add primary key ("id");
create table "failed_jobs" ("id" bigserial not null primary key, "uuid" varchar(255) not null, "connection" text not null, "queue" text not null, "payload" text not null, "exception" text not null, "failed_at" timestamp(0) without time zone not null default CURRENT_TIMESTAMP);
alter table "failed_jobs" add constraint "failed_jobs_uuid_unique" unique ("uuid");

-- 2026_08_18_000500_create_departments_table.php
create table "departments" ("id" bigserial not null primary key, "name" varchar(255) not null, "code" varchar(255) not null, "description" text null, "manager_id" bigint null, "is_active" boolean not null default '1', "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "departments" add constraint "departments_manager_id_foreign" foreign key ("manager_id") references "users" ("id") on delete set null;
alter table "departments" add constraint "departments_name_unique" unique ("name");
alter table "departments" add constraint "departments_code_unique" unique ("code");

-- 2026_08_18_000501_create_job_positions_table.php
create table "job_positions" ("id" bigserial not null primary key, "department_id" bigint null, "title" varchar(255) not null, "code" varchar(255) not null, "description" text null, "level" varchar(255) null, "is_active" boolean not null default '1', "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "job_positions" add constraint "job_positions_department_id_foreign" foreign key ("department_id") references "departments" ("id") on delete set null;
alter table "job_positions" add constraint "job_positions_code_unique" unique ("code");

-- 2026_08_18_000502_create_employees_table.php
create table "employees" ("id" bigserial not null primary key, "user_id" bigint not null, "department_id" bigint not null, "job_position_id" bigint not null, "employee_code" varchar(255) not null, "hire_date" date not null, "status" varchar(255) check ("status" in ('active', 'inactive', 'terminated')) not null default 'active', "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "employees" add constraint "employees_user_id_foreign" foreign key ("user_id") references "users" ("id") on delete cascade;
alter table "employees" add constraint "employees_department_id_foreign" foreign key ("department_id") references "departments" ("id") on delete cascade;
alter table "employees" add constraint "employees_job_position_id_foreign" foreign key ("job_position_id") references "job_positions" ("id") on delete cascade;
alter table "employees" add constraint "employees_user_id_unique" unique ("user_id");
alter table "employees" add constraint "employees_employee_code_unique" unique ("employee_code");

-- 2026_08_18_000503_create_competency_categories_table.php
create table "competency_categories" ("id" bigserial not null primary key, "name" varchar(255) not null, "description" text null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);

-- 2026_08_18_000504_create_competencies_table.php
create table "competencies" ("id" bigserial not null primary key, "competency_category_id" bigint not null, "name" varchar(255) not null, "description" text null, "proficiency_levels" json null, "is_active" boolean not null default '1', "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "competencies" add constraint "competencies_competency_category_id_foreign" foreign key ("competency_category_id") references "competency_categories" ("id") on delete cascade;

-- 2026_08_18_000505_create_courses_table.php
create table "courses" ("id" bigserial not null primary key, "title" varchar(255) not null, "description" text null, "category" varchar(255) null, "thumbnail" varchar(255) null, "duration_minutes" integer not null default '0', "is_published" boolean not null default '0', "created_by" bigint not null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "courses" add constraint "courses_created_by_foreign" foreign key ("created_by") references "users" ("id") on delete cascade;

-- 2026_08_18_000506_create_performance_cycles_table.php
create table "performance_cycles" ("id" bigserial not null primary key, "name" varchar(255) not null, "start_date" date not null, "end_date" date not null, "status" varchar(255) check ("status" in ('planning', 'active', 'closed')) not null default 'planning', "created_by" bigint not null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "performance_cycles" add constraint "performance_cycles_created_by_foreign" foreign key ("created_by") references "users" ("id") on delete cascade;

-- 2026_08_18_000507_create_goals_table.php
create table "goals" ("id" bigserial not null primary key, "title" varchar(255) not null, "description" text null, "employee_id" bigint not null, "manager_id" bigint not null, "status" varchar(255) check ("status" in ('draft', 'active', 'completed', 'cancelled')) not null default 'draft', "due_date" date null, "weight" decimal(5, 2) not null default '0', "created_by" bigint not null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "goals" add constraint "goals_employee_id_foreign" foreign key ("employee_id") references "employees" ("id") on delete cascade;
alter table "goals" add constraint "goals_manager_id_foreign" foreign key ("manager_id") references "users" ("id") on delete cascade;
alter table "goals" add constraint "goals_created_by_foreign" foreign key ("created_by") references "users" ("id") on delete cascade;

-- 2026_08_18_000508_create_kpis_table.php
create table "kpis" ("id" bigserial not null primary key, "name" varchar(255) not null, "description" text null, "department_id" bigint null, "target_value" decimal(10, 2) not null default '0', "unit" varchar(255) null, "frequency" varchar(255) null, "is_active" boolean not null default '1', "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "kpis" add constraint "kpis_department_id_foreign" foreign key ("department_id") references "departments" ("id") on delete set null;

-- 2026_08_18_000509_create_trainings_table.php
create table "trainings" ("id" bigserial not null primary key, "title" varchar(255) not null, "description" text null, "trainer" varchar(255) null, "location" varchar(255) null, "is_mandatory" boolean not null default '0', "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);

-- 2026_08_18_000510_create_training_sessions_table.php
create table "training_sessions" ("id" bigserial not null primary key, "training_id" bigint not null, "start_time" timestamp(0) without time zone not null, "end_time" timestamp(0) without time zone not null, "capacity" integer not null default '0', "status" varchar(255) check ("status" in ('scheduled', 'ongoing', 'completed', 'cancelled')) not null default 'scheduled', "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "training_sessions" add constraint "training_sessions_training_id_foreign" foreign key ("training_id") references "trainings" ("id") on delete cascade;

-- 2026_08_18_000511_create_succession_positions_table.php
create table "succession_positions" ("id" bigserial not null primary key, "job_position_id" bigint not null, "is_critical" boolean not null default '0', "readiness_required" integer not null default '0', "potential_successors" integer null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "succession_positions" add constraint "succession_positions_job_position_id_foreign" foreign key ("job_position_id") references "job_positions" ("id") on delete cascade;

-- 2026_08_18_000512_create_recognition_categories_table.php
create table "recognition_categories" ("id" bigserial not null primary key, "name" varchar(255) not null, "description" text null, "points" integer not null default '0', "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);

-- 2026_08_18_000513_create_badges_table.php
create table "badges" ("id" bigserial not null primary key, "name" varchar(255) not null, "description" text null, "icon" varchar(255) null, "criteria" text null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "badges" add constraint "badges_name_unique" unique ("name");

-- 2026_08_18_000514_create_points_table.php
create table "points" ("id" bigserial not null primary key, "employee_id" bigint not null, "points" integer not null default '0', "source_type" varchar(255) not null, "source_id" bigint not null, "description" text null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "points" add constraint "points_employee_id_foreign" foreign key ("employee_id") references "employees" ("id") on delete cascade;

-- 2026_08_18_000515_create_employee_competencies_table.php
create table "employee_competencies" ("id" bigserial not null primary key, "employee_id" bigint not null, "competency_id" bigint not null, "proficiency_level" varchar(255) null, "assessed_at" timestamp(0) without time zone null, "assessed_by" bigint null, "notes" text null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "employee_competencies" add constraint "employee_competencies_employee_id_foreign" foreign key ("employee_id") references "employees" ("id") on delete cascade;
alter table "employee_competencies" add constraint "employee_competencies_competency_id_foreign" foreign key ("competency_id") references "competencies" ("id") on delete cascade;
alter table "employee_competencies" add constraint "employee_competencies_assessed_by_foreign" foreign key ("assessed_by") references "users" ("id") on delete set null;

-- 2026_08_18_000516_create_goal_assignees_table.php
create table "goal_assignees" ("id" bigserial not null primary key, "goal_id" bigint not null, "employee_id" bigint not null, "contribution" decimal(5, 2) not null default '0', "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "goal_assignees" add constraint "goal_assignees_goal_id_foreign" foreign key ("goal_id") references "goals" ("id") on delete cascade;
alter table "goal_assignees" add constraint "goal_assignees_employee_id_foreign" foreign key ("employee_id") references "employees" ("id") on delete cascade;
alter table "goal_assignees" add constraint "goal_assignees_goal_id_employee_id_unique" unique ("goal_id", "employee_id");

-- 2026_08_18_000517_create_goal_updates_table.php
create table "goal_updates" ("id" bigserial not null primary key, "goal_id" bigint not null, "employee_id" bigint not null, "progress_percent" decimal(5, 2) not null default '0', "note" text null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "goal_updates" add constraint "goal_updates_goal_id_foreign" foreign key ("goal_id") references "goals" ("id") on delete cascade;
alter table "goal_updates" add constraint "goal_updates_employee_id_foreign" foreign key ("employee_id") references "employees" ("id") on delete cascade;

-- 2026_08_18_000518_create_kpi_measurements_table.php
create table "kpi_measurements" ("id" bigserial not null primary key, "kpi_id" bigint not null, "employee_id" bigint not null, "measured_value" decimal(10, 2) not null default '0', "measured_at" timestamp(0) without time zone not null, "notes" text null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "kpi_measurements" add constraint "kpi_measurements_kpi_id_foreign" foreign key ("kpi_id") references "kpis" ("id") on delete cascade;
alter table "kpi_measurements" add constraint "kpi_measurements_employee_id_foreign" foreign key ("employee_id") references "employees" ("id") on delete cascade;

-- 2026_08_18_000519_create_performance_reviews_table.php
create table "performance_reviews" ("id" bigserial not null primary key, "performance_cycle_id" bigint not null, "employee_id" bigint not null, "manager_id" bigint not null, "status" varchar(255) check ("status" in ('pending', 'self_review', 'manager_review', 'completed')) not null default 'pending', "overall_score" decimal(5, 2) null, "summary" text null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "performance_reviews" add constraint "performance_reviews_performance_cycle_id_foreign" foreign key ("performance_cycle_id") references "performance_cycles" ("id") on delete cascade;
alter table "performance_reviews" add constraint "performance_reviews_employee_id_foreign" foreign key ("employee_id") references "employees" ("id") on delete cascade;
alter table "performance_reviews" add constraint "performance_reviews_manager_id_foreign" foreign key ("manager_id") references "users" ("id") on delete cascade;
alter table "performance_reviews" add constraint "performance_reviews_performance_cycle_id_employee_id_unique" unique ("performance_cycle_id", "employee_id");

-- 2026_08_18_000520_create_review_assessors_table.php
create table "review_assessors" ("id" bigserial not null primary key, "performance_review_id" bigint not null, "assessor_id" bigint not null, "assessment_type" varchar(255) check ("assessment_type" in ('self', 'manager', 'peer')) not null, "score" decimal(5, 2) null, "comments" text null, "completed_at" timestamp(0) without time zone null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "review_assessors" add constraint "review_assessors_performance_review_id_foreign" foreign key ("performance_review_id") references "performance_reviews" ("id") on delete cascade;
alter table "review_assessors" add constraint "review_assessors_assessor_id_foreign" foreign key ("assessor_id") references "users" ("id") on delete cascade;
alter table "review_assessors" add constraint "review_assessors_performance_review_id_assessor_id_unique" unique ("performance_review_id", "assessor_id");

-- 2026_08_18_000521_create_feedbacks_table.php
create table "feedbacks" ("id" bigserial not null primary key, "performance_review_id" bigint not null, "from_user_id" bigint not null, "to_user_id" bigint not null, "feedback_type" varchar(255) not null, "content" text not null, "is_anonymous" boolean not null default '0', "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "feedbacks" add constraint "feedbacks_performance_review_id_foreign" foreign key ("performance_review_id") references "performance_reviews" ("id") on delete cascade;
alter table "feedbacks" add constraint "feedbacks_from_user_id_foreign" foreign key ("from_user_id") references "users" ("id") on delete cascade;
alter table "feedbacks" add constraint "feedbacks_to_user_id_foreign" foreign key ("to_user_id") references "users" ("id") on delete cascade;

-- 2026_08_18_000522_create_performance_improvement_plans_table.php
create table "performance_improvement_plans" ("id" bigserial not null primary key, "employee_id" bigint not null, "manager_id" bigint not null, "title" varchar(255) not null, "reason" text not null, "objectives" text not null, "start_date" date not null, "end_date" date not null, "status" varchar(255) check ("status" in ('active', 'completed', 'cancelled')) not null default 'active', "progress" integer not null default '0', "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "performance_improvement_plans" add constraint "performance_improvement_plans_employee_id_foreign" foreign key ("employee_id") references "employees" ("id") on delete cascade;
alter table "performance_improvement_plans" add constraint "performance_improvement_plans_manager_id_foreign" foreign key ("manager_id") references "users" ("id") on delete cascade;

-- 2026_08_18_000523_create_course_modules_table.php
create table "course_modules" ("id" bigserial not null primary key, "course_id" bigint not null, "title" varchar(255) not null, "order_index" integer not null default '0', "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "course_modules" add constraint "course_modules_course_id_foreign" foreign key ("course_id") references "courses" ("id") on delete cascade;

-- 2026_08_18_000524_create_lessons_table.php
create table "lessons" ("id" bigserial not null primary key, "course_module_id" bigint not null, "title" varchar(255) not null, "content" text null, "video_url" varchar(255) null, "order_index" integer not null default '0', "duration_minutes" integer not null default '0', "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "lessons" add constraint "lessons_course_module_id_foreign" foreign key ("course_module_id") references "course_modules" ("id") on delete cascade;

-- 2026_08_18_000526_create_enrollments_table.php
create table "enrollments" ("id" bigserial not null primary key, "employee_id" bigint not null, "course_id" bigint not null, "status" varchar(255) check ("status" in ('enrolled', 'in_progress', 'completed', 'dropped')) not null default 'enrolled', "enrolled_at" timestamp(0) without time zone not null, "completed_at" timestamp(0) without time zone null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "enrollments" add constraint "enrollments_employee_id_foreign" foreign key ("employee_id") references "employees" ("id") on delete cascade;
alter table "enrollments" add constraint "enrollments_course_id_foreign" foreign key ("course_id") references "courses" ("id") on delete cascade;
alter table "enrollments" add constraint "enrollments_employee_id_course_id_unique" unique ("employee_id", "course_id");

-- 2026_08_18_000527_create_progress_table.php
create table "progress" ("id" bigserial not null primary key, "enrollment_id" bigint not null, "lesson_id" bigint not null, "is_completed" boolean not null default '0', "completed_at" timestamp(0) without time zone null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "progress" add constraint "progress_enrollment_id_foreign" foreign key ("enrollment_id") references "enrollments" ("id") on delete cascade;
alter table "progress" add constraint "progress_lesson_id_foreign" foreign key ("lesson_id") references "lessons" ("id") on delete cascade;
alter table "progress" add constraint "progress_enrollment_id_lesson_id_unique" unique ("enrollment_id", "lesson_id");

-- 2026_08_18_000528_create_attendance_table.php
create table "attendance" ("id" bigserial not null primary key, "training_session_id" bigint not null, "employee_id" bigint not null, "status" varchar(255) check ("status" in ('present', 'absent', 'late', 'excused')) not null default 'present', "check_in" timestamp(0) without time zone null, "notes" text null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "attendance" add constraint "attendance_training_session_id_foreign" foreign key ("training_session_id") references "training_sessions" ("id") on delete cascade;
alter table "attendance" add constraint "attendance_employee_id_foreign" foreign key ("employee_id") references "employees" ("id") on delete cascade;
alter table "attendance" add constraint "attendance_training_session_id_employee_id_unique" unique ("training_session_id", "employee_id");

-- 2026_08_18_000529_create_evaluations_table.php
create table "evaluations" ("id" bigserial not null primary key, "training_session_id" bigint not null, "employee_id" bigint not null, "rating" smallint not null default '0', "feedback" text null, "evaluated_at" timestamp(0) without time zone not null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "evaluations" add constraint "evaluations_training_session_id_foreign" foreign key ("training_session_id") references "training_sessions" ("id") on delete cascade;
alter table "evaluations" add constraint "evaluations_employee_id_foreign" foreign key ("employee_id") references "employees" ("id") on delete cascade;
alter table "evaluations" add constraint "evaluations_training_session_id_employee_id_unique" unique ("training_session_id", "employee_id");

-- 2026_08_18_000530_create_successor_pools_table.php
create table "successor_pools" ("id" bigserial not null primary key, "succession_position_id" bigint not null, "employee_id" bigint not null, "readiness" integer not null default '0', "match_score" decimal(5, 2) not null default '0', "notes" text null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "successor_pools" add constraint "successor_pools_succession_position_id_foreign" foreign key ("succession_position_id") references "succession_positions" ("id") on delete cascade;
alter table "successor_pools" add constraint "successor_pools_employee_id_foreign" foreign key ("employee_id") references "employees" ("id") on delete cascade;
alter table "successor_pools" add constraint "successor_pools_succession_position_id_employee_id_unique" unique ("succession_position_id", "employee_id");

-- 2026_08_18_000531_create_career_development_plans_table.php
create table "career_development_plans" ("id" bigserial not null primary key, "employee_id" bigint not null, "title" varchar(255) not null, "objectives" text null, "target_job_position_id" bigint null, "status" varchar(255) check ("status" in ('active', 'completed', 'cancelled')) not null default 'active', "progress" integer not null default '0', "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "career_development_plans" add constraint "career_development_plans_employee_id_foreign" foreign key ("employee_id") references "employees" ("id") on delete cascade;
alter table "career_development_plans" add constraint "career_development_plans_target_job_position_id_foreign" foreign key ("target_job_position_id") references "job_positions" ("id") on delete set null;

-- 2026_08_18_000532_create_recognitions_table.php
create table "recognitions" ("id" bigserial not null primary key, "from_employee_id" bigint not null, "to_employee_id" bigint not null, "recognition_category_id" bigint not null, "badge_id" bigint null, "message" text null, "points" integer not null default '0', "status" varchar(255) check ("status" in ('pending', 'approved', 'rejected')) not null default 'pending', "approved_by" bigint null, "approved_at" timestamp(0) without time zone null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "recognitions" add constraint "recognitions_from_employee_id_foreign" foreign key ("from_employee_id") references "employees" ("id") on delete cascade;
alter table "recognitions" add constraint "recognitions_to_employee_id_foreign" foreign key ("to_employee_id") references "employees" ("id") on delete cascade;
alter table "recognitions" add constraint "recognitions_recognition_category_id_foreign" foreign key ("recognition_category_id") references "recognition_categories" ("id") on delete cascade;
alter table "recognitions" add constraint "recognitions_badge_id_foreign" foreign key ("badge_id") references "badges" ("id") on delete set null;
alter table "recognitions" add constraint "recognitions_approved_by_foreign" foreign key ("approved_by") references "users" ("id") on delete set null;

-- 2026_08_18_000533_create_notifications_table.php
create table "notifications" ("id" bigserial not null primary key, "user_id" bigint not null, "type" varchar(255) not null, "title" varchar(255) not null, "message" text not null, "data" json null, "is_read" boolean not null default '0', "read_at" timestamp(0) without time zone null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "notifications" add constraint "notifications_user_id_foreign" foreign key ("user_id") references "users" ("id") on delete cascade;

-- 2026_08_18_000534_create_audit_logs_table.php
create table "audit_logs" ("id" bigserial not null primary key, "user_id" bigint null, "action" varchar(255) not null, "entity_type" varchar(255) not null, "entity_id" bigint not null, "old_values" json null, "new_values" json null, "ip_address" varchar(45) null, "user_agent" text null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "audit_logs" add constraint "audit_logs_user_id_foreign" foreign key ("user_id") references "users" ("id") on delete set null;

-- 2026_08_18_000535_create_ai_scores_table.php
create table "ai_scores" ("id" bigserial not null primary key, "employee_id" bigint not null, "metric_type" varchar(255) check ("metric_type" in ('performance', 'competency', 'engagement')) not null, "score" decimal(5, 2) not null default '0', "factors" json null, "calculated_at" timestamp(0) without time zone not null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "ai_scores" add constraint "ai_scores_employee_id_foreign" foreign key ("employee_id") references "employees" ("id") on delete cascade;

-- 2026_08_18_000536_create_recommendations_table.php
create table "recommendations" ("id" bigserial not null primary key, "employee_id" bigint not null, "type" varchar(255) check ("type" in ('training', 'goal', 'successor', 'career')) not null, "title" varchar(255) not null, "description" text null, "confidence" decimal(5, 2) not null default '0', "reason" text null, "is_accepted" boolean not null default '0', "accepted_at" timestamp(0) without time zone null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "recommendations" add constraint "recommendations_employee_id_foreign" foreign key ("employee_id") references "employees" ("id") on delete cascade;

-- 2026_08_18_094822_create_personal_access_tokens_table.php
create table "personal_access_tokens" ("id" bigserial not null primary key, "tokenable_type" varchar(255) not null, "tokenable_id" bigint not null, "name" text not null, "token" varchar(64) not null, "abilities" text null, "last_used_at" timestamp(0) without time zone null, "expires_at" timestamp(0) without time zone null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
create index "personal_access_tokens_tokenable_type_tokenable_id_index" on "personal_access_tokens" ("tokenable_type", "tokenable_id");
alter table "personal_access_tokens" add constraint "personal_access_tokens_token_unique" unique ("token");
create index "personal_access_tokens_expires_at_index" on "personal_access_tokens" ("expires_at");

-- 2026_08_18_094823_create_permission_tables.php
create table "permissions" ("id" bigserial not null primary key, "name" varchar(255) not null, "guard_name" varchar(255) not null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "permissions" add constraint "permissions_name_guard_name_unique" unique ("name", "guard_name");
create table "roles" ("id" bigserial not null primary key, "name" varchar(255) not null, "guard_name" varchar(255) not null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "roles" add constraint "roles_name_guard_name_unique" unique ("name", "guard_name");
create table "model_has_permissions" ("permission_id" bigint not null, "model_type" varchar(255) not null, "model_id" bigint not null);
create index "model_has_permissions_model_id_model_type_index" on "model_has_permissions" ("model_id", "model_type");
alter table "model_has_permissions" add constraint "model_has_permissions_permission_id_foreign" foreign key ("permission_id") references "permissions" ("id") on delete cascade;
alter table "model_has_permissions" add primary key ("permission_id", "model_id", "model_type");
create table "model_has_roles" ("role_id" bigint not null, "model_type" varchar(255) not null, "model_id" bigint not null);
create index "model_has_roles_model_id_model_type_index" on "model_has_roles" ("model_id", "model_type");
alter table "model_has_roles" add constraint "model_has_roles_role_id_foreign" foreign key ("role_id") references "roles" ("id") on delete cascade;
alter table "model_has_roles" add primary key ("role_id", "model_id", "model_type");
create table "role_has_permissions" ("permission_id" bigint not null, "role_id" bigint not null);
alter table "role_has_permissions" add constraint "role_has_permissions_permission_id_foreign" foreign key ("permission_id") references "permissions" ("id") on delete cascade;
alter table "role_has_permissions" add constraint "role_has_permissions_role_id_foreign" foreign key ("role_id") references "roles" ("id") on delete cascade;
alter table "role_has_permissions" add primary key ("permission_id", "role_id");

-- 2026_08_18_172538_add_status_urgency_columns_to_succession_positions.php
alter table "succession_positions" add column "status" varchar(255) not null default 'active';
alter table "succession_positions" add column "urgency" varchar(255) null;
alter table "succession_positions" add column "notes" text null;
alter table "succession_positions" add column "target_date" date null;
alter table "successor_pools" add column "readiness_level" varchar(255) not null default 'not_ready';
alter table "successor_pools" add column "status" varchar(255) not null default 'active';
alter table "successor_pools" add column "added_by" bigint null;
alter table "successor_pools" add constraint "successor_pools_added_by_foreign" foreign key ("added_by") references "users" ("id") on delete set null;

-- 2026_08_18_173408_add_title_description_recognized_at_to_recognitions.php
alter table "recognitions" add column "title" varchar(255) null;
alter table "recognitions" add column "description" text null;
alter table "recognitions" add column "recognized_at" timestamp(0) without time zone null;
alter table "badges" add column "points" integer not null default '0';

-- 2026_08_19_082906_patch_audit_logs_table.php
alter table "audit_logs" alter column "entity_id" type bigint, alter column "entity_id" drop not null, alter column "entity_id" drop default, alter column "entity_id" drop identity if exists;
alter table "audit_logs" add column "status" varchar(20) not null default 'success';
alter table "audit_logs" add column "method" varchar(10) not null default 'GET';
alter table "audit_logs" add column "description" text null;
alter table "audit_logs" add column "metadata" json null;
create index "audit_logs_created_at_index" on "audit_logs" ("created_at");
create index "audit_logs_status_created_at_index" on "audit_logs" ("status", "created_at");
create index "audit_logs_action_created_at_index" on "audit_logs" ("action", "created_at");
create index "audit_logs_entity_type_created_at_index" on "audit_logs" ("entity_type", "created_at");
create index "audit_logs_user_id_created_at_index" on "audit_logs" ("user_id", "created_at");
comment on column "audit_logs"."entity_id" is NULL;

-- 2026_08_19_090000_change_competency_proficiency_level_to_integer.php
    ALTER TABLE employee_competencies
    ALTER COLUMN proficiency_level TYPE SMALLINT
    USING CASE
        WHEN proficiency_level IS NULL OR BTRIM(proficiency_level) = '' THEN NULL
        ELSE proficiency_level::smallint
    END;

-- 2026_08_19_090500_add_indexes_to_notifications_table.php
create index "notifications_user_id_is_read_created_at_index" on "notifications" ("user_id", "is_read", "created_at");
create index "notifications_is_read_created_at_index" on "notifications" ("is_read", "created_at");

-- 2026_08_19_091000_add_indexes_for_list_filters.php
create index "employees_department_id_status_index" on "employees" ("department_id", "status");
create index "employees_job_position_id_status_index" on "employees" ("job_position_id", "status");
create index "employees_status_index" on "employees" ("status");
create index "goals_employee_id_status_index" on "goals" ("employee_id", "status");
create index "goals_manager_id_status_index" on "goals" ("manager_id", "status");
create index "goals_status_index" on "goals" ("status");
create index "goals_due_date_index" on "goals" ("due_date");
create index "performance_reviews_employee_id_status_index" on "performance_reviews" ("employee_id", "status");
create index "performance_reviews_manager_id_status_index" on "performance_reviews" ("manager_id", "status");
create index "performance_reviews_status_index" on "performance_reviews" ("status");
create index "enrollments_employee_id_status_index" on "enrollments" ("employee_id", "status");
create index "enrollments_course_id_status_index" on "enrollments" ("course_id", "status");
create index "enrollments_status_index" on "enrollments" ("status");
create index "recognitions_to_employee_id_status_index" on "recognitions" ("to_employee_id", "status");
create index "recognitions_from_employee_id_status_index" on "recognitions" ("from_employee_id", "status");
create index "recognitions_status_index" on "recognitions" ("status");
create index "recognitions_recognized_at_index" on "recognitions" ("recognized_at");
create index "succession_positions_is_critical_index" on "succession_positions" ("is_critical");

-- 2026_10_02_000001_add_source_to_kpis_table.php
alter table "kpis" add column "source" varchar(255) not null default 'manual';

-- 2026_10_02_000002_add_ai_insight_to_kpi_measurements_table.php
alter table "kpi_measurements" add column "ai_insight" text null;
alter table "kpi_measurements" add column "ai_insight_at" timestamp(0) without time zone null;

-- 2026_10_02_000003_add_calculated_at_to_kpis_table.php
alter table "kpis" add column "calculated_at" timestamp(0) without time zone null;

-- 2026_10_02_000004_add_certification_to_employee_competencies_table.php
alter table "employee_competencies" add column "certified_at" timestamp(0) without time zone null;
alter table "employee_competencies" add column "certified_by" bigint null;
alter table "employee_competencies" add constraint "employee_competencies_certified_by_foreign" foreign key ("certified_by") references "users" ("id") on delete set null;

-- 2026_10_02_000005_add_certificate_grant_to_enrollments_table.php
alter table "enrollments" add column "certificate_granted_at" timestamp(0) without time zone null;
alter table "enrollments" add column "certificate_granted_by" bigint null;
alter table "enrollments" add constraint "enrollments_certificate_granted_by_foreign" foreign key ("certificate_granted_by") references "users" ("id") on delete set null;

-- 2026_10_02_000006_add_certificate_grant_to_attendance_table.php
alter table "attendance" add column "certificate_granted_at" timestamp(0) without time zone null;
alter table "attendance" add column "certificate_granted_by" bigint null;
alter table "attendance" add constraint "attendance_certificate_granted_by_foreign" foreign key ("certificate_granted_by") references "users" ("id") on delete set null;

-- 2026_10_02_000007_add_schedule_to_courses_table.php
alter table "courses" add column "start_date" date null;
alter table "courses" add column "end_date" date null;
alter table "courses" add column "session_start_time" time(0) without time zone null;
alter table "courses" add column "session_end_time" time(0) without time zone null;

-- 2026_10_02_000008_create_course_attendances_table.php
create table "course_attendances" ("id" bigserial not null primary key, "course_id" bigint not null, "employee_id" bigint not null, "session_date" date not null, "status" varchar(20) not null, "recorded_by" bigint null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "course_attendances" add constraint "course_attendances_course_id_foreign" foreign key ("course_id") references "courses" ("id") on delete cascade;
alter table "course_attendances" add constraint "course_attendances_employee_id_foreign" foreign key ("employee_id") references "employees" ("id") on delete cascade;
alter table "course_attendances" add constraint "course_attendances_recorded_by_foreign" foreign key ("recorded_by") references "users" ("id") on delete set null;
alter table "course_attendances" add constraint "course_attendances_course_id_employee_id_session_date_unique" unique ("course_id", "employee_id", "session_date");
ALTER TABLE course_attendances ENABLE ROW LEVEL SECURITY;

-- 2026_10_02_000009_add_direction_to_kpis_table.php
alter table "kpis" add column "direction" varchar(10) not null default 'higher';

-- 2026_10_02_000011_make_recognition_category_optional.php
alter table "recognitions" alter column "recognition_category_id" type bigint, alter column "recognition_category_id" drop not null, alter column "recognition_category_id" drop default, alter column "recognition_category_id" drop identity if exists;
comment on column "recognitions"."recognition_category_id" is NULL;

-- 2026_10_02_000012_create_module_materials_table.php
create table "module_materials" ("id" bigserial not null primary key, "course_module_id" bigint not null, "type" varchar(10) not null, "title" varchar(255) not null, "url" varchar(2000) null, "file_name" varchar(255) null, "mime_type" varchar(150) null, "size_bytes" integer null, "content" text null, "created_by" bigint null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "module_materials" add constraint "module_materials_course_module_id_foreign" foreign key ("course_module_id") references "course_modules" ("id") on delete cascade;
alter table "module_materials" add constraint "module_materials_created_by_foreign" foreign key ("created_by") references "users" ("id") on delete set null;
ALTER TABLE module_materials ENABLE ROW LEVEL SECURITY;

-- 2026_10_03_000001_create_goal_tasks_table.php
create table "goal_tasks" ("id" bigserial not null primary key, "goal_id" bigint not null, "employee_id" bigint null, "title" varchar(255) not null, "is_done" boolean not null default '0', "done_at" timestamp(0) without time zone null, "done_by" bigint null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "goal_tasks" add constraint "goal_tasks_goal_id_foreign" foreign key ("goal_id") references "goals" ("id") on delete cascade;
alter table "goal_tasks" add constraint "goal_tasks_employee_id_foreign" foreign key ("employee_id") references "employees" ("id") on delete set null;
alter table "goal_tasks" add constraint "goal_tasks_done_by_foreign" foreign key ("done_by") references "users" ("id") on delete set null;
ALTER TABLE goal_tasks ENABLE ROW LEVEL SECURITY;

-- 2026_10_03_000002_add_login_otp.php
alter table "users" add column "otp_email" varchar(255) null;
create table "login_challenges" ("id" bigserial not null primary key, "user_id" bigint not null, "token_hash" char(64) not null, "code_hash" varchar(255) not null, "attempts" smallint not null default '0', "expires_at" timestamp(0) without time zone not null, "last_sent_at" timestamp(0) without time zone not null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "login_challenges" add constraint "login_challenges_user_id_foreign" foreign key ("user_id") references "users" ("id") on delete cascade;
alter table "login_challenges" add constraint "login_challenges_token_hash_unique" unique ("token_hash");
ALTER TABLE login_challenges ENABLE ROW LEVEL SECURITY;

-- 2026_10_03_000003_create_login_lockouts_table.php
create table "login_lockouts" ("id" bigserial not null primary key, "email" varchar(255) not null, "failed_attempts" smallint not null default '0', "locked_until" timestamp(0) without time zone null, "last_failed_at" timestamp(0) without time zone null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "login_lockouts" add constraint "login_lockouts_email_unique" unique ("email");
ALTER TABLE login_lockouts ENABLE ROW LEVEL SECURITY;

-- 2026_10_03_000004_replace_job_positions_with_plant_roles.php
alter table "job_positions" add column "sort_order" smallint not null default '0';

-- 2026_10_13_000001_add_archive_columns.php
alter table "departments" add column "archived_at" timestamp(0) without time zone null;
alter table "departments" add column "archived_by" bigint null;
alter table "departments" add constraint "departments_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
alter table "departments" add column "archive_reason" varchar(255) null;
create index "departments_archived_at_index" on "departments" ("archived_at");
alter table "job_positions" add column "archived_at" timestamp(0) without time zone null;
alter table "job_positions" add column "archived_by" bigint null;
alter table "job_positions" add constraint "job_positions_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
alter table "job_positions" add column "archive_reason" varchar(255) null;
create index "job_positions_archived_at_index" on "job_positions" ("archived_at");
alter table "employees" add column "archived_at" timestamp(0) without time zone null;
alter table "employees" add column "archived_by" bigint null;
alter table "employees" add constraint "employees_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
alter table "employees" add column "archive_reason" varchar(255) null;
create index "employees_archived_at_index" on "employees" ("archived_at");
alter table "competency_categories" add column "archived_at" timestamp(0) without time zone null;
alter table "competency_categories" add column "archived_by" bigint null;
alter table "competency_categories" add constraint "competency_categories_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
alter table "competency_categories" add column "archive_reason" varchar(255) null;
create index "competency_categories_archived_at_index" on "competency_categories" ("archived_at");
alter table "competencies" add column "archived_at" timestamp(0) without time zone null;
alter table "competencies" add column "archived_by" bigint null;
alter table "competencies" add constraint "competencies_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
alter table "competencies" add column "archive_reason" varchar(255) null;
create index "competencies_archived_at_index" on "competencies" ("archived_at");
alter table "employee_competencies" add column "archived_at" timestamp(0) without time zone null;
alter table "employee_competencies" add column "archived_by" bigint null;
alter table "employee_competencies" add constraint "employee_competencies_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
alter table "employee_competencies" add column "archive_reason" varchar(255) null;
create index "employee_competencies_archived_at_index" on "employee_competencies" ("archived_at");
alter table "goals" add column "archived_at" timestamp(0) without time zone null;
alter table "goals" add column "archived_by" bigint null;
alter table "goals" add constraint "goals_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
alter table "goals" add column "archive_reason" varchar(255) null;
create index "goals_archived_at_index" on "goals" ("archived_at");
alter table "kpis" add column "archived_at" timestamp(0) without time zone null;
alter table "kpis" add column "archived_by" bigint null;
alter table "kpis" add constraint "kpis_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
alter table "kpis" add column "archive_reason" varchar(255) null;
create index "kpis_archived_at_index" on "kpis" ("archived_at");
alter table "performance_cycles" add column "archived_at" timestamp(0) without time zone null;
alter table "performance_cycles" add column "archived_by" bigint null;
alter table "performance_cycles" add constraint "performance_cycles_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
alter table "performance_cycles" add column "archive_reason" varchar(255) null;
create index "performance_cycles_archived_at_index" on "performance_cycles" ("archived_at");
alter table "performance_reviews" add column "archived_at" timestamp(0) without time zone null;
alter table "performance_reviews" add column "archived_by" bigint null;
alter table "performance_reviews" add constraint "performance_reviews_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
alter table "performance_reviews" add column "archive_reason" varchar(255) null;
create index "performance_reviews_archived_at_index" on "performance_reviews" ("archived_at");
alter table "feedbacks" add column "archived_at" timestamp(0) without time zone null;
alter table "feedbacks" add column "archived_by" bigint null;
alter table "feedbacks" add constraint "feedbacks_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
alter table "feedbacks" add column "archive_reason" varchar(255) null;
create index "feedbacks_archived_at_index" on "feedbacks" ("archived_at");
alter table "courses" add column "archived_at" timestamp(0) without time zone null;
alter table "courses" add column "archived_by" bigint null;
alter table "courses" add constraint "courses_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
alter table "courses" add column "archive_reason" varchar(255) null;
create index "courses_archived_at_index" on "courses" ("archived_at");
alter table "course_modules" add column "archived_at" timestamp(0) without time zone null;
alter table "course_modules" add column "archived_by" bigint null;
alter table "course_modules" add constraint "course_modules_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
alter table "course_modules" add column "archive_reason" varchar(255) null;
create index "course_modules_archived_at_index" on "course_modules" ("archived_at");
alter table "lessons" add column "archived_at" timestamp(0) without time zone null;
alter table "lessons" add column "archived_by" bigint null;
alter table "lessons" add constraint "lessons_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
alter table "lessons" add column "archive_reason" varchar(255) null;
create index "lessons_archived_at_index" on "lessons" ("archived_at");
alter table "module_materials" add column "archived_at" timestamp(0) without time zone null;
alter table "module_materials" add column "archived_by" bigint null;
alter table "module_materials" add constraint "module_materials_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
alter table "module_materials" add column "archive_reason" varchar(255) null;
create index "module_materials_archived_at_index" on "module_materials" ("archived_at");
alter table "enrollments" add column "archived_at" timestamp(0) without time zone null;
alter table "enrollments" add column "archived_by" bigint null;
alter table "enrollments" add constraint "enrollments_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
alter table "enrollments" add column "archive_reason" varchar(255) null;
create index "enrollments_archived_at_index" on "enrollments" ("archived_at");
alter table "trainings" add column "archived_at" timestamp(0) without time zone null;
alter table "trainings" add column "archived_by" bigint null;
alter table "trainings" add constraint "trainings_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
alter table "trainings" add column "archive_reason" varchar(255) null;
create index "trainings_archived_at_index" on "trainings" ("archived_at");
alter table "training_sessions" add column "archived_at" timestamp(0) without time zone null;
alter table "training_sessions" add column "archived_by" bigint null;
alter table "training_sessions" add constraint "training_sessions_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
alter table "training_sessions" add column "archive_reason" varchar(255) null;
create index "training_sessions_archived_at_index" on "training_sessions" ("archived_at");
alter table "recognitions" add column "archived_at" timestamp(0) without time zone null;
alter table "recognitions" add column "archived_by" bigint null;
alter table "recognitions" add constraint "recognitions_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
alter table "recognitions" add column "archive_reason" varchar(255) null;
create index "recognitions_archived_at_index" on "recognitions" ("archived_at");
alter table "recognition_categories" add column "archived_at" timestamp(0) without time zone null;
alter table "recognition_categories" add column "archived_by" bigint null;
alter table "recognition_categories" add constraint "recognition_categories_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
alter table "recognition_categories" add column "archive_reason" varchar(255) null;
create index "recognition_categories_archived_at_index" on "recognition_categories" ("archived_at");
alter table "badges" add column "archived_at" timestamp(0) without time zone null;
alter table "badges" add column "archived_by" bigint null;
alter table "badges" add constraint "badges_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
alter table "badges" add column "archive_reason" varchar(255) null;
create index "badges_archived_at_index" on "badges" ("archived_at");
alter table "succession_positions" add column "archived_at" timestamp(0) without time zone null;
alter table "succession_positions" add column "archived_by" bigint null;
alter table "succession_positions" add constraint "succession_positions_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
alter table "succession_positions" add column "archive_reason" varchar(255) null;
create index "succession_positions_archived_at_index" on "succession_positions" ("archived_at");
alter table "successor_pools" add column "archived_at" timestamp(0) without time zone null;
alter table "successor_pools" add column "archived_by" bigint null;
alter table "successor_pools" add constraint "successor_pools_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
alter table "successor_pools" add column "archive_reason" varchar(255) null;
create index "successor_pools_archived_at_index" on "successor_pools" ("archived_at");
alter table "career_development_plans" add column "archived_at" timestamp(0) without time zone null;
alter table "career_development_plans" add column "archived_by" bigint null;
alter table "career_development_plans" add constraint "career_development_plans_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
alter table "career_development_plans" add column "archive_reason" varchar(255) null;
create index "career_development_plans_archived_at_index" on "career_development_plans" ("archived_at");
alter table "users" add column "archived_at" timestamp(0) without time zone null;
alter table "users" add column "archived_by" bigint null;
alter table "users" add constraint "users_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
alter table "users" add column "archive_reason" varchar(255) null;
create index "users_archived_at_index" on "users" ("archived_at");

-- 2026_10_14_000001_admin_security.php
create table "password_histories" ("id" bigserial not null primary key, "user_id" bigint not null, "password_hash" varchar(255) not null, "created_at" timestamp(0) without time zone not null default CURRENT_TIMESTAMP);
alter table "password_histories" add constraint "password_histories_user_id_foreign" foreign key ("user_id") references "users" ("id") on delete cascade;
create index "password_histories_user_id_created_at_index" on "password_histories" ("user_id", "created_at");
ALTER TABLE password_histories ENABLE ROW LEVEL SECURITY;
alter table "users" add column "must_change_password" boolean not null default '0';
alter table "users" add column "password_changed_at" timestamp(0) without time zone null;
alter table "login_challenges" add column "purpose" varchar(20) not null default 'login';
alter table "login_challenges" add column "pending_email" varchar(255) null;

-- 2026_10_15_000001_competency_criteria_and_skills.php
create table "competency_level_criteria" ("id" bigserial not null primary key, "competency_id" bigint not null, "level" smallint not null, "label" varchar(255) not null, "criteria" text not null default '', "evidence_examples" text null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "competency_level_criteria" add constraint "competency_level_criteria_competency_id_foreign" foreign key ("competency_id") references "competencies" ("id") on delete cascade;
alter table "competency_level_criteria" add constraint "competency_level_criteria_competency_id_level_unique" unique ("competency_id", "level");
create table "skills" ("id" bigserial not null primary key, "competency_id" bigint not null, "name" varchar(255) not null, "description" text null, "is_active" boolean not null default '1', "archived_at" timestamp(0) without time zone null, "archived_by" bigint null, "archive_reason" varchar(255) null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "skills" add constraint "skills_competency_id_foreign" foreign key ("competency_id") references "competencies" ("id") on delete cascade;
alter table "skills" add constraint "skills_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
create index "skills_archived_at_index" on "skills" ("archived_at");
create table "employee_skills" ("id" bigserial not null primary key, "employee_id" bigint not null, "skill_id" bigint not null, "level" smallint not null, "assessed_at" timestamp(0) without time zone null, "assessed_by" bigint null, "evidence" text not null, "archived_at" timestamp(0) without time zone null, "archived_by" bigint null, "archive_reason" varchar(255) null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "employee_skills" add constraint "employee_skills_employee_id_foreign" foreign key ("employee_id") references "employees" ("id") on delete cascade;
alter table "employee_skills" add constraint "employee_skills_skill_id_foreign" foreign key ("skill_id") references "skills" ("id") on delete cascade;
alter table "employee_skills" add constraint "employee_skills_assessed_by_foreign" foreign key ("assessed_by") references "users" ("id") on delete set null;
alter table "employee_skills" add constraint "employee_skills_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
alter table "employee_skills" add constraint "employee_skills_employee_id_skill_id_unique" unique ("employee_id", "skill_id");
create index "employee_skills_archived_at_index" on "employee_skills" ("archived_at");
alter table "employee_competencies" add column "criteria_version" varchar(64) null;
alter table "employee_competencies" add column "suggested_level" smallint null;
ALTER TABLE competency_level_criteria ENABLE ROW LEVEL SECURITY;
ALTER TABLE skills ENABLE ROW LEVEL SECURITY;
ALTER TABLE employee_skills ENABLE ROW LEVEL SECURITY;

-- 2026_10_16_000001_trainer_and_exams.php
create table "trainer_profiles" ("id" bigserial not null primary key, "user_id" bigint not null, "employee_id" bigint null, "specializations" json null, "bio" text null, "years_experience" smallint null, "certifications" json null, "availability_notes" text null, "is_external" boolean not null default '0', "archived_at" timestamp(0) without time zone null, "archived_by" bigint null, "archive_reason" varchar(255) null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "trainer_profiles" add constraint "trainer_profiles_user_id_foreign" foreign key ("user_id") references "users" ("id") on delete cascade;
alter table "trainer_profiles" add constraint "trainer_profiles_employee_id_foreign" foreign key ("employee_id") references "employees" ("id") on delete set null;
alter table "trainer_profiles" add constraint "trainer_profiles_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
create index "trainer_profiles_archived_at_index" on "trainer_profiles" ("archived_at");
alter table "trainer_profiles" add constraint "trainer_profiles_user_id_unique" unique ("user_id");
alter table "trainings" add column "trainer_id" bigint null;
alter table "trainings" add constraint "trainings_trainer_id_foreign" foreign key ("trainer_id") references "users" ("id") on delete set null;
alter table "courses" add column "trainer_id" bigint null;
alter table "courses" add constraint "courses_trainer_id_foreign" foreign key ("trainer_id") references "users" ("id") on delete set null;
create table "exams" ("id" bigserial not null primary key, "examinable_type" varchar(255) not null, "examinable_id" bigint not null, "title" varchar(255) not null, "instructions" text null, "passing_percent" smallint not null, "time_limit_minutes" integer null, "max_attempts" smallint not null default '2', "shuffle_questions" boolean not null default '0', "available_from" timestamp(0) without time zone null, "available_until" timestamp(0) without time zone null, "is_published" boolean not null default '0', "created_by" bigint null, "archived_at" timestamp(0) without time zone null, "archived_by" bigint null, "archive_reason" varchar(255) null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
create index "exams_examinable_type_examinable_id_index" on "exams" ("examinable_type", "examinable_id");
alter table "exams" add constraint "exams_created_by_foreign" foreign key ("created_by") references "users" ("id") on delete set null;
alter table "exams" add constraint "exams_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
create index "exams_archived_at_index" on "exams" ("archived_at");
create table "exam_questions" ("id" bigserial not null primary key, "exam_id" bigint not null, "type" varchar(255) not null, "prompt" text not null, "options" json null, "correct" json null, "points" smallint not null default '1', "explanation" text null, "sort_order" smallint not null default '0', "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "exam_questions" add constraint "exam_questions_exam_id_foreign" foreign key ("exam_id") references "exams" ("id") on delete cascade;
create table "exam_attempts" ("id" bigserial not null primary key, "exam_id" bigint not null, "employee_id" bigint not null, "attempt_no" smallint not null, "started_at" timestamp(0) without time zone not null, "submitted_at" timestamp(0) without time zone null, "answers" json null, "score_points" decimal(8, 2) null, "max_points" decimal(8, 2) null, "percent" decimal(5, 2) null, "passed" boolean null, "graded_by" bigint null, "graded_at" timestamp(0) without time zone null, "status" varchar(255) not null default 'in_progress', "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "exam_attempts" add constraint "exam_attempts_exam_id_foreign" foreign key ("exam_id") references "exams" ("id") on delete cascade;
alter table "exam_attempts" add constraint "exam_attempts_employee_id_foreign" foreign key ("employee_id") references "employees" ("id") on delete cascade;
alter table "exam_attempts" add constraint "exam_attempts_graded_by_foreign" foreign key ("graded_by") references "users" ("id") on delete set null;
create index "exam_attempts_exam_id_employee_id_index" on "exam_attempts" ("exam_id", "employee_id");
ALTER TABLE trainer_profiles ENABLE ROW LEVEL SECURITY;
ALTER TABLE exams ENABLE ROW LEVEL SECURITY;
ALTER TABLE exam_questions ENABLE ROW LEVEL SECURITY;
ALTER TABLE exam_attempts ENABLE ROW LEVEL SECURITY;

-- 2026_10_16_000002_vacancies_and_workforce.php
alter table "job_positions" add column "headcount" smallint not null default '1';
alter table "job_positions" add column "vacancies" smallint not null default '0';
alter table "job_positions" add column "vacant_since" date null;
alter table "job_positions" add column "education_requirement" varchar(255) null;
alter table "job_positions" add column "experience_years_required" smallint null;
create table "position_qualifications" ("id" bigserial not null primary key, "job_position_id" bigint not null, "type" varchar(255) not null, "competency_id" bigint null, "skill_id" bigint null, "training_id" bigint null, "min_level" smallint null, "description" varchar(255) null, "is_required" boolean not null default '1', "weight" smallint not null default '1', "archived_at" timestamp(0) without time zone null, "archived_by" bigint null, "archive_reason" varchar(255) null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "position_qualifications" add constraint "position_qualifications_job_position_id_foreign" foreign key ("job_position_id") references "job_positions" ("id") on delete cascade;
alter table "position_qualifications" add constraint "position_qualifications_competency_id_foreign" foreign key ("competency_id") references "competencies" ("id") on delete set null;
alter table "position_qualifications" add constraint "position_qualifications_skill_id_foreign" foreign key ("skill_id") references "skills" ("id") on delete set null;
alter table "position_qualifications" add constraint "position_qualifications_training_id_foreign" foreign key ("training_id") references "trainings" ("id") on delete set null;
alter table "position_qualifications" add constraint "position_qualifications_archived_by_foreign" foreign key ("archived_by") references "users" ("id") on delete set null;
create index "position_qualifications_job_position_id_index" on "position_qualifications" ("job_position_id");
create index "position_qualifications_archived_at_index" on "position_qualifications" ("archived_at");
create table "workforce_records" ("id" bigserial not null primary key, "employee_id" bigint not null, "period_start" date not null, "period_end" date not null, "scheduled_days" smallint not null default '0', "days_present" smallint not null default '0', "days_absent" smallint not null default '0', "late_count" smallint not null default '0', "total_late_minutes" integer not null default '0', "overtime_hours" decimal(6, 2) not null default '0', "leave_days" smallint not null default '0', "unexcused_absences" smallint not null default '0', "disciplinary_actions" smallint not null default '0', "attendance_rate" decimal(5, 2) null, "source" varchar(255) not null, "external_ref" varchar(255) null, "received_at" timestamp(0) without time zone null, "raw" json null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "workforce_records" add constraint "workforce_records_employee_id_foreign" foreign key ("employee_id") references "employees" ("id") on delete cascade;
alter table "workforce_records" add constraint "workforce_records_dedup" unique ("employee_id", "period_start", "period_end", "source");
create index "workforce_records_employee_id_period_start_index" on "workforce_records" ("employee_id", "period_start");
create table "integration_clients" ("id" bigserial not null primary key, "name" varchar(255) not null, "system_code" varchar(255) not null, "token_hash" varchar(255) not null, "abilities" json not null, "is_active" boolean not null default '1', "last_used_at" timestamp(0) without time zone null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "integration_clients" add constraint "integration_clients_system_code_unique" unique ("system_code");
alter table "successor_pools" add column "basis" json null;
alter table "successor_pools" add column "basis_calculated_at" timestamp(0) without time zone null;
alter table "successor_pools" add column "override_reason" varchar(255) null;
ALTER TABLE position_qualifications ENABLE ROW LEVEL SECURITY;
ALTER TABLE workforce_records ENABLE ROW LEVEL SECURITY;
ALTER TABLE integration_clients ENABLE ROW LEVEL SECURITY;

-- 2026_10_17_000001_ml_predictions.php
create table "ml_predictions" ("id" bigserial not null primary key, "employee_id" bigint null, "model" varchar(4) not null, "model_version" varchar(255) not null, "predicted_label" varchar(255) not null, "probabilities" json null, "top_features" json null, "followed" boolean null, "created_at" timestamp(0) without time zone null, "updated_at" timestamp(0) without time zone null);
alter table "ml_predictions" add constraint "ml_predictions_employee_id_foreign" foreign key ("employee_id") references "employees" ("id") on delete set null;
create index "ml_predictions_model_created_at_index" on "ml_predictions" ("model", "created_at");
ALTER TABLE ml_predictions ENABLE ROW LEVEL SECURITY;

-- 2026_10_18_000001_exam_prerequisite_course.php
alter table "exams" add column "prerequisite_course_id" bigint null;
alter table "exams" add constraint "exams_prerequisite_course_id_foreign" foreign key ("prerequisite_course_id") references "courses" ("id") on delete set null;

-- 2026_10_19_000001_training_course_link.php
alter table "trainings" add column "course_id" bigint null;
alter table "trainings" add constraint "trainings_course_id_foreign" foreign key ("course_id") references "courses" ("id") on delete set null;

-- 2026_10_20_000001_performance_learning_link.php
alter table "courses" add column "competency_id" bigint null;
alter table "courses" add constraint "courses_competency_id_foreign" foreign key ("competency_id") references "competencies" ("id") on delete set null;
alter table "trainings" add column "competency_id" bigint null;
alter table "trainings" add constraint "trainings_competency_id_foreign" foreign key ("competency_id") references "competencies" ("id") on delete set null;
alter table "recommendations" add column "competency_id" bigint null;
alter table "recommendations" add constraint "recommendations_competency_id_foreign" foreign key ("competency_id") references "competencies" ("id") on delete set null;
alter table "recommendations" add column "course_id" bigint null;
alter table "recommendations" add constraint "recommendations_course_id_foreign" foreign key ("course_id") references "courses" ("id") on delete set null;
alter table "recommendations" add column "training_id" bigint null;
alter table "recommendations" add constraint "recommendations_training_id_foreign" foreign key ("training_id") references "trainings" ("id") on delete set null;
alter table "recommendations" add column "dismissed_at" timestamp(0) without time zone null;

-- 2026_10_21_000001_add_data_points_to_kpi_measurements_table.php
alter table "kpi_measurements" add column "data_points" integer null;

-- Record every migration as run, so `php artisan migrate` on this database has nothing left to do
INSERT INTO "migrations" ("migration", "batch") VALUES
  ('0001_01_01_000000_create_users_table', 1),
  ('0001_01_01_000001_create_cache_table', 1),
  ('0001_01_01_000002_create_jobs_table', 1),
  ('2026_08_18_000500_create_departments_table', 1),
  ('2026_08_18_000501_create_job_positions_table', 1),
  ('2026_08_18_000502_create_employees_table', 1),
  ('2026_08_18_000503_create_competency_categories_table', 1),
  ('2026_08_18_000504_create_competencies_table', 1),
  ('2026_08_18_000505_create_courses_table', 1),
  ('2026_08_18_000506_create_performance_cycles_table', 1),
  ('2026_08_18_000507_create_goals_table', 1),
  ('2026_08_18_000508_create_kpis_table', 1),
  ('2026_08_18_000509_create_trainings_table', 1),
  ('2026_08_18_000510_create_training_sessions_table', 1),
  ('2026_08_18_000511_create_succession_positions_table', 1),
  ('2026_08_18_000512_create_recognition_categories_table', 1),
  ('2026_08_18_000513_create_badges_table', 1),
  ('2026_08_18_000514_create_points_table', 1),
  ('2026_08_18_000515_create_employee_competencies_table', 1),
  ('2026_08_18_000516_create_goal_assignees_table', 1),
  ('2026_08_18_000517_create_goal_updates_table', 1),
  ('2026_08_18_000518_create_kpi_measurements_table', 1),
  ('2026_08_18_000519_create_performance_reviews_table', 1),
  ('2026_08_18_000520_create_review_assessors_table', 1),
  ('2026_08_18_000521_create_feedbacks_table', 1),
  ('2026_08_18_000522_create_performance_improvement_plans_table', 1),
  ('2026_08_18_000523_create_course_modules_table', 1),
  ('2026_08_18_000524_create_lessons_table', 1),
  ('2026_08_18_000525_create_quizzes_table', 1),
  ('2026_08_18_000526_create_enrollments_table', 1),
  ('2026_08_18_000527_create_progress_table', 1),
  ('2026_08_18_000528_create_attendance_table', 1),
  ('2026_08_18_000529_create_evaluations_table', 1),
  ('2026_08_18_000530_create_successor_pools_table', 1),
  ('2026_08_18_000531_create_career_development_plans_table', 1),
  ('2026_08_18_000532_create_recognitions_table', 1),
  ('2026_08_18_000533_create_notifications_table', 1),
  ('2026_08_18_000534_create_audit_logs_table', 1),
  ('2026_08_18_000535_create_ai_scores_table', 1),
  ('2026_08_18_000536_create_recommendations_table', 1),
  ('2026_08_18_094822_create_personal_access_tokens_table', 1),
  ('2026_08_18_094823_create_permission_tables', 1),
  ('2026_08_18_172538_add_status_urgency_columns_to_succession_positions', 1),
  ('2026_08_18_173408_add_title_description_recognized_at_to_recognitions', 1),
  ('2026_08_19_082906_patch_audit_logs_table', 1),
  ('2026_08_19_090000_change_competency_proficiency_level_to_integer', 1),
  ('2026_08_19_090500_add_indexes_to_notifications_table', 1),
  ('2026_08_19_091000_add_indexes_for_list_filters', 1),
  ('2026_10_02_000001_add_source_to_kpis_table', 1),
  ('2026_10_02_000002_add_ai_insight_to_kpi_measurements_table', 1),
  ('2026_10_02_000003_add_calculated_at_to_kpis_table', 1),
  ('2026_10_02_000004_add_certification_to_employee_competencies_table', 1),
  ('2026_10_02_000005_add_certificate_grant_to_enrollments_table', 1),
  ('2026_10_02_000006_add_certificate_grant_to_attendance_table', 1),
  ('2026_10_02_000007_add_schedule_to_courses_table', 1),
  ('2026_10_02_000008_create_course_attendances_table', 1),
  ('2026_10_02_000009_add_direction_to_kpis_table', 1),
  ('2026_10_02_000010_reread_seeded_training_times_as_office_time', 1),
  ('2026_10_02_000011_make_recognition_category_optional', 1),
  ('2026_10_02_000012_create_module_materials_table', 1),
  ('2026_10_03_000001_create_goal_tasks_table', 1),
  ('2026_10_03_000002_add_login_otp', 1),
  ('2026_10_03_000003_create_login_lockouts_table', 1),
  ('2026_10_03_000004_replace_job_positions_with_plant_roles', 1),
  ('2026_10_13_000001_add_archive_columns', 1),
  ('2026_10_14_000001_admin_security', 1),
  ('2026_10_15_000001_competency_criteria_and_skills', 1),
  ('2026_10_16_000001_trainer_and_exams', 1),
  ('2026_10_16_000002_vacancies_and_workforce', 1),
  ('2026_10_17_000001_ml_predictions', 1),
  ('2026_10_18_000001_exam_prerequisite_course', 1),
  ('2026_10_19_000001_training_course_link', 1),
  ('2026_10_20_000001_performance_learning_link', 1),
  ('2026_10_21_000001_add_data_points_to_kpi_measurements_table', 1);

-- Row-level security on the remaining tables (as on the Supabase database)
ALTER TABLE "ai_scores" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "attendance" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "audit_logs" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "badges" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "cache" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "cache_locks" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "career_development_plans" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "competencies" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "competency_categories" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "course_modules" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "courses" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "departments" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "employee_competencies" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "employees" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "enrollments" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "evaluations" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "failed_jobs" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "feedbacks" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "goal_assignees" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "goal_updates" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "goals" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "job_batches" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "job_positions" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "jobs" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "kpi_measurements" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "kpis" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "lessons" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "migrations" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "model_has_permissions" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "model_has_roles" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "notifications" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "password_reset_tokens" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "performance_cycles" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "performance_improvement_plans" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "performance_reviews" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "permissions" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "personal_access_tokens" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "points" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "progress" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "recognition_categories" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "recognitions" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "recommendations" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "review_assessors" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "role_has_permissions" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "roles" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "sessions" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "succession_positions" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "successor_pools" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "training_sessions" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "trainings" ENABLE ROW LEVEL SECURITY;
ALTER TABLE "users" ENABLE ROW LEVEL SECURITY;

COMMIT;
