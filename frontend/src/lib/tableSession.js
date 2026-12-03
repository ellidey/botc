import apiClient from '@/lib/api'

const reloadKey = 'botc-table-reload'
let active = null
let heartbeat = null
let restoreTable = false

function newSessionId() {
  const bytes = crypto.getRandomValues(new Uint8Array(16))
  bytes[6] = (bytes[6] & 15) | 64
  bytes[8] = (bytes[8] & 63) | 128
  const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('')
  return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-')
}

export async function joinTable(identifier) {
  const url = '/rooms/' + encodeURIComponent(identifier)
  const id = newSessionId()
  const previous = sessionStorage.getItem(reloadKey)
  sessionStorage.removeItem(reloadKey)
  const payload = { table_session: id }
  if (previous && performance.getEntriesByType('navigation')[0]?.type === 'reload') {
    payload.previous_session = previous
  }
  const { data } = await apiClient.post(url + '/join', payload)
  return { user: data.data, session: { id, url: url + '/table-session' } }
}

export function releaseTable(session = active) {
  if (!session) return
  if (session === active) {
    clearInterval(heartbeat)
    active = null
  }
  void fetch(apiClient.getUri({ url: session.url }), {
    method: 'DELETE',
    keepalive: true,
    headers: {
      Authorization: apiClient.defaults.headers.common.Authorization,
      'Content-Type': 'application/json',
      Accept: 'application/json',
    },
    body: JSON.stringify({ table_session: session.id }),
  }).catch(() => {})
}

async function renew() {
  const session = active
  if (!session || session.renewing) return
  session.renewing = true
  try {
    await apiClient.put(session.url, { table_session: session.id })
  } catch (error) {
    if (session === active && error.response?.status === 409) session.onConflict()
  } finally {
    session.renewing = false
  }
}

export function activateTable(session, onConflict) {
  active = { ...session, onConflict }
  heartbeat = setInterval(renew, 20000)
}

document.addEventListener('visibilitychange', () => {
  if (!document.hidden) void renew()
})
window.addEventListener('online', renew)
window.addEventListener('pagehide', event => {
  restoreTable = event.persisted && Boolean(active)
  if (active) {
    sessionStorage.setItem(reloadKey, active.id)
    releaseTable()
  }
})
window.addEventListener('pageshow', event => {
  if (event.persisted && restoreTable) window.location.reload()
})

export function currentTableSessionId() {
  return active?.id ?? null
}
