<script setup>
import { computed, onBeforeUnmount, onMounted } from 'vue'
import defaultAvatarImage from '@/assets/image/avatar.png'
import lightDefaultAvatarImage from '@/assets/image/avatar-white.png'
import { getTableSeatNumber } from '@/lib/tableSeatNumber'
import { useThemeStore } from '@/stores/theme'

const props = defineProps({
  seatIds: { type: Array, default: () => [] },
  members: {
    type: Array,
    default: () => [],
  },
})

const emit = defineEmits(['close'])
const themeStore = useThemeStore()
const themedDefaultAvatarImage = computed(() => (
  themeStore.activeTheme.mode === 'light' ? lightDefaultAvatarImage : defaultAvatarImage
))

function closeModal() {
  emit('close')
}

function extractSeatNumber(tableSeat) {
  const value = String(tableSeat ?? '').trim().toLowerCase()
  const matched = value.match(/^seat[-_\s]?(\d+)$/)
  if (!matched) return null

  const parsedNumber = Number(matched[1])
  return Number.isFinite(parsedNumber) ? parsedNumber : null
}

function seatOrder(tableSeat) {
  const value = String(tableSeat ?? '').trim().toLowerCase()
  if (value === 'storyteller') return -1

  const number = extractSeatNumber(value)
  if (number !== null) return getTableSeatNumber(props.seatIds, number)

  return Number.MAX_SAFE_INTEGER
}

function formatSeatLabel(tableSeat) {
  const value = String(tableSeat ?? '').trim()
  if (!value) return 'Зритель'

  if (value.toLowerCase() === 'storyteller') {
    return 'Рассказчик'
  }

  const number = extractSeatNumber(value)
  if (number !== null) {
    return `Место ${getTableSeatNumber(props.seatIds, number)}`
  }

  return 'Зритель'
}

function isSpectator(tableSeat) {
  const value = String(tableSeat ?? '').trim().toLowerCase()
  if (!value) return true
  if (value === 'storyteller') return false
  return extractSeatNumber(value) === null
}

const sortedMembers = computed(() =>
  [...props.members]
    .filter((member) => member && typeof member === 'object')
    .map((member, index) => ({
      key: member.id ?? `member-${index}`,
      name: String(member.name ?? 'Игрок'),
      avatar:
        typeof member.avatar === 'string' && member.avatar.trim().length > 0
          ? member.avatar.trim()
          : themedDefaultAvatarImage.value,
      isOnline: member.isOnline !== false,
      seatLabel: formatSeatLabel(member.table_seat),
      order: seatOrder(member.table_seat),
      isSpectator: isSpectator(member.table_seat),
    }))
    .sort((left, right) => {
      if (left.order !== right.order) return left.order - right.order
      return left.name.localeCompare(right.name, 'ru')
    }),
)

function handleEscape(event) {
  if (event.key === 'Escape') {
    closeModal()
  }
}

function handleAvatarError(event) {
  const imageElement = event?.target
  if (!(imageElement instanceof HTMLImageElement)) {
    return
  }

  imageElement.src = themedDefaultAvatarImage.value
}

onMounted(() => {
  window.addEventListener('keydown', handleEscape)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleEscape)
})
</script>

<template>
  <div class="participants-modal-backdrop" @click.self="closeModal">
    <section class="participants-modal" role="dialog" aria-modal="true" aria-label="Участники стола">
      <header class="participants-modal-header">
        <h3>Участники стола</h3>

        <button type="button" class="participants-modal-close" aria-label="Закрыть список участников" @click="closeModal">
          <i class="ri-close-line" aria-hidden="true"></i>
        </button>
      </header>

      <div class="participants-modal-body">
        <ul v-if="sortedMembers.length > 0" class="participants-list">
          <li
            v-for="member in sortedMembers"
            :key="member.key"
            class="participant-item"
            :class="{ 'is-spectator': member.isSpectator, 'is-offline': !member.isOnline }"
          >
            <div class="participant-avatar-wrap">
              <img
              class="participant-avatar"
              :src="member.avatar"
              :alt="`Аватар игрока ${member.name}`"
                @error="handleAvatarError"
              />
              <i
                v-if="!member.isOnline"
                class="participant-avatar-offline ri-wifi-off-line"
                aria-hidden="true"
              ></i>
            </div>

            <div class="participant-meta">
              <strong>{{ member.name }}</strong>
              <span>{{ member.seatLabel }}</span>
            </div>
          </li>
        </ul>

        <p v-else class="participants-empty">На столе пока нет участников.</p>
      </div>
    </section>
  </div>
</template>

<style scoped lang="scss" src="@/assets/scss/components/participants-modal.scss"></style>
