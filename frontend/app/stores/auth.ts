import { defineStore } from 'pinia'
import type { User } from '~/types'

interface AuthResponse {
  token: string
  user: User
}

export const useAuthStore = defineStore('auth', () => {
  const token = useCookie<string | null>('amiw_token', { maxAge: 60 * 60 * 24 * 30 })
  const user = ref<User | null>(null)
  const api = useApi()

  const isAuthenticated = computed(() => !!token.value)

  /** Whether the current user has a permission in their active org. */
  function can(permission: string): boolean {
    return user.value?.permissions?.includes(permission) ?? false
  }

  async function register(payload: {
    name: string
    email: string
    password: string
    password_confirmation: string
    organization_name?: string
  }) {
    const res = await api<AuthResponse>('/auth/register', { method: 'POST', body: payload })
    token.value = res.token
    user.value = res.user
  }

  async function login(payload: { email: string; password: string }) {
    const res = await api<AuthResponse>('/auth/login', { method: 'POST', body: payload })
    token.value = res.token
    user.value = res.user
  }

  async function fetchUser() {
    if (!token.value) return
    try {
      const res = await api<{ user: User }>('/auth/me')
      user.value = res.user
    } catch {
      token.value = null
      user.value = null
    }
  }

  async function logout() {
    try {
      await api('/auth/logout', { method: 'POST' })
    } catch {
      // ignore — clear locally regardless
    } finally {
      token.value = null
      user.value = null
      await navigateTo('/login')
    }
  }

  return { token, user, isAuthenticated, can, register, login, fetchUser, logout }
})
