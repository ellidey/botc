<script setup>
import { computed, onBeforeUnmount, ref } from 'vue'

const model = defineModel()
const props = defineProps({ label: String, required: Boolean })
const input = ref(null)
const preview = ref('')
const error = ref('')
const src = computed(() => preview.value || (typeof model.value === 'string' ? model.value : ''))
function clearPreview() {
  if (preview.value) URL.revokeObjectURL(preview.value)
  preview.value = ''
}
function choose(event) {
  const file = event.target.files?.[0]
  if (!file) return
  input.value.value = ''
  if (file.size > 8 * 1024 * 1024) {
    error.value = 'Максимальный размер — 8 МБ.'
    return
  }
  clearPreview()
  error.value = ''
  model.value = file
  preview.value = URL.createObjectURL(file)
}
function remove() {
  clearPreview()
  model.value = ''
  error.value = ''
}
onBeforeUnmount(clearPreview)
</script>
<template>
  <div class="admin-image">
    <img v-if="src" :src="src" :alt="label">
    <i v-else class="ri-image-line" aria-hidden="true"></i>
    <div>
      <input ref="input" type="file" accept="image/png,image/jpeg,image/webp,image/gif" hidden @change="choose">
      <button type="button" @click="input.click()">{{ src ? 'Заменить' : 'Загрузить' }}</button>
      <button v-if="src" type="button" @click="remove">Убрать</button>
      <small v-if="error" role="alert">{{ error }}</small>
    </div>
  </div>
</template>
