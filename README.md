# AI Model Intelligence Workspace (AMIW)

Multi-provider AI engineering & evaluation platform. _Ask Once. Compare Many. Choose the Best._

See `docs/AMIW_Enterprise_Master_PRD_v2.md` for the full product vision and
`docs/AMIW_Development_Phases.md` for the delivery roadmap.

## Stack
| Layer | Tech |
|---|---|
| Frontend | Nuxt 4 · Vue 3 · TypeScript · Pinia · Tailwind |
| Backend | Laravel 13 · PHP 8.4 · Sanctum (auth) · Reverb (realtime) |
| Data | PostgreSQL 17 · Redis (cache + queues) |
| Infra | Docker Compose (dev) · GitHub Actions (CI) |

## Repository layout
```
.
├── backend/            Laravel 13 API + AI Gateway
│   └── app/Modules/    Domain modules (PRD §9): Auth, User, Organization,
│                       Project, Chat, Comparison, Benchmark, PromptLibrary,
│                       Provider, Billing, Reporting.
│                       Each module: Models/ Services/ Repositories/ DTOs/
│                       Actions/ Events/ Http/{Controllers,Requests}
├── frontend/           Nuxt 4 SPA
├── docs/               PRD, phase plan, and specs/ (data model, provider
│                       interface, judge methodology)
└── docker-compose.yml  postgres · redis · backend · queue · reverb · frontend
```

The AI Gateway provider contract lives in
`backend/app/Modules/Provider/{Contracts,DTOs,Enums}` and implements
`docs/specs/02_Provider_Interface.md`.

## Getting started
```bash
# 1. Backend env (the template already targets Postgres + Redis + Reverb)
cp backend/.env.example backend/.env

# 2. Bring up the stack
docker compose up --build

# 3. First-time DB setup (in another shell)
docker compose exec backend php artisan migrate
```
Services: frontend → http://localhost:3000 · API → http://localhost:8000/api/v1
· Reverb (ws) → localhost:8080

> Local PHP/Composer are not required — the backend image carries PHP 8.4 +
> Composer. To run artisan one-offs: `docker compose exec backend php artisan <cmd>`.

## Locked decisions (Phase 0)
- **BYOK** — users bring their own provider keys; cost is informational, not resold.
- **Auth** — Sanctum primary; SAML/SSO is an Enterprise add-on (Phase 6).
- **Multi-tenancy** — single DB, row-level `organization_id` isolation.
- **PKs** — UUID v7. **Provider keys** — strictly per-user.
- Full decision log: tail of each `docs/specs/*.md`.

## Status
Phase 0 (foundations) scaffolded. Next: Phase 1 — Provider management +
single-model chat. See `docs/AMIW_Development_Phases.md`.
