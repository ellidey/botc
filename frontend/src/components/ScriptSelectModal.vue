<script setup>
import { onBeforeUnmount, onMounted } from 'vue'

const props = defineProps({
  scripts: {
    type: Array,
    default: () => [],
  },
  currentScriptId: {
    type: Number,
    default: null,
  },
  loading: {
    type: Boolean,
    default: false,
  },
  submitting: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['close', 'select-script'])

function closeModal() {
  emit('close')
}

function handleEscape(event) {
  if (event.key === 'Escape') {
    closeModal()
  }
}

function selectScript(scriptId) {
  if (props.submitting) {
    return
  }

  emit('select-script', scriptId)
}

function handleImageError(event) {
  const element = event?.target
  if (!(element instanceof HTMLImageElement)) {
    return
  }

  const fallback = '/images/scripts/default.png'
  if (!element.src.endsWith(fallback)) {
    element.src = fallback
    return
  }

  element.style.display = 'none'
}

function scriptTitleStyle(script) {
  const color = typeof script?.color === 'string' ? script.color.trim() : ''
  if (!color) {
    return undefined
  }

  return {
    '--script-title-gradient': `linear-gradient(92deg, var(--color-text) 0%, ${color} 100%)`,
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
  <div class="script-select-modal-backdrop" @click.self="closeModal">
    <section class="script-select-modal" role="dialog" aria-modal="true" aria-label="Выбор сценария">
      <header class="script-select-modal-header">
        <div>
          <h3>Набор</h3>
          <p>Выберите сценарий для текущей комнаты.</p>
        </div>

        <button type="button" class="script-select-modal-close" aria-label="Закрыть" @click="closeModal">
          <i class="ri-close-line" aria-hidden="true"></i>
        </button>
      </header>

      <div class="script-select-modal-body">
        <div v-if="loading" class="script-select-modal-state" role="status" aria-live="polite">
          <i class="ri-loader-4-line is-spinning" aria-hidden="true"></i>
          <span>Загружаем сценарии...</span>
        </div>

        <div v-else-if="scripts.length === 0" class="script-select-modal-state">
          <i class="ri-scroll-to-bottom-line" aria-hidden="true"></i>
          <span>Сценарии не найдены.</span>
        </div>

        <ul v-else class="script-select-list">
          <li v-for="script in scripts" :key="script.id" class="script-select-item">
            <button
              type="button"
              class="script-select-button"
              :class="{ 'is-active': Number(currentScriptId) === Number(script.id) }"
              :disabled="submitting"
              @click="selectScript(script.id)"
            >
              <span class="script-select-icon" aria-hidden="true">
                <img
                  v-if="script.image"
                  :src="script.image"
                  :alt="script.name"
                  @error="handleImageError"
                />
                <i v-else class="ri-ghost-2-line"></i>
              </span>
              <span class="script-select-meta">
                <strong :style="scriptTitleStyle(script)">{{ script.name }}</strong>
                <p v-if="script.description" class="script-select-description">{{ script.description }}</p>
                <small v-if="Number(currentScriptId) === Number(script.id)">Текущий сценарий</small>
                <small v-else>Выбрать</small>
              </span>
              <span class="script-select-tail" aria-hidden="true">
                <i v-if="Number(currentScriptId) === Number(script.id)" class="ri-check-line"></i>
                <i v-else class="ri-arrow-right-s-line"></i>
              </span>
            </button>
          </li>
        </ul>
      </div>
    </section>
  </div>
</template>

<style scoped lang="scss" src="@/assets/scss/components/script-select-modal.scss"></style>
