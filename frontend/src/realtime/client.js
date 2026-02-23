import { readRealtimeConfig } from './config'

let echoInstance = null
let connectPromise = null

function normalizeToken(token) {
  const value = String(token || '').trim()
  if (!value) return ''

  return value.startsWith('Bearer ') ? value.slice(7).trim() : value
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

function canUseEchoClient(value) {
  return Boolean(
    value
      && typeof value.join === 'function'
      && typeof value.leave === 'function',
  )
}

export function getEchoClient() {
  if (canUseEchoClient(echoInstance)) {
    return echoInstance
  }

  if (typeof window === 'undefined') return null
  const maybeEcho = window.Echo
  return canUseEchoClient(maybeEcho) ? maybeEcho : null
}

export function disconnectRealtime() {
  const client = getEchoClient()
  if (client) {
    client.disconnect()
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

  const existingClient = getEchoClient()
  if (existingClient) {
    echoInstance = existingClient
    applyAuthHeader(token)
    return existingClient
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

