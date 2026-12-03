<script setup>
import { computed, nextTick, onBeforeUnmount, ref, useId, watch } from 'vue'
import api from '@/lib/api'

const props = defineProps({
  resource: String,
  labelField: String,
  label: String,
  inputId: String,
  required: Boolean,
  placeholder: { type: String, default: 'Выбрать запись' },
})
const value = defineModel()
const id = useId()
const trigger = ref(null)
const panel = ref(null)
const search = ref(null)
const selected = ref(null)
const query = ref('')
const choices = ref([])
const open = ref(false)
const loading = ref(false)
const failed = ref(false)
const icon = computed(() => ({
  users: 'ri-user-line', rooms: 'ri-gamepad-line', scripts: 'ri-book-open-line',
})[props.resource])

watch([value, () => props.resource], async ([key], _, cleanup) => {
  if (!key) {
    selected.value = null
    return
  }
  if (selected.value?.id === key) return
  const controller = new AbortController()
  cleanup(() => controller.abort())
  selected.value = { id: key }
  try {
    const { data } = await api.get('/admin/resources/' + props.resource + '/' + key, { signal: controller.signal })
    if (!controller.signal.aborted) selected.value = { ...data, id: key }
  } catch { /* Keep the saved ID visible when its name is unavailable. */ }
}, { immediate: true })

watch([query, open], ([text, visible], _, cleanup) => {
  if (!visible) return
  const controller = new AbortController()
  failed.value = false
  loading.value = true
  choices.value = []
  const timer = setTimeout(async () => {
    try {
      const { data } = await api.get('/admin/resources/' + props.resource, {
        params: { search: text }, signal: controller.signal,
      })
      if (!controller.signal.aborted) choices.value = data.data
    } catch { if (!controller.signal.aborted) failed.value = true }
    finally { if (!controller.signal.aborted) loading.value = false }
  }, 120)
  cleanup(() => {
    clearTimeout(timer)
    controller.abort()
  })
})
function position() {
  const box = trigger.value.getBoundingClientRect()
  const menu = panel.value
  menu.style.width = Math.min(Math.max(245, box.width), window.innerWidth - 24) + 'px'
  menu.style.left = Math.max(12, Math.min(box.left, window.innerWidth - menu.offsetWidth - 12)) + 'px'
  const above = box.top > window.innerHeight - box.bottom && box.bottom + 300 > window.innerHeight
  menu.style.top = above ? 'auto' : box.bottom + 5 + 'px'
  menu.style.bottom = above ? window.innerHeight - box.top + 5 + 'px' : 'auto'
  menu.style.maxHeight = Math.max(80, (above ? box.top : window.innerHeight - box.bottom) - 17) + 'px'
}
function detach() {
  window.removeEventListener('resize', position)
  window.removeEventListener('scroll', position, true)
}
async function toggle(event) {
  detach()
  open.value = event.newState === 'open'
  if (!open.value) return
  query.value = ''
  position()
  await nextTick()
  search.value?.focus({ preventScroll: true })
  window.addEventListener('resize', position)
  window.addEventListener('scroll', position, true)
}
function choose(item) {
  selected.value = item
  value.value = item?.id ?? null
  panel.value.hidePopover()
  trigger.value.focus({ preventScroll: true })
}
function move(step) {
  const items = [...panel.value.querySelectorAll('[role="option"]')]
  if (!items.length) return
  const index = items.indexOf(document.activeElement)
  items[(index < 0 ? (step > 0 ? 0 : items.length - 1) : (index + step + items.length) % items.length)].focus()
}
onBeforeUnmount(detach)
</script>

<template>
  <div class="admin-relation">
    <button :id="inputId" ref="trigger" class="relation-trigger" type="button" :popovertarget="id"
      aria-haspopup="dialog" :aria-expanded="open" :aria-label="[label, selected?.[labelField] || placeholder].join(', ')">
      <i :class="icon" aria-hidden="true"></i>
      <span>{{ selected?.[labelField] || (value ? '#' + value : placeholder) }}</span>
      <i class="ri-arrow-down-s-line" aria-hidden="true"></i>
    </button>
    <div :id="id" ref="panel" class="relation-panel" popover role="dialog" :aria-label="label"
      @toggle="toggle" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)">
      <div class="relation-search">
        <i class="ri-search-line" aria-hidden="true"></i>
        <input ref="search" v-model="query" type="search" aria-label="Поиск записи" placeholder="Поиск по названию или ID" @keydown.enter.prevent="move(1)">
      </div>
      <div class="relation-results" role="listbox" :aria-label="label">
        <button v-if="!required && !query" type="button" role="option" :aria-selected="!value" @click="choose(null)">
          <span>{{ placeholder }}</span><i v-if="!value" class="ri-check-line"></i>
        </button>
        <button v-for="item in choices" :key="item.id" type="button" role="option" :aria-selected="value === item.id" @click="choose(item)">
          <span>{{ item[labelField] }}</span><small>#{{ item.id }}</small>
          <i v-if="value === item.id" class="ri-check-line"></i>
        </button>
      </div>
      <small v-if="loading || failed || !choices.length" role="status">{{ loading ? 'Поиск…' : failed ? 'Не удалось загрузить список' : 'Записей нет' }}</small>
    </div>
  </div>
</template>
