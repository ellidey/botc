<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import Token from '@/components/Token.vue'
import defaultAvatarImage from '@/assets/image/avatar.png'

const DEFAULT_TABLE_SEAT_IDS = Array.from({ length: 12 }, (_, index) => index + 1)
const MAX_VISIBLE_TABLE_SEAT_COUNT = 20
const MAX_SELECTABLE_TABLE_SEAT_COUNT = 12

const props = defineProps({
  members: {
    type: Array,
    default: () => [],
  },
  seatIds: {
    type: Array,
    default: () => Array.from({ length: 12 }, (_, index) => index + 1),
  },
  canTakeSeat: {
    type: Boolean,
    default: false,
  },
  takingSeat: {
    type: Boolean,
    default: false,
  },
  canManageSeats: {
    type: Boolean,
    default: false,
  },
  managingSeats: {
    type: Boolean,
    default: false,
  },
  currentUserId: {
    type: Number,
    default: 0,
  },
  currentUserTableSeat: {
    type: String,
    default: '',
  },
  neighborSeatIds: {
    type: Array,
    default: () => [],
  },
})

const emit = defineEmits(['take-seat', 'remove-seat', 'occupied-seat-action'])

const tableCanvasRef = ref(null)
const seatContextMenuRef = ref(null)
const seatContextMenu = ref(null)
const SEAT_CONTEXT_MENU_BASE_HEIGHT = 12
const SEAT_CONTEXT_MENU_ITEM_HEIGHT = 34
const SEAT_CONTEXT_MENU_MARGIN = 8

function normalizeSeatId(value) {
  const parsed = Number(value)
  if (!Number.isInteger(parsed)) {
    return null
  }

  if (parsed < 1 || parsed > MAX_VISIBLE_TABLE_SEAT_COUNT) {
    return null
  }

  return parsed
}

function normalizeSeatIds(values) {
  if (!Array.isArray(values)) {
    return [...DEFAULT_TABLE_SEAT_IDS]
  }

  const uniqueSeatIds = new Set()

  values.forEach((value) => {
    const seatId = normalizeSeatId(value)
    if (seatId !== null) {
      uniqueSeatIds.add(seatId)
    }
  })

  return [...uniqueSeatIds].sort((left, right) => left - right)
}

const configuredSeatIds = computed(() => normalizeSeatIds(props.seatIds))

const occupiedSeatNumbers = computed(() => {
  const seatNumbers = []

  props.members.forEach((member) => {
    if (!member || typeof member !== 'object') return

    const seatNumber = extractSeatNumber(member.table_seat)
    if (seatNumber === null || seatNumbers.includes(seatNumber)) return

    seatNumbers.push(seatNumber)
  })

  return seatNumbers.sort((left, right) => left - right)
})

const renderedSeatIds = computed(() => {
  const mergedSeatIds = [...configuredSeatIds.value]
  const seenSeatIds = new Set(mergedSeatIds)

  occupiedSeatNumbers.value.forEach((seatId) => {
    if (seenSeatIds.has(seatId)) return
    mergedSeatIds.push(seatId)
    seenSeatIds.add(seatId)
  })

  return mergedSeatIds.sort((left, right) => left - right)
})

const renderedSeatCount = computed(() => renderedSeatIds.value.length)
const configuredSeatIdSet = computed(() => new Set(configuredSeatIds.value))
const normalizedCurrentUserId = computed(() => {
  const userId = Number(props.currentUserId)
  return Number.isInteger(userId) && userId > 0 ? userId : null
})
const currentUserSeatNumber = computed(() => extractSeatNumber(props.currentUserTableSeat))
const neighborSeatIdSet = computed(() => new Set(normalizeSeatIds(props.neighborSeatIds)))

const tableSeats = computed(() => {
  const seatIds = renderedSeatIds.value
  const seatCount = seatIds.length
  if (seatCount <= 0) {
    return []
  }

  const angleStep = (Math.PI * 2) / seatCount

  return seatIds.map((seatId, index) => {
    const angle = angleStep * index - Math.PI / 2

    return {
      id: seatId,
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
  if (!Number.isInteger(parsed) || parsed < 1 || parsed > MAX_VISIBLE_TABLE_SEAT_COUNT) {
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
  return (
    props.canTakeSeat &&
    !props.takingSeat &&
    configuredSeatIdSet.value.has(seatId) &&
    seatId <= MAX_SELECTABLE_TABLE_SEAT_COUNT &&
    !isSeatOccupied(seatId)
  )
}

function canOpenEmptySeatContextMenu(seatId) {
  return (
    props.canManageSeats &&
    !props.managingSeats &&
    configuredSeatIdSet.value.has(seatId) &&
    !isSeatOccupied(seatId)
  )
}

function occupiedSeatContextMenuItems(seatId) {
  const member = seatMember(seatId)
  if (!member || typeof member !== 'object') {
    return []
  }

  const targetUserId = Number(member.id)
  const ownUserId = normalizedCurrentUserId.value
  if (!Number.isInteger(targetUserId) || targetUserId < 1 || (ownUserId !== null && targetUserId === ownUserId)) {
    return []
  }

  if (props.managingSeats) {
    return []
  }

  if (props.canManageSeats) {
    return [
      { key: 'message', label: 'Написать сообщение', icon: 'ri-chat-1-line' },
      { key: 'call', label: 'Позвонить', icon: 'ri-phone-line' },
      { key: 'release-seat', label: 'Освободить место', icon: 'ri-user-unfollow-line', variant: 'danger' },
    ]
  }

  const ownSeatId = currentUserSeatNumber.value
  if (!Number.isInteger(ownSeatId) || ownSeatId < 1) {
    return []
  }

  const actions = [{ key: 'request-call', label: 'Запросить звонок', icon: 'ri-phone-line' }]
  if (neighborSeatIdSet.value.has(seatId)) {
    actions.unshift({ key: 'message', label: 'Написать сообщение', icon: 'ri-chat-1-line' })
  }

  return actions
}

function seatContextMenuItems(seatId) {
  if (isSeatOccupied(seatId)) {
    return occupiedSeatContextMenuItems(seatId)
  }

  if (!canOpenEmptySeatContextMenu(seatId)) {
    return []
  }

  return [
    { key: 'remove-seat', label: 'Удалить место', icon: 'ri-delete-bin-6-line', variant: 'danger' },
  ]
}

function canOpenSeatContextMenu(seatId) {
  return seatContextMenuItems(seatId).length > 0
}

function closeSeatContextMenu() {
  seatContextMenu.value = null
}

function clampMenuPosition(value, min, max) {
  return Math.min(Math.max(value, min), max)
}

function openSeatContextMenu(event, seatId) {
  const items = seatContextMenuItems(seatId)
  if (items.length === 0) {
    closeSeatContextMenu()
    return
  }

  const canvasElement = tableCanvasRef.value
  if (!canvasElement) {
    return
  }

  const rect = canvasElement.getBoundingClientRect()
  const rawLeft = Number(event?.clientX ?? 0) - rect.left
  const rawTop = Number(event?.clientY ?? 0) - rect.top

  const menuHeight = SEAT_CONTEXT_MENU_BASE_HEIGHT + (items.length * SEAT_CONTEXT_MENU_ITEM_HEIGHT)
  const maxLeft = Math.max(SEAT_CONTEXT_MENU_MARGIN, rect.width - 176 - SEAT_CONTEXT_MENU_MARGIN)
  const maxTop = Math.max(SEAT_CONTEXT_MENU_MARGIN, rect.height - menuHeight - SEAT_CONTEXT_MENU_MARGIN)

  seatContextMenu.value = {
    seatId,
    kind: isSeatOccupied(seatId) ? 'occupied' : 'empty',
    items,
    left: clampMenuPosition(rawLeft, SEAT_CONTEXT_MENU_MARGIN, maxLeft),
    top: clampMenuPosition(rawTop, SEAT_CONTEXT_MENU_MARGIN, maxTop),
  }

  nextTick(() => {
    const canvasElementNext = tableCanvasRef.value
    const menuElement = seatContextMenuRef.value
    const openMenu = seatContextMenu.value
    if (!canvasElementNext || !menuElement || !openMenu || Number(openMenu.seatId) !== Number(seatId)) {
      return
    }

    const canvasRect = canvasElementNext.getBoundingClientRect()
    const menuRect = menuElement.getBoundingClientRect()
    const measuredMaxLeft = Math.max(
      SEAT_CONTEXT_MENU_MARGIN,
      canvasRect.width - menuRect.width - SEAT_CONTEXT_MENU_MARGIN,
    )
    const measuredMaxTop = Math.max(
      SEAT_CONTEXT_MENU_MARGIN,
      canvasRect.height - menuRect.height - SEAT_CONTEXT_MENU_MARGIN,
    )

    seatContextMenu.value = {
      ...openMenu,
      left: clampMenuPosition(rawLeft, SEAT_CONTEXT_MENU_MARGIN, measuredMaxLeft),
      top: clampMenuPosition(rawTop, SEAT_CONTEXT_MENU_MARGIN, measuredMaxTop),
    }
  })
}

function handleSeatClick(event, seatId) {
  if (isSeatClickable(seatId)) {
    closeSeatContextMenu()
    emit('take-seat', seatId)
    return
  }

  if (canOpenSeatContextMenu(seatId)) {
    openSeatContextMenu(event, seatId)
    return
  }

  closeSeatContextMenu()
}

function handleSeatContextMenu(event, seatId) {
  event.preventDefault()

  if (!canOpenSeatContextMenu(seatId)) {
    closeSeatContextMenu()
    return
  }

  openSeatContextMenu(event, seatId)
}

function handleSeatContextAction(actionKey) {
  const action = String(actionKey ?? '').trim()
  if (!action) {
    closeSeatContextMenu()
    return
  }

  const seatId = Number(seatContextMenu.value?.seatId)
  if (!Number.isInteger(seatId) || seatId < 1) {
    closeSeatContextMenu()
    return
  }

  const member = seatMember(seatId)
  closeSeatContextMenu()

  if (action === 'remove-seat') {
    emit('remove-seat', seatId)
    return
  }

  if (!member || typeof member !== 'object') {
    return
  }

  emit('occupied-seat-action', {
    action,
    seatId,
    member,
  })
}

function handleGlobalPointerDown(event) {
  if (!seatContextMenu.value) {
    return
  }

  const target = event.target
  if (!(target instanceof Element)) {
    closeSeatContextMenu()
    return
  }

  if (target.closest('.table-seat-context-menu')) {
    return
  }

  closeSeatContextMenu()
}

function handleGlobalKeyDown(event) {
  if (event.key === 'Escape') {
    closeSeatContextMenu()
  }
}

watch(
  [
    configuredSeatIds,
    () => props.members,
    () => props.managingSeats,
    () => props.currentUserId,
    () => props.currentUserTableSeat,
    () => props.neighborSeatIds,
  ],
  () => {
    const openSeatId = Number(seatContextMenu.value?.seatId)
    if (!Number.isInteger(openSeatId)) {
      return
    }

    if (!canOpenSeatContextMenu(openSeatId)) {
      closeSeatContextMenu()
    }
  },
  { deep: true },
)

onMounted(() => {
  window.addEventListener('pointerdown', handleGlobalPointerDown)
  window.addEventListener('keydown', handleGlobalKeyDown)
})

onBeforeUnmount(() => {
  window.removeEventListener('pointerdown', handleGlobalPointerDown)
  window.removeEventListener('keydown', handleGlobalKeyDown)
})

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
    '--token-size': '10vh',
    '--seat-count': tableSeats.value.length
  }
}
</script>

<template>
  <section ref="tableCanvasRef" class="table-canvas">
    <div class="table-ring" :aria-label="`Игровой стол на ${renderedSeatCount} мест`">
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
          'is-seat-manageable': canOpenSeatContextMenu(seat.id),
          'is-seat-menu-open': seatContextMenu?.seatId === seat.id,
          'is-occupied': isSeatOccupied(seat.id),
          'is-offline': seatMember(seat.id)?.isOnline === false,
        }"
        :style="tableSeatStyle(seat)"
        @click="handleSeatClick($event, seat.id)"
        @contextmenu="handleSeatContextMenu($event, seat.id)"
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

    <div
      v-if="seatContextMenu"
      ref="seatContextMenuRef"
      class="table-seat-context-menu"
      :style="{ left: `${seatContextMenu.left}px`, top: `${seatContextMenu.top}px` }"
      @click.stop
      @contextmenu.prevent
    >
      <button
        v-for="item in seatContextMenu.items"
        :key="item.key"
        type="button"
        class="table-seat-context-button"
        :class="{ 'is-danger': item.variant === 'danger' }"
        :disabled="managingSeats"
        @click="handleSeatContextAction(item.key)"
      >
        <i :class="item.icon" aria-hidden="true"></i>
        <span>{{ item.label }}</span>
      </button>
    </div>
  </section>
</template>

<style scoped lang="scss" src="@/assets/scss/components/game-table.scss"></style>
