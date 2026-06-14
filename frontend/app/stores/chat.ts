import { defineStore } from 'pinia'
import type { AttachmentMeta, Chat, Message, OutgoingAttachment } from '~/types'

export const useChatStore = defineStore('chat', () => {
  const api = useApi()

  const chats = ref<Chat[]>([])
  const current = ref<Chat | null>(null)
  const messages = ref<Message[]>([])
  const sending = ref(false)

  async function loadChats() {
    chats.value = (await api<{ data: Chat[] }>('/chats')).data
  }

  async function createChat(payload: { title?: string; model_id?: string }) {
    const res = await api<{ data: Chat }>('/chats', { method: 'POST', body: payload })
    await loadChats()
    return res.data
  }

  async function loadChat(id: string) {
    current.value = (await api<{ data: Chat }>(`/chats/${id}`)).data
    messages.value = current.value.messages ?? []
  }

  /** Switch the chat's model mid-conversation. */
  async function updateModel(id: string, modelId: string) {
    await api(`/chats/${id}`, { method: 'PATCH', body: { model_id: modelId } })
    if (current.value) current.value.model_id = modelId
  }

  function pushLocalUser(chatId: string, text: string, attachments: OutgoingAttachment[] = []) {
    messages.value.push({
      id: `local-${Date.now()}`,
      chat_id: chatId,
      role: 'user',
      content: text ? [{ type: 'text', text }] : [],
      attachments: attachments.map((a): AttachmentMeta => ({ name: a.name, kind: a.kind, mime: a.mime })),
      input_tokens: null,
      output_tokens: null,
      latency_ms: null,
      created_at: new Date().toISOString(),
    })
  }

  /** Non-streaming send — returns once the assistant reply is persisted. */
  async function sendMessage(chatId: string, text: string, attachments: OutgoingAttachment[] = []) {
    sending.value = true
    pushLocalUser(chatId, text, attachments)
    try {
      const res = await api<{ data: Message }>(`/chats/${chatId}/messages`, {
        method: 'POST',
        body: { message: text, attachments },
      })
      messages.value.push(res.data)
    } finally {
      sending.value = false
    }
  }

  /**
   * Streaming send: live tokens via Reverb when available, with a polling fallback
   * that loads the finished reply from the server if the websocket is silent. Robust
   * with or without Reverb.
   */
  async function streamMessage(chatId: string, text: string, attachments: OutgoingAttachment[] = []) {
    const { $echo } = useNuxtApp() as unknown as { $echo?: any }

    sending.value = true
    // Assistant messages already shown — used to detect the new reply when polling.
    const knownAssistantIds = new Set(
      messages.value.filter((m) => m.role === 'assistant').map((m) => m.id),
    )
    pushLocalUser(chatId, text, attachments)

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

    let done = false
    let timer: ReturnType<typeof setInterval> | null = null
    const finish = () => {
      if (done) return
      done = true
      if (timer) clearInterval(timer)
      if ($echo) $echo.leave(`chat.${chatId}`)
      sending.value = false
    }

    // Live updates (best-effort).
    if ($echo) {
      const channel = $echo.private(`chat.${chatId}`)
      channel.listen('.response.chunk', (e: { delta: string }) => {
        if (!done) assistant.content[0]!.text = (assistant.content[0]!.text ?? '') + e.delta
      })
      channel.listen('.response.completed', (e: { message_id: string; text: string; usage: any }) => {
        assistant.id = e.message_id
        assistant.content[0]!.text = e.text
        assistant.input_tokens = e.usage?.input_tokens ?? null
        assistant.output_tokens = e.usage?.output_tokens ?? null
        finish()
      })
    }

    // Polling fallback: adopt the finished reply from the server if Reverb is silent.
    let polls = 0
    timer = setInterval(async () => {
      polls++
      try {
        const data = (await api<{ data: Chat }>(`/chats/${chatId}`)).data
        const fresh = (data.messages ?? []).find(
          (m) => m.role === 'assistant' && m.output_tokens != null && !knownAssistantIds.has(m.id),
        )
        if (fresh) {
          messages.value = data.messages ?? [] // replace local optimistic msgs with canonical
          finish()
        }
      } catch {
        // transient — keep polling
      }
      if (polls >= 50) finish() // ~60s safety timeout
    }, 1200)

    try {
      await api(`/chats/${chatId}/messages/stream`, { method: 'POST', body: { message: text, attachments } })
    } catch (e) {
      finish()
      throw e
    }
  }

  return { chats, current, messages, sending, loadChats, createChat, loadChat, updateModel, sendMessage, streamMessage }
})
