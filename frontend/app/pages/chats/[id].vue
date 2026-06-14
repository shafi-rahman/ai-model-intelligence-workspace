<script setup lang="ts">
import type { Message } from '~/types'

definePageMeta({ middleware: 'auth' })

const route = useRoute()
const chat = useChatStore()
const providers = useProvidersStore()
const chatId = route.params.id as string

const input = ref('')
const useStreaming = ref(true)
const error = ref('')
const scroller = ref<HTMLElement | null>(null)
const { fileInput, pending, fileError, accept, onFiles, removeFile, clear } = useFileAttachments()

await useAsyncData(`chat-${chatId}`, async () => {
  await Promise.all([chat.loadChat(chatId), providers.loadModels()])
  return true
})

const modelId = computed({
  get: () => chat.current?.model_id ?? '',
  set: (id: string) => { if (id) chat.updateModel(chatId, id) },
})
const hasModel = computed(() => !!chat.current?.model_id)

function textOf(m: Message): string {
  return m.content?.map((p) => p.text ?? '').join('') ?? ''
}

async function scrollToBottom() {
  await nextTick()
  if (scroller.value) scroller.value.scrollTop = scroller.value.scrollHeight
}

watch(() => chat.messages.map((m) => textOf(m)).join('|'), scrollToBottom)
onMounted(scrollToBottom)

async function send() {
  const text = input.value.trim()
  const files = [...pending.value]
  if ((!text && !files.length) || chat.sending) return
  input.value = ''
  clear()
  error.value = ''
  try {
    if (useStreaming.value) await chat.streamMessage(chatId, text, files)
    else await chat.sendMessage(chatId, text, files)
  } catch (e: any) {
    error.value = e?.data?.message || 'The provider returned an error.'
  }
}
</script>

<template>
  <div class="flex h-full flex-col">
    <!-- Header -->
    <header class="flex items-center justify-between border-b border-slate-200 bg-white px-6 py-4">
      <div>
        <NuxtLink to="/chats" class="text-xs text-slate-400 hover:underline">← Chats</NuxtLink>
        <h1 class="font-semibold text-slate-900">{{ chat.current?.title || 'Untitled chat' }}</h1>
      </div>
      <div class="flex items-center gap-3">
        <select v-model="modelId"
          class="rounded-lg border border-slate-300 px-2 py-1.5 text-xs focus:border-brand-500 focus:ring-brand-500"
          :class="{ 'border-amber-400': !hasModel }">
          <option value="" disabled>Select a model…</option>
          <option v-for="m in providers.models" :key="m.id" :value="m.id">{{ m.provider?.name }} · {{ m.name }}</option>
        </select>
        <label class="flex items-center gap-2 text-xs text-slate-500">
          <input v-model="useStreaming" type="checkbox" class="rounded"> Stream
        </label>
      </div>
    </header>

    <!-- Messages -->
    <div ref="scroller" class="flex-1 space-y-4 overflow-y-auto px-6 py-6">
      <p v-if="!hasModel" class="mt-10 text-center text-sm text-amber-600">
        Pick a model above to start. You can switch models any time during the chat.
      </p>
      <p v-else-if="!chat.messages.length" class="mt-10 text-center text-sm text-slate-400">
        Send a message to start the conversation.
      </p>
      <div
        v-for="m in chat.messages" :key="m.id"
        class="flex" :class="m.role === 'user' ? 'justify-end' : 'justify-start'"
      >
        <div
          class="max-w-2xl whitespace-pre-wrap rounded-2xl px-4 py-3 text-sm"
          :class="m.role === 'user' ? 'bg-brand-600 text-white' : 'border border-slate-200 bg-white text-slate-800'"
        >
          <div v-if="m.attachments?.length" class="mb-2 flex flex-wrap gap-1.5">
            <span v-for="(a, ai) in m.attachments" :key="ai"
              class="inline-flex items-center gap-1 rounded-md bg-white/20 px-2 py-0.5 text-[11px]"
              :class="m.role === 'user' ? 'text-white' : 'bg-slate-100 text-slate-600'">
              <span>{{ a.kind === 'image' ? '🖼️' : '📎' }}</span>{{ a.name }}
            </span>
          </div>
          {{ textOf(m) || (m.attachments?.length ? '' : '…') }}
          <div v-if="m.role === 'assistant' && m.output_tokens" class="mt-1 text-[11px] opacity-60">
            {{ m.input_tokens }} in / {{ m.output_tokens }} out · {{ m.latency_ms }}ms
          </div>
        </div>
      </div>
    </div>

    <!-- Composer -->
    <div class="border-t border-slate-200 bg-white px-6 py-4">
      <p v-if="error || fileError" class="mb-2 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{{ error || fileError }}</p>

      <!-- Pending reference files -->
      <div v-if="pending.length" class="mb-2 flex flex-wrap gap-2">
        <span v-for="(a, i) in pending" :key="i"
          class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs text-slate-700">
          <span>{{ a.kind === 'image' ? '🖼️' : '📎' }}</span>
          <span class="max-w-[12rem] truncate">{{ a.name }}</span>
          <button type="button" class="text-slate-400 hover:text-red-500" @click="removeFile(i)">✕</button>
        </span>
      </div>

      <form class="flex items-center gap-3" @submit.prevent="send">
        <input ref="fileInput" type="file" multiple class="hidden" :accept="accept" @change="onFiles">
        <button type="button" :disabled="chat.sending || !hasModel" title="Attach reference files"
          class="shrink-0 rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-600 hover:bg-slate-50 disabled:opacity-50"
          @click="fileInput?.click()">
          📎
        </button>
        <input v-model="input" :placeholder="hasModel ? 'Type a message…' : 'Select a model first…'" :disabled="chat.sending || !hasModel"
          class="flex-1 rounded-lg border border-slate-300 px-4 py-2 text-sm focus:border-brand-500 focus:ring-brand-500">
        <button type="submit" :disabled="chat.sending || (!input.trim() && !pending.length) || !hasModel"
          class="rounded-lg bg-brand-600 px-5 py-2 text-sm font-semibold text-white hover:bg-brand-700 disabled:opacity-50">
          {{ chat.sending ? 'Sending…' : 'Send' }}
        </button>
      </form>
    </div>
  </div>
</template>
