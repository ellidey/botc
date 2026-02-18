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
            placeholder="Например: LNUT6W"
            autocomplete="off"
          />
        </label>

        <p class="join-hint">Введите код сессии, который выдал рассказчик.</p>

        <div class="join-actions">
          <button type="button" class="join-action" @click="closeModal">Отмена</button>
          <button type="submit" class="join-action is-primary" :disabled="!canSubmit">Подключиться</button>
        </div>
      </form>
    </section>
  </div>
</template>

<style scoped lang="scss">
.join-modal-backdrop {
  position: fixed;
  inset: 0;
  z-index: 220;
  display: grid;
  place-items: center;
  padding: 14px;
  background: rgba(4, 8, 13, 0.68);
}

.join-modal {
  width: min(480px, calc(100vw - 28px));
  border: 1px solid var(--color-border);
  border-radius: var(--radius-m);
  background: rgba(17, 22, 29, 0.98);
  box-shadow: var(--shadow-soft);
  overflow: hidden;
}

.join-modal-header {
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

.join-modal-close {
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

.join-modal-body {
  display: grid;
  gap: 12px;
  padding: 12px;
}

.join-field {
  display: grid;
  gap: 6px;

  span {
    font-size: 12px;
    color: var(--color-text-muted);
  }

  input {
    height: 38px;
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

.join-hint {
  margin: 0;
  font-size: 12px;
  color: var(--color-text-muted);
}

.join-actions {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
}

.join-action {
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

.join-action.is-primary {
  background: rgba(106, 167, 255, 0.16);
}
</style>
