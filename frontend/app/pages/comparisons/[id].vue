<script setup lang="ts">
definePageMeta({ middleware: 'auth' })

const route = useRoute()
const store = useComparisonStore()
const id = route.params.id as string

const judging = ref(false)
const error = ref('')
let timer: ReturnType<typeof setInterval> | null = null

await useAsyncData(`comparison-${id}`, async () => {
  await store.loadComparison(id)
  return true
})

const run = computed(() => store.current?.latest_run ?? null)
const results = computed(() => run.value?.results ?? [])
const completedCount = computed(() => results.value.filter((r) => r.status === 'completed').length)
const canJudge = computed(() =>
  !store.isRunning.value && completedCount.value >= 2 && !store.isJudged.value)
const isTie = computed(() => store.isJudged.value && !run.value?.winner_result_id)

function shouldStopPolling(): boolean {
  if (store.isRunning.value) return false
  // Stopped generating; keep polling only while a judging pass is in flight.
  return !judging.value || !!run.value?.consensus
}

async function poll() {
  await store.loadComparison(id)
  if (run.value?.consensus) judging.value = false
  if (shouldStopPolling() && timer) {
    clearInterval(timer)
    timer = null
  }
}

function ensurePolling() {
  if (!timer) timer = setInterval(poll, 1500)
}

onMounted(() => {
  if (!shouldStopPolling()) ensurePolling()

  const { $echo } = useNuxtApp() as unknown as { $echo?: any }
  if ($echo) {
    $echo.private(`comparison.${id}`)
      .listen('.comparison.result', () => store.loadComparison(id))
      .listen('.comparison.completed', () => store.loadComparison(id))
      .listen('.comparison.judged', () => store.loadComparison(id))
  }
})

onUnmounted(() => {
  if (timer) clearInterval(timer)
  const { $echo } = useNuxtApp() as unknown as { $echo?: any }
  $echo?.leave(`comparison.${id}`)
})

async function runJudge() {
  error.value = ''
  judging.value = true
  try {
    await store.judge(id)
    ensurePolling()
  } catch (e: any) {
    judging.value = false
    error.value = e?.data?.message || 'Could not start judging.'
  }
}

const statusColor: Record<string, string> = {
  pending: 'bg-slate-100 text-slate-500',
  streaming: 'bg-blue-100 text-blue-700',
  completed: 'bg-green-100 text-green-700',
  error: 'bg-red-100 text-red-700',
}
const metrics = ['accuracy', 'completeness', 'reasoning', 'structure', 'creativity'] as const
</script>

<template>
  <div class="flex h-full flex-col">
    <header class="border-b border-slate-200 bg-white px-6 py-4">
      <NuxtLink to="/comparisons" class="text-xs text-slate-400 hover:underline">← Comparisons</NuxtLink>
      <div class="mt-1 flex items-start justify-between gap-4">
        <div>
          <h1 class="font-semibold text-slate-900">{{ store.current?.title || 'Comparison' }}</h1>
          <p class="mt-0.5 max-w-2xl text-sm text-slate-500">{{ store.current?.prompt }}</p>
        </div>
        <div class="flex shrink-0 items-center gap-3">
          <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-600">
            {{ run?.status }}<span v-if="store.isRunning"> · generating…</span>
          </span>
          <span v-if="isTie" class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-medium text-amber-700">Tie</span>
          <button
            v-if="canJudge" :disabled="judging"
            class="rounded-lg bg-brand-600 px-4 py-1.5 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-50"
            @click="runJudge"
          >
            {{ judging ? 'Judging…' : 'Judge responses' }}
          </button>
          <span v-else-if="judging" class="text-xs text-slate-400">Judging…</span>
        </div>
      </div>
      <p v-if="error" class="mt-2 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{{ error }}</p>
    </header>

    <!-- Grid -->
    <div class="flex-1 overflow-auto p-6">
      <div class="flex gap-4" :style="{ minWidth: `${results.length * 19}rem` }">
        <div
          v-for="r in results" :key="r.id"
          class="flex w-72 shrink-0 flex-col rounded-xl border bg-white"
          :class="run?.winner_result_id === r.id ? 'border-brand-500 ring-2 ring-brand-200' : 'border-slate-200'"
        >
          <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3">
            <div>
              <p class="text-sm font-semibold text-slate-800">{{ r.model_name }}</p>
              <p class="text-xs text-slate-400">{{ r.provider_name }}</p>
            </div>
            <span v-if="run?.winner_result_id === r.id" title="Winner">🏆</span>
            <span class="rounded-full px-2 py-0.5 text-[11px] font-medium" :class="statusColor[r.status]">{{ r.status }}</span>
          </div>

          <div class="flex-1 px-4 py-3">
            <p v-if="r.status === 'error'" class="text-sm text-red-600">{{ r.error?.message }}</p>
            <p v-else-if="r.status === 'completed'" class="whitespace-pre-wrap text-sm text-slate-700">{{ r.response }}</p>
            <p v-else class="text-sm text-slate-400">Waiting…</p>
          </div>

          <!-- Judge score -->
          <div v-if="r.judge" class="border-t border-slate-100 px-4 py-3">
            <div class="flex items-center justify-between">
              <span class="text-xs font-medium text-slate-500">Judge score</span>
              <span class="text-lg font-bold text-brand-600">{{ r.judge.overall }}</span>
            </div>
            <div class="mt-2 space-y-1">
              <div v-for="m in metrics" :key="m" class="flex items-center gap-2">
                <span class="w-20 text-[11px] capitalize text-slate-400">{{ m }}</span>
                <div class="h-1.5 flex-1 rounded-full bg-slate-100">
                  <div class="h-1.5 rounded-full bg-brand-400" :style="{ width: `${r.judge[m]}%` }" />
                </div>
              </div>
            </div>
            <p v-if="r.judge.self_judged" class="mt-2 text-[11px] text-amber-600">⚠ judged by same provider</p>
            <p class="mt-2 text-[11px] italic text-slate-400">{{ r.judge.rationale }}</p>
          </div>

          <!-- Metrics footer -->
          <div class="grid grid-cols-3 gap-1 border-t border-slate-100 px-4 py-2 text-center text-[11px] text-slate-500">
            <div><span class="block font-medium text-slate-700">${{ Number(r.cost ?? 0).toFixed(4) }}</span>cost</div>
            <div><span class="block font-medium text-slate-700">{{ r.latency_ms ?? '—' }}ms</span>latency</div>
            <div><span class="block font-medium text-slate-700">{{ (r.input_tokens ?? 0) + (r.output_tokens ?? 0) }}</span>tokens</div>
          </div>
        </div>
      </div>

      <!-- Consensus -->
      <div v-if="run?.consensus" class="mt-6 max-w-3xl rounded-xl border border-slate-200 bg-white p-6">
        <h2 class="font-semibold text-slate-800">Consensus</h2>
        <p class="mt-2 whitespace-pre-wrap text-sm text-slate-700">{{ run.consensus.combined_answer }}</p>

        <div v-if="run.consensus.shared_insights.length" class="mt-4">
          <p class="text-xs font-medium text-slate-500">Shared insights</p>
          <ul class="mt-1 list-disc pl-5 text-sm text-slate-600">
            <li v-for="(s, i) in run.consensus.shared_insights" :key="i">{{ s }}</li>
          </ul>
        </div>

        <div v-if="run.consensus.missing_information.length" class="mt-4">
          <p class="text-xs font-medium text-slate-500">Missing information</p>
          <ul class="mt-1 list-disc pl-5 text-sm text-slate-600">
            <li v-for="(s, i) in run.consensus.missing_information" :key="i">{{ s }}</li>
          </ul>
        </div>
      </div>
    </div>
  </div>
</template>
