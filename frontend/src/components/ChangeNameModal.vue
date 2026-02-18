<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'

const props = defineProps({
  currentName: {
    type: String,
    default: '',
  },
  title: {
    type: String,
    default: 'Смена ника',
  },
})

const emit = defineEmits(['close', 'submit'])
const name = ref(props.currentName)

watch(
  () => props.currentName,
  (value) => {
    name.value = value
  },
)

const isNameValid = computed(() => name.value.trim().length >= 2)

function closeModal() {
  emit('close')
}

function submitForm() {
  if (!isNameValid.value) {
    return
  }
  emit('submit', name.value.trim())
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
  <div class="name-modal-backdrop" @click.self="closeModal">
    <section class="name-modal" role="dialog" aria-modal="true" :aria-label="title">
      <header class="name-modal-header">
        <h3>{{ title }}</h3>
        <button type="button" class="name-modal-close" aria-label="Закрыть смену ника" @click="closeModal">
          <i class="ri-close-line" aria-hidden="true"></i>
        </button>
      </header>

      <form class="name-modal-body" @submit.prevent="submitForm">
        <label class="name-field">
          <span>Новый ник</span>
          <input v-model="name" type="text" autocomplete="nickname" />
        </label>

        <p class="name-hint">Минимум 2 символа.</p>

        <div class="name-actions">
          <button type="button" class="name-action" @click="closeModal">Отмена</button>
          <button type="submit" class="name-action is-primary" :disabled="!isNameValid">Сохранить</button>
        </div>
      </form>
    </section>
  </div>
</template>

<style scoped lang="scss">
.name-modal-backdrop {
  position: fixed;
  inset: 0;
  z-index: 260;
  display: grid;
  place-items: center;
  padding: 14px;
  background: rgba(4, 8, 13, 0.68);
}

.name-modal {
  width: min(460px, calc(100vw - 28px));
  border: 1px solid var(--color-border);
  border-radius: var(--radius-m);
  background: rgba(17, 22, 29, 0.98);
  box-shadow: var(--shadow-soft);
  overflow: hidden;
}

.name-modal-header {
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

.name-modal-close {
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

.name-modal-body {
  display: grid;
  gap: 10px;
  padding: 12px;
}

.name-field {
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

.name-hint {
  margin: 0;
  font-size: 13px;
  color: var(--color-text-muted);
}

.name-actions {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
}

.name-action {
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

.name-action.is-primary {
  background: rgba(106, 167, 255, 0.16);
}
</style>
