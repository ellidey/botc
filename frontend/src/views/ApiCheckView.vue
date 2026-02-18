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
      <h2>Проверка Доступности Laravel API</h2>
    </div>

    <p class="description">Запрос: <code>GET /api/ping</code></p>

    <button class="action" type="button" @click="apiStatusStore.fetchPing">
      <i class="ri-refresh-line" aria-hidden="true"></i>
      <span>Выполнить Запрос</span>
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

<style scoped lang="scss">
.panel {
  padding: 20px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-m);
  background: var(--color-surface);
  box-shadow: var(--shadow-soft);
}

.panel-head {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-bottom: 10px;

  i {
    font-size: 20px;
    color: var(--color-accent);
  }

  h2 {
    margin: 0;
  }
}

.description {
  margin: 0 0 12px;
  color: var(--color-text-muted);

  code {
    color: var(--color-text);
  }
}

.action {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-s);
  background: var(--color-surface-2);
  color: var(--color-text);
  padding: 9px 12px;
  cursor: pointer;
  font-weight: 600;
  font-size: 13px;
  transition: color 0.2s ease, border-color 0.2s ease;

  &:hover {
    color: var(--color-accent);
    border-color: rgba(106, 167, 255, 0.45);
  }
}

.status {
  margin: 14px 0 0;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 14px;
}

.status-loading {
  color: var(--color-text-muted);
}

.status-error {
  color: var(--color-danger);
}

.spin {
  animation: spin 0.95s linear infinite;
}

.payload {
  margin-top: 14px;
  padding: 12px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-s);
  background: #0e131a;
  color: #d5deea;
  overflow-x: auto;
  line-height: 1.5;
}

@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}
</style>
