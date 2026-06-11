export interface Organization {
  id: string
  name: string
  slug: string
  plan: string
}

export interface User {
  id: string
  name: string
  email: string
  current_organization: Organization | null
}

export interface Provider {
  id: string
  key: string
  name: string
  base_url: string | null
  capabilities: Record<string, boolean>
  enabled: boolean
}

export interface ProviderKey {
  id: string
  label: string
  last_four: string
  status: 'active' | 'invalid' | 'revoked'
  last_validated_at: string | null
  created_at: string
  provider?: Provider
}

export interface AiModel {
  id: string
  provider_id: string
  model_key: string
  name: string
  context_window: number | null
  input_price: string | null
  output_price: string | null
  supports_vision: boolean
  supports_function_calling: boolean
  provider?: Provider
}

export interface MessagePart {
  type: 'text' | 'image' | 'file'
  text?: string
  url?: string
}

export interface Message {
  id: string
  chat_id: string
  role: 'system' | 'user' | 'assistant' | 'tool'
  content: MessagePart[]
  input_tokens: number | null
  output_tokens: number | null
  latency_ms: number | null
  created_at: string
}

export interface Chat {
  id: string
  title: string | null
  project_id: string | null
  model_id: string | null
  created_at: string
  messages?: Message[]
}
