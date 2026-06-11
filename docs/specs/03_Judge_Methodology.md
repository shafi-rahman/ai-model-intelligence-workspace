# AMIW Spec 03 — AI Judge & Consensus Methodology

Status: Draft for review · Companion to PRD §5 (Judge Engine, Consensus Engine).

This is the product's headline differentiator. The PRD lists five metrics and an
output; this spec defines *how* scoring is produced defensibly and reproducibly.

---

## 1. Core problem
Using an LLM to score LLM outputs is inherently biased and non-deterministic. The
design below mitigates both so scores are **comparable across runs** and **fair to
all candidates**, including the judge's own family.

---

## 2. Judge model selection
- The judge is **configurable per organization** (default + override on a comparison).
- **Default:** a single strong, neutral judge model (org picks from its connected
  providers — recommended default `claude-opus` or `gpt-4`-class).
- **Self-exclusion rule:** if a candidate response was produced by the same model
  family as the judge, flag it (`self_judged = true`) and surface a UI warning.
  Optional org setting: auto-switch judge to avoid self-judging.
- **Panel mode (optional, Pro+):** 3 judges from different families score
  independently; final score = trimmed mean. Reduces single-judge bias.

---

## 3. Scoring rubric (v1)
Each metric scored **0–100** with explicit anchors. `rubric_version` is stored on
every `judge_result` so historical scores remain interpretable if the rubric changes.

| metric | definition | 0 | 50 | 100 |
|---|---|---|---|---|
| accuracy | factual correctness vs prompt | fabricated/wrong | minor errors | fully correct |
| completeness | covers all asked-for parts | ignores most | partial | exhaustive |
| structure | organization, formatting, readability | unstructured | adequate | excellent |
| creativity | originality where relevant | rote | some | novel/insightful |
| reasoning | logical soundness of argument | none/flawed | acceptable | rigorous |

**Overall** = weighted sum. Default weights (org-configurable):
accuracy .30, completeness .25, reasoning .25, structure .10, creativity .10.

---

## 4. Bias controls
1. **Anonymization:** candidate responses are stripped of model identity and labeled
   `Response A/B/C…` before being sent to the judge. The judge never sees model names.
2. **Order randomization:** response order is shuffled per judge call to defeat
   position bias; the mapping is stored to re-attach scores afterward.
3. **No cross-leakage:** judge sees the original prompt + anonymized responses only —
   not other judges' scores, not cost/latency (which shouldn't influence quality).

---

## 5. Reproducibility
- `temperature = 0` (and fixed `seed` where the provider supports it).
- Versioned, immutable rubric + prompt template (`rubric_version` persisted).
- Judge output is a **strict JSON schema** (structured output / tool-call), validated;
  on parse failure, one retry, then mark `judge_result.status = error`.
- Same inputs + same rubric_version + same judge model → reproducible scores
  (within provider determinism limits, which we document, not promise).

### Judge output schema
```json
{
  "scores": [
    { "response": "A", "accuracy": 0-100, "completeness": 0-100,
      "structure": 0-100, "creativity": 0-100, "reasoning": 0-100,
      "rationale": "string" }
  ]
}
```
Gateway maps `response` letters back to `comparison_result` ids via the stored
shuffle mapping, computes `overall`, and writes one `judge_result` per result.

---

## 6. Ranking & winner
- Rank by `overall` desc; ties broken by accuracy, then completeness.
- `comparison_run.winner_result_id` = top rank.
- Confidence flag: if top two are within a small margin (default ≤3 pts), mark the
  result a **tie** in the UI rather than a hard winner.

---

## 7. Consensus Engine
Separate `ConsensusJob`, run after results complete (independent of the judge):
1. **Combined Answer:** a synthesis LLM call (same configurable model) receives all
   anonymized responses and produces a single best-of answer.
2. **Shared Insights:** points present in a majority of responses.
3. **Missing Information Report:** points present in some responses but absent from
   others (gaps), plus anything the synthesizer flags as unaddressed in the prompt.

Output stored in `comparison_run.consensus` (jsonb). Consensus is **advisory** and
clearly separated from the judge ranking in the UI.

---

## 8. Cost & transparency
- Judge and consensus calls are themselves provider calls → logged in `usage_logs`/
  `cost_logs` like any other (BYOK: billed to the user's key).
- UI always shows: judge model used, rubric_version, and any `self_judged` /
  `estimated tokens` flags. No black-box scores.

---

## 9. Decisions (signed off)
1. **Default judge:** pin a strong default (Claude Opus / GPT-4-class) from the org's connected providers; org can override. Self-exclusion flag handles bias.
2. **Panel mode:** deferred to Phase 4+ (Pro+ feature). MVP ships single-judge + self-exclusion.
3. **Metric weights:** accepted — accuracy .30, completeness .25, reasoning .25, structure .10, creativity .10. Org-tunable.
4. **Consensus model:** reuses the configured judge model (single setting for MVP).
5. **Tie margin:** ≤3 pts on the 0–100 overall is shown as a tie.
