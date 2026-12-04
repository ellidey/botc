import {computed, ref, watch} from 'vue'
import gongSoundUrl from '@/assets/sound/the-sound-of-a-gong.wav'
import {playAudioElementWithVolume} from '@/lib/sound'
import {useSettingsStore} from '@/stores/settings'
import {useThemeStore} from '@/stores/theme'
import { resolveAlignmentImages, resolveRoleImage } from '@/lib/roleImages'
import { isTableVote } from '@/features/play/constants/tableVote'
import lightDefaultAvatarImage from '@/assets/image/avatar-white.png'

const ROOM_PRESENCE_REFRESH_MS = 5000
const ROOM_TIMER_TICK_MS = 250
const DEFAULT_SCRIPT_ICON = '/images/scripts/default.png'
const SCRIPT_ROLE_TEAMS = new Set(['townsfolk', 'outsider', 'minion', 'demon'])
const DEFAULT_TABLE_SEAT_IDS = Array.from({ length: 12 }, (_, index) => index + 1)
const MAX_TABLE_SEAT_ID = 20

function mapRoomScript(script) {
  if (script && typeof script === 'object') {
    const scriptId = Number(script.id ?? 0)
    return {
      id: Number.isInteger(scriptId) && scriptId > 0 ? scriptId : null,
      name: String(script.name || 'вЂ”'),
      image: typeof script.image === 'string' && script.image.trim().length > 0 ? script.image.trim() : DEFAULT_SCRIPT_ICON,
      description: typeof script.description === 'string' ? script.description.trim() : '',
      color: typeof script.color === 'string' && script.color.trim().length > 0 ? script.color.trim() : null,
      versionId: Number(script.version_id) || null,
      version: Number(script.version) || null,
    }
  }

  if (typeof script === 'string' && script.trim().length > 0) {
    return {
      id: null,
      name: script.trim(),
      image: DEFAULT_SCRIPT_ICON,
      description: '',
      color: null,
    }
  }

  return {
    id: null,
    name: 'вЂ”',
    image: DEFAULT_SCRIPT_ICON,
    description: '',
    color: null,
  }
}

function mapAvailableScript(script) {
  if (!script || typeof script !== 'object') {
    return null
  }

  const id = Number(script.id ?? 0)
  if (!Number.isInteger(id) || id < 1) {
    return null
  }

  return {
    id,
    name: String(script.name ?? '').trim() || `РЎС†РµРЅР°СЂРёР№ #${id}`,
    image: typeof script.image === 'string' && script.image.trim().length > 0 ? script.image.trim() : DEFAULT_SCRIPT_ICON,
    description: typeof script.description === 'string' ? script.description.trim() : '',
    color: typeof script.color === 'string' && script.color.trim().length > 0 ? script.color.trim() : null,
    versions: Array.isArray(script.versions) ? script.versions : [],
  }
}

function mapAvailableTraveler(traveler) {
  if (!traveler || typeof traveler !== 'object') {
    return null
  }

  const id = Number(traveler.id ?? 0)
  if (!Number.isInteger(id) || id < 1) {
    return null
  }

  const name = String(traveler.name ?? '').trim()
  if (!name) {
    return null
  }

  const image = typeof traveler.image === 'string' && traveler.image.trim().length > 0
    ? traveler.image.trim()
    : null
  const description = typeof traveler.description === 'string'
    ? traveler.description.trim()
    : ''

  return {
    id,
    tokenRoleId: `traveler:${id}`,
    name,
    image,
    imageGood: typeof traveler.image_good === 'string' ? traveler.image_good.trim() : '',
    imageEvil: typeof traveler.image_evil === 'string' ? traveler.image_evil.trim() : '',
    description,
    team: 'traveler',
  }
}

function mapAvailableFabled(fabled) {
  if (!fabled || typeof fabled !== 'object') {
    return null
  }

  const id = Number(fabled.id ?? 0)
  if (!Number.isInteger(id) || id < 1) {
    return null
  }

  const name = String(fabled.name ?? '').trim()
  if (!name) {
    return null
  }

  const type = String(fabled.type ?? '').trim()
  if (type !== 'storyteller' && type !== 'chronicler') {
    return null
  }

  return {
    id,
    name,
    image: typeof fabled.image === 'string' && fabled.image.trim().length > 0 ? fabled.image.trim() : null,
    description: typeof fabled.description === 'string' ? fabled.description.trim() : '',
    type,
  }
}

function mapScriptRoles(script) {
  const roles = Array.isArray(script?.json) ? script.json : []

  const normalizeReminder = (value) => {
    if (Array.isArray(value)) {
      return value
        .map((item) => String(item ?? '').trim())
        .filter((item) => item.length > 0)
        .join(' ')
    }

    if (typeof value === 'string') {
      return value.trim()
    }

    return ''
  }

  const normalizeOrder = (value) => {
    const parsedValue = Number(value)
    return Number.isFinite(parsedValue) ? parsedValue : null
  }

  return roles
    .filter(
      (role) =>
        role &&
        typeof role === 'object' &&
        SCRIPT_ROLE_TEAMS.has(String(role.team ?? '')) &&
        String(role.name ?? '').trim().length > 0,
    )
    .map((role, index) => ({
      id: String(role.id ?? `${role.team}-${role.name}-${index}`),
      name: String(role.name ?? '').trim(),
      team: String(role.team ?? '').trim(),
      image: resolveRoleImage(role),
      ...resolveAlignmentImages(role),
      alignment: role.alignment,
      ability: String(role.ability ?? '').trim(),
      firstNight: normalizeOrder(role.firstNight),
      firstNightReminder: normalizeReminder(role.firstNightReminder),
      otherNight: normalizeOrder(role.otherNight),
      otherNightReminder: normalizeReminder(role.otherNightReminder),
      reminders: normalizeReminderList(role.reminders),
      remindersGlobal: normalizeReminderList(role.remindersGlobal ?? role.reminders_global),
      setup: role?.setup,
      special: Array.isArray(role?.special) ? role.special : [],
    }))
}

function normalizeReminderList(value) {
  if (Array.isArray(value)) {
    return value.map((item) => String(item ?? '').trim()).filter(Boolean)
  }
  return typeof value === 'string' && value.trim() ? [value.trim()] : []
}

function normalizeReminderToken(value, index = 0) {
  if (typeof value === 'string') {
    const label = value.trim().slice(0, 60)
    return label ? { id: `legacy:${label}`, label, role_id: null } : null
  }
  if (!value || typeof value !== 'object') return null

  const label = String(value.label ?? '').trim().slice(0, 60)
  if (!label) return null
  const roleId = String(value.role_id ?? '').trim() || null
  const ownerId = roleId ?? `custom:${label}`
  const id = String(value.id ?? '').trim() || `${ownerId}:${index}`
  return { id, label, role_id: roleId }
}

function mapScriptReminderRoles(script) {
  const roles = Array.isArray(script?.json) ? script.json : []
  const metadata = roles.find((role) => role && typeof role === 'object' && role.id === '_meta')
  const bootleggerRules = Array.isArray(metadata?.bootlegger)
    ? metadata.bootlegger.map((rule) => String(rule ?? '').trim()).filter(Boolean)
    : []

  return roles
    .filter((role) => role && typeof role === 'object' && String(role.name ?? '').trim())
    .map((role, index) => ({
      id: String(role.id ?? `${role.team ?? 'role'}-${role.name}-${index}`),
      name: String(role.name).trim(),
      team: String(role.team ?? '').trim(),
      image: resolveRoleImage(role),
      reminders: normalizeReminderList(role.reminders),
      remindersGlobal: normalizeReminderList(role.remindersGlobal ?? role.reminders_global),
      djinnRules: Array.isArray(role.djinn_rules) ? role.djinn_rules : [],
      scenarioRules: role.id === 'bootlegger' ? bootleggerRules : [],
    }))
}

function parseIsoTimeMs(value) {
  const raw = typeof value === 'string' ? value.trim() : ''
  if (!raw) return null

  const parsedMs = Date.parse(raw)
  return Number.isFinite(parsedMs) ? parsedMs : null
}

function createEmptyRoomTimerState() {
  const clientNowMs = Date.now()

  return {
    status: 'idle',
    isActive: false,
    durationSeconds: null,
    remainingSeconds: null,
    pauseOnNominations: false,
    startedAt: null,
    endsAt: null,
    pausedAt: null,
    serverNow: null,
    _baseRemainingMs: 0,
    _syncedClientAtMs: clientNowMs,
    _timerKey: '',
  }
}

function normalizeRoomTimerPayload(timerPayload) {
  if (!timerPayload || typeof timerPayload !== 'object') {
    return createEmptyRoomTimerState()
  }

  const statusRaw = String(timerPayload.status ?? '').trim().toLowerCase()
  const status = statusRaw === 'paused' || statusRaw === 'running' ? statusRaw : 'idle'
  const durationSecondsRaw = Number(timerPayload.duration_seconds)
  const remainingSecondsRaw = Number(timerPayload.remaining_seconds)
  const durationSeconds =
    Number.isFinite(durationSecondsRaw) && durationSecondsRaw >= 0 ? Math.floor(durationSecondsRaw) : null
  const remainingSeconds =
    Number.isFinite(remainingSecondsRaw) && remainingSecondsRaw >= 0 ? Math.floor(remainingSecondsRaw) : null

  const serverNow = typeof timerPayload.server_now === 'string' ? timerPayload.server_now : null
  const startedAt = typeof timerPayload.started_at === 'string' ? timerPayload.started_at : null
  const endsAt = typeof timerPayload.ends_at === 'string' ? timerPayload.ends_at : null
  const pausedAt = typeof timerPayload.paused_at === 'string' ? timerPayload.paused_at : null

  const serverNowMs = parseIsoTimeMs(serverNow) ?? Date.now()
  const endsAtMs = parseIsoTimeMs(endsAt)
  const clientNowMs = Date.now()

  let baseRemainingMs = 0
  if (status === 'running' && endsAtMs !== null) {
    baseRemainingMs = Math.max(0, endsAtMs - serverNowMs)
  } else if (status === 'paused' && remainingSeconds !== null) {
    baseRemainingMs = Math.max(0, remainingSeconds * 1000)
  }

  const normalizedRemainingSeconds = status === 'idle'
    ? null
    : Math.max(0, Math.ceil(baseRemainingMs / 1000))

  return {
    status,
    isActive: status !== 'idle',
    durationSeconds,
    remainingSeconds: normalizedRemainingSeconds,
    pauseOnNominations: Boolean(timerPayload.pause_on_nominations),
    startedAt,
    endsAt,
    pausedAt,
    serverNow,
    _baseRemainingMs: baseRemainingMs,
    _syncedClientAtMs: clientNowMs,
    _timerKey: [startedAt || '', endsAt || '', durationSeconds ?? '', status].join('|'),
  }
}

export function usePlayRoom({
  authStore,
  roomIdentifier,
  apiClient,
  defaultAvatarImage,
  ensureRealtimeConnection,
  ensureRoomPresenceChannel,
  leaveRoomPresenceChannel,
  ensureUserChatChannel,
  leaveUserChatChannel,
  ensureUserNightInfoChannel,
  leaveUserNightInfoChannel,
  onEventMessage,
  onCommonMessage,
  onPrivateMessage,
  onNightInfo,
  onGrimoireCleared,
  onGameUuidChanged,
  onRoomRemoved,
  onReturnToTable,
  onVoiceCall,
}) {
  const settingsStore = useSettingsStore()
  const themeStore = useThemeStore()
  const themedDefaultAvatarImage = computed(() => (
    themeStore.activeTheme.mode === 'light' ? lightDefaultAvatarImage : defaultAvatarImage
  ))
  const emitEventMessage = typeof onEventMessage === 'function' ? onEventMessage : () => {}
  const emitCommonMessage = typeof onCommonMessage === 'function' ? onCommonMessage : () => {}
  const emitPrivateMessage = typeof onPrivateMessage === 'function' ? onPrivateMessage : () => {}
  const emitNightInfo = typeof onNightInfo === 'function' ? onNightInfo : () => {}
  const emitGrimoireCleared = typeof onGrimoireCleared === 'function' ? onGrimoireCleared : () => {}
  const emitGameUuidChanged = typeof onGameUuidChanged === 'function' ? onGameUuidChanged : () => {}
  const emitReturnToTable = typeof onReturnToTable === 'function' ? onReturnToTable : () => {}

  const storytellerName = ref('Р’РµРґСѓС‰РёР№')
  const storytellerAvatar = ref(themedDefaultAvatarImage.value)

  watch(themedDefaultAvatarImage, (nextImage, previousImage) => {
    if (storytellerAvatar.value === previousImage) storytellerAvatar.value = nextImage
  })

  const roomScript = ref({
    id: null,
    name: 'вЂ”',
    image: DEFAULT_SCRIPT_ICON,
    description: '',
    color: null,
  })
  const roomScriptRoles = ref([])
  const roomScriptReminderRoles = ref([])
  const roomScriptImageFailed = ref(false)
  const availableScripts = ref([])
  const favoriteScripts = ref([])
  const availableTravelers = ref([])
  const availableFabled = ref([])
  const roomTimer = ref(createEmptyRoomTimerState())
  const roomNomination = ref(null)
  const roomRoleDeal = ref(null)
  const tableVoteError = ref('')
  let closedTableVoteRoundId = null
  const roomMarkedSeatIds = ref([])
  const roomDeadSeatIds = ref([])
  const roomDeadVoteUsedSeatIds = ref([])
  const roomBansheeAbilitySeatIds = ref([])
  const roomSeatReminderTokens = ref({})
  const roomSeatRoleRevealMap = ref({})
  const roomSeatRoleAlignments = ref({})
  const roomGrimoireRolesRevealed = ref(false)
  const roomSetupOutsiderCount = ref(null)
  const roomGrimoireRevealedSeatIds = ref([])
  const roomVictoryPresentationDismissed = ref(false)
  const roomNightInfoSeatIds = ref([])
  const roomFabled = ref([])
  const roomStatus = ref('')
  const roomGameUuid = ref('')

  const roomMembers = ref([])
  const roomCreatorId = ref(null)
  const roomModeration = ref(null)
  let moderationRequestVersion = 0

  const storytellers = computed(() => roomMembers.value
    .filter(member => member.table_seat === 'storyteller')
    .sort((left, right) => Number(right.id === roomCreatorId.value) - Number(left.id === roomCreatorId.value)
      || left.id - right.id))

  function handleRoomRemoved(reason = 'removed') {
    stopRoomPresencePolling()
    clearRoomPresenceChannel()
    authStore.patchUser({ room_id: null, table_seat: null, hand_raised: false })
    roomModeration.value = null
    moderationRequestVersion += 1
    onRoomRemoved?.(reason)
  }

  async function refreshRoomModeration() {
    const identifier = roomIdentifier.value
    const version = ++moderationRequestVersion
    try {
      const { data } = await apiClient.get(`/rooms/${encodeURIComponent(identifier)}/moderation`)
      if (identifier === roomIdentifier.value && version === moderationRequestVersion) {
        roomModeration.value = data.data
      }
    } catch (error) {
      if (identifier === roomIdentifier.value && version === moderationRequestVersion
        && roomPresenceRoomId.value && error.response?.status === 403) {
        handleRoomRemoved()
      }
    }
  }

  async function moderateRoomMember(userId, action) {
    await apiClient.post(`/rooms/${encodeURIComponent(roomIdentifier.value)}/members/${userId}/moderation`, { action })
    await refreshRoomModeration()
    if (action !== 'invite') await loadRoomPresence({ silent: true })
  }

  async function answerStorytellerInvitation(invitationId, accepted) {
    const { data } = await apiClient.patch(
      `/rooms/${encodeURIComponent(roomIdentifier.value)}/storyteller-invitations/${invitationId}`, { accepted },
    )
    authStore.setUser(data.data.user)
    await loadRoomPresence({ silent: true })
  }

  async function updateSharedStorytellerState(payload) {
    await apiClient.patch(`/rooms/${encodeURIComponent(roomIdentifier.value)}/storyteller-state`, payload)
    await refreshRoomModeration()
  }
  const roomSeatIds = ref([...DEFAULT_TABLE_SEAT_IDS])
  const roomSeatTokenRoleIdsRaw = ref({})
  const roomSeatTokenRoleIds = ref({})
  const roomPresenceRoomId = ref(null)
  const seatUpdating = ref(false)
  const seatStateUpdating = ref(false)
  const handUpdating = ref(false)
  const nominationUpdating = ref(false)
  const chairsUpdating = ref(false)
  const seatSwapError = ref('')
  const scriptsLoading = ref(false)
  const travelersLoading = ref(false)
  const fabledLoading = ref(false)
  const scriptUpdating = ref(false)
  const firstNightUpdating = ref(false)
  const seatTokenRolesUpdating = ref(false)
  const timerUpdating = ref(false)
  const isPresenceLoading = ref(true)
  const presenceInitialized = ref(false)
  const leavingRoom = ref(false)
  const leavingSeat = ref(false)
  const leftRoomSynced = ref(false)

  let roomPresenceTimer = null
  let roomPresenceChannelName = ''
  let userChatRealtimeChannelName = ''
  let userNightInfoRealtimeChannelName = ''
  let connectedMemberIds = new Set()
  let hasPresenceRoster = false
  let roomTimerTickHandle = null
  let roomTimerGongAudio = null
  let lastPlayedGongTimerKey = ''
  const deadVoteSyncSeatIds = new Set()

  const isStorytellerUser = computed(() => {
    const seat = String(authStore.user?.table_seat ?? '').trim().toLowerCase()
    return seat === 'storyteller'
  })

  const isSpectatorUser = computed(() => {
    if (!authStore.user) return false
    const seat = String(authStore.user?.table_seat ?? '').trim()
    return seat.length === 0
  })

  const roomTimerDisplaySeconds = computed(() => {
    const seconds = Number(roomTimer.value?.remainingSeconds)
    if (!Number.isFinite(seconds) || seconds < 0) {
      return 0
    }

    return Math.max(0, Math.floor(seconds))
  })

  const roomTimerFormatted = computed(() => {
    const totalSeconds = roomTimerDisplaySeconds.value
    const minutes = Math.floor(totalSeconds / 60)
    const seconds = totalSeconds % 60
    return `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`
  })
  const roomSoundVolumePercent = computed(() =>
    Number(settingsStore.timerGongVolumePercent ?? settingsStore.soundVolumePercent ?? 50),
  )

  function stopRoomTimerTicker() {
    if (typeof window === 'undefined' || roomTimerTickHandle === null) {
      return
    }

    window.clearInterval(roomTimerTickHandle)
    roomTimerTickHandle = null
  }

  function playRoomTimerGong() {
    if (typeof window === 'undefined') {
      return
    }

    try {
      if (!roomTimerGongAudio) {
        roomTimerGongAudio = new Audio(gongSoundUrl)
      }
      playAudioElementWithVolume(roomTimerGongAudio, roomSoundVolumePercent.value)
    } catch {
      // Autoplay can be blocked. Ignore.
    }
  }

  function refreshRoomTimerCountdown(options = {}) {
    const { allowGong = true } = options
    const timer = roomTimer.value
    if (!timer || timer.status !== 'running') {
      return
    }

    const previousRemainingSeconds = Number(timer.remainingSeconds)
    const elapsedMs = Math.max(0, Date.now() - Number(timer._syncedClientAtMs || Date.now()))
    const nextRemainingMs = Math.max(0, Number(timer._baseRemainingMs || 0) - elapsedMs)
    const nextRemainingSeconds = Math.max(0, Math.ceil(nextRemainingMs / 1000))

    roomTimer.value = {
      ...timer,
      remainingSeconds: nextRemainingSeconds,
    }

    const timerKey = String(timer._timerKey || '')
    const shouldPlayGong = allowGong
      && timerKey
      && previousRemainingSeconds > 0
      && nextRemainingSeconds <= 0
      && lastPlayedGongTimerKey !== timerKey

    if (shouldPlayGong) {
      lastPlayedGongTimerKey = timerKey
      playRoomTimerGong()
    }
  }

  function startRoomTimerTickerIfNeeded() {
    const timer = roomTimer.value
    if (!timer?.isActive || timer.status !== 'running') {
      stopRoomTimerTicker()
      return
    }

    if (typeof window === 'undefined' || roomTimerTickHandle !== null) {
      return
    }

    roomTimerTickHandle = window.setInterval(() => {
      refreshRoomTimerCountdown()
    }, ROOM_TIMER_TICK_MS)
  }

  function applyRoomTimer(timerPayload, options = {}) {
    const { allowGong = false } = options
    const normalizedTimer = normalizeRoomTimerPayload(timerPayload)
    roomTimer.value = normalizedTimer

    if (!normalizedTimer.isActive) {
      stopRoomTimerTicker()
      return
    }

    if (normalizedTimer.status === 'running') {
      if ((normalizedTimer.remainingSeconds ?? 0) > 0) {
        lastPlayedGongTimerKey = ''
      }

      refreshRoomTimerCountdown({ allowGong })
      startRoomTimerTickerIfNeeded()
      return
    }

    stopRoomTimerTicker()
  }

  function applyRoomNomination(nominationPayload) {
    if (!nominationPayload || typeof nominationPayload !== 'object') {
      roomNomination.value = null
      return
    }

    const nomination = { ...nominationPayload }
    if (nomination.type === 'lilmonsta' && !nomination.closed && nomination.night_status !== roomStatus.value) {
      return
    }
    if (isTableVote(nomination) && nomination.closed) {
      closedTableVoteRoundId = nomination.round_id
      if (roomNomination.value?.round_id === nomination.round_id) {
        roomNomination.value = null
        tableVoteError.value = ''
      }
      return
    }

    if (
      isTableVote(nomination)
      && (
        closedTableVoteRoundId === nomination.round_id
        || (roomNomination.value?.round_id === nomination.round_id
          && Number(roomNomination.value.revision) > Number(nomination.revision))
      )
    ) return
    if (Array.isArray(nomination.marked_seat_ids)) {
      nomination.marked_seat_ids = normalizeRoomMarkedSeatIds(nomination.marked_seat_ids)
    }

    if (Array.isArray(nomination.dead_vote_used_seat_ids_snapshot)) {
      nomination.dead_vote_used_seat_ids_snapshot = normalizeRoomNightInfoSeatIds(
        nomination.dead_vote_used_seat_ids_snapshot,
      )
    }

    if (nomination.process && typeof nomination.process === 'object') {
      nomination.process = { ...nomination.process }
      if (Array.isArray(nomination.process.token_flip_seat_ids)) {
        nomination.process.token_flip_seat_ids = [...nomination.process.token_flip_seat_ids]
      }
      if (Array.isArray(nomination.process.sweep_seat_ids)) {
        nomination.process.sweep_seat_ids = [...nomination.process.sweep_seat_ids]
      }
    }

    roomNomination.value = nomination
  }

  function applyRoomRoleDeal(payload) {
    if (!payload?.id || !Array.isArray(payload.seat_ids) || roomRoleDeal.value?.id === payload.id) return
    roomRoleDeal.value = { id: payload.id, seatIds: normalizeRoomSeatIds(payload.seat_ids) }
  }

  function normalizeRoomMarkedSeatIds(values, legacyValue = null) {
    const uniqueSeatIds = new Set()
    if (Array.isArray(values)) {
      values.forEach((value) => {
        const seatId = Number(value)
        if (Number.isInteger(seatId) && seatId >= 1 && seatId <= MAX_TABLE_SEAT_ID) {
          uniqueSeatIds.add(seatId)
        }
      })
    }

    if (uniqueSeatIds.size === 0) {
      const legacySeatId = Number(legacyValue)
      if (Number.isInteger(legacySeatId) && legacySeatId >= 1 && legacySeatId <= MAX_TABLE_SEAT_ID) {
        uniqueSeatIds.add(legacySeatId)
      }
    }

    const normalized = [...uniqueSeatIds].sort((left, right) => left - right)
    return normalized.length > 1 ? [normalized[0]] : normalized
  }

  function normalizeRoomTableState(values) {
    let source = values

    if (typeof source === 'string') {
      try {
        source = JSON.parse(source)
      } catch {
        return null
      }
    }

    if (source && typeof source === 'object' && !Array.isArray(source) && Array.isArray(source.seats)) {
      source = source.seats
    }

    if (!Array.isArray(source)) {
      return null
    }

    const stateBySeatId = new Map()
    source.forEach((item) => {
      if (item && typeof item === 'object') {
        const seatId = Number(item.id ?? item.seat_id ?? 0)
        if (!Number.isInteger(seatId) || seatId < 1 || seatId > MAX_TABLE_SEAT_ID) {
          return
        }

        const roleId = String(item.role_id ?? item.role ?? '').trim()
        stateBySeatId.set(seatId, {
          id: seatId,
          role_id: roleId || null,
          role_alignment: ['neutral', 'good', 'evil'].includes(String(item.role_alignment ?? '').trim().toLowerCase())
            ? String(item.role_alignment).trim().toLowerCase()
            : null,
          is_role_revealed: Boolean(item.is_role_revealed ?? item.role_revealed ?? item.isRoleRevealed ?? roleId),
          is_marked: Boolean(item.is_marked ?? item.marked ?? false),
          is_dead: Boolean(item.is_dead ?? item.dead ?? false),
          is_vote_used: Boolean(item.is_vote_used ?? item.vote_used ?? item.isVoteUsed ?? false),
          has_banshee_ability: Boolean(item.has_banshee_ability ?? item.hasBansheeAbility ?? false),
          grimoire_revealed: Boolean(item.grimoire_revealed ?? false),
          grimoire_role_revealed: Boolean(item.grimoire_role_revealed ?? false),
          victory_presentation_dismissed: Boolean(item.victory_presentation_dismissed ?? false),
          ...(Array.isArray(item.reminder_tokens) ? {
            reminder_tokens: item.reminder_tokens.map((token, index) => normalizeReminderToken(token, index)).filter(Boolean),
          } : {}),
        })
        return
      }

      const seatId = Number(item)
      if (!Number.isInteger(seatId) || seatId < 1 || seatId > MAX_TABLE_SEAT_ID) {
        return
      }

      stateBySeatId.set(seatId, {
        id: seatId,
        role_id: null,
        role_alignment: null,
        is_role_revealed: false,
        is_marked: false,
        is_dead: false,
        is_vote_used: false,
        grimoire_revealed: false,
        grimoire_role_revealed: false,
        victory_presentation_dismissed: false,
      })
    })

    const normalizedState = [...stateBySeatId.values()]
    if (normalizedState.length === 0) {
      return []
    }

    let markedApplied = false
    normalizedState.forEach((seat) => {
      if (!seat.is_marked) {
        return
      }

      if (markedApplied) {
        seat.is_marked = false
        return
      }

      markedApplied = true
    })

    return normalizedState
  }

  function applyRoomTableState(values, options = {}) {
    let normalizedState = normalizeRoomTableState(values)
    if (!Array.isArray(normalizedState)) {
      return false
    }

    const globalRolesRevealed = roomStatus.value.startsWith('finished:')
      || normalizedState.some((seat) => seat.grimoire_revealed)
    roomGrimoireRolesRevealed.value = globalRolesRevealed
    roomGrimoireRevealedSeatIds.value = normalizedState
      .filter((seat) => seat.grimoire_role_revealed)
      .map((seat) => seat.id)
    roomVictoryPresentationDismissed.value = normalizedState.some((seat) => seat.victory_presentation_dismissed)
    if (!isStorytellerUser.value && !globalRolesRevealed) {
      const viewerSeatId = extractSeatNumber(authStore.user?.table_seat)
      normalizedState = normalizedState.map((seat) => {
        const roleId = String(seat.role_id ?? '').trim()
        const isTraveler = roleId.toLowerCase().startsWith('traveler:')
        if (!isTraveler && !seat.grimoire_role_revealed && (seat.id !== viewerSeatId || !seat.is_role_revealed)) {
          return { ...seat, role_id: null }
        }
        return seat
      })
    }

    const seatIds = normalizedState.map((seat) => seat.id)
    const seatRoleIds = {}
    const roleRevealMap = {}
    const roleAlignmentMap = {}
    const markedSeatIds = []
    const deadSeatIds = []
    const deadVoteUsedSeatIds = []
    const bansheeAbilitySeatIds = []
    const remindersBySeatId = {}

    normalizedState.forEach((seat) => {
      const seatId = Number(seat.id)
      if (!Number.isInteger(seatId) || seatId < 1 || seatId > MAX_TABLE_SEAT_ID) {
        return
      }

      const roleId = String(seat.role_id ?? '').trim()
      roleRevealMap[seatId] = Boolean(seat.is_role_revealed ?? roleId)
      if (roleId) {
        seatRoleIds[seatId] = roleId
      }
      const roleAlignment = String(seat.role_alignment ?? '').trim().toLowerCase()
      if (['neutral', 'good', 'evil'].includes(roleAlignment)) {
        roleAlignmentMap[seatId] = roleAlignment
      }

      if (seat.is_marked) {
        markedSeatIds.push(seatId)
      }

      if (seat.is_dead) {
        deadSeatIds.push(seatId)
      }

      if (seat.is_vote_used) {
        deadVoteUsedSeatIds.push(seatId)
      }

      if (seat.has_banshee_ability) {
        bansheeAbilitySeatIds.push(seatId)
      }

      if (Array.isArray(seat.reminder_tokens) && seat.reminder_tokens.length) {
        remindersBySeatId[seatId] = [...seat.reminder_tokens]
      }
    })

    applyRoomSeatIds(seatIds)
    roomSeatRoleRevealMap.value = roleRevealMap
    roomSeatRoleAlignments.value = roleAlignmentMap
    applyRoomSeatTokenRoleIds(seatRoleIds)
    roomDeadSeatIds.value = deadSeatIds
    if (!options.keepPrivateDeadVotes) {
      roomDeadVoteUsedSeatIds.value = deadVoteUsedSeatIds
    }
    roomBansheeAbilitySeatIds.value = bansheeAbilitySeatIds
    if (normalizedState.some((seat) => Array.isArray(seat.reminder_tokens))) {
      roomSeatReminderTokens.value = remindersBySeatId
    }

    if (options.applyMarked !== false) {
      applyRoomMarkedSeatIds(markedSeatIds)
    }

    return true
  }

  function applyRoomMarkedSeatIds(values, legacyValue = null) {
    roomMarkedSeatIds.value = normalizeRoomMarkedSeatIds(values, legacyValue)
  }

  function normalizeRoomNightInfoSeatIds(values) {
    const uniqueSeatIds = new Set()
    if (Array.isArray(values)) {
      values.forEach((value) => {
        const seatId = Number(value)
        if (Number.isInteger(seatId) && seatId >= 1 && seatId <= MAX_TABLE_SEAT_ID) {
          uniqueSeatIds.add(seatId)
        }
      })
    }

    return [...uniqueSeatIds].sort((left, right) => left - right)
  }

  function applyRoomNightInfoSeatIds(values) {
    roomNightInfoSeatIds.value = normalizeRoomNightInfoSeatIds(values)
  }

  function normalizeRoomFabled(values) {
    if (!Array.isArray(values)) {
      return []
    }

    const normalized = []
    const seenIds = new Set()

    values.forEach((value) => {
      const legend = mapAvailableFabled(value)
      if (!legend || seenIds.has(legend.id)) {
        return
      }

      seenIds.add(legend.id)
      normalized.push(legend)
    })

    return normalized
  }

  function applyRoomFabled(values) {
    roomFabled.value = normalizeRoomFabled(values)
  }

  function markRoomNightInfoSeatId(seatId) {
    const normalizedSeatId = Number(seatId)
    if (!Number.isInteger(normalizedSeatId) || normalizedSeatId < 1 || normalizedSeatId > MAX_TABLE_SEAT_ID) {
      return
    }

    applyRoomNightInfoSeatIds([...roomNightInfoSeatIds.value, normalizedSeatId])
  }

  function applyRoomScript(script) {
    roomScript.value = mapRoomScript(script)
    roomScriptRoles.value = mapScriptRoles(script)
    roomScriptReminderRoles.value = mapScriptReminderRoles(script)
    roomScriptImageFailed.value = false
  }

  function applyRoomStatus(status) {
      const nextStatus = typeof status === 'string' ? status.trim().toLowerCase() : ''
      const previousStatus = roomStatus.value
      roomStatus.value = nextStatus

      if (previousStatus !== nextStatus) {
        applyRoomNightInfoSeatIds([])
        if (roomNomination.value?.type === 'lilmonsta') {
          closedTableVoteRoundId = roomNomination.value.round_id
          roomNomination.value = null
          tableVoteError.value = ''
        }
      }

      syncUserNightInfoChannel()
  }

  function isNightRoomStatus(value) {
    const normalizedStatus = typeof value === 'string' ? value.trim().toLowerCase() : ''
    return normalizedStatus.startsWith('night:')
  }

  function normalizeRoomGameUuid(value) {
    return typeof value === 'string' ? value.trim() : ''
  }

  function applyRoomGameUuid(value, options = {}) {
    const nextGameUuid = normalizeRoomGameUuid(value)
    const previousGameUuid = roomGameUuid.value
    if (previousGameUuid === nextGameUuid) {
      return
    }

    roomGameUuid.value = nextGameUuid
    roomSetupOutsiderCount.value = null
    roomGrimoireRolesRevealed.value = false
    roomGrimoireRevealedSeatIds.value = []
    roomVictoryPresentationDismissed.value = false

    if (previousGameUuid !== nextGameUuid) {
      applyRoomNightInfoSeatIds([])
    }

    if (options.notify === false) {
      return
    }

    if (previousGameUuid && previousGameUuid !== nextGameUuid) {
      emitGameUuidChanged({
        previousGameUuid,
        gameUuid: nextGameUuid,
      })
    }
  }

  function applyStorytellerFromUser(user) {
    if (!user) return

    const nextName = String(user.name ?? '').trim()
    storytellerName.value = nextName || 'Р’РµРґСѓС‰РёР№'
    storytellerAvatar.value = user.avatar || themedDefaultAvatarImage.value
  }

  async function loadStorytellerInfo() {
    const identifier = roomIdentifier.value
    if (!identifier) return

    try {
      const { data } = await apiClient.get(`/rooms/${encodeURIComponent(identifier)}`, {
        params: { _t: Date.now() },
      })
      const roomData = data?.data ?? null
      applyRoomStatus(roomData?.status)
      applyRoomScript(roomData?.script ?? null)
      applyRoomTimer(roomData?.timer ?? null)
      const creator = roomData?.creator ?? null

      if (creator) {
        applyStorytellerFromUser(creator)
        return
      }
    } catch {
      // Fallback below.
    }

    if (authStore.user?.table_seat === 'storyteller') {
      applyStorytellerFromUser(authStore.user)
    }
  }

  function handleStorytellerAvatarError(event) {
    if (event?.target?.getAttribute('src') !== themedDefaultAvatarImage.value) {
      event.target.src = themedDefaultAvatarImage.value
    }
  }

  function handleRoomScriptImageError() {
    if (roomScript.value.image !== DEFAULT_SCRIPT_ICON) {
      roomScript.value.image = DEFAULT_SCRIPT_ICON
      roomScriptImageFailed.value = false
      return
    }

    roomScriptImageFailed.value = true
  }

  function normalizeMemberId(value) {
    const memberId = Number(value)
    if (!Number.isFinite(memberId) || memberId <= 0) {
      return null
    }

    return memberId
  }

  function normalizeRoomSeatIds(values) {
    if (!Array.isArray(values)) {
      return [...DEFAULT_TABLE_SEAT_IDS]
    }

    const uniqueSeatIds = new Set()

    values.forEach((value) => {
      const seatId = Number(value)
      if (!Number.isInteger(seatId) || seatId < 1 || seatId > MAX_TABLE_SEAT_ID) {
        return
      }

      uniqueSeatIds.add(seatId)
    })

    return [...uniqueSeatIds]
  }

  function applyRoomSeatIds(values) {
    roomSeatIds.value = normalizeRoomSeatIds(values)
  }

  function normalizeRoomSeatTokenRoleIds(values) {
    if (!values || typeof values !== 'object') {
      return {}
    }

    const normalizedMap = {}
    Object.entries(values).forEach(([seatKey, roleId]) => {
      const seatId = Number(seatKey)
      if (!Number.isInteger(seatId) || seatId < 1 || seatId > MAX_TABLE_SEAT_ID) {
        return
      }

      const normalizedRoleId = String(roleId ?? '').trim()
      if (!normalizedRoleId) {
        return
      }

      normalizedMap[seatId] = normalizedRoleId
    })

    return normalizedMap
  }

  function isTravelerTokenRoleId(value) {
    const normalizedRoleId = String(value ?? '').trim().toLowerCase()
    return normalizedRoleId.length > 'traveler:'.length && normalizedRoleId.startsWith('traveler:')
  }

  function currentUserSeatId() {
    if (isStorytellerUser.value) {
      return null
    }

    const seatId = extractSeatNumber(authStore.user?.table_seat)
    return Number.isInteger(seatId) && seatId >= 1 && seatId <= MAX_TABLE_SEAT_ID ? seatId : null
  }

  function filterRoomSeatTokenRoleIdsForViewer(roleMap) {
    const normalizedMap = normalizeRoomSeatTokenRoleIds(roleMap)
    if (isStorytellerUser.value || roomGrimoireRolesRevealed.value) {
      return normalizedMap
    }

    const travelerRoleMap = {}
    Object.entries(normalizedMap).forEach(([seatKey, roleId]) => {
      if (!isTravelerTokenRoleId(roleId)) {
        return
      }

      const seatId = Number(seatKey)
      if (!Number.isInteger(seatId) || seatId < 1 || seatId > MAX_TABLE_SEAT_ID) {
        return
      }

      travelerRoleMap[seatId] = String(roleId).trim()
    })

    roomGrimoireRevealedSeatIds.value.forEach((revealedSeatId) => {
      const roleId = normalizedMap[revealedSeatId]
      if (typeof roleId === 'string' && roleId.trim()) {
        travelerRoleMap[revealedSeatId] = roleId.trim()
      }
    })

    const seatId = currentUserSeatId()
    if (!Number.isInteger(seatId)) {
      return travelerRoleMap
    }

    const ownSeatRoleId = normalizedMap[seatId]
    const ownSeatRoleRevealed = roomSeatRoleRevealMap.value?.[seatId] !== false
    if (typeof ownSeatRoleId === 'string' && ownSeatRoleId.trim().length > 0 && ownSeatRoleRevealed) {
      travelerRoleMap[seatId] = ownSeatRoleId.trim()
    }

    return travelerRoleMap
  }

  function refreshVisibleRoomSeatTokenRoleIds() {
    roomSeatTokenRoleIds.value = filterRoomSeatTokenRoleIdsForViewer(roomSeatTokenRoleIdsRaw.value)
  }

  function applyRoomSeatTokenRoleIds(values) {
    roomSeatTokenRoleIdsRaw.value = normalizeRoomSeatTokenRoleIds(values)
    refreshVisibleRoomSeatTokenRoleIds()
  }

  function isMemberOnline(memberId) {
    if (!hasPresenceRoster) {
      return true
    }

    return connectedMemberIds.has(memberId)
  }

  function normalizeRoomMember(member) {
    if (!member || typeof member !== 'object') return null

    const memberId = normalizeMemberId(member.id)
    if (memberId === null) {
      return null
    }

    const rawHandRaised = member.hand_raised ?? member.handRaised ?? member.isHandRaised
    const ownHandRaised = Number(authStore.user?.id) === memberId ? authStore.user?.hand_raised : undefined
    const knownHandRaised = isStorytellerUser.value
      ? roomMembers.value.find(item => item.id === memberId)?.hand_raised
      : undefined
    return {
      id: memberId,
      name: String(member.name ?? `РРіСЂРѕРє ${memberId}`),
      avatar:
        typeof member.avatar === 'string' && member.avatar.trim().length > 0 ? member.avatar.trim() : null,
      table_seat:
        typeof member.table_seat === 'string' && member.table_seat.trim().length > 0
          ? member.table_seat.trim()
          : null,
      hand_raised: Boolean(rawHandRaised ?? ownHandRaised ?? knownHandRaised),
      isOnline: isMemberOnline(memberId),
    }
  }

  function syncStorytellerFromRoomMembers() {
    const storyteller = storytellers.value[0]
    if (!storyteller) return

    applyStorytellerFromUser(storyteller)
  }

  function applyRoomMembers(members) {
    const normalizedMembers = []

    if (Array.isArray(members)) {
      members.forEach((member) => {
        const normalizedMember = normalizeRoomMember(member)
        if (normalizedMember) {
          normalizedMembers.push(normalizedMember)
        }
      })
    }

    roomMembers.value = normalizedMembers
    const currentUser = authStore.user
    const currentMember = normalizedMembers.find(member => member.id === Number(currentUser?.id))
    if (currentMember && (currentUser.table_seat !== currentMember.table_seat
      || Boolean(currentUser.hand_raised) !== currentMember.hand_raised)) {
      authStore.patchUser({
        table_seat: currentMember.table_seat,
        hand_raised: currentMember.hand_raised,
      })
    }
    syncStorytellerFromRoomMembers()
  }

  function setMemberOnlineState(memberId, nextOnlineState) {
    const normalizedMemberId = normalizeMemberId(memberId)
    if (normalizedMemberId === null) {
      return
    }

    let updated = false
    roomMembers.value = roomMembers.value.map((member) => {
      if (member.id !== normalizedMemberId) {
        return member
      }

      updated = true
      return {
        ...member,
        isOnline: nextOnlineState,
      }
    })

    if (updated) {
      syncStorytellerFromRoomMembers()
    }
  }

  function applyPresenceSnapshot(members) {
    hasPresenceRoster = true
    connectedMemberIds = new Set()

    if (Array.isArray(members)) {
      members.forEach((member) => {
        const normalizedMemberId = normalizeMemberId(member?.id ?? member)
        if (normalizedMemberId !== null) {
          connectedMemberIds.add(normalizedMemberId)
        }
      })

      members.forEach((member) => {
        upsertRoomMember(member)
      })
    }

    roomMembers.value = roomMembers.value.map((member) => ({
      ...member,
      isOnline: connectedMemberIds.has(member.id),
    }))
    syncStorytellerFromRoomMembers()
  }

  function handlePresenceJoining(member) {
    const normalizedMemberId = normalizeMemberId(member?.id ?? member)
    if (normalizedMemberId === null) {
      return
    }

    hasPresenceRoster = true
    connectedMemberIds.add(normalizedMemberId)
    upsertRoomMember(member)
    setMemberOnlineState(normalizedMemberId, true)
  }

  function handlePresenceLeaving(member) {
    const normalizedMemberId = normalizeMemberId(member?.id ?? member)
    if (normalizedMemberId === null) {
      return
    }

    hasPresenceRoster = true
    connectedMemberIds.delete(normalizedMemberId)
    setMemberOnlineState(normalizedMemberId, false)
  }

  function upsertRoomMember(member) {
    const normalizedMember = normalizeRoomMember(member)
    if (!normalizedMember) return

    const nextMembers = [...roomMembers.value]
    const existingIndex = nextMembers.findIndex((item) => item.id === normalizedMember.id)

    if (existingIndex >= 0) {
      nextMembers[existingIndex] = normalizedMember
    } else {
      nextMembers.push(normalizedMember)
    }

    roomMembers.value = nextMembers
    syncStorytellerFromRoomMembers()
  }

  function removeRoomMember(member) {
    const normalizedMemberId = normalizeMemberId(member?.id ?? member)
    if (normalizedMemberId === null) {
      return
    }

    connectedMemberIds.delete(normalizedMemberId)
    roomMembers.value = roomMembers.value.filter((item) => item.id !== normalizedMemberId)
    syncStorytellerFromRoomMembers()
  }

  function updateRoomMemberSeat(memberId, nextSeat) {
    const normalizedMemberId = Number(memberId)
    if (!Number.isFinite(normalizedMemberId) || normalizedMemberId <= 0) {
      return false
    }

    const normalizedSeat = typeof nextSeat === 'string' && nextSeat.trim().length > 0 ? nextSeat.trim() : null
    let updated = false

    roomMembers.value = roomMembers.value.map((member) => {
      if (member.id !== normalizedMemberId) {
        return member
      }

      updated = true
      return {
        ...member,
        table_seat: normalizedSeat,
      }
    })

    if (updated) {
      syncStorytellerFromRoomMembers()
    }

    return updated
  }

  function updateRoomMemberHandRaised(memberId, nextHandRaised) {
    const normalizedMemberId = Number(memberId)
    if (!Number.isFinite(normalizedMemberId) || normalizedMemberId <= 0) {
      return false
    }

    const normalizedHandRaised = Boolean(nextHandRaised)
    let updated = false

    roomMembers.value = roomMembers.value.map((member) => {
      if (member.id !== normalizedMemberId) {
        return member
      }

      updated = true
      return {
        ...member,
        hand_raised: normalizedHandRaised,
      }
    })

    if (updated) {
      syncStorytellerFromRoomMembers()
    }

    return updated
  }

  function extractSeatNumber(tableSeat) {
    const value = String(tableSeat ?? '').trim().toLowerCase()
    if (!value) return null

    const seatMatch = value.match(/^seat[-_\s]?(\d+)$/)
    const numericMatch = value.match(/^(\d+)$/)
    const seatString = seatMatch?.[1] ?? numericMatch?.[1] ?? null
    if (!seatString) return null

    const parsedSeat = Number(seatString)
    if (!Number.isInteger(parsedSeat) || parsedSeat < 1 || parsedSeat > MAX_TABLE_SEAT_ID) {
      return null
    }

    return parsedSeat
  }

  function isSeatOccupiedByAnotherPlayer(seatNumber) {
    const currentUserId = Number(authStore.user?.id)

    return roomMembers.value.some((member) => {
      const memberSeat = extractSeatNumber(member.table_seat)
      if (memberSeat !== seatNumber) return false

      const memberId = Number(member.id)
      if (!Number.isFinite(memberId)) return true

      if (!Number.isFinite(currentUserId)) return true
      return memberId !== currentUserId
    })
  }

  function clearRoomPresenceChannel() {
    roomPresenceChannelName = leaveRoomPresenceChannel(roomPresenceChannelName)
    userChatRealtimeChannelName = leaveUserChatChannel(userChatRealtimeChannelName)
    userNightInfoRealtimeChannelName = leaveUserNightInfoChannel(userNightInfoRealtimeChannelName)
    applyRoomNightInfoSeatIds([])
    applyRoomFabled([])
    roomSeatRoleRevealMap.value = {}
    roomSeatRoleAlignments.value = {}
    roomGrimoireRolesRevealed.value = false
    roomGrimoireRevealedSeatIds.value = []
    roomVictoryPresentationDismissed.value = false
    roomRoleDeal.value = null
    roomSeatReminderTokens.value = {}
    roomBansheeAbilitySeatIds.value = []
    connectedMemberIds = new Set()
    hasPresenceRoster = false
    stopRoomTimerTicker()
  }

  function handleRoomPresenceEvent(eventName, event) {
    if (eventName === '.room.voice.return-to-table') {
      if (event?.identifier === roomIdentifier.value) emitReturnToTable()
      return
    }

    if (eventName === '.room.timer.updated') {
      applyRoomTimer(event?.timer ?? null)
      return
    }

    if (eventName === '.room.nomination.updated') {
      applyRoomNomination(event?.nomination ?? null)
      if (event?.table_state === null) return
      const tableStateApplied = applyRoomTableState(event?.table_state, {
        keepPrivateDeadVotes: isStorytellerUser.value && roomNomination.value?.process?.secret_ballot,
      })
      if (!tableStateApplied) {
        applyRoomMarkedSeatIds(event?.marked_seat_ids, event?.marked_seat_id)
      }
      return
    }

    if (eventName === '.room.grimoire.cleared') {
      applyRoomStatus(event?.status)
      applyRoomGameUuid(event?.game_uuid)
      applyRoomNomination(event?.nomination ?? null)
      roomSeatReminderTokens.value = {}
      const tableStateApplied = applyRoomTableState(event?.table_state)
      if (!tableStateApplied) {
        applyRoomMarkedSeatIds(event?.marked_seat_ids, event?.marked_seat_id)
        applyRoomSeatTokenRoleIds(event?.seat_token_roles ?? {})
      }
      emitGrimoireCleared()
      return
    }

    if (eventName === '.room.script.updated') {
      const nextScript = event?.script ?? null
      if (nextScript && typeof nextScript === 'object') {
        roomScript.value = mapRoomScript(nextScript)
        roomScriptImageFailed.value = false
        roomSeatReminderTokens.value = {}
      }

      // Payload from websocket is lightweight (without role JSON) to avoid size limits.
      void loadStorytellerInfo()
      return
    }

    if (eventName === '.room.presence.synced') {
      applyRoomStatus(event?.status)
      applyRoomGameUuid(event?.game_uuid)
      applyRoomFabled(event?.fabled)

      const syncedMembers = event?.members
      if (Array.isArray(syncedMembers)) {
        if (roomPresenceRoomId.value
          && !syncedMembers.some(member => Number(member.id) === Number(authStore.user?.id))) {
          handleRoomRemoved()
          return
        }
        const previousStorytellers = storytellers.value
        applyRoomMembers(syncedMembers)
        if (previousStorytellers.length > storytellers.value.length) {
          void refreshRoomModeration()
        }
      } else if (event?.updated_member) {
        upsertRoomMember(event.updated_member)
      }

      const tableStateApplied = applyRoomTableState(event?.table_state, {
        applyMarked: false,
        keepPrivateDeadVotes: isStorytellerUser.value && roomNomination.value?.process?.secret_ballot,
      })
      if (!tableStateApplied) {
        if (Array.isArray(event?.table_seat_ids)) {
          applyRoomSeatIds(event.table_seat_ids)
        }
        applyRoomSeatTokenRoleIds(event?.seat_token_roles)
      }

      applyRoomRoleDeal(event?.role_deal)
      return
    }

    if (eventName === '.room.hand.updated') {
      const playerId = Number(event?.user_id)
      const handRaised = Boolean(event?.hand_raised)
      updateRoomMemberHandRaised(playerId, handRaised)

      if (Number(authStore.user?.id) === playerId) {
        authStore.patchUser({
          hand_raised: handRaised,
        })
      }
      return
    }

    if (eventName === '.room.table.joined') {
      upsertRoomMember(event?.player)
      return
    }

    if (eventName === '.room.table.left') {
      removeRoomMember(event?.player)
      if (event?.player?.table_seat === 'storyteller') void refreshRoomModeration()
      return
    }

    if (eventName === '.room.seat.joined') {
      const playerId = Number(event?.player_id)
      const seat = typeof event?.seat === 'string' ? event.seat : null
      const updated = updateRoomMemberSeat(playerId, seat)

      if (Number(authStore.user?.id) === playerId) {
        authStore.patchUser({
          table_seat: seat,
          hand_raised: Boolean(authStore.user?.hand_raised),
        })
      }

      if (!updated && Number(authStore.user?.id) === playerId) {
        upsertRoomMember({
          id: authStore.user?.id,
          name: authStore.user?.name,
          avatar: authStore.user?.avatar,
          table_seat: seat,
          hand_raised: authStore.user?.hand_raised,
        })
      }

      return
    }

    if (eventName === '.room.seat.left') {
      const playerId = Number(event?.player_id)
      updateRoomMemberSeat(playerId, null)
      updateRoomMemberHandRaised(playerId, false)

      if (Number(authStore.user?.id) === playerId) {
        authStore.patchUser({
          table_seat: null,
          hand_raised: false,
        })
      }
      return
    }

    // Fallback for unexpected payloads.
    const members = event?.members
    if (Array.isArray(members)) {
      applyRoomMembers(members)
      return
    }

    if (event?.member) {
      upsertRoomMember(event?.member)
    }
  }

  function handleRoomTableMessageEvent(event) {
    const message = event?.message
    if (!message || typeof message !== 'object') {
      return
    }

    emitEventMessage(message)
  }

  function handleRoomCommonMessageEvent(event) {
    const message = event?.message
    if (!message || typeof message !== 'object') {
      return
    }

    emitCommonMessage(message, { source: 'live' })
  }

  function handleRoomPrivateMessageEvent(event) {
    const message = event?.message
    if (!message || typeof message !== 'object') {
      return
    }

    if (event.identifier !== roomIdentifier.value) return
    if (message.channel === 'spectators') {
      if (message.game_uuid === (roomGameUuid.value || null)) emitCommonMessage(message, { source: 'live' })
      return
    }
    emitPrivateMessage(message, { source: 'live' })
  }

  function handleRoomMessageSyncEvent(event) {
    const messages = Array.isArray(event?.messages) ? event.messages : []
    if (messages.length === 0) {
      return
    }

    messages.forEach((message) => {
      if (!message || typeof message !== 'object') {
        return
      }

      const channel = String(message.channel ?? '').trim().toLowerCase()
      if (channel === 'common') {
        emitCommonMessage(message, { source: 'sync' })
        return
      }

      emitEventMessage(message)
    })
  }

  function handleRoomPrivateMessageSyncEvent(event) {
    const messages = Array.isArray(event?.messages) ? event.messages : []
    if (messages.length === 0) {
      return
    }

    messages.forEach((message) => {
      if (!message || typeof message !== 'object') {
        return
      }

      emitPrivateMessage(message, { source: 'sync' })
    })
  }

  function handleRoomNightInfoEvent(event) {
    const nightInfo = event?.night_info
    if (!nightInfo || typeof nightInfo !== 'object') {
      return
    }

    emitNightInfo(nightInfo)
  }

  function connectRoomPresenceChannel(roomId) {
    const normalizedRoomId = Number(roomId)
    if (!Number.isFinite(normalizedRoomId) || normalizedRoomId <= 0) {
      return false
    }

    const presenceChannel = ensureRoomPresenceChannel({
      roomId: normalizedRoomId,
      currentChannelName: roomPresenceChannelName,
      onHere: (members) => {
        applyPresenceSnapshot(members)
        void refreshRoomModeration()
      },
      onJoining: handlePresenceJoining,
      onLeaving: handlePresenceLeaving,
      onPresenceEvent: handleRoomPresenceEvent,
      onTableMessage: handleRoomTableMessageEvent,
      onCommonMessage: handleRoomCommonMessageEvent,
      onMessageSync: handleRoomMessageSyncEvent,
      onError: () => {
        roomPresenceChannelName = ''
        startRoomPresencePolling()
      },
    })

    roomPresenceChannelName = presenceChannel.channelName
    if (!presenceChannel.connected) {
      startRoomPresencePolling()
      return false
    }

    stopRoomPresencePolling()
    return true
  }

  function connectUserChatChannel(userId) {
    const normalizedUserId = Number(userId)
    if (!Number.isFinite(normalizedUserId) || normalizedUserId <= 0) {
      userChatRealtimeChannelName = leaveUserChatChannel(userChatRealtimeChannelName)
      return false
    }

    const userChatChannel = ensureUserChatChannel({
      userId: normalizedUserId,
      currentChannelName: userChatRealtimeChannelName,
      onPrivateMessage: handleRoomPrivateMessageEvent,
      onPrivateMessageSync: handleRoomPrivateMessageSyncEvent,
      onVoiceCall: (event) => {
        if (event?.identifier === roomIdentifier.value) onVoiceCall?.(event)
      },
      onModeration: (event) => {
        if (event?.identifier !== roomIdentifier.value) return
        if (event.kind === 'kicked' || event.kind === 'banned') {
          handleRoomRemoved(event.kind)
        } else if (event.kind === 'table') {
          void loadRoomPresence({ silent: true })
        } else {
          void refreshRoomModeration()
        }
      },
      onHandUpdated: (event) => {
        if (event?.identifier === roomIdentifier.value) handleRoomPresenceEvent('.room.hand.updated', event)
      },
      onError: () => {
        userChatRealtimeChannelName = ''
      },
    })

    userChatRealtimeChannelName = userChatChannel.channelName
    return userChatChannel.connected
  }

  function connectUserNightInfoChannel(userId) {
    if (!isNightRoomStatus(roomStatus.value)) {
      userNightInfoRealtimeChannelName = leaveUserNightInfoChannel(userNightInfoRealtimeChannelName)
      return false
    }

    const normalizedUserId = Number(userId)
    if (!Number.isFinite(normalizedUserId) || normalizedUserId <= 0) {
      userNightInfoRealtimeChannelName = leaveUserNightInfoChannel(userNightInfoRealtimeChannelName)
      return false
    }

    const userNightInfoChannel = ensureUserNightInfoChannel({
      userId: normalizedUserId,
      currentChannelName: userNightInfoRealtimeChannelName,
      onNightInfo: handleRoomNightInfoEvent,
      onNomination: (event) => {
        if (event?.identifier === roomIdentifier.value) {
          applyRoomNomination(event.nomination)
        }
      },
      onError: () => {
        userNightInfoRealtimeChannelName = ''
      },
    })

    userNightInfoRealtimeChannelName = userNightInfoChannel.channelName
    return userNightInfoChannel.connected
  }

  function syncUserNightInfoChannel() {
    if (!authStore.isAuthenticated) {
      userNightInfoRealtimeChannelName = leaveUserNightInfoChannel(userNightInfoRealtimeChannelName)
      return false
    }

    return connectUserNightInfoChannel(authStore.user?.id)
  }

  async function loadRoomPresence(options = {}) {
    const { silent = false } = options
    const identifier = roomIdentifier.value

    if (!authStore.isAuthenticated || !identifier) {
      applyRoomMembers([])
      applyRoomSeatIds(DEFAULT_TABLE_SEAT_IDS)
      applyRoomSeatTokenRoleIds({})
      applyRoomNomination(null)
      applyRoomTimer(null)
      applyRoomGameUuid('', { notify: false })
      applyRoomFabled([])
      roomPresenceRoomId.value = null
      clearRoomPresenceChannel()
      stopRoomPresencePolling()
      presenceInitialized.value = true
      isPresenceLoading.value = false
      return
    }

    if (!silent && !presenceInitialized.value) {
      isPresenceLoading.value = true
    }

    if (authStore.token) {
      await ensureRealtimeConnection(authStore.token)
    }

    connectUserChatChannel(authStore.user?.id)
    syncUserNightInfoChannel()

    const knownRoomId = Number(authStore.user?.room_id)
    if (Number.isFinite(knownRoomId) && knownRoomId > 0) {
      connectRoomPresenceChannel(knownRoomId)
    }

    const moderationVersion = ++moderationRequestVersion
    try {
      const { data } = await apiClient.get(`/rooms/${encodeURIComponent(identifier)}/presence`, {
        params: {
          _t: Date.now(),
          sync_messages: silent ? 0 : 1,
        },
      })

      if (identifier !== roomIdentifier.value || !authStore.user?.room_id) return
      roomCreatorId.value = data?.data?.room?.creator_id ?? null
      if (moderationVersion === moderationRequestVersion) {
        roomModeration.value = data?.data?.moderation ?? null
      }

      const members = Array.isArray(data?.data?.members) ? data.data.members : []
      applyRoomMembers(members)
      applyRoomStatus(data?.data?.room?.status)
      applyRoomGameUuid(data?.data?.room?.game_uuid)
      roomSetupOutsiderCount.value = data?.data?.room?.setup_outsider_count ?? null
      applyRoomNightInfoSeatIds(data?.data?.room?.night_info_seat_ids)
      applyRoomFabled(data?.data?.room?.fabled)
      const tableStateApplied = applyRoomTableState(data?.data?.room?.table_state)
      if (!tableStateApplied) {
        applyRoomSeatIds(data?.data?.room?.table_seat_ids)
        applyRoomSeatTokenRoleIds(data?.data?.room?.seat_token_roles)
      }
      applyRoomNomination(data?.data?.room?.nomination ?? null)
      if (!tableStateApplied) {
        applyRoomMarkedSeatIds(data?.data?.room?.marked_seat_ids, data?.data?.room?.marked_seat_id)
      }
      applyRoomTimer(data?.data?.room?.timer ?? null)

      const nextRoomId = Number(data?.data?.room?.id)
      if (Number.isFinite(nextRoomId) && nextRoomId > 0) {
        roomPresenceRoomId.value = nextRoomId
        connectRoomPresenceChannel(nextRoomId)
      } else {
        roomPresenceRoomId.value = null
        clearRoomPresenceChannel()
        startRoomPresencePolling()
      }
    } catch (error) {
      if (identifier !== roomIdentifier.value) return
      if (error.response?.status === 403 && roomPresenceRoomId.value
        && roomPresenceRoomId.value === knownRoomId) {
        handleRoomRemoved()
        return
      }
      if (!silent) {
        applyRoomMembers([])
      }
      if (!silent) {
        applyRoomNomination(null)
      }

      startRoomPresencePolling()
    } finally {
      if (!silent) {
        presenceInitialized.value = true
        isPresenceLoading.value = false
      }
    }
  }

  function startRoomPresencePolling() {
    if (typeof window === 'undefined' || roomPresenceTimer !== null) return

    roomPresenceTimer = window.setInterval(() => {
      loadRoomPresence({ silent: true })
    }, ROOM_PRESENCE_REFRESH_MS)
  }

  function stopRoomPresencePolling() {
    if (typeof window === 'undefined' || roomPresenceTimer === null) return

    window.clearInterval(roomPresenceTimer)
    roomPresenceTimer = null
  }

  async function takeSeat(seatNumber) {
    if (seatUpdating.value || !isSpectatorUser.value || !authStore.isAuthenticated) {
      return
    }

    const identifier = roomIdentifier.value
    if (!identifier) return

    const normalizedSeat = Number(seatNumber)
    if (!Number.isInteger(normalizedSeat) || normalizedSeat < 1 || normalizedSeat > MAX_TABLE_SEAT_ID) {
      return
    }

    if (isSeatOccupiedByAnotherPlayer(normalizedSeat)) {
      return 'Это место уже занято.'
    }

    seatUpdating.value = true

    try {
      const { data } = await apiClient.patch(`/rooms/${encodeURIComponent(identifier)}/seat`, {
        table_seat: `seat-${normalizedSeat}`,
      })

      const nextUser = data?.data ?? null
      if (nextUser?.id) {
        authStore.setUser(nextUser)
        upsertRoomMember({
          id: nextUser.id,
          name: nextUser.name,
          avatar: nextUser.avatar,
          table_seat: nextUser.table_seat,
          hand_raised: nextUser.hand_raised,
        })
      }
    } catch (error) {
      void loadRoomPresence({ silent: true })
      return error.response?.data?.message || 'Не удалось занять место. Попробуйте ещё раз.'
    } finally {
      seatUpdating.value = false
    }
  }

  async function updateRoomSeatIdsOnServer(nextSeatIds, { removeSeatId } = {}) {
    if (chairsUpdating.value || !authStore.isAuthenticated || !isStorytellerUser.value) {
      return null
    }

    const identifier = roomIdentifier.value
    if (!identifier) {
      return null
    }

    chairsUpdating.value = true

    try {
      const { data } = await apiClient.patch(`/rooms/${encodeURIComponent(identifier)}/chairs`, {
        table_seat_ids: normalizeRoomSeatIds(nextSeatIds),
        remove_seat_id: removeSeatId,
      })

      const tableStateApplied = applyRoomTableState(data?.data?.table_state, { applyMarked: false })
      const payloadSeatIds = data?.data?.table_seat_ids
      const payloadSeatTokenRoles = data?.data?.seat_token_roles
      if (tableStateApplied) {
        return roomSeatIds.value
      }

      if (Array.isArray(payloadSeatIds)) {
        applyRoomSeatIds(payloadSeatIds)
        if (payloadSeatTokenRoles && typeof payloadSeatTokenRoles === 'object') {
          applyRoomSeatTokenRoleIds(payloadSeatTokenRoles)
        }
        return roomSeatIds.value
      }

      await loadRoomPresence({ silent: true })
      return roomSeatIds.value
    } catch {
      await loadRoomPresence({ silent: true })
      return null
    } finally {
      chairsUpdating.value = false
    }
  }

  async function swapRoomSeatPlayersOnServer({ fromSeatId, toSeatId }) {
    const identifier = roomIdentifier.value
    if (!identifier || chairsUpdating.value || !isStorytellerUser.value) return false

    chairsUpdating.value = true
    seatSwapError.value = ''
    try {
      const { data } = await apiClient.patch(`/rooms/${encodeURIComponent(identifier)}/chairs/swap`, {
        from_seat_id: fromSeatId,
        to_seat_id: toSeatId,
      })
      if (identifier !== roomIdentifier.value) return false
      if (Array.isArray(data?.data?.members)) applyRoomMembers(data.data.members)
      applyRoomTableState(data?.data?.table_state, { applyMarked: false })
      return true
    } catch (error) {
      if (identifier === roomIdentifier.value) {
        seatSwapError.value = error?.response?.data?.message || 'Не удалось переместить игроков.'
        await loadRoomPresence({ silent: true })
      }
      return false
    } finally {
      chairsUpdating.value = false
    }
  }

  async function updateRoomSeatTokenRolesOnServer(nextSeatRoleMap, options = {}) {
    if (seatTokenRolesUpdating.value || !authStore.isAuthenticated || !isStorytellerUser.value) {
      return null
    }

    const identifier = roomIdentifier.value
    if (!identifier) {
      return null
    }

    const setStatusFirstNight = Boolean(options?.setStatusFirstNight)
    const revealSeatIds = normalizeRoomSeatIds(options?.revealSeatIds)
    const hiddenSeatIds = normalizeRoomSeatIds(options?.hiddenSeatIds)
    seatTokenRolesUpdating.value = true

    try {
      const payload = {
        seat_token_roles: nextSeatRoleMap === undefined ? undefined : normalizeRoomSeatTokenRoleIds(nextSeatRoleMap),
        only_unassigned: options?.onlyUnassigned,
        set_status_first_night: setStatusFirstNight,
        revealed_seat_ids: revealSeatIds,
        hidden_seat_ids: hiddenSeatIds,
        changed_seat_ids: options.changedSeatIds,
      }
      if (options?.grimoireRevealed !== undefined) {
        payload.grimoire_revealed = Boolean(options.grimoireRevealed)
      }
      if (options?.grimoireRevealSeatId !== undefined) {
        payload.grimoire_reveal_seat_id = options.grimoireRevealSeatId
      }
      if (options?.grimoireRevealedSeatIds !== undefined) {
        payload.grimoire_revealed_seat_ids = normalizeRoomSeatIds(options.grimoireRevealedSeatIds)
      }
      if (options?.victoryPresentationDismissed !== undefined) {
        payload.victory_presentation_dismissed = Boolean(options.victoryPresentationDismissed)
      }
      if (options?.roleAlignments && typeof options.roleAlignments === 'object') {
        payload.role_alignments = options.roleAlignments
      }
      const { data } = await apiClient.patch(`/rooms/${encodeURIComponent(identifier)}/seat-token-roles`, payload)

      applyRoomStatus(data?.data?.status)
      applyRoomGameUuid(data?.data?.game_uuid)

      const tableStateApplied = applyRoomTableState(data?.data?.table_state, { applyMarked: false })
      applyRoomRoleDeal(data?.data?.role_deal)
      if (tableStateApplied) {
        return roomSeatTokenRoleIds.value
      }

      const payloadSeatTokenRoles = data?.data?.seat_token_roles
      if (payloadSeatTokenRoles && typeof payloadSeatTokenRoles === 'object') {
        applyRoomSeatTokenRoleIds(payloadSeatTokenRoles)
      }
      return roomSeatTokenRoleIds.value
    } catch {
      await loadRoomPresence({ silent: true })
      return null
    } finally {
      seatTokenRolesUpdating.value = false
    }
  }

  async function updateRoomSeatReminderTokensOnServer(seatId, operation, token) {
    if (!authStore.isAuthenticated || !isStorytellerUser.value) return null
    const identifier = roomIdentifier.value
    const normalizedSeatId = Number(seatId)
    if (!identifier || !Number.isInteger(normalizedSeatId) || normalizedSeatId < 1 || normalizedSeatId > MAX_TABLE_SEAT_ID) return null

    try {
      const { data } = await apiClient.patch(`/rooms/${encodeURIComponent(identifier)}/reminder-tokens`, {
        seat_id: normalizedSeatId,
        operation,
        reminder_tokens: operation === 'add' ? [normalizeReminderToken(token)].filter(Boolean) : [],
        token_id: operation === 'remove' ? token : undefined,
      })
      applyRoomTableState(data?.data?.table_state)
      return roomSeatReminderTokens.value[normalizedSeatId] ?? []
    } catch {
      await loadRoomPresence({ silent: true })
      return null
    }
  }

  async function loadAvailableScripts(options = {}) {
    const { force = false } = options

    if (scriptsLoading.value) {
      return availableScripts.value
    }

    if (!force && Array.isArray(availableScripts.value) && availableScripts.value.length > 0) {
      return availableScripts.value
    }

    scriptsLoading.value = true

    try {
      const { data } = await apiClient.get('/scripts', {
        params: { _t: Date.now() },
      })

      const nextScripts = Array.isArray(data?.data) ? data.data : []
      availableScripts.value = nextScripts
        .filter((script) => script && script.is_community !== true)
        .map((script) => mapAvailableScript(script))
        .filter((script) => script && typeof script === 'object')

      try {
        const favoritesResponse = await apiClient.get('/me/favorite-scripts')
        const favoriteIds = new Set(
          Array.isArray(favoritesResponse?.data?.data?.script_ids)
            ? favoritesResponse.data.data.script_ids.map(Number)
            : [],
        )
        favoriteScripts.value = nextScripts
          .filter((script) => script && script.is_community === true && favoriteIds.has(Number(script.id)))
          .map((script) => mapAvailableScript(script))
          .filter((script) => script && typeof script === 'object')
      } catch {
        favoriteScripts.value = []
      }

      return availableScripts.value
    } catch {
      if (force) {
        availableScripts.value = []
        favoriteScripts.value = []
      }

      return availableScripts.value
    } finally {
      scriptsLoading.value = false
    }
  }

  async function loadAvailableTravelers(options = {}) {
    const { force = false } = options

    if (travelersLoading.value) {
      return availableTravelers.value
    }

    if (!force && availableTravelers.value.length > 0) {
      return availableTravelers.value
    }

    travelersLoading.value = true

    try {
      const { data } = await apiClient.get('/travelers', {
        params: { _t: Date.now() },
      })

      const nextTravelers = Array.isArray(data?.data) ? data.data : []
      availableTravelers.value = nextTravelers
        .map((traveler) => mapAvailableTraveler(traveler))
        .filter((traveler) => traveler && typeof traveler === 'object')

      return availableTravelers.value
    } catch {
      if (force) {
        availableTravelers.value = []
      }

      return availableTravelers.value
    } finally {
      travelersLoading.value = false
    }
  }

  async function loadAvailableFabled(options = {}) {
    const { force = false } = options

    if (fabledLoading.value) {
      return availableFabled.value
    }

    if (!force && availableFabled.value.length > 0) {
      return availableFabled.value
    }

    fabledLoading.value = true

    try {
      const { data } = await apiClient.get('/fabled', {
        params: { _t: Date.now() },
      })

      const nextFabled = Array.isArray(data?.data) ? data.data : []
      availableFabled.value = nextFabled
        .map((legend) => mapAvailableFabled(legend))
        .filter((legend) => legend && typeof legend === 'object')

      return availableFabled.value
    } catch {
      if (force) {
        availableFabled.value = []
      }

      return availableFabled.value
    } finally {
      fabledLoading.value = false
    }
  }

  async function updateRoomScriptOnServer(scriptId, scriptVersionId = null) {
    if (scriptUpdating.value || !authStore.isAuthenticated || !isStorytellerUser.value) {
      return null
    }

    const identifier = roomIdentifier.value
    if (!identifier) {
      return null
    }

    const normalizedScriptId = Number(scriptId)
    if (!Number.isInteger(normalizedScriptId) || normalizedScriptId < 1) {
      return null
    }

    scriptUpdating.value = true

    try {
      const { data } = await apiClient.patch(`/rooms/${encodeURIComponent(identifier)}/script`, {
        script_id: normalizedScriptId,
        script_version_id: scriptVersionId === null ? null : Number(scriptVersionId),
      })

      const nextScript = data?.data?.script ?? null
      if (nextScript && typeof nextScript === 'object') {
        roomSeatReminderTokens.value = {}
        applyRoomFabled(data?.data?.fabled)
        applyRoomScript(nextScript)
      }

      return nextScript
    } catch {
      await loadStorytellerInfo()
      return null
    } finally {
      scriptUpdating.value = false
    }
  }

  async function updateRoomFabledOnServer(fabledIds) {
    if (!authStore.isAuthenticated || !isStorytellerUser.value) {
      return null
    }

    const identifier = roomIdentifier.value
    if (!identifier) {
      return null
    }

    const normalizedFabledIds = [...new Set(
      (Array.isArray(fabledIds) ? fabledIds : [])
        .map((value) => Number(value))
        .filter((value) => Number.isInteger(value) && value > 0),
    )]

    try {
      const { data } = await apiClient.patch(`/rooms/${encodeURIComponent(identifier)}/fabled`, {
        fabled_ids: normalizedFabledIds,
      })

      applyRoomFabled(data?.data?.fabled)
      return roomFabled.value
    } catch {
      await loadRoomPresence({ silent: true })
      return null
    }
  }

  async function updateRoomStatusOnServer(nextStatus) {
    if (firstNightUpdating.value || !authStore.isAuthenticated || !isStorytellerUser.value) {
      return {
        ok: false,
        message: '',
      }
    }

    const identifier = roomIdentifier.value
    if (!identifier) {
      return {
        ok: false,
        message: '',
      }
    }

    const normalizedStatus = String(nextStatus ?? '').trim().toLowerCase()
    if (!normalizedStatus) {
      return {
        ok: false,
        message: '',
      }
    }

    firstNightUpdating.value = true

    try {
      const shouldStartFirstNightDirectly = roomStatus.value === 'wait:start' && normalizedStatus === 'night:1'
      const { data } = shouldStartFirstNightDirectly
        ? await apiClient.post(`/rooms/${encodeURIComponent(identifier)}/first-night`)
        : await apiClient.patch(`/rooms/${encodeURIComponent(identifier)}/status`, {
            status: normalizedStatus,
          })
      applyRoomStatus(data?.data?.status ?? normalizedStatus)
      if (data?.data?.game_uuid !== undefined && data?.data?.game_uuid !== null) {
        applyRoomGameUuid(data.data.game_uuid)
      }
      roomSetupOutsiderCount.value = data?.data?.setup_outsider_count ?? null

      return {
        ok: true,
        status: String(data?.data?.status ?? normalizedStatus),
        message: String(data?.message ?? ''),
      }
    } catch (error) {
      const fallbackMessage = 'Не удалось обновить время суток.'
      const message = String(error?.response?.data?.message ?? '').trim() || fallbackMessage
      await loadRoomPresence({ silent: true })

      return {
        ok: false,
        message,
      }
    } finally {
      firstNightUpdating.value = false
    }
  }

  async function updateRoomTimerOnServer({ unit, value, pauseOnNominations }) {
    if (timerUpdating.value || !authStore.isAuthenticated || !isStorytellerUser.value) {
      return null
    }

    const identifier = roomIdentifier.value
    if (!identifier) {
      return null
    }

    const normalizedValue = Number(value)
    if (!Number.isInteger(normalizedValue) || normalizedValue < 1) {
      return null
    }

    const normalizedUnit = String(unit ?? '').trim().toLowerCase() === 'minutes' ? 'minutes' : 'seconds'

    timerUpdating.value = true

    try {
      const { data } = await apiClient.patch(`/rooms/${encodeURIComponent(identifier)}/timer`, {
        unit: normalizedUnit,
        value: normalizedValue,
        pause_on_nominations: Boolean(pauseOnNominations),
      })

      const nextTimer = data?.data?.timer ?? null
      applyRoomTimer(nextTimer)
      return nextTimer
    } catch {
      await loadRoomPresence({ silent: true })
      return null
    } finally {
      timerUpdating.value = false
    }
  }

  async function clearRoomTimerOnServer() {
    if (timerUpdating.value || !authStore.isAuthenticated || !isStorytellerUser.value) {
      return false
    }

    const identifier = roomIdentifier.value
    if (!identifier) {
      return false
    }

    timerUpdating.value = true

    try {
      const { data } = await apiClient.delete(`/rooms/${encodeURIComponent(identifier)}/timer`)
      applyRoomTimer(data?.data?.timer ?? null)
      return true
    } catch {
      await loadRoomPresence({ silent: true })
      return false
    } finally {
      timerUpdating.value = false
    }
  }

  async function updateHandRaisedOnServer(nextHandRaised, options = {}) {
    if (handUpdating.value || !authStore.isAuthenticated) {
      return false
    }

    const identifier = roomIdentifier.value
    if (!identifier) {
      return false
    }

    const currentSeat = String(authStore.user?.table_seat ?? '').trim()
    if (!currentSeat) {
      return false
    }

    handUpdating.value = true

    try {
      const { data } = await apiClient.patch(`/rooms/${encodeURIComponent(identifier)}/hand`, {
        hand_raised: Boolean(nextHandRaised),
        from_nomination: Boolean(options?.fromNomination),
      })

      const nextUser = data?.data ?? null
      if (nextUser?.id) {
        authStore.setUser(nextUser)
        upsertRoomMember({
          id: nextUser.id,
          name: nextUser.name,
          avatar: nextUser.avatar,
          table_seat: nextUser.table_seat,
          hand_raised: nextUser.hand_raised,
        })
      } else {
        const handRaised = Boolean(nextHandRaised)
        authStore.patchUser({ hand_raised: handRaised })
        updateRoomMemberHandRaised(authStore.user?.id, handRaised)
      }

      return true
    } catch {
      await loadRoomPresence({ silent: true })
      return false
    } finally {
      handUpdating.value = false
    }
  }

  async function useDeadVoteOnServer(seatId) {
    if (!authStore.isAuthenticated || !isStorytellerUser.value) {
      return null
    }

    const identifier = roomIdentifier.value
    if (!identifier) {
      return null
    }

    const targetSeatId = Number(seatId)
    if (!Number.isInteger(targetSeatId) || targetSeatId < 1 || targetSeatId > MAX_TABLE_SEAT_ID) {
      return null
    }

    if (deadVoteSyncSeatIds.has(targetSeatId)) {
      return null
    }

    deadVoteSyncSeatIds.add(targetSeatId)

    try {
      const { data } = await apiClient.patch(`/rooms/${encodeURIComponent(identifier)}/dead-vote`, {
        seat_id: targetSeatId,
      })

      const tableStateApplied = applyRoomTableState(data?.data?.table_state)
      if (!tableStateApplied) {
        await loadRoomPresence({ silent: true })
      }

      return data?.data ?? null
    } catch {
      await loadRoomPresence({ silent: true })
      return null
    } finally {
      deadVoteSyncSeatIds.delete(targetSeatId)
    }
  }

  async function toggleDeadVoteOnServer(seatId) {
    if (seatStateUpdating.value || !authStore.isAuthenticated || !isStorytellerUser.value) {
      return null
    }

    const identifier = roomIdentifier.value
    if (!identifier) {
      return null
    }

    const targetSeatId = Number(seatId)
    if (!Number.isInteger(targetSeatId) || targetSeatId < 1 || targetSeatId > MAX_TABLE_SEAT_ID) {
      return null
    }

    if (deadVoteSyncSeatIds.has(targetSeatId)) {
      return null
    }

    deadVoteSyncSeatIds.add(targetSeatId)
    seatStateUpdating.value = true

    try {
      const { data } = await apiClient.patch(`/rooms/${encodeURIComponent(identifier)}/dead-vote/toggle`, {
        seat_id: targetSeatId,
      })

      const tableStateApplied = applyRoomTableState(data?.data?.table_state)
      if (!tableStateApplied) {
        await loadRoomPresence({ silent: true })
      }

      return data?.data ?? null
    } catch {
      await loadRoomPresence({ silent: true })
      return null
    } finally {
      seatStateUpdating.value = false
      deadVoteSyncSeatIds.delete(targetSeatId)
    }
  }

  async function updateTableVote({
    action,
    seatId,
    candidateSeatIds,
    type = roomNomination.value?.type,
  }) {
    const identifier = roomIdentifier.value
    if (!identifier || !authStore.isAuthenticated || nominationUpdating.value || !isTableVote({ type })) return

    nominationUpdating.value = true
    tableVoteError.value = ''
    try {
      const { data } = await apiClient.patch(`/rooms/${encodeURIComponent(identifier)}/${type}-vote`, {
        action,
        seat_id: seatId,
        candidate_seat_ids: candidateSeatIds,
        round_id: roomNomination.value?.round_id,
      })
      if (identifier === roomIdentifier.value) applyRoomNomination(data?.data?.nomination ?? null)
    } catch (error) {
      if (identifier === roomIdentifier.value) {
        tableVoteError.value = error?.response?.data?.message || 'Не удалось обновить голосование.'
      }
    } finally {
      nominationUpdating.value = false
    }
  }

  async function updateRoomNominationOnServer({ nominatorSeatId, nomineeSeatId }) {
    if (nominationUpdating.value || !authStore.isAuthenticated || !isStorytellerUser.value) {
      return null
    }

    const identifier = roomIdentifier.value
    if (!identifier) {
      return null
    }

    const sourceSeatId = Number(nominatorSeatId)
    const targetSeatId = Number(nomineeSeatId)
    if (
      !Number.isInteger(sourceSeatId) ||
      sourceSeatId < 1 ||
      !Number.isInteger(targetSeatId) ||
      targetSeatId < 1
    ) {
      return null
    }

    nominationUpdating.value = true

    try {
      const { data } = await apiClient.patch(`/rooms/${encodeURIComponent(identifier)}/nomination`, {
        nominator_seat_id: sourceSeatId,
        nominee_seat_id: targetSeatId,
      })

      const nextNomination = data?.data?.nomination ?? null
      applyRoomNomination(nextNomination)
      applyRoomMarkedSeatIds(data?.data?.marked_seat_ids, data?.data?.marked_seat_id)
      return nextNomination
    } catch {
      await loadRoomPresence({ silent: true })
      return null
    } finally {
      nominationUpdating.value = false
    }
  }

  async function updateNominationMicrophoneStageOnServer(stage) {
    if (!authStore.isAuthenticated || !isStorytellerUser.value || !roomIdentifier.value) return null
    const { data } = await apiClient.patch(
      `/rooms/${encodeURIComponent(roomIdentifier.value)}/nomination/microphone-stage`,
      { stage },
    )
    const nomination = data?.data?.nomination ?? null
    applyRoomNomination(nomination)
    return nomination
  }

  async function requestVoiceReturnToTableOnServer() {
    if (!authStore.isAuthenticated || !isStorytellerUser.value || !roomIdentifier.value) return false
    await apiClient.post(`/rooms/${encodeURIComponent(roomIdentifier.value)}/voice/return-to-table`)
    return true
  }

  async function startRoomNominationProcessOnServer({ withCountdown, secretBallot, sweepStepMs, sweepTransitionMs } = {}) {
    if (nominationUpdating.value || !authStore.isAuthenticated || !isStorytellerUser.value) {
      return null
    }

    const identifier = roomIdentifier.value
    if (!identifier) {
      return null
    }

    nominationUpdating.value = true

    try {
      const requestPayload = {
        with_countdown: Boolean(withCountdown),
        secret_ballot: Boolean(secretBallot),
      }
      const normalizedSweepStepMs = Math.round(Number(sweepStepMs))
      const normalizedSweepTransitionMs = Math.round(Number(sweepTransitionMs))

      if (Number.isInteger(normalizedSweepStepMs) && normalizedSweepStepMs > 0) {
        requestPayload.sweep_step_ms = normalizedSweepStepMs
      }

      if (Number.isInteger(normalizedSweepTransitionMs) && normalizedSweepTransitionMs >= 0) {
        requestPayload.sweep_transition_ms = normalizedSweepTransitionMs
      }

      const { data } = await apiClient.post(`/rooms/${encodeURIComponent(identifier)}/nomination/start`, {
        ...requestPayload,
      })
      const nextNomination = data?.data?.nomination ?? null
      applyRoomNomination(nextNomination)
      applyRoomMarkedSeatIds(data?.data?.marked_seat_ids, data?.data?.marked_seat_id)
      return nextNomination
    } catch {
      await loadRoomPresence({ silent: true })
      return null
    } finally {
      nominationUpdating.value = false
    }
  }

  async function toggleRoomNominationMarkOnServer() {
    if (nominationUpdating.value || !authStore.isAuthenticated || !isStorytellerUser.value) {
      return null
    }

    const identifier = roomIdentifier.value
    if (!identifier) {
      return null
    }

    nominationUpdating.value = true

    try {
      const { data } = await apiClient.post(`/rooms/${encodeURIComponent(identifier)}/nomination/mark`)
      const nextNomination = data?.data?.nomination ?? null
      applyRoomNomination(nextNomination)
      applyRoomMarkedSeatIds(data?.data?.marked_seat_ids, data?.data?.marked_seat_id)
      return nextNomination
    } catch {
      await loadRoomPresence({ silent: true })
      return null
    } finally {
      nominationUpdating.value = false
    }
  }

  async function toggleRoomSeatMarkOnServer(seatId) {
    if (nominationUpdating.value || !authStore.isAuthenticated || !isStorytellerUser.value) {
      return null
    }

    const identifier = roomIdentifier.value
    if (!identifier) {
      return null
    }

    const targetSeatId = Number(seatId)
    if (!Number.isInteger(targetSeatId) || targetSeatId < 1 || targetSeatId > MAX_TABLE_SEAT_ID) {
      return null
    }

    nominationUpdating.value = true

    try {
      const { data } = await apiClient.patch(`/rooms/${encodeURIComponent(identifier)}/mark-seat`, {
        seat_id: targetSeatId,
      })
      const nextNomination = data?.data?.nomination ?? null
      applyRoomNomination(nextNomination)
      applyRoomMarkedSeatIds(data?.data?.marked_seat_ids, data?.data?.marked_seat_id)
      return data?.data ?? null
    } catch {
      await loadRoomPresence({ silent: true })
      return null
    } finally {
      nominationUpdating.value = false
    }
  }

  async function toggleRoomSeatDeadOnServer(seatId) {
    if (seatStateUpdating.value || !authStore.isAuthenticated || !isStorytellerUser.value) {
      return null
    }

    const identifier = roomIdentifier.value
    if (!identifier) {
      return null
    }

    const targetSeatId = Number(seatId)
    if (!Number.isInteger(targetSeatId) || targetSeatId < 1 || targetSeatId > MAX_TABLE_SEAT_ID) {
      return null
    }

    seatStateUpdating.value = true

    try {
      const { data } = await apiClient.patch(`/rooms/${encodeURIComponent(identifier)}/dead-seat`, {
        seat_id: targetSeatId,
      })

      await refreshRoomModeration()
      const tableStateApplied = applyRoomTableState(data?.data?.table_state)
      if (!tableStateApplied) {
        await loadRoomPresence({ silent: true })
      }

      return data?.data ?? null
    } catch {
      await loadRoomPresence({ silent: true })
      return null
    } finally {
      seatStateUpdating.value = false
    }
  }

  async function clearRoomNominationOnServer() {
    if (nominationUpdating.value || !authStore.isAuthenticated || !isStorytellerUser.value) {
      return false
    }

    const identifier = roomIdentifier.value
    if (!identifier) {
      return false
    }

    nominationUpdating.value = true

    try {
      const { data } = await apiClient.delete(`/rooms/${encodeURIComponent(identifier)}/nomination`)
      applyRoomNomination(null)
      applyRoomMarkedSeatIds(data?.data?.marked_seat_ids, data?.data?.marked_seat_id)
      return true
    } catch {
      await loadRoomPresence({ silent: true })
      return false
    } finally {
      nominationUpdating.value = false
    }
  }

  async function clearRoomGrimoireOnServer() {
    if (nominationUpdating.value || !authStore.isAuthenticated || !isStorytellerUser.value) {
      return false
    }

    const identifier = roomIdentifier.value
    if (!identifier) {
      return false
    }

    nominationUpdating.value = true

    try {
      const { data } = await apiClient.post(`/rooms/${encodeURIComponent(identifier)}/grimoire/clear`)
      const roomPayload = data?.data?.room ?? null
      applyRoomStatus(roomPayload?.status ?? 'wait:start')
      applyRoomGameUuid(roomPayload?.game_uuid)
      const tableStateApplied = applyRoomTableState(roomPayload?.table_state)
      if (!tableStateApplied) {
        applyRoomSeatTokenRoleIds(roomPayload?.seat_token_roles ?? {})
      }
      applyRoomNomination(roomPayload?.nomination ?? null)
      if (!tableStateApplied) {
        applyRoomMarkedSeatIds(roomPayload?.marked_seat_ids, roomPayload?.marked_seat_id)
      }
      emitGrimoireCleared()
      return true
    } catch {
      await loadRoomPresence({ silent: true })
      return false
    } finally {
      nominationUpdating.value = false
    }
  }

  async function leaveSeatOnServer() {
    if (leavingSeat.value || seatUpdating.value || !authStore.isAuthenticated) {
      return false
    }

    const identifier = roomIdentifier.value
    if (!identifier) {
      return false
    }

    const currentSeat = String(authStore.user?.table_seat ?? '').trim()
    if (!currentSeat) {
      return true
    }

    leavingSeat.value = true

    try {
      const { data } = await apiClient.post(`/rooms/${encodeURIComponent(identifier)}/seat/leave`)
      const nextUser = data?.data ?? null

      if (nextUser?.id) {
        authStore.setUser(nextUser)
        upsertRoomMember({
          id: nextUser.id,
          name: nextUser.name,
          avatar: nextUser.avatar,
          table_seat: nextUser.table_seat,
          hand_raised: nextUser.hand_raised,
        })
      } else {
        authStore.patchUser({
          table_seat: null,
          hand_raised: false,
        })
      }

      return true
    } catch {
      await loadRoomPresence({ silent: true })
      return false
    } finally {
      leavingSeat.value = false
    }
  }

  async function leaveRoomOnServer() {
    if (leftRoomSynced.value || leavingRoom.value) return
    if (!authStore.isAuthenticated) {
      leftRoomSynced.value = true
      return
    }

    const identifier = roomIdentifier.value
    if (!identifier) {
      leftRoomSynced.value = true
      return
    }

    leavingRoom.value = true

    try {
      const { data } = await apiClient.post(`/rooms/${encodeURIComponent(identifier)}/leave`)
      const nextUser = data?.data ?? null

      if (nextUser?.id) {
        authStore.setUser(nextUser)
      } else {
        authStore.patchUser({
          room_id: null,
          table_seat: null,
          hand_raised: false,
        })
      }
    } catch {
      authStore.patchUser({
        room_id: null,
        table_seat: null,
        hand_raised: false,
      })
    } finally {
      leavingRoom.value = false
      leftRoomSynced.value = true
      applyRoomTimer(null)
      applyRoomGameUuid('', { notify: false })
      applyRoomFabled([])
      roomSeatTokenRoleIdsRaw.value = {}
      applyRoomSeatTokenRoleIds({})
      applyRoomNomination(null)
      applyRoomMembers([])
      roomPresenceRoomId.value = null
      roomDeadSeatIds.value = []
      roomDeadVoteUsedSeatIds.value = []
    }
  }

  watch(
    () => [isStorytellerUser.value, String(authStore.user?.table_seat ?? '').trim()],
    ([isStoryteller], [wasStoryteller] = []) => {
      if (wasStoryteller && !isStoryteller) {
        roomSeatReminderTokens.value = {}
        roomSetupOutsiderCount.value = null
      }
      refreshVisibleRoomSeatTokenRoleIds()
    },
    { immediate: true },
  )

  return {
    roomMembers,
    storytellers,
    roomModeration,
    moderateRoomMember,
    answerStorytellerInvitation,
    updateSharedStorytellerState,
    refreshRoomModeration,
    roomSeatIds,
    roomSeatTokenRoleIds,
    roomSeatRoleAlignments,
    seatUpdating,
    seatStateUpdating,
    handUpdating,
    nominationUpdating,
    chairsUpdating,
    seatSwapError,
    scriptsLoading,
    scriptUpdating,
    firstNightUpdating,
    seatTokenRolesUpdating,
    timerUpdating,
    isPresenceLoading,
    storytellerName,
    storytellerAvatar,
    roomScript,
    roomScriptRoles,
    roomScriptReminderRoles,
    roomScriptImageFailed,
    roomTimer,
    roomNomination,
    roomRoleDeal,
    tableVoteError,
    roomMarkedSeatIds,
    roomDeadSeatIds,
    roomDeadVoteUsedSeatIds,
    roomBansheeAbilitySeatIds,
    roomSeatReminderTokens,
    roomGrimoireRolesRevealed,
    roomSetupOutsiderCount,
    roomGrimoireRevealedSeatIds,
    roomVictoryPresentationDismissed,
    roomNightInfoSeatIds,
    roomFabled,
    roomStatus,
    roomGameUuid,
    roomTimerDisplaySeconds,
    roomTimerFormatted,
    availableScripts,
    favoriteScripts,
    availableTravelers,
    availableFabled,
    isStorytellerUser,
    isSpectatorUser,
    handleStorytellerAvatarError,
    handleRoomScriptImageError,
    loadStorytellerInfo,
    loadRoomPresence,
    startRoomPresencePolling,
    stopRoomPresencePolling,
    clearRoomPresenceChannel,
    loadAvailableScripts,
    loadAvailableTravelers,
    loadAvailableFabled,
    updateRoomScriptOnServer,
    updateRoomFabledOnServer,
    updateRoomStatusOnServer,
    updateRoomTimerOnServer,
    clearRoomTimerOnServer,
    updateRoomNominationOnServer,
    updateNominationMicrophoneStageOnServer,
    requestVoiceReturnToTableOnServer,
    updateTableVote,
    startRoomNominationProcessOnServer,
    toggleRoomNominationMarkOnServer,
    toggleRoomSeatMarkOnServer,
    toggleRoomSeatDeadOnServer,
    clearRoomNominationOnServer,
    clearRoomGrimoireOnServer,
    updateHandRaisedOnServer,
    useDeadVoteOnServer,
    toggleDeadVoteOnServer,
    updateRoomSeatIdsOnServer,
    swapRoomSeatPlayersOnServer,
    updateRoomSeatTokenRolesOnServer,
    updateRoomSeatReminderTokensOnServer,
    markRoomNightInfoSeatId,
    takeSeat,
    leaveSeatOnServer,
    leaveRoomOnServer,
  }
}
