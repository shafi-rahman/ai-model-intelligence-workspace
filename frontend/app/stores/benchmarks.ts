import { defineStore } from 'pinia'
import type { Benchmark } from '~/types'

export const useBenchmarksStore = defineStore('benchmarks', () => {
  const api = useApi()

  const benchmarks = ref<Benchmark[]>([])
  const current = ref<Benchmark | null>(null)

  async function load() {
    benchmarks.value = (await api<{ data: Benchmark[] }>('/benchmarks')).data
  }

  async function get(id: string) {
    current.value = (await api<{ data: Benchmark }>(`/benchmarks/${id}`)).data
  }

  async function create(payload: { name: string; prompts: string[]; model_ids: string[] }) {
    return (await api<{ data: Benchmark }>('/benchmarks', { method: 'POST', body: payload })).data
  }

  async function run(id: string) {
    await api(`/benchmarks/${id}/run`, { method: 'POST' })
  }

  return { benchmarks, current, load, get, create, run }
})
