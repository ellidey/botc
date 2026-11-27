<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue'

const trigger = ref(null)
const tooltip = ref(null)
const visible = ref(false)
const placement = ref('top')
const position = ref({})
const tooltipId = `info-tooltip-${Math.random().toString(36).slice(2)}`

async function show() {
  visible.value = true
  await nextTick()
  if (!trigger.value || !tooltip.value) return
  const rect = trigger.value.getBoundingClientRect()
  const box = tooltip.value.getBoundingClientRect()
  const margin = 12
  const center = rect.left + rect.width / 2
  const left = Math.max(margin, Math.min(center - box.width / 2, window.innerWidth - box.width - margin))
  placement.value = rect.top - box.height - margin >= margin ? 'top' : 'bottom'
  const top = placement.value === 'top' ? rect.top - box.height - margin : rect.bottom + margin
  position.value = {
    left: `${left}px`,
    top: `${Math.max(margin, Math.min(top, window.innerHeight - box.height - margin))}px`,
    '--info-tooltip-arrow-left': `${Math.max(12, Math.min(center - left, box.width - 12))}px`,
  }
}

function hide() { visible.value = false }
function dismissOutside(event) { if (!trigger.value?.contains(event.target)) hide() }
function handleEscape(event) { if (event.key === 'Escape') hide() }

onMounted(() => {
  window.addEventListener('resize', hide)
  window.addEventListener('scroll', hide, true)
  document.addEventListener('pointerdown', dismissOutside)
  document.addEventListener('keydown', handleEscape)
})
onBeforeUnmount(() => {
  window.removeEventListener('resize', hide)
  window.removeEventListener('scroll', hide, true)
  document.removeEventListener('pointerdown', dismissOutside)
  document.removeEventListener('keydown', handleEscape)
})
</script>

<template>
  <span ref="trigger" class="info-tooltip-trigger" @mouseenter="show" @mouseleave="hide" @focusin="show" @focusout="hide" @click="show">
    <slot :tooltip-id="visible ? tooltipId : undefined" />
  </span>
  <Teleport to="body">
    <Transition name="token-tooltip-fade">
      <div v-if="visible" :id="tooltipId" ref="tooltip" role="tooltip" class="info-tooltip" :class="`is-${placement}`" :style="position"><slot name="content" /></div>
    </Transition>
  </Teleport>
</template>

<style scoped lang="scss">
.info-tooltip-trigger { display: inline-flex; align-items: center; }
.info-tooltip :slotted(p) { margin: 8px 0 0; }
.info-tooltip {
  position: fixed;
  z-index: 700;
  width: max-content;
  max-width: min(360px, calc(100vw - 24px));
  padding: 12px 14px;
  border: 1px solid var(--color-border);
  border-radius: 12px;
  background: var(--color-surface);
  color: var(--color-text);
  box-shadow: var(--ui-shadow);
  font-size: 14px;
  line-height: 1.5;
  pointer-events: none;
}
.info-tooltip::after {
  content: '';
  position: absolute;
  left: var(--info-tooltip-arrow-left, 50%);
  width: 12px;
  height: 7px;
  background: var(--color-surface);
  transform: translateX(-50%);
}
.info-tooltip.is-top::after { bottom: -6px; clip-path: polygon(0 0, 100% 0, 50% 100%); }
.info-tooltip.is-bottom::after { top: -6px; clip-path: polygon(50% 0, 100% 100%, 0 100%); }
</style>
