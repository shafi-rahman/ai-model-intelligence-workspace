import { defineVitestConfig } from '@nuxt/test-utils/config'

export default defineVitestConfig({
  test: {
    // Runs tests inside a Nuxt environment so auto-imports + composables work.
    environment: 'nuxt',
    include: ['tests/**/*.spec.ts'],
  },
})
