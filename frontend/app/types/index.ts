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
  role: string | null
  permissions: string[]
  current_organization: Organization | null
}

export interface Member {
  id: string
  name: string
  email: string
  role: string
  joined_at: string | null
  is_owner: boolean
}

export interface BillingStatus {
  configured: boolean
  plan: string
  subscription: { plan: string; status: string | null; active: boolean; seats: number; ends_at: string | null } | null
  available_plans: { plan: string; priced: boolean }[]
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

export interface AttachmentMeta {
  name: string
  kind: 'text' | 'image'
  mime?: string | null
}

/** A reference file as sent to the API (carries the file body). */
export interface OutgoingAttachment {
  name: string
  kind: 'text' | 'image'
  mime?: string | null
  text?: string | null
  url?: string | null
}

export interface Message {
  id: string
  chat_id: string
  role: 'system' | 'user' | 'assistant' | 'tool'
  content: MessagePart[]
  attachments?: AttachmentMeta[] | null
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

export interface JudgeScore {
  judge_model_id: string
  rubric_version: string
  accuracy: number
  completeness: number
  structure: number
  creativity: number
  reasoning: number
  overall: number
  rationale: string
  self_judged: boolean
}

export interface ComparisonResult {
  id: string
  model_id: string
  model_name: string | null
  provider_name: string | null
  status: 'pending' | 'streaming' | 'completed' | 'error'
  response: string | null
  error: { code: string; message: string } | null
  input_tokens: number | null
  output_tokens: number | null
  latency_ms: number | null
  cost: string | null
  judge?: JudgeScore | null
}

export interface Consensus {
  combined_answer: string
  shared_insights: string[]
  missing_information: string[]
  judge_model_id: string
}

export interface ComparisonRun {
  id: string
  prompt: string | null
  attachments?: AttachmentMeta[] | null
  status: 'queued' | 'running' | 'partial' | 'completed' | 'failed'
  winner_result_id: string | null
  consensus: Consensus | null
  started_at: string | null
  completed_at: string | null
  results?: ComparisonResult[]
}

export interface Comparison {
  id: string
  title: string | null
  prompt: string
  model_ids: string[]
  created_at: string
  latest_run?: ComparisonRun
  runs?: ComparisonRun[]
}

export interface PromptVersion {
  id: string
  version: number
  body: string
  variables: Record<string, unknown> | null
  created_at: string
}

export interface PromptTemplate {
  id: string
  name: string
  category: string | null
  visibility: 'private' | 'team' | 'organization'
  created_by: string
  created_at: string
  current_version?: PromptVersion | null
  versions?: PromptVersion[]
}

export interface ReportSummary {
  totals: { requests: number; tokens: number; cost: number }
  by_provider: { provider: string; requests: number; tokens: number; cost: number }[]
  top_models: { model: string; requests: number; cost: number }[]
}

export interface UsageRow {
  label: string
  requests: number
  tokens: number
  cost: number
}

export interface BenchmarkResultRow {
  model_id: string
  model_name: string
  provider_name: string
  requests: number
  successes: number
  errors: number
  avg_latency_ms: number
  total_tokens: number
  total_cost: number
}

export interface BenchmarkRun {
  id: string
  status: 'queued' | 'running' | 'completed' | 'failed'
  results: BenchmarkResultRow[] | null
  ran_at: string | null
  created_at: string
}

export interface Benchmark {
  id: string
  name: string
  config: { prompts: string[]; model_ids: string[] }
  created_at: string
  runs?: BenchmarkRun[]
}
