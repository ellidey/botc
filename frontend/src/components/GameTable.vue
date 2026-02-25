<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import HandRaiseIcon from '@/components/HandRaiseIcon.vue'
import Token from '@/components/Token.vue'
import clockSoundUrl from '@/assets/sound/clock.wav'
import defaultAvatarImage from '@/assets/image/avatar.png'
import nominationArrowMainImage from '@/assets/image/arrow-main.png'
import nominationArrowNominateImage from '@/assets/image/arrow-nomination.png'
import nominationArrowSecondaryImage from '@/assets/image/arrow-secondary.png'
import { playAudioElementWithVolume } from '@/lib/sound'
import { useSettingsStore } from '@/stores/settings'

const DEFAULT_TABLE_SEAT_IDS = Array.from({ length: 12 }, (_, index) => index + 1)
const MAX_VISIBLE_TABLE_SEAT_COUNT = 20
const MAX_SELECTABLE_TABLE_SEAT_COUNT = 12
const NOMINATION_TOKEN_FLIP_ANIMATION_MS = 500
const NOMINATION_TOKEN_FLIP_STAGGER_MS = 50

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
  seatTokenRoles: {
    type: Object,
    default: () => ({}),
  },
  raisedHandUserIds: {
    type: Array,
    default: () => [],
  },
})

const emit = defineEmits(['take-seat', 'remove-seat', 'occupied-seat-action', 'seat-token-click'])
const settingsStore = useSettingsStore()

const tableCanvasRef = ref(null)
const seatContextMenuRef = ref(null)
const seatContextMenu = ref(null)
const nominationSelectionSourceSeatId = ref(null)
const activeNomination = ref(null)
const nominationCountdownSeconds = ref(0)
const nominationSweepSeatId = ref(null)
const nominationSweepRunning = ref(false)
const nominationSweepRotationDegrees = ref(null)
const nominationTokenFlipActive = ref(false)
const nominationTokenFlippingSeatIds = ref([])
const nominationTokenFlipDelayBySeatId = ref({})
const nominationTokenMaskedSeatIds = ref([])
const nominationMarkedSeatIds = ref([])
let nominationCountdownIntervalId = null
let nominationSweepIntervalId = null
let nominationTokenFlipTimeoutId = null
let nominationDeferredSweepTimeoutId = null
let nominationTokenMaskTimeoutIds = []
const nominationClockAudio = typeof Audio !== 'undefined' ? new Audio(clockSoundUrl) : null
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

function normalizeUserId(value) {
  const parsed = Number(value)
  return Number.isInteger(parsed) && parsed > 0 ? parsed : null
}

function normalizeUserIds(values) {
  if (!Array.isArray(values)) {
    return []
  }

  const uniqueUserIds = new Set()
  values.forEach((value) => {
    const userId = normalizeUserId(value)
    if (userId !== null) {
      uniqueUserIds.add(userId)
    }
  })

  return [...uniqueUserIds]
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
const raisedHandUserIdSet = computed(() => new Set(normalizeUserIds(props.raisedHandUserIds)))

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

const tableSeatById = computed(() => {
  const mappedSeats = new Map()
  tableSeats.value.forEach((seat) => {
    if (!seat || typeof seat !== 'object') return
    mappedSeats.set(Number(seat.id), seat)
  })
  return mappedSeats
})

const nominationSelectionActive = computed(() => {
  const seatId = Number(nominationSelectionSourceSeatId.value)
  return Number.isInteger(seatId) && seatId > 0 && !activeNomination.value
})

const nominationActive = computed(() => {
  const nominatorSeatId = Number(activeNomination.value?.nominatorSeatId)
  const nomineeSeatId = Number(activeNomination.value?.nomineeSeatId)

  return (
    Number.isInteger(nominatorSeatId) &&
    nominatorSeatId > 0 &&
    Number.isInteger(nomineeSeatId) &&
    nomineeSeatId > 0 &&
    nominatorSeatId !== nomineeSeatId
  )
})

const nominationParticipantSeatIds = computed(() => {
  if (!nominationActive.value) {
    return new Set()
  }

  return new Set([
    Number(activeNomination.value.nominatorSeatId),
    Number(activeNomination.value.nomineeSeatId),
  ])
})

const nominationCountdownActive = computed(() => nominationCountdownSeconds.value > 0)

const nominationMainArrowSeatId = computed(() => {
  const sweepingSeatId = Number(nominationSweepSeatId.value)
  if (Number.isInteger(sweepingSeatId) && sweepingSeatId > 0) {
    return sweepingSeatId
  }

  return Number(activeNomination.value?.nomineeSeatId ?? 0)
})

function normalizeRotationDegrees(value) {
  const normalized = Number(value)
  if (!Number.isFinite(normalized)) {
    return 0
  }

  return ((normalized % 360) + 360) % 360
}

function seatArrowRotationDegrees(seat) {
  if (!seat || typeof seat !== 'object') {
    return 0
  }

  const angleDegrees = (Math.atan2(Number(seat.y ?? 0), Number(seat.x ?? 0)) * 180) / Math.PI
  return normalizeRotationDegrees(angleDegrees + 90)
}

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

function memberHasRaisedHand(member) {
  if (!member || typeof member !== 'object') {
    return false
  }

  return Boolean(member.handRaised || member.hand_raised || member.isHandRaised)
}

function isSeatRaisedHandVisible(seatId) {
  const member = seatMember(seatId)
  if (!member) {
    return false
  }

  const memberUserId = normalizeUserId(member.id)
  if (memberUserId !== null && raisedHandUserIdSet.value.has(memberUserId)) {
    return true
  }

  return memberHasRaisedHand(member)
}

function seatTokenRole(seatId) {
  const role = props.seatTokenRoles?.[seatId]
  return role && typeof role === 'object' ? role : null
}

function seatTokenAriaLabel(seatId) {
  const roleName = String(seatTokenRole(seatId)?.name ?? '').trim()
  if (roleName) {
    return `Роль места ${seatId}: ${roleName}. Изменить роль`
  }

  return `Выбрать роль для места ${seatId}`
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

function canStartNominationFromSeat(seatId) {
  const normalizedSeatId = normalizeSeatId(seatId)
  return (
    props.canManageSeats &&
    !props.managingSeats &&
    normalizedSeatId !== null &&
    tableSeatById.value.has(normalizedSeatId)
  )
}

function isNominationSourceSeat(seatId) {
  const currentSeatId = Number(seatId)
  if (!Number.isInteger(currentSeatId) || currentSeatId < 1) {
    return false
  }

  if (nominationActive.value) {
    return Number(activeNomination.value?.nominatorSeatId) === currentSeatId
  }

  return Number(nominationSelectionSourceSeatId.value) === currentSeatId
}

function isNominationTargetSeat(seatId) {
  if (!nominationActive.value) {
    return false
  }

  return Number(activeNomination.value?.nomineeSeatId) === Number(seatId)
}

function isNominationDimmedSeat(seatId) {
  return nominationActive.value && !nominationParticipantSeatIds.value.has(Number(seatId))
}

function isNominationMarkedSeat(seatId) {
  const normalizedSeatId = Number(seatId)
  if (!Number.isInteger(normalizedSeatId) || normalizedSeatId < 1) {
    return false
  }

  return nominationMarkedSeatIds.value.includes(normalizedSeatId)
}

function isNominationTokenMasked(seatId) {
  const normalizedSeatId = Number(seatId)
  if (!Number.isInteger(normalizedSeatId) || normalizedSeatId < 1) {
    return false
  }

  return nominationTokenMaskedSeatIds.value.includes(normalizedSeatId)
}

const nominationClockVolumePercent = computed(() =>
  Number(settingsStore.nominationSweepVolumePercent ?? settingsStore.soundVolumePercent ?? 50),
)

function playNominationSweepClockForSeat(seatId) {
  const normalizedSeatId = Number(seatId)
  if (!Number.isInteger(normalizedSeatId) || normalizedSeatId < 1) {
    return
  }

  if (!(nominationClockAudio instanceof Audio)) {
    return
  }

  playAudioElementWithVolume(nominationClockAudio, nominationClockVolumePercent.value)
}

function isNominationTokenFlipping(seatId) {
  const normalizedSeatId = Number(seatId)
  if (!Number.isInteger(normalizedSeatId) || normalizedSeatId < 1) {
    return false
  }

  return nominationTokenFlippingSeatIds.value.includes(normalizedSeatId)
}

function shouldAnimateNominationToken(seatId) {
  return tableSeatById.value.has(Number(seatId))
}

function markNominationTokenMasked(seatId) {
  const normalizedSeatId = Number(seatId)
  if (!Number.isInteger(normalizedSeatId) || normalizedSeatId < 1) {
    return
  }

  if (nominationTokenMaskedSeatIds.value.includes(normalizedSeatId)) {
    return
  }

  nominationTokenMaskedSeatIds.value = [...nominationTokenMaskedSeatIds.value, normalizedSeatId]
}

function handleSeatTokenAnimationEnd(seatId, event) {
  const animationName = String(event?.animationName ?? '')
  if (!animationName.includes('token-seat-nomination-flip')) {
    return
  }

  const normalizedSeatId = Number(seatId)
  if (!Number.isInteger(normalizedSeatId) || normalizedSeatId < 1) {
    return
  }

  if (!nominationTokenFlippingSeatIds.value.includes(normalizedSeatId)) {
    return
  }

  if (!shouldAnimateNominationToken(seatId)) {
    return
  }

  nominationTokenFlippingSeatIds.value = nominationTokenFlippingSeatIds.value.filter(
    (id) => id !== normalizedSeatId,
  )
  markNominationTokenMasked(normalizedSeatId)
}

function seatTokenFlipDelayMs(seatId) {
  const delay = Number(nominationTokenFlipDelayBySeatId.value?.[seatId] ?? 0)
  if (!Number.isFinite(delay) || delay <= 0) {
    return '0ms'
  }

  return `${Math.round(delay)}ms`
}

function seatRaisedHandStyle(seat) {
  const x = Number(seat?.x ?? 0)
  const y = Number(seat?.y ?? 0)
  const vectorLength = Math.hypot(x, y) || 1
  const inwardDistance = 185
  const inwardX = (-x / vectorLength) * inwardDistance
  const inwardY = (-y / vectorLength) * inwardDistance
  const inwardAngleDegrees = (Math.atan2(-y, -x) * 180) / Math.PI

  return {
    '--raised-hand-offset-x': `${inwardX.toFixed(2)}px`,
    '--raised-hand-offset-y': `${inwardY.toFixed(2)}px`,
    '--raised-hand-offset-x-start': `${(inwardX * 0.34).toFixed(2)}px`,
    '--raised-hand-offset-y-start': `${(inwardY * 0.34).toFixed(2)}px`,
    '--raised-hand-rotation': `${(inwardAngleDegrees + 90).toFixed(2)}deg`,
    '--raised-hand-rotation-start': `${(inwardAngleDegrees + 108).toFixed(2)}deg`,
  }
}

function nominationSweepOrderedSeatIds() {
  if (!nominationActive.value) {
    return []
  }

  const nomineeSeatId = Number(activeNomination.value?.nomineeSeatId ?? 0)
  const ringSeatIds = tableSeats.value.map((seat) => Number(seat?.id ?? 0)).filter((seatId) => seatId > 0)
  if (ringSeatIds.length === 0) {
    return []
  }

  const startIndex = Math.max(0, ringSeatIds.indexOf(nomineeSeatId))
  const ordered = []

  for (let offset = 0; offset < ringSeatIds.length; offset += 1) {
    const seatId = ringSeatIds[(startIndex + offset) % ringSeatIds.length]
    ordered.push(seatId)
  }

  return ordered
}

const nominationSweepClockwiseRotations = computed(() => {
  const rotations = new Map()

  if (!nominationActive.value) {
    return rotations
  }

  const orderedSeatIds = nominationSweepOrderedSeatIds()
  let previousRotation = null

  orderedSeatIds.forEach((seatId) => {
    const seat = tableSeatById.value.get(Number(seatId))
    if (!seat) {
      return
    }

    let rotation = seatArrowRotationDegrees(seat)
    if (previousRotation !== null) {
      while (rotation <= previousRotation) {
        rotation += 360
      }
    }

    rotations.set(Number(seatId), rotation)
    previousRotation = rotation
  })

  return rotations
})

function showNominationTargetButton(seatId) {
  if (!nominationSelectionActive.value) {
    return false
  }

  const sourceSeatId = Number(nominationSelectionSourceSeatId.value)
  const targetSeatId = Number(seatId)
  if (!Number.isInteger(sourceSeatId) || sourceSeatId < 1) {
    return false
  }

  if (!Number.isInteger(targetSeatId) || targetSeatId < 1 || targetSeatId === sourceSeatId) {
    return false
  }

  return tableSeatById.value.has(targetSeatId)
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

function clearNominationRuntimeTimers() {
  if (nominationCountdownIntervalId !== null) {
    window.clearInterval(nominationCountdownIntervalId)
    nominationCountdownIntervalId = null
  }

  if (nominationSweepIntervalId !== null) {
    window.clearInterval(nominationSweepIntervalId)
    nominationSweepIntervalId = null
  }

  if (nominationTokenFlipTimeoutId !== null) {
    window.clearTimeout(nominationTokenFlipTimeoutId)
    nominationTokenFlipTimeoutId = null
  }

  if (nominationDeferredSweepTimeoutId !== null) {
    window.clearTimeout(nominationDeferredSweepTimeoutId)
    nominationDeferredSweepTimeoutId = null
  }

  if (nominationTokenMaskTimeoutIds.length > 0) {
    nominationTokenMaskTimeoutIds.forEach((timeoutId) => {
      window.clearTimeout(timeoutId)
    })
    nominationTokenMaskTimeoutIds = []
  }
}

function stopNominationCountdown() {
  if (nominationCountdownIntervalId !== null) {
    window.clearInterval(nominationCountdownIntervalId)
    nominationCountdownIntervalId = null
  }

  nominationCountdownSeconds.value = 0
}

function stopNominationSweep() {
  if (nominationSweepIntervalId !== null) {
    window.clearInterval(nominationSweepIntervalId)
    nominationSweepIntervalId = null
  }

  nominationSweepRunning.value = false
  nominationSweepSeatId.value = null
  nominationSweepRotationDegrees.value = null
}

function triggerNominationTokenFlip() {
  nominationTokenFlipActive.value = false
  nominationTokenFlippingSeatIds.value = []
  nominationTokenFlipDelayBySeatId.value = {}
  if (nominationTokenFlipTimeoutId !== null) {
    window.clearTimeout(nominationTokenFlipTimeoutId)
    nominationTokenFlipTimeoutId = null
  }

  const flippableSeatIds = tableSeats.value
    .map((seat) => Number(seat?.id ?? 0))
    .filter((seatId) => seatId > 0 && shouldAnimateNominationToken(seatId))

  if (flippableSeatIds.length === 0) {
    return 0
  }

  const delayBySeatId = {}
  flippableSeatIds.forEach((seatId, index) => {
    delayBySeatId[seatId] = index * NOMINATION_TOKEN_FLIP_STAGGER_MS
  })

  const totalDurationMs =
    NOMINATION_TOKEN_FLIP_ANIMATION_MS +
    ((flippableSeatIds.length - 1) * NOMINATION_TOKEN_FLIP_STAGGER_MS) +
    20

  nominationTokenFlipDelayBySeatId.value = delayBySeatId

  nextTick(() => {
    nominationTokenFlipActive.value = true
    nominationTokenFlippingSeatIds.value = [...flippableSeatIds]
    nominationTokenFlipTimeoutId = window.setTimeout(() => {
      nominationTokenFlipActive.value = false
      nominationTokenFlippingSeatIds.value = []
      nominationTokenFlipTimeoutId = null
    }, totalDurationMs)
  })

  return totalDurationMs
}

function scheduleNominationTokenMasking() {
  nominationTokenMaskTimeoutIds = []

  const flippableSeatIds = tableSeats.value
    .map((seat) => Number(seat?.id ?? 0))
    .filter((seatId) => seatId > 0 && shouldAnimateNominationToken(seatId))

  if (flippableSeatIds.length === 0) {
    return
  }

  flippableSeatIds.forEach((seatId) => {
    const delay = Number(nominationTokenFlipDelayBySeatId.value?.[seatId] ?? 0)
    const safeDelay = Number.isFinite(delay) && delay > 0 ? delay : 0
    const timeoutId = window.setTimeout(() => {
      markNominationTokenMasked(seatId)
      nominationTokenMaskTimeoutIds = nominationTokenMaskTimeoutIds.filter((id) => id !== timeoutId)
    }, safeDelay + NOMINATION_TOKEN_FLIP_ANIMATION_MS)

    nominationTokenMaskTimeoutIds.push(timeoutId)
  })
}

function startNominationSweep() {
  stopNominationSweep()

  const orderedSeatIds = nominationSweepOrderedSeatIds()
  if (orderedSeatIds.length === 0) {
    return
  }

  const sequenceSeatIds = orderedSeatIds.length > 1 ? [...orderedSeatIds, orderedSeatIds[0]] : [...orderedSeatIds]
  const sweepSequence = []
  let previousRotation = null

  sequenceSeatIds.forEach((seatId) => {
    const seat = tableSeatById.value.get(Number(seatId))
    if (!seat) {
      return
    }

    let rotation = seatArrowRotationDegrees(seat)
    if (previousRotation !== null) {
      while (rotation <= previousRotation) {
        rotation += 360
      }
    }

    sweepSequence.push({
      seatId: Number(seatId),
      rotation,
    })
    previousRotation = rotation
  })

  if (sweepSequence.length === 0) {
    return
  }

  let index = 0
  nominationSweepRunning.value = true
  nominationSweepSeatId.value = sweepSequence[index].seatId
  nominationSweepRotationDegrees.value = sweepSequence[index].rotation
  playNominationSweepClockForSeat(sweepSequence[index].seatId)

  if (sweepSequence.length === 1) {
    nominationSweepRunning.value = false
    return
  }

  nominationSweepIntervalId = window.setInterval(() => {
    index += 1
    if (index >= sweepSequence.length) {
      stopNominationSweep()
      return
    }

    nominationSweepSeatId.value = sweepSequence[index].seatId
    nominationSweepRotationDegrees.value = sweepSequence[index].rotation
    playNominationSweepClockForSeat(sweepSequence[index].seatId)
  }, 600)
}

function startNominationCountdownThenSweep() {
  stopNominationCountdown()
  nominationCountdownSeconds.value = 3

  nominationCountdownIntervalId = window.setInterval(() => {
    if (nominationCountdownSeconds.value <= 1) {
      stopNominationCountdown()
      startNominationSweep()
      return
    }

    nominationCountdownSeconds.value -= 1
  }, 1000)
}

function startNominationProcess({ withCountdown }) {
  if (!nominationActive.value) {
    return
  }

  clearNominationRuntimeTimers()
  nominationMarkedSeatIds.value = []
  nominationTokenMaskedSeatIds.value = []
  const tokenFlipDurationMs = triggerNominationTokenFlip()

  if (tokenFlipDurationMs <= 0) {
    nominationTokenMaskedSeatIds.value = tableSeats.value
      .map((seat) => Number(seat?.id ?? 0))
      .filter((seatId) => seatId > 0 && shouldAnimateNominationToken(seatId))
  }

  if (withCountdown) {
    startNominationCountdownThenSweep()
    return
  }

  if (tokenFlipDurationMs > 0) {
    nominationDeferredSweepTimeoutId = window.setTimeout(() => {
      nominationDeferredSweepTimeoutId = null
      startNominationSweep()
    }, tokenFlipDurationMs)
    return
  }

  startNominationSweep()
}

function handleNominationCountdownStart() {
  startNominationProcess({ withCountdown: true })
}

function handleNominationStart() {
  startNominationProcess({ withCountdown: false })
}

function handleNominationMark() {
  if (!nominationActive.value) {
    return
  }

  const seatId = Number(nominationMainArrowSeatId.value)
  if (!Number.isInteger(seatId) || seatId < 1) {
    return
  }

  const current = new Set(nominationMarkedSeatIds.value)
  if (current.has(seatId)) {
    current.delete(seatId)
  } else {
    current.add(seatId)
  }

  nominationMarkedSeatIds.value = [...current].sort((left, right) => left - right)
}

function handleNominationClose() {
  resetNominationState()
}

function resetNominationState() {
  clearNominationRuntimeTimers()
  nominationSelectionSourceSeatId.value = null
  activeNomination.value = null
  nominationCountdownSeconds.value = 0
  nominationSweepSeatId.value = null
  nominationSweepRunning.value = false
  nominationSweepRotationDegrees.value = null
  nominationTokenFlipActive.value = false
  nominationTokenFlippingSeatIds.value = []
  nominationTokenFlipDelayBySeatId.value = {}
  nominationTokenMaskedSeatIds.value = []
  nominationMarkedSeatIds.value = []
}

function beginNominationSelection(seatId) {
  const normalizedSeatId = normalizeSeatId(seatId)
  if (normalizedSeatId === null || !canStartNominationFromSeat(normalizedSeatId)) {
    return false
  }

  if (
    nominationSelectionActive.value &&
    Number(nominationSelectionSourceSeatId.value) === normalizedSeatId
  ) {
    resetNominationState()
    return true
  }

  nominationSelectionSourceSeatId.value = normalizedSeatId
  activeNomination.value = null
  return true
}

function startNomination(targetSeatId) {
  const normalizedTargetSeatId = normalizeSeatId(targetSeatId)
  const sourceSeatId = normalizeSeatId(nominationSelectionSourceSeatId.value)
  if (normalizedTargetSeatId === null || sourceSeatId === null) {
    return
  }

  if (normalizedTargetSeatId === sourceSeatId || !showNominationTargetButton(normalizedTargetSeatId)) {
    return
  }

  activeNomination.value = {
    nominatorSeatId: sourceSeatId,
    nomineeSeatId: normalizedTargetSeatId,
  }
}

function handleNominationTargetButtonClick(seatId) {
  startNomination(seatId)
}

function nominationArrowStyle(kind) {
  if (!nominationActive.value) {
    return {}
  }

  const isMainArrow = kind === 'main'
  const isNomination = kind === 'nomination'
  const targetSeatId = Number(
      (isNomination || isMainArrow) ? (isNomination ? nominationMainArrowSeatId.value : activeNomination.value?.nomineeSeatId) : activeNomination.value?.nominatorSeatId,
  )
  const seat = tableSeatById.value.get(targetSeatId)
  if (!seat) {
    return {}
  }

  let rotationDegrees = seatArrowRotationDegrees(seat)
  if (isNomination && nominationSweepRunning.value) {
    if (Number.isFinite(nominationSweepRotationDegrees.value)) {
      rotationDegrees = nominationSweepRotationDegrees.value
    } else {
      const clockwiseRotation = nominationSweepClockwiseRotations.value.get(targetSeatId)
      if (Number.isFinite(clockwiseRotation)) {
        rotationDegrees = clockwiseRotation
      }
    }
  }

  return {
    '--nomination-seat-x': seat.x.toFixed(6),
    '--nomination-seat-y': seat.y.toFixed(6),
    '--nomination-arrow-length': isMainArrow ? 'calc(65vh * 0.13)' : isNomination ? 'calc(65vh * 0.12)' : 'calc(65vh * 0.08)',
    '--nomination-arrow-rotation': `${rotationDegrees}deg`,
  }
}

function handleSeatClick(event, seatId) {
  if (canStartNominationFromSeat(seatId)) {
    closeSeatContextMenu()
    beginNominationSelection(seatId)
    return
  }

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

function handleSeatTokenClick(seatId) {
  const normalizedSeatId = normalizeSeatId(seatId)
  if (normalizedSeatId === null) {
    return
  }

  closeSeatContextMenu()
  emit('seat-token-click', normalizedSeatId)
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
    resetNominationState()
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
      const sourceSeatId = Number(nominationSelectionSourceSeatId.value)
      if (Number.isInteger(sourceSeatId) && sourceSeatId > 0 && !canStartNominationFromSeat(sourceSeatId)) {
        resetNominationState()
      }

      if (nominationActive.value) {
        const nominatorSeatId = Number(activeNomination.value?.nominatorSeatId)
        const nomineeSeatId = Number(activeNomination.value?.nomineeSeatId)
        if (!canStartNominationFromSeat(nominatorSeatId) || !tableSeatById.value.has(nomineeSeatId)) {
          resetNominationState()
        }
      }

      return
    }

    if (!canOpenSeatContextMenu(openSeatId)) {
      closeSeatContextMenu()
    }

    const sourceSeatId = Number(nominationSelectionSourceSeatId.value)
    if (Number.isInteger(sourceSeatId) && sourceSeatId > 0 && !canStartNominationFromSeat(sourceSeatId)) {
      resetNominationState()
    }

    if (nominationActive.value) {
      const nominatorSeatId = Number(activeNomination.value?.nominatorSeatId)
      const nomineeSeatId = Number(activeNomination.value?.nomineeSeatId)
      if (!canStartNominationFromSeat(nominatorSeatId) || !tableSeatById.value.has(nomineeSeatId)) {
        resetNominationState()
      }
    }
  },
  { deep: true },
)

onMounted(() => {
  window.addEventListener('pointerdown', handleGlobalPointerDown)
  window.addEventListener('keydown', handleGlobalKeyDown)
})

onBeforeUnmount(() => {
  clearNominationRuntimeTimers()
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
  let avatarSize = '12.5vh'
  let tokenSize = '10vh'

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

  if (tableSeats.value.length < 11) {
    avatarSize = '18vh'
    tokenSize = '12vh'
  } else if (tableSeats.value.length < 12) {
    avatarSize = '16vh'
    tokenSize = '11vh'
  } else if (tableSeats.value.length < 16) {
    avatarSize = '14vh'
    tokenSize = '11vh'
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
    '--token-size': tokenSize,
    '--seat-count': tableSeats.value.length,
    '--seat-avatar-size': avatarSize,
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
        :class="{
          'is-dimmed-by-nomination': isNominationDimmedSeat(seat.id),
          'is-nomination-source': isNominationSourceSeat(seat.id),
          'is-nomination-target': isNominationTargetSeat(seat.id),
        }"
        :style="tableSeatStyle(seat)"
      >
        <Token
          class="table-seat-token"
          :class="{
            'is-nomination-token-hidden': isNominationTokenMasked(seat.id),
            'is-nomination-token-flipping': isNominationTokenFlipping(seat.id),
            'is-nomination-token-marked': isNominationMarkedSeat(seat.id),
          }"
          :style="{ '--nomination-token-flip-delay': seatTokenFlipDelayMs(seat.id) }"
          :aria-label="seatTokenAriaLabel(seat.id)"
          :team="seatTokenRole(seat.id)?.team ?? 'townsfolk'"
          :image-src="isNominationTokenMasked(seat.id) ? '' : (seatTokenRole(seat.id)?.image ?? '')"
          :arc-label="isNominationTokenMasked(seat.id) ? '' : (seatTokenRole(seat.id)?.name ?? '')"
          :tooltip="isNominationTokenMasked(seat.id) ? '' : (seatTokenRole(seat.id)?.ability ?? '')"
          @animationend="handleSeatTokenAnimationEnd(seat.id, $event)"
          @click="handleSeatTokenClick(seat.id)"
        />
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
          'is-dimmed-by-nomination': isNominationDimmedSeat(seat.id),
          'is-nomination-source': isNominationSourceSeat(seat.id),
          'is-nomination-target': isNominationTargetSeat(seat.id),
          'is-nomination-marked': isNominationMarkedSeat(seat.id),
        }"
        :style="tableSeatStyle(seat)"
        @click="handleSeatClick($event, seat.id)"
        @contextmenu="handleSeatContextMenu($event, seat.id)"
      >
        <transition name="table-raised-hand">
          <div
            v-if="isSeatRaisedHandVisible(seat.id)"
            class="table-seat-raised-hand"
            :style="seatRaisedHandStyle(seat)"
            aria-hidden="true"
          >
            <HandRaiseIcon class="table-seat-raised-hand-icon" />
          </div>
        </transition>
        <div class="table-player-avatar">
          <div class="avatar"></div>
          <p>{{ seatLabel(seat.id) }}</p>
          <button
            v-if="showNominationTargetButton(seat.id)"
            type="button"
            class="table-nomination-target-button"
            :aria-label="`Номинировать ${seatLabel(seat.id)}`"
            @click.stop="handleNominationTargetButtonClick(seat.id)"
          >
            <i class="ri-megaphone-line" aria-hidden="true"></i>
          </button>
          <i
            v-if="seatMember(seat.id)?.isOnline === false"
            class="table-player-status-icon ri-wifi-off-line"
            aria-hidden="true"
          ></i>
        </div>
      </div>
    </div>

    <transition name="table-nomination">
      <div v-if="nominationActive" class="table-nomination-overlay" aria-hidden="true">
        <div class="table-nomination-clock table-nomination-clock-1">
        </div>
        <div class="table-nomination-clock table-nomination-clock-2">
        </div>
        <img
          class="table-nomination-arrow table-nomination-arrow--main"
          :src="nominationArrowMainImage"
          alt=""
          :style="nominationArrowStyle('main')"
        />
        <img
            class="table-nomination-arrow table-nomination-arrow--nominate"
            :class="{ 'is-sweeping': nominationSweepRunning }"
            :src="nominationArrowNominateImage"
            alt=""
            :style="nominationArrowStyle('nomination')"
        />
        <img
          class="table-nomination-arrow table-nomination-arrow--secondary"
          :src="nominationArrowSecondaryImage"
          alt=""
          :style="nominationArrowStyle('secondary')"
        />
      </div>
    </transition>

    <div
      v-if="props.canManageSeats && nominationActive"
      class="table-nomination-controls"
      role="group"
      aria-label="Управление номинацией"
    >
      <button
        type="button"
        class="table-nomination-control-button"
        :disabled="nominationCountdownActive"
        @click="handleNominationCountdownStart"
      >
        Отсчет
      </button>
      <button
        type="button"
        class="table-nomination-control-button"
        :disabled="nominationCountdownActive"
        @click="handleNominationStart"
      >
        Начать
      </button>
      <button
        type="button"
        class="table-nomination-control-button"
        @click="handleNominationMark"
      >
        Отметить
      </button>
      <button
        type="button"
        class="table-nomination-control-button is-danger"
        @click="handleNominationClose"
      >
        Закрыть
      </button>
    </div>

    <transition name="table-nomination-countdown">
      <div
        v-if="nominationCountdownActive"
        class="table-nomination-countdown"
        aria-live="assertive"
        aria-atomic="true"
      >
        <span class="table-nomination-countdown-value">{{ nominationCountdownSeconds }}</span>
      </div>
    </transition>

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
