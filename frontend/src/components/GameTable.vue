<script setup>
import { computed } from 'vue'
import Token from '@/components/Token.vue'
import defaultAvatarImage from '@/assets/image/avatar.png'

const TABLE_SEAT_COUNT = 12

const props = defineProps({
  members: {
    type: Array,
    default: () => [],
  },
  canTakeSeat: {
    type: Boolean,
    default: false,
  },
  takingSeat: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['take-seat'])

const tableSeats = computed(() => {
  const angleStep = (Math.PI * 2) / TABLE_SEAT_COUNT

  return Array.from({ length: TABLE_SEAT_COUNT }, (_, index) => {
    const angle = angleStep * index - Math.PI / 2

    return {
      id: index + 1,
      x: Math.cos(angle),
      y: Math.sin(angle),
    }
  })
})

function extractSeatNumber(tableSeat) {
  const value = String(tableSeat ?? '').trim().toLowerCase()
  if (!value) return null

  const seatMatch = value.match(/^seat[-_\s]?(\d+)$/)
  const numericMatch = value.match(/^(\d+)$/)
  const seatString = seatMatch?.[1] ?? numericMatch?.[1] ?? null
  if (!seatString) return null

  const parsed = Number(seatString)
  if (!Number.isInteger(parsed) || parsed < 1 || parsed > TABLE_SEAT_COUNT) {
    return null
  }

  return parsed
}

function cssImageUrl(source) {
  const value = String(source ?? '').trim()
  if (!value) return ''
  return `url("${value.replace(/"/g, '\\"')}")`
}

const membersBySeat = computed(() => {
  const mappedMembers = new Map()

  props.members.forEach((member) => {
    if (!member || typeof member !== 'object') return

    const seatNumber = extractSeatNumber(member.table_seat)
    if (seatNumber === null) return

    if (!mappedMembers.has(seatNumber)) {
      mappedMembers.set(seatNumber, member)
    }
  })

  return mappedMembers
})

function seatMember(seatId) {
  return membersBySeat.value.get(seatId) ?? null
}

function seatLabel(seatId) {
  const member = seatMember(seatId)
  const memberName = String(member?.name ?? '').trim()
  if (memberName) return memberName

  return `Место ${seatId}`
}

function isSeatOccupied(seatId) {
  return Boolean(seatMember(seatId))
}

function isSeatClickable(seatId) {
  return props.canTakeSeat && !props.takingSeat && !isSeatOccupied(seatId)
}

function handleSeatClick(seatId) {
  if (!isSeatClickable(seatId)) return
  emit('take-seat', seatId)
}

function tableSeatStyle(seat) {
  const member = seatMember(seat.id)
  let top = 'auto'
  let bottom = '-16px'
  let background = 'var(--seat-image-1)'
  let transform = 'none'
  let seatFilter = 'none'
  let nameBg = 'linear-gradient(to top, rgba(var(--color-surface-2-rgb), 1) 0%, rgba(var(--color-surface-2-rgb), 0.7) 60%, rgba(var(--color-surface-2-rgb), 0) 100%)'
  let namePaddingTop = '10px'
  let namePaddingBottom = '0'

  if (seat.y <= -0.3) {
    top = '-16px'
    bottom = 'auto'
    namePaddingTop = '0'
    namePaddingBottom = '10px'
    nameBg = 'linear-gradient(to bottom, rgba(var(--color-surface-2-rgb), 1) 0%, rgba(var(--color-surface-2-rgb), 0.7) 60%, rgba(var(--color-surface-2-rgb), 0) 100%)'
  }

  if (seat.y.toFixed(1) === '-1.0' && seat.x.toFixed(1) === '0.0') {
    background = 'var(--seat-image-1)'
  } else if (seat.y < 0 && seat.x > -1 && seat.x < 0) {
    background = 'var(--seat-image-2)'
  } else if (seat.y < 0 && seat.x < 1 && seat.x > 0) {
    background = 'var(--seat-image-2)'
    transform = 'scale(-1, 1)'
  } else if (seat.y.toFixed(1) === '0.0' && seat.x.toFixed(1) === '-1.0') {
    background = 'var(--seat-image-3)'
  } else if (seat.y.toFixed(1) === '0.0' && seat.x.toFixed(1) === '1.0') {
    background = 'var(--seat-image-3)'
    transform = 'scale(-1, 1)'
  } else if (seat.y < 1 && seat.y > 0 && seat.x > -1 && seat.x < 0) {
    background = 'var(--seat-image-4)'
  } else if (seat.y < 1 && seat.y > 0 && seat.x > 0 && seat.x < 1) {
    background = 'var(--seat-image-4)'
    transform = 'scale(-1, 1)'
  } else if (seat.y.toFixed(1) === '1.0' && seat.x.toFixed(1) === '0.0') {
    background = 'var(--seat-image-5)'
  }

  if (member) {
    const avatarImage = cssImageUrl(member.avatar) || cssImageUrl(defaultAvatarImage)
    background = avatarImage
    transform = 'none'
    if (member.isOnline === false) {
      seatFilter = 'grayscale(0.95) saturate(0.55) brightness(0.75)'
    }
  }

  return {
    '--seat-x': seat.x.toFixed(6),
    '--seat-y': seat.y.toFixed(6),
    '--seat-top': top,
    '--seat-bottom': bottom,
    '--seat-background': background,
    '--seat-transform': transform,
    '--seat-name-bg': nameBg,
    '--seat-name-padding-top': namePaddingTop,
    '--seat-name-padding-bottom': namePaddingBottom,
    '--seat-filter': seatFilter,
    '--token-size': '9vh',
  }
}
</script>

<template>
  <section class="table-canvas">
    <div class="table-ring" :aria-label="`Игровой стол на ${TABLE_SEAT_COUNT} мест`">
      <div
        v-for="seat in tableSeats"
        :key="`table-token-${seat.id}`"
        class="table-token"
        :style="tableSeatStyle(seat)"
      >
        <Token class="table-seat-token" :aria-label="`Место ${seat.id}`" />
      </div>

      <div
        v-for="seat in tableSeats"
        :key="`table-player-${seat.id}`"
        class="table-player"
        :class="{
          'is-clickable': isSeatClickable(seat.id),
          'is-occupied': isSeatOccupied(seat.id),
          'is-offline': seatMember(seat.id)?.isOnline === false,
        }"
        :style="tableSeatStyle(seat)"
        @click="handleSeatClick(seat.id)"
      >
        <div class="table-player-avatar">
          <div class="avatar"></div>
          <p>{{ seatLabel(seat.id) }}</p>
          <i
            v-if="seatMember(seat.id)?.isOnline === false"
            class="table-player-status-icon ri-wifi-off-line"
            aria-hidden="true"
          ></i>
        </div>
      </div>
    </div>
  </section>
</template>

<style scoped lang="scss" src="@/assets/scss/components/game-table.scss"></style>
