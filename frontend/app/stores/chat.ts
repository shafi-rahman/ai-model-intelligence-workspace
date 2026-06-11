import { defineStore } from 'pinia'
import type { Chat, Message } from '~/types'

export const useChatStore = defineStore('chat', () => {
  const api = useApi()

  const chats = ref<Chat[]>([])
  const current = ref<Chat | null>(null)
  const messages = ref<Message[]>([])
  const sending = ref(false)

  async function loadChats() {
    chats.value = (await api<{ data: Chat[] }>('/chats')).data
  }

  async function createChat(payload: { title?: string; model_id: string }) {
    const res = await api<{ data: Chat }>('/chats', { method: 'POST', body: payload })
    await loadChats()
    return res.data
  }

  async function loadChat(id: string) {
    current.value = (await api<{ data: Chat }>(`/chats/${id}`)).data
    messages.value = current.value.messages ?? []
  }

  function pushLocalUser(chatId: string, text: string) {
    messages.value.push({
      id: `local-${Date.now()}`,
      chat_id: chatId,
      role: 'user',
      content: [{ type: 'text', text }],
      input_tokens: null,
      output_tokens: null,
      latency_ms: null,
      created_at: new Date().toISOString(),
    })
  }

  /** Non-streaming send — returns once the assistant reply is persisted. */
  async function sendMessage(chatId: string, text: string) {
    sending.value = true
    pushLocalUser(chatId, text)
    try {
      const res = await api<{ data: Message }>(`/chats/${chatId}/messages`, {
        method: 'POST',
        body: { message: text },
      })
      messages.value.push(res.data)
    } finally {
      sending.value = false
    }
  }

  /** Streaming send — assembles the reply from Reverb events (falls back to send). */
  async function streamMessage(chatId: string, text: string) {
    const { $echo } = useNuxtApp() as unknown as { $echo?: any }
    if (!$echo) return sendMessage(chatId, text)

    sending.value = true
    pushLocalUser(chatId, text)

    const assistant = reactive<Message>({
      id: `pending-${Date.now()}`,
      chat_id: chatId,
      role: 'assistant',
      content: [{ type: 'text', text: '' }],
      input_tokens: null,
      output_tokens: null,
      latency_ms: null,
      created_at: new Date().toISOString(),
    })
    messages.value.push(assistant)

    const channel = $echo.private(`chat.${chatId}`)
    channel.listen('.response.chunk', (e: { delta: string }) => {
      assistant.content[0]!.text = (assistant.content[0]!.text ?? '') + e.delta
    })
    channel.listen('.response.completed', (e: { message_id: string; text: string; usage: any }) => {
      assistant.id = e.message_id
      assistant.content[0]!.text = e.text
      assistant.input_tokens = e.usage?.input_tokens ?? null
      assistant.output_tokens = e.usage?.output_tokens ?? null
      $echo.leave(`chat.${chatId}`)
      sending.value = false
    })

    try {
      await api(`/chats/${chatId}/messages/stream`, { method: 'POST', body: { message: text } })
    } catch (e) {
      sending.value = false
      throw e
    }
  }

  return { chats, current, messages, sending, loadChats, createChat, loadChat, sendMessage, streamMessage }
})
