<script setup>
import { onBeforeUnmount, onMounted } from 'vue'

const props = defineProps({
  cancelLabel: { type: String, default: 'Отмена' },
  error: { type: String, default: '' },
  destructive: { type: Boolean, default: true },
  submitting: {
    type: Boolean,
    default: false,
  },
  title: {
    type: String,
    default: 'Покинуть игру?',
  },
  description: {
    type: String,
    default: 'Вы действительно хотите покинуть комнату? Это действие освободит ваше место за столом.',
  },
  confirmLabel: {
    type: String,
    default: 'Покинуть игру',
  },
  submittingLabel: {
    type: String,
    default: 'Выходим...',
  },
})

const emit = defineEmits(['close', 'confirm'])

function closeModal() {
  if (props.submitting) {
    return
  }

  emit('close')
}

function confirmLeave() {
  if (props.submitting) {
    return
  }

  emit('confirm')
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
  <div class="leave-game-confirm-backdrop" @click.self="closeModal">
    <section class="leave-game-confirm-modal" role="dialog" aria-modal="true" aria-labelledby="leave-game-confirm-title">
      <header class="leave-game-confirm-header">
        <h3 id="leave-game-confirm-title">{{ title }}</h3>
        <button
          type="button"
          class="leave-game-confirm-close"
          aria-label="Закрыть окно подтверждения"
          :disabled="submitting"
          @click="closeModal"
        >
          <i class="ri-close-line" aria-hidden="true"></i>
        </button>
      </header>

      <div class="leave-game-confirm-body">
        <p>{{ description }}</p>
        <p v-if="error" role="alert">{{ error }}</p>
      </div>

      <footer class="leave-game-confirm-actions">
        <button type="button" class="leave-game-confirm-action" :disabled="submitting" @click="closeModal">
          {{ cancelLabel }}
        </button>
        <button
          type="button"
          class="leave-game-confirm-action"
          :class="{ 'is-danger': destructive, 'is-primary': !destructive }"
          :disabled="submitting"
          @click="confirmLeave"
        >
          {{ submitting ? submittingLabel : confirmLabel }}
        </button>
      </footer>
    </section>
  </div>
</template>

<style scoped lang="scss" src="@/assets/scss/components/leave-game-confirm-modal.scss"></style>
