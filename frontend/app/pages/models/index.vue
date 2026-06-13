<script setup lang="ts">
definePageMeta({ middleware: 'auth' })

const auth = useAuthStore()
const store = useProvidersStore()

const canManage = computed(() => auth.can('manage_providers'))
const checked = ref<Set<string>>(new Set())
const q = ref('')
const saving = ref(false)
const flash = ref('')
const testing = ref(false)
const results = ref<Record<string, { state: 'testing' | 'ok' | 'fail'; ms?: number; error?: string }>>({})

await useAsyncData('models-page', async () => {
  await Promise.all([store.loadAllModels(), store.loadSelection()])
  checked.value = new Set(store.selectedIds)
  return true
})

const filtered = computed(() => {
  const term = q.value.trim().toLowerCase()
  const list = term
    ? store.allModels.filter((m) => m.model_key.toLowerCase().includes(term) || (m.provider?.name ?? '').toLowerCase().includes(term))
    : store.allModels
  const groups: Record<string, typeof store.allModels> = {}
  for (const m of list) (groups[m.provider?.name ?? '—'] ??= []).push(m)
  return groups
})

function toggle(id: string) {
  const next = new Set(checked.value)
  next.has(id) ? next.delete(id) : next.add(id)
  checked.value = next
}

function toggleGroup(models: typeof store.allModels) {
  const next = new Set(checked.value)
  const allOn = models.every((m) => next.has(m.id))
  models.forEach((m) => (allOn ? next.delete(m.id) : next.add(m.id)))
  checked.value = next
}

async function save() {
  saving.value = true
  flash.value = ''
  try {
    await store.saveSelection([...checked.value])
    flash.value = `Saved — ${checked.value.size} models will appear in chat & comparisons.`
  } finally {
    saving.value = false
  }
}

/** Ping each checked model with a tiny call; flag the dead ones. */
async function testAll() {
  testing.value = true
  flash.value = ''
  try {
    for (const id of [...checked.value]) {
      results.value = { ...results.value, [id]: { state: 'testing' } }
      try {
        const r = await store.testModel(id)
        results.value = { ...results.value, [id]: r.ok ? { state: 'ok', ms: r.ms } : { state: 'fail', error: r.error } }
      } catch {
        results.value = { ...results.value, [id]: { state: 'fail', error: 'request failed' } }
      }
    }
    const failed = Object.values(results.value).filter((r) => r.state === 'fail').length
    flash.value = failed ? `Done — ${failed} model(s) failed (see ✗ below).` : 'All selected models responded ✓'
  } finally {
    testing.value = false
  }
}
</script>

<template>
  <div class="mx-auto max-w-3xl px-8 py-10">
    <div class="flex items-center justify-between">
      <div>
        <h1 class="text-2xl font-bold text-slate-900">Models</h1>
        <p class="mt-1 text-sm text-slate-500">
          Pick which models appear in chat, comparisons, and benchmarks.
          <span class="font-medium text-slate-700">{{ checked.size }} selected</span> of {{ store.allModels.length }}.
        </p>
      </div>
      <div class="flex gap-2">
        <button :disabled="testing || !checked.size"
          class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50" @click="testAll">
          {{ testing ? 'Testing…' : `Test selected (${checked.size})` }}
        </button>
        <button v-if="canManage" :disabled="saving"
          class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-50" @click="save">
          {{ saving ? 'Saving…' : 'Save selection' }}
        </button>
      </div>
    </div>

    <p v-if="flash" class="mt-4 rounded-lg bg-brand-50 px-3 py-2 text-sm text-brand-700">{{ flash }}</p>
    <p v-if="!canManage" class="mt-4 rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-500">Read-only — only managers can change the selection.</p>

    <input v-model="q" placeholder="Filter models…" class="mt-5 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">

    <p v-if="!store.allModels.length" class="mt-6 text-sm text-slate-400">
      No models yet — add a provider key and sync under <NuxtLink to="/providers" class="text-brand-600 hover:underline">Providers</NuxtLink>.
    </p>

    <div v-for="(models, provider) in filtered" :key="provider" class="mt-6">
      <div class="flex items-center justify-between">
        <h2 class="text-sm font-semibold text-slate-700">{{ provider }} <span class="text-slate-400">({{ models.length }})</span></h2>
        <button v-if="canManage" class="text-xs text-brand-600 hover:underline" @click="toggleGroup(models)">toggle all</button>
      </div>
      <div class="mt-2 grid gap-1.5 sm:grid-cols-2">
        <label v-for="m in models" :key="m.id"
          class="flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-xs"
          :class="checked.has(m.id) ? 'border-brand-300 bg-brand-50/50' : 'border-slate-200'">
          <input type="checkbox" :checked="checked.has(m.id)" :disabled="!canManage" class="rounded" @change="toggle(m.id)">
          <span class="flex-1 truncate text-slate-700">{{ m.model_key }}</span>
          <span v-if="results[m.id]?.state === 'testing'" class="text-slate-400">…</span>
          <span v-else-if="results[m.id]?.state === 'ok'" class="shrink-0 text-green-600" :title="results[m.id].ms + 'ms'">✓ {{ results[m.id].ms }}ms</span>
          <span v-else-if="results[m.id]?.state === 'fail'" class="shrink-0 text-red-600" :title="results[m.id].error">✗</span>
        </label>
      </div>
    </div>
  </div>
</template>
