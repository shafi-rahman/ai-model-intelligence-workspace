<script setup lang="ts">
definePageMeta({ middleware: 'auth' })

const auth = useAuthStore()
const store = useOrganizationStore()

const canManage = computed(() => auth.can('manage_team'))
const roles = ['admin', 'manager', 'member', 'viewer']

const form = reactive({ email: '', role: 'member' })
const error = ref('')
const busy = ref(false)

await useAsyncData('members', () => store.loadMembers().then(() => true))

async function add() {
  error.value = ''
  busy.value = true
  try {
    await store.addMember(form.email, form.role)
    form.email = ''
  } catch (e: any) {
    error.value = e?.data?.message || 'Could not add member.'
  } finally {
    busy.value = false
  }
}

async function changeRole(userId: string, role: string) {
  error.value = ''
  try {
    await store.updateRole(userId, role)
  } catch (e: any) {
    error.value = e?.data?.message || 'Could not update role.'
    await store.loadMembers()
  }
}

async function remove(userId: string) {
  error.value = ''
  try {
    await store.removeMember(userId)
  } catch (e: any) {
    error.value = e?.data?.message || 'Could not remove member.'
  }
}
</script>

<template>
  <div class="mx-auto max-w-3xl px-8 py-10">
    <h1 class="text-2xl font-bold text-slate-900">Team</h1>
    <p class="mt-1 text-sm text-slate-500">Members of {{ auth.user?.current_organization?.name }} and their roles.</p>

    <div v-if="error" class="mt-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{{ error }}</div>

    <!-- Add member (managers only) -->
    <form v-if="canManage" class="mt-6 rounded-xl border border-slate-200 bg-white p-6" @submit.prevent="add">
      <h2 class="font-semibold text-slate-800">Add a member</h2>
      <p class="mt-1 text-xs text-slate-400">The person must already have an AMIW account.</p>
      <div class="mt-4 flex gap-3">
        <input v-model="form.email" type="email" required placeholder="email@company.com"
          class="flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm">
        <select v-model="form.role" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
          <option v-for="r in roles" :key="r" :value="r">{{ r }}</option>
        </select>
        <button type="submit" :disabled="busy" class="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-50">
          Add
        </button>
      </div>
    </form>

    <!-- Roster -->
    <ul class="mt-6 space-y-2">
      <li v-for="m in store.members" :key="m.id" class="flex items-center justify-between rounded-xl border border-slate-200 bg-white px-5 py-4">
        <div>
          <p class="font-medium text-slate-800">{{ m.name }} <span v-if="m.id === auth.user?.id" class="text-xs text-slate-400">(you)</span></p>
          <p class="text-xs text-slate-400">{{ m.email }}</p>
        </div>
        <div class="flex items-center gap-3">
          <span v-if="m.is_owner || !canManage" class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-600">{{ m.role }}</span>
          <select v-else :value="m.role" class="rounded-lg border border-slate-300 px-2 py-1 text-xs"
            @change="changeRole(m.id, ($event.target as HTMLSelectElement).value)">
            <option v-for="r in roles" :key="r" :value="r">{{ r }}</option>
          </select>
          <button v-if="canManage && !m.is_owner && m.id !== auth.user?.id"
            class="rounded-lg border border-red-200 px-3 py-1 text-xs font-medium text-red-600 hover:bg-red-50" @click="remove(m.id)">
            Remove
          </button>
        </div>
      </li>
    </ul>
  </div>
</template>
