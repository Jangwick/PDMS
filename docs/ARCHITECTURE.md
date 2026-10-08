# PDMS Architecture

## Overview

PDMS is a single-tenant, monolithic web application with a stateless Laravel API and a React single-page application (SPA). The frontend consumes the REST API over CORS and stores bearer tokens in `localStorage`.

## High-level components

```
┌─────────────┐      CORS/JSON      ┌──────────────────┐
│  React SPA  │ ◄──────────────────► │   Laravel API    │
│  (Vite)     │  Bearer token auth  │   (Sanctum)      │
└─────────────┘                     └────────┬─────────┘
                                             │
                                    ┌────────▼─────────┐
                                    │   PostgreSQL     │
                                    │   (Neon)         │
                                    └──────────────────┘
```

## Backend

### Stack

- **Laravel 12** (`^12.0`) on PHP 8.2+
- **Laravel Sanctum** for stateless token authentication
- **Spatie Laravel Permission** for roles and permissions
- **Laravel Eloquent** ORM for all database access
- **Migrations + Seeders** for schema and demo data
- **Middleware:** custom audit-log middleware, rate-limited login throttling

### Directory organization

```
backend/app/
├── Http/Controllers      # REST controllers for each domain
├── Http/Middleware       # Audit log, CORS, rate limiting
├── Models                # Eloquent entities
├── Services              # AiEngineService, report builders
└── ...
backend/database/
├── migrations            # 40+ schema migrations
├── seeders               # Roles, users, departments, competencies
└── factories             # Model factories for testing
```

### Key domain controllers

| Module | Controller |
|---|---|
| Auth | `AuthController` |
| Employees | `EmployeeController` |
| Goals & KPIs | `GoalController`, `KpiController` |
| Performance | `PerformanceReviewController`, `FeedbackController` |
| Competencies | `CompetencyController`, `CompetencyCategoryController`, `CompetencyProfileController` |
| Learning | `CourseController`, `LearningController` |
| Training | `TrainingController`, `TrainingSessionController` |
| Recognition | `RecognitionController`, `BadgeController` |
| Succession | `SuccessionPositionController`, `SuccessorController` |
| Reports & AI | `ReportController`, `AiEngineController` |

## Frontend

### Stack

- **React 19** with Vite 8
- **React Router 7** for client-side routing
- **Tailwind CSS 3** for styling
- **FontAwesome 7** for icons
- **TanStack Query** for server-state caching
- **Zustand** for global auth store
- **Axios** for API calls
- **Chart.js** (with react-chartjs-2) for charts

### Directory organization

```
frontend/src/
├── components/
│   ├── auth/         # ProtectedRoute
│   ├── layout/       # Sidebar, Topbar, MainLayout
│   └── ui/           # Reusable controls (if any)
├── lib/
│   └── api.js        # Axios client with baseURL and token injection
├── pages/
│   ├── Dashboard.jsx
│   ├── Employees.jsx
│   ├── Goals.jsx
│   ├── KPI.jsx
│   ├── Performance.jsx
│   ├── Training.jsx
│   ├── Reports.jsx
│   ├── Settings.jsx
│   └── Login.jsx
├── store/
│   └── authStore.js  # Zustand auth state
├── App.jsx           # Routes
├── main.jsx          # Entry point
└── index.css         # Tailwind entry
```

## Authentication flow

1. User submits email/password to `POST /api/login`
2. Laravel validates the credentials, returns a Sanctum token plus `user`, `roles`, and `permissions`
3. React stores the token and user object in `localStorage` and Zustand
4. Axios automatically attaches `Authorization: Bearer <token>` to protected requests
5. `ProtectedRoute` checks for a valid token and optional role requirement

## Authorization

Spatie roles and permissions define access. Four demo roles are seeded:

- `System Admin` — full access
- `HR Admin` — manage employees, departments, job positions, competencies, training, recognitions
- `Manager` — manage goals, KPIs, performance reviews, feedback for assigned employees
- `Employee` — view own data, update progress, complete lessons, view feedback

Individual controllers use `can()` or `authorize()` calls and policy classes for granular control.

## AI service

The `AiEngineService` is deterministic and rule-based. It scores employees against competencies, goals, training, and succession criteria and returns:

- overall score
- trend
- strengths and gaps
- training recommendations
- successor match scoring with confidence and explanation

It is intentionally auditable and extensible; the rule engine can later be swapped for a Python/ML driver without changing the controller contract.

## Notifications and audit logging

- `Notification` model records in-app messages (goal updates, reviews, training, recognition).
- `AuditLog` model and `AuditLogMiddleware` capture sensitive actions for compliance.

## Data flow examples

### Manager creates a goal for an employee

1. Manager (`POST /api/goals`) creates a goal, including employee and KPI references.
2. `Goal` and `GoalAssignee` records are created.
3. Employee (`POST /api/goals/{goal}/updates`) adds progress updates.
4. Manager and employee can view `GoalUpdate` history.

### HR runs a performance review

1. HR (`POST /api/performance-reviews`) creates a review cycle.
2. Reviewers (`POST /api/performance-reviews/{id}/assessors`) are assigned.
3. Peers and managers (`POST /api/performance-reviews/{id}/feedbacks`) submit 360° feedback.
4. `POST /api/feedbacks` allows broader feedback submission.
5. Dashboard (`GET /api/reports/dashboard`) aggregates counts and scores.

## Security overview

- Sanctum tokens for stateless auth
- Login rate-limited per IP
- Password policy enforced in AuthController
- CORS restricted to frontend origin
- Audit logging on sensitive actions
- SQL injection mitigated by Eloquent/parameterized queries
- XSS mitigation by treating the API as a JSON service and escaping frontend output
