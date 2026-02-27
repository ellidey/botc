<script setup>
import { computed, onBeforeUnmount, onMounted } from 'vue'

const props = defineProps({
  title: {
    type: String,
    default: 'Время суток',
  },
  description: {
    type: String,
    default: '',
  },
  actions: {
    type: Array,
    default: () => [],
  },
  submitting: {
    type: Boolean,
    default: false,
  },
  submittingLabel: {
    type: String,
    default: 'Сохраняем...',
  },
})

const emit = defineEmits(['close', 'action'])

const normalizedActions = computed(() =>
  (Array.isArray(props.actions) ? props.actions : [])
    .map((action) => ({
      id: String(action?.id ?? '').trim(),
      label: String(action?.label ?? '').trim(),
      status: String(action?.status ?? '').trim(),
      kind: String(action?.kind ?? '').trim() === 'secondary' ? 'secondary' : 'primary',
    }))
    .filter((action) => action.id && action.label && action.status),
)

function closeModal() {
  if (props.submitting) {
    return
  }

  emit('close')
}

function handleAction(action) {
  if (props.submitting) {
    return
  }

  emit('action', action.status)
}

function handleEscape(event) {
  if (event.key === 'Escape') {
    closeModal()
  }
}

onMounted(() => {
  window.addEventListener('keydown', handleEscape)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleEscape)
})
</script>

<template>
  <div class="time-of-day-modal-backdrop" @click.self="closeModal">
    <section class="time-of-day-modal" role="dialog" aria-modal="true" :aria-label="title">
      <header class="time-of-day-modal-header">
        <h3>{{ title }}</h3>
        <button
          type="button"
          class="time-of-day-modal-close"
          aria-label="Закрыть окно времени суток"
          :disabled="submitting"
          @click="closeModal"
        >
          <i class="ri-close-line" aria-hidden="true"></i>
        </button>
      </header>

      <div class="time-of-day-modal-body">
        <p>{{ description }}</p>
      </div>

      <footer v-if="normalizedActions.length > 0" class="time-of-day-modal-actions">
        <button
          v-for="action in normalizedActions"
          :key="action.id"
          type="button"
          class="time-of-day-modal-action"
          :class="{ 'is-secondary': action.kind === 'secondary' }"
          :disabled="submitting"
          @click="handleAction(action)"
        >
          {{ submitting ? submittingLabel : action.label }}
        </button>
      </footer>
    </section>
  </div>
</template>

<style scoped lang="scss" src="@/assets/scss/components/time-of-day-modal.scss"></style>

