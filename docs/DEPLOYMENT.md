# PDMS Deployment Notes

> This is a prototype. Production hardening is required before real use.

## Local development (current)

### Backend

```powershell
cd C:\xampp\htdocs\PDMS\backend
php artisan serve
```

Runs at `http://127.0.0.1:8000`.

### Frontend

```powershell
cd C:\xampp\htdocs\PDMS\frontend
npm run dev
```

Runs at `http://localhost:5173`.

### Database

```powershell
cd C:\xampp\htdocs\PDMS\backend
php artisan migrate:fresh --seed
```

## Environment variables

### Backend `.env`

| Variable | Purpose |
|---|---|
| `APP_NAME` | Application name |
| `APP_ENV` | `local` or `production` |
| `APP_KEY` | Encryption key (generate with `php artisan key:generate`) |
| `APP_DEBUG` | `false` in production |
| `APP_URL` | Public URL of the application |
| `DB_CONNECTION` | `pgsql` for Neon/Postgres, `sqlite` for local file |
| `DB_HOST` | Database host |
| `DB_PORT` | `5432` |
| `DB_DATABASE` | Database name |
| `DB_USERNAME` | Role name |
| `DB_PASSWORD` | Role password (see Neon SNI workaround below) |
| `DB_SSLMODE` | `require` for Neon |
| `SESSION_DRIVER` | `database` or `redis` |
| `CACHE_STORE` | `database` or `redis` |
| `QUEUE_CONNECTION` | `database` or `redis` |
| `CORS_ALLOWED_ORIGINS` | Frontend URL(s) |

### Frontend `.env`

| Variable | Purpose |
|---|---|
| `VITE_API_BASE_URL` | `http://localhost:8000/api` |

## Production checklist

- [ ] Set `APP_ENV=production` and `APP_DEBUG=false`
- [ ] Generate a fresh `APP_KEY`
- [ ] Use HTTPS for both frontend and API
- [ ] Move from `php artisan serve` to a real web server (nginx, Apache, IIS) with PHP-FPM or mod_php
- [ ] Configure CORS to allow only the production frontend origin
- [ ] Use a pooled Neon connection string for the application (direct connection only for migrations)
- [ ] Run `php artisan route:cache`, `php artisan config:cache`, `php artisan view:cache` in production
- [ ] Enable queue worker and scheduler for notifications and audit logs
- [ ] Set up Redis for sessions, cache, and queues
- [ ] Configure proper logging and error tracking
- [ ] Remove or restrict demo seed accounts
- [ ] Use strong password policy and rate limiting
- [ ] Configure backups for the Neon database

## Neon PostgreSQL notes

- Use a **direct connection** for `php artisan migrate`.
- Use a **pooled connection** (`-pooler` hostname) for the application runtime to avoid connection limits.
- If you see `Endpoint ID is not specified`, encode the endpoint ID in the password:
  ```ini
  DB_PASSWORD='endpoint=<endpoint-id>$<actual-password>'
  ```
- Keep `DB_SSLMODE=require`.

## Frontend build

```powershell
cd C:\xampp\htdocs\PDMS\frontend
npm run build
```

Outputs to `frontend/dist/`. Serve `dist/` with any static web server.

## Suggested production hosting

- **API:** Laravel Forge, Ploi, Cloudways, or a VPS with nginx + PHP 8.2
- **Frontend:** Vercel, Netlify, Cloudflare Pages, or static hosting behind the same domain
- **Database:** Neon PostgreSQL
- **Cache/Queue/Session:** Redis (Upstash, AWS ElastiCache, or self-hosted)
- **Storage:** S3-compatible object storage for files
