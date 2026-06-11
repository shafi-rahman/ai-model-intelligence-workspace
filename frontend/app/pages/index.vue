<script setup lang="ts">
definePageMeta({ middleware: 'auth' })

const auth = useAuthStore()
const providers = useProvidersStore()
const chat = useChatStore()

const { data: loaded } = await useAsyncData('dashboard', async () => {
  await Promise.all([
    providers.loadKeys().catch(() => {}),
    providers.loadModels().catch(() => {}),
    chat.loadChats().catch(() => {}),
  ])
  return true
})

const stats = computed(() => [
  { label: 'Provider keys', value: providers.keys.length, to: '/providers' },
  { label: 'Models discovered', value: providers.models.length, to: '/providers' },
  { label: 'Chats', value: chat.chats.length, to: '/chats' },
])
</script>

<template>
  <div class="mx-auto max-w-5xl px-8 py-10">
    <h1 class="text-2xl font-bold text-slate-900">
      Welcome back, {{ auth.user?.name }}
    </h1>
    <p class="mt-1 text-sm text-slate-500">{{ auth.user?.current_organization?.name }} · {{ auth.user?.current_organization?.plan }} plan</p>

    <div class="mt-8 grid grid-cols-1 gap-4 sm:grid-cols-3">
      <NuxtLink
        v-for="s in stats" :key="s.label" :to="s.to"
        class="rounded-xl border border-slate-200 bg-white p-6 transition hover:border-brand-300 hover:shadow-sm"
      >
        <p class="text-3xl font-bold text-slate-900">{{ loaded ? s.value : '—' }}</p>
        <p class="mt-1 text-sm text-slate-500">{{ s.label }}</p>
      </NuxtLink>
    </div>

    <div class="mt-8 rounded-xl border border-dashed border-slate-300 bg-white p-6">
      <h2 class="font-semibold text-slate-800">Get started</h2>
      <ol class="mt-3 space-y-2 text-sm text-slate-600">
        <li>1. Add a provider key under <NuxtLink to="/providers" class="text-brand-600 hover:underline">Providers</NuxtLink>.</li>
        <li>2. Sync that provider's models.</li>
        <li>3. Start a <NuxtLink to="/chats" class="text-brand-600 hover:underline">chat</NuxtLink> and pick a model.</li>
      </ol>
    </div>
  </div>
</template>
