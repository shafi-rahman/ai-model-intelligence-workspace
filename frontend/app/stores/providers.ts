import { defineStore } from 'pinia'
import type { AiModel, Provider, ProviderKey } from '~/types'

export const useProvidersStore = defineStore('providers', () => {
  const api = useApi()

  const catalog = ref<Provider[]>([])
  const keys = ref<ProviderKey[]>([])
  const models = ref<AiModel[]>([])

  async function loadCatalog() {
    catalog.value = (await api<{ data: Provider[] }>('/providers')).data
  }

  async function loadKeys() {
    keys.value = (await api<{ data: ProviderKey[] }>('/provider-keys')).data
  }

  async function loadModels() {
    models.value = (await api<{ data: AiModel[] }>('/models')).data
  }

  async function addKey(payload: { provider_id: string; label: string; key: string }) {
    await api('/provider-keys', { method: 'POST', body: payload })
    await loadKeys()
  }

  async function deleteKey(id: string) {
    await api(`/provider-keys/${id}`, { method: 'DELETE' })
    await loadKeys()
  }

  async function testKey(id: string) {
    const res = await api<{ verified: boolean | null; message: string }>(
      `/provider-keys/${id}/test`,
      { method: 'POST' },
    )
    await loadKeys()
    return res
  }

  async function syncModels(keyId: string) {
    await api(`/provider-keys/${keyId}/sync-models`, { method: 'POST' })
    await loadModels()
  }

  return {
    catalog, keys, models,
    loadCatalog, loadKeys, loadModels, addKey, deleteKey, testKey, syncModels,
  }
})
