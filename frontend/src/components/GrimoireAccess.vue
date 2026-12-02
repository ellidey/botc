<script setup>
import { onBeforeUnmount, onMounted, ref, computed } from 'vue'
import AppNotification from '@/components/AppNotification.vue'
import apiClient from '@/lib/api'

const props = defineProps({ identifier: String, storyteller: Boolean, spectator: Boolean })
const emit = defineEmits(['update'])
const state = ref({})
const dismissed = ref([])
const error = ref('')
const busy = ref(false)
let timer
let stopped = false
const notifications = computed(() => (state.value.requests ?? []).filter(item =>
  item.status === 'pending' && !dismissed.value.includes(item.id + ':' + item.updated_at),
))
async function refresh() {
  try {
    const { data } = await apiClient.get('/rooms/' + encodeURIComponent(props.identifier) + '/grimoire-access')
    if (!stopped) {
      state.value = data.data
      emit('update', data.data)
    }
  } catch {
    if (!stopped) emit('update', {})
  } finally {
    if (!stopped) timer = setTimeout(refresh, 1500)
  }
}
async function act(action, item) {
  if (busy.value) return
  busy.value = true
  error.value = ''
  try {
    const { data } = await apiClient.post('/rooms/' + encodeURIComponent(props.identifier) + '/grimoire-access', {
      action, user_id: item?.user_id, request_id: item?.id,
    })
    state.value = data.data
    emit('update', data.data)
  } catch {
    error.value = 'Не удалось обработать запрос. Попробуйте ещё раз.'
  } finally {
    busy.value = false
  }
}
defineExpose({ request: () => act('request'), busy, error })
onMounted(refresh)
onBeforeUnmount(() => {
  stopped = true
  clearTimeout(timer)
})
</script>

<template>
  <template v-if="storyteller">
    <AppNotification
      v-for="item in notifications"
      :key="item.id + ':' + item.updated_at"
      :title="item.name"
      icon="ri-book-open-line"
      message="Запрашивает доступ к гримуару и приватному чату"
      @close="dismissed.push(item.id + ':' + item.updated_at)"
    >
      <template #actions>
        <button :disabled="busy" @click="act('accept', item)">Разрешить</button>
        <button :disabled="busy" @click="act('decline', item)">Отклонить</button>
      </template>
      <p v-if="error" role="alert">{{ error }}</p>
    </AppNotification>
  </template>
</template>
