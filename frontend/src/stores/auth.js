import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import apiClient from '@/lib/api'

const TOKEN_STORAGE_KEY = 'botc_access_token'
const USER_STORAGE_KEY = 'botc_user'

export const useAuthStore = defineStore('auth', () => {
  const token = ref(null)
  const user = ref(null)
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
    token.value = localStorage.getItem(TOKEN_STORAGE_KEY)
    user.value = null
    localStorage.removeItem(USER_STORAGE_KEY)
    applyToken(token.value)
  }

  function setUser(nextUser) {
    user.value = nextUser

    if (nextUser) {
      localStorage.setItem(USER_STORAGE_KEY, JSON.stringify(nextUser))
      return
    }

    localStorage.removeItem(USER_STORAGE_KEY)
  }

  function patchUser(partialUser) {
    if (!user.value) return
    setUser({ ...user.value, ...partialUser })
  }

  function setSession(nextToken, nextUser) {
    token.value = nextToken

    localStorage.setItem(TOKEN_STORAGE_KEY, nextToken)
    setUser(nextUser)
    applyToken(nextToken)
  }

  function clearSession() {
    token.value = null

    localStorage.removeItem(TOKEN_STORAGE_KEY)
    setUser(null)
    applyToken(null)
  }

  async function login(payload) {
    loading.value = true

    try {
      const { data } = await apiClient.post('/auth/login', payload)
      const authPayload = data?.data ?? {}

      setSession(authPayload.access_token, authPayload.user)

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
