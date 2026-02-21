<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'

const props = defineProps({
  currentName: {
    type: String,
    default: '',
  },
  submitting: {
    type: Boolean,
    default: false,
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
  if (props.submitting) {
    return
  }

  emit('close')
}

function submitForm() {
  if (!isNameValid.value || props.submitting) {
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
        <button
          type="button"
          class="name-modal-close"
          aria-label="Закрыть смену ника"
          :disabled="submitting"
          @click="closeModal"
        >
          <i class="ri-close-line" aria-hidden="true"></i>
        </button>
      </header>

      <form class="name-modal-body" @submit.prevent="submitForm">
        <label class="name-field">
          <span>Новый ник</span>
          <input v-model="name" type="text" autocomplete="nickname" :disabled="submitting" />
        </label>

        <p class="name-hint">Минимум 2 символа.</p>

        <div class="name-actions">
          <button type="button" class="name-action" :disabled="submitting" @click="closeModal">Отмена</button>
          <button type="submit" class="name-action is-primary" :disabled="!isNameValid || submitting">
            {{ submitting ? 'Сохранение...' : 'Сохранить' }}
          </button>
        </div>
      </form>
    </section>
  </div>
</template>

<style scoped lang="scss" src="@/assets/scss/components/change-name-modal.scss"></style>







