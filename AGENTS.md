# PDMS Project Notes

## Project Layout

- `backend/` — Laravel 12 API (runs on http://localhost:8000)
- `frontend/` — Vite + React 19 SPA (runs on http://localhost:5173)
- `PageTemplate.html` — Original dashboard design system reference

## Commands

### Backend

```powershell
cd C:\xampp\htdocs\PDMS\backend
php artisan serve
php artisan migrate:fresh --seed
php artisan route:list
php artisan tinker
```

### Frontend

```powershell
cd C:\xampp\htdocs\PDMS\frontend
npm run dev
npm run build
```

## Database

- Current: Supabase PostgreSQL (configured in `backend/.env`)
- Previous: Neon PostgreSQL (template at `backend/.env.neon`)
- Local fallback: SQLite (`database/database.sqlite`)
- Laravel default users table + 40 PDMS migrations
- Seeded with 4 roles, 10 users, 3 departments, 5 job positions, 10 employees, 5 competencies
- Demo activity for the KPI tab (goal check-ins, lesson progress, attendance, assessments, KPI history, one automatic KPI per source): `php artisan db:seed --class=KpiDemoSeeder`. It only adds rows for the `@pdms.ph` accounts and skips what already has data, so it is safe to run again and safe on the shared database.
- Competencies have five `competency_level_criteria` rows (labels Beginner→Expert, observable criteria, optional evidence examples); a competency can't be active until all five are filled. `skills` sit under competencies and `employee_skills` rates an employee 1–5 per skill with required evidence — the rounded skill average feeds `employee_competencies.suggested_level`. `WorkEthicsSeeder` + `SkillSeeder` are idempotent (safe on the shared DB)
- Trainers: `Trainer` role scoped to rows where `trainings.trainer_id`/`courses.trainer_id` = their user id (another trainer's = 404/403; Admin overrides). `trainer_profiles` holds specialization/bio/external flag; `trainings.trainer` free text stays as the no-account fallback. Admin creates account+profile in one `POST /trainers` (temp password once). Demo: `trainer.one@pdms.ph` / `password`
- Exams attach to trainings only (`exams.examinable_type` = Training; legacy Course rows are inert — can't be created or taken, stay readable for managers). `exam_questions`, `exam_attempts`: fully auto-scored on submit (multi-select is all-or-nothing; unmatched short answers earn 0 — a grader can override any mark via `/exams/{id}/grading`, which lists all finished attempts with answers vs the key). Eligibility = ≥1 present/late session plus, when `prerequisite_course_id` is set, a `completed` enrollment on that course (finishing every lesson completes the enrollment; ExamCard shows a locked "Finish X first" link; attempt start 403s with the course title). A training links to its course via `trainings.course_id` — a new exam on it inherits that course as the gate; `POST /courses/{id}/modules/generate` (owner trainer/Admin) drafts modules + lessons with video links via Gemini (`CourseModuleGeneratorService`). A published exam gates the training's certificate with "Exam not passed yet". `POST /exams/generate` (Admin or owner trainer) drafts title+instructions+questions from the training's topic via Gemini (`ExamGeneratorService`; same `PDMS_GEMINI_API_KEY`); always saved unpublished for review. `questions` param 3–15.
- Vacancies: `job_positions.vacancies>0` = vacant. `position_qualifications` rows score every employee via `PositionFitService` (competency/skill level, training attendance, certification, tenure; education/other are `manual_check`). "Add as successor" auto-creates the succession position (urgency from `vacant_since`)
- HR2 ingest: `integration_clients` bearer tokens (`pdms_*`, hash-stored, `workforce:write` ability) hit `POST /api/integrations/hr2/workforce-records` — OUTSIDE auth:sanctum, 120/min, idempotent upsert on employee+period+source. Admin CSV import via preview→commit. `ReadinessService` writes `successor_pools.basis` (competency 40/performance 25/workforce 20/tenure 15; partial when no HR2 data). Contract: `docs/INTEGRATION-HR2.md`
- Cluster integration: ONE shared Bearer key for every subsystem (`integration_clients.system_code = cluster`; `php artisan pdms:integration-key` creates or replaces it and prints it once). `POST /api/integrations/receive` takes `{source, type, records}`: every batch is kept in `integration_messages`, `workforce-records` is applied (same upsert as HR2 ingest), any other type is `stored` for later. `GET /api/integrations/send?type=` returns `IntegrationHubController::SEND_TYPES`, paginated. Contract: `docs/INTEGRATION-ENDPOINTS.md` section 3
- Central gateway (`https://api.archonnellincorporated.com/api/v1`, JWT from `POST /auth/login`, no fixed key): `GatewayClient` signs in with the service account `PDMS_GATEWAY_EMAIL`/`PDMS_GATEWAY_PASSWORD` (token cached to its `exp`, renewed on 401). `GatewaySync` pulls `/hrms/departments`, `/hrms/positions`, `/hrms/employees` (HR1 = master; matched by `gateway_id`, then code / title-in-department / email; new employees get an Employee sign-in; separated ones archived) and `/pdms/workforce-records` after asking `POST /pdms/workforce-records/sync-from-wfm` to refresh the month (→ `workforce_records`, source `hr2_api`, matched by `employee_code`), then pushes active competencies, KPIs, goals, reviews and approved recognitions to the gateway's own PDMS module (`POST /pdms/*`, create-only, so each row once via `gateway_exports`; goals/reviews/recognitions wait until their employee has a `gateway_id`). It also pulls `/pdms/performance-reviews` back in (the `review-results` step: performance results other subsystems post there, e.g. ESFA) as PDMS `PerformanceReview`s — matched to the HR1 employee by `gateway_id`, grouped under a `PerformanceCycle` found-or-created from `cycle_name`, de-duplicated on the `(cycle, employee)` unique key, the importing Admin standing in as `manager_id`, and PDMS's own pushed reviews (in `gateway_exports`) skipped. Runs from Integrations → Sync now (Admin, `/integrations`) and nightly via Vercel Cron `GET /api/integrations/gateway/cron` with `Bearer CRON_SECRET`. Gateway sign-in: a synced employee's gateway password is accepted only when `/auth/me` links to the same HR1 employee. "Post to HR1" on a vacancy calls `POST /hrms/jobs` once (`job_positions.gateway_job_id`). The public `GET /hrms/jobs` and `POST /hrms/applicants` need no account: Vacancies → HR1 job openings lists HR1's jobs and puts an employee forward once per opening (`hr1_referrals`, `GatewayClient::publicCall`). Every gateway endpoint as cURL: `docs/GATEWAY-API-CURL.md`. Response field names are read leniently because the gateway documents no responses; tests fake it (`GatewayIntegrationTest`)
- ML (rubix/ml, pure PHP — no extensions): `php artisan pdms:ml-dataset` (real features CSV), `pdms:ml-synthesize --rows=3000 --seed=42`, `pdms:ml-import <file>`, `pdms:ml-train m1|m2` → commits `backend/ml/models/*.rbx` + `*.metrics.json` + `manifest.json` (datasets + models ship in git; never train on the server). `PDMS_AI_DRIVER` = `ml`|`rules` (default auto: ml when a model exists). Admin page: AI Models (`fa-brain`) shows the accuracy basis + the `ml_predictions` suggestion log. Workflow: `docs/MACHINE-LEARNING.md`, decision: `docs/ADRs/ADR-006-machine-learning-models.md`
- Course dates and daily session times are office clock times, read in `PDMS_TIMEZONE` (default `Asia/Manila`) to decide when a course has ended
- KPIs can be sourced from Goals, Competency, Learning or Training (`Kpi::SOURCES`, `KpiCalculator`); AI notes use Gemini and need `PDMS_GEMINI_API_KEY` in `backend/.env` (see `docs/ADRs/ADR-005-llm-for-kpi-narrative.md`)
- The other KPI AI features follow the same rule, numbers in PHP and wording from the model: the trend forecast (`KpiForecast`), KPI suggestions and the Admin question box (`KpiAdvisor`). A KPI's `direction` says whether higher or lower is better
- Training session times are stored as UTC instants; the seeder's clock times are office time (`PDMS_TIMEZONE`)

## Auth

- Sanctum token auth
- Signed-in pages time out: after 15 minutes without mouse, keyboard or touch input the user is asked whether to stay, and is signed out if there is no answer within 60 seconds (`frontend/src/components/auth/SessionTimeout.jsx`; the browser keeps the time, shared by all tabs). Signing out, by hand or by the timeout, deletes the token on the server (`signOut` in `frontend/src/lib/api.js`)
- Failed sign-ins lock the email that was typed: five free, then 5 minutes, 10 minutes, 24 hours (`LoginLockout`). Lift a lock with `php artisan pdms:unlock <email>`
- Emailed sign-in code (`PDMS_LOGIN_OTP`: `admins` default, `off`, `bound` or `all`; needs `MAIL_*`). `off` means off for everyone — the no-mailer bypass. In every other mode an Admin always signs in via the emailed code; the mode then governs other roles. Locally `off`; in development `MAIL_MAILER=log` writes the code to `storage/logs/laravel.log`. Attach or detach with `php artisan pdms:otp-email`
- Passwords: 12+ chars with upper/lowercase, a number and a symbol, no name/email, none of the last 5 (`PasswordPolicy`, `password_histories`). Changing a password signs out other devices; an Admin reset issues a temporary password and forces `must_change_password` at the next sign-in
- There is no public `POST /register` and no `/users` page or API — accounts come from `POST /employees` (and `POST /trainers` for trainers); sign-in locks and OTP emails are managed with `php artisan pdms:unlock <email>` / `pdms:otp-email`
- Spatie laravel-permission for RBAC
- Demo accounts (password: `password`):
  - `hr.admin@pdms.ph` (HR Admin) · `system.admin@pdms.ph` (System Admin)
  - `trainer.one@pdms.ph` (Trainer — own dashboard, schedule, attendance, exam builder/grading)
  - `employee.one@pdms.ph` … `employee.*` (Employee)
  - A fresh `php artisan migrate:fresh --seed` gives the full demo: competencies + level criteria + skills + Work Ethics, trainings + sessions + attendance, a published exam with a graded attempt, KPIs, recognitions, two vacant positions with qualifications, 12 months of demo workforce records per employee.

## API

- Base URL: `http://localhost:8000/api`
- Public: `POST /login`, `POST /register`, `GET /health`
- Protected: `GET /employees`, `GET /goals`, `GET /kpis`, `GET /reports/dashboard`, etc.

## Tech Stack

- Laravel 12, PHP 8.2, PostgreSQL/Neon
- Sanctum, Spatie permission
- React 19, Vite, Tailwind CSS 3, FontAwesome
- TanStack Query, Zustand, Axios, Chart.js (react-chartjs-2)

## Notes

- Local Composer installed as `composer.phar` in project root (`php composer.phar`)
- CORS configured for `http://localhost:5173`

## Migrating to Supabase PostgreSQL

1. Enable `pdo_pgsql` and `pgsql` in `C:\xampp\php\php.ini`:
   ```ini
   extension=pdo_pgsql
   extension=pgsql
   ```
2. Restart PHP / web server and verify with `php -m | findstr pgsql`.
3. Create a Supabase project at https://supabase.com/dashboard.
4. Go to your project → **Connect** → **PostgreSQL** → **Session pooler** (IPv4) or **Direct connection** (IPv6 only on free tier).
5. Copy `backend/.env.supabase` to `backend/.env` and fill in the connection details.
6. For the **Session pooler** (recommended for IPv4 networks):
   ```ini
   DB_HOST=aws-0-<region>.pooler.supabase.com
   DB_PORT=5432
   DB_DATABASE=postgres
   DB_USERNAME=postgres.<project-ref>
   DB_PASSWORD='<your-password>'
   DB_SSLMODE=require
   ```
7. For the **Direct connection** (IPv6 only on free tier, or IPv4 with paid add-on):
   ```ini
   DB_HOST=db.<project-ref>.supabase.co
   DB_PORT=5432
   DB_DATABASE=postgres
   DB_USERNAME=postgres
   DB_PASSWORD='<your-password>'
   DB_SSLMODE=require
   ```
8. If your password contains special characters (`#`, `!`, `*`, etc.), wrap it in single quotes in `.env`.
9. PostgreSQL enforces foreign-key references during table creation, so migrations must run in dependency order. If you add more tables, run `backend/reorder_migrations.ps1` or keep parent tables before child tables.
10. Run migrations and seeders:
    ```powershell
    cd C:\xampp\htdocs\PDMS\backend
    php artisan config:clear
    php artisan migrate:fresh --seed
    ```
11. Verify connection:
    ```powershell
    php artisan tinker --execute="echo DB::connection()->getName();"
    ```

**Sources:**
- [Supabase — Connecting to Postgres](https://supabase.com/docs/guides/database/connecting-to-postgres)
- [Supabase — Laravel Quickstart](https://supabase.com/docs/guides/getting-started/quickstarts/laravel)

## Migrating to Neon PostgreSQL

1. Enable `pdo_pgsql` and `pgsql` in `C:\xampp\php\php.ini`:
   ```ini
   extension=pdo_pgsql
   extension=pgsql
   ```
2. Restart PHP / web server and verify with `php -m | findstr pgsql`.
3. Create a Neon project at https://console.neon.tech.
4. Click **Connect** on the Project Dashboard and choose a **direct connection** (not pooled) for migrations.
5. Copy `backend/.env.neon` to `backend/.env` and fill in your Neon hostname, database, username, and password.
6. Ensure `DB_SSLMODE=require` is set in `.env`.
7. If you get the *"Endpoint ID is not specified"* error, set the password to include the endpoint:
   ```ini
   DB_PASSWORD='endpoint=<endpoint-id>$<your-neon-password>'
   ```
   Replace `<endpoint-id>` with the first part of the hostname (e.g. `ep-green-dew-aza7arr8`).
8. PostgreSQL enforces foreign-key references during table creation, so migrations must run in dependency order. If you add more tables, run `backend/reorder_migrations.ps1` or keep parent tables before child tables.
9. Run migrations and seeders:
   ```powershell
   cd C:\xampp\htdocs\PDMS\backend
   php artisan migrate:fresh --seed
   ```
10. Verify connection:
   ```powershell
   php artisan tinker --execute="echo DB::connection()->getName();"
   ```

**Sources:**
- [Neon — Connect from Laravel](https://neon.com/docs/guides/laravel)
- [Neon — Laravel Migrations](https://neon.com/docs/guides/laravel-migrations)
- [Neon — Connection Errors (SNI)](https://neon.com/docs/connect/connection-errors)

## Deploying to Vercel

The app deploys as a single Vercel project using **Vercel Services** — the frontend (Vite SPA) and backend (Laravel via FrankenPHP container) are separate services in one deployment.

### Config files (already in repo)

- `vercel.json` — defines two services (`frontend` + `backend`) and routes `/api/*` to the backend, everything else to the frontend
- `backend/Dockerfile.vercel` — multi-stage Docker image: Composer install + FrankenPHP 1 (PHP 8.4) with pdo_pgsql extension
- `backend/Caddyfile` — FrankenPHP/Caddy server config that serves `public/` on an internal port (127.0.0.1:9180)
- `backend/start.sh` — container entry point: starts FrankenPHP, waits until PHP answers `public/ready.php`, then forwards `$PORT` to the internal port. Without the wait, a request that reached a new container before its PHP threads were up was never answered (about half of all cold starts hung for 300 seconds)
- `.vercelignore` — excludes `vendor/`, `node_modules/`, `.env` files from upload
- `backend/.env.vercel` — template of env vars to set in Vercel dashboard

### Architecture

```
Browser → Vercel CDN
  ├── /api/*  → backend service (FrankenPHP container, PHP 8.4)
  │              → backend/public/index.php → Laravel
  └── /*      → frontend service (Vite static SPA)
                → frontend/dist/index.html
```

### Setup steps

1. Install Vercel CLI:
   ```powershell
   npm i -g vercel
   ```

2. Generate an APP_KEY:
   ```powershell
   cd C:\xampp\htdocs\PDMS\backend
   php artisan key:generate --show
   ```

3. Link the project:
   ```powershell
   cd C:\xampp\htdocs\PDMS
   vercel link
   ```

4. In the Vercel dashboard, set the project framework to **Services** (Build and Deployment settings).

5. Set environment variables in the Vercel dashboard (Settings → Environment Variables):
   ```
   APP_KEY=<from step 2>
   APP_NAME=PDMS
   APP_URL=https://your-project.vercel.app
   DB_CONNECTION=pgsql
   DB_HOST=aws-0-ap-southeast-1.pooler.supabase.com
   DB_PORT=5432
   DB_DATABASE=postgres
   DB_USERNAME=postgres.<project-ref>
   DB_PASSWORD=<your-supabase-password>
   DB_SSLMODE=require
   VITE_API_URL=/api
   PDMS_GEMINI_API_KEY=<optional, enables AI notes on KPIs>
   PDMS_YOUTUBE_API_KEY=<optional, attaches a real YouTube video per AI-generated lesson>
   ```
   See `backend/.env.vercel` for the full template.

6. Deploy:
   ```powershell
   vercel --prod
   ```

7. Run migrations on Supabase (from local machine, pointing at the same DB — Vercel can't run `php artisan`):
   ```powershell
   cd C:\xampp\htdocs\PDMS\backend
   php artisan migrate:fresh --seed
   ```

### How it works

- **Frontend service**: Vite builds `frontend/dist/` → served as static files by Vercel's CDN
- **Backend service**: FrankenPHP container serves `backend/public/index.php` → Laravel handles `/api/*` routes
- **Database**: Supabase PostgreSQL (Session Pooler for IPv4 compatibility)
- **Cache**: `array` driver (serverless = no persistent filesystem; use Redis/Upstash for production caching)
- **Sessions**: `array` driver (app uses Sanctum token auth, not session-based)
- **Logs**: `stderr` (viewable in Vercel function logs)
- **Writable paths**: `/tmp` (config, routes, views cache redirected there via env vars in Dockerfile)

### Limitations

- `php artisan` commands cannot run on Vercel — run migrations locally against the same Supabase DB
- File uploads to `storage/` won't persist — use external storage (S3, Supabase Storage) for production
- Container cold starts add ~1-2s latency on first request after idle
- Docker must be installed locally for `vercel dev` to work with the container runtime

**Sources:**
- [Vercel — Services](https://vercel.com/docs/services)
- [Vercel — Deploy PHP on Vercel with Docker](https://vercel.com/kb/guide/deploy-php-on-vercel-with-docker)
- [Vercel — Service Routing](https://vercel.com/docs/services/routing)
- [Vercel — Environment Variables](https://vercel.com/docs/projects/environment-variables)

## Documentation

- [Design system](docs/DESIGN.md) and [tech stack](docs/TECH-STACK.md), for building other systems that look and work the same
- [Architecture](../docs/ARCHITECTURE.md)
- [API reference](../docs/API.md)
- [Database guide](../docs/DATABASE.md)
- [Deployment notes](../docs/DEPLOYMENT.md)
- [Architecture Decision Records](../docs/ADRs/)
