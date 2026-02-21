<script setup>
import { computed, onMounted } from 'vue'
import { useApiStatusStore } from '@/stores/apiStatus'

const apiStatusStore = useApiStatusStore()
const prettyPayload = computed(() => JSON.stringify(apiStatusStore.payload, null, 2))

onMounted(() => {
  apiStatusStore.fetchPing()
})
</script>

<template>
  <section class="panel">
    <div class="panel-head">
      <i class="ri-pulse-line" aria-hidden="true"></i>
      <h2>Проверка доступности Laravel API</h2>
    </div>

    <p class="description">Запрос: <code>GET /api/ping</code></p>

    <button class="action" type="button" @click="apiStatusStore.fetchPing">
      <i class="ri-refresh-line" aria-hidden="true"></i>
      <span>Выполнить запрос</span>
    </button>

    <p v-if="apiStatusStore.loading" class="status status-loading">
      <i class="ri-loader-4-line spin" aria-hidden="true"></i>
      <span>Загрузка...</span>
    </p>
    <p v-else-if="apiStatusStore.error" class="status status-error">
      <i class="ri-error-warning-line" aria-hidden="true"></i>
      <span>{{ apiStatusStore.error }}</span>
    </p>
    <pre v-else-if="apiStatusStore.payload" class="payload">{{ prettyPayload }}</pre>
  </section>
</template>

<style scoped lang="scss" src="@/assets/scss/pages/api-check.scss"></style>






