import { defineStore } from 'pinia'
import type { BillingStatus } from '~/types'

export const useBillingStore = defineStore('billing', () => {
  const api = useApi()
  const status = ref<BillingStatus | null>(null)

  async function loadStatus() {
    status.value = await api<BillingStatus>('/billing')
  }

  /** Start Stripe Checkout for a plan and redirect the browser to it. */
  async function checkout(plan: string) {
    const res = await api<{ url: string }>('/billing/checkout', { method: 'POST', body: { plan } })
    if (res.url) window.location.href = res.url
  }

  /** Open the Stripe billing portal. */
  async function portal() {
    const res = await api<{ url: string }>('/billing/portal', { method: 'POST' })
    if (res.url) window.location.href = res.url
  }

  return { status, loadStatus, checkout, portal }
})
