import * as Sentry from '@sentry/vue'

/**
 * Logs otherwise-unhandled Vue/Nuxt errors and unhandled promise rejections, and
 * forwards them to Sentry (a no-op when Sentry isn't initialized — no DSN). Uses
 * the additive `vue:error` hook rather than overriding config.errorHandler, so it
 * coexists with Sentry's own Vue error capture.
 */
export default defineNuxtPlugin((nuxtApp) => {
  nuxtApp.hook('vue:error', (err, _instance, info) => {
    console.error('[vue:error]', info, err)
  })

  if (import.meta.client) {
    window.addEventListener('unhandledrejection', (event) => {
      console.error('[unhandledrejection]', event.reason)
      Sentry.captureException(event.reason)
    })
  }
})
