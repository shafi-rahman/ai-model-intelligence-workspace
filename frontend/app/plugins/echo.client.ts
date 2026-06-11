import Echo from 'laravel-echo'
import Pusher from 'pusher-js'

/**
 * Laravel Echo configured for Reverb. Authorizes private channels via the API's
 * /broadcasting/auth endpoint using the bearer token. Provided as $echo.
 */
export default defineNuxtPlugin(() => {
  const config = useRuntimeConfig().public
  const reverb = config.reverb as { key: string; host: string; port: number; scheme: string }
  const token = useCookie<string | null>('amiw_token')
  const authBase = (config.apiBase as string).replace(/\/api\/v1\/?$/, '')

  ;(window as any).Pusher = Pusher

  const echo = new Echo({
    broadcaster: 'reverb',
    key: reverb.key,
    wsHost: reverb.host,
    wsPort: reverb.port,
    wssPort: reverb.port,
    forceTLS: reverb.scheme === 'https',
    enabledTransports: ['ws', 'wss'],
    authorizer: (channel: { name: string }) => ({
      authorize: (socketId: string, callback: (error: boolean, data: unknown) => void) => {
        $fetch(`${authBase}/broadcasting/auth`, {
          method: 'POST',
          headers: { Authorization: `Bearer ${token.value}`, Accept: 'application/json' },
          body: { socket_id: socketId, channel_name: channel.name },
        })
          .then((res) => callback(false, res))
          .catch((err) => callback(true, err))
      },
    }),
  })

  return { provide: { echo } }
})
