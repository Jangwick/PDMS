# PDMS Implementation Todo

## Phase 0 — Project Scaffold
- [x] 0.1 Install Composer locally
- [x] 0.2 Create Laravel backend with SQLite
- [x] 0.3 Create React frontend with Vite + Tailwind
- [x] 0.4 Configure CORS and health endpoint

## Phase 1 — Foundation
- [x] 1.1 Migrations & seed data (roles, users, departments, competencies, job positions)
- [x] 1.2 Auth API with role-based login (Sanctum)
- [x] 1.3 RBAC enforcement (Spatie permissions, policies, ProtectedRoute)
- [x] 1.4 React layout shell (sidebar, topbar, main layout)

## Phase 2 — Performance & Competency
- [x] 2.1 Goal & KPI CRUD APIs
- [x] 2.2 Goal & KPI UI (list, create, progress update)
- [x] 2.3 Performance reviews & 360° feedback (API + list UI)
- [x] 2.4 Competency framework & profiles (API + backend models)

## Phase 3 — Learning, Training & Recognition
- [x] 3.1 Learning portal (API)
- [x] 3.2 Training management (API + list UI)
- [x] 3.3 Social recognition feed (API)

## Phase 4 — Succession, AI & Analytics
- [x] 4.1 Succession planning (API)
- [x] 4.2 AI engine service (rule-based)
- [x] 4.3 Analytics & reports (dashboard API + UI)

## Phase 5 — Notifications, Security & Polish
- [x] 5.1 Notification system (API)
- [x] 5.2 Audit logs & security hardening (AuditLogMiddleware, throttled login)
- [ ] 5.3 Final integration & manual QA

## Verification
- [x] Backend `php artisan serve` starts
- [x] `php artisan test` passes
- [x] `php artisan route:list` loads 129 routes
- [x] Frontend `npm run build` succeeds
- [x] Login, employees, goals, KPIs, dashboard, AI analyze tested via API
