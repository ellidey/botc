<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

const props = defineProps({
  title: {
    type: String,
    default: 'Подключение к сессии',
  },
})

const emit = defineEmits(['close', 'submit'])
const sessionId = ref('')

const canSubmit = computed(() => sessionId.value.trim().length > 0)

function closeModal() {
  emit('close')
}

function submitForm() {
  if (!canSubmit.value) {
    return
  }
  emit('submit', sessionId.value.trim())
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
  <div class="join-modal-backdrop" @click.self="closeModal">
    <section class="join-modal" role="dialog" aria-modal="true" :aria-label="title">
      <header class="join-modal-header">
        <h3>{{ title }}</h3>
        <button type="button" class="join-modal-close" aria-label="Закрыть подключение" @click="closeModal">
          <i class="ri-close-line" aria-hidden="true"></i>
        </button>
      </header>

      <form class="join-modal-body" @submit.prevent="submitForm">
        <label class="join-field">
          <span>Идентификатор сессии</span>
          <input
            v-model="sessionId"
            type="text"
            inputmode="text"
            placeholder="Например: Моя комната 1"
            autocomplete="off"
          />
        </label>

        <p class="join-hint">Введите идентификатор комнаты, который выдал рассказчик.</p>

        <div class="join-actions">
          <button type="button" class="join-action" @click="closeModal">Отмена</button>
          <button type="submit" class="join-action is-primary" :disabled="!canSubmit">Подключиться</button>
        </div>
      </form>
    </section>
  </div>
</template>

<style scoped lang="scss" src="@/assets/scss/components/join-session-modal.scss"></style>







