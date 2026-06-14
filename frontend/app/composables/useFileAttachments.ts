import type { OutgoingAttachment } from '~/types'

const MAX_FILES = 6
const MAX_TEXT_BYTES = 600_000 // ~200k chars after extraction
const MAX_IMAGE_BYTES = 5_000_000

export const ATTACHMENT_ACCEPT
  = 'image/*,text/*,.md,.markdown,.csv,.tsv,.json,.yaml,.yml,.xml,.html,.htm,.css,.js,.ts,.jsx,.tsx,.py,.rb,.go,.rs,.java,.c,.cpp,.h,.sh,.sql,.toml,.ini,.env,.log'

function isTextFile(f: File): boolean {
  if (f.type.startsWith('text/')) return true
  return /\.(txt|md|markdown|csv|tsv|json|ya?ml|xml|html?|css|js|ts|jsx|tsx|py|rb|go|rs|java|c|cpp|h|sh|sql|toml|ini|env|log)$/i.test(f.name)
}

function readAs(file: File, mode: 'text' | 'dataURL'): Promise<string> {
  return new Promise((resolve, reject) => {
    const r = new FileReader()
    r.onload = () => resolve(String(r.result ?? ''))
    r.onerror = () => reject(r.error)
    mode === 'text' ? r.readAsText(file) : r.readAsDataURL(file)
  })
}

/**
 * Shared reference-file picker: reads text files as context and images as vision
 * data-URLs, enforces limits, and exposes a removable pending list. Used by both
 * the chat and comparison composers.
 */
export function useFileAttachments() {
  const fileInput = ref<HTMLInputElement | null>(null)
  const pending = ref<OutgoingAttachment[]>([])
  const fileError = ref('')

  async function onFiles(e: Event) {
    fileError.value = ''
    const files = Array.from((e.target as HTMLInputElement).files ?? [])
    for (const f of files) {
      if (pending.value.length >= MAX_FILES) { fileError.value = `Up to ${MAX_FILES} files per message.`; break }
      try {
        if (f.type.startsWith('image/')) {
          if (f.size > MAX_IMAGE_BYTES) { fileError.value = `${f.name} is too large (max 5MB image).`; continue }
          pending.value.push({ name: f.name, kind: 'image', mime: f.type, url: await readAs(f, 'dataURL') })
        }
        else if (isTextFile(f)) {
          if (f.size > MAX_TEXT_BYTES) { fileError.value = `${f.name} is too large (max ~200k chars).`; continue }
          pending.value.push({ name: f.name, kind: 'text', mime: f.type || 'text/plain', text: await readAs(f, 'text') })
        }
        else {
          fileError.value = `${f.name}: only text files and images are supported.`
        }
      }
      catch {
        fileError.value = `Could not read ${f.name}.`
      }
    }
    if (fileInput.value) fileInput.value.value = '' // allow re-selecting the same file
  }

  function removeFile(i: number) {
    pending.value.splice(i, 1)
  }

  function clear() {
    pending.value = []
  }

  return { fileInput, pending, fileError, accept: ATTACHMENT_ACCEPT, onFiles, removeFile, clear }
}
