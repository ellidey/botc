<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

const props = defineProps({
  title: {
    type: String,
    default: 'Создать игру',
  },
  submitting: {
    type: Boolean,
    default: false,
  },
  errorMessage: {
    type: String,
    default: '',
  },
})

const emit = defineEmits(['close', 'submit'])

function generateSessionId() {
  const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'
  let body = ''
  for (let index = 0; index < 6; index += 1) {
    body += chars[Math.floor(Math.random() * chars.length)]
  }
  return `${body}`
}

const sessionId = ref(generateSessionId())
const isPublic = ref(false)

const canSubmit = computed(() => !props.submitting && sessionId.value.trim().length > 0)
const visibilityLabel = computed(() => (isPublic.value ? 'Публичная' : 'Приватная'))
const visibilityHint = computed(() =>
  isPublic.value
    ? 'Комната будет видна в общем списке игр.'
    : 'Вход только по идентификатору сессии.',
)

function closeModal() {
  if (props.submitting) {
    return
  }

  emit('close')
}

function submitForm() {
  if (!canSubmit.value || props.submitting) {
    return
  }

  emit('submit', {
    sessionId: sessionId.value.trim(),
    visibility: isPublic.value ? 'public' : 'private',
  })
}

function regenerateSessionId() {
  if (props.submitting) {
    return
  }

  sessionId.value = generateSessionId()
}

function handleEscape(event) {
  if (event.key === 'Escape' && !props.submitting) {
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
  <div class="create-modal-backdrop" @click.self="closeModal">
    <section class="create-modal" role="dialog" aria-modal="true" :aria-label="title" :aria-busy="submitting">
      <header class="create-modal-header">
        <h3>{{ title }}</h3>
        <button
          type="button"
          class="create-modal-close"
          aria-label="Закрыть создание игры"
          :disabled="submitting"
          @click="closeModal"
        >
          <i class="ri-close-line" aria-hidden="true"></i>
        </button>
      </header>

      <form class="create-modal-body" @submit.prevent="submitForm">
        <label class="create-field">
          <span>Идентификатор сессии</span>
          <div class="session-row">
            <input
              v-model="sessionId"
              type="text"
              inputmode="text"
              placeholder="Например: Моя комната 1"
              autocomplete="off"
              :disabled="submitting"
            />
            <button
              type="button"
              class="regen-button"
              aria-label="Сгенерировать новый идентификатор"
              :disabled="submitting"
              @click="regenerateSessionId"
            >
              <i class="ri-refresh-line" aria-hidden="true"></i>
            </button>
          </div>
        </label>

        <div class="visibility-block">
          <div class="visibility-top">
            <span>Тип игры</span>
            <strong>{{ visibilityLabel }}</strong>
          </div>

          <label class="toggle">
            <input v-model="isPublic" type="checkbox" :disabled="submitting" />
            <span class="toggle-track"><span class="toggle-thumb"></span></span>
            <span class="toggle-text">Публичная игра</span>
          </label>

          <p class="visibility-hint">{{ visibilityHint }}</p>
        </div>

        <div class="create-actions">
          <button type="button" class="create-action" :disabled="submitting" @click="closeModal">Отмена</button>
          <button type="submit" class="create-action is-primary" :disabled="!canSubmit">
            {{ submitting ? 'Создание...' : 'Создать' }}
          </button>
        </div>

        <p v-if="errorMessage" class="create-error" role="alert">
          <i class="ri-error-warning-line" aria-hidden="true"></i>
          <span>{{ errorMessage }}</span>
        </p>
      </form>
    </section>
  </div>
</template>

<style scoped lang="scss" src="@/assets/scss/components/create-game-modal.scss"></style>







