<script setup lang="ts">
definePageMeta({ middleware: 'auth' })

const store = useReportsStore()

await useAsyncData('reports', async () => {
  await Promise.all([store.loadSummary(), store.loadUsage('provider')])
  return true
})

const money = (n: number) => '$' + Number(n).toFixed(4)
</script>

<template>
  <div class="mx-auto max-w-4xl px-8 py-10">
    <h1 class="text-2xl font-bold text-slate-900">Reports</h1>
    <p class="mt-1 text-sm text-slate-500">Usage and cost across your workspace (your own BYOK spend).</p>

    <!-- Totals -->
    <div class="mt-6 grid grid-cols-3 gap-4">
      <div class="rounded-xl border border-slate-200 bg-white p-6">
        <p class="text-3xl font-bold text-slate-900">{{ store.summary?.totals.requests ?? 0 }}</p>
        <p class="mt-1 text-sm text-slate-500">Requests</p>
      </div>
      <div class="rounded-xl border border-slate-200 bg-white p-6">
        <p class="text-3xl font-bold text-slate-900">{{ (store.summary?.totals.tokens ?? 0).toLocaleString() }}</p>
        <p class="mt-1 text-sm text-slate-500">Tokens</p>
      </div>
      <div class="rounded-xl border border-slate-200 bg-white p-6">
        <p class="text-3xl font-bold text-slate-900">{{ money(store.summary?.totals.cost ?? 0) }}</p>
        <p class="mt-1 text-sm text-slate-500">Cost</p>
      </div>
    </div>

    <!-- By provider / top models -->
    <div class="mt-6 grid gap-4 sm:grid-cols-2">
      <div class="rounded-xl border border-slate-200 bg-white p-5">
        <h2 class="text-sm font-semibold text-slate-800">By provider</h2>
        <table class="mt-2 w-full text-sm">
          <tbody>
            <tr v-for="p in store.summary?.by_provider" :key="p.provider" class="border-t border-slate-100">
              <td class="py-1.5 text-slate-700">{{ p.provider }}</td>
              <td class="py-1.5 text-right text-slate-400">{{ p.requests }} req</td>
              <td class="py-1.5 text-right font-medium text-slate-700">{{ money(p.cost) }}</td>
            </tr>
            <tr v-if="!store.summary?.by_provider.length"><td class="py-3 text-slate-400">No usage yet.</td></tr>
          </tbody>
        </table>
      </div>
      <div class="rounded-xl border border-slate-200 bg-white p-5">
        <h2 class="text-sm font-semibold text-slate-800">Top models</h2>
        <table class="mt-2 w-full text-sm">
          <tbody>
            <tr v-for="m in store.summary?.top_models" :key="m.model" class="border-t border-slate-100">
              <td class="py-1.5 text-slate-700">{{ m.model }}</td>
              <td class="py-1.5 text-right text-slate-400">{{ m.requests }} req</td>
              <td class="py-1.5 text-right font-medium text-slate-700">{{ money(m.cost) }}</td>
            </tr>
            <tr v-if="!store.summary?.top_models.length"><td class="py-3 text-slate-400">No usage yet.</td></tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Usage breakdown -->
    <div class="mt-6 rounded-xl border border-slate-200 bg-white p-5">
      <div class="flex items-center justify-between">
        <h2 class="text-sm font-semibold text-slate-800">Usage breakdown</h2>
        <div class="flex items-center gap-2">
          <select :value="store.groupBy" class="rounded-lg border border-slate-300 px-2 py-1 text-xs"
            @change="store.loadUsage(($event.target as HTMLSelectElement).value as any)">
            <option value="provider">By provider</option>
            <option value="model">By model</option>
            <option value="day">By day</option>
          </select>
          <button class="rounded-lg border border-slate-200 px-3 py-1 text-xs font-medium text-slate-600 hover:bg-slate-50" @click="store.downloadCsv()">
            Export CSV
          </button>
        </div>
      </div>
      <table class="mt-3 w-full text-sm">
        <thead>
          <tr class="text-left text-xs text-slate-400">
            <th class="pb-1 font-medium capitalize">{{ store.groupBy }}</th>
            <th class="pb-1 text-right font-medium">Requests</th>
            <th class="pb-1 text-right font-medium">Tokens</th>
            <th class="pb-1 text-right font-medium">Cost</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(r, i) in store.usage" :key="i" class="border-t border-slate-100">
            <td class="py-1.5 text-slate-700">{{ r.label }}</td>
            <td class="py-1.5 text-right text-slate-500">{{ r.requests }}</td>
            <td class="py-1.5 text-right text-slate-500">{{ r.tokens.toLocaleString() }}</td>
            <td class="py-1.5 text-right font-medium text-slate-700">{{ money(r.cost) }}</td>
          </tr>
          <tr v-if="!store.usage.length"><td class="py-3 text-slate-400">No usage yet.</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</template>
