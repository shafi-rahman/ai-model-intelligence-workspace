<script setup lang="ts">
definePageMeta({ middleware: 'auth' })

const auth = useAuthStore()
const store = useBillingStore()

const allowed = computed(() => auth.can('manage_billing'))
const error = ref('')
const busy = ref('')

await useAsyncData('billing', async () => {
  if (allowed.value) await store.loadStatus().catch(() => {})
  return true
})

const planLabel: Record<string, string> = { free: 'Free', pro: 'Pro', team: 'Team', enterprise: 'Enterprise' }

async function upgrade(plan: string) {
  error.value = ''
  busy.value = plan
  try {
    await store.checkout(plan)
  } catch (e: any) {
    error.value = e?.data?.message || 'Could not start checkout.'
  } finally {
    busy.value = ''
  }
}

async function manage() {
  error.value = ''
  busy.value = 'portal'
  try {
    await store.portal()
  } catch (e: any) {
    error.value = e?.data?.message || 'Could not open the billing portal.'
  } finally {
    busy.value = ''
  }
}
</script>

<template>
  <div class="mx-auto max-w-2xl px-8 py-10">
    <h1 class="text-2xl font-bold text-slate-900">Billing</h1>

    <p v-if="!allowed" class="mt-6 rounded-xl border border-slate-200 bg-white p-6 text-sm text-slate-500">
      Only the organization owner can manage billing.
    </p>

    <template v-else>
      <div v-if="error" class="mt-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{{ error }}</div>

      <!-- Current plan -->
      <div class="mt-6 rounded-xl border border-slate-200 bg-white p-6">
        <p class="text-sm text-slate-500">Current plan</p>
        <p class="text-2xl font-bold text-slate-900">{{ planLabel[store.status?.plan ?? 'free'] }}</p>
        <p v-if="store.status?.subscription" class="mt-1 text-xs text-slate-400">
          Subscription: {{ store.status.subscription.status }} · {{ store.status.subscription.seats }} seat(s)
        </p>
        <button v-if="store.status?.configured" :disabled="busy === 'portal'"
          class="mt-4 rounded-lg border border-slate-200 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50 disabled:opacity-50" @click="manage">
          Manage subscription
        </button>
      </div>

      <div v-if="store.status && !store.status.configured" class="mt-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-700">
        Billing isn’t configured on this server (no Stripe keys). Plans are shown for reference only.
      </div>

      <!-- Plans -->
      <div class="mt-6 grid gap-4 sm:grid-cols-3">
        <div v-for="p in store.status?.available_plans" :key="p.plan" class="rounded-xl border border-slate-200 bg-white p-5 text-center">
          <p class="font-semibold text-slate-800">{{ planLabel[p.plan] }}</p>
          <button :disabled="!store.status?.configured || !p.priced || busy === p.plan || store.status?.plan === p.plan"
            class="mt-3 w-full rounded-lg bg-brand-600 px-3 py-2 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-50"
            @click="upgrade(p.plan)">
            {{ store.status?.plan === p.plan ? 'Current' : (busy === p.plan ? 'Redirecting…' : 'Upgrade') }}
          </button>
          <p v-if="!p.priced" class="mt-1 text-[11px] text-slate-400">No price configured</p>
        </div>
      </div>
    </template>
  </div>
</template>
