<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'

const props = defineProps({
  versions: { type: Array, default: () => [] },
  modelValue: { type: [Number, String], default: null },
  compact: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
})

const emit = defineEmits(['update:modelValue', 'select'])
const root = ref(null)
const menu = ref(null)
const open = ref(false)
const menuPosition = ref({ top: 0, left: 0 })
const sortedVersions = computed(() => [...props.versions].sort((a, b) => Number(b.version) - Number(a.version)))
const activeVersion = computed(() => sortedVersions.value.find((version) => Number(version.id) === Number(props.modelValue)) || sortedVersions.value[0] || null)

function closeOnOutsideClick(event) {
  if (root.value?.contains(event.target) || menu.value?.contains(event.target)) return
  open.value = false
}

function handleKeydown(event) {
  if (event.key === 'Escape') open.value = false
}

function closeOnPageScroll(event) {
  if (!menu.value?.contains(event.target)) open.value = false
}

function choose(version) {
  emit('update:modelValue', Number(version.id))
  emit('select', version)
  open.value = false
}

async function positionMenu() {
  if (!open.value) return
  await nextTick()
  const trigger = root.value?.querySelector('.script-version-trigger')
  const popup = menu.value
  if (!trigger || !popup) return

  const rect = trigger.getBoundingClientRect()
  const popupRect = popup.getBoundingClientRect()
  const margin = 12
  const left = Math.max(margin, Math.min(rect.right - popupRect.width, window.innerWidth - popupRect.width - margin))
  const popupGap = 12
  const below = rect.bottom + popupGap
  const top = below + popupRect.height <= window.innerHeight - margin
    ? below
    : Math.max(margin, rect.top - popupRect.height - popupGap)
  menuPosition.value = { top, left }
}

function toggleMenu() {
  if (props.disabled) return
  open.value = !open.value
  if (open.value) void positionMenu()
}

function formatDate(value) {
  if (!value) return ''
  const date = new Date(value)
  return Number.isNaN(date.getTime())
    ? ''
    : new Intl.DateTimeFormat('ru', { day: 'numeric', month: 'short', year: 'numeric' }).format(date)
}

function shortenNote(value) {
  const note = String(value || '').trim() || 'Изменения не описаны'
  const limit = 96
  return note.length > limit ? `${note.slice(0, limit).trimEnd()}…` : note
}

onMounted(() => {
  document.addEventListener('pointerdown', closeOnOutsideClick)
  document.addEventListener('keydown', handleKeydown)
  window.addEventListener('resize', positionMenu)
  window.addEventListener('scroll', closeOnPageScroll, true)
})

onBeforeUnmount(() => {
  document.removeEventListener('pointerdown', closeOnOutsideClick)
  document.removeEventListener('keydown', handleKeydown)
  window.removeEventListener('resize', positionMenu)
  window.removeEventListener('scroll', closeOnPageScroll, true)
})
</script>

<template>
  <div v-if="sortedVersions.length" ref="root" class="script-version-select" :class="{ 'is-compact': compact, 'is-open': open }">
    <button
      type="button"
      class="script-version-trigger"
      :disabled="disabled"
      aria-haspopup="listbox"
      :aria-expanded="open"
      @click.stop="toggleMenu"
    >
      <i class="ri-git-branch-line" aria-hidden="true"></i>
      <span>{{ compact ? `v${activeVersion?.version}` : `Версия ${activeVersion?.version}` }}</span>
      <i class="ri-arrow-down-s-line script-version-chevron" aria-hidden="true"></i>
    </button>

    <Teleport to="body">
      <Transition name="script-version-menu">
        <div v-if="open" ref="menu" class="script-version-popup" :style="{ top: `${menuPosition.top}px`, left: `${menuPosition.left}px` }">
          <div class="script-version-options" role="listbox" aria-label="Версия сценария">
            <button
              v-for="(version, index) in sortedVersions"
              :key="version.id"
              type="button"
              class="script-version-option"
              :class="{ 'is-selected': Number(version.id) === Number(activeVersion?.id) }"
              role="option"
              :aria-selected="Number(version.id) === Number(activeVersion?.id)"
              @click.stop="choose(version)"
            >
              <span class="script-version-option-heading">
                <strong>Версия {{ version.version }}</strong>
                <span v-if="index === 0" class="script-version-latest">Последняя</span>
              </span>
              <time v-if="version.created_at" :datetime="version.created_at">{{ formatDate(version.created_at) }}</time>
              <span class="script-version-note">{{ shortenNote(version.change_note || (Number(version.version) === 1 ? 'Первая версия сценария' : 'Изменения не описаны')) }}</span>
            </button>
          </div>
        </div>
      </Transition>
    </Teleport>
  </div>
</template>

<style scoped lang="scss" src="@/assets/scss/components/script-version-select.scss"></style>
