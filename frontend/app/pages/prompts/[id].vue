<script setup lang="ts">
definePageMeta({ middleware: 'auth' })

const route = useRoute()
const store = usePromptsStore()
const id = route.params.id as string

const newBody = ref('')
const saving = ref(false)

await useAsyncData(`prompt-${id}`, () => store.get(id).then(() => true))

const tpl = computed(() => store.current)

async function addVersion() {
  if (!newBody.value.trim()) return
  saving.value = true
  try {
    await store.addVersion(id, newBody.value)
    newBody.value = ''
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="mx-auto max-w-3xl px-8 py-10">
    <NuxtLink to="/prompts" class="text-xs text-slate-400 hover:underline">← Prompt Library</NuxtLink>
    <div class="mt-1 flex items-center justify-between">
      <h1 class="text-2xl font-bold text-slate-900">{{ tpl?.name }}</h1>
      <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-500">{{ tpl?.visibility }}</span>
    </div>
    <p v-if="tpl?.category" class="text-sm text-slate-500">{{ tpl.category }}</p>

    <!-- Current version -->
    <div class="mt-6 rounded-xl border border-brand-200 bg-brand-50/40 p-5">
      <div class="flex items-center justify-between">
        <span class="text-xs font-medium text-brand-700">Current — v{{ tpl?.current_version?.version }}</span>
      </div>
      <pre class="mt-2 whitespace-pre-wrap font-mono text-sm text-slate-700">{{ tpl?.current_version?.body }}</pre>
    </div>

    <!-- Add version -->
    <form class="mt-6 rounded-xl border border-slate-200 bg-white p-5" @submit.prevent="addVersion">
      <h2 class="text-sm font-semibold text-slate-800">New version</h2>
      <textarea v-model="newBody" rows="4" placeholder="Updated prompt body…"
        class="mt-2 w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm" />
      <button type="submit" :disabled="saving || !newBody.trim()"
        class="mt-2 rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-50">
        {{ saving ? 'Saving…' : 'Save as new version' }}
      </button>
    </form>

    <!-- History -->
    <h2 class="mt-8 text-sm font-semibold text-slate-800">Version history</h2>
    <ul class="mt-2 space-y-2">
      <li v-for="v in tpl?.versions" :key="v.id" class="rounded-lg border border-slate-200 bg-white p-4">
        <p class="text-xs font-medium text-slate-500">v{{ v.version }} · {{ new Date(v.created_at).toLocaleString() }}</p>
        <pre class="mt-1 whitespace-pre-wrap font-mono text-xs text-slate-600">{{ v.body }}</pre>
      </li>
    </ul>
  </div>
</template>
