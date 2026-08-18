# PDMS — Performance & Development Management System

A working prototype of a performance, learning, recognition, and succession platform built with a Laravel API and a React SPA.

## What it covers

- Role-based authentication (Employee, Manager, HR Admin, System Admin)
- Employee, department, and job-position management
- Goals, KPIs, and progress tracking
- Performance reviews, 360° feedback, and improvement plans
- Competencies and competency profiles
- Courses, modules, lessons, quizzes, and learning progress
- Training sessions, attendance, and evaluations
- Recognitions, badges, and points
- Succession planning and talent pools
- Rule-based AI scoring and recommendations
- Dashboard analytics and reporting
- Notifications and audit logging

## Project layout

```
PDMS/
├── backend/        # Laravel 12 API
├── frontend/       # Vite + React 19 SPA
├── PageTemplate.html
├── AGENTS.md       # Development notes and commands
├── docs/           # Architecture, API, and ADR documentation
└── README.md       # This file
```

## Quick start

### Prerequisites

- PHP 8.2+
- Node.js 18+
- Composer
- PostgreSQL database (Neon recommended) or SQLite for local only
- `pdo_pgsql` and `pgsql` PHP extensions (for PostgreSQL)

### Backend

```powershell
cd C:\xampp\htdocs\PDMS\backend
php composer.phar install
cp .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve
```

### Frontend

```powershell
cd C:\xampp\htdocs\PDMS\frontend
npm install
npm run dev
```

The frontend runs at `http://localhost:5173` and expects the API at `http://localhost:8000/api`.

### Demo accounts

| Email | Role | Password |
|---|---|---|
| `system.admin@example.com` | System Admin | `password` |
| `hr.admin@example.com` | HR Admin | `password` |
| `manager.one@example.com` | Manager | `password` |
| `employee.one@example.com` | Employee | `password` |

## Documentation

- [Architecture](docs/ARCHITECTURE.md)
- [API reference](docs/API.md)
- [Database guide](docs/DATABASE.md)
- [Deployment notes](docs/DEPLOYMENT.md)
- [Architecture Decision Records](docs/ADRs/)
- [Developer notes](AGENTS.md)

## Tech stack

- **Backend:** Laravel 12, PHP 8.2, Sanctum, Spatie Laravel Permission
- **Frontend:** React 19, Vite 8, Tailwind CSS 3, React Router 7, TanStack Query, Zustand
- **Database:** Neon PostgreSQL (current) or SQLite (local prototype)

## Verification

```powershell
# Backend
cd backend
php artisan test

# Frontend
cd frontend
npm run build
npm run lint
```

## License

MIT
