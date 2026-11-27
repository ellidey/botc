<script setup>
import { getTableGeometry } from '@/lib/tableGeometry'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import HandRaiseIcon from '@/components/HandRaiseIcon.vue'
import NightInfoEyeSlashIcon from '@/components/NightInfoEyeSlashIcon.vue'
import NightInfoThumbUpIcon from '@/components/NightInfoThumbUpIcon.vue'
import NominationSkullIcon from '@/components/NominationSkullIcon.vue'
import Token from '@/components/Token.vue'
import clockSoundUrl from '@/assets/sound/clock.wav'
import defaultAvatarImage from '@/assets/image/avatar.png'
import nominationArrowMainImage from '@/assets/image/arrow-main.png'
import nominationArrowNominateImage from '@/assets/image/arrow-nomination.png'
import nominationArrowSecondaryImage from '@/assets/image/arrow-secondary.png'
import seatTokenShroudImage from '@/assets/image/shroud.png'
import { playAudioElementWithVolume } from '@/lib/sound'
import { useSettingsStore } from '@/stores/settings'

const DEFAULT_TABLE_SEAT_IDS = Array.from({ length: 12 }, (_, index) => index + 1)
const MAX_VISIBLE_TABLE_SEAT_COUNT = 20
const MAX_SELECTABLE_TABLE_SEAT_COUNT = 12
const NOMINATION_TOKEN_FLIP_ANIMATION_MS = 500
const NOMINATION_TOKEN_FLIP_STAGGER_MS = 50
const ROLE_DEAL_ANIMATION_MS = 940
const ROLE_DEAL_ANIMATION_STAGGER_MS = 54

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
  isNightPhase: {
    type: Boolean,
    default: false,
  },
  wakeSeatPickActive: {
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
  seatTokenOrders: {
    type: Object,
    default: () => ({}),
  },
  nightInfoSeatStates: {
    type: Object,
    default: () => ({}),
  },
  deadSeatIds: {
    type: Array,
    default: () => [],
  },
  deadVoteUsedSeatIds: {
    type: Array,
    default: () => [],
  },
  raisedHandUserIds: {
    type: Array,
    default: () => [],
  },
  nominationState: {
    type: Object,
    default: null,
  },
  persistentMarkedSeatIds: {
    type: Array,
    default: () => [],
  },
  nominationSyncing: {
    type: Boolean,
    default: false,
  },
  handUpdating: {
    type: Boolean,
    default: false,
  },
  roleDealAnimationKey: {
    type: Number,
    default: 0,
  },
})

const emit = defineEmits([
  'take-seat',
  'remove-seat',
  'occupied-seat-action',
  'seat-token-click',
  'wake-seat-pick',
  'nomination-begin',
  'nomination-process-start',
  'nomination-mark',
  'nomination-close',
  'toggle-raised-hand',
  'dead-vote-used',
])
const settingsStore = useSettingsStore()

const tableCanvasRef = ref(null)
const tableDimensions = ref({ width: 0, height: 0 })
let tableResizeObserver
const tableGeometry = computed(() => getTableGeometry(tableDimensions.value.width, tableDimensions.value.height, tableSeats.value.length))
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
const nominationSweepSeatVoteMarkers = ref({})
const nominationSweepVoteCounter = ref(0)
const nominationSyncSweepMarkerStepIndex = ref(null)
const nominationDeadVoteUsedSeatIdsSnapshot = ref([])
const roleDealAnimatingSeatIds = ref([])
const roleDealDelayBySeatId = ref({})
let nominationCountdownIntervalId = null
let nominationSweepIntervalId = null
let nominationTokenFlipTimeoutId = null
let nominationDeferredSweepTimeoutId = null
let nominationTokenMaskTimeoutIds = []
let nominationSweepMarkerTimeoutIds = []
let nominationSyncTickIntervalId = null
let roleDealAnimationTimeoutId = null
const nominationClockAudio = typeof Audio !== 'undefined' ? new Audio(clockSoundUrl) : null
const nominationSyncServerNowMs = ref(null)
const nominationSyncClientAtMs = ref(0)
const nominationSyncSweepStepIndex = ref(null)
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

function normalizeSeatIdsPreserveOrder(values) {
  if (!Array.isArray(values)) {
    return []
  }

  const uniqueSeatIds = new Set()
  const orderedSeatIds = []

  values.forEach((value) => {
    const seatId = normalizeSeatId(value)
    if (seatId === null || uniqueSeatIds.has(seatId)) {
      return
    }

    uniqueSeatIds.add(seatId)
    orderedSeatIds.push(seatId)
  })

  return orderedSeatIds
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

function parseIsoTimeMs(value) {
  const raw = typeof value === 'string' ? value.trim() : ''
  if (!raw) return null

  const parsedMs = Date.parse(raw)
  return Number.isFinite(parsedMs) ? parsedMs : null
}

function clampNumber(value, min, max) {
  return Math.min(Math.max(value, min), max)
}

function clearRoleDealAnimation() {
  roleDealAnimatingSeatIds.value = []
  roleDealDelayBySeatId.value = {}

  if (typeof window !== 'undefined' && roleDealAnimationTimeoutId !== null) {
    window.clearTimeout(roleDealAnimationTimeoutId)
    roleDealAnimationTimeoutId = null
  }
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
const deadSeatIdSet = computed(() => new Set(normalizeSeatIds(props.deadSeatIds)))
const deadVoteUsedSeatIdSet = computed(() => new Set(normalizeSeatIds(props.deadVoteUsedSeatIds)))
const raisedHandUserIdSet = computed(() => new Set(normalizeUserIds(props.raisedHandUserIds)))
const nightInfoSeatStateMap = computed(() => {
  const source = props.nightInfoSeatStates && typeof props.nightInfoSeatStates === 'object'
    ? props.nightInfoSeatStates
    : {}

  const stateMap = new Map()
  Object.entries(source).forEach(([seatKey, state]) => {
    const seatId = normalizeSeatId(seatKey)
    if (seatId === null) {
      return
    }

    const normalizedState = String(state ?? '').trim().toLowerCase()
    if (normalizedState === 'sent' || normalizedState === 'replied' || normalizedState === 'acknowledged') {
      stateMap.set(seatId, normalizedState)
    }
  })

  return stateMap
})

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
const nominationRequiredVotes = computed(() => Math.max(0, Math.ceil(Number(renderedSeatCount.value ?? 0) / 2)))
const currentUserCanToggleNominationHand = computed(
  () => nominationActive.value && currentUserSeatNumber.value !== null,
)
const currentUserNominationHandDisabled = computed(() => {
  const currentSeatId = currentUserSeatNumber.value
  return Number.isInteger(currentSeatId) && currentSeatId > 0
    ? isSeatDead(currentSeatId) && isSeatDeadVoteUsed(currentSeatId)
    : false
})
const currentUserNominationHandRaised = computed(() => {
  const currentUserId = normalizedCurrentUserId.value
  if (currentUserId !== null) {
    return raisedHandUserIdSet.value.has(currentUserId)
  }

  const currentSeatId = currentUserSeatNumber.value
  return Number.isInteger(currentSeatId) && currentSeatId > 0
    ? isSeatRaisedHandVisible(currentSeatId)
    : false
})
const nominationHandActionLabel = computed(() => {
  if (currentUserNominationHandDisabled.value) {
    return 'Голос потрачен'
  }

  return currentUserNominationHandRaised.value ? 'Опустить руку' : 'Поднять руку'
})

const nominationMarkActionLabel = computed(() => {
  const nomineeSeatId = Number(activeNomination.value?.nomineeSeatId ?? 0)
  if (!Number.isInteger(nomineeSeatId) || nomineeSeatId < 1) {
    return 'Поставить метку'
  }

  return isNominationMarkedSeat(nomineeSeatId) ? 'Снять метку' : 'Поставить метку'
})
const canToggleNominationMark = computed(() => {
  if (!nominationActive.value || props.nominationSyncing) {
    return false
  }

  const nomineeSeatId = Number(activeNomination.value?.nomineeSeatId ?? 0)
  return Number.isInteger(nomineeSeatId) && nomineeSeatId > 0
})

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

function resetNominationSweepSeatVoteMarkers() {
  nominationSweepSeatVoteMarkers.value = {}
  nominationSweepVoteCounter.value = 0
  nominationSyncSweepMarkerStepIndex.value = null
}

function nominationSeatVoteMarker(seatId) {
  const normalizedSeatId = normalizeSeatId(seatId)
  if (normalizedSeatId === null) {
    return null
  }

  const marker = nominationSweepSeatVoteMarkers.value?.[normalizedSeatId]
  return marker && typeof marker === 'object' ? marker : null
}

function shouldShowSeatRaisedHandLayer(seatId) {
  return isSeatRaisedHandVisible(seatId) || nominationSeatVoteMarker(seatId) !== null
}

function seatRaisedHandDisplay(seatId) {
  const marker = nominationSeatVoteMarker(seatId)
  if (marker) {
    if (marker.type === 'vote') {
      return {
        kind: 'vote',
        text: String(Math.max(1, Number(marker.order ?? 0))),
      }
    }

    return {
      kind: 'miss',
      text: '✕',
    }
  }

  return {
    kind: 'hand',
    text: '',
  }
}

function recordNominationSweepSeatVoteMarker(seatId) {
  const normalizedSeatId = normalizeSeatId(seatId)
  if (normalizedSeatId === null) {
    return false
  }

  if (!nominationActive.value) {
    return false
  }

  if (nominationSweepSeatVoteMarkers.value?.[normalizedSeatId]) {
    return false
  }

  const nextMarkers = { ...(nominationSweepSeatVoteMarkers.value ?? {}) }
  const canCountDeadVote = !isSeatDead(normalizedSeatId) || !isSeatDeadVoteUsedForCurrentNomination(normalizedSeatId)
  if (isSeatRaisedHandVisible(normalizedSeatId) && canCountDeadVote) {
    const nextOrder = Number(nominationSweepVoteCounter.value ?? 0) + 1
    nominationSweepVoteCounter.value = nextOrder
    nextMarkers[normalizedSeatId] = { type: 'vote', order: nextOrder }
    if (props.canManageSeats && isSeatDead(normalizedSeatId) && !isSeatDeadVoteUsed(normalizedSeatId)) {
      emit('dead-vote-used', normalizedSeatId)
    }
  } else {
    nextMarkers[normalizedSeatId] = { type: 'miss' }
  }

  nominationSweepSeatVoteMarkers.value = nextMarkers
  return true
}

function shouldApplyNominationSweepMarkerAtStep(sweepSequence, stepIndex) {
  const safeStepIndex = Number(stepIndex)
  if (!Array.isArray(sweepSequence) || sweepSequence.length === 0 || !Number.isInteger(safeStepIndex)) {
    return false
  }

  if (safeStepIndex < 0 || safeStepIndex >= sweepSequence.length) {
    return false
  }

  const stepSeatId = normalizeSeatId(sweepSequence[safeStepIndex]?.seatId)
  if (stepSeatId === null) {
    return false
  }

  const nomineeSeatId = normalizeSeatId(activeNomination.value?.nomineeSeatId)
  const lastStepSeatId = normalizeSeatId(sweepSequence[sweepSequence.length - 1]?.seatId)
  if (
    nomineeSeatId !== null &&
    sweepSequence.length > 1 &&
    safeStepIndex === 0 &&
    stepSeatId === nomineeSeatId &&
    lastStepSeatId === nomineeSeatId
  ) {
    return false
  }

  return true
}

function rebuildNominationSweepSeatVoteMarkersFromSequence(sweepSequence, processedStepIndex) {
  const safeProcessedIndex = Number(processedStepIndex)
  if (!Array.isArray(sweepSequence) || sweepSequence.length === 0 || !Number.isInteger(safeProcessedIndex) || safeProcessedIndex < 0) {
    resetNominationSweepSeatVoteMarkers()
    return
  }

  const nextMarkers = {}
  let voteOrder = 0

  for (let index = 0; index <= safeProcessedIndex && index < sweepSequence.length; index += 1) {
    if (!shouldApplyNominationSweepMarkerAtStep(sweepSequence, index)) {
      continue
    }

    const stepSeatId = normalizeSeatId(sweepSequence[index]?.seatId)
    if (stepSeatId === null || nextMarkers[stepSeatId]) {
      continue
    }

    const canCountDeadVote = !isSeatDead(stepSeatId) || !isSeatDeadVoteUsedForCurrentNomination(stepSeatId)
    if (isSeatRaisedHandVisible(stepSeatId) && canCountDeadVote) {
      voteOrder += 1
      nextMarkers[stepSeatId] = { type: 'vote', order: voteOrder }
    } else {
      nextMarkers[stepSeatId] = { type: 'miss' }
    }
  }

  nominationSweepSeatVoteMarkers.value = nextMarkers
  nominationSweepVoteCounter.value = voteOrder
}

function nominationSweepMarkerTriggerOffsetMs(stepMs, transitionMs) {
  const safeStepMs = Math.max(1, Number(stepMs ?? 0))
  const safeTransitionMs = clampNumber(Math.max(0, Number(transitionMs ?? 0)), 0, safeStepMs)
  const holdMs = Math.max(0, safeStepMs - safeTransitionMs)
  return clampNumber(safeTransitionMs + (holdMs / 2), 0, Math.max(0, safeStepMs - 1))
}

function seatTokenRole(seatId) {
  const role = props.seatTokenRoles?.[seatId]
  return role && typeof role === 'object' ? role : null
}

function isRoleDealAnimating(seatId) {
  return roleDealAnimatingSeatIds.value.includes(Number(seatId))
}

function seatRoleDealDelayMs(seatId) {
  const normalizedSeatId = Number(seatId)
  return roleDealDelayBySeatId.value?.[normalizedSeatId] ?? '0ms'
}

function seatTokenOrderLabel(seatId) {
  if (!props.canManageSeats || !props.isNightPhase) return ''
  const value = props.seatTokenOrders?.[seatId]
  const normalized = String(value ?? '').trim()
  return normalized.length > 0 ? normalized : ''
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

function isSeatDead(seatId) {
  return deadSeatIdSet.value.has(Number(seatId))
}

function isSeatDeadVoteUsed(seatId) {
  return deadVoteUsedSeatIdSet.value.has(Number(seatId))
}

function isSeatDeadVoteUsedForCurrentNomination(seatId) {
  const normalizedSeatId = normalizeSeatId(seatId)
  if (normalizedSeatId === null) {
    return false
  }

  return nominationDeadVoteUsedSeatIdsSnapshot.value.includes(normalizedSeatId)
}

function canStartNominationFromSeat(seatId) {
  const normalizedSeatId = normalizeSeatId(seatId)
  return (
    props.canManageSeats &&
    !props.managingSeats &&
    !nominationActive.value &&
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

  if (nominationMarkedSeatIds.value.includes(normalizedSeatId)) {
    return true
  }

  return Array.isArray(props.persistentMarkedSeatIds)
    ? props.persistentMarkedSeatIds.some((value) => Number(value) === normalizedSeatId)
    : false
}

function isNominationTokenMasked(seatId) {
  const normalizedSeatId = Number(seatId)
  if (!Number.isInteger(normalizedSeatId) || normalizedSeatId < 1) {
    return false
  }

  return nominationTokenMaskedSeatIds.value.includes(normalizedSeatId)
}

function seatNightInfoState(seatId) {
  const normalizedSeatId = Number(seatId)
  if (!Number.isInteger(normalizedSeatId) || normalizedSeatId < 1) {
    return ''
  }

  return String(nightInfoSeatStateMap.value.get(normalizedSeatId) ?? '')
}

function isSeatNightInfoMarked(seatId) {
  return seatNightInfoState(seatId) !== ''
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

function markNominationSweepSeatVoteWithClock(seatId) {
  if (recordNominationSweepSeatVoteMarker(seatId)) {
    playNominationSweepClockForSeat(seatId)
    return true
  }

  return false
}

function clearNominationSweepMarkerTimeouts() {
  if (nominationSweepMarkerTimeoutIds.length === 0) {
    return
  }

  nominationSweepMarkerTimeoutIds.forEach((timeoutId) => {
    window.clearTimeout(timeoutId)
  })
  nominationSweepMarkerTimeoutIds = []
}

function scheduleNominationSweepSeatVoteMarker(seatId, delayMs) {
  const safeDelayMs = Math.max(0, Math.round(Number(delayMs ?? 0)))
  if (safeDelayMs <= 0) {
    markNominationSweepSeatVoteWithClock(seatId)
    return
  }

  const timeoutId = window.setTimeout(() => {
    nominationSweepMarkerTimeoutIds = nominationSweepMarkerTimeoutIds.filter((id) => id !== timeoutId)
    markNominationSweepSeatVoteWithClock(seatId)
  }, safeDelayMs)

  nominationSweepMarkerTimeoutIds.push(timeoutId)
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
  const inwardDistance = nominationActive.value ? 95 : 185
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
    '--raised-hand-content-rotation': `${(-(inwardAngleDegrees + 90)).toFixed(2)}deg`,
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
  if (props.wakeSeatPickActive) {
    return false
  }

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

function showWakeSeatPickButton(seatId) {
  const normalizedSeatId = normalizeSeatId(seatId)
  return props.wakeSeatPickActive && normalizedSeatId !== null && tableSeatById.value.has(normalizedSeatId)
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
    const toggleMarkLabel = isNominationMarkedSeat(seatId) ? 'Снять метку' : 'Поставить метку'
    const toggleDeadLabel = isSeatDead(seatId) ? 'Воскресить' : 'Убить'
    const toggleDeadVoteLabel = isSeatDeadVoteUsed(seatId) ? 'Вернуть голос' : 'Забрать голос'
    const actions = [
      { key: 'set-seat-role', label: 'Установить роль', icon: 'ri-shield-user-line' },
      { key: 'toggle-mark', label: toggleMarkLabel, icon: 'ri-skull-line' },
      { key: 'toggle-dead', label: toggleDeadLabel, icon: 'ri-ghost-2-line' },
      { key: 'message', label: 'Написать сообщение', icon: 'ri-chat-1-line' },
      { key: 'call', label: 'Позвонить', icon: 'ri-phone-line' },
      { key: 'release-seat', label: 'Освободить место', icon: 'ri-user-unfollow-line', variant: 'danger' },
    ]

    if (props.isNightPhase) {
      actions.unshift({ key: 'wake-seat', label: 'Разбудить', icon: 'ri-moon-clear-line' })
    }

    if (isSeatDead(seatId)) {
      actions.splice(3, 0, {
        key: 'toggle-dead-vote',
        label: toggleDeadVoteLabel,
        icon: 'ri-thumb-up-line',
      })
    }

    return actions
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

  const toggleMarkLabel = isNominationMarkedSeat(seatId) ? 'Снять метку' : 'Поставить метку'
  const toggleDeadLabel = isSeatDead(seatId) ? 'Воскресить' : 'Убить'
  const toggleDeadVoteLabel = isSeatDeadVoteUsed(seatId) ? 'Вернуть голос' : 'Забрать голос'
  const actions = [
    { key: 'set-seat-role', label: 'Установить роль', icon: 'ri-shield-user-line' },
    { key: 'toggle-mark', label: toggleMarkLabel, icon: 'ri-skull-line' },
    { key: 'toggle-dead', label: toggleDeadLabel, icon: 'ri-ghost-2-line' },
    { key: 'remove-seat', label: 'Удалить место', icon: 'ri-delete-bin-6-line', variant: 'danger' },
  ]

  if (props.isNightPhase) {
    actions.unshift({ key: 'wake-seat', label: 'Разбудить', icon: 'ri-moon-clear-line' })
  }

  if (isSeatDead(seatId)) {
    actions.splice(3, 0, {
      key: 'toggle-dead-vote',
      label: toggleDeadVoteLabel,
      icon: 'ri-thumb-up-line',
    })
  }

  return actions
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
    const menuRect = { width: menuElement.offsetWidth, height: menuElement.offsetHeight }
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

function stopNominationSyncTicker() {
  if (nominationSyncTickIntervalId !== null) {
    window.clearInterval(nominationSyncTickIntervalId)
    nominationSyncTickIntervalId = null
  }
}

function currentSyncedNominationNowMs() {
  const syncedServerMs = Number(nominationSyncServerNowMs.value)
  if (!Number.isFinite(syncedServerMs) || syncedServerMs <= 0) {
    return Date.now()
  }

  const syncedClientMs = Number(nominationSyncClientAtMs.value)
  if (!Number.isFinite(syncedClientMs) || syncedClientMs <= 0) {
    return syncedServerMs
  }

  return syncedServerMs + Math.max(0, Date.now() - syncedClientMs)
}

function buildNominationSweepSequenceFromSeatIds(seatIds) {
  const normalizedSeatIds = normalizeSeatIdsPreserveOrder(seatIds)
  if (normalizedSeatIds.length === 0) {
    return []
  }

  const sequenceSeatIds =
    normalizedSeatIds.length > 1 ? [...normalizedSeatIds, normalizedSeatIds[0]] : [...normalizedSeatIds]
  const sequence = []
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

    sequence.push({
      seatId: Number(seatId),
      rotation,
    })
    previousRotation = rotation
  })

  return sequence
}

function clearNominationRuntimeStateOnly() {
  nominationCountdownSeconds.value = 0
  nominationSweepSeatId.value = null
  nominationSweepRunning.value = false
  nominationSweepRotationDegrees.value = null
  nominationTokenFlipActive.value = false
  nominationTokenFlippingSeatIds.value = []
  nominationTokenFlipDelayBySeatId.value = {}
  nominationTokenMaskedSeatIds.value = []
  nominationSyncSweepStepIndex.value = null
  resetNominationSweepSeatVoteMarkers()
}

function applyNominationRuntimeFromSyncedState(options = {}) {
  const { resyncClock = true } = options
  const syncedNomination = props.nominationState
  if (!syncedNomination || typeof syncedNomination !== 'object') {
    nominationSelectionSourceSeatId.value = null
    activeNomination.value = null
    nominationMarkedSeatIds.value = []
    nominationDeadVoteUsedSeatIdsSnapshot.value = []
    clearNominationRuntimeTimers()
    clearNominationRuntimeStateOnly()
    return
  }

  const nominatorSeatId = normalizeSeatId(syncedNomination.nominator_seat_id)
  const nomineeSeatId = normalizeSeatId(syncedNomination.nominee_seat_id)
  if (nominatorSeatId === null || nomineeSeatId === null || nominatorSeatId === nomineeSeatId) {
    nominationSelectionSourceSeatId.value = null
    activeNomination.value = null
    nominationMarkedSeatIds.value = []
    nominationDeadVoteUsedSeatIdsSnapshot.value = []
    clearNominationRuntimeTimers()
    clearNominationRuntimeStateOnly()
    return
  }

  activeNomination.value = {
    nominatorSeatId,
    nomineeSeatId,
  }
  nominationSelectionSourceSeatId.value = null
  nominationMarkedSeatIds.value = normalizeSeatIds(syncedNomination.marked_seat_ids)
  nominationDeadVoteUsedSeatIdsSnapshot.value = normalizeSeatIds(
    Array.isArray(syncedNomination.dead_vote_used_seat_ids_snapshot)
      ? syncedNomination.dead_vote_used_seat_ids_snapshot
      : props.deadVoteUsedSeatIds,
  )

  if (resyncClock) {
    nominationSyncServerNowMs.value = parseIsoTimeMs(syncedNomination.server_now) ?? Date.now()
    nominationSyncClientAtMs.value = Date.now()
  }

  const process = syncedNomination.process
  if (!process || typeof process !== 'object') {
    clearNominationRuntimeTimers()
    nominationCountdownSeconds.value = 0
    nominationSweepSeatId.value = null
    nominationSweepRunning.value = false
    nominationSweepRotationDegrees.value = null
    nominationTokenFlipActive.value = false
    nominationTokenFlippingSeatIds.value = []
    nominationTokenFlipDelayBySeatId.value = {}
    nominationTokenMaskedSeatIds.value = []
    nominationSyncSweepStepIndex.value = null
    resetNominationSweepSeatVoteMarkers()
    return
  }

  const nowMs = currentSyncedNominationNowMs()
  const tokenFlipStartedAtMs = parseIsoTimeMs(process.started_at)
  const tokenFlipAnimationMs = Math.max(0, Number(process.token_flip_animation_ms ?? NOMINATION_TOKEN_FLIP_ANIMATION_MS))
  const tokenFlipStaggerMs = Math.max(0, Number(process.token_flip_stagger_ms ?? NOMINATION_TOKEN_FLIP_STAGGER_MS))
  const tokenFlipSeatIds = normalizeSeatIdsPreserveOrder(process.token_flip_seat_ids)

  const nextFlipDelayBySeatId = {}
  const nextFlippingSeatIds = []
  const nextMaskedSeatIds = []
  let maxFlipEndMs = 0

  tokenFlipSeatIds.forEach((seatId, index) => {
    const delayMs = index * tokenFlipStaggerMs
    nextFlipDelayBySeatId[seatId] = delayMs

    if (!Number.isFinite(tokenFlipStartedAtMs)) {
      return
    }

    const seatFlipStartMs = tokenFlipStartedAtMs + delayMs
    const seatFlipEndMs = seatFlipStartMs + tokenFlipAnimationMs
    maxFlipEndMs = Math.max(maxFlipEndMs, seatFlipEndMs)

    if (nowMs >= seatFlipEndMs) {
      nextMaskedSeatIds.push(seatId)
      return
    }

    if (nowMs >= seatFlipStartMs && nowMs < seatFlipEndMs) {
      nextFlippingSeatIds.push(seatId)
    }
  })

  nominationTokenFlipDelayBySeatId.value = nextFlipDelayBySeatId
  nominationTokenFlippingSeatIds.value = nextFlippingSeatIds
  nominationTokenMaskedSeatIds.value = nextMaskedSeatIds
  nominationTokenFlipActive.value = Number.isFinite(tokenFlipStartedAtMs) && nowMs < maxFlipEndMs

  const sweepStartsAtMs = parseIsoTimeMs(process.sweep_starts_at)
  const withCountdown = Boolean(process.with_countdown)
  const countdownSeconds = Math.max(0, Number(process.countdown_seconds ?? 3))
  if (withCountdown && Number.isFinite(sweepStartsAtMs) && countdownSeconds > 0) {
    const remainingCountdownMs = sweepStartsAtMs - nowMs
    nominationCountdownSeconds.value = remainingCountdownMs > 0 ? Math.max(1, Math.ceil(remainingCountdownMs / 1000)) : 0
  } else {
    nominationCountdownSeconds.value = 0
  }

  const sweepStepMs = Math.max(1, Number(process.sweep_step_ms ?? 600))
  const sweepTransitionMs = Math.max(0, Number(process.sweep_transition_ms ?? 500))
  const sweepMarkerTriggerMs = nominationSweepMarkerTriggerOffsetMs(sweepStepMs, sweepTransitionMs)
  const sweepSequence = buildNominationSweepSequenceFromSeatIds(process.sweep_seat_ids)

  if (!Number.isFinite(sweepStartsAtMs) || sweepSequence.length === 0 || nowMs < sweepStartsAtMs) {
    nominationSweepRunning.value = false
    nominationSweepSeatId.value = null
    nominationSweepRotationDegrees.value = null
    nominationSyncSweepStepIndex.value = null
    resetNominationSweepSeatVoteMarkers()
  } else {
    const elapsedSweepMs = Math.max(0, nowMs - sweepStartsAtMs)
    if (resyncClock) {
      const triggeredStepIndex = Math.floor((elapsedSweepMs - sweepMarkerTriggerMs) / sweepStepMs)
      rebuildNominationSweepSeatVoteMarkersFromSequence(sweepSequence, triggeredStepIndex)
      nominationSyncSweepMarkerStepIndex.value =
        triggeredStepIndex >= 0 ? clampNumber(triggeredStepIndex, 0, sweepSequence.length - 1) : null
    }

    const stepIndex = Math.floor(elapsedSweepMs / sweepStepMs)
    const sweepFinished = stepIndex >= sweepSequence.length

    if (sweepFinished) {
      nominationSweepRunning.value = false
      nominationSweepSeatId.value = null
      nominationSweepRotationDegrees.value = null
      nominationSyncSweepStepIndex.value = null
      if (resyncClock) {
        nominationSyncSweepMarkerStepIndex.value = sweepSequence.length - 1
      }
    } else {
      const safeStepIndex = clampNumber(stepIndex, 0, sweepSequence.length - 1)
      const stepOffsetMs = elapsedSweepMs - (safeStepIndex * sweepStepMs)
      const currentStep = sweepSequence[safeStepIndex]
      let rotationDegrees = currentStep.rotation

      if (safeStepIndex > 0) {
        const previousStep = sweepSequence[safeStepIndex - 1]
        const transitionProgress =
          sweepTransitionMs > 0 ? clampNumber(stepOffsetMs / sweepTransitionMs, 0, 1) : 1
        rotationDegrees =
          previousStep.rotation + ((currentStep.rotation - previousStep.rotation) * transitionProgress)
      }

      nominationSweepRunning.value = true
      nominationSweepSeatId.value = currentStep.seatId
      nominationSweepRotationDegrees.value = rotationDegrees

      if (nominationSyncSweepStepIndex.value !== safeStepIndex) {
        nominationSyncSweepStepIndex.value = safeStepIndex
      }

      const markerReady = stepOffsetMs >= sweepMarkerTriggerMs
      if (markerReady && nominationSyncSweepMarkerStepIndex.value !== safeStepIndex) {
        nominationSyncSweepMarkerStepIndex.value = safeStepIndex
        if (shouldApplyNominationSweepMarkerAtStep(sweepSequence, safeStepIndex)) {
          markNominationSweepSeatVoteWithClock(currentStep.seatId)
        }
      }
    }
  }

  const hasPendingTokenFlip = Number.isFinite(tokenFlipStartedAtMs) && nowMs < maxFlipEndMs
  const sweepTotalDurationMs = sweepSequence.length > 0 ? sweepSequence.length * sweepStepMs : 0
  const hasPendingSweep =
    Number.isFinite(sweepStartsAtMs) &&
    sweepTotalDurationMs > 0 &&
    nowMs < (sweepStartsAtMs + sweepTotalDurationMs)
  const shouldTick = hasPendingTokenFlip || nominationCountdownSeconds.value > 0 || hasPendingSweep

  if (shouldTick) {
    if (nominationSyncTickIntervalId === null) {
      nominationSyncTickIntervalId = window.setInterval(() => {
        applyNominationRuntimeFromSyncedState({ resyncClock: false })
      }, 50)
    }
  } else {
    stopNominationSyncTicker()
  }
}

function clearNominationRuntimeTimers() {
  stopNominationSyncTicker()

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

  clearNominationSweepMarkerTimeouts()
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

  clearNominationSweepMarkerTimeouts()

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
  resetNominationSweepSeatVoteMarkers()

  const process = props.nominationState?.process
  const sweepStepMs = Math.max(1, Number(process?.sweep_step_ms ?? 600))
  const sweepTransitionMs = Math.max(0, Number(process?.sweep_transition_ms ?? 500))
  const sweepMarkerTriggerMs = nominationSweepMarkerTriggerOffsetMs(sweepStepMs, sweepTransitionMs)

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
  if (shouldApplyNominationSweepMarkerAtStep(sweepSequence, index)) {
    scheduleNominationSweepSeatVoteMarker(sweepSequence[index].seatId, sweepMarkerTriggerMs)
  }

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
    if (shouldApplyNominationSweepMarkerAtStep(sweepSequence, index)) {
      scheduleNominationSweepSeatVoteMarker(sweepSequence[index].seatId, sweepMarkerTriggerMs)
    }
  }, sweepStepMs)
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
  resetNominationSweepSeatVoteMarkers()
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
  if (!nominationActive.value || props.nominationSyncing) {
    return
  }

  emit('nomination-process-start', { withCountdown: true })
}

function handleNominationStart() {
  if (!nominationActive.value || props.nominationSyncing) {
    return
  }

  emit('nomination-process-start', { withCountdown: false })
}

function handleNominationMark() {
  if (!nominationActive.value) {
    return
  }
  if (props.nominationSyncing) {
    return
  }

  emit('nomination-mark')
}

function handleNominationClose() {
  if (!nominationActive.value) {
    resetNominationState()
    return
  }

  if (props.nominationSyncing) {
    return
  }

  emit('nomination-close')
}

function handleNominationHandToggle() {
  if (!currentUserCanToggleNominationHand.value || props.handUpdating || currentUserNominationHandDisabled.value) {
    return
  }

  emit('toggle-raised-hand', { source: 'nomination' })
}

function resetNominationState() {
  clearNominationRuntimeTimers()
  nominationSelectionSourceSeatId.value = null
  activeNomination.value = null
  nominationDeadVoteUsedSeatIdsSnapshot.value = []
  nominationCountdownSeconds.value = 0
  nominationSweepSeatId.value = null
  nominationSweepRunning.value = false
  nominationSweepRotationDegrees.value = null
  nominationTokenFlipActive.value = false
  nominationTokenFlippingSeatIds.value = []
  nominationTokenFlipDelayBySeatId.value = {}
  nominationTokenMaskedSeatIds.value = []
  nominationMarkedSeatIds.value = []
  resetNominationSweepSeatVoteMarkers()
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

  emit('nomination-begin', {
    nominatorSeatId: sourceSeatId,
    nomineeSeatId: normalizedTargetSeatId,
  })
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
  if (props.wakeSeatPickActive) {
    closeSeatContextMenu()
    return
  }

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

  if (props.wakeSeatPickActive) {
    closeSeatContextMenu()
    return
  }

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

  if (nominationActive.value && isSeatOccupied(normalizedSeatId)) {
    return
  }

  closeSeatContextMenu()
  emit('seat-token-click', normalizedSeatId)
}

function handleWakeSeatPick(seatId) {
  const normalizedSeatId = normalizeSeatId(seatId)
  if (normalizedSeatId === null || !props.wakeSeatPickActive) {
    return
  }

  closeSeatContextMenu()
  emit('wake-seat-pick', {
    seatId: normalizedSeatId,
    member: seatMember(normalizedSeatId),
    label: seatLabel(normalizedSeatId),
  })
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

  if (action === 'toggle-mark') {
    emit('occupied-seat-action', {
      action,
      seatId,
      member,
    })
    return
  }

  if (action === 'toggle-dead') {
    emit('occupied-seat-action', {
      action,
      seatId,
      member,
    })
    return
  }

  if (action === 'toggle-dead-vote') {
    emit('occupied-seat-action', {
      action,
      seatId,
      member,
    })
    return
  }

  if (action === 'set-seat-role') {
    emit('occupied-seat-action', {
      action,
      seatId,
      member,
    })
    return
  }

  if (action === 'wake-seat') {
    emit('occupied-seat-action', {
      action,
      seatId,
      member,
    })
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

    if (nominationSelectionActive.value && !nominationActive.value) {
      resetNominationState()
    }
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
        if (!tableSeatById.value.has(nominatorSeatId) || !tableSeatById.value.has(nomineeSeatId)) {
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
      if (!tableSeatById.value.has(nominatorSeatId) || !tableSeatById.value.has(nomineeSeatId)) {
        resetNominationState()
      }
    }
  },
  { deep: true },
)

watch(
  () => props.nominationState,
  () => {
    applyNominationRuntimeFromSyncedState({ resyncClock: true })
  },
  { deep: true, immediate: true },
)

watch(
  () => renderedSeatIds.value.join(','),
  () => {
    applyNominationRuntimeFromSyncedState({ resyncClock: false })
  },
)

watch(
  () => Number(props.roleDealAnimationKey ?? 0),
  (nextKey) => {
    if (!Number.isInteger(nextKey) || nextKey < 1) {
      return
    }

    const seatIds = [...renderedSeatIds.value]
    if (seatIds.length === 0) {
      return
    }

    clearRoleDealAnimation()

    const delayMap = {}
    seatIds.forEach((seatId, index) => {
      delayMap[seatId] = `${index * ROLE_DEAL_ANIMATION_STAGGER_MS}ms`
    })

    roleDealDelayBySeatId.value = delayMap
    roleDealAnimatingSeatIds.value = seatIds

    if (typeof window !== 'undefined') {
      const totalDurationMs = ROLE_DEAL_ANIMATION_MS + ((seatIds.length - 1) * ROLE_DEAL_ANIMATION_STAGGER_MS) + 120
      roleDealAnimationTimeoutId = window.setTimeout(() => {
        clearRoleDealAnimation()
      }, totalDurationMs)
    }
  },
)

onMounted(() => {
  const updateDimensions = () => {
    const element = tableCanvasRef.value
    if (element) tableDimensions.value = { width: element.clientWidth, height: element.clientHeight }
  }
  updateDimensions()
  tableResizeObserver = new ResizeObserver(updateDimensions)
  tableResizeObserver.observe(tableCanvasRef.value)
  window.addEventListener('pointerdown', handleGlobalPointerDown)
  window.addEventListener('keydown', handleGlobalKeyDown)
})

onBeforeUnmount(() => {
  tableResizeObserver?.disconnect()
  clearRoleDealAnimation()
  clearNominationRuntimeTimers()
  window.removeEventListener('pointerdown', handleGlobalPointerDown)
  window.removeEventListener('keydown', handleGlobalKeyDown)
})

function tableSeatStyle(seat) {
  const member = seatMember(seat.id)
  let background = 'var(--seat-image-1)'
  let transform = 'none'
  let seatFilter = 'none'
  const geometry = tableGeometry.value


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
  }

  const seatFilterParts = []
  if (isSeatDead(seat.id)) {
    seatFilterParts.push('grayscale(1)', 'saturate(0)', 'contrast(1.04)', 'brightness(0.72)')
  }
  if (member?.isOnline === false) {
    seatFilterParts.push('grayscale(0.95)', 'saturate(0.55)', 'brightness(0.75)')
  }
  if (seatFilterParts.length > 0) {
    seatFilter = seatFilterParts.join(' ')
  }


  return {
    '--seat-x': seat.x.toFixed(6),
    '--seat-y': seat.y.toFixed(6),
    '--seat-background': background,
    '--seat-transform': transform,
    '--seat-filter': seatFilter,
    '--token-size': `${geometry.tokenSize}px`,
    '--table-player-orbit': `${geometry.playerOrbit}px`,
    '--table-token-orbit': `${geometry.tokenOrbit}px`,
    '--seat-count': tableSeats.value.length,
    '--seat-avatar-size': `${geometry.avatarSize}px`,
  }
}
</script>

<template>
  <section ref="tableCanvasRef" class="table-canvas" :style="{ '--table-ring-size': `${tableGeometry.size}px` }">
    <div class="table-ring" :aria-label="`Игровой стол на ${renderedSeatCount} мест`">
      <div
        v-for="seat in tableSeats"
        :key="`table-token-${seat.id}`"
        class="table-token"
        :class="{
          'is-role-deal-animating': isRoleDealAnimating(seat.id),
          'is-dimmed-by-nomination': isNominationDimmedSeat(seat.id),
          'is-nomination-source': isNominationSourceSeat(seat.id),
          'is-nomination-target': isNominationTargetSeat(seat.id),
        }"
        :style="tableSeatStyle(seat)"
      >
        <Token
          class="table-seat-token"
          :class="{
            'is-dead': isSeatDead(seat.id),
            'is-role-deal-animating': isRoleDealAnimating(seat.id),
            'is-nomination-token-hidden': isNominationTokenMasked(seat.id),
            'is-nomination-token-flipping': isNominationTokenFlipping(seat.id),
            'is-nomination-token-marked': isNominationMarkedSeat(seat.id),
          }"
          :style="{
            '--nomination-token-flip-delay': seatTokenFlipDelayMs(seat.id),
            '--token-order-right': seat.x > 0 ? '-20%' : '87%',
            '--role-deal-delay': seatRoleDealDelayMs(seat.id),
          }"
          :aria-label="seatTokenAriaLabel(seat.id)"
          :team="seatTokenRole(seat.id)?.team ?? 'townsfolk'"
          :image-src="isNominationTokenMasked(seat.id) ? '' : (seatTokenRole(seat.id)?.image ?? '')"
          :arc-label="isNominationTokenMasked(seat.id) ? '' : (seatTokenRole(seat.id)?.name ?? '')"
          :order-label="isNominationTokenMasked(seat.id) ? '' : seatTokenOrderLabel(seat.id)"
          :tooltip="isNominationTokenMasked(seat.id) ? '' : (seatTokenRole(seat.id)?.ability ?? '')"
          @animationend="handleSeatTokenAnimationEnd(seat.id, $event)"
          @click="handleSeatTokenClick(seat.id)"
        />
        <img
          v-if="isSeatDead(seat.id)"
          class="table-seat-token-shroud"
          :class="{ 'is-vote-used': isSeatDeadVoteUsed(seat.id) }"
          :src="seatTokenShroudImage"
          alt=""
          aria-hidden="true"
        />
        <div v-if="isNominationMarkedSeat(seat.id)" class="table-seat-token-mark" aria-hidden="true">
          <NominationSkullIcon class="table-seat-token-mark-icon" />
        </div>
        <div
          v-if="isSeatNightInfoMarked(seat.id)"
          class="table-seat-token-night-info-mark"
          :class="`is-state-${seatNightInfoState(seat.id)}`"
          aria-hidden="true"
        >
          <NightInfoThumbUpIcon
            v-if="seatNightInfoState(seat.id) === 'acknowledged'"
            class="table-seat-token-night-info-mark-icon"
          />
          <NightInfoEyeSlashIcon v-else class="table-seat-token-night-info-mark-icon" />
        </div>
      </div>

      <div
        v-for="seat in tableSeats"
        :key="`table-player-${seat.id}`"
        class="table-player"
        :class="{
          'has-top-label': seat.y <= -0.3,
          'is-clickable': isSeatClickable(seat.id),
          'is-seat-manageable': canOpenSeatContextMenu(seat.id),
          'is-seat-menu-open': seatContextMenu?.seatId === seat.id,
          'is-dead': isSeatDead(seat.id),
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
        <div class="table-player-avatar">
          <div class="avatar"></div>
          <button
            v-if="showWakeSeatPickButton(seat.id)"
            type="button"
            class="table-wake-seat-pick-button"
            :aria-label="`Выбрать ${seatLabel(seat.id)}`"
            @click.stop="handleWakeSeatPick(seat.id)"
          >
            <i class="ri-user-3-line" aria-hidden="true"></i>
          </button>
          <button
            v-if="showNominationTargetButton(seat.id)"
            type="button"
            class="table-nomination-target-button"
            :disabled="props.nominationSyncing"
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
        <span class="table-player-name" :title="seatLabel(seat.id)">{{ seatLabel(seat.id) }}</span>
      </div>

      <div
        v-for="seat in tableSeats"
        :key="`table-hand-${seat.id}`"
        class="table-seat-raised-hand-layer"
        :class="{ 'is-over-token': nominationActive && shouldShowSeatRaisedHandLayer(seat.id) }"
        :style="tableSeatStyle(seat)"
        aria-hidden="true"
      >
        <transition name="table-raised-hand">
          <div
            v-if="shouldShowSeatRaisedHandLayer(seat.id)"
            class="table-seat-raised-hand"
            :class="[
              { 'is-over-token': nominationActive },
              seatRaisedHandDisplay(seat.id).kind !== 'hand' ? `is-display-${seatRaisedHandDisplay(seat.id).kind}` : '',
            ]"
            :style="seatRaisedHandStyle(seat)"
          >
            <span
              v-if="seatRaisedHandDisplay(seat.id).kind === 'vote'"
              class="table-seat-raised-hand-value is-vote"
            >
              {{ seatRaisedHandDisplay(seat.id).text }}
            </span>
            <svg
              v-else-if="seatRaisedHandDisplay(seat.id).kind === 'miss'"
              class="table-seat-raised-hand-miss-icon"
              viewBox="0 0 64 64"
              fill="none"
              aria-hidden="true"
            >
              <path
                d="M19 19 L45 45"
                stroke="currentColor"
                stroke-width="8"
                stroke-linecap="round"
                stroke-linejoin="round"
              />
              <path
                d="M45 19 L19 45"
                stroke="currentColor"
                stroke-width="8"
                stroke-linecap="round"
                stroke-linejoin="round"
              />
            </svg>
            <HandRaiseIcon v-else class="table-seat-raised-hand-icon" />
          </div>
        </transition>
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
      <p class="table-nomination-controls-title">
        Для номинации требуется {{ nominationRequiredVotes }} голосов
      </p>
      <div class="table-nomination-controls-row">
        <button
          type="button"
          class="table-nomination-control-button"
          :disabled="nominationCountdownActive || props.nominationSyncing"
          @click="handleNominationCountdownStart"
        >
          Отсчет
        </button>
        <button
          type="button"
          class="table-nomination-control-button"
          :disabled="nominationCountdownActive || props.nominationSyncing"
          @click="handleNominationStart"
        >
          Начать
        </button>
        <button
          type="button"
          class="table-nomination-control-button"
          :disabled="!canToggleNominationMark"
          @click="handleNominationMark"
        >
          {{ nominationMarkActionLabel }}
        </button>
        <button
          type="button"
          class="table-nomination-control-button is-danger"
          :disabled="props.nominationSyncing"
          @click="handleNominationClose"
        >
          Закрыть
        </button>
      </div>
    </div>

    <div
      v-else-if="currentUserCanToggleNominationHand"
      class="table-nomination-controls is-player"
      role="group"
      aria-label="Голосование в номинации"
    >
      <p class="table-nomination-controls-title">
        Для номинации требуется {{ nominationRequiredVotes }} голосов
      </p>
      <div class="table-nomination-controls-row">
        <button
          type="button"
          class="table-nomination-control-button is-hand"
          :disabled="props.handUpdating || currentUserNominationHandDisabled"
          @click="handleNominationHandToggle"
        >
          <HandRaiseIcon class="table-nomination-control-hand-icon" aria-hidden="true" />
          <span>{{ nominationHandActionLabel }}</span>
        </button>
      </div>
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

    <Transition name="context-menu">
      <div
        v-if="seatContextMenu"
        ref="seatContextMenuRef"
        class="table-seat-context-menu" role="menu" aria-label="Действия с местом"
        :style="{ left: `${seatContextMenu.left}px`, top: `${seatContextMenu.top}px` }"
        @click.stop
        @contextmenu.prevent
      >
        <button
          v-for="item in seatContextMenu.items"
          :key="item.key"
          type="button"
          class="table-seat-context-button" role="menuitem"
          :class="{ 'is-danger': item.variant === 'danger' }"
          :disabled="managingSeats"
          @click="handleSeatContextAction(item.key)"
        >
          <i :class="item.icon" aria-hidden="true"></i>
          <span>{{ item.label }}</span>
        </button>
      </div>
    </Transition>
  </section>
</template>

<style scoped lang="scss" src="@/assets/scss/components/game-table.scss"></style>

