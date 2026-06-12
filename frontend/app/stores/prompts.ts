import { defineStore } from 'pinia'
import type { PromptTemplate } from '~/types'

export const usePromptsStore = defineStore('prompts', () => {
  const api = useApi()

  const templates = ref<PromptTemplate[]>([])
  const current = ref<PromptTemplate | null>(null)

  async function load(params: { q?: string; category?: string } = {}) {
    const query = new URLSearchParams()
    if (params.q) query.set('q', params.q)
    if (params.category) query.set('category', params.category)
    const qs = query.toString()
    templates.value = (await api<{ data: PromptTemplate[] }>(`/prompt-templates${qs ? `?${qs}` : ''}`)).data
  }

  async function get(id: string) {
    current.value = (await api<{ data: PromptTemplate }>(`/prompt-templates/${id}`)).data
  }

  async function create(payload: { name: string; body: string; category?: string; visibility?: string }) {
    const res = await api<{ data: PromptTemplate }>('/prompt-templates', { method: 'POST', body: payload })
    return res.data
  }

  async function addVersion(id: string, body: string) {
    current.value = (await api<{ data: PromptTemplate }>(`/prompt-templates/${id}/versions`, {
      method: 'POST',
      body: { body },
    })).data
  }

  async function remove(id: string) {
    await api(`/prompt-templates/${id}`, { method: 'DELETE' })
    await load()
  }

  return { templates, current, load, get, create, addVersion, remove }
})
