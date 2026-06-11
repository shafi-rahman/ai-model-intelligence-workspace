import { defineStore } from 'pinia'
import type { Comparison } from '~/types'

const TERMINAL = ['completed', 'partial', 'failed']

export const useComparisonStore = defineStore('comparison', () => {
  const api = useApi()

  const comparisons = ref<Comparison[]>([])
  const current = ref<Comparison | null>(null)

  const run = computed(() => current.value?.latest_run ?? null)
  const isRunning = computed(() => !run.value || !TERMINAL.includes(run.value.status))
  const isJudged = computed(() => (run.value?.results ?? []).some((r) => r.judge))

  async function loadComparisons() {
    comparisons.value = (await api<{ data: Comparison[] }>('/comparisons')).data
  }

  async function createComparison(payload: { prompt: string; title?: string; model_ids: string[] }) {
    const res = await api<{ data: Comparison }>('/comparisons', { method: 'POST', body: payload })
    return res.data
  }

  async function loadComparison(id: string) {
    current.value = (await api<{ data: Comparison }>(`/comparisons/${id}`)).data
  }

  async function judge(id: string, judgeModelId?: string) {
    await api(`/comparisons/${id}/judge`, {
      method: 'POST',
      body: judgeModelId ? { judge_model_id: judgeModelId } : {},
    })
  }

  return { comparisons, current, run, isRunning, isJudged, loadComparisons, createComparison, loadComparison, judge }
})
