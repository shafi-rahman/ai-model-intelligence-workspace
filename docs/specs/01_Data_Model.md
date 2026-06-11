# AMIW Spec 01 — Data Model

Status: Draft for review · Companion to PRD §11.

## Conventions
- **Primary keys:** `id` = UUID (v7, time-ordered) unless noted. UUIDs avoid leaking
  counts and ease multi-region later.
- **Timestamps:** every table has `created_at`, `updated_at`. Tenant-owned and
  user-visible records also get `deleted_at` (soft delete).
- **Money:** stored as `decimal(14,6)` USD. Token counts are `unsigned bigint`.
- **JSON columns:** Postgres `jsonb`.

## Multi-tenancy — DECISION
Single Postgres database, **row-level isolation via `organization_id`** on every
tenant-owned table. Enforced by a Laravel global scope (`BelongsToOrganization`)
bound to the authenticated org context, plus a NOT NULL FK + composite indexes
`(organization_id, <lookup>)`. No separate schemas/databases in MVP.
Rationale: simplest to operate; revisit only at enterprise data-residency stage (Phase 6).

---

## Identity & Tenancy

### organizations
| column | type | notes |
|---|---|---|
| id | uuid pk | |
| name | string | |
| slug | string unique | url-safe |
| owner_id | uuid fk→users | |
| plan | enum(free,pro,team,enterprise) | default free |
| settings | jsonb | default limits, feature flags |
| created_at/updated_at/deleted_at | | |

### users
| column | type | notes |
|---|---|---|
| id | uuid pk | |
| name | string | |
| email | string unique | |
| email_verified_at | timestamp null | |
| password | string | |
| current_organization_id | uuid fk→organizations null | active org context |
| created_at/updated_at/deleted_at | | |

### organization_user  (org membership + RBAC role)
| column | type | notes |
|---|---|---|
| id | uuid pk | |
| organization_id | uuid fk | |
| user_id | uuid fk | |
| role | enum(owner,admin,manager,member,viewer) | see Spec 03/RBAC |
| invited_by | uuid fk→users null | |
| joined_at | timestamp null | null = pending invite |
| | | unique(organization_id,user_id) |

### teams
| column | type | notes |
|---|---|---|
| id | uuid pk | |
| organization_id | uuid fk | |
| name | string | |

### team_members
| column | type | notes |
|---|---|---|
| id | uuid pk | |
| team_id | uuid fk | |
| user_id | uuid fk | |
| | | unique(team_id,user_id) |

### projects
| column | type | notes |
|---|---|---|
| id | uuid pk | |
| organization_id | uuid fk | |
| team_id | uuid fk null | optional ownership |
| created_by | uuid fk→users | |
| name | string | |
| description | text null | |

---

## Providers & Models

### providers  (global catalog — seeded, not tenant-owned)
| column | type | notes |
|---|---|---|
| id | uuid pk | |
| key | string unique | `openai`, `anthropic`, `ollama`… |
| name | string | display |
| base_url | string null | overridable (e.g. self-hosted Ollama) |
| capabilities | jsonb | declared method support (see Spec 02) |
| enabled | bool | |

### provider_keys  (BYOK — tenant-owned, encrypted)
| column | type | notes |
|---|---|---|
| id | uuid pk | |
| organization_id | uuid fk | |
| provider_id | uuid fk | |
| owner_user_id | uuid fk→users | NOT NULL — keys are strictly per-user (decided) |
| label | string | user-given name |
| encrypted_key | text | AES-256 via Laravel `Crypt` / `encrypted` cast |
| last_four | string(4) | display only |
| status | enum(active,invalid,revoked) | set by validation |
| last_validated_at | timestamp null | |

### models  (discovered per provider)
| column | type | notes |
|---|---|---|
| id | uuid pk | |
| provider_id | uuid fk | |
| model_key | string | provider's model id |
| name | string | |
| context_window | int null | |
| input_price | decimal(14,6) null | per 1K tokens, USD |
| output_price | decimal(14,6) null | per 1K tokens, USD |
| supports_vision | bool | |
| supports_images | bool | |
| supports_reasoning | bool | |
| supports_function_calling | bool | |
| metadata | jsonb | raw discovery payload |
| last_synced_at | timestamp | |
| | | unique(provider_id,model_key) |

> **Pricing note:** providers rarely return pricing. Prices come from a maintained
> seed/CSV (`pricing` source), versioned. Historical cost calc must use the price
> effective at request time — see `cost_logs.unit_prices`.

---

## Chat

### chats
| column | type | notes |
|---|---|---|
| id | uuid pk | |
| organization_id | uuid fk | |
| project_id | uuid fk null | |
| created_by | uuid fk→users | |
| model_id | uuid fk→models null | active model |
| title | string null | auto-generated |

### messages
| column | type | notes |
|---|---|---|
| id | uuid pk | |
| chat_id | uuid fk | |
| role | enum(system,user,assistant,tool) | |
| content | jsonb | multi-part: [{type:text\|image\|file,...}] — matches Spec 02 Message DTO (decided) |
| attachments | jsonb null | file refs (S3 keys) for raw storage |
| input_tokens | bigint null | |
| output_tokens | bigint null | |
| latency_ms | int null | |
| usage_log_id | uuid fk→usage_logs null | |

---

## Comparison & Evaluation

Hierarchy: **comparison** (saved config) → **comparison_run** (one execution) →
**comparison_result** (one per model) → **judge_result** (score per result).

### comparisons
| column | type | notes |
|---|---|---|
| id | uuid pk | |
| organization_id | uuid fk | |
| project_id | uuid fk null | |
| created_by | uuid fk→users | |
| title | string null | |
| prompt | text | |
| model_ids | jsonb | selected model ids (2–N) |

### comparison_runs
| column | type | notes |
|---|---|---|
| id | uuid pk | |
| comparison_id | uuid fk | |
| status | enum(queued,running,partial,completed,failed) | partial = some models errored |
| winner_result_id | uuid fk→comparison_results null | set by judge |
| consensus | jsonb null | combined answer, shared insights, missing info |
| started_at/completed_at | timestamp null | |

### comparison_results
| column | type | notes |
|---|---|---|
| id | uuid pk | |
| comparison_run_id | uuid fk | |
| model_id | uuid fk | |
| status | enum(pending,streaming,completed,error) | |
| response | text null | |
| error | jsonb null | normalized error (Spec 02) |
| input_tokens/output_tokens | bigint null | |
| latency_ms | int null | |
| cost | decimal(14,6) null | |

### judge_results
| column | type | notes |
|---|---|---|
| id | uuid pk | |
| comparison_result_id | uuid fk | |
| judge_model_id | uuid fk→models | which model judged (Spec 03) |
| rubric_version | string | reproducibility |
| accuracy / completeness / structure / creativity / reasoning | smallint | 0–100 each |
| overall | smallint | weighted aggregate |
| rationale | text | judge's justification |

---

## Benchmark

### benchmarks
| column | type | notes |
|---|---|---|
| id | uuid pk | |
| organization_id | uuid fk | |
| created_by | uuid fk→users | |
| name | string | |
| config | jsonb | prompts, models, metrics |

### benchmark_runs
| column | type | notes |
|---|---|---|
| id | uuid pk | |
| benchmark_id | uuid fk | |
| status | enum(queued,running,completed,failed) | |
| results | jsonb | per-model cost/speed/accuracy/quality |
| ran_at | timestamp | historical storage = keep all runs |

---

## Prompt Library

### prompt_templates
| column | type | notes |
|---|---|---|
| id | uuid pk | |
| organization_id | uuid fk | |
| created_by | uuid fk→users | |
| name | string | |
| category | string null | |
| visibility | enum(private,team,organization) | sharing |
| current_version_id | uuid fk→prompt_template_versions null | |

### prompt_template_versions
| column | type | notes |
|---|---|---|
| id | uuid pk | |
| prompt_template_id | uuid fk | |
| version | int | incrementing |
| body | text | |
| variables | jsonb null | |
| created_by | uuid fk→users | |

---

## Usage, Cost & Billing

### usage_logs  (one row per provider call)
| column | type | notes |
|---|---|---|
| id | uuid pk | |
| organization_id | uuid fk | |
| user_id | uuid fk null | |
| provider_id / model_id | uuid fk | |
| source_type / source_id | string/uuid | polymorphic: message, comparison_result… |
| input_tokens / output_tokens | bigint | |
| latency_ms | int | |
| status | enum(success,error) | |

### cost_logs
| column | type | notes |
|---|---|---|
| id | uuid pk | |
| usage_log_id | uuid fk | |
| organization_id | uuid fk | |
| unit_prices | jsonb | {input,output} prices used (point-in-time) |
| cost | decimal(14,6) | computed |

### subscriptions  (Laravel Cashier-compatible)
| column | type | notes |
|---|---|---|
| id | uuid pk | |
| organization_id | uuid fk | |
| plan | enum(free,pro,team,enterprise) | |
| seats | int | |
| stripe_id / stripe_status / stripe_price | string null | Cashier fields |
| trial_ends_at / ends_at | timestamp null | |

### invoices
| column | type | notes |
|---|---|---|
| id | uuid pk | |
| organization_id | uuid fk | |
| stripe_invoice_id | string null | |
| amount | decimal(14,6) | |
| status | enum(draft,open,paid,void) | |
| issued_at | timestamp | |

---

## Cross-cutting: audit_logs  (PRD §14 — add to model)
| column | type | notes |
|---|---|---|
| id | uuid pk | |
| organization_id | uuid fk | |
| user_id | uuid fk null | |
| action | string | e.g. `provider_key.created` |
| target_type / target_id | string/uuid null | |
| metadata | jsonb | |
| ip / user_agent | string null | |
| created_at | timestamp | append-only, no soft delete |

---

## Decisions (signed off)
1. **PKs:** UUID v7 across all tables.
2. **Provider keys:** strictly per-user — `owner_user_id` NOT NULL, no org-shared keys in MVP.
3. **Retention:** soft-delete only, no purge job in MVP. ⚠️ GDPR erasure path to be added in Phase 6 (enterprise/compliance).
4. **Message content:** multi-part `jsonb`, aligned with the Spec 02 `Message` DTO.
