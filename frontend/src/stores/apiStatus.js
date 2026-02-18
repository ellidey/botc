import { defineStore } from 'pinia'
import { ref } from 'vue'
import apiClient from '@/lib/api'

export const useApiStatusStore = defineStore('apiStatus', () => {
  const payload = ref(null)
  const loading = ref(false)
  const error = ref('')

  async function fetchPing() {
    loading.value = true
    error.value = ''

    try {
      const { data } = await apiClient.get('/ping')
      payload.value = data
    } catch (err) {
      payload.value = null
      error.value = err.response?.data?.message || err.message || 'Ошибка запроса'
    } finally {
      loading.value = false
    }
  }

  return {
    payload,
    loading,
    error,
    fetchPing,
  }
})
