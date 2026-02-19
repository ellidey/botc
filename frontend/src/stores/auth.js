import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import apiClient from '@/lib/api'

const TOKEN_STORAGE_KEY = 'botc_access_token'
const USER_STORAGE_KEY = 'botc_user'

function readStoredUser() {
  const raw = localStorage.getItem(USER_STORAGE_KEY)
  if (!raw) return null

  try {
    return JSON.parse(raw)
  } catch {
    localStorage.removeItem(USER_STORAGE_KEY)
    return null
  }
}

export const useAuthStore = defineStore('auth', () => {
  const token = ref(null)
  const user = ref(null)
  const loading = ref(false)

  const isAuthenticated = computed(() => Boolean(token.value))

  function applyToken(value) {
    if (value) {
      apiClient.defaults.headers.common.Authorization = `Bearer ${value}`
      return
    }

    delete apiClient.defaults.headers.common.Authorization
  }

  function initialize() {
    token.value = localStorage.getItem(TOKEN_STORAGE_KEY)
    user.value = readStoredUser()
    applyToken(token.value)
  }

  function setSession(nextToken, nextUser) {
    token.value = nextToken
    user.value = nextUser

    localStorage.setItem(TOKEN_STORAGE_KEY, nextToken)
    localStorage.setItem(USER_STORAGE_KEY, JSON.stringify(nextUser))
    applyToken(nextToken)
  }

  function clearSession() {
    token.value = null
    user.value = null

    localStorage.removeItem(TOKEN_STORAGE_KEY)
    localStorage.removeItem(USER_STORAGE_KEY)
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
    loading.value = true

    try {
      if (token.value) {
        await apiClient.post('/auth/logout')
      }
    } finally {
      clearSession()
      loading.value = false
    }
  }

  async function fetchMe() {
    if (!token.value) return null

    const { data } = await apiClient.get('/auth/me')
    const nextUser = data?.data ?? null

    user.value = nextUser
    localStorage.setItem(USER_STORAGE_KEY, JSON.stringify(nextUser))

    return nextUser
  }

  return {
    token,
    user,
    loading,
    isAuthenticated,
    initialize,
    login,
    register,
    logout,
    fetchMe,
  }
})
