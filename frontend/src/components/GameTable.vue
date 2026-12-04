<script setup>
import { getTableGeometry } from '@/lib/tableGeometry'
import { getTableSeatNumber } from '@/lib/tableSeatNumber'
import { isTableVote } from '@/features/play/constants/tableVote'
import { isLilMonstaDemonReminder } from '@/features/play/constants/lilMonsta'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import VoiceLevelBar from '@/components/VoiceLevelBar.vue'
import TableMediaTrack from '@/components/TableMediaTrack.vue'
import defaultAvatarImage from '@/assets/image/avatar.png'
import HandRaiseIcon from '@/components/HandRaiseIcon.vue'
import NightInfoEyeSlashIcon from '@/components/NightInfoEyeSlashIcon.vue'
import NightInfoThumbUpIcon from '@/components/NightInfoThumbUpIcon.vue'
import NominationSkullIcon from '@/components/NominationSkullIcon.vue'
import Token from '@/components/Token.vue'
import TableContextMenu from '@/components/TableContextMenu.vue'
import clockSoundUrl from '@/assets/sound/clock.wav'
import nominationArrowMainImage from '@/assets/image/arrow-main.png'
import nominationArrowNominateImage from '@/assets/image/arrow-nomination.png'
import nominationArrowSecondaryImage from '@/assets/image/arrow-secondary.png'
import seatTokenShroudImage from '@/assets/image/shroud.png'
import goodReminderImage from '@/assets/image/good.webp'
import evilReminderImage from '@/assets/image/evil.webp'
import { playAudioElementWithVolume } from '@/lib/sound'
import { useSettingsStore } from '@/stores/settings'

const DEFAULT_TABLE_SEAT_IDS = Array.from({ length: 12 }, (_, index) => index + 1)
const MAX_VISIBLE_TABLE_SEAT_COUNT = 20
const MAX_SELECTABLE_TABLE_SEAT_COUNT = 12
const NOMINATION_TOKEN_FADE_ANIMATION_MS = 250
const NOMINATION_TOKEN_ANIMATION_TOTAL_MS = NOMINATION_TOKEN_FADE_ANIMATION_MS
const NOMINATION_TOKEN_FLIP_STAGGER_MS = 50
const ROLE_DEAL_ANIMATION_MS = 980
const ROLE_DEAL_ANIMATION_STAGGER_MS = 54

const props = defineProps({
  voiceLevels: { type: Object, default: () => ({}) },
  audioStates: { type: Object, default: () => ({}) },
  cameras: { type: Object, default: () => ({}) },
  voiceParticipants: { type: Array, default: () => [] },
  voiceMemberIds: { type: Array, default: () => [] },
  voiceChannelActive: Boolean,
  members: {
    type: Array,
    default: () => [],
  },
  seatIds: {
    type: Array,
    default: () => Array.from({ length: 12 }, (_, index) => index + 1),
  },
  pendingDeathSeats: { type: Array, default: () => [] },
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
  canManageReminderTokens: {
    type: Boolean,
    default: false,
  },
  removableReminderTokenIds: {
    type: Array,
    default: () => [],
  },
  isNightPhase: {
    type: Boolean,
    default: false,
  },
  grimoireRevealState: {
    type: String,
    default: '',
  },
  grimoireRevealedSeatIds: {
    type: Array,
    default: () => [],
  },
  wakeSeatPickActive: {
    type: Boolean,
    default: false,
  },
  managingSeats: {
    type: Boolean,
    default: false,
  },
  seatSettingsActive: Boolean,
  seatSwapError: {
    type: String,
    default: '',
  },
  canCallMember: { type: Function, required: true },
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
  reminderTokens: {
    type: Object,
    default: () => ({}),
  },
  reminderRoleCatalog: {
    type: Array,
    default: () => [],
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
  bansheeAbilitySeatIds: {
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
  nominationMicrophoneStage: {
    type: String,
    default: 'nomination',
  },
  tableVoteError: {
    type: String,
    default: '',
  },
  fiddlerPicking: Boolean,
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
  roleDeal: {
    type: Object,
    default: null,
  },
})

const emit = defineEmits([
  'take-seat',
  'remove-seat',
  'swap-seat-players',
  'add-seat',
  'clear-empty-seats',
  'close-seat-settings',
  'occupied-seat-action',
  'seat-token-click',
  'grimoire-reveal-seat',
  'wake-seat-pick',
  'nomination-begin',
  'nomination-process-start',
  'nomination-mark',
  'nomination-close',
  'nomination-microphone-stage',
  'table-vote',
  'cancel-fiddler-picking',
  'toggle-raised-hand',
  'dead-vote-used',
  'reminder-add',
  'reminder-remove',
])
const settingsStore = useSettingsStore()

const tableCanvasRef = ref(null)
const tableDimensions = ref({ width: 0, height: 0 })
let tableResizeObserver
const voiceRailActive = computed(() => props.voiceChannelActive && props.voiceParticipants.length > 0)
const voiceAvatarSize = computed(() => Math.max(108, Math.min(224, tableDimensions.value.height * 0.28)))
const voiceRailRows = computed(() => Math.max(1, Math.floor((tableDimensions.value.height - 36) / (voiceAvatarSize.value + 30))))
const voiceRailColumns = computed(() => Math.ceil(props.voiceParticipants.length / voiceRailRows.value))
const voiceRailWidth = computed(() => voiceRailActive.value ? voiceRailColumns.value * (voiceAvatarSize.value + 18) + 18 : 0)
const tableGeometry = computed(() => getTableGeometry(
  Math.max(0, tableDimensions.value.width - voiceRailWidth.value),
  tableDimensions.value.height,
  tableSeats.value.length,
))
const seatContextMenuRef = ref(null)
const seatContextMenu = ref(null)
const draggedSeatId = ref(null)
const seatDropTargetId = ref(null)
const seatDragPreview = ref(null)
let seatDragStart = null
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
const expandedReminderSeatIds = ref(new Set())
const hoveredPlayerReminderSeatIds = ref(new Set())
const nominationSweepSeatVoteMarkers = ref({})
const nominationSweepVoteCounter = ref(0)
const nominationSyncSweepMarkerStepIndex = ref(null)
const nominationDeadVoteUsedSeatIdsSnapshot = ref([])
const roleDealAnimatingSeatIds = ref([])
const roleDealDelayBySeatId = ref({})
const grimoireRevealDelays = ref({})
let grimoireRevealTimeoutId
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

const configuredSeatIds = computed(() => normalizeSeatIdsPreserveOrder(props.seatIds))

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

  return mergedSeatIds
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
const bansheeAbilitySeatIdSet = computed(() => new Set(normalizeSeatIds(props.bansheeAbilitySeatIds)))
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
    nomineeSeatId > 0
  )
})

const nominationSpeakerSeatId = computed(() => {
  if (!nominationActive.value) return null
  if (props.nominationMicrophoneStage === 'nomination') return activeNomination.value.nominatorSeatId
  if (props.nominationMicrophoneStage === 'protection') return activeNomination.value.nomineeSeatId
  return null
})

const nominationCountdownActive = computed(() => nominationCountdownSeconds.value > 0)
const secretBallot = ref(false)
const isSecretNomination = computed(() => Boolean(props.nominationState?.process?.secret_ballot))
const hideNominationVotes = computed(() => isSecretNomination.value && !props.canManageSeats)
const nominationInProgress = computed(() => (
  nominationCountdownActive.value || nominationTokenFlipActive.value || nominationSweepRunning.value
))
const canUseSecretBallot = computed(() => props.canManageSeats
  && Object.values(props.seatTokenRoles).some(role => role?.id === 'organgrinder'))

watch(
  [
    () => props.nominationState?.nominator_seat_id,
    () => props.nominationState?.nominee_seat_id,
    () => props.nominationState?.process?.started_at,
  ],
  () => { secretBallot.value = isSecretNomination.value },
  { immediate: true },
)

const tableVoteRound = computed(() => isTableVote(props.nominationState) ? props.nominationState : null)
const fiddlerFirstSeatId = ref(null)

watch(() => props.fiddlerPicking, () => {
  fiddlerFirstSeatId.value = null
})

function pickFiddlerSeat(seatId) {
  if (!props.canManageSeats || props.nominationSyncing || props.seatSettingsActive) return

  if (fiddlerFirstSeatId.value === null || fiddlerFirstSeatId.value === seatId
    || !tableSeatById.value.has(fiddlerFirstSeatId.value)) {
    fiddlerFirstSeatId.value = fiddlerFirstSeatId.value === seatId ? null : seatId
    return
  }

  emit('table-vote', { action: 'open', type: 'fiddler', candidateSeatIds: [fiddlerFirstSeatId.value, seatId] })
}
const tableVoteCountdown = ref(0)
const tableVoteFinished = computed(() => Boolean(tableVoteRound.value?.ends_at) && tableVoteCountdown.value === 0)
const canToggleSeatDeath = computed(() => (
  props.canManageSeats && !props.seatSettingsActive && !props.fiddlerPicking
  && !props.wakeSeatPickActive && !props.grimoireRevealState
  && !nominationCountdownActive.value && !nominationSweepRunning.value
  && (!tableVoteRound.value || tableVoteFinished.value)
))
const tableVoteTargets = computed(() => new Set(tableVoteRound.value?.target_seat_ids ?? []))
const tableVoteResult = computed(() => {
  const counts = new Map()
  for (const vote of Object.values(tableVoteRound.value?.votes ?? {})) {
    const target = vote.target_seat_id
    counts.set(target, (counts.get(target) ?? 0) + 1)
  }
  const votes = Math.max(0, ...counts.values())
  const winners = [...counts].filter(([, count]) => count === votes).map(([seatId]) => seatId)
  return { votes, winners: new Set(winners) }
})
const tableVoteSelectedSeatId = computed(() => tableVoteForSeat(currentUserSeatNumber.value))
const tableVoteCenterNames = computed(() => {
  if (tableVoteFinished.value) {
    return [...tableVoteResult.value.winners].sort((a, b) => a - b).map(seatLabel)
  }
  if (tableVoteRound.value && !tableVoteCountdown.value && tableVoteSelectedSeatId.value !== null) {
    return [seatLabel(tableVoteSelectedSeatId.value)]
  }
  return []
})

watch(() => tableVoteRound.value?.ends_at, (endsAt, previous, onCleanup) => {
  const deadline = Date.parse(endsAt)
  if (!Number.isFinite(deadline)) {
    tableVoteCountdown.value = 0
    return
  }
  const serverNow = Date.parse(tableVoteRound.value.server_now)
  const localDeadline = Date.now() + deadline - (Number.isFinite(serverNow) ? serverNow : Date.now())
  const updateCountdown = () => {
    tableVoteCountdown.value = Math.max(0, Math.ceil((localDeadline - Date.now()) / 1000))
  }
  updateCountdown()
  if (!tableVoteCountdown.value) return

  const timer = window.setInterval(() => {
    updateCountdown()
    if (!tableVoteCountdown.value) window.clearInterval(timer)
  }, 50)
  onCleanup(() => window.clearInterval(timer))
}, { immediate: true })

function tableVoteForSeat(seatId) {
  const vote = tableVoteRound.value?.votes?.[seatMember(seatId)?.id]
  return vote?.seat_id === seatId ? vote.target_seat_id : null
}

function showTableVoteTarget(seatId) {
  return tableVoteRound.value && !tableVoteFinished.value
    && tableVoteTargets.value.has(seatId)
    && (tableVoteRound.value.type !== 'lilmonsta' || !isSeatDead(seatId))
}

function canVoteForSeat(seatId) {
  return currentUserSeatNumber.value !== null && showTableVoteTarget(seatId)
}

function tableVotePointerStyle(seat) {
  const target = tableSeatById.value.get(tableVoteForSeat(seat.id))
  const x = target && target.id !== seat.id ? target.x - seat.x : seat.x
  const y = target && target.id !== seat.id ? target.y - seat.y : seat.y
  return {
    '--pointing-angle': `${Math.atan2(y, x) * 180 / Math.PI + 90}deg`,
  }
}

function canOpenBoomdandyVote(seatId) {
  return props.canManageSeats && !props.seatSettingsActive && !props.fiddlerPicking && !props.managingSeats && !props.nominationSyncing
    && !props.nominationState && !props.grimoireRevealState && !props.wakeSeatPickActive
    && seatTokenRole(seatId)?.id === 'boomdandy'
}

function handleRoleTokenContextMenu(event, seatId) {
  if (!canOpenBoomdandyVote(seatId)) {
    handleSeatContextMenu(event, seatId)
    return
  }

  event.preventDefault()
  openSeatContextMenu(event, seatId, [
    { key: 'table-vote', label: 'Начать голосование', icon: 'ri-checkbox-circle-line' },
    ...seatContextMenuItems(seatId),
  ])
}

function handleReminderContextMenu(event, seatId, reminder) {
  if (!props.canManageSeats || !isLilMonstaDemonReminder(reminder)) return

  event.preventDefault()
  event.stopPropagation()
  expandReminderTokens(seatId)
  openSeatContextMenu(event, seatId, [
    { key: 'lilmonsta-vote', label: 'Запустить голосование', icon: 'ri-checkbox-circle-line' },
  ], 'lilmonsta-reminder')
}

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

function seatAudioState(seatId) {
  const memberId = seatMember(seatId)?.id
  return memberId == null ? null : props.audioStates[String(memberId)] ?? null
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

function showsOwnSecretHand(seatId) {
  return hideNominationVotes.value && seatId === currentUserSeatNumber.value && currentUserNominationHandRaised.value
}

function shouldShowSeatRaisedHandLayer(seatId) {
  return nominationSeatVoteMarker(seatId) !== null
    || (hideNominationVotes.value ? showsOwnSecretHand(seatId) : isSeatRaisedHandVisible(seatId))
}

function seatRaisedHandDisplay(seatId) {
  const marker = nominationSeatVoteMarker(seatId)
  if (marker) {
    if (marker.type === 'hidden' || marker.type === 'confirmed') {
      return { kind: marker.type, text: '' }
    }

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

function hasEligibleNominationVote(seatId) {
  const canCountVote = !isSeatDead(seatId) || isBansheeWithAbility(seatId) || !isSeatDeadVoteUsedForCurrentNomination(seatId)
  return canCountVote && isSeatRaisedHandVisible(seatId)
}

function secretNominationMarker(seatId) {
  if (seatId !== currentUserSeatNumber.value) return { type: 'hidden' }

  const startedAt = props.nominationState?.process?.started_at
  const previous = nominationSeatVoteMarker(seatId)
  if (previous && previous.startedAt === startedAt) return previous

  return { type: hasEligibleNominationVote(seatId) ? 'confirmed' : 'miss', startedAt }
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
  if (hideNominationVotes.value) {
    nominationSweepSeatVoteMarkers.value = { ...nextMarkers, [normalizedSeatId]: secretNominationMarker(normalizedSeatId) }
    return true
  }

  if (hasEligibleNominationVote(normalizedSeatId)) {
    const voteWeight = seatVoteWeight(normalizedSeatId)
    const nextOrder = Number(nominationSweepVoteCounter.value ?? 0) + voteWeight
    nominationSweepVoteCounter.value = nextOrder
    nextMarkers[normalizedSeatId] = { type: 'vote', order: nextOrder }
    if (props.canManageSeats && isSeatDead(normalizedSeatId) && !isBansheeWithAbility(normalizedSeatId) && !isSeatDeadVoteUsed(normalizedSeatId)) {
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

    if (hideNominationVotes.value) {
      nextMarkers[stepSeatId] = secretNominationMarker(stepSeatId)
      continue
    }

    if (hasEligibleNominationVote(stepSeatId)) {
      voteOrder += seatVoteWeight(stepSeatId)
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

function isBansheeWithAbility(seatId) {
  if (bansheeAbilitySeatIdSet.value.has(Number(seatId))) return true
  if (!props.canManageSeats) return false

  const role = seatTokenRole(seatId)
  const roleId = String(role?.id ?? role?.code ?? '').trim().toLowerCase()
  if (roleId !== 'banshee') return false

  return reminderTokensForSeat(seatId).some((token) => (
    String(token?.label ?? '').trim().toLocaleLowerCase('ru') === 'есть способность'
  ))
}

function isDeadBansheeWithAbility(seatId) {
  return isSeatDead(seatId) && isBansheeWithAbility(seatId)
}

function seatVoteWeight(seatId) {
  return isSeatDead(seatId) && isBansheeWithAbility(seatId) ? 2 : 1
}

const grimoireRevealedSeatSet = computed(() => new Set(props.grimoireRevealedSeatIds.map(Number)))

watch(() => [...grimoireRevealedSeatSet.value].sort().join(','), (seatKey, previousKey) => {
  const previousSeats = new Set(previousKey.split(',').map(Number))
  const newlyRevealedSeats = tableSeats.value.filter(({ id }) => (
    grimoireRevealedSeatSet.value.has(id) && !previousSeats.has(id)
  ))
  const delays = Object.fromEntries(Object.entries(grimoireRevealDelays.value)
    .filter(([id]) => grimoireRevealedSeatSet.value.has(Number(id))))

  if (newlyRevealedSeats.length === 0) {
    grimoireRevealDelays.value = delays
    return
  }

  const stagger = Math.min(42, 320 / Math.max(1, newlyRevealedSeats.length - 1))
  newlyRevealedSeats.forEach(({ id }, index) => {
    delays[id] = Math.round(index * stagger)
  })
  grimoireRevealDelays.value = delays

  window.clearTimeout(grimoireRevealTimeoutId)
  grimoireRevealTimeoutId = window.setTimeout(() => {
    grimoireRevealDelays.value = {}
  }, Math.max(...Object.values(delays)) + 600)
})

function isGrimoireSeatMasked(seatId) {
  return props.grimoireRevealState === 'masked' && !grimoireRevealedSeatSet.value.has(seatId)
}

function reminderTokensForSeat(seatId) {
  const tokens = props.reminderTokens?.[seatId]
  if (!Array.isArray(tokens)) return []

  return tokens.map((token, index) => {
    if (typeof token === 'string') {
      const label = token.trim()
      return label ? { id: `legacy:${label}`, label, role_id: null } : null
    }
    if (!token || typeof token !== 'object') return null

    const label = String(token.label ?? '').trim()
    if (!label) return null
    return {
      id: String(token.id ?? '').trim() || `legacy:${label}:${index}`,
      label,
      role_id: String(token.role_id ?? '').trim() || null,
    }
  }).filter(Boolean)
}

function reminderTokenSize(geometry = tableGeometry.value) {
  const seatCount = tableSeats.value.length
  const seatScale = Math.max(0.88, Math.min(1.08, 1 + (12 - seatCount) * 0.01))
  return geometry.size * 0.066 * seatScale
}

function reminderRayStyle(seat) {
  const geometry = tableGeometry.value
  const size = reminderTokenSize(geometry)
  const seatAngle = Math.atan2(seat.y, seat.x)
  const angle = seatAngle + Math.PI
  const tokenCount = reminderTokensForSeat(seat.id).length
  const firstRadius = geometry.tokenOrbit - geometry.tokenSize / 2 - 8 - size / 2
  const expandedStride = size + 8
  const width = Math.max(firstRadius + size, (tokenCount + 1) * expandedStride + size)

  return {
    left: `${geometry.size / 2 + Math.cos(seatAngle) * firstRadius}px`,
    top: `${geometry.size / 2 + Math.sin(seatAngle) * firstRadius - (size + 16) / 2}px`,
    width: `${width}px`,
    height: `${size + 16}px`,
    '--reminder-ray-angle': `${angle}rad`,
    '--reminder-counter-angle': `${-angle}rad`,
    '--reminder-size': `${size}px`,
    '--reminder-token-image': 'var(--image-reminder-token)',
  }
}

function reminderRoleForToken(token) {
  const normalizedToken = String(token?.label ?? token ?? '').trim()
  if (!normalizedToken) return null

  if (String(token?.id ?? '').startsWith('custom:')) return null

  const roleId = String(token?.role_id ?? '').trim()
  if (roleId) {
    return props.reminderRoleCatalog.find((role) => String(role?.id ?? '').trim() === roleId) ?? null
  }

  return props.reminderRoleCatalog.find((role) => {
    const reminders = [
      ...(Array.isArray(role?.reminders) ? role.reminders : []),
      ...(Array.isArray(role?.remindersGlobal) ? role.remindersGlobal : []),
      ...(Array.isArray(role?.reminders_global) ? role.reminders_global : []),
    ]
    return reminders.some((reminder) => String(reminder ?? '').trim() === normalizedToken)
  }) ?? null
}

function reminderTokenIconImage(token) {
  const label = String(token?.label ?? token ?? '').trim()
  if (label === 'Добро') return goodReminderImage
  if (label === 'Зло') return evilReminderImage
  if (String(token?.id ?? '').startsWith('custom:')) return 'var(--image-other-reminder)'

  const roleImage = reminderRoleForToken(token)?.image
  if (typeof roleImage === 'string' && roleImage.trim()) return roleImage.trim()
  return ''
}

function reminderTokenStyle(seat, index, token = '') {
  const geometry = tableGeometry.value
  const size = reminderTokenSize(geometry)
  const expanded = expandedReminderSeatIds.value.has(seat.id)
  const stride = expanded ? size + 8 : Math.max(10, size * 0.22)
  const seatAngle = Math.atan2(seat.y, seat.x)
  const iconImage = reminderTokenIconImage(token)

  return {
    left: `${index * stride}px`,
    top: '50%',
    '--reminder-size': `${size}px`,
    '--reminder-counter-angle': `${-(seatAngle + Math.PI)}rad`,
    '--reminder-role-image': iconImage.startsWith('var(')
      ? iconImage
      : iconImage ? `url("${iconImage}")` : 'none',
    zIndex: index + 1,
  }
}

function reminderTokenLabelId(seatId, tokenIndex) {
  return `reminder-label-${seatId}-${tokenIndex}`
}

function openReminderTokenPicker(seatId) {
  if (!props.canManageReminderTokens) return
  const seat = tableSeatById.value.get(Number(seatId))
  if (!seat) return
  emit('reminder-add', Number(seatId))
}

function expandReminderTokens(seatId) {
  const nextExpandedSeatIds = new Set(expandedReminderSeatIds.value)
  nextExpandedSeatIds.add(Number(seatId))
  expandedReminderSeatIds.value = nextExpandedSeatIds
}

function collapseReminderTokens() {
  expandedReminderSeatIds.value = new Set()
  hoveredPlayerReminderSeatIds.value = new Set()
}

function collapseReminderTokensForSeat(seatId) {
  const normalizedSeatId = Number(seatId)
  const nextHoveredSeatIds = new Set(hoveredPlayerReminderSeatIds.value)
  nextHoveredSeatIds.delete(normalizedSeatId)
  hoveredPlayerReminderSeatIds.value = nextHoveredSeatIds

  const nextExpandedSeatIds = new Set(expandedReminderSeatIds.value)
  nextExpandedSeatIds.delete(normalizedSeatId)
  expandedReminderSeatIds.value = nextExpandedSeatIds
}

function handleReminderPlayerLeave(event, seatId) {
  const normalizedSeatId = Number(seatId)
  const nextHoveredSeatIds = new Set(hoveredPlayerReminderSeatIds.value)
  nextHoveredSeatIds.delete(normalizedSeatId)
  hoveredPlayerReminderSeatIds.value = nextHoveredSeatIds

  const relatedRay = event.relatedTarget?.closest?.('.table-reminder-ray')
  if (Number(relatedRay?.dataset.seatId) === normalizedSeatId) return
  collapseReminderTokensForSeat(normalizedSeatId)
}

function expandReminderTokensFromPlayer(seatId) {
  const normalizedSeatId = Number(seatId)
  const nextHoveredSeatIds = new Set(hoveredPlayerReminderSeatIds.value)
  nextHoveredSeatIds.add(normalizedSeatId)
  hoveredPlayerReminderSeatIds.value = nextHoveredSeatIds
  expandReminderTokens(normalizedSeatId)
}

function handleReminderPointerMove(event) {
  if (expandedReminderSeatIds.value.size === 0) return
  const canvas = tableCanvasRef.value
  if (!canvas) {
    collapseReminderTokens()
    return
  }

  const bounds = canvas.getBoundingClientRect()
  const geometry = tableGeometry.value
  const offsetX = event.clientX - bounds.left - bounds.width / 2
  const offsetY = event.clientY - bounds.top - bounds.height / 2
  const nextExpandedSeatIds = new Set(expandedReminderSeatIds.value)

  nextExpandedSeatIds.forEach((seatId) => {
    if (hoveredPlayerReminderSeatIds.value.has(seatId)) return

    const seat = tableSeatById.value.get(seatId)
    if (!seat) {
      nextExpandedSeatIds.delete(seatId)
      return
    }

    const size = reminderTokenSize(geometry)
    const seatAngle = Math.atan2(seat.y, seat.x)
    const alongRay = geometry.tokenOrbit - (offsetX * Math.cos(seatAngle) + offsetY * Math.sin(seatAngle))
    const acrossRay = Math.abs(-offsetX * Math.sin(seatAngle) + offsetY * Math.cos(seatAngle))
    const tokenCount = reminderTokensForSeat(seatId).length
    const rayStart = geometry.tokenSize / 2 + 8
    const rayEnd = rayStart + size + ((tokenCount + 1) * (size + 8))

    if (alongRay < rayStart || alongRay > rayEnd || acrossRay > (size + 16) / 2) {
      nextExpandedSeatIds.delete(seatId)
    }
  })

  if (nextExpandedSeatIds.size !== expandedReminderSeatIds.value.size) {
    expandedReminderSeatIds.value = nextExpandedSeatIds
  }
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
  const seatNumber = getTableSeatNumber(renderedSeatIds.value, seatId)
  const roleName = String(seatTokenRole(seatId)?.name ?? '').trim()
  if (roleName) {
    return `Роль места ${seatNumber}: ${roleName}. Изменить роль`
  }

  return `Выбрать роль для места ${seatNumber}`
}

function seatLabel(seatId) {
  const member = seatMember(seatId)
  const memberName = String(member?.name ?? '').trim()
  if (memberName) return memberName

  return `Место ${getTableSeatNumber(renderedSeatIds.value, seatId)}`
}

function isSeatOccupied(seatId) {
  return Boolean(seatMember(seatId))
}

function isSeatDead(seatId) {
  return deadSeatIdSet.value.has(Number(seatId))
}

function seatDeathActionLabel(seatId) {
  if (props.pendingDeathSeats.includes(seatId)) {
    return props.isNightPhase ? 'Отменить ночную смерть' : 'Объявить смерть'
  }
  return isSeatDead(seatId) ? 'Воскресить' : 'Убить'
}

function toggleSeatDeath(seatId) {
  if (props.managingSeats) return

  emit('occupied-seat-action', { action: 'toggle-dead', seatId })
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
  if (props.isNightPhase) return false
  const normalizedSeatId = normalizeSeatId(seatId)
  return (
    props.canManageSeats &&
    !props.seatSettingsActive &&
    !props.managingSeats &&
    !nominationActive.value &&
    !tableVoteRound.value &&
    !props.fiddlerPicking &&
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
  return nominationSpeakerSeatId.value !== null && Number(seatId) !== nominationSpeakerSeatId.value
}

function isNominationMarkedSeat(seatId) {
  const normalizedSeatId = Number(seatId)
  if (!Number.isInteger(normalizedSeatId) || normalizedSeatId < 1) {
    return false
  }

  if (props.pendingDeathSeats.includes(normalizedSeatId)) return false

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
  if (!animationName.includes('token-seat-nomination-fade')) {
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

function grimoireTokenDelayMs(seatId) {
  const index = tableSeats.value.findIndex((seat) => Number(seat.id) === Number(seatId))
  const stagger = Math.min(26, 260 / Math.max(1, tableSeats.value.length - 1))
  return `${Math.round(Math.max(0, index) * stagger)}ms`
}

function seatRaisedHandStyle(seat) {
  const x = Number(seat?.x ?? 0)
  const y = Number(seat?.y ?? 0)
  const inwardAngleDegrees = (Math.atan2(-y, -x) * 180) / Math.PI

  return {
    '--raised-hand-rotation': `${(inwardAngleDegrees + 90).toFixed(2)}deg`,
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
  if (props.isNightPhase) return false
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
    getTableSeatNumber(configuredSeatIds.value, seatId) <= MAX_SELECTABLE_TABLE_SEAT_COUNT &&
    !isSeatOccupied(seatId)
  )
}

function canOpenEmptySeatContextMenu(seatId) {
  return (
    (props.canManageSeats || Boolean(seatTokenRole(seatId))) &&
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
  if (props.managingSeats) {
    return []
  }

  const hasRoleToken = Boolean(seatTokenRole(seatId))
  const isOwnSeat = Number.isInteger(targetUserId) && targetUserId > 0 && ownUserId === targetUserId
  if (!Number.isInteger(targetUserId) || targetUserId < 1) return []
  if (isOwnSeat) {
    return hasRoleToken
      ? [{ key: 'toggle-local-alignment', label: 'Сменить сторону', icon: 'ri-loop-left-line' }]
      : []
  }

  const callActions = props.canCallMember(member)
    ? [{ key: 'call', label: 'Позвонить', shortcutLabel: 'Позвонить', icon: 'ri-phone-line' }]
    : []

  if (props.canManageSeats) {
    const toggleMarkLabel = isNominationMarkedSeat(seatId) ? 'Снять метку' : 'Поставить метку'
    const toggleDeadLabel = seatDeathActionLabel(seatId)
    const toggleDeadVoteLabel = isSeatDeadVoteUsed(seatId) ? 'Вернуть голос' : 'Забрать голос'
    const actions = [
      { key: 'toggle-mark', label: toggleMarkLabel, icon: 'ri-skull-line' },
      { key: 'toggle-dead', label: toggleDeadLabel, icon: 'ri-ghost-2-line' },
      ...callActions,
      { key: 'message', label: 'Написать сообщение', shortcutLabel: 'Сообщение', icon: 'ri-chat-1-line' },
    ]
    if (hasRoleToken) {
      actions.unshift({ key: 'toggle-local-alignment', label: 'Сменить сторону', icon: 'ri-loop-left-line' })
      actions.unshift({ key: 'update-seat-role', label: 'Обновить роль', icon: 'ri-shield-user-line' })
    }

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
    return hasRoleToken
      ? [{ key: 'toggle-local-alignment', label: 'Сменить сторону', icon: 'ri-loop-left-line' }]
      : []
  }

  const canMessage = neighborSeatIdSet.value.has(seatId)
  const actions = [...callActions]
  if (canMessage) {
    actions.push({ key: 'message', label: 'Написать сообщение', shortcutLabel: 'Сообщение', icon: 'ri-chat-1-line' })
  }
  if (hasRoleToken) {
    actions.push({ key: 'toggle-local-alignment', label: 'Сменить сторону', icon: 'ri-loop-left-line' })
  }

  return actions
}

function seatActions(seatId) {
  if (isSeatOccupied(seatId)) {
    return occupiedSeatContextMenuItems(seatId)
  }

  if (!canOpenEmptySeatContextMenu(seatId)) {
    return []
  }

  if (!props.canManageSeats) {
    return [{ key: 'toggle-local-alignment', label: 'Сменить сторону', icon: 'ri-loop-left-line' }]
  }

  const toggleMarkLabel = isNominationMarkedSeat(seatId) ? 'Снять метку' : 'Поставить метку'
  const toggleDeadLabel = seatDeathActionLabel(seatId)
  const toggleDeadVoteLabel = isSeatDeadVoteUsed(seatId) ? 'Вернуть голос' : 'Забрать голос'
  const actions = [
    { key: 'toggle-mark', label: toggleMarkLabel, icon: 'ri-skull-line' },
    { key: 'toggle-dead', label: toggleDeadLabel, icon: 'ri-ghost-2-line' },
  ]
  if (seatTokenRole(seatId)) {
    actions.unshift({ key: 'toggle-local-alignment', label: 'Сменить сторону', icon: 'ri-loop-left-line' })
  }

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

function seatContextMenuItems(seatId) {
  const actions = seatActions(seatId)
  if (actions.length && canStartNominationFromSeat(seatId)) {
    actions.unshift({ key: 'nominate-self', label: 'Номинировать', icon: 'ri-auction-line' })
  }
  return actions
}

function canOpenSeatContextMenu(seatId) {
  return !props.seatSettingsActive && seatContextMenuItems(seatId).length > 0
}

function startSeatDrag(event, seatId) {
  if (!props.seatSettingsActive || props.managingSeats || !event.isPrimary || event.button !== 0) return

  event.preventDefault()
  event.currentTarget.setPointerCapture(event.pointerId)
  seatDragStart = { seatId, pointerId: event.pointerId, x: event.clientX, y: event.clientY }
}

function seatDragTarget(event) {
  for (const element of document.elementsFromPoint(event.clientX, event.clientY)) {
    const target = element.closest('[data-seat-drag-label], [data-seat-drop-avatar]')
    if (!target || !tableCanvasRef.value?.contains(target)) continue

    const seatId = normalizeSeatId(target.dataset.seatDragLabel ?? target.dataset.seatDropAvatar)
    return seatId !== draggedSeatId.value ? seatId : null
  }
  return null
}

function moveSeatDrag(event) {
  if (seatDragStart?.pointerId !== event.pointerId || !props.seatSettingsActive || props.managingSeats) return

  if (draggedSeatId.value === null) {
    const distance = Math.hypot(event.clientX - seatDragStart.x, event.clientY - seatDragStart.y)
    if (distance < 6) return
    draggedSeatId.value = seatDragStart.seatId
  }

  seatDragPreview.value = { x: event.clientX, y: event.clientY }
  seatDropTargetId.value = seatDragTarget(event)
}

function clearSeatDrag() {
  seatDragStart = null
  draggedSeatId.value = null
  seatDropTargetId.value = null
  seatDragPreview.value = null
}

function dropSeatPlayer(event) {
  if (seatDragStart?.pointerId !== event.pointerId) return

  const fromSeatId = draggedSeatId.value
  const toSeatId = fromSeatId !== null ? seatDragTarget(event) : null
  clearSeatDrag()
  if (fromSeatId !== null && toSeatId !== null && props.seatSettingsActive && !props.managingSeats) {
    emit('swap-seat-players', { fromSeatId, toSeatId })
  }
}

function closeSeatContextMenu() {
  seatContextMenu.value = null
}

function clampMenuPosition(value, min, max) {
  return Math.min(Math.max(value, min), max)
}

function openSeatContextMenu(event, seatId, items = seatContextMenuItems(seatId), kind = 'seat') {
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

  const shortcuts = items.filter(item => item.shortcutLabel)
  const menuItems = items.filter(item => !item.shortcutLabel)
  const rowCount = menuItems.length + Number(shortcuts.length > 0)
  const menuHeight = SEAT_CONTEXT_MENU_BASE_HEIGHT + (rowCount * SEAT_CONTEXT_MENU_ITEM_HEIGHT)
  const maxLeft = Math.max(SEAT_CONTEXT_MENU_MARGIN, rect.width - 176 - SEAT_CONTEXT_MENU_MARGIN)
  const maxTop = Math.max(SEAT_CONTEXT_MENU_MARGIN, rect.height - menuHeight - SEAT_CONTEXT_MENU_MARGIN)

  seatContextMenu.value = {
    seatId,
    kind,
    items: menuItems,
    shortcuts,
    left: clampMenuPosition(rawLeft, SEAT_CONTEXT_MENU_MARGIN, maxLeft),
    top: clampMenuPosition(rawTop, SEAT_CONTEXT_MENU_MARGIN, maxTop),
  }

  nextTick(() => {
    const canvasElementNext = tableCanvasRef.value
    const menuElement = seatContextMenuRef.value?.$el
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
    window.cancelAnimationFrame(nominationSyncTickIntervalId)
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
  if (!syncedNomination || typeof syncedNomination !== 'object' || isTableVote(syncedNomination)) {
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
  if (nominatorSeatId === null || nomineeSeatId === null) {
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
  const tokenFlipAnimationMs = Math.max(0, Number(process.token_flip_animation_ms ?? NOMINATION_TOKEN_ANIMATION_TOTAL_MS))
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
    } else {
      const triggeredStepIndex = Math.floor((elapsedSweepMs - sweepMarkerTriggerMs) / sweepStepMs)
      const targetStepIndex = triggeredStepIndex >= 0
        ? clampNumber(triggeredStepIndex, 0, sweepSequence.length - 1)
        : -1
      const lastProcessedStepIndex = Number.isInteger(nominationSyncSweepMarkerStepIndex.value)
        ? nominationSyncSweepMarkerStepIndex.value
        : -1

      if (targetStepIndex > lastProcessedStepIndex) {
        let lastSeatWithMarker = null
        for (let index = lastProcessedStepIndex + 1; index <= targetStepIndex; index += 1) {
          if (!shouldApplyNominationSweepMarkerAtStep(sweepSequence, index)) continue

          const seatId = Number(sweepSequence[index]?.seatId ?? 0)
          if (recordNominationSweepSeatVoteMarker(seatId)) {
            lastSeatWithMarker = seatId
          }
        }

        if (lastSeatWithMarker !== null) {
          playNominationSweepClockForSeat(lastSeatWithMarker)
        }
        nominationSyncSweepMarkerStepIndex.value = targetStepIndex
      }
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
        const easedTransitionProgress = 1 - ((1 - transitionProgress) ** 3)
        rotationDegrees =
          previousStep.rotation + ((currentStep.rotation - previousStep.rotation) * easedTransitionProgress)
      }

      nominationSweepRunning.value = true
      nominationSweepSeatId.value = currentStep.seatId
      nominationSweepRotationDegrees.value = rotationDegrees

      if (nominationSyncSweepStepIndex.value !== safeStepIndex) {
        nominationSyncSweepStepIndex.value = safeStepIndex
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
      nominationSyncTickIntervalId = window.requestAnimationFrame(() => {
        nominationSyncTickIntervalId = null
        applyNominationRuntimeFromSyncedState({ resyncClock: false })
      })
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
    NOMINATION_TOKEN_ANIMATION_TOTAL_MS +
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
    }, safeDelay + NOMINATION_TOKEN_ANIMATION_TOTAL_MS)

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
  if (!nominationActive.value || props.nominationSyncing || nominationInProgress.value) {
    return
  }

  emit('nomination-process-start', { withCountdown: true, secretBallot: canUseSecretBallot.value && secretBallot.value })
}

function handleNominationStart() {
  if (!nominationActive.value || props.nominationSyncing || nominationInProgress.value) {
    return
  }

  emit('nomination-process-start', { withCountdown: false, secretBallot: canUseSecretBallot.value && secretBallot.value })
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

watch(() => props.isNightPhase, (night) => {
  if (night) nominationSelectionSourceSeatId.value = null
})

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

function nominationVisualScale() {
  const seatCount = renderedSeatCount.value
  if (seatCount <= 7) {
    return 0.55 + (clampNumber((seatCount - 3) / 4, 0, 1) * 0.15)
  }
  if (seatCount <= 12) {
    return 0.7 + (clampNumber((seatCount - 7) / 5, 0, 1) * 0.17)
  }
  if (seatCount <= 18) {
    return 0.87 + (clampNumber((seatCount - 12) / 6, 0, 1) * 0.17)
  }

  return 1.04 + (clampNumber((seatCount - 18) / 2, 0, 1) * 0.04)
}

function nominationClockStyle() {
  const scale = nominationVisualScale()
  return {
    '--nomination-clock-size-1': `${(30 * scale).toFixed(2)}vh`,
    '--nomination-clock-size-2': `${(21.5 * scale).toFixed(2)}vh`,
    '--nomination-clock-size-3': `${(9 * scale).toFixed(2)}vh`,
    '--nomination-clock-size-4': `${(5 * scale).toFixed(2)}vh`,
  }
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

  const arrowScale = nominationVisualScale()
  const baseArrowSizeVh = isMainArrow ? 8.45 : isNomination ? 7.8 : 5.2

  return {
    '--nomination-seat-x': seat.x.toFixed(6),
    '--nomination-seat-y': seat.y.toFixed(6),
    '--nomination-arrow-length': `${(baseArrowSizeVh * arrowScale).toFixed(2)}vh`,
    '--nomination-arrow-rotation': `${rotationDegrees}deg`,
  }
}

function handleSeatClick(event, seatId) {
  if (props.seatSettingsActive) return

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
  if (props.seatSettingsActive) return

  const normalizedSeatId = normalizeSeatId(seatId)
  if (normalizedSeatId === null) {
    return
  }

  if (props.fiddlerPicking) {
    pickFiddlerSeat(normalizedSeatId)
    return
  }

  if (tableVoteRound.value) {
    if (canVoteForSeat(normalizedSeatId) && !props.nominationSyncing) {
      emit('table-vote', { action: 'vote', seatId: normalizedSeatId })
    }
    return
  }

  if (nominationActive.value && isSeatOccupied(normalizedSeatId)) {
    return
  }

  closeSeatContextMenu()
  if (props.grimoireRevealState === 'masked') {
    if (props.canManageSeats && seatTokenRole(normalizedSeatId) && isGrimoireSeatMasked(normalizedSeatId)) {
      emit('grimoire-reveal-seat', normalizedSeatId)
    }
    return
  }
  if (props.grimoireRevealState === 'revealed') {
    return
  }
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

function handleNightInfoMarkClick(seatId) {
  closeSeatContextMenu()
  emit('occupied-seat-action', { action: 'wake-seat', seatId, member: seatMember(seatId) })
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

  if (action === 'toggle-local-alignment' || action === 'update-seat-role') {
    if (seatTokenRole(seatId)) {
      emit('occupied-seat-action', { action, seatId, member })
    }
    return
  }

  if (action === 'nominate-self' && canStartNominationFromSeat(seatId)) {
    emit('nomination-begin', { nominatorSeatId: seatId, nomineeSeatId: seatId })
    return
  }

  if (action === 'table-vote') {
    if (canOpenBoomdandyVote(seatId)) emit('table-vote', { action: 'open', type: 'boomdandy', seatId })
    return
  }

  if (action === 'lilmonsta-vote') {
    if (props.canManageSeats && props.isNightPhase && !props.nominationSyncing
      && reminderTokensForSeat(seatId).some(isLilMonstaDemonReminder)) {
      emit('table-vote', { action: 'open', type: 'lilmonsta', seatId })
    }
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
    toggleSeatDeath(seatId)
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

    const canKeepMenu = seatContextMenu.value.kind === 'lilmonsta-reminder'
      ? props.canManageSeats && reminderTokensForSeat(openSeatId).some(isLilMonstaDemonReminder)
      : canOpenSeatContextMenu(openSeatId)
    if (!canKeepMenu) {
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

watch(() => props.seatSettingsActive, (active) => {
  clearSeatDrag()
  if (!active) return
  closeSeatContextMenu()
  nominationSelectionSourceSeatId.value = null
})

watch(
  () => renderedSeatIds.value.join(','),
  () => {
    applyNominationRuntimeFromSyncedState({ resyncClock: false })
  },
)

watch(
  () => props.roleDeal?.id,
  (id) => {
    clearRoleDealAnimation()
    if (!id) return

    const dealtSeatIds = new Set(props.roleDeal.seatIds)
    const seatIds = renderedSeatIds.value.filter(seatId => dealtSeatIds.has(seatId))
    if (seatIds.length === 0) {
      return
    }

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
  window.clearTimeout(grimoireRevealTimeoutId)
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
    const avatarImage = cssImageUrl(member.avatar) || 'var(--image-default-avatar)'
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
  if (props.voiceChannelActive || props.voiceMemberIds.includes(String(member?.id ?? ''))) {
    seatFilterParts.push('brightness(0.52)')
  }
  if (seatFilterParts.length > 0) {
    seatFilter = seatFilterParts.join(' ')
  }


  return {
    '--token-order-right': seat.x > 0 ? '-20%' : '87%',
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

const seatDragPreviewStyle = computed(() => {
  const preview = seatDragPreview.value
  const seat = tableSeatById.value.get(draggedSeatId.value)
  if (!preview || !seat) return null

  return { ...tableSeatStyle(seat), left: `${preview.x}px`, top: `${preview.y}px` }
})

</script>

<template>
  <section
    ref="tableCanvasRef"
    class="table-canvas"
    :class="{
      'is-secret-nomination-viewer': hideNominationVotes,
      'is-secret-nomination-storyteller': isSecretNomination && props.canManageSeats,
      'has-voice-participants': voiceRailActive,
      'is-private-voice': props.voiceChannelActive,
    }"
    :style="{
      '--table-ring-size': `${tableGeometry.size}px`,
      '--voice-rail-width': `${voiceRailWidth}px`,
      '--voice-rail-columns': voiceRailColumns,
      '--voice-rail-rows': voiceRailRows,
      '--voice-avatar-size': `${voiceAvatarSize}px`,
    }"
    @pointerleave="collapseReminderTokens"
    @pointermove="handleReminderPointerMove"
  >
    <aside v-if="voiceRailActive" class="table-voice-participants" aria-label="Участники голосового канала">
      <div v-for="member in props.voiceParticipants" :key="member.id" class="table-voice-participant">
        <div class="table-voice-participant-avatar">
          <TableMediaTrack v-if="props.cameras[member.id]" :track="props.cameras[member.id]" />
          <img v-else :src="member.avatar || defaultAvatarImage" :alt="member.name" />
          <VoiceLevelBar :level="props.voiceLevels[member.id]" />
        </div>
        <span>{{ member.name }}</span>
      </div>
    </aside>
    <div class="table-grimoire-light" aria-hidden="true"></div>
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
          'is-special-vote-voting': props.fiddlerPicking || (tableVoteRound && !tableVoteFinished),
          'is-special-vote-selected': props.fiddlerPicking
            ? fiddlerFirstSeatId === seat.id
            : tableVoteRound && !tableVoteFinished && tableVoteSelectedSeatId === seat.id,
          'is-special-vote-winner': tableVoteFinished && tableVoteResult.winners.has(seat.id),
        }"
        :style="tableSeatStyle(seat)"
        @contextmenu.stop="handleRoleTokenContextMenu($event, seat.id)"
      >
        <Token
          class="table-seat-token"
          :class="{
            'is-dead': isSeatDead(seat.id),
            'is-role-deal-animating': isRoleDealAnimating(seat.id),
            'is-nomination-token-hidden': isNominationTokenMasked(seat.id),
            'is-nomination-token-flipping': isNominationTokenFlipping(seat.id),
            'is-nomination-token-marked': isNominationMarkedSeat(seat.id),
            'is-grimoire-token-covered': isGrimoireSeatMasked(seat.id),
            'is-grimoire-token-reveal-animating': grimoireRevealDelays[seat.id] !== undefined,
          }"
          :style="{
            '--nomination-token-flip-delay': seatTokenFlipDelayMs(seat.id),
            '--role-deal-delay': seatRoleDealDelayMs(seat.id),
            '--grimoire-token-delay': grimoireTokenDelayMs(seat.id),
            '--grimoire-reveal-delay': `${grimoireRevealDelays[seat.id] ?? 0}ms`,
          }"
          :aria-label="props.fiddlerPicking ? `Выбрать: ${seatLabel(seat.id)}`
            : showTableVoteTarget(seat.id) ? `${canVoteForSeat(seat.id) ? 'Голосовать за' : 'Кандидат:'} ${seatLabel(seat.id)}`
              : isGrimoireSeatMasked(seat.id) ? `Раскрыть роль: ${seatLabel(seat.id)}` : seatTokenAriaLabel(seat.id)"
          :aria-pressed="props.fiddlerPicking ? fiddlerFirstSeatId === seat.id
            : canVoteForSeat(seat.id) ? tableVoteSelectedSeatId === seat.id : undefined"
          :aria-disabled="props.fiddlerPicking ? props.nominationSyncing
            : tableVoteRound && (!canVoteForSeat(seat.id) || props.nominationSyncing) ? true : undefined"
          :team="seatTokenRole(seat.id)?.team ?? 'townsfolk'"
          :alignment="seatTokenRole(seat.id)?.alignment ?? ''"
          :image-src="isNominationTokenMasked(seat.id) ? '' : (seatTokenRole(seat.id)?.image ?? '')"
          :arc-label="isNominationTokenMasked(seat.id) ? '' : (seatTokenRole(seat.id)?.name ?? '')"
          :tooltip="props.fiddlerPicking || tableVoteRound || isNominationTokenMasked(seat.id) || isGrimoireSeatMasked(seat.id) ? '' : (seatTokenRole(seat.id)?.ability ?? '')"
          @pointerenter="expandReminderTokensFromPlayer(seat.id)"
          @pointerleave="handleReminderPlayerLeave($event, seat.id)"
          @animationend="handleSeatTokenAnimationEnd(seat.id, $event)"
          @click="handleSeatTokenClick(seat.id)"
        >
          <template #overlay>
            <span
              v-if="props.fiddlerPicking || showTableVoteTarget(seat.id)"
              class="table-special-vote-target"
              aria-hidden="true"
            >
              <i :class="props.fiddlerPicking ? 'ri-focus-3-line' : 'ri-check-line'"></i>
            </span>
            <span
              v-if="tableVoteRound && !tableVoteFinished && tableVoteForSeat(seat.id) !== null"
              class="table-special-vote-pointer"
              :style="tableVotePointerStyle(seat)"
              aria-hidden="true"
            >
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <path d="M8 13V4a2 2 0 0 1 4 0v7a2 2 0 0 1 4 0v1a2 2 0 0 1 4 0v4a6 6 0 0 1-6 6h-2a5 5 0 0 1-4-2l-4-5a2 2 0 0 1 3-2l1 1" />
              </svg>
            </span>
            <span
              v-if="tableVoteFinished && tableVoteResult.winners.has(seat.id)"
              class="table-special-vote-result-count"
              :aria-label="`Голосов: ${tableVoteResult.votes}`"
            >{{ tableVoteResult.votes }}</span>
          </template>
        </Token>
        <component
          :is="canToggleSeatDeath ? 'button' : 'span'"
          v-if="canToggleSeatDeath || isSeatDead(seat.id)"
          class="table-seat-token-shroud"
          :class="{
            'is-interactive': canToggleSeatDeath,
            'is-dead': isSeatDead(seat.id) || props.pendingDeathSeats.includes(seat.id),
            'is-vote-used': isSeatDeadVoteUsed(seat.id),
          }"
          :type="canToggleSeatDeath ? 'button' : undefined"
          :disabled="canToggleSeatDeath ? props.managingSeats : undefined"
          :aria-label="canToggleSeatDeath ? `${seatDeathActionLabel(seat.id)}: ${seatLabel(seat.id)}` : undefined"
          :aria-hidden="!canToggleSeatDeath ? true : undefined"
          @pointerenter="canToggleSeatDeath && expandReminderTokensFromPlayer(seat.id)"
          @pointerleave="canToggleSeatDeath && handleReminderPlayerLeave($event, seat.id)"
          @click.stop="canToggleSeatDeath && toggleSeatDeath(seat.id)"
        >
          <i v-if="props.pendingDeathSeats.includes(seat.id)" class="pending-death-eye ri-eye-off-line" aria-hidden="true"></i>
          <img :src="seatTokenShroudImage" alt="" draggable="false" />
        </component>
        <div v-if="isNominationMarkedSeat(seat.id)" class="table-seat-token-mark" aria-hidden="true">
          <NominationSkullIcon class="table-seat-token-mark-icon" />
        </div>
        <button
          v-if="!props.fiddlerPicking && !tableVoteRound && props.canManageSeats && props.isNightPhase && isSeatNightInfoMarked(seat.id)"
          type="button"
          class="table-seat-token-night-info-mark"
          :class="`is-state-${seatNightInfoState(seat.id)}`"
          :aria-label="`Разбудить: ${seatLabel(seat.id)}`"
          @pointerenter="expandReminderTokensFromPlayer(seat.id)"
          @pointerleave="handleReminderPlayerLeave($event, seat.id)"
          @click.stop="handleNightInfoMarkClick(seat.id)"
        >
          <NightInfoThumbUpIcon
            v-if="seatNightInfoState(seat.id) === 'acknowledged'"
            class="table-seat-token-night-info-mark-icon"
          />
          <NightInfoEyeSlashIcon v-else class="table-seat-token-night-info-mark-icon" />
        </button>
      </div>

      <div v-if="props.canManageSeats && props.isNightPhase && !props.grimoireRevealState" class="table-order-layer" aria-hidden="true">
        <template v-for="seat in tableSeats" :key="seat.id">
          <div
            v-if="seatTokenOrderLabel(seat.id) && !isNominationTokenMasked(seat.id)"
            class="table-order-anchor"
            :style="tableSeatStyle(seat)"
          >
            <span class="token-order-badge" :class="seatTokenRole(seat.id)?.team ?? 'townsfolk'">
              {{ seatTokenOrderLabel(seat.id) }}
            </span>
          </div>
        </template>
      </div>

      <div v-if="props.canManageReminderTokens" class="table-reminder-layer" aria-label="Жетоны напоминаний">
        <div
          v-for="seat in tableSeats"
          :key="`reminder-line-${seat.id}`"
          class="table-reminder-ray"
          :data-seat-id="seat.id"
          :style="reminderRayStyle(seat)"
          :aria-label="`Линия напоминаний места ${getTableSeatNumber(renderedSeatIds, seat.id)}`"
        >
          <div
            v-for="(reminder, reminderIndex) in reminderTokensForSeat(seat.id)"
            :key="`${seat.id}:${reminder.id}`"
            class="table-reminder-token-wrap"
            :style="reminderTokenStyle(seat, reminderIndex, reminder)"
            @pointerenter="expandReminderTokens(seat.id)"
          >
            <button
              type="button"
              class="table-reminder-token"
              :title="reminder.label"
              :aria-label="`Изменить жетон напоминания: ${reminder.label}`"
              @click.stop="openReminderTokenPicker(seat.id)"
              @contextmenu="handleReminderContextMenu($event, seat.id, reminder)"
            >
              <span v-if="reminderTokenIconImage(reminder)" class="table-reminder-token-role-icon" aria-hidden="true" />
              <i v-else class="table-reminder-token-default-icon ri-price-tag-3-line" aria-hidden="true" />
              <svg class="table-reminder-token-label-arc" viewBox="0 0 100 116" aria-hidden="true">
                <path :id="reminderTokenLabelId(seat.id, reminderIndex)" d="M -4 0 A 1 1 0 0 0 102 0" fill="none" />
                <text :class="{ 'is-long': reminder.label.length > 12, 'is-very-long': reminder.label.length > 16 }">
                  <textPath :href="`#${reminderTokenLabelId(seat.id, reminderIndex)}`" startOffset="50%">{{ reminder.label }}</textPath>
                </text>
              </svg>
            </button>
            <button
              v-if="props.canManageSeats || props.removableReminderTokenIds.includes(reminder.id)"
              type="button"
              class="table-reminder-token-remove"
              :aria-label="`Удалить жетон ${reminder.label}`"
              title="Удалить жетон"
              @click.stop="emit('reminder-remove', { seatId: seat.id, token: reminder })"
            >
              <i class="ri-delete-bin-6-line" aria-hidden="true" />
            </button>
          </div>
          <button
            type="button"
            class="table-reminder-token-add"
            :class="{ 'is-visible': expandedReminderSeatIds.has(seat.id) }"
            :style="reminderTokenStyle(seat, reminderTokensForSeat(seat.id).length)"
            :aria-label="`Добавить жетон напоминания для места ${getTableSeatNumber(renderedSeatIds, seat.id)}`"
            title="Добавить жетон напоминания"
            @pointerenter="expandReminderTokens(seat.id)"
            @click.stop="openReminderTokenPicker(seat.id)"
          ><i class="ri-add-line" aria-hidden="true" /></button>
        </div>
      </div>

      <div
        v-for="seat in tableSeats"
        :key="`table-player-${seat.id}`"
        class="table-player"
        :class="{
          'has-top-label': seat.y <= -0.3,
          'is-seat-dragging': draggedSeatId === seat.id,
          'is-seat-drop-target': seatDropTargetId === seat.id,
          'is-clickable': isSeatClickable(seat.id),
          'is-seat-manageable': canOpenSeatContextMenu(seat.id),
          'is-seat-menu-open': seatContextMenu?.seatId === seat.id,
          'is-dead': isSeatDead(seat.id),
          'is-occupied': isSeatOccupied(seat.id),
          'is-offline': seatMember(seat.id)?.isOnline === false,
          'is-in-private-voice': props.voiceMemberIds.includes(String(seatMember(seat.id)?.id ?? '')),
          'is-dimmed-by-nomination': isNominationDimmedSeat(seat.id),
          'is-nomination-source': isNominationSourceSeat(seat.id),
          'is-nomination-target': isNominationTargetSeat(seat.id),
          'is-nomination-marked': isNominationMarkedSeat(seat.id),
        }"
        :style="tableSeatStyle(seat)"
        @click="handleSeatClick($event, seat.id)"
        @pointerenter="expandReminderTokensFromPlayer(seat.id)"
        @pointerleave="handleReminderPlayerLeave($event, seat.id)"
        @contextmenu="handleSeatContextMenu($event, seat.id)"
      >
        <div
          class="table-player-avatar"
          :data-seat-drop-avatar="props.seatSettingsActive && !props.managingSeats ? seat.id : undefined"
        >
          <div class="avatar">
            <TableMediaTrack
              v-if="props.cameras[seatMember(seat.id)?.id]"
              :track="props.cameras[seatMember(seat.id).id]"
            />
          </div>
          <span
            v-if="nominationActive && (isNominationSourceSeat(seat.id) || isNominationTargetSeat(seat.id))"
            class="table-nomination-badge"
          >
            <template v-if="isNominationSourceSeat(seat.id) && isNominationTargetSeat(seat.id)">
              <i class="ri-loop-left-line" aria-hidden="true"></i>
              <span>Самономинация</span>
            </template>
            <template v-else-if="isNominationSourceSeat(seat.id)">
              <i class="ri-megaphone-line" aria-hidden="true"></i>
              <span>Атака</span>
            </template>
            <template v-else>
              <i class="ri-shield-line" aria-hidden="true"></i>
              <span>Защита</span>
            </template>
          </span>
          <VoiceLevelBar
            :level="props.voiceLevels[seatMember(seat.id)?.id]"
            :at-top="seat.y < -0.001"
          />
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
        <div
          class="table-player-name"
          :class="{
            'is-editing': props.seatSettingsActive,
            'is-dragging': draggedSeatId === seat.id,
            'is-drop-target': seatDropTargetId === seat.id,
          }"
          :title="seatLabel(seat.id)"
        >
          <span
            class="table-player-name-text"
            :data-seat-drag-label="props.seatSettingsActive && !props.managingSeats ? seat.id : undefined"
            @pointerdown="startSeatDrag($event, seat.id)"
            @pointermove="moveSeatDrag"
            @pointerup="dropSeatPlayer"
            @pointercancel="clearSeatDrag"
            @lostpointercapture="clearSeatDrag"
          >
            {{ props.seatSettingsActive && isSeatOccupied(seat.id) ? `№${getTableSeatNumber(renderedSeatIds, seat.id)} · ` : '' }}{{ seatLabel(seat.id) }}
          </span>
          <span
            v-if="seatAudioState(seat.id)?.microphoneEnabled === false"
            class="table-player-audio-status is-microphone-muted"
            role="img"
            aria-label="Микрофон выключен"
            title="Микрофон выключен"
          ><i class="ri-mic-off-line" aria-hidden="true"></i></span>
          <span
            v-if="seatAudioState(seat.id)?.speakerEnabled === false"
            class="table-player-audio-status is-speaker-muted"
            role="img"
            aria-label="Звук выключен"
            title="Звук выключен"
          ><i class="ri-volume-mute-line" aria-hidden="true"></i></span>
          <button
            v-if="props.seatSettingsActive"
            type="button"
            class="table-chair-remove"
            :aria-label="`Удалить место ${getTableSeatNumber(renderedSeatIds, seat.id)}`"
            :disabled="props.managingSeats"
            @click.stop="emit('remove-seat', seat.id)"
          >
            <i class="ri-close-line" aria-hidden="true"></i>
          </button>
        </div>
      </div>

      <div
        v-for="seat in tableSeats"
        :key="`table-hand-${seat.id}`"
        class="table-seat-raised-hand-layer"
        :class="{ 'is-over-token': nominationActive, 'is-own-seat': seat.id === currentUserSeatNumber }"
        :style="tableSeatStyle(seat)"
        aria-hidden="true"
      >
        <transition :name="nominationActive ? 'table-raised-hand' : 'table-hand-gesture'">
          <div
            v-if="!tableVoteRound && shouldShowSeatRaisedHandLayer(seat.id)"
            class="table-seat-raised-hand"
            :class="[
              { 'is-over-token': nominationActive },
              seatRaisedHandDisplay(seat.id).kind !== 'hand' ? `is-display-${seatRaisedHandDisplay(seat.id).kind}` : '',
            ]"
            :style="seatRaisedHandStyle(seat)"
          >
            <transition name="table-raised-hand-content" :duration="140">
              <span v-if="seatRaisedHandDisplay(seat.id).kind === 'hidden'" key="hidden" class="table-secret-vote-marker">
                <i class="ri-eye-off-line" aria-hidden="true"></i>
              </span>
              <span v-else-if="seatRaisedHandDisplay(seat.id).kind === 'confirmed'" key="confirmed" class="table-secret-vote-marker is-confirmed">
                <i class="ri-check-line" aria-hidden="true"></i>
              </span>
              <span
                v-else-if="seatRaisedHandDisplay(seat.id).kind === 'vote'"
                :key="`vote-${seatRaisedHandDisplay(seat.id).text}`"
                class="table-seat-raised-hand-value is-vote"
              >
                {{ seatRaisedHandDisplay(seat.id).text }}
              </span>
              <svg
                v-else-if="seatRaisedHandDisplay(seat.id).kind === 'miss'"
                key="miss"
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
              <HandRaiseIcon
                v-else
                key="hand"
                class="table-seat-raised-hand-icon"
                :double="nominationActive && isDeadBansheeWithAbility(seat.id)"
              />
            </transition>
          </div>
        </transition>
      </div>
    </div>

    <transition name="table-nomination">
      <div v-if="nominationActive" class="table-nomination-overlay" :style="nominationClockStyle()" aria-hidden="true">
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
      v-if="!props.seatSettingsActive && props.canManageSeats && nominationActive"
      class="table-nomination-controls"
      role="group"
      aria-label="Управление номинацией"
    >
      <p class="table-nomination-controls-title">
        Голосов {{ nominationSweepVoteCounter }}/{{ nominationRequiredVotes }}
      </p>
      <label v-if="canUseSecretBallot" class="table-secret-vote-switch">
        <input v-model="secretBallot" type="checkbox" role="switch" :disabled="nominationInProgress || props.nominationSyncing" />
        <span class="table-secret-vote-switch-track" aria-hidden="true"></span>
        <span>Скрытое голосование</span>
      </label>
      <div class="table-nomination-controls-row">
        <button
          type="button"
          class="table-nomination-control-button"
          :disabled="nominationInProgress || props.nominationSyncing"
          @click="handleNominationCountdownStart"
        >
          Отсчет
        </button>
        <button
          type="button"
          class="table-nomination-control-button"
          :disabled="nominationInProgress || props.nominationSyncing"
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
          v-if="props.nominationMicrophoneStage !== 'general'"
          type="button"
          class="table-nomination-control-button is-microphone-stage"
          :disabled="props.nominationSyncing"
          @click="emit('nomination-microphone-stage')"
        >
          <i :class="props.nominationMicrophoneStage === 'nomination' ? 'ri-shield-line' : 'ri-chat-3-line'" aria-hidden="true"></i>
          {{ props.nominationMicrophoneStage === 'nomination' ? 'Защита' : 'Общие обсуждения' }}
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
      v-else-if="!props.seatSettingsActive && currentUserCanToggleNominationHand"
      class="table-nomination-controls is-player"
      role="group"
      aria-label="Голосование в номинации"
    >
      <p v-if="!hideNominationVotes" class="table-nomination-controls-title">
        Голосов {{ nominationSweepVoteCounter }}/{{ nominationRequiredVotes }}
      </p>
      <p v-if="hideNominationVotes" class="table-secret-vote-note" role="status">
        <i class="ri-eye-off-line" aria-hidden="true"></i>
        Скрытое голосование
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

    <div
      v-if="!props.seatSettingsActive && (props.fiddlerPicking || tableVoteRound || props.tableVoteError)"
      class="table-special-vote-controls"
    >
      <p v-if="props.tableVoteError" role="alert">{{ props.tableVoteError }}</p>
      <p v-else-if="props.fiddlerPicking" role="status">
        {{ fiddlerFirstSeatId === null ? 'Скрипач · выберите первое место' : 'Скрипач · выберите второе место' }}
      </p>
      <p v-else-if="tableVoteFinished" role="status">
        {{ tableVoteResult.winners.size === 0 ? 'Голосов нет' : tableVoteResult.winners.size > 1 ? 'Ничья' : 'Голосование завершено' }}
      </p>
      <div v-if="props.fiddlerPicking" class="table-special-vote-control-row">
        <button
          type="button"
          class="table-nomination-control-button"
          :disabled="props.nominationSyncing"
          @click="emit('cancel-fiddler-picking')"
        >Отмена</button>
      </div>
      <div v-else-if="props.canManageSeats && tableVoteRound" class="table-special-vote-control-row">
        <button
          v-if="!tableVoteRound.ends_at"
          type="button"
          class="table-nomination-control-button"
          :disabled="props.nominationSyncing"
          @click="emit('table-vote', { action: 'start' })"
        >Начать голосование</button>
        <button
          type="button"
          class="table-nomination-control-button"
          :disabled="props.nominationSyncing"
          @click="emit('table-vote', { action: 'close' })"
        >Закрыть</button>
      </div>
    </div>

    <div v-if="props.seatSettingsActive" class="table-chair-controls" role="group" aria-label="Настройка мест">
      <p v-if="props.seatSwapError" class="table-chair-error" role="alert">{{ props.seatSwapError }}</p>
      <button type="button" class="table-nomination-control-button" :disabled="props.managingSeats || renderedSeatCount >= MAX_VISIBLE_TABLE_SEAT_COUNT" @click="emit('add-seat')">
        <i class="ri-add-circle-line" aria-hidden="true"></i>
        Добавить место
      </button>
      <button type="button" class="table-nomination-control-button" :disabled="props.managingSeats || renderedSeatCount === occupiedSeatNumbers.length" @click="emit('clear-empty-seats')">
        <i class="ri-eraser-line" aria-hidden="true"></i>
        Очистить пустые места
      </button>
      <button type="button" class="table-nomination-control-button" @click="emit('close-seat-settings')">Готово</button>
    </div>

    <Teleport to="body">
      <div
        v-if="seatDragPreviewStyle"
        class="table-chair-drag-preview"
        :style="seatDragPreviewStyle"
        aria-hidden="true"
      >
        <span class="table-chair-drag-avatar"><span></span></span>
        <span class="table-chair-drag-name">{{ seatLabel(draggedSeatId) }}</span>
      </div>
    </Teleport>

    <transition name="table-nomination-countdown">
      <div v-if="tableVoteCenterNames.length" class="table-special-vote-center" aria-live="polite">
        <div class="table-special-vote-center-label" :class="{ 'is-result': tableVoteFinished }">
          <span>{{ tableVoteFinished ? (tableVoteCenterNames.length > 1 ? 'Ничья' : 'Выбран игрок') : 'Ваш выбор' }}</span>
          <strong>{{ tableVoteCenterNames.join(', ') }}</strong>
        </div>
      </div>
    </transition>

    <transition name="table-nomination-countdown">
      <div
        v-if="nominationCountdownActive || tableVoteCountdown"
        class="table-nomination-countdown"
        aria-live="assertive"
        aria-atomic="true"
      >
        <span :key="tableVoteCountdown || nominationCountdownSeconds" class="table-nomination-countdown-value">
          {{ tableVoteCountdown || nominationCountdownSeconds }}
        </span>
      </div>
    </transition>

    <Transition name="context-menu">
      <TableContextMenu
        v-if="seatContextMenu"
        ref="seatContextMenuRef"
        label="Действия с местом"
        :left="seatContextMenu.left"
        :top="seatContextMenu.top"
        :shortcuts="seatContextMenu.shortcuts"
        :items="seatContextMenu.items"
        :disabled="managingSeats"
        :disabled-action="!props.isNightPhase || props.nominationSyncing ? 'lilmonsta-vote' : ''"
        @action="handleSeatContextAction"
      >
        <template v-if="seatContextMenu.kind === 'lilmonsta-reminder' && !props.isNightPhase" #note>
          Голосование доступно ночью
        </template>
      </TableContextMenu>
    </Transition>
  </section>
</template>

<style scoped lang="scss" src="@/assets/scss/components/game-table.scss"></style>


<style scoped>
.pending-death-eye {
  position: absolute;
  inset: 8% 0 auto;
  font-size: calc(var(--seat-token-size) * 0.3);
  line-height: 1;
  opacity: 0.7;
  z-index: 1;
  color: white;
  text-align: center;
  text-shadow: 0 1px 3px black;
  pointer-events: none;
}
</style>
