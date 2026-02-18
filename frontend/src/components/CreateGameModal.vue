<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

const props = defineProps({
  title: {
    type: String,
    default: 'Создать игру',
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

const canSubmit = computed(() => sessionId.value.trim().length > 0)
const visibilityLabel = computed(() => (isPublic.value ? 'Публичная' : 'Приватная'))
const visibilityHint = computed(() =>
  isPublic.value
    ? 'Комната будет видна в общем списке игр.'
    : 'Вход только по идентификатору сессии.',
)

function closeModal() {
  emit('close')
}

function submitForm() {
  if (!canSubmit.value) {
    return
  }

  emit('submit', {
    sessionId: sessionId.value.trim(),
    visibility: isPublic.value ? 'public' : 'private',
  })
}

function regenerateSessionId() {
  sessionId.value = generateSessionId()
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
  <div class="create-modal-backdrop" @click.self="closeModal">
    <section class="create-modal" role="dialog" aria-modal="true" :aria-label="title">
      <header class="create-modal-header">
        <h3>{{ title }}</h3>
        <button type="button" class="create-modal-close" aria-label="Закрыть создание игры" @click="closeModal">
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
              placeholder="Например: TB-4821"
              autocomplete="off"
            />
            <button
              type="button"
              class="regen-button"
              aria-label="Сгенерировать новый идентификатор"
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
            <input v-model="isPublic" type="checkbox" />
            <span class="toggle-track"><span class="toggle-thumb"></span></span>
            <span class="toggle-text">Публичная игра</span>
          </label>

          <p class="visibility-hint">{{ visibilityHint }}</p>
        </div>

        <div class="create-actions">
          <button type="button" class="create-action" @click="closeModal">Отмена</button>
          <button type="submit" class="create-action is-primary" :disabled="!canSubmit">Создать</button>
        </div>
      </form>
    </section>
  </div>
</template>

<style scoped lang="scss">
.create-modal-backdrop {
  position: fixed;
  inset: 0;
  z-index: 220;
  display: grid;
  place-items: center;
  padding: 14px;
  background: rgba(4, 8, 13, 0.68);
}

.create-modal {
  width: min(520px, calc(100vw - 28px));
  border: 1px solid var(--color-border);
  border-radius: var(--radius-m);
  background: rgba(17, 22, 29, 0.98);
  box-shadow: var(--shadow-soft);
  overflow: hidden;
}

.create-modal-header {
  min-height: 50px;
  padding: 8px 10px 8px 12px;
  border-bottom: 1px solid var(--color-border);
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;

  h3 {
    margin: 0;
    font-size: 14px;
    font-weight: 600;
    color: var(--color-text);
  }
}

.create-modal-close {
  width: 32px;
  height: 32px;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: rgba(255, 255, 255, 0.02);
  color: var(--color-text-muted);
  display: inline-flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: color 0.2s ease, border-color 0.2s ease, background-color 0.2s ease;

  &:hover {
    color: var(--color-text);
    border-color: rgba(106, 167, 255, 0.55);
    background: rgba(106, 167, 255, 0.08);
  }
}

.create-modal-body {
  display: grid;
  gap: 12px;
  padding: 12px;
}

.create-field {
  display: grid;
  gap: 6px;

  span {
    font-size: 12px;
    color: var(--color-text-muted);
  }
}

.session-row {
  display: grid;
  grid-template-columns: 1fr auto;
  gap: 8px;

  input {
    height: 38px;
    min-width: 0;
    padding: 0 11px;
    border: 1px solid var(--color-border);
    border-radius: 8px;
    background: rgba(255, 255, 255, 0.02);
    color: var(--color-text);
    font-size: 13px;
    outline: none;
    transition: border-color 0.2s ease, box-shadow 0.2s ease;

    &::placeholder {
      color: rgba(190, 198, 210, 0.52);
    }

    &:focus {
      border-color: rgba(106, 167, 255, 0.6);
      box-shadow: 0 0 0 3px rgba(106, 167, 255, 0.12);
    }
  }
}

.regen-button {
  width: 38px;
  height: 38px;
  border: 1px solid var(--color-border);
  border-radius: 8px;
  background: rgba(255, 255, 255, 0.02);
  color: var(--color-text-muted);
  display: inline-flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: color 0.2s ease, border-color 0.2s ease, background-color 0.2s ease;

  &:hover {
    color: var(--color-accent);
    border-color: rgba(106, 167, 255, 0.56);
    background: rgba(106, 167, 255, 0.12);
  }
}

.visibility-block {
  display: grid;
  gap: 8px;
  padding: 10px;
  border: 1px solid var(--color-border);
  border-radius: 8px;
  background: rgba(255, 255, 255, 0.02);
}

.visibility-top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;

  span {
    font-size: 12px;
    color: var(--color-text-muted);
  }

  strong {
    font-size: 12px;
    color: var(--color-text);
    font-weight: 600;
  }
}

.toggle {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  width: fit-content;
  cursor: pointer;

  input {
    position: absolute;
    opacity: 0;
    width: 1px;
    height: 1px;
    pointer-events: none;
  }
}

.toggle-track {
  width: 40px;
  height: 22px;
  border-radius: 999px;
  border: 1px solid var(--color-border);
  background: rgba(255, 255, 255, 0.05);
  padding: 2px;
  display: flex;
  align-items: center;
  transition: background-color 0.2s ease, border-color 0.2s ease;
}

.toggle-thumb {
  width: 16px;
  height: 16px;
  border-radius: 999px;
  background: rgba(191, 201, 215, 0.9);
  transition: transform 0.2s ease, background-color 0.2s ease;
}

.toggle-text {
  font-size: 12px;
  color: var(--color-text);
}

.toggle input:checked + .toggle-track {
  border-color: rgba(106, 167, 255, 0.62);
  background: rgba(106, 167, 255, 0.2);
}

.toggle input:checked + .toggle-track .toggle-thumb {
  transform: translateX(18px);
  background: rgba(106, 167, 255, 0.98);
}

.visibility-hint {
  margin: 0;
  font-size: 12px;
  color: var(--color-text-muted);
}

.create-actions {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
}

.create-action {
  min-height: 34px;
  padding: 0 12px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-s);
  background: var(--color-surface-2);
  color: var(--color-text);
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
  transition: border-color 0.2s ease, color 0.2s ease, background-color 0.2s ease, opacity 0.2s ease;

  &:hover {
    border-color: rgba(106, 167, 255, 0.56);
    color: var(--color-accent);
    background: rgba(106, 167, 255, 0.12);
  }

  &:disabled {
    opacity: 0.55;
    cursor: not-allowed;
    color: var(--color-text-muted);
    border-color: var(--color-border);
    background: rgba(255, 255, 255, 0.02);
  }
}

.create-action.is-primary {
  background: rgba(106, 167, 255, 0.16);
}
</style>
