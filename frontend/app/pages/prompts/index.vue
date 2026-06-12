<script setup lang="ts">
definePageMeta({ middleware: 'auth' })

const store = usePromptsStore()
const q = ref('')
const category = ref('')
const showForm = ref(false)
const form = reactive({ name: '', category: '', visibility: 'private', body: '' })
const error = ref('')
const saving = ref(false)

await useAsyncData('prompts', () => store.load().then(() => true))

let t: ReturnType<typeof setTimeout> | null = null
watch([q, category], () => {
  if (t) clearTimeout(t)
  t = setTimeout(() => store.load({ q: q.value, category: category.value }), 300)
})

async function create() {
  error.value = ''
  saving.value = true
  try {
    const c = await store.create({ ...form })
    await navigateTo(`/prompts/${c.id}`)
  } catch (e: any) {
    error.value = e?.data?.message || 'Could not create template.'
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="mx-auto max-w-3xl px-8 py-10">
    <div class="flex items-center justify-between">
      <h1 class="text-2xl font-bold text-slate-900">Prompt Library</h1>
      <button class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700" @click="showForm = !showForm">
        {{ showForm ? 'Cancel' : 'New prompt' }}
      </button>
    </div>

    <form v-if="showForm" class="mt-6 rounded-xl border border-slate-200 bg-white p-6" @submit.prevent="create">
      <div v-if="error" class="mb-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{{ error }}</div>
      <div class="grid gap-4 sm:grid-cols-3">
        <input v-model="form.name" required placeholder="Name" class="rounded-lg border border-slate-300 px-3 py-2 text-sm sm:col-span-1">
        <input v-model="form.category" placeholder="Category" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
        <select v-model="form.visibility" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
          <option value="private">Private</option>
          <option value="organization">Organization</option>
        </select>
      </div>
      <textarea v-model="form.body" required rows="4" placeholder="Prompt body (use {{variables}})"
        class="mt-3 w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm" />
      <button type="submit" :disabled="saving" class="mt-3 rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-50">
        {{ saving ? 'Saving…' : 'Create' }}
      </button>
    </form>

    <div class="mt-6 flex gap-3">
      <input v-model="q" placeholder="Search name or body…" class="flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm">
      <input v-model="category" placeholder="Category filter" class="w-48 rounded-lg border border-slate-300 px-3 py-2 text-sm">
    </div>

    <ul class="mt-4 space-y-2">
      <li v-for="p in store.templates" :key="p.id">
        <NuxtLink :to="`/prompts/${p.id}`" class="block rounded-xl border border-slate-200 bg-white px-5 py-4 hover:border-brand-300 hover:shadow-sm">
          <div class="flex items-center justify-between">
            <p class="font-medium text-slate-800">{{ p.name }}</p>
            <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-500">{{ p.visibility }}</span>
          </div>
          <p class="mt-1 truncate text-xs text-slate-400">{{ p.category ? p.category + ' · ' : '' }}{{ p.current_version?.body }}</p>
        </NuxtLink>
      </li>
      <li v-if="!store.templates.length" class="py-8 text-center text-sm text-slate-400">No prompts yet.</li>
    </ul>
  </div>
</template>
