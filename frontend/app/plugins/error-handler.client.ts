/**
 * Captures otherwise-unhandled Vue/Nuxt errors and unhandled promise rejections
 * so they're logged (and can be forwarded to an error tracker like Sentry) rather
 * than vanishing silently. The error.vue boundary handles fatal render errors;
 * this catches the rest.
 */
export default defineNuxtPlugin((nuxtApp) => {
  nuxtApp.vueApp.config.errorHandler = (err, _instance, info) => {
    console.error('[vue:error]', info, err)
    // TODO(prod): forward to Sentry here once @sentry/nuxt is wired (PRODUCTION.md).
  }

  nuxtApp.hook('vue:error', (err, _instance, info) => {
    console.error('[nuxt vue:error]', info, err)
  })

  if (import.meta.client) {
    window.addEventListener('unhandledrejection', (event) => {
      console.error('[unhandledrejection]', event.reason)
    })
  }
})
