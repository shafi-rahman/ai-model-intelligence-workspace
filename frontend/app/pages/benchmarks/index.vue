<script setup lang="ts">
definePageMeta({ middleware: 'auth' })

const store = useBenchmarksStore()
const providers = useProvidersStore()

const form = reactive({ name: '', promptsText: '' })
const selected = ref<string[]>([])
const error = ref('')
const creating = ref(false)

await useAsyncData('benchmarks', async () => {
  await Promise.all([store.load(), providers.loadModels()])
  return true
})

function toggle(id: string) {
  const i = selected.value.indexOf(id)
  if (i >= 0) selected.value.splice(i, 1)
  else if (selected.value.length < 10) selected.value.push(id)
}

async function create() {
  error.value = ''
  const prompts = form.promptsText.split('\n').map((s) => s.trim()).filter(Boolean)
  if (!prompts.length || !selected.value.length) {
    error.value = 'Add at least one prompt (one per line) and one model.'
    return
  }
  creating.value = true
  try {
    const b = await store.create({ name: form.name, prompts, model_ids: selected.value })
    await navigateTo(`/benchmarks/${b.id}`)
  } catch (e: any) {
    error.value = e?.data?.message || 'Could not create benchmark.'
  } finally {
    creating.value = false
  }
}
</script>

<template>
  <div class="mx-auto max-w-3xl px-8 py-10">
    <h1 class="text-2xl font-bold text-slate-900">Benchmarks</h1>
    <p class="mt-1 text-sm text-slate-500">Run a set of prompts across models and compare cost, speed, and reliability.</p>

    <form class="mt-6 rounded-xl border border-slate-200 bg-white p-6" @submit.prevent="create">
      <h2 class="font-semibold text-slate-800">New benchmark</h2>
      <div v-if="error" class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-700">{{ error }}</div>
      <input v-model="form.name" required placeholder="Name" class="mt-4 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
      <textarea v-model="form.promptsText" rows="4" placeholder="One prompt per line…"
        class="mt-3 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
      <p class="mt-3 text-xs font-medium text-slate-500">Models ({{ selected.length }}/10)</p>
      <div class="mt-2 flex flex-wrap gap-2">
        <button v-for="m in providers.models" :key="m.id" type="button"
          class="rounded-full border px-3 py-1.5 text-xs font-medium"
          :class="selected.includes(m.id) ? 'border-brand-500 bg-brand-50 text-brand-700' : 'border-slate-200 text-slate-600 hover:bg-slate-50'"
          @click="toggle(m.id)">
          {{ m.provider?.name }} · {{ m.name }}
        </button>
      </div>
      <button type="submit" :disabled="creating" class="mt-5 rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-50">
        {{ creating ? 'Creating…' : 'Create benchmark' }}
      </button>
    </form>

    <ul class="mt-8 space-y-2">
      <li v-for="b in store.benchmarks" :key="b.id">
        <NuxtLink :to="`/benchmarks/${b.id}`" class="block rounded-xl border border-slate-200 bg-white px-5 py-4 hover:border-brand-300 hover:shadow-sm">
          <p class="font-medium text-slate-800">{{ b.name }}</p>
          <p class="text-xs text-slate-400">{{ b.config.prompts.length }} prompts × {{ b.config.model_ids.length }} models</p>
        </NuxtLink>
      </li>
    </ul>
  </div>
</template>
