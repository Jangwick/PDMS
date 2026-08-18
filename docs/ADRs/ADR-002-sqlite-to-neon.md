# ADR-002: SQLite prototype, then Neon PostgreSQL

## Status

Accepted

## Date

2026-08-18

## Context

The initial prototype used SQLite because it required zero infrastructure and shipped with the Laravel skeleton. Once the prototype stabilized, the user asked to move to a managed PostgreSQL service.

## Decision

Keep SQLite for the first local prototype, then migrate the running system to **Neon PostgreSQL**.

- SQLite was used to validate the schema and seeders quickly.
- Neon was chosen as the managed PostgreSQL target because it has a generous free tier, instant branches, direct/pooled connection options, and first-class Laravel documentation.

## Alternatives considered

### Supabase PostgreSQL
- **Pros:** Same managed Postgres, also has auth and storage.
- **Cons:** The user explicitly preferred Neon; no need for Supabase's extra services.
- **Rejected:** Neon was the user's chosen service.

### Local PostgreSQL via XAMPP/Installer
- **Pros:** No cloud dependency; works offline.
- **Cons:** Extra setup on Windows; not a production-like target.
- **Rejected:** Neon is closer to a real production environment.

### MySQL
- **Pros:** Mature, widely available.
- **Cons:** Neon is PostgreSQL-only; switching to MySQL would require a different hosting target.
- **Rejected:** PostgreSQL is the target database engine.

## Consequences

- Migrations were reordered to satisfy PostgreSQL foreign-key creation order.
- The connection string requires SSL (`DB_SSLMODE=require`).
- Older libpq/PDO_PGSQL clients need the `endpoint=<endpoint-id>$<password>` workaround for SNI.
- The old `database.sqlite` file remains as a backup but is no longer active.
- Future environments can use the same PostgreSQL schema with any Postgres provider.
