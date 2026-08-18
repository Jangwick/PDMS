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

## Auth

- Sanctum token auth
- Spatie laravel-permission for RBAC
- Demo accounts (password: `password`):
  - `hr.admin@example.com` (HR Admin)
  - `manager.one@example.com` (Manager)
  - `employee.one@example.com` (Employee)

## API

- Base URL: `http://localhost:8000/api`
- Public: `POST /login`, `POST /register`, `GET /health`
- Protected: `GET /employees`, `GET /goals`, `GET /kpis`, `GET /reports/dashboard`, etc.

## Tech Stack

- Laravel 12, PHP 8.2, PostgreSQL/Neon
- Sanctum, Spatie permission
- React 19, Vite, Tailwind CSS 3, FontAwesome
- TanStack Query, Zustand, Axios, Recharts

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

## Documentation

- [Architecture](../docs/ARCHITECTURE.md)
- [API reference](../docs/API.md)
- [Database guide](../docs/DATABASE.md)
- [Deployment notes](../docs/DEPLOYMENT.md)
- [Architecture Decision Records](../docs/ADRs/)
