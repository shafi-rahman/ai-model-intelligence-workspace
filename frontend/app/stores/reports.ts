import { defineStore } from 'pinia'
import type { ReportSummary, UsageRow } from '~/types'

export const useReportsStore = defineStore('reports', () => {
  const api = useApi()

  const summary = ref<ReportSummary | null>(null)
  const usage = ref<UsageRow[]>([])
  const groupBy = ref<'provider' | 'model' | 'day'>('provider')

  async function loadSummary() {
    summary.value = (await api<{ data: ReportSummary }>('/reports/summary')).data
  }

  async function loadUsage(group: 'provider' | 'model' | 'day' = 'provider') {
    groupBy.value = group
    usage.value = (await api<{ data: UsageRow[] }>(`/reports/usage?group_by=${group}`)).data
  }

  /** Fetch the CSV with auth, then trigger a client-side download. */
  async function downloadCsv() {
    const blob = await api<Blob>(`/reports/usage.csv?group_by=${groupBy.value}`, { responseType: 'blob' })
    const url = URL.createObjectURL(blob as Blob)
    const a = document.createElement('a')
    a.href = url
    a.download = 'usage-report.csv'
    a.click()
    URL.revokeObjectURL(url)
  }

  return { summary, usage, groupBy, loadSummary, loadUsage, downloadCsv }
})
