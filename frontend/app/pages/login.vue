<script setup lang="ts">
definePageMeta({ layout: 'auth', middleware: 'guest' })

const auth = useAuthStore()
const email = ref('')
const password = ref('')
const error = ref('')
const loading = ref(false)

async function submit() {
  error.value = ''
  loading.value = true
  try {
    await auth.login({ email: email.value, password: password.value })
    await navigateTo('/')
  } catch (e: any) {
    error.value = e?.data?.message || 'Invalid credentials.'
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <form class="space-y-5" @submit.prevent="submit">
    <h2 class="text-lg font-semibold text-slate-900">Sign in</h2>

    <div v-if="error" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{{ error }}</div>

    <div>
      <label class="block text-sm font-medium text-slate-700">Email</label>
      <input v-model="email" type="email" required
        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-brand-500">
    </div>

    <div>
      <label class="block text-sm font-medium text-slate-700">Password</label>
      <input v-model="password" type="password" required
        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-brand-500">
    </div>

    <button type="submit" :disabled="loading"
      class="w-full rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-50">
      {{ loading ? 'Signing in…' : 'Sign in' }}
    </button>

    <p class="text-center text-sm text-slate-500">
      No account?
      <NuxtLink to="/register" class="font-medium text-brand-600 hover:underline">Create one</NuxtLink>
    </p>
  </form>
</template>
