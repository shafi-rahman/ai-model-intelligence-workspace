<script setup lang="ts">
definePageMeta({ middleware: 'auth' })

const chat = useChatStore()
const providers = useProvidersStore()

const creating = ref(false)
const title = ref('')
const modelId = ref('')
const error = ref('')

await useAsyncData('chats-index', async () => {
  await Promise.all([chat.loadChats(), providers.loadModels()])
  return true
})

async function create() {
  error.value = ''
  if (!modelId.value) {
    error.value = 'Pick a model first (sync one under Providers if the list is empty).'
    return
  }
  creating.value = true
  try {
    const c = await chat.createChat({ title: title.value || undefined, model_id: modelId.value })
    await navigateTo(`/chats/${c.id}`)
  } finally {
    creating.value = false
  }
}
</script>

<template>
  <div class="mx-auto max-w-3xl px-8 py-10">
    <h1 class="text-2xl font-bold text-slate-900">Chats</h1>

    <form class="mt-6 rounded-xl border border-slate-200 bg-white p-6" @submit.prevent="create">
      <h2 class="font-semibold text-slate-800">New chat</h2>
      <div v-if="error" class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-700">{{ error }}</div>
      <div class="mt-4 grid gap-4 sm:grid-cols-2">
        <input v-model="title" placeholder="Title (optional)"
          class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-brand-500">
        <select v-model="modelId"
          class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-brand-500">
          <option value="" disabled>Select a model</option>
          <option v-for="m in providers.models" :key="m.id" :value="m.id">{{ m.provider?.name }} · {{ m.name }}</option>
        </select>
      </div>
      <button type="submit" :disabled="creating"
        class="mt-4 rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-50">
        {{ creating ? 'Creating…' : 'Start chat' }}
      </button>
    </form>

    <ul class="mt-8 space-y-2">
      <li v-for="c in chat.chats" :key="c.id">
        <NuxtLink :to="`/chats/${c.id}`"
          class="block rounded-xl border border-slate-200 bg-white px-5 py-4 hover:border-brand-300 hover:shadow-sm">
          <p class="font-medium text-slate-800">{{ c.title || 'Untitled chat' }}</p>
          <p class="text-xs text-slate-400">{{ new Date(c.created_at).toLocaleString() }}</p>
        </NuxtLink>
      </li>
    </ul>
  </div>
</template>
