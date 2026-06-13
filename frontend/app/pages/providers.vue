<script setup lang="ts">
definePageMeta({ middleware: 'auth' })

const store = useProvidersStore()

const adding = ref(false)
const form = reactive({ provider_id: '', label: '', key: '' })
const error = ref('')
const busy = ref<string | null>(null)
const flash = ref('')

await useAsyncData('providers-page', async () => {
  await Promise.all([store.loadCatalog(), store.loadKeys(), store.loadModels()])
  return true
})

async function addKey() {
  error.value = ''
  adding.value = true
  try {
    await store.addKey({ ...form })
    form.provider_id = ''
    form.label = ''
    form.key = ''
  } catch (e: any) {
    error.value = e?.data?.message || 'Could not add key.'
  } finally {
    adding.value = false
  }
}

async function test(id: string) {
  busy.value = id
  flash.value = ''
  try {
    const res = await store.testKey(id)
    flash.value = res.message
  } finally {
    busy.value = null
  }
}

async function sync(id: string) {
  busy.value = id
  flash.value = ''
  try {
    const count = await store.syncModels(id)
    flash.value = `Synced ${count} models into the catalog. Choose which appear in chat under Models.`
  } catch (e: any) {
    flash.value = e?.data?.message || 'Sync failed.'
  } finally {
    busy.value = null
  }
}

const statusColor: Record<string, string> = {
  active: 'bg-green-100 text-green-700',
  invalid: 'bg-red-100 text-red-700',
  revoked: 'bg-slate-100 text-slate-500',
}
</script>

<template>
  <div class="mx-auto max-w-4xl px-8 py-10">
    <h1 class="text-2xl font-bold text-slate-900">Providers</h1>
    <p class="mt-1 text-sm text-slate-500">Bring your own API keys. Keys are encrypted at rest and never leave your workspace.</p>

    <div v-if="flash" class="mt-4 rounded-lg bg-brand-50 px-3 py-2 text-sm text-brand-700">{{ flash }}</div>

    <!-- Add key -->
    <form class="mt-6 rounded-xl border border-slate-200 bg-white p-6" @submit.prevent="addKey">
      <h2 class="font-semibold text-slate-800">Add a key</h2>
      <div v-if="error" class="mt-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{{ error }}</div>
      <div class="mt-4 grid gap-4 sm:grid-cols-3">
        <select v-model="form.provider_id" required
          class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-brand-500">
          <option value="" disabled>Provider</option>
          <option v-for="p in store.catalog" :key="p.id" :value="p.id">{{ p.name }}</option>
        </select>
        <input v-model="form.label" placeholder="Label (e.g. Personal)" required
          class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-brand-500">
        <input v-model="form.key" type="password" placeholder="API key" required
          class="rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-brand-500">
      </div>
      <button type="submit" :disabled="adding"
        class="mt-4 rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-50">
        {{ adding ? 'Adding…' : 'Add key' }}
      </button>
    </form>

    <!-- Keys -->
    <div class="mt-8">
      <h2 class="font-semibold text-slate-800">Your keys</h2>
      <p v-if="!store.keys.length" class="mt-2 text-sm text-slate-400">No keys yet.</p>
      <ul class="mt-3 space-y-3">
        <li v-for="k in store.keys" :key="k.id"
          class="flex items-center justify-between rounded-xl border border-slate-200 bg-white px-5 py-4">
          <div>
            <p class="font-medium text-slate-800">
              {{ k.provider?.name }} · {{ k.label }}
              <span class="ml-2 rounded-full px-2 py-0.5 text-xs font-medium" :class="statusColor[k.status]">{{ k.status }}</span>
            </p>
            <p class="text-xs text-slate-400">••••{{ k.last_four }} · added {{ new Date(k.created_at).toLocaleDateString() }}</p>
          </div>
          <div class="flex gap-2">
            <button :disabled="busy === k.id" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-medium text-slate-600 hover:bg-slate-50" @click="test(k.id)">Test</button>
            <button :disabled="busy === k.id" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-medium text-slate-600 hover:bg-slate-50" @click="sync(k.id)">Sync models</button>
            <button :disabled="busy === k.id" class="rounded-lg border border-red-200 px-3 py-1.5 text-xs font-medium text-red-600 hover:bg-red-50" @click="store.deleteKey(k.id)">Delete</button>
          </div>
        </li>
      </ul>
    </div>
  </div>
</template>
