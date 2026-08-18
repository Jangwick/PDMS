# PDMS Project Notes

## Project Layout

- `backend/` — Laravel 12 API (runs on http://localhost:8000)
- `frontend/` — Vite + React 18 SPA (runs on http://localhost:5173)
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

- Uses SQLite for local prototype (`database/database.sqlite`)
- Laravel default users table + 37 PDMS migrations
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

- Laravel 12, PHP 8.2, SQLite
- Sanctum, Spatie permission
- React 18, Vite, Tailwind CSS 3, FontAwesome
- TanStack Query, Zustand, Axios, Recharts

## Notes

- Local Composer installed as `composer.phar` in project root (`php composer.phar`)
- CORS configured for `http://localhost:5173`
