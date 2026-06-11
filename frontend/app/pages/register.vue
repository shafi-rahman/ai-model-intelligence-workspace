<script setup lang="ts">
definePageMeta({ layout: 'auth', middleware: 'guest' })

const auth = useAuthStore()
const form = reactive({ name: '', email: '', password: '', password_confirmation: '', organization_name: '' })
const errors = ref<Record<string, string[]>>({})
const error = ref('')
const loading = ref(false)

async function submit() {
  error.value = ''
  errors.value = {}
  loading.value = true
  try {
    await auth.register(form)
    await navigateTo('/')
  } catch (e: any) {
    errors.value = e?.data?.errors || {}
    error.value = e?.data?.message || 'Registration failed.'
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <form class="space-y-5" @submit.prevent="submit">
    <h2 class="text-lg font-semibold text-slate-900">Create your workspace</h2>

    <div v-if="error" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{{ error }}</div>

    <div>
      <label class="block text-sm font-medium text-slate-700">Name</label>
      <input v-model="form.name" type="text" required
        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-brand-500">
      <p v-if="errors.name" class="mt-1 text-xs text-red-500">{{ errors.name[0] }}</p>
    </div>

    <div>
      <label class="block text-sm font-medium text-slate-700">Email</label>
      <input v-model="form.email" type="email" required
        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-brand-500">
      <p v-if="errors.email" class="mt-1 text-xs text-red-500">{{ errors.email[0] }}</p>
    </div>

    <div>
      <label class="block text-sm font-medium text-slate-700">Workspace name <span class="text-slate-400">(optional)</span></label>
      <input v-model="form.organization_name" type="text"
        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-brand-500">
    </div>

    <div>
      <label class="block text-sm font-medium text-slate-700">Password</label>
      <input v-model="form.password" type="password" required
        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-brand-500">
      <p v-if="errors.password" class="mt-1 text-xs text-red-500">{{ errors.password[0] }}</p>
    </div>

    <div>
      <label class="block text-sm font-medium text-slate-700">Confirm password</label>
      <input v-model="form.password_confirmation" type="password" required
        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-brand-500 focus:ring-brand-500">
    </div>

    <button type="submit" :disabled="loading"
      class="w-full rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-50">
      {{ loading ? 'Creating…' : 'Create workspace' }}
    </button>

    <p class="text-center text-sm text-slate-500">
      Already have an account?
      <NuxtLink to="/login" class="font-medium text-brand-600 hover:underline">Sign in</NuxtLink>
    </p>
  </form>
</template>
