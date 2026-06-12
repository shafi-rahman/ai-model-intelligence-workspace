import { defineStore } from 'pinia'
import type { Member } from '~/types'

export const useOrganizationStore = defineStore('organization', () => {
  const api = useApi()
  const members = ref<Member[]>([])

  async function loadMembers() {
    members.value = (await api<{ data: Member[] }>('/organization/members')).data
  }

  async function addMember(email: string, role: string) {
    await api('/organization/members', { method: 'POST', body: { email, role } })
    await loadMembers()
  }

  async function updateRole(userId: string, role: string) {
    await api(`/organization/members/${userId}`, { method: 'PATCH', body: { role } })
    await loadMembers()
  }

  async function removeMember(userId: string) {
    await api(`/organization/members/${userId}`, { method: 'DELETE' })
    await loadMembers()
  }

  return { members, loadMembers, addMember, updateRole, removeMember }
})
