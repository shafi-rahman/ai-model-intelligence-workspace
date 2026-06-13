<script setup lang="ts">
definePageMeta({ middleware: 'auth' })

const chat = useChatStore()

const creating = ref(false)
const title = ref('')

await useAsyncData('chats-index', () => chat.loadChats().then(() => true))

async function create() {
  creating.value = true
  try {
    const c = await chat.createChat({ title: title.value || undefined })
    await navigateTo(`/chats/${c.id}`) // model is chosen inside the chat
  } finally {
    creating.value = false
  }
}
</script>

<template>
  <div class="mx-auto max-w-3xl px-8 py-10">
    <h1 class="text-2xl font-bold text-slate-900">Chats</h1>

    <form class="mt-6 flex gap-3 rounded-xl border border-slate-200 bg-white p-6" @submit.prevent="create">
      <input v-model="title" placeholder="New chat title (optional)"
        class="flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-brand-500">
      <button type="submit" :disabled="creating"
        class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-50">
        {{ creating ? 'Creating…' : 'New chat' }}
      </button>
    </form>
    <p class="mt-2 text-xs text-slate-400">You'll pick the model inside the chat — and can switch it any time.</p>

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
