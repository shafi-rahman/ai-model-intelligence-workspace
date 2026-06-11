import type { $Fetch } from 'nitropack'

/**
 * A $fetch instance pre-configured with the API base URL and the bearer token.
 * On 401 it clears the token; route middleware then redirects to /login.
 */
export function useApi(): $Fetch {
  const config = useRuntimeConfig()
  const token = useCookie<string | null>('amiw_token')

  return $fetch.create({
    baseURL: config.public.apiBase as string,
    onRequest({ options }) {
      const headers = new Headers(options.headers as HeadersInit)
      headers.set('Accept', 'application/json')
      if (token.value) {
        headers.set('Authorization', `Bearer ${token.value}`)
      }
      options.headers = headers
    },
    onResponseError({ response }) {
      if (response.status === 401) {
        token.value = null
      }
    },
  }) as $Fetch
}
