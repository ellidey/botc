<script setup>
import { computed, onMounted, onBeforeUnmount, reactive, ref, shallowRef, watchEffect } from 'vue'

import Token from './Token.vue'

const props = defineProps({ role: { type: Object, required: true } })
const emit = defineEmits(['apply', 'close'])
const dialog = ref(null)
const canvas = ref(null)
const picker = ref(null)
const bitmap = shallowRef(null)
const original = computed(() => Array.isArray(props.role.image) ? props.role.image[0] : props.role.image)
const source = ref(props.role.artwork?.source || original.value || '')
const defaults = { scale: 100, x: 0, y: 0, angle: 0, flip: false, filters: true, replaceColor: false, shadow: false }
const { tint, ...savedSettings } = props.role.artwork?.settings || {}
const settings = reactive({ ...defaults, replaceColor: Boolean(tint), ...savedSettings })
const teamColors = {
  townsfolk: '#4d90ff',
  outsider: '#4adcff',
  minion: '#ffa347',
  demon: '#ff5757',
  traveller: '#b187db',
  fabled: '#d8ac55',
}
const sliders = [
  ['scale', 'Масштаб', 20, 240, '%'], ['angle', 'Поворот', -180, 180, '°'],
  ['x', 'По горизонтали', -75, 75, '%'], ['y', 'По вертикали', -75, 75, '%'],
]
const busy = ref(false)
const error = ref('')
const dragOver = ref(false)
let generation = 0
let drag = null

async function load(url, file) {
  const request = ++generation
  error.value = ''
  busy.value = true
  try {
    const img = new Image()
    img.crossOrigin = 'anonymous'
    img.src = url
    await img.decode()
    if (request !== generation) return
    if (file) {
      const buffer = document.createElement('canvas')
      const fit = Math.min(1, 768 / Math.max(img.width, img.height))
      buffer.width = Math.max(1, Math.round(img.width * fit))
      buffer.height = Math.max(1, Math.round(img.height * fit))
      buffer.getContext('2d').drawImage(img, 0, 0, buffer.width, buffer.height)
      source.value = buffer.toDataURL('image/webp', .88)
      bitmap.value = buffer
      Object.assign(settings, defaults)
    } else {
      bitmap.value = img
    }
  } catch {
    if (request === generation) error.value = 'Не удалось прочитать изображение. Выбери PNG, JPEG или WebP с устройства.'
  } finally {
    if (request === generation) busy.value = false
    if (file) URL.revokeObjectURL(url)
  }
}

function choose(file) {
  if (!file) return
  if (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type) || file.size > 5 * 1024 * 1024) {
    error.value = 'Поддерживаются PNG, JPEG и WebP до 5 МБ.'
    return
  }
  void load(URL.createObjectURL(file), true)
}

function draw() {
  const ctx = canvas.value?.getContext('2d')
  if (!ctx) return
  const size = ctx.canvas.width
  ctx.clearRect(0, 0, size, size)
  const image = bitmap.value
  if (!image) return
  ctx.save()
  ctx.translate(size * (.5 + settings.x / 100), size * (.5 + settings.y / 100))
  ctx.rotate(settings.angle * Math.PI / 180)
  ctx.scale(settings.flip ? -1 : 1, 1)
  const fit = size / Math.max(image.width, image.height) * settings.scale / 100
  const w = image.width * fit
  const h = image.height * fit
  ctx.drawImage(image, -w / 2, -h / 2, w, h)
  ctx.restore()
  if (settings.filters && settings.replaceColor) {
    ctx.save()
    ctx.globalCompositeOperation = 'source-atop'
    ctx.globalAlpha = .65
    ctx.fillStyle = teamColors[props.role.team] || '#b8b8b8'
    ctx.fillRect(0, 0, size, size)
    ctx.restore()
  }
  if (settings.filters && settings.shadow) {
    ctx.save()
    ctx.globalCompositeOperation = 'destination-over'
    ctx.shadowColor = '#17131c'
    ctx.shadowBlur = 9
    ctx.shadowOffsetY = 6
    ctx.drawImage(ctx.canvas, 0, 0)
    ctx.restore()
  }
}

function begin(event) {
  if (!bitmap.value || event.button !== 0) return
  event.currentTarget.setPointerCapture(event.pointerId)
  drag = { x: event.clientX, y: event.clientY, left: settings.x, top: settings.y }
}
function move(event) {
  if (!drag) return
  const width = canvas.value.getBoundingClientRect().width
  const offset = (start, delta) => Math.round(Math.max(-75, Math.min(75, start + delta * 100 / width)))
  settings.x = offset(drag.left, event.clientX - drag.x)
  settings.y = offset(drag.top, event.clientY - drag.y)
}
function apply() {
  draw()
  const rendered = bitmap.value ? canvas.value.toDataURL('image/webp', .92) : ''
  const image = Array.isArray(props.role.image) ? [rendered, ...props.role.image.slice(1)] : rendered
  emit('apply', { image, artwork: rendered ? { source: source.value, settings: { ...settings } } : null })
}
function clear() {
  generation++
  bitmap.value = null
  source.value = ''
  busy.value = false
  error.value = ''
  Object.assign(settings, defaults)
}

watchEffect(draw, { flush: 'post' })
onMounted(() => {
  dialog.value.showModal()
  if (source.value) void load(source.value, false)
})
onBeforeUnmount(() => { generation++ })
</script>

<template>
  <dialog ref="dialog" class="art-dialog" aria-labelledby="art-heading" @cancel.prevent="emit('close')" @click.self="emit('close')">
    <article>
      <header><div><small>{{ role.name }}</small><h2 id="art-heading">Редактор жетона</h2></div>
        <button aria-label="Закрыть" @click="emit('close')"><i class="ri-close-line"></i></button>
      </header>
      <div class="art-layout">
        <div class="stage" :class="{ hovering: dragOver }" @dragover.prevent="dragOver = true"
          @dragleave="dragOver = false" @drop.prevent="dragOver = false; choose($event.dataTransfer.files[0])">
          <div class="disc">
            <Token :arc-label="role.name" :team="role.team" tabindex="-1" aria-label="Предпросмотр жетона">
              <template #overlay>
                <canvas ref="canvas" width="512" height="512" aria-label="Переместить рисунок"
                  @pointerdown="begin" @pointermove="move" @lostpointercapture="drag = null"></canvas>
              </template>
            </Token>
          </div>
          <button @click="picker.click()"><i class="ri-image-add-line"></i> {{ bitmap ? 'Заменить рисунок' : 'Загрузить рисунок' }}</button>
          <input ref="picker" hidden type="file" accept="image/png,image/jpeg,image/webp" @change="choose($event.target.files[0]); $event.target.value = ''">
          <small>PNG, JPEG или WebP · до 5 МБ</small>
        </div>
        <fieldset :disabled="!bitmap || busy">
          <legend>Композиция</legend>
          <label v-for="[key, title, min, max, unit] in sliders" :key="key">
            <span>{{ title }} <output>{{ settings[key] }}{{ unit }}</output></span>
            <input v-model.number="settings[key]" type="range" :min="min" :max="max">
          </label>
          <div class="effects">
            <label><input v-model="settings.flip" type="checkbox"> Отразить</label>
            <label><input v-model="settings.filters" type="checkbox"> Фильтры</label>
            <label><input v-model="settings.shadow" :disabled="!settings.filters" type="checkbox"> Тень</label>
            <label><input v-model="settings.replaceColor" :disabled="!settings.filters" type="checkbox"> Заменить цвет</label>
          </div>
          <button @click="Object.assign(settings, defaults)">Сбросить настройки</button>
        </fieldset>
      </div>
      <p v-if="error" role="alert">{{ error }}</p>
      <footer>
        <button :disabled="!source" @click="clear">Убрать рисунок</button>
        <button @click="emit('close')">Отмена</button>
        <button class="apply" :disabled="busy || (!!source && !bitmap)" @click="apply">Применить</button>
      </footer>
    </article>
  </dialog>
</template>

<style scoped>
.art-dialog {
  width: min(740px, 94vw);
  max-height: 90dvh;
  padding: 0;
  border: 0;
  border-radius: 22px;
  background: var(--color-surface);
  color: var(--color-text);
}
.art-dialog::backdrop {
  background: rgb(10 10 18 / .57);
}
article {
  padding: clamp(16px, 3vw, 28px);
}
header, footer, .effects, label span {
  display: flex;
  align-items: center;
  gap: 10px;
}
header, label span {
  justify-content: space-between;
}
h2 {
  margin: 3px 0 0;
}
footer {
  justify-content: flex-end;
  flex-wrap: wrap;
  margin-top: 20px;
}
footer button:first-child {
  margin-right: auto;
}
button {
  background: rgba(var(--color-text-rgb), .08);
  color: inherit;
  font: inherit;
  border: 0;
  border-radius: 10px;
  padding: 9px 13px;
  cursor: pointer;
}
button:hover, .apply {
  background: rgba(var(--color-accent-rgb), .2);
}
button:disabled, fieldset:disabled {
  opacity: .5;
}
.art-layout {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 20px;
  margin-top: 20px;
}
.stage {
  display: grid;
  justify-items: center;
  align-content: center;
  gap: 12px;
  border-radius: 16px;
  padding: 18px;
  background: radial-gradient(ellipse at center, rgba(var(--color-accent-rgb), .17), rgba(var(--color-text-rgb), .04));
}
.hovering {
  box-shadow: inset 0 0 0 2px var(--color-accent);
}
.disc {
  position: relative;
  width: min(100%, 220px);
  aspect-ratio: 1;
  --token-size: 100%;
}
.disc :deep(.token-face) {
  z-index: 1;
  pointer-events: none;
}
canvas {
  position: absolute;
  width: 100%;
  left: 0;
  top: -4%;
  border-radius: 50%;
  cursor: grab;
  touch-action: none;
}
canvas:active {
  cursor: grabbing;
}
fieldset {
  display: grid;
  gap: 10px;
  min-width: 0;
  padding: 0;
  border: 0;
}
legend {
  margin-bottom: 12px;
  font-weight: 650;
}
input[type=range] {
  width: 100%;
  accent-color: var(--color-accent);
}
.effects {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 6px;
}
.effects label {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 8px;
  border-radius: 10px;
  font-size: .88rem;
  background: rgba(var(--color-text-rgb), .05);
  cursor: pointer;
}
.effects label:has(:checked) {
  background: rgba(var(--color-accent-rgb), .12);
}
.effects input {
  appearance: none;
  flex: none;
  display: grid;
  place-items: center;
  width: 17px;
  height: 17px;
  margin: 0;
  border: 1px solid var(--color-border);
  border-radius: 5px;
  background: var(--color-bg);
}
.effects input:checked {
  background: var(--ui-primary, var(--color-accent));
}
.effects input:checked::after {
  content: '';
  width: 7px;
  height: 4px;
  border: solid var(--ui-on-primary, white);
  border-width: 0 0 2px 2px;
  transform: translateY(-1px) rotate(-45deg);
}
.effects label:has(:disabled) {
  opacity: .48;
  cursor: default;
}
output, small {
  color: var(--color-text-muted);
  font-variant-numeric: tabular-nums;
}
@media (max-width: 600px) {
  .art-layout {
    grid-template-columns: 1fr;
  }
  .disc {
    max-width: 145px;
  }
}
</style>
