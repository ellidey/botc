export function readRealtimeConfig() {
  const appKey = String(import.meta.env.VITE_REVERB_APP_KEY || '').trim()
  const host = String(import.meta.env.VITE_REVERB_HOST || window.location.hostname || 'localhost').trim()
  const rawPort = Number(import.meta.env.VITE_REVERB_PORT || 8080)
  const port = Number.isFinite(rawPort) && rawPort > 0 ? rawPort : 8080
  const scheme = String(import.meta.env.VITE_REVERB_SCHEME || 'http').trim().toLowerCase() === 'https'
    ? 'https'
    : 'http'
  const authEndpoint = String(import.meta.env.VITE_REVERB_AUTH_ENDPOINT || '/api/broadcasting/auth').trim()

  return {
    appKey,
    host,
    port,
    scheme,
    authEndpoint,
  }
}

