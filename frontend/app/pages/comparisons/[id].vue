<script setup lang="ts">
import type { ComparisonResult, ComparisonRun } from '~/types'

definePageMeta({ middleware: 'auth' })

const route = useRoute()
const store = useComparisonStore()
const id = route.params.id as string

const input = ref('')
const judging = ref(false)
const error = ref('')
const { fileInput, pending, fileError, accept, onFiles, removeFile, clear } = useFileAttachments()
let timer: ReturnType<typeof setInterval> | null = null

await useAsyncData(`comparison-${id}`, () => store.loadComparison(id).then(() => true))

const latest = computed(() => store.run)
const completedCount = computed(() => (latest.value?.results ?? []).filter((r) => r.status === 'completed').length)
const canJudge = computed(() => !store.isRunning && completedCount.value >= 2 && !store.isJudged)
const isTie = computed(() => store.isJudged && !latest.value?.winner_result_id)
const busy = computed(() => store.isRunning || judging.value)

function resultFor(turn: ComparisonRun, modelId: string): ComparisonResult | undefined {
  return turn.results?.find((r) => r.model_id === modelId)
}

// Flattened transcript: each turn → its prompt + a cell per model column.
const transcript = computed(() => store.runs.map((turn) => ({
  id: turn.id,
  prompt: turn.prompt,
  attachments: turn.attachments ?? [],
  consensus: turn.consensus,
  winnerId: turn.winner_result_id,
  cells: store.columns.map((col) => ({ col, result: resultFor(turn, col.model_id) ?? null })),
})))

function shouldStop(): boolean {
  if (store.isRunning) return false
  return !judging.value || !!latest.value?.consensus
}

async function poll() {
  await store.loadComparison(id)
  if (latest.value?.consensus) judging.value = false
  if (shouldStop() && timer) { clearInterval(timer); timer = null }
}
function ensurePolling() { if (!timer) timer = setInterval(poll, 1500) }

onMounted(() => {
  if (!shouldStop()) ensurePolling()
  const { $echo } = useNuxtApp() as unknown as { $echo?: any }
  $echo?.private(`comparison.${id}`)
    .listen('.comparison.result', () => store.loadComparison(id))
    .listen('.comparison.completed', () => store.loadComparison(id))
    .listen('.comparison.judged', () => store.loadComparison(id))
})
onUnmounted(() => {
  if (timer) clearInterval(timer)
  const { $echo } = useNuxtApp() as unknown as { $echo?: any }
  $echo?.leave(`comparison.${id}`)
})

async function send() {
  const msg = input.value.trim()
  const files = [...pending.value]
  if ((!msg && !files.length) || busy.value) return
  input.value = ''
  clear()
  error.value = ''
  try {
    await store.sendTurn(id, msg, files)
    await store.loadComparison(id)
    ensurePolling()
  } catch (e: any) {
    error.value = e?.data?.message || 'Could not send.'
  }
}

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
  pending: 'bg-slate-100 text-slate-500', streaming: 'bg-blue-100 text-blue-700',
  completed: 'bg-green-100 text-green-700', error: 'bg-red-100 text-red-700',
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
          <p class="text-xs text-slate-400">{{ store.columns.map((c) => c.model_name).join(' · ') }}</p>
        </div>
        <div class="flex shrink-0 items-center gap-3">
          <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-600">
            {{ latest?.status }}<span v-if="store.isRunning"> · generating…</span>
          </span>
          <span v-if="isTie" class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-medium text-amber-700">Tie</span>
          <button v-if="canJudge" :disabled="judging"
            class="rounded-lg bg-brand-600 px-4 py-1.5 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-50" @click="runJudge">
            {{ judging ? 'Judging…' : 'Judge latest' }}
          </button>
        </div>
      </div>
      <p v-if="error" class="mt-2 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{{ error }}</p>
    </header>

    <!-- Conversation transcript -->
    <div class="flex-1 overflow-auto px-6 py-6">
      <div v-for="(turn, ti) in transcript" :key="turn.id" class="mb-8">
        <!-- user prompt -->
        <div class="mb-3 flex justify-end">
          <div class="max-w-2xl rounded-2xl bg-brand-600 px-4 py-2 text-sm text-white">
            <div v-if="turn.attachments.length" class="mb-1.5 flex flex-wrap justify-end gap-1.5">
              <span v-for="(a, ai) in turn.attachments" :key="ai"
                class="inline-flex items-center gap-1 rounded-md bg-white/20 px-2 py-0.5 text-[11px]">
                <span>{{ a.kind === 'image' ? '🖼️' : '📎' }}</span>{{ a.name }}
              </span>
            </div>
            {{ turn.prompt }}
          </div>
        </div>
        <!-- per-model answers for this turn -->
        <div class="flex gap-4" :style="{ minWidth: `${store.columns.length * 19}rem` }">
          <div
            v-for="cell in turn.cells" :key="cell.col.model_id"
            class="flex w-72 shrink-0 flex-col rounded-xl border bg-white"
            :class="turn.winnerId && cell.result?.id === turn.winnerId ? 'border-brand-500 ring-2 ring-brand-200' : 'border-slate-200'"
          >
            <div class="flex items-center justify-between border-b border-slate-100 px-4 py-2">
              <div class="truncate">
                <p class="truncate text-xs font-semibold text-slate-800">{{ cell.col.model_name }}</p>
                <p v-if="ti === 0" class="truncate text-[11px] text-slate-400">{{ cell.col.provider_name }}</p>
              </div>
              <span v-if="turn.winnerId && cell.result?.id === turn.winnerId" title="Winner">🏆</span>
              <span v-else-if="cell.result" class="rounded-full px-2 py-0.5 text-[10px] font-medium" :class="statusColor[cell.result.status]">
                {{ cell.result.status }}
              </span>
            </div>
            <div class="flex-1 px-4 py-3 text-sm">
              <p v-if="cell.result?.status === 'error'" class="text-red-600">{{ cell.result.error?.message }}</p>
              <p v-else-if="cell.result?.status === 'completed'" class="whitespace-pre-wrap text-slate-700">{{ cell.result.response }}</p>
              <p v-else class="text-slate-400">…</p>
              <div v-if="cell.result?.judge" class="mt-2 border-t border-slate-100 pt-2">
                <div class="flex items-center justify-between"><span class="text-[11px] text-slate-500">Score</span><span class="font-bold text-brand-600">{{ cell.result.judge.overall }}</span></div>
                <div v-for="m in metrics" :key="m" class="mt-1 flex items-center gap-1">
                  <span class="w-16 text-[10px] capitalize text-slate-400">{{ m }}</span>
                  <div class="h-1 flex-1 rounded-full bg-slate-100"><div class="h-1 rounded-full bg-brand-400" :style="{ width: `${cell.result.judge[m]}%` }" /></div>
                </div>
              </div>
              <div v-if="cell.result?.status === 'completed'" class="mt-2 text-[10px] text-slate-400">
                ${{ Number(cell.result.cost ?? 0).toFixed(4) }} · {{ cell.result.latency_ms ?? '—' }}ms · {{ (cell.result.input_tokens ?? 0) + (cell.result.output_tokens ?? 0) }} tok
              </div>
            </div>
          </div>
        </div>
        <!-- consensus for this turn -->
        <div v-if="turn.consensus" class="mt-3 max-w-3xl rounded-xl border border-slate-200 bg-slate-50 p-4">
          <p class="text-xs font-medium text-slate-500">Consensus</p>
          <p class="mt-1 whitespace-pre-wrap text-sm text-slate-700">{{ turn.consensus.combined_answer }}</p>
        </div>
      </div>
    </div>

    <!-- Composer: follow-up turn -->
    <div class="border-t border-slate-200 bg-white px-6 py-4">
      <p v-if="fileError" class="mb-2 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{{ fileError }}</p>

      <!-- Pending reference files -->
      <div v-if="pending.length" class="mb-2 flex flex-wrap gap-2">
        <span v-for="(a, i) in pending" :key="i"
          class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs text-slate-700">
          <span>{{ a.kind === 'image' ? '🖼️' : '📎' }}</span>
          <span class="max-w-[12rem] truncate">{{ a.name }}</span>
          <button type="button" class="text-slate-400 hover:text-red-500" @click="removeFile(i)">✕</button>
        </span>
      </div>

      <form class="flex items-center gap-3" @submit.prevent="send">
        <input ref="fileInput" type="file" multiple class="hidden" :accept="accept" @change="onFiles">
        <button type="button" :disabled="busy" title="Attach reference files"
          class="shrink-0 rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-600 hover:bg-slate-50 disabled:opacity-50"
          @click="fileInput?.click()">
          📎
        </button>
        <input v-model="input" :placeholder="busy ? 'Generating…' : 'Ask all models a follow-up…'" :disabled="busy"
          class="flex-1 rounded-lg border border-slate-300 px-4 py-2 text-sm focus:border-brand-500 focus:ring-brand-500">
        <button type="submit" :disabled="busy || (!input.trim() && !pending.length)"
          class="rounded-lg bg-brand-600 px-5 py-2 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-50">
          Send
        </button>
      </form>
    </div>
  </div>
</template>
