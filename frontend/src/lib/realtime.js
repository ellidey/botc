let echoInstance = null
let connectPromise = null

function normalizeToken(token) {
  const value = String(token || '').trim()
  if (!value) return ''

  return value.startsWith('Bearer ') ? value.slice(7).trim() : value
}

function readRealtimeConfig() {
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

function applyAuthHeader(token) {
  if (!echoInstance) return

  const options = echoInstance.connector?.options
  if (!options) return

  if (!options.auth) {
    options.auth = { headers: {} }
  } else if (!options.auth.headers) {
    options.auth.headers = {}
  }

  options.auth.headers.Authorization = `Bearer ${token}`
}

export function disconnectRealtime() {
  if (echoInstance) {
    echoInstance.disconnect()
  }

  echoInstance = null
  connectPromise = null

  if (typeof window !== 'undefined') {
    delete window.Echo
  }
}

export async function ensureRealtimeConnection(rawToken) {
  if (typeof window === 'undefined') return null

  const token = normalizeToken(rawToken)
  if (!token) {
    disconnectRealtime()
    return null
  }

  const config = readRealtimeConfig()
  if (!config.appKey) {
    return null
  }

  if (echoInstance) {
    applyAuthHeader(token)
    return echoInstance
  }

  if (connectPromise) {
    return connectPromise
  }

  connectPromise = (async () => {
    try {
      const [{ default: Echo }, pusherModule] = await Promise.all([
        import('laravel-echo'),
        import('pusher-js'),
      ])

      const Pusher = pusherModule.default ?? pusherModule
      window.Pusher = Pusher

      const forceTLS = config.scheme === 'https'
      const wsPort = forceTLS ? undefined : config.port
      const wssPort = forceTLS ? config.port : undefined

      echoInstance = new Echo({
        broadcaster: 'reverb',
        key: config.appKey,
        wsHost: config.host,
        wsPort,
        wssPort,
        forceTLS,
        enabledTransports: ['ws', 'wss'],
        authEndpoint: config.authEndpoint,
        auth: {
          headers: {
            Authorization: `Bearer ${token}`,
          },
        },
      })

      window.Echo = echoInstance
      return echoInstance
    } catch {
      disconnectRealtime()
      return null
    } finally {
      connectPromise = null
    }
  })()

  return connectPromise
}
