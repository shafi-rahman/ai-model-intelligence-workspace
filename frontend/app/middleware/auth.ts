export default defineNuxtRouteMiddleware(() => {
  const token = useCookie<string | null>('amiw_token')
  if (!token.value) {
    return navigateTo('/login')
  }
})
