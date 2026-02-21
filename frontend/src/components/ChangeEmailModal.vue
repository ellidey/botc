<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'

const props = defineProps({
  currentEmail: {
    type: String,
    default: '',
  },
  submitting: {
    type: Boolean,
    default: false,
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
  if (props.submitting) {
    return
  }

  emit('close')
}

function submitForm() {
  if (!isEmailValid.value || props.submitting) {
    return
  }

  emit('submit', email.value.trim())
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
  <div class="email-modal-backdrop" @click.self="handleBackdropClick">
    <section class="email-modal" role="dialog" aria-modal="true" :aria-label="title">
      <header class="email-modal-header">
        <h3>{{ title }}</h3>
        <button
          type="button"
          class="email-modal-close"
          aria-label="Закрыть смену email"
          :disabled="submitting"
          @click="closeModal"
        >
          <i class="ri-close-line" aria-hidden="true"></i>
        </button>
      </header>

      <form class="email-modal-body" @submit.prevent="submitForm">
        <label class="email-field">
          <span>Новый email</span>
          <input v-model="email" type="email" autocomplete="email" :disabled="submitting" />
        </label>

        <p class="email-hint">Используйте рабочий адрес, к которому есть доступ.</p>

        <div class="email-actions">
          <button type="button" class="email-action" :disabled="submitting" @click="closeModal">Отмена</button>
          <button type="submit" class="email-action is-primary" :disabled="!isEmailValid || submitting">
            {{ submitting ? 'Сохранение...' : 'Сохранить' }}
          </button>
        </div>
      </form>
    </section>
  </div>
</template>

<style scoped lang="scss" src="@/assets/scss/components/change-email-modal.scss"></style>







