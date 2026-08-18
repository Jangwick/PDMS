# ADR-001: Laravel API + React SPA

## Status

Accepted

## Date

2026-08-18

## Context

PDMS needed a full-stack prototype covering a large set of HR features: performance, learning, training, recognition, succession, and analytics. The prototype had to be built quickly, run locally, and be easy to extend.

## Decision

Use a **Laravel 12 API** for the backend and a **React 19 SPA with Vite** for the frontend.

- The backend is a JSON API using Laravel's built-in routing, Eloquent, migrations, and Sanctum.
- The frontend is a Vite-based React single-page application that consumes the API over CORS.

## Alternatives considered

### Next.js full-stack
- **Pros:** One codebase, server components, easy deployment.
- **Cons:** PHP Laravel skills and the existing ecosystem of HR tools are already PHP-oriented; moving logic to JavaScript would split the backend language.
- **Rejected:** Kept PHP as the server language for consistency.

### Laravel Breeze / Blade
- **Pros:** Simpler setup, fewer moving parts, server-rendered.
- **Cons:** Harder to build a desktop-like dashboard with rich client-side interactions.
- **Rejected:** The `PageTemplate.html` design called for a highly interactive sidebar/table/cards UI.

### Vue or Svelte instead of React
- **Pros:** Vue is common in Laravel; Svelte is lighter.
- **Cons:** The existing design system and component ecosystem were already planned around React; the developer was most familiar with React.
- **Rejected:** React chosen for familiarity and tooling.

## Consequences

- Clear separation between API and UI.
- Frontend can be hosted statically or on a CDN.
- Backend can be scaled independently.
- CORS and token auth must be configured correctly.
- Two build pipelines (Composer/npm) and two deployment targets.
