<script setup>
import { ref, nextTick, useId, onBeforeUnmount } from 'vue'
import iro from '@jaames/iro'

const model = defineModel()
const host = ref(null)
const trigger = ref(null)
const panel = ref(null)
const id = useId()
let picker

function position() {
  const box = trigger.value.getBoundingClientRect()
  const { offsetWidth: width, offsetHeight: height } = panel.value
  const gap = 8
  const below = box.bottom + gap
  const top = below + height <= window.innerHeight - gap ? below : box.top - height - gap
  panel.value.style.top = Math.max(gap, top) + 'px'
  panel.value.style.left = Math.max(gap, Math.min(box.left, window.innerWidth - width - gap)) + 'px'
}

function detach() {
  window.removeEventListener('resize', position)
  window.removeEventListener('scroll', position, true)
}

async function toggle(event) {
  detach()
  if (event.newState !== 'open') return
  await nextTick()
  if (!host.value) return
  if (!picker) {
    picker = new iro.ColorPicker(host.value, { width: 176, color: model.value || '#777777' })
    picker.on('input:change', color => { model.value = color.hexString })
  } else picker.color.set(model.value || '#777777')
  position()
  window.addEventListener('resize', position)
  window.addEventListener('scroll', position, true)
}

onBeforeUnmount(detach)
</script>

<template>
  <div class="admin-color">
    <button ref="trigger" type="button" :popovertarget="id">
      <i :style="{ backgroundColor: model || 'transparent' }"></i>{{ model || 'Выбрать цвет' }}
      <span class="ri-arrow-down-s-line" aria-hidden="true"></span>
    </button>
    <div :id="id" ref="panel" class="admin-palette" popover @toggle="toggle">
      <strong>Цвет сценария</strong>
      <div ref="host" class="palette-wheel"></div>
      <footer>
        <span>{{ model || 'Не задан' }}</span>
        <button type="button" :popovertarget="id" popovertargetaction="hide" @click="model = ''">Сбросить</button>
      </footer>
    </div>
  </div>
</template>
