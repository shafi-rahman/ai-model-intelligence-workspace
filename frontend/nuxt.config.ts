import tailwindcss from '@tailwindcss/vite'

// https://nuxt.com/docs/api/configuration/nuxt-config
export default defineNuxtConfig({
  compatibilityDate: '2025-07-15',
  devtools: { enabled: true },

  // Authenticated SPA — no SSR (simplifies token auth + websocket streaming).
  ssr: false,

  modules: ['@pinia/nuxt'],

  css: ['~/assets/css/main.css'],

  vite: {
    plugins: [tailwindcss()],
  },

  runtimeConfig: {
    public: {
      apiBase: process.env.NUXT_PUBLIC_API_BASE || 'http://localhost:8000/api/v1',
      reverb: {
        key: process.env.NUXT_PUBLIC_REVERB_KEY || 'amiw-key',
        host: process.env.NUXT_PUBLIC_REVERB_HOST || 'localhost',
        port: Number(process.env.NUXT_PUBLIC_REVERB_PORT || 8080),
        scheme: process.env.NUXT_PUBLIC_REVERB_SCHEME || 'http',
      },
      // Error tracking — empty DSN disables Sentry (see plugins/sentry.client.ts).
      sentryDsn: process.env.NUXT_PUBLIC_SENTRY_DSN || '',
      sentryEnv: process.env.NUXT_PUBLIC_SENTRY_ENV || 'production',
    },
  },

  app: {
    head: {
      title: 'AMIW — AI Model Intelligence Workspace',
      meta: [{ name: 'viewport', content: 'width=device-width, initial-scale=1' }],
    },
  },
})
