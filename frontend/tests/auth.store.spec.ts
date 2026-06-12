import { describe, it, expect, beforeEach } from 'vitest'
import { setActivePinia, createPinia } from 'pinia'
import { useAuthStore } from '~/stores/auth'
import type { User } from '~/types'

const user = (perms: string[]): User => ({
  id: 'u1', name: 'A', email: 'a@x.test', role: 'admin', permissions: perms, current_organization: null,
})

describe('auth store', () => {
  beforeEach(() => setActivePinia(createPinia()))

  it('can() reflects the user permissions', () => {
    const auth = useAuthStore()
    auth.user = user(['manage_team', 'view_costs'])

    expect(auth.can('manage_team')).toBe(true)
    expect(auth.can('view_costs')).toBe(true)
    expect(auth.can('manage_billing')).toBe(false)
  })

  it('can() is false when there is no user', () => {
    const auth = useAuthStore()
    expect(auth.can('manage_team')).toBe(false)
  })

  it('isAuthenticated tracks the token', () => {
    const auth = useAuthStore()
    expect(auth.isAuthenticated).toBe(false)
    auth.token = 'tok_123'
    expect(auth.isAuthenticated).toBe(true)
  })
})
