import { describe, it, expect, beforeEach } from 'vitest'
import { setActivePinia, createPinia } from 'pinia'
import { useComparisonStore } from '~/stores/comparison'
import type { Comparison } from '~/types'

function comparison(status: string, withJudge = false): Comparison {
  return {
    id: 'c1', title: 'c', prompt: 'p', model_ids: ['m1', 'm2'], created_at: '',
    latest_run: {
      id: 'r1', status: status as any, winner_result_id: null, consensus: null,
      started_at: null, completed_at: null,
      results: [
        { id: 'res1', model_id: 'm1', model_name: 'A', provider_name: 'P', status: 'completed', response: 'x', error: null, input_tokens: 1, output_tokens: 1, latency_ms: 1, cost: '0', judge: withJudge ? { judge_model_id: 'j', rubric_version: 'v1', accuracy: 80, completeness: 80, structure: 80, creativity: 80, reasoning: 80, overall: 80, rationale: '', self_judged: false } : null },
      ],
    },
  }
}

describe('comparison store getters', () => {
  beforeEach(() => setActivePinia(createPinia()))

  it('isRunning is true until the run reaches a terminal status', () => {
    const store = useComparisonStore()
    store.current = comparison('running')
    expect(store.isRunning).toBe(true)

    store.current = comparison('completed')
    expect(store.isRunning).toBe(false)

    store.current = comparison('partial')
    expect(store.isRunning).toBe(false)
  })

  it('isJudged is true once any result has a judge score', () => {
    const store = useComparisonStore()
    store.current = comparison('completed', false)
    expect(store.isJudged).toBe(false)

    store.current = comparison('completed', true)
    expect(store.isJudged).toBe(true)
  })
})
