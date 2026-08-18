# ADR-003: Sanctum + Spatie Laravel Permission for Auth

## Status

Accepted

## Date

2026-08-18

## Context

The system has four distinct roles (Employee, Manager, HR Admin, System Admin) and many granular permissions. We needed token-based authentication and a clean way to enforce role and permission checks.

## Decision

Use **Laravel Sanctum** for bearer-token authentication and **Spatie Laravel Permission** for role-based access control (RBAC).

- Sanctum issues a plain token on login that the React SPA stores and sends as `Authorization: Bearer <token>`.
- Spatie provides `roles`, `permissions`, and pivot tables out of the box.
- Controllers use `$user->can('view employees')` or policy-based authorization.

## Alternatives considered

### Laravel Passport
- **Pros:** Full OAuth2 support.
- **Cons:** Overkill for a first-party SPA; extra setup and clients.
- **Rejected:** Sanctum is simpler for this use case.

### JWT (tymon/jwt-auth)
- **Pros:** Stateless, well-known.
- **Cons:** Requires separate package, token refresh complexity, no built-in Laravel integration.
- **Rejected:** Sanctum is the Laravel-recommended default for SPAs.

### Native Laravel gates/policies only
- **Pros:** No extra dependency.
- **Cons:** Roles and permissions would have to be built from scratch.
- **Rejected:** Spatie is the de facto standard and saved implementation time.

## Consequences

- Tokens are stored in `localStorage`, which is standard for SPAs but vulnerable to XSS. The frontend must avoid XSS by escaping output.
- Login is rate-limited per IP to reduce brute-force risk.
- Role/permission seeders are part of `DatabaseSeeder`.
- Policies and controller checks still need consistent application across all sensitive endpoints.
