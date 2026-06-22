# AI Model Intelligence Workspace (AMIW)

> **Ask Once. Compare Many. Choose the Best.**
>
> A multi-provider AI engineering & evaluation platform. Bring your own provider
> keys, chat with any model, run the same prompt across many models side-by-side,
> have an LLM **judge** rank the answers, benchmark models on cost/latency/quality,
> and track spend — all in one multi-tenant workspace.

<p align="center">
  <img src="public/images/Dashboard.png" alt="AMIW dashboard" width="900">
</p>

---

## Table of contents

- [What is AMIW?](#what-is-amiw)
- [Key features](#key-features)
- [Screenshots](#screenshots)
- [How it works (architecture)](#how-it-works-architecture)
- [Tech stack](#tech-stack)
- [Project structure](#project-structure)
- [Getting started (local)](#getting-started-local)
- [Configuration](#configuration)
- [Running the tests](#running-the-tests)
- [API overview](#api-overview)
- [Production deployment](#production-deployment)
- [Documentation](#documentation)

---

## What is AMIW?

Teams now use **many** LLM providers (OpenAI, NVIDIA NIM, Groq, OpenRouter,
DeepSeek, Mistral, Ollama, …) and constantly ask the same questions: *Which model
is best for this prompt? Which is cheapest? Fastest? Most accurate?*

AMIW is a single workspace that answers those questions. It is **BYOK**
(Bring Your Own Key) — each user adds their own provider API keys (encrypted at
rest) and AMIW routes calls through a normalized **AI Gateway**, so every model
looks the same to the app regardless of provider. On top of that gateway it layers
chat, multi-model comparison, LLM-as-judge scoring, benchmarking, a prompt library,
usage/cost reporting, team RBAC, and billing.

It is **multi-tenant**: every row is scoped to an organization, users belong to
orgs with roles/permissions, and provider keys are private per user.

---

## Key features

| Capability | What it does |
|---|---|
| 🔌 **Multi-provider AI Gateway** | One normalized driver contract over OpenAI-compatible providers (OpenAI, NVIDIA NIM, Groq, OpenRouter, DeepSeek, Mistral, Ollama, …). Normalized requests, responses, streaming & a stable error taxonomy. |
| 🔑 **BYOK keys** | Per-user provider API keys, **encrypted at rest** (AES-256). Test a key, sync the provider's model catalog, pick which models appear in the pickers. |
| 💬 **Chat** | Streaming chat with any selected model, switchable mid-conversation, with multi-file reference uploads (text files become context, images become vision input). New chats default to a fast Groq model. |
| ⚖️ **Comparison** | Send one prompt to 2–5 models at once and watch them answer side-by-side. Continue the conversation — each model keeps its own thread. |
| 🧑‍⚖️ **LLM-as-Judge + Consensus** | A judge model scores each answer (accuracy, completeness, reasoning, structure, creativity), picks a winner, and synthesizes a consensus answer. |
| 📊 **Benchmarking** | Run prompt × model matrices and aggregate objective metrics: cost, latency, tokens, success rate. |
| 📚 **Prompt Library** | Versioned, reusable prompt templates. |
| 📈 **Reporting** | Usage & cost dashboards and CSV export, backed by per-call usage logs. |
| 👥 **Teams & RBAC** | Organizations, members, roles & granular permissions (`manage_team`, `manage_providers`, `manage_billing`, `export_reports`). |
| 💳 **Billing** | Stripe subscription scaffolding (checkout / portal / webhooks). |
| 🛰️ **Realtime** | Live streaming tokens and run updates over WebSockets (Laravel Reverb), with a polling fallback. |
| 🔭 **Observability** | Prometheus `/metrics`, `/readyz` readiness probe, structured logs, optional Sentry error tracking (PII-scrubbed). |

---

## Screenshots

| Chat | Multi-model comparison |
|---|---|
| ![Chat](public/images/Chats.png) | ![Comparisons](public/images/Comparisons.png) |

| Model selection | Providers & BYOK keys |
|---|---|
| ![Models](public/images/Models.png) | ![Providers](public/images/Providers.png) |

---

## How it works (architecture)

AMIW is a **Nuxt SPA** talking to a **Laravel API**. Long-running provider calls
(chat streaming, comparison fan-out, benchmarks, judging) run on **Redis queues**
so the request thread never blocks; results stream back over **Reverb** WebSockets
with an HTTP polling fallback.

```
                         ┌──────────────────────────────────────────────┐
   Browser (SPA)         │                  Backend (Laravel 13)         │
 ┌───────────────┐       │                                               │
 │  Nuxt 4 / Vue │  REST │   routes/api.php (Sanctum token + tenant      │
 │  Pinia stores │──────▶│   middleware, rate-limited)                   │
 │  Tailwind     │       │        │                                      │
 │               │       │        ▼                                      │
 │  Laravel Echo │◀──────┼──  Controllers ─▶ Actions / Services          │
 └───────────────┘  WSS  │        │                 │                    │
        ▲   ▲            │        │                 ▼                    │
        │   │            │        │          AI Gateway (ProviderDriver) │
        │   │ Reverb     │        │           normalized chat/stream/    │
        │   └────────────┼─ events│           embeddings/vision/errors   │
        │                │        │                 │                    │
        │  poll fallback │        ▼                 ▼                    │
        └────────────────┼──  Redis Queues ──▶ Queue Workers ──▶ Providers
                         │   (chat/comparison/      (graceful,    (OpenAI,
                         │    benchmark/judge)       idempotent)   Groq, …)
                         │        │                                      │
                         │        ▼                                      │
                         │   PostgreSQL 17  ◀── row-level org scoping     │
                         └──────────────────────────────────────────────┘
```

**Key design points**

- **Modular monolith.** Backend domain logic lives in `app/Modules/<Name>/`
  (Auth, Organization, Project, Provider, Chat, Comparison, Benchmark,
  PromptLibrary, Reporting, Billing), each with its own
  `Models / Services / Actions / Jobs / Http / DTOs / Enums`.
- **Multi-tenancy.** A single Postgres DB with a row-level `organization_id` on
  every tenant table, enforced by a global Eloquent scope + a per-request
  `TenantContext`. Queue jobs re-establish tenant context explicitly and assert
  ownership (child tables carry no scope).
- **AI Gateway.** A single `ProviderDriver` contract (`OpenAiDriver` is the
  template for all OpenAI-compatible providers) returns normalized DTOs and a
  stable `ErrorCode` taxonomy, so chat/comparison/benchmark code is
  provider-agnostic.
- **Cost-correctness.** Queue jobs are **idempotent** (atomic status claims) and
  drain gracefully on deploy, and `retry_after > worker timeout`, so a redelivered
  job can never double-bill a provider.
- **Realtime + resilience.** Reverb broadcasts are best-effort; the SPA always has
  a polling fallback, so an outage never loses a result. A scheduled reaper
  finalizes any run orphaned by a hard crash.

---

## Tech stack

| Layer | Technology |
|---|---|
| **Frontend** | Nuxt 4 · Vue 3 · TypeScript · Pinia · Tailwind CSS v4 · Laravel Echo (SPA, `ssr: false`) |
| **Backend** | Laravel 13 · PHP 8.4 · Sanctum (token auth) · Reverb (WebSockets) |
| **Data** | PostgreSQL 17 · Redis (cache + queues) |
| **AI** | Normalized multi-provider gateway (OpenAI-compatible drivers) · BYOK |
| **Realtime** | Laravel Reverb (WebSockets) + polling fallback |
| **Infra** | Docker Compose (dev & prod) · FrankenPHP + nginx (prod) · GitHub Actions CI |
| **Observability** | Prometheus metrics · Sentry (optional) · structured logging |
| **Billing** | Stripe |

---

## Project structure

```
.
├── backend/                     Laravel 13 API + AI Gateway
│   ├── app/
│   │   ├── Modules/             Domain modules (the heart of the app):
│   │   │   ├── Auth/            registration, login, Sanctum tokens
│   │   │   ├── Organization/    tenancy, members, roles/permissions, audit log
│   │   │   ├── Project/         workspaces grouping chats/comparisons
│   │   │   ├── Provider/        AI Gateway, drivers, BYOK keys, model catalog
│   │   │   ├── Chat/            streaming chat + reference-file uploads
│   │   │   ├── Comparison/      multi-model runs, judge, consensus
│   │   │   ├── Benchmark/       prompt × model metric matrices
│   │   │   ├── PromptLibrary/   versioned prompt templates
│   │   │   ├── Reporting/       usage & cost logs, summaries, CSV
│   │   │   └── Billing/         Stripe subscriptions
│   │   ├── Console/Commands/    reaper + APP_KEY re-encryption commands
│   │   ├── Http/Controllers/    Metrics + Readiness probes
│   │   └── Support/             shared helpers (attachments, Sentry scrubber)
│   ├── config/                  app/cors/queue/reverb/sentry/… config
│   ├── database/migrations/     schema (28 migrations)
│   ├── database/seeders/        provider catalog + demo data
│   ├── routes/                  api.php · channels.php · web.php
│   ├── tests/                   PHPUnit feature/unit tests
│   ├── Dockerfile               dev image (php artisan serve)
│   └── Dockerfile.prod          prod image (FrankenPHP, multi-stage, non-root)
│
├── frontend/                    Nuxt 4 SPA
│   ├── app/
│   │   ├── pages/               chats, comparisons, models, providers, benchmarks,
│   │   │                        prompts, reports, team, billing, login/register
│   │   ├── stores/              Pinia stores (auth, chat, comparison, providers, …)
│   │   ├── composables/         useApi, useAuthToken, useFileAttachments
│   │   ├── plugins/             echo.client, sentry.client, error-handler
│   │   ├── middleware/          auth / guest route guards
│   │   ├── layouts/ · error.vue global error boundary
│   │   └── types/               shared TypeScript types
│   ├── tests/                   Vitest component/store tests
│   ├── Dockerfile               dev image (vite dev server)
│   └── Dockerfile.prod          prod image (nuxt generate → nginx static)
│
├── docs/                        PRD, phase plan, specs (data model, provider
│                                interface, judge methodology)
├── public/images/               README screenshots
├── docker-compose.yml           DEV stack (postgres·redis·backend·queue·reverb·frontend)
├── docker-compose.prod.yml      PROD stack (built images, secrets, healthchecks)
├── PRODUCTION.md                production deployment & hardening guide
└── .github/workflows/           CI (tests, audits, secret scan, CodeQL)
```

---

## Getting started (local)

The dev stack runs entirely in Docker — no PHP/Node/Postgres needed on your host.

### Prerequisites
- Docker + Docker Compose

### 1. Clone & configure
```bash
git clone <your-repo-url> ai-model-intelligence-workspace
cd ai-model-intelligence-workspace
cp backend/.env.example backend/.env
```

### 2. Start everything
```bash
docker compose up -d --build
```
On first boot the backend container **auto-runs migrations + seeders** (idempotent),
so the database and a demo account are ready immediately. Wait until the API
healthcheck passes (~20–40s).

### 3. Open the app
| Service | URL |
|---|---|
| **Web UI** | http://localhost:8301 |
| API | http://localhost:8302/api/v1 |
| API health | http://localhost:8302/up · readiness http://localhost:8302/readyz |
| Reverb (WebSocket) | ws://localhost:8303 |

### 4. Log in
A demo account is seeded:

```
Email:    demo@amiw.test
Password: password
```

…or click **Register** to create your own organization.

### 5. Add a provider key (BYOK) and start using it
1. Go to **Providers**, pick a provider (e.g. **Groq** — fast & free-tier friendly),
   and paste your API key. AMIW encrypts it at rest.
2. Click **sync models** to import that provider's catalog, then go to **Models**
   to choose which models appear in the chat/comparison pickers.
3. Open **Chats** (a Groq model is selected by default) or **Comparisons** and go.

### Useful commands
```bash
docker compose logs -f backend          # tail API logs
docker compose logs -f queue            # tail queue workers
docker compose restart queue            # reload workers after code changes
docker compose exec backend php artisan <cmd>   # run any artisan command
docker compose down                     # stop (keeps the DB volume)
docker compose down -v                  # stop and wipe the database
```

---

## Configuration

All backend config is environment-driven (`backend/.env`). The most relevant keys:

| Variable | Purpose |
|---|---|
| `APP_ENV` / `APP_DEBUG` | `local` / `true` in dev. In **production** the app refuses to boot if `APP_DEBUG=true`, `APP_KEY` is empty, or the DB password is still the default. |
| `DB_*` / `REDIS_*` | Postgres + Redis connection (preset for the Docker network). |
| `QUEUE_CONNECTION=redis` | Background processing. `REDIS_QUEUE_RETRY_AFTER=240` **must** exceed the worker `--timeout` (210s) to avoid double-billing. |
| `BROADCAST_CONNECTION=reverb` / `REVERB_*` | Realtime WebSockets. |
| `CORS_ALLOWED_ORIGINS` / `REVERB_ALLOWED_ORIGINS` | SPA origin allowlist (empty in dev = allow all). |
| `METRICS_TOKEN` | Protects `/metrics` (required outside `local`). |
| `SENTRY_LARAVEL_DSN` | Optional error tracking (inert when empty). PII is scrubbed. |
| `STRIPE_*` | Optional billing (checkout/portal return 503 when unset). |

**Provider API keys are NOT set via env** — they're added per-user in the UI
(BYOK) and stored encrypted in the database.

---

## Running the tests

```bash
# Backend (PHPUnit, against a dedicated test database)
docker compose exec backend php artisan test

# Backend code style (Laravel Pint)
docker compose exec backend ./vendor/bin/pint --test

# Frontend (Vitest)
docker compose exec frontend npm run test
```

CI (GitHub Actions) additionally runs `composer audit`, `npm audit`, a
migration up→rollback reversibility check, a gitleaks secret scan, and CodeQL.

---

## API overview

All endpoints are under `/api/v1`. Auth is Sanctum **bearer tokens**
(`Authorization: Bearer <token>`). Auth endpoints are rate-limited; LLM-backed
endpoints are throttled per organization.

| Area | Endpoints |
|---|---|
| **Auth** | `POST auth/register` · `POST auth/login` · `POST auth/logout` · `GET auth/me` |
| **Providers / keys** | `GET providers` · `GET/POST/DELETE provider-keys` · `POST provider-keys/{id}/test` · `POST provider-keys/{id}/sync-models` |
| **Models** | `GET models` · `GET/PUT model-selection` · `POST models/{id}/test` |
| **Chat** | `GET/POST chats` · `GET/PATCH chats/{id}` · `POST chats/{id}/messages` · `POST chats/{id}/messages/stream` |
| **Comparison** | `GET/POST comparisons` · `GET comparisons/{id}` · `POST comparisons/{id}/messages` · `POST comparisons/{id}/judge` |
| **Benchmark** | `GET/POST benchmarks` · `GET benchmarks/{id}` · `POST benchmarks/{id}/run` |
| **Prompt Library** | `GET/POST/PATCH/DELETE prompt-templates` · `POST prompt-templates/{id}/versions` |
| **Reporting** | `GET reports/summary` · `GET reports/usage` · `GET reports/usage.csv` |
| **Org / RBAC** | `GET/POST/PATCH/DELETE organization/members` · `GET audit-logs` |
| **Billing** | `GET billing` · `POST billing/checkout` · `POST billing/portal` · `POST billing/webhook` |
| **Ops** | `GET /up` (liveness) · `GET /readyz` (readiness) · `GET /metrics` (Prometheus) |

---

## Production deployment

A separate, hardened production setup ships in this repo — **do not** use the dev
servers in production. See **[PRODUCTION.md](PRODUCTION.md)** for the full guide.

In short:
```bash
cp backend/.env.production.example backend/.env.production   # fill in real secrets
export DB_PASSWORD=... REDIS_PASSWORD=...
docker compose -f docker-compose.prod.yml build
docker compose -f docker-compose.prod.yml run --rm migrate   # one-shot release step
docker compose -f docker-compose.prod.yml up -d
docker compose -f docker-compose.prod.yml up -d --scale queue=4
```

The production images use **FrankenPHP + opcache/JIT** (backend) and a static
**nginx**-served Nuxt build (frontend), run as **non-root**, with healthchecks,
resource limits, graceful worker shutdown, rate limiting, CORS lockdown,
fail-closed config guards, and optional Sentry. TLS terminates at your
load balancer / ingress.

---

## Documentation

- **[PRODUCTION.md](PRODUCTION.md)** — deployment & hardening guide
- **[docs/AMIW_Enterprise_Master_PRD_v2.md](docs/AMIW_Enterprise_Master_PRD_v2.md)** — full product vision
- **[docs/AMIW_Development_Phases.md](docs/AMIW_Development_Phases.md)** — delivery roadmap
- **[docs/specs/](docs/specs/)** — data model, provider interface & judge methodology specs
