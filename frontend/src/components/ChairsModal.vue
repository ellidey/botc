<script setup>
import { onBeforeUnmount, onMounted } from 'vue'

const emit = defineEmits(['close', 'clear-empty', 'add-seat', 'clear-all'])

function closeModal() {
  emit('close')
}

function handleAction(actionName) {
  emit(actionName)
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
  <div class="chairs-modal-backdrop" @click.self="closeModal">
    <section class="chairs-modal" role="dialog" aria-modal="true" aria-label="Стулья">
      <header class="chairs-modal-header">
        <h3>Стулья</h3>

        <button type="button" class="chairs-modal-close" aria-label="Закрыть" @click="closeModal">
          <i class="ri-close-line" aria-hidden="true"></i>
        </button>
      </header>

      <div class="chairs-modal-body">
        <p class="chairs-modal-description">Управление местами за игровым столом.</p>

        <div class="chairs-modal-actions">
          <button type="button" class="chairs-action-button" @click="handleAction('clear-empty')">
            <i class="ri-eraser-line" aria-hidden="true"></i>
            <span>Очистить пустые места</span>
          </button>

          <button type="button" class="chairs-action-button" @click="handleAction('add-seat')">
            <i class="ri-add-circle-line" aria-hidden="true"></i>
            <span>Добавить место</span>
          </button>

          <button type="button" class="chairs-action-button is-danger" @click="handleAction('clear-all')">
            <i class="ri-delete-bin-6-line" aria-hidden="true"></i>
            <span>Очистить все места</span>
          </button>
        </div>
      </div>
    </section>
  </div>
</template>

<style scoped lang="scss" src="@/assets/scss/components/chairs-modal.scss"></style>
