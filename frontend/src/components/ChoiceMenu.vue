<script setup>
import { ref, computed, useId, onBeforeUnmount } from 'vue'

const props = defineProps({ label: String, icon: String, value: String, options: { type: Array, required: true } })
const emit = defineEmits(['choose'])
const id = useId()
const trigger = ref(null)
const menu = ref(null)
const open = ref(false)
const title = computed(() => props.options.find(option => option.value === props.value)?.label || props.label)

function position() {
  const box = trigger.value.getBoundingClientRect()
  const panel = menu.value
  panel.style.minWidth = Math.min(box.width, window.innerWidth - 24) + 'px'
  panel.style.left = Math.max(12, Math.min(box.left, window.innerWidth - panel.offsetWidth - 12)) + 'px'
  panel.style.top = (box.bottom + panel.offsetHeight + 8 < window.innerHeight
    ? box.bottom + 6 : Math.max(8, box.top - panel.offsetHeight - 6)) + 'px'
}
function close() {
  menu.value?.hidePopover()
}
function toggle(event) {
  open.value = event.newState === 'open'
  if (open.value) {
    position()
    menu.value.querySelector('[aria-selected="true"],button')?.focus({ preventScroll: true })
    window.addEventListener('resize', close)
    document.addEventListener('scroll', outsideScroll, true)
  } else detach()
}
function outsideScroll(event) {
  if (!menu.value?.contains(event.target)) close()
}
function detach() {
  window.removeEventListener('resize', close)
  document.removeEventListener('scroll', outsideScroll, true)
}
function navigate(event) {
  const buttons = [...menu.value.querySelectorAll('button')]
  const delta = event.key === 'ArrowDown' ? 1 : -1
  buttons[(buttons.indexOf(document.activeElement) + delta + buttons.length) % buttons.length]?.focus()
}
function chooseByNumber(event) {
  if (!/^[1-9]$/.test(event.key)) return
  const option = props.options[Number(event.key) - 1]
  if (!option) return
  event.preventDefault()
  choose(option.value)
}
function choose(value) {
  close()
  trigger.value.focus()
  emit('choose', value)
}
onBeforeUnmount(detach)
</script>

<template>
  <div class="choice">
    <button ref="trigger" class="choice-trigger" type="button" :popovertarget="id" aria-haspopup="listbox" :aria-expanded="open">
      <i v-if="icon" :class="icon" aria-hidden="true"></i>
      {{ title }} <i class="ri-arrow-down-s-line" aria-hidden="true"></i>
    </button>
    <div :id="id" ref="menu" class="choice-popup" popover role="listbox" :aria-label="label"
      @toggle="toggle" @keydown.down.prevent="navigate" @keydown.up.prevent="navigate" @keydown="chooseByNumber">
      <button v-for="option in options" :key="option.value" type="button" role="option"
        :aria-selected="value === option.value" @click="choose(option.value)">
        <span>{{ option.label }}</span>
        <span class="choice-option-end">
          <kbd>{{ options.indexOf(option) + 1 }}</kbd>
          <i v-if="value === option.value" class="ri-check-line"></i>
        </span>
      </button>
    </div>
  </div>
</template>

<style scoped>
.choice-trigger, .choice-popup button {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 10px 14px;
  width: 100%;
  border: 0;
  border-radius: 10px;
  font: inherit;
  color: var(--color-text);
  background: var(--color-surface);
  cursor: pointer;
}
.choice-trigger {
  box-shadow: inset 0 0 0 1px var(--color-border);
}
.choice-popup {
  position: fixed;
  inset: auto;
  margin: 0;
  max-height: 45vh;
  overflow: auto;
  border: 1px solid var(--color-border);
  padding: 4px;
  border-radius: 13px;
  background: var(--color-surface);
  box-shadow: 0 8px 26px rgb(0 0 0 / .18);
}
.choice-popup button:hover, .choice-popup button:focus-visible, .choice-trigger:hover {
  background: color-mix(in srgb, var(--color-surface), var(--color-accent) 15%);
}
.choice-option-end {
  display: inline-flex;
  align-items: center;
  gap: 8px;
}
kbd {
  min-width: 20px;
  padding: 2px 5px;
  border-radius: 6px;
  background: rgba(var(--color-text-rgb), .08);
  color: var(--color-text-muted);
  font: inherit;
  font-size: .78em;
  text-align: center;
}
</style>
