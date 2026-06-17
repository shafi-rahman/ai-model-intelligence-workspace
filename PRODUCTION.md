# AMIW — Production Deployment & Hardening Guide

This document covers running AMIW in production and the hardening that has been
applied (plus the remaining recommended follow-ups). The local **dev** stack
(`docker-compose.yml`, `php artisan serve` + `npm run dev`) is unchanged — use it
for development. Production uses **separate built images** and a separate compose
file.

---

## 1. Architecture (production)

| Service     | Image                         | Runtime                                            |
|-------------|-------------------------------|----------------------------------------------------|
| `backend`   | `backend/Dockerfile.prod`     | FrankenPHP serving Laravel (`public/`), opcache+JIT |
| `queue`     | same image, overridden CMD    | `queue:work`, 1 worker/container, graceful drain   |
| `scheduler` | same image, overridden CMD    | `schedule:work` (reaper + queue pruning)           |
| `reverb`    | same image, overridden CMD    | `reverb:start` (websockets)                        |
| `frontend`  | `frontend/Dockerfile.prod`    | static Nuxt SPA built with `nuxt generate`, nginx  |
| `postgres`  | `postgres:17-alpine`          | with password + volume                             |
| `redis`     | `redis:7-alpine`              | password + AOF persistence                         |

TLS terminates at an upstream load balancer / ingress; containers speak plain
HTTP. Point the LB at `backend:8000` (API/websocket-auth) and `frontend:8080`
(SPA), and route `wss` to `reverb:8080`.

---

## 2. First deploy

```bash
# 1. Create the production env (gitignored) and fill in real secrets.
cp backend/.env.production.example backend/.env.production
#    - APP_KEY:  php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"
#    - DB_PASSWORD / REDIS_PASSWORD: strong unique values
#    - APP_URL, CORS_ALLOWED_ORIGINS, REVERB_* (wss host), METRICS_TOKEN
# Also export DB_PASSWORD / REDIS_PASSWORD for the postgres/redis services:
export DB_PASSWORD=... REDIS_PASSWORD=...

# 2. Build images.
docker compose -f docker-compose.prod.yml build

# 3. Run migrations ONCE as a release step (never per-container).
docker compose -f docker-compose.prod.yml run --rm migrate

# 4. Start everything.
docker compose -f docker-compose.prod.yml up -d

# 5. Scale queue workers to taste.
docker compose -f docker-compose.prod.yml up -d --scale queue=4
```

The backend **refuses to boot** (HTTP 500 on every request, so the `/up`
healthcheck fails the deploy) if `APP_DEBUG=true`, `APP_KEY` is empty, or
`DB_PASSWORD` is still `secret`. This is intentional fail-closed behaviour.

Health endpoints: `/up` (liveness), `/readyz` (readiness — 200 only when
Postgres + Redis are reachable).

---

## 3. What has been hardened (already in the repo)

**Runtime & build**
- Multi-stage prod images; `composer install --no-dev --optimize-autoloader
  --classmap-authoritative`; opcache with `validate_timestamps=0` + JIT.
- Non-root user; `.dockerignore` keeps `.env`/secrets/vendor out of the context.
- `restart: unless-stopped`, healthchecks, and resource limits on all services.

**Reliability & cost-correctness**
- `REDIS_QUEUE_RETRY_AFTER=240` > worker `--timeout=210` — closes the window where
  a second worker re-claims (and **re-bills**) an in-flight job.
- Idempotent claims on comparison results and benchmark runs (atomic
  `Pending → Streaming/Running` flip) so redelivery can't double-charge.
- Graceful shutdown: 1 worker per container (PID 1) + `stop_grace_period: 240s`
  lets an in-flight job finish on deploy instead of being SIGKILLed.
- `failed()` handlers + a scheduled **stuck-run reaper** (`amiw:reap-stuck-runs`,
  every 5 min) — the backstop for SIGKILL/OOM where `failed()` never fires.
- Network/DNS/timeout errors are normalized to a retryable provider error
  instead of crashing the worker.

**Security**
- Rate limiting: `throttle:auth` (5/min by email+IP), `throttle:llm` (30/min by
  org), `throttle:api` (120/min by user) — see `routes/api.php`.
- Tenant-ownership assertions in cross-tenant jobs (child tables have no global
  scope).
- CORS + Reverb origins locked via `CORS_ALLOWED_ORIGINS` / `REVERB_ALLOWED_ORIGINS`.
- `/metrics` fails closed outside local (requires `METRICS_TOKEN`) + throttled +
  cached counts.
- No prompt/response content in logs (PII/IP). Strong password policy in prod.
- `URL::forceScheme('https')` + trusted proxies; security headers on both origins.

**Data**
- Foreign-key / `organization_id` indexes added (Postgres doesn't auto-index FKs).

**Frontend**
- Static SPA build behind nginx (SPA history fallback, immutable asset caching).
- Global `error.vue` boundary + unhandled-rejection handler; 60s request timeout;
  centralized `amiw_token` cookie (`SameSite=strict`, `Secure` on https).

**Observability — error tracking (Sentry)**
- Backend: `sentry/sentry-laravel` wired in `bootstrap/app.php`; PII scrubber in
  `config/sentry.php` (`before_send` strips request body/cookies/query — prompts,
  responses, BYOK keys), `send_default_pii=false`, SQL bindings off.
- Frontend: `@sentry/vue` in `plugins/sentry.client.ts` with a `beforeSend`
  scrubber (drops request data + Authorization header).
- Inert unless the DSN is set — `SENTRY_LARAVEL_DSN` (backend) /
  `NUXT_PUBLIC_SENTRY_DSN` (frontend build arg). Enable by setting them.

**CI**
- `composer audit`, `npm audit`, migration up→rollback check, gitleaks secret
  scan, CodeQL, Dependabot.

---

## 4. Operational runbooks

### APP_KEY rotation (BYOK keys are encrypted with it)
```bash
# 1. Generate a new key, move the CURRENT key into APP_PREVIOUS_KEYS:
#    APP_KEY=<new>   APP_PREVIOUS_KEYS=<old>
# 2. Deploy (both vars present).
# 3. Re-encrypt stored provider keys with the new key:
docker compose -f docker-compose.prod.yml run --rm backend php artisan amiw:reencrypt-keys
# 4. Once complete, remove APP_PREVIOUS_KEYS and redeploy.
```

### Large-table index creation
The `add_foreign_key_indexes` migration uses plain `CREATE INDEX IF NOT EXISTS`
(fine while tables are small). On a large existing DB, create them with
`CREATE INDEX CONCURRENTLY` by hand instead to avoid write locks.

---

## 5. Recommended follow-ups (not yet implemented)

These need third-party accounts, new dependencies, or infra and are deliberately
left as opt-in:

1. **CD pipeline** — build/push the prod images on tag (with Trivy image scan),
   run `migrate --force` as a gated release step, semver tags + changelog.
3. **Horizon** (optional alternative to the raw worker) for queue dashboards/metrics.
4. **Backups / PITR** — managed Postgres with automated backups + tested restore.
5. **Static analysis** — `larastan/larastan` at level 5 with a baseline in CI.
6. **CSP tightening** — fill in the `Content-Security-Policy` in
   `frontend/docker/nginx.conf` with your real API + websocket origins.
7. **Per-page inline error states** — the global `error.vue` catches fatal load
   failures today; per-call `try/catch` flashes would keep users on the page.
8. **SPA runtime config injection** — currently public config is baked at build
   (one image per environment); inject `window.__APP_CONFIG__` at container start
   to promote a single image across environments.
