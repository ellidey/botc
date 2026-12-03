<script setup>
import { ref, onMounted, onBeforeUnmount } from 'vue'
import Cropper from 'cropperjs'
import 'cropperjs/dist/cropper.css'
import { useAuthStore } from '@/stores/auth'

const props = defineProps({ initialImage: { type: String, required: true } })
const emit = defineEmits(['close', 'saved'])
const store = useAuthStore()
const dialog = ref(null)
const photo = ref(null)
const ready = ref(false)
const magnification = ref(100)
let initialScale = 1
const busy = ref(false)
const error = ref('')
const url = ref(props.initialImage)
let objectUrl
let cropper

onMounted(() => {
  dialog.value.showModal()
  if (photo.value.complete && photo.value.naturalWidth) startCropper()
})
function startCropper() {
  cropper?.destroy()
  cropper = new Cropper(photo.value, {
    aspectRatio: 1,
    viewMode: 3,
    dragMode: 'move',
    autoCropArea: 1,
    minContainerWidth: 0,
    minContainerHeight: 0,
    background: false,
    cropBoxResizable: false,
    cropBoxMovable: false,
    zoomOnWheel: false,
    zoomOnTouch: false,
    guides: false,
    center: false,
    highlight: false,
    toggleDragModeOnDblclick: false,
    preview: dialog.value.querySelectorAll('.avatar-preview'),
    ready() {
      const image = cropper.getImageData()
      initialScale = image.width / image.naturalWidth
      magnification.value = 100
      ready.value = true
    },
  })
}
function choosePhoto(event) {
  const file = event.target.files?.[0]
  if (!file) return
  cropper?.destroy()
  cropper = null
  ready.value = false
  error.value = ''
  if (objectUrl) URL.revokeObjectURL(objectUrl)
  objectUrl = URL.createObjectURL(file)
  url.value = objectUrl
  event.target.value = ''
}
onBeforeUnmount(() => {
  cropper?.destroy()
  if (objectUrl) URL.revokeObjectURL(objectUrl)
})
async function save() {
  if (!ready.value || busy.value) return
  busy.value = true
  try {
    const canvas = cropper.getCroppedCanvas({ width: 512, height: 512, imageSmoothingQuality: 'high' })
    const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'))
    if (!blob) throw new Error()
    const message = await store.updateAvatar(new File([blob], 'avatar.png', { type: 'image/png' }))
    emit('saved', message)
  } catch (reason) {
    error.value = reason.response?.data?.message || 'Не удалось сохранить аватар.'
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <dialog ref="dialog" aria-labelledby="crop-title" @cancel.prevent="!busy && emit('close')">
    <header>
      <h2 id="crop-title">Редактирование аватара</h2>
      <label class="picker"><i class="ri-image-add-line" aria-hidden="true"></i>Выбрать фото<input type="file" accept="image/jpeg,image/png,image/webp" :disabled="busy" @change="choosePhoto" /></label>
    </header>
    <div class="workspace">
      <div class="source"><img :key="url" ref="photo" @load="startCropper" :src="url" alt="Фотография для обрезки" @error="error = 'Не удалось открыть изображение.'" /></div>
      <figure>
        <figcaption>Предпросмотр</figcaption>
        <div class="preview-sizes">
          <div
            v-for="size in [96, 56, 32]"
            :key="size"
            class="avatar-preview"
            :style="{ width: size + 'px' }"
          ></div>
        </div>
      </figure>
    </div>
    <label class="zoom-control">
      <span>Масштаб</span>
      <input v-model.number="magnification" type="range" min="100" max="300" step="1"
        :disabled="!ready || busy" @input="cropper.zoomTo(initialScale * Number($event.target.value) / 100)" />
      <output>{{ magnification }}%</output>
    </label>
    <p>Перетащите фото, чтобы выбрать фрагмент для аватара.</p>
    <div class="actions">
      <button class="cancel" :disabled="busy" @click="emit('close')">Отмена</button>
      <button class="save" :disabled="!ready || busy" @click="save">{{ busy ? 'Сохранение…' : 'Сохранить' }}</button>
    </div>
    <p v-if="error" role="alert">{{ error }}</p>
  </dialog>
</template>

<style scoped lang="scss">
dialog {
  width: min(700px, 94vw);
  max-height: 92dvh;
  box-sizing: border-box;
  margin: auto;
  border: 0;
  border-radius: 22px;
  padding: clamp(16px, 3vw, 28px);
  color: var(--color-text);
  background: var(--color-surface);
  box-shadow: var(--shadow-soft);
}
dialog::backdrop {
  background: rgb(0 0 0 / 55%);
}
header, .actions {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px;
}
header {
  justify-content: space-between;
}
h2 {
  margin: 0;
  font-size: clamp(1.2rem, 3vw, 1.5rem);
}
.workspace {
  display: grid;
  grid-template-columns: minmax(0, 340px) minmax(80px, 1fr);
  justify-content: center;
  align-items: center;
  padding: clamp(10px, 2vw, 20px);
  border-radius: 18px;
  background: rgba(var(--color-text-rgb), .045);
  gap: 16px;
  margin-block: 18px;
}
.source {
  aspect-ratio: 1;
  width: 100%;
  min-width: 0;
  overflow: hidden;
  border-radius: 14px;
  background: var(--color-bg);
}
.source :deep(.cropper-line),
.source :deep(.cropper-point) {
  display: none;
}
.source img {
  display: block;
  max-width: 100%;
}
.source :deep(.cropper-view-box),
.source :deep(.cropper-canvas img),
.source :deep(.cropper-view-box img) {
  border-radius: 0;
}
.source :deep(.cropper-view-box) {
  outline: none;
}
figure {
  margin: 0;
  text-align: center;
}
.preview-sizes {
  display: flex;
  justify-content: center;
  align-items: end;
  flex-wrap: wrap;
  gap: 12px;
}
.avatar-preview {
  flex: none;
  aspect-ratio: 1;
  overflow: hidden;
  border-radius: 22%;
  background: var(--color-bg);
}
@media (max-width: 560px) {
  .workspace {
    grid-template-columns: minmax(0, 340px);
  }
}
figcaption, p {
  margin-block: 8px;
  color: var(--color-text-muted);
  font-size: .9rem;
}
button, .picker {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 7px;
  min-height: 40px;
  padding: 8px 14px;
  border: 0;
  border-radius: 12px;
  font: inherit;
  color: inherit;
  background: rgba(var(--color-text-rgb), .07);
  cursor: pointer;
  transition: background .16s ease, box-shadow .16s ease;

  &:hover, &:focus-within {
    box-shadow: inset 0 0 0 1px rgba(var(--color-accent-rgb), .45);
  }
  &:disabled {
    opacity: .45;
    cursor: default;
  }
}
.actions {
  padding-top: 14px;
}
.zoom-control {
  display: flex;
  align-items: center;
  gap: 14px;
  font-weight: 600;

  input {
    flex: 1;
    min-width: 0;
    accent-color: var(--color-accent);
  }
  output {
    min-width: 4ch;
    font-variant-numeric: tabular-nums;
  }
}
.actions {
  border-top: 1px solid rgba(var(--color-text-rgb), .09);
  margin-top: 18px;
}

.cancel {
  margin-left: auto;
}
.save {
  background: var(--color-accent);
  color: var(--color-bg);
  font-weight: 650;
}
.picker {
  position: relative;
  color: var(--color-accent);
  background: rgba(var(--color-accent-rgb), .12);

  input {
    position: absolute;
    inset: 0;
    width: 100%;
    opacity: 0;
    cursor: pointer;
  }
}
</style>
