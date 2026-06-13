import { defineStore } from 'pinia'
import type { AiModel, Provider, ProviderKey } from '~/types'

export const useProvidersStore = defineStore('providers', () => {
  const api = useApi()

  const catalog = ref<Provider[]>([])
  const keys = ref<ProviderKey[]>([])
  const models = ref<AiModel[]>([]) // selected models (for pickers)
  const allModels = ref<AiModel[]>([]) // full catalog (for the selection screen)
  const selectedIds = ref<string[]>([])

  async function loadCatalog() {
    catalog.value = (await api<{ data: Provider[] }>('/providers')).data
  }

  async function loadKeys() {
    keys.value = (await api<{ data: ProviderKey[] }>('/provider-keys')).data
  }

  async function loadModels() {
    models.value = (await api<{ data: AiModel[] }>('/models')).data
  }

  async function loadAllModels() {
    allModels.value = (await api<{ data: AiModel[] }>('/models?all=1')).data
  }

  async function loadSelection() {
    selectedIds.value = (await api<{ model_ids: string[] }>('/model-selection')).model_ids
  }

  async function saveSelection(ids: string[]) {
    selectedIds.value = (await api<{ model_ids: string[] }>('/model-selection', { method: 'PUT', body: { model_ids: ids } })).model_ids
    await loadModels()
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
    // Syncs ALL of the provider's models into the catalog; returns how many.
    const res = await api<{ data: AiModel[] }>(`/provider-keys/${keyId}/sync-models`, { method: 'POST' })
    await Promise.all([loadModels(), loadAllModels()])
    return res.data.length
  }

  async function testModel(id: string) {
    return await api<{ ok: boolean; ms?: number; error?: string }>(`/models/${id}/test`, { method: 'POST' })
  }

  return {
    catalog, keys, models, allModels, selectedIds,
    loadCatalog, loadKeys, loadModels, loadAllModels, loadSelection, saveSelection,
    addKey, deleteKey, testKey, syncModels, testModel,
  }
})
