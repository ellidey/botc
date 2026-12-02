import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import apiClient from '@/lib/api'

const TOKEN_STORAGE_KEY = 'botc_access_token'
const USER_STORAGE_KEY = 'botc_user'
const EXPIRES_AT_STORAGE_KEY = 'botc_auth_expires_at'
const REMEMBER_STORAGE_KEY = 'botc_auth_remember'
const SESSION_TTL_MS = 60 * 60 * 1000
const REMEMBER_TTL_MS = 30 * 24 * 60 * 60 * 1000

function parseStoredUser(rawUser) {
  if (!rawUser) return null

  try {
    return JSON.parse(rawUser)
  } catch {
    return null
  }
}

function clearPersistedSession() {
  localStorage.removeItem(TOKEN_STORAGE_KEY)
  localStorage.removeItem(USER_STORAGE_KEY)
  localStorage.removeItem(EXPIRES_AT_STORAGE_KEY)
  localStorage.removeItem(REMEMBER_STORAGE_KEY)
  sessionStorage.removeItem(TOKEN_STORAGE_KEY)
  sessionStorage.removeItem(USER_STORAGE_KEY)
}

export const useAuthStore = defineStore('auth', () => {
  const token = ref(null)
  const user = ref(null)
  const loading = ref(false)
  const loggingOut = ref(false)
  const updatingName = ref(false)
  const updatingEmail = ref(false)
  const updatingPassword = ref(false)
  const updatingAvatar = ref(false)
  let expirationTimer = null
  let storageListenerAttached = false
  let activityListenerAttached = false
  let lastActivityRefresh = 0

  const isAuthenticated = computed(() => Boolean(token.value && user.value?.id))

  function applyToken(value) {
    if (value) {
      apiClient.defaults.headers.common.Authorization = `Bearer ${value}`
      return
    }

    delete apiClient.defaults.headers.common.Authorization
  }

  function scheduleExpiration(expiresAt) {
    if (expirationTimer) window.clearTimeout(expirationTimer)
    const remaining = Number(expiresAt) - Date.now()
    if (remaining <= 0) {
      clearSession()
      return
    }
    // Browser timers only accept signed 32-bit delays. Recheck the shared deadline on wake.
    expirationTimer = window.setTimeout(restoreFromLocalStorage, Math.min(remaining, 2_147_483_647))
  }

  function refreshExpirationFromActivity() {
    if (!token.value) return
    const now = Date.now()
    if (!isCurrentSession(token.value) || Number(localStorage.getItem(EXPIRES_AT_STORAGE_KEY)) <= now) {
      restoreFromLocalStorage()
      return
    }
    if (now - lastActivityRefresh < 60_000) return
    lastActivityRefresh = now

    const remember = localStorage.getItem(REMEMBER_STORAGE_KEY) === 'true'
    const expiresAt = now + (remember ? REMEMBER_TTL_MS : SESSION_TTL_MS)
    localStorage.setItem(EXPIRES_AT_STORAGE_KEY, String(expiresAt))
    scheduleExpiration(expiresAt)
    // Keep Sanctum active even when the visible page makes no API requests.
    void syncSession()
  }

  function isCurrentSession(value) {
    return value && value === token.value && value === localStorage.getItem(TOKEN_STORAGE_KEY)
  }

  function restoreFromLocalStorage() {
    const storedToken = localStorage.getItem(TOKEN_STORAGE_KEY)
    const expiresAt = Number(localStorage.getItem(EXPIRES_AT_STORAGE_KEY))

    if (!storedToken || !expiresAt || expiresAt <= Date.now()) {
      if (storedToken && expiresAt && expiresAt <= Date.now()) clearPersistedSession()
      token.value = null
      user.value = null
      applyToken(null)
      if (expirationTimer) window.clearTimeout(expirationTimer)
      expirationTimer = null
      return
    }

    token.value = storedToken
    user.value = parseStoredUser(localStorage.getItem(USER_STORAGE_KEY))
    applyToken(storedToken)
    scheduleExpiration(expiresAt)
  }

  function handleStorageChange(event) {
    if (!event.key || [TOKEN_STORAGE_KEY, USER_STORAGE_KEY, EXPIRES_AT_STORAGE_KEY, REMEMBER_STORAGE_KEY].includes(event.key)) {
      restoreFromLocalStorage()
    }
  }

  function initialize() {
    restoreFromLocalStorage()
    sessionStorage.removeItem(TOKEN_STORAGE_KEY)
    sessionStorage.removeItem(USER_STORAGE_KEY)
    if (!storageListenerAttached) {
      window.addEventListener('storage', handleStorageChange)
      storageListenerAttached = true
    }
    if (!activityListenerAttached) {
      for (const eventName of ['pointerdown', 'keydown', 'touchstart', 'wheel', 'focus']) {
        window.addEventListener(eventName, refreshExpirationFromActivity, { passive: true })
      }
      window.setInterval(() => {
        if (document.visibilityState === 'visible') refreshExpirationFromActivity()
      }, 60_000)
      activityListenerAttached = true
    }
  }

  function setUser(nextUser) {
    user.value = nextUser

    if (nextUser && token.value) localStorage.setItem(USER_STORAGE_KEY, JSON.stringify(nextUser))
    else localStorage.removeItem(USER_STORAGE_KEY)
  }

  function patchUser(partialUser) {
    if (!user.value) return
    setUser({ ...user.value, ...partialUser })
  }

  function setSession(nextToken, nextUser, remember = false) {
    if (!nextToken || !nextUser?.id) throw new Error('Сервер не вернул данные для входа.')
    token.value = nextToken
    lastActivityRefresh = Date.now()
    const expiresAt = Date.now() + (remember ? REMEMBER_TTL_MS : SESSION_TTL_MS)
    localStorage.setItem(EXPIRES_AT_STORAGE_KEY, String(expiresAt))
    localStorage.setItem(REMEMBER_STORAGE_KEY, String(remember))

    localStorage.setItem(TOKEN_STORAGE_KEY, nextToken)

    setUser(nextUser)
    applyToken(nextToken)
    scheduleExpiration(expiresAt)
  }

  function clearSession() {
    token.value = null
    clearPersistedSession()
    setUser(null)
    applyToken(null)
    if (expirationTimer) window.clearTimeout(expirationTimer)
    expirationTimer = null
  }

  async function login(payload) {
    loading.value = true

    try {
      const remember = Boolean(payload?.remember)
      const loginPayload = {
        email: payload?.email,
        password: payload?.password,
        remember,
      }
      const { data } = await apiClient.post('/auth/login', loginPayload)
      const authPayload = data?.data ?? {}

      setSession(authPayload.access_token, authPayload.user, remember)

      return data?.message || 'Вход выполнен успешно.'
    } finally {
      loading.value = false
    }
  }

  async function register(payload) {
    loading.value = true

    try {
      const { data } = await apiClient.post('/auth/register', payload)
      const authPayload = data?.data ?? {}

      setSession(authPayload.access_token, authPayload.user)

      return data?.message || 'Регистрация выполнена успешно.'
    } finally {
      loading.value = false
    }
  }

  async function logout() {
    if (loggingOut.value) {
      return
    }

    loggingOut.value = true
    loading.value = true

    try {
      if (token.value) {
        await apiClient.post('/auth/logout')
      }
    } catch {
      // Backend logout errors should not block local sign out.
    } finally {
      clearSession()
      loading.value = false
      loggingOut.value = false
    }
  }

  async function fetchMe() {
    if (!token.value) return null

    const { data } = await apiClient.get('/auth/me', {
      params: { _t: Date.now() },
      headers: { 'Cache-Control': 'no-cache' },
    })
    const nextUser = data?.data ?? null

    setUser(nextUser)

    return nextUser
  }

  async function syncSession() {
    const tokenBeingChecked = token.value
    if (!tokenBeingChecked) return null

    try {
      const { data } = await apiClient.get('/auth/me', {
        params: { _t: Date.now() },
        headers: { 'Cache-Control': 'no-cache' },
      })
      const nextUser = data?.data ?? null

      // Another tab may have signed in or out while this request was pending.
      if (!isCurrentSession(tokenBeingChecked)) return user.value

      if (!nextUser || !nextUser.id) {
        clearSession()
        return null
      }

      setUser(nextUser)
      return nextUser
    } catch (error) {
      // A stale 401 must not erase a newer session created in this tab or another one.
      if (error.response?.status === 401 && isCurrentSession(tokenBeingChecked)) clearSession()
      return null
    }
  }

  async function updateEmail(email) {
    updatingEmail.value = true

    try {
      const { data } = await apiClient.patch('/auth/email', { email })
      const nextUser = data?.data ?? null

      if (nextUser) {
        setUser(nextUser)
      }

      return data?.message || 'Email обновлен.'
    } finally {
      updatingEmail.value = false
    }
  }

  async function updateName(name) {
    updatingName.value = true

    try {
      const { data } = await apiClient.patch('/auth/name', { name })
      const nextUser = data?.data ?? null

      if (nextUser) {
        setUser(nextUser)
      }

      return data?.message || 'Ник обновлен.'
    } finally {
      updatingName.value = false
    }
  }

  async function updatePassword(payload) {
    updatingPassword.value = true

    try {
      const { data } = await apiClient.patch('/auth/password', payload)
      return data?.message || 'Пароль обновлен.'
    } finally {
      updatingPassword.value = false
    }
  }

  async function updateAvatar(file) {
    updatingAvatar.value = true

    try {
      const formData = new FormData()
      formData.append('avatar', file)

      const { data } = await apiClient.post('/auth/avatar', formData)
      const nextUser = data?.data ?? null

      if (nextUser) {
        setUser(nextUser)
      }

      return data?.message || 'Аватар обновлен.'
    } finally {
      updatingAvatar.value = false
    }
  }

  return {
    token,
    user,
    loading,
    loggingOut,
    updatingName,
    updatingEmail,
    updatingPassword,
    updatingAvatar,
    isAuthenticated,
    initialize,
    login,
    register,
    logout,
    fetchMe,
    syncSession,
    updateName,
    updateEmail,
    updatePassword,
    updateAvatar,
    setUser,
    patchUser,
  }
})
