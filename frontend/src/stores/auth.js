import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import apiClient from '@/lib/api'

const TOKEN_STORAGE_KEY = 'botc_access_token'
const USER_STORAGE_KEY = 'botc_user'
const PERSISTENCE_LOCAL = 'local'
const PERSISTENCE_SESSION = 'session'

function getStorage(mode) {
  return mode === PERSISTENCE_SESSION ? sessionStorage : localStorage
}

function parseStoredUser(rawUser) {
  if (!rawUser) return null

  try {
    return JSON.parse(rawUser)
  } catch {
    return null
  }
}

function readPersistedSession(mode) {
  const storage = getStorage(mode)

  return {
    token: storage.getItem(TOKEN_STORAGE_KEY),
    user: parseStoredUser(storage.getItem(USER_STORAGE_KEY)),
  }
}

function clearPersistedSession() {
  localStorage.removeItem(TOKEN_STORAGE_KEY)
  localStorage.removeItem(USER_STORAGE_KEY)
  sessionStorage.removeItem(TOKEN_STORAGE_KEY)
  sessionStorage.removeItem(USER_STORAGE_KEY)
}

export const useAuthStore = defineStore('auth', () => {
  const token = ref(null)
  const user = ref(null)
  const persistenceMode = ref(PERSISTENCE_LOCAL)
  const loading = ref(false)
  const loggingOut = ref(false)
  const updatingName = ref(false)
  const updatingEmail = ref(false)
  const updatingPassword = ref(false)
  const updatingAvatar = ref(false)

  const isAuthenticated = computed(() => Boolean(token.value && user.value?.id))

  function applyToken(value) {
    if (value) {
      apiClient.defaults.headers.common.Authorization = `Bearer ${value}`
      return
    }

    delete apiClient.defaults.headers.common.Authorization
  }

  function initialize() {
    const localSession = readPersistedSession(PERSISTENCE_LOCAL)
    const sessionSession = readPersistedSession(PERSISTENCE_SESSION)
    const useLocal = Boolean(localSession.token)
    const activeSession = useLocal ? localSession : sessionSession

    persistenceMode.value = useLocal ? PERSISTENCE_LOCAL : PERSISTENCE_SESSION
    token.value = activeSession.token
    user.value = activeSession.user
    applyToken(token.value)
  }

  function setUser(nextUser) {
    user.value = nextUser

    if (!token.value) {
      localStorage.removeItem(USER_STORAGE_KEY)
      sessionStorage.removeItem(USER_STORAGE_KEY)
      return
    }

    const storage = getStorage(persistenceMode.value)
    const staleStorage = getStorage(
      persistenceMode.value === PERSISTENCE_LOCAL ? PERSISTENCE_SESSION : PERSISTENCE_LOCAL,
    )

    if (nextUser) {
      storage.setItem(USER_STORAGE_KEY, JSON.stringify(nextUser))
      staleStorage.removeItem(USER_STORAGE_KEY)
      return
    }

    storage.removeItem(USER_STORAGE_KEY)
    staleStorage.removeItem(USER_STORAGE_KEY)
  }

  function patchUser(partialUser) {
    if (!user.value) return
    setUser({ ...user.value, ...partialUser })
  }

  function setSession(nextToken, nextUser, remember = true) {
    token.value = nextToken
    persistenceMode.value = remember ? PERSISTENCE_LOCAL : PERSISTENCE_SESSION

    clearPersistedSession()
    const storage = getStorage(persistenceMode.value)
    storage.setItem(TOKEN_STORAGE_KEY, nextToken)

    if (nextUser) {
      storage.setItem(USER_STORAGE_KEY, JSON.stringify(nextUser))
    }

    setUser(nextUser)
    applyToken(nextToken)
  }

  function clearSession() {
    token.value = null
    persistenceMode.value = PERSISTENCE_LOCAL

    clearPersistedSession()
    setUser(null)
    applyToken(null)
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

      setSession(authPayload.access_token, authPayload.user, true)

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
    try {
      const { data } = await apiClient.get('/auth/me', {
        params: { _t: Date.now() },
        headers: { 'Cache-Control': 'no-cache' },
      })
      const nextUser = data?.data ?? null

      if (!nextUser || !nextUser.id) {
        clearSession()
        return null
      }

      setUser(nextUser)
      return nextUser
    } catch {
      clearSession()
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
