# AMIW — Development Phases

Companion to `AMIW_Enterprise_Master_PRD_v2.md`. Sequences delivery into shippable
phases, each with a goal, scope, exit criteria, and prerequisites.

Decisions locked so far:
- **Access model:** BYOK (users supply their own provider keys). Cost = informational, not resold.
- **Backend:** Laravel 13 / PHP 8.4. **Frontend:** Nuxt 4 / Vue 3 / Pinia / Tailwind.
- **Auth (proposed):** Sanctum primary; SAML/SSO is an Enterprise add-on in a later phase.

Guiding rule: each phase is independently demoable and leaves the product in a
deployable state. Don't start a phase until its prerequisites are signed off.

---

## Phase 0 — Foundations & Blocking Specs
**Goal:** Remove the gaps that make code unsafe to write. No feature work.

Scope:
- Detailed data model: columns, types, relations, indexes, multi-tenancy strategy
  (`organization_id` scoping on all tenant tables).
- `ProviderInterface` contract + normalized request/response/streaming DTOs.
- AI Judge methodology spec (judge model, scoring scale, bias control, reproducibility).
- Auth strategy finalized (Sanctum flows: signup, verify, invite, reset).
- Non-functional limits: max models/comparison, fan-out concurrency, rate limits, upload caps.
- Repo scaffolding: Nuxt 4 + Laravel 13, module structure (PRD §9), Docker compose
  (frontend, backend, postgres, redis, reverb), CI skeleton (GitHub Actions).
- Pricing-table source & maintenance process (providers don't return pricing).

**Exit criteria:** ERD + 3 spec docs approved; `docker compose up` runs both apps;
CI green on an empty test; one provider key can be saved encrypted.

---

## Phase 1 — Provider Management & Single-Model Chat
**Goal:** A user can connect a provider and chat with one model end to end.

Scope:
- Auth + onboarding (org auto-created on signup).
- Provider CRUD, key validation, encrypted-at-rest storage, test connection.
- Model discovery + sync for the first 2–3 providers (e.g. OpenAI, Anthropic, Ollama).
- Chat workspace: streaming via Reverb, history, projects.
- Per-message usage logging (tokens) and informational cost calc.

**Exit criteria:** Add key → discover models → streamed chat → cost shown per message.
Covers PRD §5 Provider Management, Model Discovery, Chat Workspace.

---

## Phase 2 — Multi-Model Comparison
**Goal:** One prompt, N models in parallel, live side-by-side.

Scope:
- Comparison data model (`comparisons` → `runs` → `results`).
- `GenerateComparisonJob` fan-out on the `comparison` queue; partial-failure handling.
- Parallel streaming to the comparison grid (PRD §6 columns: response/cost/latency/tokens).
- Provider failover/retry policy from Phase 0 spec.

**Exit criteria:** Select 2–5 models, send one prompt, watch all stream; one model
failing doesn't break the run.

---

## Phase 3 — Evaluation: Judge & Consensus
**Goal:** Turn comparisons into ranked, scored intelligence — the core differentiator.

Scope:
- `JudgeResponsesJob`: scores (accuracy/completeness/structure/creativity/reasoning),
  ranking, winner — per the Phase 0 methodology.
- `ConsensusJob`: combined answer, shared insights, missing-info report.
- Persist `judge_results`; surface in the comparison UI.

**Exit criteria:** A completed comparison produces reproducible scores, a ranking,
and a consensus answer. Covers PRD §5 Judge + Consensus.

---

## Phase 4 — Benchmarking, Prompt Library & Reporting
**Goal:** Repeatable evaluation + shareable assets + exports.

Scope:
- Benchmark workspace: cost/speed/accuracy/quality, historical storage, re-run.
- Prompt library: versioning, categories, search, sharing.
- Reporting engine + exports (PDF/CSV/DOCX/Markdown) — pick generation lib in spec.
- Dashboard widgets (usage, costs, top models, recent projects).

**Exit criteria:** Save/version a prompt, run a stored benchmark, export a report.

---

## Phase 5 — Teams, RBAC & Billing
**Goal:** Multi-user orgs with governance and paid plans.

Scope:
- Teams, members, invitations, shared projects.
- Full RBAC matrix (Owner/Admin/Manager/Member/Viewer × permissions, with scope).
- Plan/feature gating (Free/Pro/Team/Enterprise) — feature limits, not consumption (BYOK).
- Billing via Stripe (Laravel Cashier); seat-based.
- Audit logs, session/device tracking.

**Exit criteria:** Invite a teammate, enforce a role restriction, subscribe to a paid plan.

---

## Phase 6 — Enterprise & Platform
**Goal:** Enterprise readiness and extensibility.

Scope:
- SSO / SAML add-on.
- Advanced monitoring (Prometheus/Grafana/Sentry, or Laravel Pulse), alerting.
- Compliance hardening (data residency, retention, GDPR/SOC2 groundwork).
- MCP server + tools/resources, agent framework (PRD §19–20) — research-led.

**Exit criteria:** SAML login works for an enterprise tenant; monitoring dashboards live.

---

## Notes on sequencing
- Phase 0 is non-negotiable before Phase 1 — it's where the PRD's "list of names"
  becomes buildable contracts.
- Phases 1→3 form the true product MVP (the PRD's headline value). Ship/demo after Phase 3.
- Phases 4–6 are monetization and scale; their order can flex with business priority
  (e.g. pull Billing earlier if revenue is needed before benchmarking).
- First-party Laravel packages recommended to cut custom work: Horizon (queues),
  Cashier (billing), Reverb (realtime), Pulse (monitoring).
