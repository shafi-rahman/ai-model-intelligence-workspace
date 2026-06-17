<script setup lang="ts">
import type { NuxtError } from '#app'

// Global error boundary: catches anything thrown during setup/render/useAsyncData
// (e.g. an API 500 on initial load) instead of showing a blank screen.
const props = defineProps<{ error: NuxtError }>()

const isAuthIssue = computed(() => props.error?.statusCode === 401)
const title = computed(() => {
  if (isAuthIssue.value) return 'Your session expired'
  if (props.error?.statusCode === 404) return 'Page not found'
  return 'Something went wrong'
})
const detail = computed(() =>
  isAuthIssue.value
    ? 'Please sign in again to continue.'
    : (props.error?.message || 'An unexpected error occurred. Please try again.'),
)

function retry() {
  // Clear the error and reload the current route.
  clearError({ redirect: useRoute().fullPath })
}

async function goHome() {
  await clearError({ redirect: isAuthIssue.value ? '/login' : '/' })
}
</script>

<template>
  <div class="flex min-h-screen items-center justify-center bg-slate-50 px-6">
    <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-8 text-center shadow-sm">
      <p class="text-5xl font-bold text-brand-600">{{ error?.statusCode || 500 }}</p>
      <h1 class="mt-4 text-lg font-semibold text-slate-900">{{ title }}</h1>
      <p class="mt-2 text-sm text-slate-500">{{ detail }}</p>
      <div class="mt-6 flex justify-center gap-3">
        <button v-if="!isAuthIssue" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50" @click="retry">
          Try again
        </button>
        <button class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700" @click="goHome">
          {{ isAuthIssue ? 'Sign in' : 'Back to dashboard' }}
        </button>
      </div>
    </div>
  </div>
</template>
