import * as Sentry from '@sentry/vue'

/**
 * Browser error tracking. Inert unless NUXT_PUBLIC_SENTRY_DSN is set, so dev and
 * unconfigured deployments send nothing. @sentry/vue auto-captures Vue render
 * errors via the app instance. PII is scrubbed before send (this is a BYOK app —
 * prompts/responses/keys must never leave the browser).
 */
export default defineNuxtPlugin((nuxtApp) => {
  const cfg = useRuntimeConfig().public
  const dsn = cfg.sentryDsn as string
  if (!dsn) return

  Sentry.init({
    app: nuxtApp.vueApp,
    dsn,
    environment: cfg.sentryEnv as string,
    sendDefaultPii: false,
    tracesSampleRate: 0.1,
    // Drop request bodies / headers that could carry user content or tokens.
    beforeSend(event) {
      if (event.request) {
        delete event.request.data
        delete event.request.cookies
        if (event.request.headers) {
          delete event.request.headers.Authorization
          delete event.request.headers.authorization
        }
      }
      return event
    },
  })
})
