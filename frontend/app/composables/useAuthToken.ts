/**
 * Single source of truth for the auth token cookie. Centralizing the options
 * keeps the flags consistent across every read/write (Nuxt warns otherwise) and
 * hardens them: SameSite=strict + Secure on https. (httpOnly isn't possible from
 * a client-only SPA — a backend-issued cookie would be the stronger long-term fix.)
 */
export function useAuthToken() {
  return useCookie<string | null>('amiw_token', {
    maxAge: 60 * 60 * 24 * 7, // 7 days
    sameSite: 'strict',
    secure: import.meta.client ? window.location.protocol === 'https:' : false,
    path: '/',
  })
}
