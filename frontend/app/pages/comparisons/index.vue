<script setup lang="ts">
definePageMeta({ middleware: 'auth' })

const store = useComparisonStore()
const providers = useProvidersStore()

const prompt = ref('')
const title = ref('')
const selected = ref<string[]>([])
const error = ref('')
const creating = ref(false)
const { fileInput, pending, fileError, accept, onFiles, removeFile, clear } = useFileAttachments()

await useAsyncData('comparisons-index', async () => {
  await Promise.all([store.loadComparisons(), providers.loadModels()])
  return true
})

function toggle(id: string) {
  const i = selected.value.indexOf(id)
  if (i >= 0) selected.value.splice(i, 1)
  else if (selected.value.length < 5) selected.value.push(id)
}

async function create() {
  error.value = ''
  if (selected.value.length < 2) {
    error.value = 'Select 2–5 models to compare.'
    return
  }
  creating.value = true
  try {
    const c = await store.createComparison({ prompt: prompt.value, title: title.value || undefined, model_ids: selected.value, attachments: [...pending.value] })
    clear()
    await navigateTo(`/comparisons/${c.id}`)
  } catch (e: any) {
    error.value = e?.data?.message || 'Could not start comparison.'
  } finally {
    creating.value = false
  }
}
</script>

<template>
  <div class="mx-auto max-w-3xl px-8 py-10">
    <h1 class="text-2xl font-bold text-slate-900">Comparisons</h1>
    <p class="mt-1 text-sm text-slate-500">One prompt, many models, side by side — then let the judge rank them.</p>

    <form class="mt-6 rounded-xl border border-slate-200 bg-white p-6" @submit.prevent="create">
      <h2 class="font-semibold text-slate-800">New comparison</h2>
      <div v-if="error" class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-700">{{ error }}</div>

      <input v-model="title" placeholder="Title (optional)"
        class="mt-4 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-brand-500">
      <textarea v-model="prompt" required rows="3" placeholder="Your prompt…"
        class="mt-3 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-brand-500" />

      <!-- Reference files -->
      <div class="mt-3">
        <input ref="fileInput" type="file" multiple class="hidden" :accept="accept" @change="onFiles">
        <button type="button"
          class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-600 hover:bg-slate-50"
          @click="fileInput?.click()">
          📎 Attach reference files
        </button>
        <p v-if="fileError" class="mt-1 text-xs text-red-600">{{ fileError }}</p>
        <div v-if="pending.length" class="mt-2 flex flex-wrap gap-2">
          <span v-for="(a, i) in pending" :key="i"
            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs text-slate-700">
            <span>{{ a.kind === 'image' ? '🖼️' : '📎' }}</span>
            <span class="max-w-[12rem] truncate">{{ a.name }}</span>
            <button type="button" class="text-slate-400 hover:text-red-500" @click="removeFile(i)">✕</button>
          </span>
        </div>
      </div>

      <p class="mt-4 text-xs font-medium text-slate-500">Models ({{ selected.length }}/5)</p>
      <p v-if="!providers.models.length" class="mt-2 text-sm text-slate-400">
        No models yet — sync some under <NuxtLink to="/providers" class="text-brand-600 hover:underline">Providers</NuxtLink>.
      </p>
      <div class="mt-2 flex flex-wrap gap-2">
        <button
          v-for="m in providers.models" :key="m.id" type="button"
          class="rounded-full border px-3 py-1.5 text-xs font-medium"
          :class="selected.includes(m.id)
            ? 'border-brand-500 bg-brand-50 text-brand-700'
            : 'border-slate-200 text-slate-600 hover:bg-slate-50'"
          @click="toggle(m.id)"
        >
          {{ m.provider?.name }} · {{ m.name }}
        </button>
      </div>

      <button type="submit" :disabled="creating"
        class="mt-5 rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-50">
        {{ creating ? 'Starting…' : 'Run comparison' }}
      </button>
    </form>

    <ul class="mt-8 space-y-2">
      <li v-for="c in store.comparisons" :key="c.id">
        <NuxtLink :to="`/comparisons/${c.id}`"
          class="block rounded-xl border border-slate-200 bg-white px-5 py-4 hover:border-brand-300 hover:shadow-sm">
          <p class="font-medium text-slate-800">{{ c.title || c.prompt.slice(0, 60) }}</p>
          <p class="text-xs text-slate-400">{{ c.model_ids.length }} models · {{ new Date(c.created_at).toLocaleString() }}</p>
        </NuxtLink>
      </li>
    </ul>
  </div>
</template>
