<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'

const props = defineProps({
  currentEmail: {
    type: String,
    default: '',
  },
  title: {
    type: String,
    default: 'Смена email',
  },
})

const emit = defineEmits(['close', 'submit'])
const email = ref(props.currentEmail)

watch(
  () => props.currentEmail,
  (value) => {
    email.value = value
  },
)

const isEmailValid = computed(() => /.+@.+\..+/.test(email.value))

function closeModal() {
  emit('close')
}

function submitForm() {
  if (!isEmailValid.value) {
    return
  }
  emit('submit', email.value.trim())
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
  <div class="email-modal-backdrop" @click.self="closeModal">
    <section class="email-modal" role="dialog" aria-modal="true" :aria-label="title">
      <header class="email-modal-header">
        <h3>{{ title }}</h3>
        <button type="button" class="email-modal-close" aria-label="Закрыть смену email" @click="closeModal">
          <i class="ri-close-line" aria-hidden="true"></i>
        </button>
      </header>

      <form class="email-modal-body" @submit.prevent="submitForm">
        <label class="email-field">
          <span>Новый email</span>
          <input v-model="email" type="email" autocomplete="email" />
        </label>

        <p class="email-hint">Используйте рабочий адрес, к которому есть доступ.</p>

        <div class="email-actions">
          <button type="button" class="email-action" @click="closeModal">Отмена</button>
          <button type="submit" class="email-action is-primary" :disabled="!isEmailValid">Сохранить</button>
        </div>
      </form>
    </section>
  </div>
</template>

<style scoped lang="scss">
.email-modal-backdrop {
  position: fixed;
  inset: 0;
  z-index: 260;
  display: grid;
  place-items: center;
  padding: 14px;
  background: rgba(4, 8, 13, 0.68);
}

.email-modal {
  width: min(460px, calc(100vw - 28px));
  border: 1px solid var(--color-border);
  border-radius: var(--radius-m);
  background: rgba(17, 22, 29, 0.98);
  box-shadow: var(--shadow-soft);
  overflow: hidden;
}

.email-modal-header {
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

.email-modal-close {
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

.email-modal-body {
  display: grid;
  gap: 10px;
  padding: 12px;
}

.email-field {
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

.email-hint {
  margin: 0;
  font-size: 13px;
  color: var(--color-text-muted);
}

.email-actions {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
}

.email-action {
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

.email-action.is-primary {
  background: rgba(106, 167, 255, 0.16);
}
</style>
