<script setup>
import { computed, onBeforeUnmount, onMounted, reactive } from 'vue'

const props = defineProps({
  title: {
    type: String,
    default: 'Смена пароля',
  },
})

const emit = defineEmits(['close', 'submit'])

const form = reactive({
  current: '',
  next: '',
  confirm: '',
})

const passwordTooShort = computed(() => Boolean(form.next) && form.next.length < 6)
const passwordMismatch = computed(() => Boolean(form.confirm) && form.next !== form.confirm)
const canSubmit = computed(
  () =>
    form.current.trim().length > 0 &&
    form.next.trim().length >= 6 &&
    form.next === form.confirm,
)

function closeModal() {
  emit('close')
}

function submitForm() {
  if (!canSubmit.value) {
    return
  }

  emit('submit', {
    currentPassword: form.current,
    newPassword: form.next,
  })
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
  <div class="password-modal-backdrop" @click.self="closeModal">
    <section class="password-modal" role="dialog" aria-modal="true" :aria-label="title">
      <header class="password-modal-header">
        <h3>{{ title }}</h3>
        <button type="button" class="password-modal-close" aria-label="Закрыть смену пароля" @click="closeModal">
          <i class="ri-close-line" aria-hidden="true"></i>
        </button>
      </header>

      <form class="password-modal-body" @submit.prevent="submitForm">
        <label class="password-field">
          <span>Текущий пароль</span>
          <input v-model="form.current" type="password" autocomplete="current-password" />
        </label>

        <label class="password-field">
          <span>Новый пароль</span>
          <input v-model="form.next" type="password" autocomplete="new-password" />
        </label>

        <label class="password-field">
          <span>Подтверждение нового пароля</span>
          <input v-model="form.confirm" type="password" autocomplete="new-password" />
        </label>

        <p v-if="passwordTooShort" class="password-note">Новый пароль должен быть не короче 6 символов.</p>
        <p v-if="passwordMismatch" class="password-note">Новый пароль и подтверждение не совпадают.</p>

        <div class="password-actions">
          <button type="button" class="password-action" @click="closeModal">Отмена</button>
          <button type="submit" class="password-action is-primary" :disabled="!canSubmit">Сохранить</button>
        </div>
      </form>
    </section>
  </div>
</template>

<style scoped lang="scss">
.password-modal-backdrop {
  position: fixed;
  inset: 0;
  z-index: 260;
  display: grid;
  place-items: center;
  padding: 14px;
  background: rgba(4, 8, 13, 0.68);
}

.password-modal {
  width: min(480px, calc(100vw - 28px));
  border: 1px solid var(--color-border);
  border-radius: var(--radius-m);
  background: rgba(17, 22, 29, 0.98);
  box-shadow: var(--shadow-soft);
  overflow: hidden;
}

.password-modal-header {
  min-height: 48px;
  padding: 8px 10px 8px 12px;
  border-bottom: 1px solid var(--color-border);
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;

  h3 {
    margin: 0;
    font-size: 16px;
    font-weight: 600;
    color: var(--color-text);
  }
}

.password-modal-close {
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

.password-modal-body {
  display: grid;
  gap: 10px;
  padding: 12px;
}

.password-field {
  display: grid;
  gap: 5px;

  span {
    font-size: 13px;
    color: var(--color-text-muted);
  }

  input {
    height: 38px;
    padding: 0 11px;
    border: 1px solid var(--color-border);
    border-radius: 8px;
    background: rgba(255, 255, 255, 0.02);
    color: var(--color-text);
    font-size: 14px;
    outline: none;
    transition: border-color 0.2s ease, box-shadow 0.2s ease;

    &:focus {
      border-color: rgba(106, 167, 255, 0.6);
      box-shadow: 0 0 0 3px rgba(106, 167, 255, 0.12);
    }
  }
}

.password-note {
  margin: 0;
  font-size: 13px;
  color: #ffb0b0;
}

.password-actions {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
}

.password-action {
  min-height: 34px;
  padding: 0 12px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-s);
  background: var(--color-surface-2);
  color: var(--color-text);
  font-size: 13px;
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

.password-action.is-primary {
  background: rgba(106, 167, 255, 0.16);
}
</style>
