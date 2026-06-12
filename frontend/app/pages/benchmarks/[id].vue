<script setup lang="ts">
definePageMeta({ middleware: 'auth' })

const route = useRoute()
const store = useBenchmarksStore()
const id = route.params.id as string

const running = ref(false)
let timer: ReturnType<typeof setInterval> | null = null

await useAsyncData(`benchmark-${id}`, () => store.get(id).then(() => true))

const latest = computed(() => store.current?.runs?.[0] ?? null)
const inProgress = computed(() => latest.value && ['queued', 'running'].includes(latest.value.status))

function stopPolling() {
  if (timer) { clearInterval(timer); timer = null }
}

async function poll() {
  await store.get(id)
  if (!inProgress.value) { stopPolling(); running.value = false }
}

async function runIt() {
  running.value = true
  await store.run(id)
  await store.get(id)
  if (!timer) timer = setInterval(poll, 1500)
}

onMounted(() => { if (inProgress.value && !timer) timer = setInterval(poll, 1500) })
onUnmounted(stopPolling)

const money = (n: number) => '$' + Number(n).toFixed(4)
</script>

<template>
  <div class="mx-auto max-w-4xl px-8 py-10">
    <NuxtLink to="/benchmarks" class="text-xs text-slate-400 hover:underline">← Benchmarks</NuxtLink>
    <div class="mt-1 flex items-center justify-between">
      <div>
        <h1 class="text-2xl font-bold text-slate-900">{{ store.current?.name }}</h1>
        <p class="text-sm text-slate-500">
          {{ store.current?.config.prompts.length }} prompts × {{ store.current?.config.model_ids.length }} models
        </p>
      </div>
      <button :disabled="running || inProgress" class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-50" @click="runIt">
        {{ running || inProgress ? 'Running…' : 'Run benchmark' }}
      </button>
    </div>

    <div v-if="latest" class="mt-6">
      <p class="text-xs text-slate-400">
        Latest run: <span class="font-medium text-slate-600">{{ latest.status }}</span>
        <span v-if="latest.ran_at"> · {{ new Date(latest.ran_at).toLocaleString() }}</span>
      </p>

      <table v-if="latest.results?.length" class="mt-3 w-full text-sm">
        <thead>
          <tr class="text-left text-xs text-slate-400">
            <th class="pb-1 font-medium">Model</th>
            <th class="pb-1 text-right font-medium">OK / Err</th>
            <th class="pb-1 text-right font-medium">Avg latency</th>
            <th class="pb-1 text-right font-medium">Tokens</th>
            <th class="pb-1 text-right font-medium">Cost</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="r in latest.results" :key="r.model_id" class="border-t border-slate-100">
            <td class="py-2">
              <span class="font-medium text-slate-800">{{ r.model_name }}</span>
              <span class="text-xs text-slate-400"> · {{ r.provider_name }}</span>
            </td>
            <td class="py-2 text-right">
              <span class="text-green-600">{{ r.successes }}</span> /
              <span :class="r.errors ? 'text-red-600' : 'text-slate-400'">{{ r.errors }}</span>
            </td>
            <td class="py-2 text-right text-slate-600">{{ r.avg_latency_ms }}ms</td>
            <td class="py-2 text-right text-slate-600">{{ r.total_tokens.toLocaleString() }}</td>
            <td class="py-2 text-right font-medium text-slate-800">{{ money(r.total_cost) }}</td>
          </tr>
        </tbody>
      </table>
      <p v-else-if="inProgress" class="mt-3 text-sm text-slate-400">Running across models…</p>
    </div>
    <p v-else class="mt-6 text-sm text-slate-400">No runs yet — click “Run benchmark”.</p>
  </div>
</template>
