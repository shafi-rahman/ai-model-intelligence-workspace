<script setup lang="ts">
const auth = useAuthStore()

const allNav = [
  { to: '/', label: 'Dashboard', icon: '◧' },
  { to: '/providers', label: 'Providers', icon: '⚿' },
  { to: '/models', label: 'Models', icon: '◍' },
  { to: '/chats', label: 'Chats', icon: '💬' },
  { to: '/comparisons', label: 'Comparisons', icon: '⊞' },
  { to: '/prompts', label: 'Prompt Library', icon: '◳' },
  { to: '/benchmarks', label: 'Benchmarks', icon: '⊟' },
  { to: '/reports', label: 'Reports', icon: '◔' },
  { to: '/team', label: 'Team', icon: '◇' },
  { to: '/billing', label: 'Billing', icon: '◈', permission: 'manage_billing' },
]

// Hide items the user's role can't access.
const nav = computed(() => allNav.filter((i) => !i.permission || auth.can(i.permission)))
</script>

<template>
  <div class="flex h-full">
    <!-- Sidebar -->
    <aside class="flex w-60 flex-col border-r border-slate-200 bg-white">
      <div class="px-6 py-5">
        <NuxtLink to="/" class="text-xl font-bold text-brand-600">AMIW</NuxtLink>
      </div>
      <nav class="flex-1 space-y-1 px-3">
        <NuxtLink
          v-for="item in nav"
          :key="item.to"
          :to="item.to"
          class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium text-slate-600 hover:bg-slate-100"
          active-class="bg-brand-50 text-brand-700"
        >
          <span class="w-5 text-center">{{ item.icon }}</span>
          {{ item.label }}
        </NuxtLink>
      </nav>
      <div class="border-t border-slate-200 p-4">
        <p class="truncate text-sm font-medium text-slate-700">{{ auth.user?.name }}</p>
        <p class="truncate text-xs text-slate-400">{{ auth.user?.current_organization?.name }}</p>
        <button
          class="mt-3 w-full rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-medium text-slate-600 hover:bg-slate-50"
          @click="auth.logout()"
        >
          Sign out
        </button>
      </div>
    </aside>

    <!-- Main -->
    <main class="flex-1 overflow-y-auto">
      <slot />
    </main>
  </div>
</template>
