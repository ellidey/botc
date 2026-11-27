<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

const props = defineProps({
  submitting: { type: Boolean, default: false },
  errorMessage: { type: String, default: '' },
})

const emit = defineEmits(['close', 'submit'])

const fileInput = ref(null)
const fileName = ref('')
const scriptName = ref('')
const description = ref('')
const coverImage = ref('')
const parsedScript = ref(null)
const parseError = ref('')

const roleCount = computed(() => Array.isArray(parsedScript.value) ? Math.max(parsedScript.value.length - 1, 0) : 0)
const canSubmit = computed(() => Boolean(
  scriptName.value.trim()
  && roleCount.value
  && !parseError.value
  && !props.submitting,
))

function closeModal() {
  if (!props.submitting) emit('close')
}

async function handleFileChange(event) {
  const file = event.target.files?.[0]
  if (!file) return

  fileName.value = file.name
  parseError.value = ''
  parsedScript.value = null

  try {
    const parsed = JSON.parse(await file.text())
    if (!Array.isArray(parsed)) {
      throw new Error('Файл должен содержать массив JSON.')
    }

    parsedScript.value = parsed
    if (!scriptName.value.trim() && typeof parsed[0]?.name === 'string') {
      scriptName.value = parsed[0].name.trim()
    }
  } catch (error) {
    parseError.value = error instanceof SyntaxError
      ? 'Файл не удалось прочитать как JSON.'
      : error.message
  }
}

function submitForm() {
  if (!canSubmit.value) return

  emit('submit', {
    name: scriptName.value.trim(),
    description: description.value.trim(),
    cover_image: coverImage.value.trim() || null,
    json: parsedScript.value,
  })
}

function handleEscape(event) {
  if (event.key === 'Escape') closeModal()
}

onMounted(() => window.addEventListener('keydown', handleEscape))
onBeforeUnmount(() => window.removeEventListener('keydown', handleEscape))
</script>

<template>
  <div class="scenario-upload-backdrop" @click.self="closeModal">
    <section class="scenario-upload-modal" role="dialog" aria-modal="true" aria-labelledby="scenario-upload-title">
      <header class="scenario-upload-header">
        <div class="scenario-upload-heading-icon"><i class="ri-upload-cloud-2-line" aria-hidden="true"></i></div>
        <div>
          <span>Библиотека сообщества</span>
          <h2 id="scenario-upload-title">Опубликовать сценарий</h2>
        </div>
        <button type="button" class="scenario-upload-close" aria-label="Закрыть" :disabled="submitting" @click="closeModal">
          <i class="ri-close-line" aria-hidden="true"></i>
        </button>
      </header>

      <form class="scenario-upload-form" @submit.prevent="submitForm">
        <label class="scenario-upload-field">
          <span>Название</span>
          <input v-model="scriptName" type="text" maxlength="100" placeholder="Например, Тени над деревней" :disabled="submitting">
        </label>

        <label class="scenario-upload-field">
          <span>Короткое описание <small>необязательно</small></span>
          <textarea v-model="description" rows="3" maxlength="3000" placeholder="Что делает эту историю особенной?" :disabled="submitting"></textarea>
        </label>

        <label class="scenario-upload-field">
          <span>Заглавная картинка <small>необязательно</small></span>
          <input v-model="coverImage" type="url" maxlength="2048" placeholder="https://example.com/cover.jpg" :disabled="submitting">
        </label>

        <input
          ref="fileInput"
          class="scenario-upload-file-input"
          type="file"
          accept=".json,application/json"
          :disabled="submitting"
          @change="handleFileChange"
        >
        <button class="scenario-upload-drop" type="button" :disabled="submitting" @click="fileInput?.click()">
          <span class="scenario-upload-file-icon"><i class="ri-file-upload-line" aria-hidden="true"></i></span>
          <strong>{{ fileName || 'Выбрать JSON-файл' }}</strong>
          <small v-if="roleCount">В сценарии найдено {{ roleCount }} ролей</small>
          <small v-else>В JSON можно указать code роли или её полный объект</small>
          <i class="ri-add-line scenario-upload-add" aria-hidden="true"></i>
        </button>

        <p v-if="parseError" class="scenario-upload-error" role="alert">{{ parseError }}</p>
        <p v-if="errorMessage" class="scenario-upload-error" role="alert">{{ errorMessage }}</p>

        <footer class="scenario-upload-actions">
          <button class="scenario-upload-cancel" type="button" :disabled="submitting" @click="closeModal">Отмена</button>
          <button class="scenario-upload-submit" type="submit" :disabled="!canSubmit">
            <i v-if="submitting" class="ri-loader-4-line is-spinning" aria-hidden="true"></i>
            {{ submitting ? 'Публикуем…' : 'Опубликовать' }}
          </button>
        </footer>
      </form>
    </section>
  </div>
</template>

<style scoped lang="scss" src="@/assets/scss/components/scenario-upload-modal.scss"></style>
