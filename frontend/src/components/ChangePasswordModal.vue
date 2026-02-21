<script setup>
import { computed, onBeforeUnmount, onMounted, reactive } from 'vue'

const props = defineProps({
  submitting: {
    type: Boolean,
    default: false,
  },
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

const passwordTooShort = computed(() => Boolean(form.next) && form.next.length < 8)
const passwordMismatch = computed(() => Boolean(form.confirm) && form.next !== form.confirm)
const canSubmit = computed(
  () =>
    form.current.trim().length > 0 &&
    form.next.trim().length >= 8 &&
    form.next === form.confirm,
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
    currentPassword: form.current,
    newPassword: form.next,
  })
}

function handleBackdropClick() {
  closeModal()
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
  <div class="password-modal-backdrop" @click.self="handleBackdropClick">
    <section class="password-modal" role="dialog" aria-modal="true" :aria-label="title">
      <header class="password-modal-header">
        <h3>{{ title }}</h3>
        <button
          type="button"
          class="password-modal-close"
          aria-label="Закрыть смену пароля"
          :disabled="submitting"
          @click="closeModal"
        >
          <i class="ri-close-line" aria-hidden="true"></i>
        </button>
      </header>

      <form class="password-modal-body" @submit.prevent="submitForm">
        <label class="password-field">
          <span>Текущий пароль</span>
          <input v-model="form.current" type="password" autocomplete="current-password" :disabled="submitting" />
        </label>

        <label class="password-field">
          <span>Новый пароль</span>
          <input v-model="form.next" type="password" autocomplete="new-password" :disabled="submitting" />
        </label>

        <label class="password-field">
          <span>Подтверждение нового пароля</span>
          <input v-model="form.confirm" type="password" autocomplete="new-password" :disabled="submitting" />
        </label>

        <p v-if="passwordTooShort" class="password-note">Новый пароль должен быть не короче 8 символов.</p>
        <p v-if="passwordMismatch" class="password-note">Новый пароль и подтверждение не совпадают.</p>

        <div class="password-actions">
          <button type="button" class="password-action" :disabled="submitting" @click="closeModal">Отмена</button>
          <button type="submit" class="password-action is-primary" :disabled="!canSubmit || submitting">
            {{ submitting ? 'Сохранение...' : 'Сохранить' }}
          </button>
        </div>
      </form>
    </section>
  </div>
</template>

<style scoped lang="scss" src="@/assets/scss/components/change-password-modal.scss"></style>







