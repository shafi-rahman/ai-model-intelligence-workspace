import { defineStore } from 'pinia'
import type { Comparison, OutgoingAttachment } from '~/types'

const TERMINAL = ['completed', 'partial', 'failed']

export const useComparisonStore = defineStore('comparison', () => {
  const api = useApi()

  const comparisons = ref<Comparison[]>([])
  const current = ref<Comparison | null>(null)

  const runs = computed(() => current.value?.runs ?? [])
  const run = computed(() => current.value?.latest_run ?? runs.value.at(-1) ?? null)
  const isRunning = computed(() => !run.value || !TERMINAL.includes(run.value.status))
  const isJudged = computed(() => (run.value?.results ?? []).some((r) => r.judge))

  // Stable column order (model identity) taken from the first turn's results.
  const columns = computed(() => (runs.value[0]?.results ?? []).map((r) => ({
    model_id: r.model_id, model_name: r.model_name, provider_name: r.provider_name,
  })))

  async function loadComparisons() {
    comparisons.value = (await api<{ data: Comparison[] }>('/comparisons')).data
  }

  async function createComparison(payload: { prompt: string; title?: string; model_ids: string[]; attachments?: OutgoingAttachment[] }) {
    const res = await api<{ data: Comparison }>('/comparisons', { method: 'POST', body: payload })
    return res.data
  }

  async function loadComparison(id: string) {
    current.value = (await api<{ data: Comparison }>(`/comparisons/${id}`)).data
  }

  async function sendTurn(id: string, message: string, attachments: OutgoingAttachment[] = []) {
    await api(`/comparisons/${id}/messages`, { method: 'POST', body: { message, attachments } })
  }

  async function judge(id: string, judgeModelId?: string) {
    await api(`/comparisons/${id}/judge`, {
      method: 'POST',
      body: judgeModelId ? { judge_model_id: judgeModelId } : {},
    })
  }

  return { comparisons, current, run, runs, columns, isRunning, isJudged, loadComparisons, createComparison, loadComparison, sendTurn, judge }
})
