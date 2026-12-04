<script setup>
import { formatRoomStatus, parseRoomDayNightStatus } from '@/features/play/roomStatus'
import { getNightWakeOrder, isLilMonstaDemonReminder } from '@/features/play/constants/lilMonsta'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { storeToRefs } from 'pinia'
import { showRoomAccessNotice } from '@/stores/roomAccessNotice'
import apiClient from '@/lib/api'
import { playAudioElementWithVolume } from '@/lib/sound'
import incomingCallSound from '@/assets/sound/nice-melodic-sound.wav'
import { getTableSeatNumber } from '@/lib/tableSeatNumber'
import {
  ensureRealtimeConnection,
  ensureRoomPresenceChannel,
  leaveRoomPresenceChannel,
  ensureUserChatChannel,
  leaveUserChatChannel,
  ensureUserNightInfoChannel,
  leaveUserNightInfoChannel,
} from '@/realtime'
import { useAuthStore } from '@/stores/auth'
import { HOTKEY_ACTION_IDS, useSettingsStore } from '@/stores/settings'
import { usePlayTableStore } from '@/stores/playTable'
import defaultAvatarImage from '@/assets/image/avatar.png'
import RoleSelectModal from '@/components/RoleSelectModal.vue'
import SettingsModal from '@/components/SettingsModal.vue'
import VoiceLevelBar from '@/components/VoiceLevelBar.vue'
import TableMediaTrack from '@/components/TableMediaTrack.vue'
import { useTableMedia } from '@/features/play/useTableMedia'
import VoiceSpoiler from '@/components/VoiceSpoiler.vue'
import ChatSpoiler from '@/components/ChatSpoiler.vue'
import BluffsSpoiler from '@/components/BluffsSpoiler.vue'
import LegendsSpoiler from '@/components/LegendsSpoiler.vue'
import GameTable from '@/components/GameTable.vue'
import TableContextMenu from '@/components/TableContextMenu.vue'
import HandRaiseIcon from '@/components/HandRaiseIcon.vue'
import AppNotification from '@/components/AppNotification.vue'
import GrimoireAccess from '@/components/GrimoireAccess.vue'
import ParticipantsModal from '@/components/ParticipantsModal.vue'
import ScriptSelectModal from '@/components/ScriptSelectModal.vue'
import ScriptRolesModal from '@/components/ScriptRolesModal.vue'
import TimerModal from '@/components/TimerModal.vue'
import RoleDealModal from '@/components/RoleDealModal.vue'
import AnimatedContent from '@/components/AnimatedContent.vue'
import LeaveGameConfirmModal from '@/components/LeaveGameConfirmModal.vue'
import TimeOfDayModal from '@/components/TimeOfDayModal.vue'
import WakeInfoModal from '@/components/WakeInfoModal.vue'
import NightInfoExchangeModal from '@/components/NightInfoExchangeModal.vue'
import NightGrimoireModal from '@/components/NightGrimoireModal.vue'
import FabledSelectModal from '@/components/FabledSelectModal.vue'
import ReminderTokensModal from '@/components/ReminderTokensModal.vue'
import { usePlayUiState } from '@/features/play/usePlayUiState'
import { usePlayChat } from '@/features/play/usePlayChat'
import { usePlayBluffs } from '@/features/play/usePlayBluffs'
import { usePlayLegends } from '@/features/play/usePlayLegends'
import { usePlayRoom } from '@/features/play/usePlayRoom'
import { useSeatTokenRoles } from '@/features/play/useSeatTokenRoles'
import { getNightInfoHints } from '@/features/play/nightInfoHints'

const playStore = usePlayTableStore()
const router = useRouter()
const route = useRoute()
const authStore = useAuthStore()
const settingsStore = useSettingsStore()
const { rooms, tableSeatIds } = storeToRefs(playStore)
const {
  hotkeys: settingsHotkeys,
  nominationSweepTransitionMs,
  nominationSweepHoldMs,
} = storeToRefs(settingsStore)
let appendRoomEventMessage = () => {}
let appendRoomCommonMessage = () => {}
let appendRoomPrivateMessage = () => {}
let clearChatStateHandler = () => {}
let clearAllSeatTokenRolesHandler = () => {}
let clearAllBluffsHandler = () => {}

const roomIdentifier = computed(() => String(route.params.identifier ?? '').trim())
const localSeatReminderTokens = ref({})
const localGrimoireRoles = ref({})
const localReminderStorageKey = computed(() => {
  const userId = Number(authStore.user?.id ?? 0)
  return roomIdentifier.value && userId > 0
    ? `botc:local-reminders:${roomIdentifier.value}:${userId}`
    : ''
})
const localRoleAlignmentStorageKey = computed(() => {
  const userId = Number(authStore.user?.id ?? 0)
  return roomIdentifier.value && userId > 0
    ? `botc:role-alignments:${roomIdentifier.value}:${userId}`
    : ''
})
const localRoleAlignmentOverrides = ref({})
const roleDealError = ref('')
const roleDealSubmitting = ref(false)
const grimoireError = ref('')
const playMenuTab = ref('game')
const leaveConfirmOpen = ref(false)
const leaveConfirmSubmitting = ref(false)
const clearGrimoireConfirmOpen = ref(false)
const clearGrimoireConfirmSubmitting = ref(false)
const pendingScriptSelection = ref(null)
const scriptChangeConfirmOpen = ref(false)
const scriptChangeConfirmSubmitting = ref(false)
const timeOfDayStatusMessage = ref('')
const wakeInfoModalOpen = ref(false)
const wakeInfoModalRef = ref(null)
const wakeInfoSeatId = ref(null)
const wakeInfoSeatPickerActive = ref(false)
const storytellerPendingNightRepliesBySeatId = ref({})
const nightInfoHistoryBySeatId = ref({})
const storytellerNightReplyModalOpen = ref(false)
const storytellerNightReplyModalRef = ref(null)
const storytellerNightReplyCurrent = ref(null)
const storytellerNightReplySeatPickerActive = ref(false)
const storytellerNightReplySubmitting = ref(false)
const nightGrimoireModalOpen = ref(false)
const nightGrimoireSnapshot = ref(null)
const incomingNightInfoModalOpen = ref(false)
const incomingNightInfoModalRef = ref(null)
const incomingNightInfoSeatPickerActive = ref(false)
const incomingNightInfoQueue = ref([])
const incomingNightInfoCurrent = ref(null)
const incomingNightInfoSubmitting = ref(false)
const reminderTokensModalOpen = ref(false)
const reminderTokensSeatId = ref(null)
const reminderTokensSubmitting = ref(false)

function normalizeLocalReminderTokens(value) {
  if (!value || typeof value !== 'object' || Array.isArray(value)) return {}

  return Object.fromEntries(Object.entries(value).map(([seatId, tokens]) => {
    const normalizedSeatId = Number(seatId)
    if (!Number.isInteger(normalizedSeatId) || normalizedSeatId < 1 || !Array.isArray(tokens)) {
      return [seatId, []]
    }

    const tokenById = new Map()
    tokens.forEach((token, index) => {
      const label = String(typeof token === 'string' ? token : token?.label ?? '').trim().slice(0, 60)
      if (!label) return
      const roleId = typeof token === 'string' ? null : String(token?.role_id ?? '').trim() || null
      const ownerId = roleId ?? `custom:${label}`
      const id = typeof token === 'string'
        ? `legacy:${label}`
        : String(token?.id ?? '').trim() || `${ownerId}:${index}`
      tokenById.set(id, { id, label, role_id: roleId })
    })

    return [String(normalizedSeatId), [...tokenById.values()]]
  }).filter(([, tokens]) => tokens.length > 0))
}

function isRepeatableAlignmentReminderToken(token) {
  const id = typeof token === 'object' && token ? String(token.id ?? '').trim().toLowerCase() : ''
  const label = String(typeof token === 'string' ? token : token?.label ?? '').trim().toLocaleLowerCase('ru')
  return id === 'global:good' || id === 'global:evil' || label === 'добро' || label === 'зло'
}

watch(localReminderStorageKey, (storageKey) => {
  localSeatReminderTokens.value = {}
  if (!storageKey || typeof window === 'undefined') return

  try {
    const savedTokens = window.localStorage.getItem(storageKey)
    localSeatReminderTokens.value = savedTokens
      ? normalizeLocalReminderTokens(JSON.parse(savedTokens))
      : {}
  } catch {
    localSeatReminderTokens.value = {}
  }
}, { immediate: true })

watch([localReminderStorageKey, localSeatReminderTokens], ([storageKey, tokens]) => {
  if (!storageKey || typeof window === 'undefined') return
  try {
    window.localStorage.setItem(storageKey, JSON.stringify(tokens))
  } catch {
    // Local reminder storage is optional when browser storage is unavailable.
  }
}, { deep: true })

function normalizeRoleAlignmentOverrides(value) {
  if (!value || typeof value !== 'object' || Array.isArray(value)) return {}

  return Object.fromEntries(Object.entries(value).flatMap(([seatKey, entry]) => {
    const seatId = Number(seatKey)
    const roleId = String(entry?.roleId ?? '').trim().toLowerCase()
    const alignment = String(entry?.alignment ?? '').trim().toLowerCase()
    if (!Number.isInteger(seatId) || seatId < 1 || !roleId || !['neutral', 'good', 'evil'].includes(alignment)) return []
    return [[String(seatId), { roleId, alignment }]]
  }))
}

watch(localRoleAlignmentStorageKey, (storageKey) => {
  localRoleAlignmentOverrides.value = {}
  if (!storageKey || typeof window === 'undefined') return

  try {
    const savedOverrides = window.localStorage.getItem(storageKey)
    localRoleAlignmentOverrides.value = savedOverrides
      ? normalizeRoleAlignmentOverrides(JSON.parse(savedOverrides))
      : {}
  } catch {
    localRoleAlignmentOverrides.value = {}
  }
}, { immediate: true })

watch([localRoleAlignmentStorageKey, localRoleAlignmentOverrides], ([storageKey, overrides]) => {
  if (!storageKey || typeof window === 'undefined') return
  try {
    window.localStorage.setItem(storageKey, JSON.stringify(overrides))
  } catch {
    // Local role alignment overrides are optional when browser storage is unavailable.
  }
}, { deep: true })

const {
  voiceOpen,
  chatOpen,
  bluffsOpen,
  legendsOpen,
  playNavOpen,
  settingsModalOpen,
  participantsModalOpen,
  seatSettingsActive,
  scriptSelectModalOpen,
  timerModalOpen,
  scriptRolesModalOpen,
  roleDealModalOpen,
  timeOfDayModalOpen,
  toggleLeftSpoiler,
  openSettingsModal,
  openParticipantsModal,
  toggleSeatSettings,
  openScriptSelectModal,
  openTimerModal,
  openScriptRolesModal,
  openRoleDealModal,
  openTimeOfDayModal,
} = usePlayUiState()

const {
  roomMembers,
  storytellers,
  storytellerName,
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
  chairsUpdating,
  seatSwapError,
  scriptsLoading,
  scriptUpdating,
  firstNightUpdating,
  seatTokenRolesUpdating,
  timerUpdating,
  nominationUpdating,
  isPresenceLoading,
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
  roomFabled,
} = usePlayRoom({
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
  onEventMessage: (message) => appendRoomEventMessage(message),
  onCommonMessage: (message, meta) => appendRoomCommonMessage(message, meta),
  onPrivateMessage: (message, meta) => appendRoomPrivateMessage(message, meta),
  onNightInfo: handleIncomingNightInfo,
  onRoomRemoved: (reason) => {
    showRoomAccessNotice(reason)
    return router.replace({ name: 'games-search' })
  },
  onReturnToTable: returnToMainVoiceChannel,
  onVoiceCall: handleVoiceCall,
  onGrimoireCleared: () => {
    localRoleAlignmentOverrides.value = {}
    clearAllSeatTokenRolesHandler()
    clearAllBluffsHandler()
  },
  onGameUuidChanged: () => {
    clearChatStateHandler()
    clearAllNightInfoUiState()
  },
})

watch(() => Boolean(roomNomination.value && !roomNomination.value.closed), (isActive, wasActive) => {
  if (isActive && !wasActive) returnToMainVoiceChannel()
})

async function handleReturnEveryoneToTable() {
  try {
    await requestVoiceReturnToTableOnServer()
    returnToMainVoiceChannel()
    playNavOpen.value = false
  } catch (error) {
    seatNotice.value = error?.response?.data?.message || 'Не удалось вернуть участников за главный стол.'
    seatNoticeKey.value++
  }
}

let lastObservedScriptId = null
watch(() => Number(roomScript.value?.id ?? 0), (scriptId) => {
  if (!scriptId) return
  if (lastObservedScriptId === null) {
    lastObservedScriptId = scriptId
    return
  }
  if (lastObservedScriptId === scriptId) return

  lastObservedScriptId = scriptId
  localSeatReminderTokens.value = {}
})

const storytellerUserId = computed(() => storytellers.value[0]?.id ?? 0)
const storytellerGroups = computed(() => {
  const members = storytellers.value
  if (members.length <= 2) {
    return [{ className: 'storytellers-primary', members }]
  }

  return [
    { className: 'storytellers-primary', members: members.slice(0, 1) },
    { className: 'storytellers-cohosts', members: members.slice(1) },
  ]
})
const grimoireRevealOpen = computed(() => Boolean(roomModeration.value?.storyteller_state?.grimoire_open))
const storytellerInvitation = computed(() => roomModeration.value?.invitation ?? null)
const moderationBusy = ref(false)
const moderationError = ref('')
const storytellerMenu = ref(null)
const storytellerMenuRef = ref(null)
const storytellerMenuError = ref('')
const storytellerContactActions = [
  { key: 'call', label: 'Позвонить', shortcutLabel: 'Позвонить', icon: 'ri-phone-line' },
  { key: 'message', label: 'Написать сообщение', shortcutLabel: 'Сообщение', icon: 'ri-chat-1-line' },
]
const removeStorytellerAction = { key: 'remove-storyteller', label: 'Убрать рассказчика', icon: 'ri-user-unfollow-line', danger: true }
const invitationBusy = ref(false)
const invitationError = ref('')
const grimoireAccess = ref(null)
const spectatorGrimoire = ref({})
const hasGrimoireAccess = computed(() => isSpectatorUser.value && spectatorGrimoire.value.granted === true)
const seatNotice = ref('')
const seatNoticeKey = ref(0)

async function handleTakeSeat(seatId) {
  seatNotice.value = ''
  const message = hasGrimoireAccess.value
    ? 'До очистки гримуара нельзя занимать место.'
    : await takeSeat(seatId)
  if (message) {
    seatNotice.value = message
    seatNoticeKey.value++
  }
}

const sharedGrimoireRoles = computed(() => Object.fromEntries(
  Object.entries(spectatorGrimoire.value.roles ?? {}).map(([id, code]) => [
    id, roomScriptRoles.value.find(role => role.id === code),
  ]).filter(([, role]) => role),
))
const sharedGrimoireReminders = computed(() => Object.fromEntries(
  (spectatorGrimoire.value.seats ?? []).map(seat => [
    Number(String(seat.id).replace('seat-', '')), seat.reminder_tokens ?? [],
  ]),
))


async function handleRoomModeration(userId, action) {
  if (moderationBusy.value) return
  moderationBusy.value = true
  moderationError.value = ''
  try {
    if (action.startsWith('grimoire-')) {
      const { data } = await apiClient.post('/rooms/' + encodeURIComponent(roomIdentifier.value) + '/grimoire-access', {
        action: action.slice(9), user_id: userId,
      })
      spectatorGrimoire.value = data.data
    } else {
      await moderateRoomMember(userId, action)
    }
  } catch (error) {
    moderationError.value = error.response?.data?.message || 'Не удалось выполнить действие.'
  } finally {
    moderationBusy.value = false
  }
}

async function handleStorytellerInvitation(accepted) {
  const invitation = storytellerInvitation.value
  if (!invitation || invitationBusy.value) return
  invitationBusy.value = true
  invitationError.value = ''
  try {
    await answerStorytellerInvitation(invitation.id, accepted)
  } catch (error) {
    invitationError.value = error.response?.data?.message || 'Не удалось ответить на приглашение.'
    if (error.response?.status === 409) await refreshRoomModeration()
  } finally {
    invitationBusy.value = false
  }
}

const allowedPeerPrivateUserIdsRef = ref([])

const {
  activeChatTab,
  chatDraft,
  chatTabs,
  hasUnreadChats,
  currentChatMessages,
  canWriteToActiveChat,
  selectChatTab,
  openPrivateConversation,
  sendChatMessage,
  clearChatState,
  pushExternalEventMessage,
  pushExternalCommonMessage,
  pushExternalPrivateMessage,
} = usePlayChat({
  isChatOpen: chatOpen,
  isStorytellerUser,
  isSpectatorUser,
  storytellerName,
  spectatorGrimoire,
  storytellerIds: computed(() => storytellers.value.map(member => member.id)),
  storytellerUserId,
  currentUserId: computed(() => Number(authStore.user?.id ?? 0) || 0),
  roomMembers,
  allowedPeerPrivateUserIds: allowedPeerPrivateUserIdsRef,
  sendCommonMessageRequest: async ({ text, channel }) => {
    const identifier = roomIdentifier.value
    if (!identifier) {
      return null
    }

    const { data } = await apiClient.post(`/rooms/${encodeURIComponent(identifier)}/messages/${channel}`, { text })
    return data?.data ?? null
  },
  sendStorytellerMessageRequest: async ({ text }) => {
    const identifier = roomIdentifier.value
    if (!identifier) {
      return null
    }

    const { data } = await apiClient.post(`/rooms/${encodeURIComponent(identifier)}/messages/storyteller`, { text })
    return data?.data ?? null
  },
  sendPrivateMessageRequest: async ({ recipientId, text }) => {
    const identifier = roomIdentifier.value
    if (!identifier) {
      return null
    }

    const { data } = await apiClient.post(`/rooms/${encodeURIComponent(identifier)}/messages/private`, {
      recipient_id: recipientId,
      text,
    })
    return data?.data ?? null
  },
})
watch(
  [roomIdentifier, roomGameUuid, isSpectatorUser, isStorytellerUser, activeChatTab],
  async ([identifier, , spectator, storyteller, tab], previous, onCleanup) => {
    if (!identifier || (!spectator && !storyteller) || tab !== 'spectators') return
    let current = true
    onCleanup(() => { current = false })
    try {
      const { data } = await apiClient.get(`/rooms/${encodeURIComponent(identifier)}/messages/spectators`)
      if (current) data.data.forEach(message => pushExternalCommonMessage(message, { source: 'sync' }))
    } catch {
      // Opening the tab again retries the history request.
    }
  },
)
appendRoomEventMessage = pushExternalEventMessage
appendRoomCommonMessage = pushExternalCommonMessage
appendRoomPrivateMessage = pushExternalPrivateMessage
clearChatStateHandler = clearChatState

const {
  roleModalOpen,
  activeBluffSlot,
  selectedRoleId,
  bluffRoleIds,
  bluffDisplaySlots,
  openRoleSelect,
  closeRoleSelect,
  selectBluffRole,
  clearBluffRole,
  setBluffRoles,
  clearBluffs,
} = usePlayBluffs(roomScriptRoles, { roomIdentifier })
clearAllBluffsHandler = clearBluffs

watch(() => roomModeration.value?.storyteller_state?.bluff_role_ids, (roleIds) => {
  if (isStorytellerUser.value && Array.isArray(roleIds)) setBluffRoles(roleIds)
})

async function saveBluffRoles(roleIds) {
  if (!isStorytellerUser.value) {
    setBluffRoles(roleIds)
    return
  }

  try {
    await updateSharedStorytellerState({ bluff_role_ids: roleIds })
  } catch {
    bluffError.value = 'Не удалось сохранить блефы.'
  }
}

const bluffError = ref('')

async function changeBluffRole(roleId) {
  const slot = activeBluffSlot.value
  if (slot === null) return
  if (!isStorytellerUser.value) {
    if (roleId === null) clearBluffRole()
    else selectBluffRole(roleId)
    return
  }

  bluffError.value = ''
  try {
    await updateSharedStorytellerState({
      bluff_slot: slot,
      bluff_role_id: roleId,
      bluff_role_ids: bluffRoleIds.value,
    })
    closeRoleSelect()
  } catch {
    bluffError.value = 'Не удалось сохранить блеф.'
  }
}


const {
  legendsModalOpen,
  legendsUpdating,
  selectedLegendIds,
  selectedLegends,
  legendDisplaySlots,
  openLegendsModal,
  closeLegendsModal,
  toggleLegendSelection,
  removeLegendSelection,
} = usePlayLegends(availableFabled, roomFabled, {
  updateLegendIds: updateRoomFabledOnServer,
})

function isGardenerLegend(legend) {
  if (!legend || typeof legend !== 'object') {
    return false
  }

  const normalizedName = String(legend.name ?? '').trim().toLowerCase()
  const normalizedImage = String(legend.image ?? '').trim().toLowerCase()
  return normalizedName === 'садовник'
    || normalizedName === 'gardener'
    || normalizedImage.includes('/gardener.')
    || normalizedImage.endsWith('gardener.webp')
}

function isPopeLegend(legend) {
  if (!legend || typeof legend !== 'object') {
    return false
  }

  const normalizedName = String(legend.name ?? '').trim().toLowerCase()
  const normalizedImage = String(legend.image ?? '').trim().toLowerCase()
  return normalizedName === 'папа'
    || normalizedName === 'pope'
    || normalizedImage.includes('/pope.')
    || normalizedImage.endsWith('pope.webp')
}

function isTorLegend(legend) {
  if (!legend || typeof legend !== 'object') {
    return false
  }

  const normalizedName = String(legend.name ?? '').trim().toLowerCase()
  const normalizedImage = String(legend.image ?? '').trim().toLowerCase()
  return normalizedName === 'тор'
    || normalizedName === 'tor'
    || normalizedImage.includes('/tor.')
    || normalizedImage.endsWith('tor.webp')
}

const isGardenerLegendActive = computed(() => roomFabled.value.some((legend) => isGardenerLegend(legend)))
const isPopeLegendActive = computed(() => roomFabled.value.some((legend) => isPopeLegend(legend)))
const isTorLegendActive = computed(() => roomFabled.value.some((legend) => isTorLegend(legend)))
const gardenerLegendIds = computed(() =>
  roomFabled.value
    .filter((legend) => isGardenerLegend(legend))
    .map((legend) => Number(legend.id))
    .filter((legendId) => Number.isInteger(legendId) && legendId > 0),
)
const fiddlerLegendId = computed(() => {
  const fiddler = roomFabled.value.find((legend) => {
    const name = String(legend.name ?? '').trim().toLowerCase()
    const image = String(legend.image ?? '').toLowerCase()
    return ['скрипач', 'fiddler'].includes(name) || /(?:^|\/)fiddler\./.test(image)
  })
  return fiddler ? Number(fiddler.id) : null
})

const {
  seatTokenRolesBySeatId,
  seatTokenRoleModalOpen,
  activeSeatTokenSeatId,
  selectedSeatTokenRoleId,
  seatTokenRoleModalTitle,
  openSeatTokenRoleModal,
  closeSeatTokenRoleModal,
  setSeatTokenRoleForActiveSeat,
  clearSeatTokenRoleForActiveSeat,
  clearAllSeatTokenRoles,
} = useSeatTokenRoles({
  tableSeatIds,
  roomIdentifier: computed(() => isSpectatorUser.value
    ? `${roomIdentifier.value}:spectator:${authStore.user?.id}`
    : roomIdentifier.value),
  roles: roomScriptRoles,
  travelers: availableTravelers,
  fallbackSeatRoleIds: roomSeatTokenRoleIds,
  useSharedRoles: isStorytellerUser,
})
clearAllSeatTokenRolesHandler = clearAllSeatTokenRoles

function buildDimmedSeatRoleIds(activeSeatId) {
  const normalizedActiveSeatId = Number(activeSeatId)

  return Object.entries(roomSeatTokenRoleIds.value ?? {})
    .filter(([seatKey, roleId]) => {
      const seatId = Number(seatKey)
      if (!Number.isInteger(seatId) || seatId < 1) {
        return false
      }

      if (Number.isInteger(normalizedActiveSeatId) && seatId === normalizedActiveSeatId) {
        return false
      }

      return String(roleId ?? '').trim().length > 0
    })
    .map(([, roleId]) => String(roleId ?? '').trim())
    .filter((roleId) => roleId.length > 0)
}

const seatTokenRoleModalDimmedRoleIds = computed(() => buildDimmedSeatRoleIds(activeSeatTokenSeatId.value))
const storytellerSeatRoleModalDimmedRoleIds = computed(() => buildDimmedSeatRoleIds(storytellerSeatRoleSeatId.value))

const storytellerSeatRoleModalOpen = ref(false)
const storytellerSeatRoleSeatId = ref(null)
const storytellerSeatRoleModalTitle = computed(() => {
  const seatId = Number(storytellerSeatRoleSeatId.value ?? 0)
  if (!Number.isInteger(seatId) || seatId < 1) {
    return 'Установить роль для места'
  }

  return `Установить роль для места ${getTableSeatNumber(tableSeatIds.value, seatId)}`
})
const storytellerSeatRoleSelectedId = computed(() => {
  const seatId = Number(storytellerSeatRoleSeatId.value ?? 0)
  if (!Number.isInteger(seatId) || seatId < 1) {
    return null
  }

  const roleId = roomSeatTokenRoleIds.value?.[seatId]
  const normalizedRoleId = String(roleId ?? '').trim()
  return normalizedRoleId.length > 0 ? normalizedRoleId : null
})

function openStorytellerSeatRoleModal(seatId) {
  if (!isStorytellerUser.value) {
    return
  }

  const normalizedSeatId = Number(seatId)
  if (!Number.isInteger(normalizedSeatId) || normalizedSeatId < 1) {
    return
  }

  void loadAvailableTravelers()
  closeSeatTokenRoleModal()
  storytellerSeatRoleSeatId.value = normalizedSeatId
  storytellerSeatRoleModalOpen.value = true
}

function closeStorytellerSeatRoleModal() {
  if (seatTokenRolesUpdating.value) {
    return
  }

  storytellerSeatRoleModalOpen.value = false
  storytellerSeatRoleSeatId.value = null
}

async function assignStorytellerSeatRole(roleId) {
  if (!isStorytellerUser.value) {
    return
  }

  const seatId = Number(storytellerSeatRoleSeatId.value ?? 0)
  if (!Number.isInteger(seatId) || seatId < 1) {
    return
  }

  const normalizedRoleId = String(roleId ?? '').trim()
  if (!normalizedRoleId) {
    return
  }

  const nextSeatRoleMap = { ...(roomSeatTokenRoleIds.value ?? {}) }
  nextSeatRoleMap[seatId] = normalizedRoleId

  const shouldKeepAssignedRoleHidden = isTorLegendActive.value
    || (isGardenerLegendActive.value && isWaitStartStatus.value)

  const updatedSeatRoleMap = await updateRoomSeatTokenRolesOnServer(nextSeatRoleMap, {
    changedSeatIds: [seatId],
    revealSeatIds: shouldKeepAssignedRoleHidden ? [] : [seatId],
    hiddenSeatIds: shouldKeepAssignedRoleHidden ? [seatId] : [],
  })
  if (updatedSeatRoleMap && typeof updatedSeatRoleMap === 'object') {
    closeStorytellerSeatRoleModal()
  }
}

async function clearStorytellerSeatRole() {
  if (!isStorytellerUser.value) {
    return
  }

  const seatId = Number(storytellerSeatRoleSeatId.value ?? 0)
  if (!Number.isInteger(seatId) || seatId < 1) {
    return
  }

  const nextSeatRoleMap = { ...(roomSeatTokenRoleIds.value ?? {}) }
  delete nextSeatRoleMap[seatId]

  const updatedSeatRoleMap = await updateRoomSeatTokenRolesOnServer(nextSeatRoleMap, { changedSeatIds: [seatId] })
  if (updatedSeatRoleMap && typeof updatedSeatRoleMap === 'object') {
    closeStorytellerSeatRoleModal()
  }
}

const {
  cameras, audioTracks, voiceLevels, roomUsers: voiceRoomUsersById, participantAudioStates, selectedChannel, cameraEnabled,
  microphoneEnabled, speakerEnabled, audioBlocked, voiceBusy, cameraBusy, cameraConnecting, nominationMicForcedMute, mayPublishVoice,
  selectChannel, toggleCamera, toggleMicrophone, toggleSpeaker, setNominationMicMuted,
} = useTableMedia(roomIdentifier, isSpectatorUser, (message) => {
  seatNotice.value = message
  seatNoticeKey.value++
})
const voiceChannels = computed(() => isSpectatorUser.value ? [] : rooms.value)
const inVoiceChannel = computed(() => Boolean(selectedChannel.value && selectedChannel.value !== 'table'))
function returnToMainVoiceChannel() {
  if (!inVoiceChannel.value) return
  void selectChannel('table')
}
const mayJoinCalls = computed(() => isStorytellerUser.value || hasGrimoireAccess.value)
const privateCallMembers = ref({})
watch([roomIdentifier, mayJoinCalls, selectedChannel], ([identifier, allowed], _, onCleanup) => {
  privateCallMembers.value = {}
  if (!identifier || !allowed) return
  const controller = new AbortController()
  let timer
  async function refreshCalls() {
    try {
      const { data } = await apiClient.get(`/rooms/${encodeURIComponent(identifier)}/calls/private`, { signal: controller.signal })
      if (!controller.signal.aborted) privateCallMembers.value = data.calls ?? {}
    } catch {
      if (!controller.signal.aborted) privateCallMembers.value = {}
    } finally {
      if (!controller.signal.aborted) timer = setTimeout(refreshCalls, 2000)
    }
  }
  void refreshCalls()
  onCleanup(() => {
    controller.abort()
    clearTimeout(timer)
  })
}, { immediate: true })
const displayedVoiceRooms = computed(() => ({
  ...voiceRoomUsersById.value,
  ...(mayJoinCalls.value ? privateCallMembers.value : {}),
}))
const activeCallIds = computed(() => Object.keys(displayedVoiceRooms.value)
  .filter(id => id.startsWith('call-'))
  .sort())
const voiceDisplayUsersById = computed(() => Object.fromEntries(
  [...voiceChannels.value.map(channel => channel.id), ...activeCallIds.value].map(id => {
    const channelUserIds = new Set((displayedVoiceRooms.value[id] ?? []).map(String))
    const users = roomMembers.value
      .filter(member => channelUserIds.has(String(member.id)))
      .filter(member => id.startsWith('call-') || Boolean(String(member.table_seat ?? '').trim()))
      .map(member => {
        const seatId = Number(String(member.table_seat ?? '').match(/\d+/)?.[0] ?? 0)
        const role = displayedGrimoireSeatTokenRoles.value?.[seatId]
        const override = localRoleAlignmentOverrides.value?.[seatId]
        const alignment = override?.roleId === String(role?.id ?? role?.code ?? '').toLowerCase()
          ? override.alignment
          : role ? roleDefaultAlignment(role) : ''
        return {
          id: member.id,
          name: member.name,
          avatar: member.avatar,
          color: member.table_seat === 'storyteller'
            ? 'var(--color-gold, #d6aa52)'
            : alignment === 'good'
              ? 'var(--color-good, #5ca9ef)'
              : alignment === 'evil'
                ? 'var(--color-evil, #ef6b70)'
                : '',
        }
      })
    return [id, users]
  }),
))
const privateVoiceMemberIds = computed(() => [...new Set(
  Object.entries(displayedVoiceRooms.value)
    .filter(([channelId]) => channelId !== 'table')
    .flatMap(([, memberIds]) => (memberIds ?? []).map(String)),
)])
const chatMessagesWithRoleColors = computed(() => currentChatMessages.value.map(message => {
  const authorName = String(message.author ?? '').split(' -> ')[0]
  const member = authorName === 'Вы'
    ? roomMembers.value.find(item => Number(item.id) === Number(authStore.user?.id))
    : roomMembers.value.find(item => item.name === authorName)
  if (!member) return message
  if (member.table_seat === 'storyteller') {
    return { ...message, authorColor: 'var(--color-gold, #d6aa52)' }
  }
  if (!String(member.table_seat ?? '').trim()) return message

  const seatId = Number(String(member.table_seat).match(/\d+/)?.[0] ?? 0)
  const role = displayedGrimoireSeatTokenRoles.value?.[seatId]
  const override = localRoleAlignmentOverrides.value?.[seatId]
  const roleId = String(role?.id ?? role?.code ?? '').toLowerCase()
  const alignment = override?.roleId === roleId ? override.alignment : role ? roleDefaultAlignment(role) : ''
  const authorColor = alignment === 'good'
    ? 'var(--color-good, #5ca9ef)'
    : alignment === 'evil'
      ? 'var(--color-evil, #ef6b70)'
      : ''
  return authorColor ? { ...message, authorColor } : message
}))
const hasUserTableSeat = computed(() => String(authStore.user?.table_seat ?? '').trim().length > 0)
const currentUserNumericId = computed(() => {
  const value = Number(authStore.user?.id ?? 0)
  return Number.isInteger(value) && value > 0 ? value : 0
})
const isCurrentUserHandRaised = computed(() => {
  const userId = currentUserNumericId.value
  if (userId < 1) {
    return false
  }

  const currentMember = roomMembers.value.find((member) => Number(member?.id ?? 0) === userId)
  if (currentMember) {
    return Boolean(currentMember.hand_raised ?? currentMember.handRaised ?? currentMember.isHandRaised)
  }

  return Boolean(authStore.user?.hand_raised)
})
const raisedHandUserIds = computed(() => {
  const userIds = new Set()

  roomMembers.value.forEach((member) => {
    const userId = Number(member?.id ?? 0)
    if (!Number.isInteger(userId) || userId < 1) {
      return
    }

    if (member?.handRaised || member?.hand_raised || member?.isHandRaised) {
      userIds.add(userId)
    }
  })

  return [...userIds]
})
const occupiedTableSeatIds = computed(() => {
  const seatIds = new Set()

  roomMembers.value.forEach((member) => {
    const value = String(member?.table_seat ?? '').trim().toLowerCase()
    if (!value) return

    const seatMatch = value.match(/^seat[-_\s]?(\d+)$/)
    const numericMatch = value.match(/^(\d+)$/)
    const parsed = Number(seatMatch?.[1] ?? numericMatch?.[1] ?? 0)
    if (Number.isInteger(parsed) && parsed > 0) {
      seatIds.add(parsed)
    }
  })

  return [...seatIds].sort((left, right) => left - right)
})

function tableCompositionByPlayerCount(playerCount) {
  const count = Math.max(0, Number(playerCount) || 0)

  if (count <= 5) {
    return {
      townsfolk: Math.max(0, count - 2),
      outsider: 0,
      minion: 1,
      demon: 1,
    }
  }

  if (count === 6) return { townsfolk: 3, outsider: 1, minion: 1, demon: 1 }
  if (count === 7) return { townsfolk: 5, outsider: 0, minion: 1, demon: 1 }
  if (count === 8) return { townsfolk: 5, outsider: 1, minion: 1, demon: 1 }
  if (count === 9) return { townsfolk: 5, outsider: 2, minion: 1, demon: 1 }
  if (count === 10) return { townsfolk: 7, outsider: 0, minion: 2, demon: 1 }
  if (count === 11) return { townsfolk: 7, outsider: 1, minion: 2, demon: 1 }
  if (count === 12) return { townsfolk: 7, outsider: 2, minion: 2, demon: 1 }
  if (count === 13) return { townsfolk: 9, outsider: 0, minion: 3, demon: 1 }
  if (count === 14) return { townsfolk: 9, outsider: 1, minion: 3, demon: 1 }

  return {
    townsfolk: Math.max(0, count - 6),
    outsider: 2,
    minion: 3,
    demon: 1,
  }
}

const travelerSeatCount = computed(() => {
  const visibleSeatIds = new Set(
    tableSeatIds.value
      .map((seatId) => Number(seatId))
      .filter((seatId) => Number.isInteger(seatId) && seatId > 0),
  )

  let count = 0
  Object.entries(roomSeatTokenRoleIds.value ?? {}).forEach(([seatKey, roleId]) => {
    const seatId = Number(seatKey)
    if (!Number.isInteger(seatId) || seatId < 1 || !visibleSeatIds.has(seatId)) {
      return
    }

    const normalizedRoleId = String(roleId ?? '').trim().toLowerCase()
    if (normalizedRoleId.startsWith('traveler:')) {
      count += 1
    }
  })

  return count
})
const effectiveTableSeatCountForRoles = computed(() =>
  Math.max(0, tableSeatIds.value.length - travelerSeatCount.value),
)
const assignedRoleDealIds = computed(() => tableSeatIds.value.flatMap((seatId) => {
  const roleId = String(roomSeatTokenRoleIds.value?.[seatId] ?? '').trim()
  return roleId && !roleId.toLowerCase().startsWith('traveler:') ? [roleId] : []
}))
const roleDealTargetSeatIds = computed(() =>
  tableSeatIds.value.filter(seatId => !roomSeatTokenRoleIds.value?.[seatId]),
)
const staticTableComposition = computed(() => tableCompositionByPlayerCount(effectiveTableSeatCountForRoles.value))
const townsfolkCount = computed(() => staticTableComposition.value.townsfolk)
const outsiderCount = computed(() => staticTableComposition.value.outsider)
const minionCount = computed(() => staticTableComposition.value.minion)
const demonCount = computed(() => staticTableComposition.value.demon)
const roleDealRequirements = computed(() => {
  const seatsCount = assignedRoleDealIds.value.length + roleDealTargetSeatIds.value.length
  return { seatsCount, ...tableCompositionByPlayerCount(seatsCount) }
})

function shuffled(values) {
  const next = [...values]
  for (let index = next.length - 1; index > 0; index -= 1) {
    const swapIndex = Math.floor(Math.random() * (index + 1))
    const tmp = next[index]
    next[index] = next[swapIndex]
    next[swapIndex] = tmp
  }

  return next
}

function extractTableSeatNumber(tableSeat) {
  const value = String(tableSeat ?? '').trim().toLowerCase()
  if (!value) return null

  const seatMatch = value.match(/^seat[-_\s]?(\d+)$/)
  const numericMatch = value.match(/^(\d+)$/)
  const parsed = Number(seatMatch?.[1] ?? numericMatch?.[1] ?? 0)
  return Number.isInteger(parsed) && parsed > 0 ? parsed : null
}

const currentUserTableSeatNumber = computed(() => extractTableSeatNumber(authStore.user?.table_seat))
const isStandardNominationActive = computed(() => Boolean(
  roomNomination.value
  && !roomNomination.value.closed
  && !roomNomination.value.type
  && Number(roomNomination.value.nominee_seat_id) > 0,
))
const nominationMicrophoneStage = computed(() => roomNomination.value?.microphone_stage ?? 'nomination')
const shouldMuteForNomination = computed(() => {
  if (!isStandardNominationActive.value || nominationMicrophoneStage.value === 'general') return false

  const isNominee = currentUserTableSeatNumber.value === Number(roomNomination.value?.nominee_seat_id)
  const isNominator = currentUserTableSeatNumber.value === Number(roomNomination.value?.nominator_seat_id)
  const isCurrentSpeaker = nominationMicrophoneStage.value === 'protection' ? isNominee : isNominator
  return !isCurrentSpeaker && !isStorytellerUser.value
})
watch(shouldMuteForNomination, (shouldMute) => {
  void setNominationMicMuted(shouldMute).catch(() => {
    seatNotice.value = 'Не удалось переключить микрофон для этапа номинации.'
    seatNoticeKey.value++
  })
}, { immediate: true })

async function advanceNominationMicrophoneStage() {
  if (!isStorytellerUser.value || !isStandardNominationActive.value || nominationUpdating.value) return
  const nextStage = nominationMicrophoneStage.value === 'nomination' ? 'protection' : 'general'
  try {
    await updateNominationMicrophoneStageOnServer(nextStage)
  } catch (error) {
    seatNotice.value = error?.response?.data?.message || 'Не удалось переключить этап обсуждения.'
    seatNoticeKey.value++
  }
}

const isCurrentUserDeadSeat = computed(() => {
  const seatId = Number(currentUserTableSeatNumber.value ?? 0)
  return Number.isInteger(seatId) && seatId > 0
    ? roomDeadSeatIds.value.includes(seatId)
    : false
})
const isCurrentUserDeadVoteUsed = computed(() => {
  const seatId = Number(currentUserTableSeatNumber.value ?? 0)
  return Number.isInteger(seatId) && seatId > 0
    ? roomDeadVoteUsedSeatIds.value.includes(seatId)
    : false
})
const isCurrentUserDemon = computed(() => {
  const seatId = currentUserTableSeatNumber.value
  if (!Number.isInteger(seatId) || seatId < 1) {
    return false
  }

  const roleId = String(roomSeatTokenRoleIds.value?.[seatId] ?? '').trim()
  if (!roleId) {
    return false
  }

  return roomScriptRoles.value.some((role) => String(role?.id ?? '').trim() === roleId && String(role?.team ?? '').trim() === 'demon')
})
const bluffSelectableRoles = computed(() => {
  const seatRoleIds = new Set(
    Object.values(roomSeatTokenRoleIds.value ?? {})
      .map((roleId) => String(roleId ?? '').trim())
      .filter((roleId) => roleId.length > 0),
  )

  return roomScriptRoles.value.filter((role) => {
    const roleId = String(role?.id ?? '').trim()
    const team = String(role?.team ?? '').trim()

    if (!roleId || roleId.toLowerCase() === 'drunk') {
      return false
    }

    if (team === 'demon' || team === 'minion') {
      return false
    }

    return !seatRoleIds.has(roleId)
  })
})
const assignableRoomScriptRoles = computed(() => roomScriptRoles.value
  .filter((role) => !['drunk', 'lilmonsta'].includes(String(role?.id ?? '').trim().toLowerCase())))
const playMenuTabs = computed(() => [
  ...(isStorytellerUser.value ? [{ id: 'game', label: 'Партия' }] : []),
  { id: 'room', label: 'Комната' }, { id: 'personal', label: 'Личное' },
])
watch(isStorytellerUser, value => { playMenuTab.value = value ? 'game' : 'room' }, { immediate: true })

const canSeeBluffsSpoiler = computed(() => isStorytellerUser.value || isCurrentUserDemon.value)
const canSeeLegendsSpoiler = computed(() => isStorytellerUser.value || selectedLegends.value.length > 0)
const selectedLegendIdsKey = computed(() => selectedLegendIds.value.join(','))
const legendsSelectionInitialized = ref(false)

function openLegendsSpoilerPanel() {
  voiceOpen.value = false
  chatOpen.value = false
  bluffsOpen.value = false
  legendsOpen.value = true
}

watch(
  selectedLegendIdsKey,
  (nextValue, previousValue) => {
    if (!legendsSelectionInitialized.value) {
      legendsSelectionInitialized.value = true
      return
    }

    if (nextValue === previousValue) {
      return
    }

    openLegendsSpoilerPanel()
  },
)
const storytellerNightInfoSeatIds = computed(() =>
  roomNightInfoSeatIds.value
    .map((seatId) => Number(seatId))
    .filter((seatId) => Number.isInteger(seatId) && seatId > 0)
    .sort((left, right) => left - right),
)
const storytellerNightInfoSeatIdsKey = computed(() => storytellerNightInfoSeatIds.value.join(','))

function isNightInfoAcknowledgedEntry(entry) {
  if (!entry || typeof entry !== 'object') {
    return false
  }

  const messages = Array.isArray(entry.messages)
    ? entry.messages.filter((message) => message && typeof message === 'object')
    : []

  if (messages.length === 0) {
    return false
  }

  const lastMessage = messages[messages.length - 1]
  return String(lastMessage?.label ?? '').trim().toLowerCase() === 'понятно'
}

const visibleNightInfoSeatStates = computed(() => {
  if (!isStorytellerUser.value) {
    return {}
  }

  const stateMap = {}
  roomNightInfoSeatIds.value.forEach((seatId) => {
    const normalizedSeatId = Number(seatId)
    if (Number.isInteger(normalizedSeatId) && normalizedSeatId > 0) {
      stateMap[normalizedSeatId] = 'sent'
    }
  })

  Object.keys(nightInfoHistoryBySeatId.value ?? {}).forEach((seatKey) => {
    const seatId = Number(seatKey)
    if (!Number.isInteger(seatId) || seatId < 1 || !stateMap[seatId]) {
      return
    }

    const history = nightInfoHistoryForSeat(seatId)
    const latestEntry = Array.isArray(history) && history.length > 0 ? history[history.length - 1] : null
    if (!latestEntry || typeof latestEntry !== 'object') {
      return
    }

    const latestSenderId = Number(latestEntry?.sender_id ?? 0)
    if (isNightInfoAcknowledgedEntry(latestEntry)) {
      stateMap[seatId] = 'acknowledged'
      return
    }

    if (Number.isInteger(latestSenderId) && latestSenderId > 0 && !isStorytellerNightInfo(latestEntry)) {
      stateMap[seatId] = 'replied'
    }
  })

  Object.keys(storytellerPendingNightRepliesBySeatId.value ?? {}).forEach((seatKey) => {
    const seatId = Number(seatKey)
    if (!Number.isInteger(seatId) || seatId < 1) {
      return
    }

    stateMap[seatId] = isNightInfoAcknowledgedEntry(storytellerPendingNightRepliesBySeatId.value?.[seatId])
      ? 'acknowledged'
      : 'replied'
  })

  return stateMap
})
const isNightInfoSeatPickerActive = computed(() =>
  wakeInfoSeatPickerActive.value || incomingNightInfoSeatPickerActive.value || storytellerNightReplySeatPickerActive.value,
)
const tableReminderRoles = computed(() => Object.values(seatTokenRolesBySeatId.value ?? {}))
const currentViewerSeatId = computed(() => {
  const userId = currentUserNumericId.value
  const currentMember = userId > 0
    ? roomMembers.value.find((member) => Number(member?.id ?? 0) === userId)
    : null
  const memberSeat = Number(String(currentMember?.table_seat ?? '').match(/\d+/)?.[0] ?? 0)
  if (Number.isInteger(memberSeat) && memberSeat > 0) return memberSeat

  const storedSeat = Number(String(authStore.user?.table_seat ?? '').match(/\d+/)?.[0] ?? 0)
  return Number.isInteger(storedSeat) && storedSeat > 0 ? storedSeat : 0
})
const displayedGrimoireSeatTokenRoles = computed(() => {
  const rolesBySeatId = hasGrimoireAccess.value
    ? { ...sharedGrimoireRoles.value }
    : {
        ...(isStorytellerUser.value ? {} : localGrimoireRoles.value),
        ...seatTokenRolesBySeatId.value,
      }
  const drunkRole = roomScriptRoles.value.find((role) => String(role?.id ?? '').trim().toLowerCase() === 'drunk')
  if (drunkRole && !hasGrimoireAccess.value) {
    const shouldRevealAll = roomGrimoireRolesRevealed.value
    const individuallyRevealed = new Set(roomGrimoireRevealedSeatIds.value.map(Number))
    Object.entries(roomSeatReminderTokens.value ?? {}).forEach(([seatKey, tokens]) => {
      if (!Array.isArray(tokens)) return
      const isMarkedAsDrunk = tokens.some((token) => {
        const label = String(typeof token === 'string' ? token : token?.label ?? '').trim().toLocaleLowerCase('ru')
        const roleId = typeof token === 'string' ? '' : String(token?.role_id ?? '').trim().toLowerCase()
        return roleId === 'drunk' || label === 'пьяница'
      })
      const seatId = Number(seatKey)
      if (isMarkedAsDrunk && (shouldRevealAll || individuallyRevealed.has(seatId))) {
        rolesBySeatId[seatId] = drunkRole
      }
    })
  }

  Object.entries(rolesBySeatId).forEach(([seatKey, role]) => {
    const seatId = Number(seatKey)
    const override = localRoleAlignmentOverrides.value?.[seatId]
    const roleId = String(role?.id ?? role?.code ?? '').trim().toLowerCase()
    // The member snapshot is updated with live room events; authStore can retain
    // the seat value from before a player changed seats or was moved by a host.
    const ownSeatId = currentViewerSeatId.value
    const canSeeStoredAlignment = isStorytellerUser.value || hasGrimoireAccess.value
      || roomGrimoireRolesRevealed.value || seatId === ownSeatId
    const storedAlignment = canSeeStoredAlignment ? roomSeatRoleAlignments.value?.[seatId] : null
    const localAlignment = override?.roleId === roleId ? override.alignment : null
    const hasStoredAlignment = ['neutral', 'good', 'evil'].includes(storedAlignment)
    const alignment = localAlignment
      ?? (hasStoredAlignment ? storedAlignment : null)
    if (['neutral', 'good', 'evil'].includes(alignment)) {
      const alignmentImage = alignment === 'good'
        ? (role.imageGood ?? role.image_good)
        : alignment === 'evil'
          ? (role.imageEvil ?? role.image_evil)
          : null
      rolesBySeatId[seatId] = {
        ...role,
        alignment,
        image: typeof alignmentImage === 'string' && alignmentImage.trim()
          ? alignmentImage
          : role.image,
      }
    }
  })

  return rolesBySeatId
})

watch([roomSeatTokenRoleIds, roomSeatRoleAlignments], ([nextRoleIds, nextAlignments], [previousRoleIds = {}, previousAlignments = {}] = []) => {
  const overrides = { ...localRoleAlignmentOverrides.value }
  let changed = false

  Object.entries(overrides).forEach(([seatKey, override]) => {
    const seatId = Number(seatKey)
    const previousRoleId = String(previousRoleIds?.[seatId] ?? '').trim().toLowerCase()
    const nextRoleId = String(nextRoleIds?.[seatId] ?? '').trim().toLowerCase()
    const previousAlignment = String(previousAlignments?.[seatId] ?? '').trim().toLowerCase()
    const nextAlignment = String(nextAlignments?.[seatId] ?? '').trim().toLowerCase()
    const roleChanged = previousRoleId !== nextRoleId && Boolean(nextRoleId)
    const alignmentChanged = previousAlignment !== nextAlignment && Boolean(nextAlignment)

    // Loading the initial seat snapshot must preserve locally saved choices.
    if (!previousRoleId) return
    const assignmentChanged = roleChanged || !nextRoleId
    const playerReceivedAlignment = !isStorytellerUser.value && alignmentChanged
    if ((assignmentChanged && override.roleId === previousRoleId) || playerReceivedAlignment) {
      delete overrides[seatId]
      changed = true
    }
  })

  if (changed) localRoleAlignmentOverrides.value = overrides
}, { deep: true })

function roleDefaultAlignment(role) {
  const team = String(role?.team ?? '').trim().toLowerCase()
  const roleId = String(role?.id ?? role?.code ?? '').trim().toLowerCase()
  const alignment = String(role?.alignment ?? '').trim().toLowerCase()
  if (['neutral', 'good', 'evil'].includes(alignment)) return alignment
  if (['traveler', 'traveller', 'travellers'].includes(team) || roleId.startsWith('traveler:')) return 'neutral'
  return ['minion', 'demon'].includes(team) ? 'evil' : 'good'
}

function toggleLocalRoleAlignment(seatId) {
  const normalizedSeatId = Number(seatId)
  const role = displayedGrimoireSeatTokenRoles.value?.[normalizedSeatId]
  const roleId = String(role?.id ?? role?.code ?? '').trim().toLowerCase()
  if (!Number.isInteger(normalizedSeatId) || normalizedSeatId < 1 || !roleId) return

  const currentAlignment = roleDefaultAlignment(role)
  const isTraveler = ['traveler', 'traveller', 'travellers'].includes(String(role?.team ?? '').trim().toLowerCase())
    || roleId.startsWith('traveler:')
  localRoleAlignmentOverrides.value = {
    ...localRoleAlignmentOverrides.value,
    [normalizedSeatId]: {
      roleId,
      alignment: isTraveler
        ? ({ neutral: 'good', good: 'evil', evil: 'neutral' }[currentAlignment] ?? 'neutral')
        : (currentAlignment === 'evil' ? 'good' : 'evil'),
    },
  }
}

async function updateSeatRoleFromStorytellerToken(seatId) {
  if (!isStorytellerUser.value || seatTokenRolesUpdating.value) return

  const normalizedSeatId = Number(seatId)
  const role = displayedGrimoireSeatTokenRoles.value?.[normalizedSeatId]
  const roleId = String(role?.id ?? role?.code ?? '').trim()
  if (!Number.isInteger(normalizedSeatId) || normalizedSeatId < 1 || !roleId) return

  const roleAlignment = String(role?.alignment ?? roleDefaultAlignment(role)).trim().toLowerCase()
  const nextSeatRoleMap = {
    ...(roomSeatTokenRoleIds.value ?? {}),
    [normalizedSeatId]: roleId,
  }
  grimoireError.value = ''
  const updated = await updateRoomSeatTokenRolesOnServer(nextSeatRoleMap, {
    changedSeatIds: [normalizedSeatId],
    revealSeatIds: [normalizedSeatId],
    hiddenSeatIds: [],
    roleAlignments: { [normalizedSeatId]: roleAlignment },
  })

  if (!updated) {
    grimoireError.value = 'Не удалось обновить роль игрока.'
  }
}
const roomScriptSpecialRoles = computed(() => (Array.isArray(roomScriptReminderRoles.value) ? roomScriptReminderRoles.value : [])
  .filter((role) => role.team === 'fabled' && role.id === 'djinn' && Array.isArray(role.djinnRules) && role.djinnRules.length > 0))
const roomBootleggerRules = computed(() => (Array.isArray(roomScriptReminderRoles.value) ? roomScriptReminderRoles.value : [])
  .find((role) => role.id === 'bootlegger')?.scenarioRules ?? [])
const legendsWithScenarioRules = computed(() => legendDisplaySlots.value.map((legend) => {
  const imageName = String(legend.imageSrc ?? '').split('?')[0].split('/').pop()?.toLowerCase() ?? ''
  const isBootlegger = imageName.startsWith('bootlegger.')
    || String(legend.ariaLabel ?? '').toLocaleLowerCase('ru').includes('контрабандист')
  if (!isBootlegger || roomBootleggerRules.value.length === 0) return legend

  const rules = `Правила этого сценария:\n${roomBootleggerRules.value.map((rule) => `• ${rule}`).join('\n')}`
  return { ...legend, tooltip: [legend.tooltip, rules].filter(Boolean).join('\n\n') }
}))
const displayedReminderTokensBySeat = computed(() => hasGrimoireAccess.value
  ? sharedGrimoireReminders.value
  : isStorytellerUser.value
  ? (roomSeatReminderTokens.value ?? {})
  : (localSeatReminderTokens.value ?? {}))
const localReminderTokenIds = computed(() => (isStorytellerUser.value || hasGrimoireAccess.value)
  ? []
  : Object.values(localSeatReminderTokens.value ?? {}).flat()
    .map((token) => String(token?.id ?? '').trim())
    .filter(Boolean))
const usedReminderTokens = computed(() => {
  const tokenById = new Map()
  Object.values(displayedReminderTokensBySeat.value).flat().forEach((token, index) => {
    if (!token || typeof token !== 'object') return
    const id = String(token.id ?? '').trim() || `legacy:${token.label ?? index}`
    if (id) tokenById.set(id, token)
  })
  return [...tokenById.values()]
})
const wakeInfoTargetRole = computed(() => {
  const seatId = Number(wakeInfoSeatId.value ?? 0)
  if (!Number.isInteger(seatId) || seatId < 1) {
    return null
  }

  const role = displayedGrimoireSeatTokenRoles.value?.[seatId]
  return role && typeof role === 'object' ? role : null
})
const storytellerNightReplyCanSendGrimoire = computed(() => {
  const seatId = Number(storytellerNightReplyCurrent.value?.seat_id ?? 0)
  const roleId = String(roomSeatTokenRoleIds.value?.[seatId] ?? '').trim().toLowerCase()
  return ['spy', 'widow'].includes(roleId)
})
const incomingNightInfoConversationHistory = computed(() =>
  nightInfoHistoryForSeat(incomingNightInfoCurrent.value?.seat_id),
)
const storytellerNightReplyConversationHistory = computed(() =>
  nightInfoHistoryForSeat(storytellerNightReplyCurrent.value?.seat_id),
)
const storytellerNightReplyModalTitle = computed(() => {
  const seatId = Number(storytellerNightReplyCurrent.value?.seat_id ?? 0)
  const hasPendingReply =
    Number.isInteger(seatId) &&
    seatId > 0 &&
    Boolean(storytellerPendingNightRepliesBySeatId.value?.[seatId])

  return hasPendingReply ? 'Ответ игрока' : 'Ночная информация'
})
const playerNightInfoSeatId = computed(() => {
  if (isStorytellerUser.value || !hasUserTableSeat.value) {
    return null
  }

  const seatId = Number(currentUserTableSeatNumber.value ?? 0)
  return Number.isInteger(seatId) && seatId > 0 ? seatId : null
})
const playerNightInfoConversationHistory = computed(() =>
  nightInfoHistoryForSeat(playerNightInfoSeatId.value),
)
const playerHasNightInfoConversation = computed(() =>
  playerNightInfoConversationHistory.value.some(isStorytellerNightInfo),
)
const canOpenPlayerNightInfo = computed(() => {
  const seatId = Number(playerNightInfoSeatId.value ?? 0)
  if (!Number.isInteger(seatId) || seatId < 1) {
    return false
  }

  return isNightPhase.value && !isStorytellerUser.value && !isSpectatorUser.value && playerHasNightInfoConversation.value
})
const neighborTableSeatIds = computed(() => {
  if (isStorytellerUser.value) return []

  const currentSeatId = currentUserTableSeatNumber.value
  if (!Number.isInteger(currentSeatId) || currentSeatId < 1) {
    return []
  }

  const seatIds = [...new Set([...tableSeatIds.value, ...occupiedTableSeatIds.value])]
    .map((seatId) => Number(seatId))
    .filter((seatId) => Number.isInteger(seatId) && seatId > 0)

  if (seatIds.length < 2) {
    return []
  }

  const currentIndex = seatIds.indexOf(currentSeatId)
  if (currentIndex < 0) {
    return []
  }

  const previousSeatId = seatIds[(currentIndex - 1 + seatIds.length) % seatIds.length]
  const nextSeatId = seatIds[(currentIndex + 1) % seatIds.length]
  return [...new Set([previousSeatId, nextSeatId])]
})
const neighborPrivateChatUserIds = computed(() => {
  if (isStorytellerUser.value || isSpectatorUser.value) {
    return []
  }

  const neighborSeatSet = new Set(neighborTableSeatIds.value)
  const ownUserId = Number(authStore.user?.id ?? 0)

  return roomMembers.value
    .map((member) => {
      const memberId = Number(member?.id ?? 0)
      if (!Number.isInteger(memberId) || memberId < 1 || memberId === ownUserId) {
        return null
      }

      if (String(member?.table_seat ?? '').trim().toLowerCase() === 'storyteller') {
        return null
      }

      const seatId = extractTableSeatNumber(member?.table_seat)
      if (!Number.isInteger(seatId) || !neighborSeatSet.has(seatId)) {
        return null
      }

      return memberId
    })
    .filter((value) => Number.isInteger(value) && value > 0)
})
watch(
  [neighborPrivateChatUserIds, storytellers],
  ([nextUserIds, hosts]) => {
    allowedPeerPrivateUserIdsRef.value = [...nextUserIds, ...hosts.map(member => member.id)]
  },
  { immediate: true },
)
const tableSeatMenuBusy = computed(() => chairsUpdating.value || seatStateUpdating.value)
watch(
  roomSeatIds,
  (nextSeatIds) => {
    playStore.setTableSeatIds(nextSeatIds)
  },
  { immediate: true },
)
const leaveActionIsSeat = computed(() => hasUserTableSeat.value)
const handActionLabel = computed(() => (isCurrentUserHandRaised.value ? 'Опустить руку' : 'Поднять руку'))
const leaveActionLabel = computed(() => {
  if (!leaveActionIsSeat.value) {
    return 'Покинуть игру'
  }

  return isStorytellerUser.value ? 'Уйти с рассказчика' : 'Покинуть стул'
})
const leaveConfirmTitle = computed(() => {
  if (!leaveActionIsSeat.value) {
    return 'Покинуть игру?'
  }

  return isStorytellerUser.value ? 'Уйти с места рассказчика?' : 'Покинуть стул?'
})
const leaveConfirmDescription = computed(() => {
  if (!leaveActionIsSeat.value) {
    return 'Вы действительно хотите покинуть комнату? Это действие освободит ваше место за столом.'
  }

  if (isStorytellerUser.value) {
    return 'Вы останетесь в комнате, но перейдете в наблюдатели.'
  }

  return 'Вы останетесь в комнате и перейдете в наблюдатели.'
})
const leaveConfirmButtonLabel = computed(() => leaveActionLabel.value)
const leaveConfirmSubmittingLabel = computed(() =>
  leaveActionIsSeat.value ? 'Освобождаем место...' : 'Выходим...',
)
const leaveActionIconClass = computed(() =>
  leaveActionIsSeat.value ? 'ri-door-open-line' : 'ri-logout-box-r-line',
)
const roomScriptTitleStyle = computed(() => {
  const color = typeof roomScript.value?.color === 'string' ? roomScript.value.color.trim() : ''
  if (!color) {
    return undefined
  }

  return {
    '--script-title-gradient': `linear-gradient(92deg, var(--color-text) 0%, ${color} 100%)`,
  }
})
const roomTimerIsPaused = computed(() => String(roomTimer.value?.status ?? '') === 'paused')
const roomTimerVisible = computed(
  () => Boolean(roomTimer.value?.isActive) && (roomTimerIsPaused.value || roomTimerDisplaySeconds.value > 0),
)
const roomTimerBadgeClass = computed(() => ({
  'is-paused': roomTimerIsPaused.value,
  'is-urgent': !roomTimerIsPaused.value && roomTimerDisplaySeconds.value <= 10,
}))
const roomTimerProgressStyle = computed(() => {
  const duration = Number(roomTimer.value?.durationSeconds) || 0
  const fraction = duration > 0 ? Math.min(1, roomTimerDisplaySeconds.value / duration) : 0
  return { '--table-timer-progress': `${fraction * 100}%` }
})
const roomTimerMetaText = computed(() => {
  if (roomTimerIsPaused.value) return 'На паузе'
  return roomTimer.value?.pauseOnNominations ? 'Пауза на номинациях' : 'Таймер'
})
const roomTimerModalState = computed(() => ({
  ...(roomTimer.value ?? {}),
  formatted: roomTimerFormatted.value,
}))
const roomStatusMeta = computed(() => parseRoomDayNightStatus(roomStatus.value))
const isNightPhase = computed(() => roomStatusMeta.value.type === 'night')
const channelsLocked = computed(() => !isStorytellerUser.value && isNightPhase.value)
watch([voiceChannels, channelsLocked, selectedChannel, voiceBusy], ([channels, locked, channel, busy]) => {
  if (busy || !channel || channel === 'table' || channel.startsWith('call-')) return
  if (locked || !channels.some(item => item.id === channel)) returnToMainVoiceChannel()
})

function storytellerHintsForSeat(value) {
  const seatId = Number(value)
  if (!isStorytellerUser.value || !isNightPhase.value || !Number.isInteger(seatId) || seatId < 1) return []

  return getNightInfoHints({
    seatId,
    night: roomStatusMeta.value.value,
    rolesBySeat: seatTokenRolesBySeatId.value,
    remindersBySeat: roomSeatReminderTokens.value,
    deadSeatIds: roomDeadSeatIds.value,
    setupOutsiderCount: roomSetupOutsiderCount.value,
  })
}

const wakeInfoStorytellerHints = computed(() => storytellerHintsForSeat(wakeInfoSeatId.value))
const nightReplyStorytellerHints = computed(() => storytellerHintsForSeat(storytellerNightReplyCurrent.value?.seat_id))
const isFirstNightOrderPhase = computed(() => {
  const meta = roomStatusMeta.value
  if (meta.type === 'wait-first-night') {
    return true
  }

  return meta.type === 'night' && Number(meta.value ?? 0) === 1
})
const lilMonstaSeatIds = computed(() => isStorytellerUser.value
  ? tableSeatIds.value.filter(seatId => (
    (roomSeatReminderTokens.value?.[seatId] ?? []).some(isLilMonstaDemonReminder)
  ))
  : [])

const tableSeatTokenOrders = computed(() => {
  if (!isStorytellerUser.value || !isNightPhase.value) {
    return {}
  }

  const useFirstNightOrder = isFirstNightOrderPhase.value
  const nightRoles = Object.entries(seatTokenRolesBySeatId.value ?? {}).filter(([, role]) => role?.id !== 'lilmonsta')
  const lilMonsta = roomScriptRoles.value.find(role => role.id === 'lilmonsta')
  if (lilMonsta) {
    nightRoles.push(...lilMonstaSeatIds.value.map(seatId => [seatId, lilMonsta]))
  }

  const orderedSeats = nightRoles
    .map(([seatKey, role]) => {
      const seatId = Number(seatKey)
      if (!Number.isInteger(seatId) || seatId < 1 || !role || typeof role !== 'object') {
        return null
      }

      const order = getNightWakeOrder(role, useFirstNightOrder)
      if (order <= 0) {
        return null
      }

      return {
        seatId,
        order,
        name: String(role.name ?? '').trim(),
      }
    })
    .filter((item) => item && typeof item === 'object')
    .sort((left, right) => left.order - right.order || left.name.localeCompare(right.name, 'ru') || left.seatId - right.seatId)

  return orderedSeats.reduce((accumulator, item, index) => {
    const previousOrder = accumulator[item.seatId]
    accumulator[item.seatId] = previousOrder ? `${previousOrder} · ${index + 1}` : String(index + 1)
    return accumulator
  }, {})
})

const roomStatusLabel = computed(() => formatRoomStatus(roomStatusMeta.value))

const isWaitStartStatus = computed(() => roomStatusMeta.value.type === 'wait-start')
const isGameFinished = computed(() => roomStatusMeta.value.type === 'finished')
const canRevealGrimoire = computed(() => ['day', 'night'].includes(roomStatusMeta.value.type))
const showVictoryPresentation = computed(() => isGameFinished.value && !roomVictoryPresentationDismissed.value)
const grimoireRevealState = computed(() => {
  if (!isStorytellerUser.value || !canRevealGrimoire.value) return ''
  if (roomGrimoireRolesRevealed.value) return 'revealed'

  return grimoireRevealOpen.value || roomGrimoireRevealedSeatIds.value.length > 0 ? 'masked' : ''
})
const isGrimoirePresentationActive = computed(() => Boolean(grimoireRevealState.value || showVictoryPresentation.value))
const grimoireWinnerLabel = computed(() => roomStatusMeta.value.alignment === 'good' ? 'Победа добра' : 'Победа зла')
const hasDistributedRolesForAllSeats = computed(() => {
  const seatCount = tableSeatIds.value.length
  if (seatCount < 1) {
    return false
  }

  return Object.keys(roomSeatTokenRoleIds.value ?? {}).length >= seatCount
})
const canStartFirstNightFromWaitStart = computed(() =>
  isGardenerLegendActive.value && hasDistributedRolesForAllSeats.value,
)
const timeOfDayBlockedMessage = computed(() => {
  if (isWaitStartStatus.value && isGardenerLegendActive.value) {
    return 'При активной легенде «Садовник» сначала выполните скрытую раздачу ролей. После этого можно перейти в первую ночь вручную.'
  }

  return 'Вы должны раздать роли игрокам для перехода в ночную фазу.'
})

const timeOfDayModalActions = computed(() => {
  const meta = roomStatusMeta.value
  if (meta.type === 'wait-start') {
    if (!canStartFirstNightFromWaitStart.value) {
      return []
    }

    return [
      {
        id: 'to-night-1',
        status: 'night:1',
        label: 'Перейти в ночь 1',
        kind: 'primary',
      },
    ]
  }

  if (meta.type === 'wait-first-night') {
    return [
      {
        id: 'to-night-1',
        status: 'night:1',
        label: 'Перейти в ночь 1',
        kind: 'primary',
      },
    ]
  }

  if (meta.type === 'night') {
    const nightNumber = Number(meta.value ?? 0)
    if (!Number.isInteger(nightNumber) || nightNumber < 1) {
      return []
    }

    const backToStatus = nightNumber === 1 ? 'wait:first_night' : `day:${nightNumber - 1}`
    const backLabel = nightNumber === 1
      ? 'Вернуться в ожидание первой ночи'
      : `Вернуться в день ${nightNumber - 1}`

    return [
      {
        id: `to-day-${nightNumber}`,
        status: `day:${nightNumber}`,
        label: `Перейти в день ${nightNumber}`,
        kind: 'primary',
      },
      {
        id: `back-from-night-${nightNumber}`,
        status: backToStatus,
        label: backLabel,
        kind: 'secondary',
      },
    ]
  }

  if (meta.type === 'day') {
    const dayNumber = Number(meta.value ?? 0)
    if (!Number.isInteger(dayNumber) || dayNumber < 1) {
      return []
    }

    return [
      {
        id: `to-night-${dayNumber + 1}`,
        status: `night:${dayNumber + 1}`,
        label: `Перейти в ночь ${dayNumber + 1}`,
        kind: 'primary',
      },
      {
        id: `back-to-night-${dayNumber}`,
        status: `night:${dayNumber}`,
        label: `Вернуться в ночь ${dayNumber}`,
        kind: 'secondary',
      },
    ]
  }

  return []
})

const timeOfDayModalDescription = computed(() => {
  if (timeOfDayStatusMessage.value) {
    return timeOfDayStatusMessage.value
  }

  if (isWaitStartStatus.value) {
    return canStartFirstNightFromWaitStart.value
      ? 'Скрытая раздача ролей завершена. Можно начать первую ночь, не раскрывая роли игрокам.'
      : timeOfDayBlockedMessage.value
  }

  if (roomStatusMeta.value.type === 'wait-first-night') {
    return 'Начать первую ночь текущей игры.'
  }

  return 'Выберите следующее изменение времени суток.'
})
watch(
  () => roomStatusMeta.value.status,
  () => {
    if (!firstNightUpdating.value) {
      timeOfDayStatusMessage.value = ''
    }
  },
)
watch(
  isNightPhase,
  (nextIsNightPhase) => {
    if (!nextIsNightPhase) {
      clearAllNightInfoUiState()
    }
  },
)
watch(
  isStorytellerUser,
  (nextIsStoryteller) => {
    if (!nextIsStoryteller) {
      clearStorytellerNightReplyState()
    }
  },
)
watch(
  () => [playerNightInfoSeatId.value, isNightPhase.value, roomStatus.value, roomGameUuid.value],
  ([seatId, nextIsNightPhase]) => {
    if (!nextIsNightPhase || isStorytellerUser.value || isSpectatorUser.value) {
      return
    }

    const normalizedSeatId = Number(seatId)
    if (!Number.isInteger(normalizedSeatId) || normalizedSeatId < 1) {
      return
    }

    void loadNightInfoHistory(normalizedSeatId)
  },
  { immediate: true },
)
watch(
  () => [isStorytellerUser.value, isNightPhase.value, roomStatus.value, roomGameUuid.value, storytellerNightInfoSeatIdsKey.value],
  ([nextIsStoryteller, nextIsNightPhase]) => {
    if (!nextIsStoryteller || !nextIsNightPhase) {
      return
    }

    void preloadStorytellerNightInfoHistories()
  },
  { immediate: true },
)
const canDealRolesNow = computed(() =>
  ['wait-start', 'wait-first-night', 'day', 'night'].includes(roomStatusMeta.value.type) && !grimoireRevealState.value,
)
const isNominationActive = computed(() => {
  const nominatorSeatId = Number(roomNomination.value?.nominator_seat_id ?? 0)
  const nomineeSeatId = Number(roomNomination.value?.nominee_seat_id ?? 0)
  return Number.isInteger(nominatorSeatId)
    && Number.isInteger(nomineeSeatId)
    && nominatorSeatId > 0
    && nomineeSeatId > 0
})

function leaveGame() {
  playNavOpen.value = false
  leaveConfirmOpen.value = true
}

async function toggleRaisedHand(options = {}) {
  if (!hasUserTableSeat.value) {
    return
  }

  const userId = currentUserNumericId.value
  if (!Number.isInteger(userId) || userId < 1) {
    return
  }

  if (handUpdating.value) {
    return
  }

  const nextHandRaised = !isCurrentUserHandRaised.value
  const fromNomination = Boolean(options?.fromNomination || options?.source === 'nomination')
  if (nextHandRaised && fromNomination && isCurrentUserDeadSeat.value && isCurrentUserDeadVoteUsed.value) {
    return
  }

  playNavOpen.value = false
  await updateHandRaisedOnServer(nextHandRaised, { fromNomination })
}

async function handleDeadVoteUsed(seatId) {
  if (!isStorytellerUser.value) {
    return
  }

  const normalizedSeatId = Number(seatId)
  if (!Number.isInteger(normalizedSeatId) || normalizedSeatId < 1) {
    return
  }

  if (roomDeadVoteUsedSeatIds.value.includes(normalizedSeatId)) {
    return
  }

  await useDeadVoteOnServer(normalizedSeatId)
}

function closeLeaveConfirmModal() {
  if (leaveConfirmSubmitting.value) {
    return
  }

  leaveConfirmOpen.value = false
}

watch([roomIdentifier, isStorytellerUser], () => closeSeatSettings())
watch(seatSettingsActive, () => { seatSwapError.value = '' })

const fiddlerPicking = ref(false)
const canPickFiddlerCandidates = computed(() => (
  isStorytellerUser.value && fiddlerLegendId.value !== null && tableSeatIds.value.length >= 2
  && !roomNomination.value && !nominationUpdating.value && !seatSettingsActive.value
  && !grimoireRevealState.value && !fiddlerPicking.value
))

watch([roomIdentifier, roomNomination, isStorytellerUser, seatSettingsActive, fiddlerLegendId, grimoireRevealState], () => {
  if (fiddlerPicking.value) cancelFiddlerPicking()
})

function startFiddlerPicking() {
  if (!canPickFiddlerCandidates.value) return

  tableVoteError.value = ''
  fiddlerPicking.value = true
}

function cancelFiddlerPicking() {
  fiddlerPicking.value = false
  tableVoteError.value = ''
}

function closeSeatSettings() {
  seatSettingsActive.value = false
}

function closeScriptSelectModal() {
  if (scriptUpdating.value) {
    return
  }

  scriptSelectModalOpen.value = false
}

function closeRoleDealModal() {
  if (seatTokenRolesUpdating.value) return
  roleDealModalOpen.value = false
}

function hasOpenModal() {
  return typeof document !== 'undefined'
    && Boolean(document.querySelector('[role="dialog"][aria-modal="true"]'))
}

function handleOpenRoleDealModal() {
  if (!isStorytellerUser.value || hasOpenModal()) {
    return
  }

  roleDealError.value = ''
  openRoleDealModal()
}

function handleOpenLegendsModal() {
  if (!isStorytellerUser.value || hasOpenModal()) {
    return
  }

  openLegendsModal()
}

function handleBluffSlotSelect(slotIndex) {
  if (!isStorytellerUser.value) {
    return
  }

  openRoleSelect(slotIndex)
}

async function handleLegendDealRoles(legendId) {
  if (!isStorytellerUser.value || seatTokenRolesUpdating.value) {
    return
  }

  const normalizedLegendId = Number(legendId)
  if (!gardenerLegendIds.value.includes(normalizedLegendId)) {
    return
  }

  const seatIds = [...tableSeatIds.value]
    .map((value) => Number(value))
    .filter((value) => Number.isInteger(value) && value > 0)
    .sort((left, right) => left - right)
  if (seatIds.length === 0) {
    return
  }

  const nextSeatRoleMap = {}
  seatIds.forEach((seatId) => {
    // Role picks made directly on a token are kept as local overrides until
    // the storyteller performs the hidden Gardener deal. Merge those picks
    // over the room's previously distributed roles before persisting the deal.
    const roleId = String(
      seatTokenRolesBySeatId.value?.[seatId]?.id
        ?? roomSeatTokenRoleIds.value?.[seatId]
        ?? '',
    ).trim()
    if (roleId) {
      nextSeatRoleMap[seatId] = roleId
    }
  })

  if (Object.keys(nextSeatRoleMap).length !== seatIds.length) {
    return
  }

  const updatedSeatRoleMap = await updateRoomSeatTokenRolesOnServer(nextSeatRoleMap, {
    setStatusFirstNight: true,
    revealSeatIds: seatIds,
    hiddenSeatIds: [],
  })
  if (updatedSeatRoleMap && typeof updatedSeatRoleMap === 'object') {
    clearAllSeatTokenRoles()
  }
}

function isStorytellerNightInfo(entry) {
  return entry?.sender_is_storyteller
    ?? storytellers.value.some(member => member.id === Number(entry?.sender_id))
}

function normalizeNightInfoPayload(nightInfo) {
  if (!nightInfo || typeof nightInfo !== 'object') {
    return null
  }

  const seatId = Number(nightInfo.seat_id ?? 0)
  if (!Number.isInteger(seatId) || seatId < 1) {
    return null
  }

  const messages = Array.isArray(nightInfo.messages)
    ? nightInfo.messages.filter((message) => message && typeof message === 'object')
    : []

  return {
    ...nightInfo,
    seat_id: seatId,
    status: String(nightInfo.status ?? '').trim().toLowerCase(),
    game_uuid: String(nightInfo.game_uuid ?? '').trim(),
    messages,
  }
}

function normalizeNightInfoHistoryEntry(entry) {
  const normalizedEntry = normalizeNightInfoPayload(entry)
  if (!normalizedEntry) {
    return null
  }

  const entryId = Number(normalizedEntry.id ?? 0)
  return {
    ...normalizedEntry,
    id: Number.isInteger(entryId) && entryId > 0 ? entryId : null,
  }
}

function normalizeNightInfoHistory(history) {
  if (!Array.isArray(history)) {
    return []
  }

  return history
    .map((entry) => normalizeNightInfoHistoryEntry(entry))
    .filter((entry) => entry && typeof entry === 'object')
}

function setNightInfoHistoryForSeat(seatId, history) {
  const normalizedSeatId = Number(seatId)
  if (!Number.isInteger(normalizedSeatId) || normalizedSeatId < 1) {
    return
  }

  nightInfoHistoryBySeatId.value = {
    ...(nightInfoHistoryBySeatId.value ?? {}),
    [normalizedSeatId]: normalizeNightInfoHistory(history),
  }
}

function appendNightInfoHistoryEntry(nightInfo) {
  const normalizedNightInfo = normalizeNightInfoHistoryEntry(nightInfo)
  if (!normalizedNightInfo) {
    return
  }

  const seatId = normalizedNightInfo.seat_id
  const currentHistory = Array.isArray(nightInfoHistoryBySeatId.value?.[seatId])
    ? nightInfoHistoryBySeatId.value[seatId]
    : []

  const nextHistory = [...currentHistory]
  const existingIndex = nextHistory.findIndex((entry) => Number(entry?.id ?? 0) === Number(normalizedNightInfo.id ?? 0))
  if (existingIndex >= 0) {
    nextHistory[existingIndex] = normalizedNightInfo
  } else {
    nextHistory.push(normalizedNightInfo)
  }

  nextHistory.sort((left, right) => Number(left?.id ?? 0) - Number(right?.id ?? 0))
  setNightInfoHistoryForSeat(seatId, nextHistory)
}

function nightInfoHistoryForSeat(seatId) {
  const normalizedSeatId = Number(seatId)
  if (!Number.isInteger(normalizedSeatId) || normalizedSeatId < 1) {
    return []
  }

  const history = nightInfoHistoryBySeatId.value?.[normalizedSeatId]
  return Array.isArray(history) ? history : []
}

function clearIncomingNightInfoState() {
  incomingNightInfoModalOpen.value = false
  incomingNightInfoSeatPickerActive.value = false
  incomingNightInfoQueue.value = []
  incomingNightInfoCurrent.value = null
  incomingNightInfoSubmitting.value = false
}

function openNightGrimoire(snapshot) {
  if (!snapshot || typeof snapshot !== 'object' || !Array.isArray(snapshot.seats)) {
    return
  }

  nightGrimoireSnapshot.value = snapshot
  nightGrimoireModalOpen.value = true
}

function closeNightGrimoire() {
  nightGrimoireModalOpen.value = false
  nightGrimoireSnapshot.value = null
}

function applyNightGrimoireToTable(seats) {
  if (!authStore.isAuthenticated || isStorytellerUser.value || !nightGrimoireModalOpen.value) return

  const availableSeats = new Set([...tableSeatIds.value, ...occupiedTableSeatIds.value].map(Number))
  const roles = {}
  const reminders = { ...localSeatReminderTokens.value }

  for (const { seatId, roleId, role, reminders: seatReminders } of seats) {
    if (!availableSeats.has(seatId)) continue
    if (roleId) roles[seatId] = role ?? { id: roleId, name: roleId }
    reminders[seatId] = seatReminders
  }

  localGrimoireRoles.value = roles
  localSeatReminderTokens.value = normalizeLocalReminderTokens(reminders)
  closeNightGrimoire()
}

function clearStorytellerNightReplyState() {
  storytellerPendingNightRepliesBySeatId.value = {}
  nightInfoHistoryBySeatId.value = {}
  storytellerNightReplyModalOpen.value = false
  storytellerNightReplySeatPickerActive.value = false
  storytellerNightReplySubmitting.value = false
  storytellerNightReplyCurrent.value = null
}

function clearAllNightInfoUiState() {
  clearIncomingNightInfoState()
  closeNightGrimoire()
  clearStorytellerNightReplyState()
}

function showNextIncomingNightInfo() {
  if (incomingNightInfoCurrent.value || incomingNightInfoSubmitting.value) {
    return
  }

  const nextNightInfo = incomingNightInfoQueue.value.shift() ?? null
  if (!nextNightInfo) {
    incomingNightInfoModalOpen.value = false
    return
  }

  wakeInfoSeatPickerActive.value = false
  incomingNightInfoSeatPickerActive.value = false
  incomingNightInfoCurrent.value = nextNightInfo
  incomingNightInfoModalOpen.value = true
  void loadNightInfoHistory(nextNightInfo.seat_id)
}

function finalizeIncomingNightInfoModal() {
  incomingNightInfoModalOpen.value = false
  incomingNightInfoSeatPickerActive.value = false
  incomingNightInfoCurrent.value = null

  nextTick(() => {
    showNextIncomingNightInfo()
  })
}

function closeIncomingNightInfoModal() {
  if (incomingNightInfoSubmitting.value) {
    return
  }

  finalizeIncomingNightInfoModal()
}

async function openPlayerNightInfoConversation() {
  if (!canOpenPlayerNightInfo.value) {
    return
  }

  const seatId = Number(playerNightInfoSeatId.value ?? 0)
  if (!Number.isInteger(seatId) || seatId < 1) {
    return
  }

  const history = await loadNightInfoHistory(seatId)
  const latestEntry = Array.isArray(history) && history.length > 0 ? history[history.length - 1] : null

  incomingNightInfoSeatPickerActive.value = false
  incomingNightInfoCurrent.value = latestEntry ?? {
    seat_id: seatId,
    status: String(roomStatus.value ?? '').trim().toLowerCase(),
    game_uuid: String(roomGameUuid.value ?? '').trim(),
    sender_id: Number(storytellerUserId.value ?? 0) || null,
    sender: {
      name: storytellerName.value || 'Ведущий',
    },
    messages: [],
  }
  incomingNightInfoModalOpen.value = true
}

async function loadNightInfoHistory(seatId) {
  const identifier = roomIdentifier.value
  const normalizedSeatId = Number(seatId)
  if (!identifier || !Number.isInteger(normalizedSeatId) || normalizedSeatId < 1) {
    return []
  }

  try {
    const { data } = await apiClient.get(`/rooms/${encodeURIComponent(identifier)}/night-info/${normalizedSeatId}`, {
      params: { _t: Date.now() },
    })

    const history = normalizeNightInfoHistory(data?.data)
    setNightInfoHistoryForSeat(normalizedSeatId, history)
    return history
  } catch {
    return nightInfoHistoryForSeat(normalizedSeatId)
  }
}

async function preloadStorytellerNightInfoHistories() {
  if (!isStorytellerUser.value || !isNightPhase.value) {
    return
  }

  const seatIdsToLoad = storytellerNightInfoSeatIds.value.filter((seatId) => {
    const history = nightInfoHistoryForSeat(seatId)
    return !Array.isArray(history) || history.length === 0
  })

  if (seatIdsToLoad.length === 0) {
    return
  }

  await Promise.allSettled(seatIdsToLoad.map((seatId) => loadNightInfoHistory(seatId)))
}

function handleIncomingNightInfo(nightInfo) {
  if (!isNightPhase.value) {
    return
  }

  const normalizedNightInfo = normalizeNightInfoPayload(nightInfo)
  if (!normalizedNightInfo) {
    return
  }

  const currentGameUuid = String(roomGameUuid.value ?? '').trim()
  const incomingGameUuid = String(normalizedNightInfo.game_uuid ?? '').trim()
  if (currentGameUuid && incomingGameUuid && currentGameUuid !== incomingGameUuid) {
    return
  }

  appendNightInfoHistoryEntry(normalizedNightInfo)

  if (isStorytellerUser.value) {
    const seatId = Number(normalizedNightInfo.seat_id ?? 0)
    if (!Number.isInteger(seatId) || seatId < 1) {
      return
    }

    markRoomNightInfoSeatId(seatId)
    const pendingReplies = { ...storytellerPendingNightRepliesBySeatId.value }
    if (isStorytellerNightInfo(normalizedNightInfo)) {
      delete pendingReplies[seatId]
    } else {
      pendingReplies[seatId] = normalizedNightInfo
    }
    storytellerPendingNightRepliesBySeatId.value = pendingReplies

    if (storytellerNightReplyModalOpen.value && Number(storytellerNightReplyCurrent.value?.seat_id ?? 0) === seatId) {
      storytellerNightReplyCurrent.value = normalizedNightInfo
      void loadNightInfoHistory(seatId)
    }

    return
  }

  if (incomingNightInfoModalOpen.value && Number(incomingNightInfoCurrent.value?.seat_id ?? 0) === normalizedNightInfo.seat_id) {
    incomingNightInfoCurrent.value = normalizedNightInfo
    void loadNightInfoHistory(normalizedNightInfo.seat_id)
    return
  }

  incomingNightInfoQueue.value.push(normalizedNightInfo)
  showNextIncomingNightInfo()
}

function closeWakeInfoModal() {
  wakeInfoModalOpen.value = false
  wakeInfoSeatPickerActive.value = false
  wakeInfoSeatId.value = null
}

function openWakeInfoComposer(seatId) {
  if (!isStorytellerUser.value || !isNightPhase.value) {
    return
  }

  const normalizedSeatId = Number(seatId)
  if (!Number.isInteger(normalizedSeatId) || normalizedSeatId < 1) {
    return
  }

  wakeInfoSeatId.value = normalizedSeatId
  wakeInfoSeatPickerActive.value = false
  wakeInfoModalOpen.value = true
}

function closeStorytellerNightReplyModal() {
  if (storytellerNightReplySubmitting.value) {
    return
  }

  storytellerNightReplyModalOpen.value = false
  storytellerNightReplySeatPickerActive.value = false
  storytellerNightReplyCurrent.value = null
}

async function openWakeInfoModal(seatId) {
  if (!isStorytellerUser.value || !isNightPhase.value) {
    return
  }

  const normalizedSeatId = Number(seatId)
  if (!Number.isInteger(normalizedSeatId) || normalizedSeatId < 1) {
    return
  }

  const history = await loadNightInfoHistory(normalizedSeatId)
  const pendingReply = storytellerPendingNightRepliesBySeatId.value?.[normalizedSeatId] ?? null
  const latestHistoryEntry = Array.isArray(history) && history.length > 0 ? history[history.length - 1] : null

  if ((pendingReply && typeof pendingReply === 'object') || latestHistoryEntry) {
    storytellerNightReplyCurrent.value =
      pendingReply && typeof pendingReply === 'object' ? pendingReply : latestHistoryEntry
    storytellerNightReplySeatPickerActive.value = false
    storytellerNightReplyModalOpen.value = true
    return
  }

  openWakeInfoComposer(normalizedSeatId)
}

function handleScriptRoleWake(seatId) {
  if (!isStorytellerUser.value || !isNightPhase.value) return
  scriptRolesModalOpen.value = false
  openWakeInfoModal(seatId)
}

function handleWakeInfoPickPlayer() {
  if (!wakeInfoModalOpen.value || !isStorytellerUser.value) {
    return
  }

  storytellerNightReplySeatPickerActive.value = false
  incomingNightInfoSeatPickerActive.value = false
  wakeInfoSeatPickerActive.value = true
}

function handleStorytellerNightReplyPickPlayer() {
  if (!storytellerNightReplyModalOpen.value || storytellerNightReplySubmitting.value) {
    return
  }

  wakeInfoSeatPickerActive.value = false
  incomingNightInfoSeatPickerActive.value = false
  storytellerNightReplySeatPickerActive.value = true
}

function handleWakeInfoSeatPicked(payload) {
  const seatId = Number(payload?.seatId ?? 0)
  if (!Number.isInteger(seatId) || seatId < 1) {
    return
  }

  const label = String(payload?.label ?? '').trim() || `Место ${getTableSeatNumber(tableSeatIds.value, seatId)}`


  if (incomingNightInfoModalOpen.value && incomingNightInfoSeatPickerActive.value) {
    incomingNightInfoModalRef.value?.appendPlayerSelection?.({ seatId, label })
    incomingNightInfoSeatPickerActive.value = false
    return
  }

  if (storytellerNightReplyModalOpen.value && storytellerNightReplySeatPickerActive.value) {
    storytellerNightReplyModalRef.value?.appendPlayerSelection?.({ seatId, label })
    storytellerNightReplySeatPickerActive.value = false
    return
  }

  if (!wakeInfoModalOpen.value || !wakeInfoSeatPickerActive.value) {
    return
  }

  wakeInfoModalRef.value?.appendPlayerSelection?.({ seatId, label })
  wakeInfoSeatPickerActive.value = false
}

async function handleWakeInfoSubmit(sequence) {
  if (!isStorytellerUser.value) {
    return
  }

  const identifier = roomIdentifier.value
  const seatId = Number(wakeInfoSeatId.value ?? 0)
  const messages = Array.isArray(sequence) ? sequence : []
  if (!identifier || !Number.isInteger(seatId) || seatId < 1 || messages.length === 0) {
    return
  }

  try {
    await apiClient.post(`/rooms/${encodeURIComponent(identifier)}/night-info`, {
      seat_id: seatId,
      messages,
    })
    await loadNightInfoHistory(seatId)
    markRoomNightInfoSeatId(seatId)
  } catch {
    // Modal is already closed on submit. Ignore and allow retry from next wake action.
  }
}

function handleIncomingNightInfoPickPlayer() {
  if (!incomingNightInfoModalOpen.value) {
    return
  }

  wakeInfoSeatPickerActive.value = false
  incomingNightInfoSeatPickerActive.value = true
}

async function handleIncomingNightInfoSubmit(sequence) {
  const identifier = roomIdentifier.value
  const seatId = Number(incomingNightInfoCurrent.value?.seat_id ?? 0)
  const messages = Array.isArray(sequence) ? sequence : []
  if (!identifier || !Number.isInteger(seatId) || seatId < 1 || messages.length === 0) {
    return
  }

  incomingNightInfoSubmitting.value = true

  try {
    await apiClient.post(`/rooms/${encodeURIComponent(identifier)}/night-info`, {
      seat_id: seatId,
      messages,
    })
    finalizeIncomingNightInfoModal()
  } catch {
    // Keep modal open to allow retry.
  } finally {
    incomingNightInfoSubmitting.value = false
  }
}

async function handleStorytellerNightReplySubmit(sequence) {
  const identifier = roomIdentifier.value
  const seatId = Number(storytellerNightReplyCurrent.value?.seat_id ?? 0)
  const messages = Array.isArray(sequence) ? sequence : []
  if (!identifier || !Number.isInteger(seatId) || seatId < 1 || messages.length === 0) {
    return
  }

  storytellerNightReplySubmitting.value = true

  try {
    await apiClient.post(`/rooms/${encodeURIComponent(identifier)}/night-info`, {
      seat_id: seatId,
      messages,
    })
    await loadNightInfoHistory(seatId)
    markRoomNightInfoSeatId(seatId)

    const nextReplies = { ...(storytellerPendingNightRepliesBySeatId.value ?? {}) }
    delete nextReplies[seatId]
    storytellerPendingNightRepliesBySeatId.value = nextReplies

    storytellerNightReplyModalOpen.value = false
    storytellerNightReplySeatPickerActive.value = false
    storytellerNightReplyCurrent.value = null
  } catch {
    // Keep modal open to allow retry.
  } finally {
    storytellerNightReplySubmitting.value = false
  }
}

function closeTimeOfDayModalDialog() {
  if (firstNightUpdating.value) {
    return
  }

  timeOfDayModalOpen.value = false
  timeOfDayStatusMessage.value = ''
}

async function openGrimoireReveal() {
  if (!isStorytellerUser.value || !canRevealGrimoire.value || roomNomination.value || nominationUpdating.value) return
  grimoireError.value = ''
  closeSeatSettings()
  try {
    await updateSharedStorytellerState({ grimoire_open: true })
    playNavOpen.value = false
  } catch {
    grimoireError.value = 'Не удалось начать раскрытие гримуара.'
  }
}

async function revealGrimoireRoles() {
  if (!isStorytellerUser.value || grimoireRevealState.value !== 'masked' || seatTokenRolesUpdating.value) return
  grimoireError.value = ''
  const result = await updateRoomSeatTokenRolesOnServer(undefined, { grimoireRevealed: true })
  if (!result) {
    grimoireError.value = 'Не удалось раскрыть роли всем игрокам.'
    return
  }
}

async function revealGrimoireRoleForSeat(seatId) {
  const normalizedSeatId = Number(seatId)
  if (!isStorytellerUser.value || grimoireRevealState.value !== 'masked'
    || !Number.isInteger(normalizedSeatId) || normalizedSeatId < 1 || seatTokenRolesUpdating.value
    || roomGrimoireRevealedSeatIds.value.includes(normalizedSeatId)) return

  grimoireError.value = ''
  const result = await updateRoomSeatTokenRolesOnServer(undefined, {
    grimoireRevealSeatId: normalizedSeatId,
  })
  if (!result) {
    grimoireError.value = 'Не удалось раскрыть роль игрокам.'
  }
}

async function cancelGrimoireReveal() {
  if (seatTokenRolesUpdating.value || firstNightUpdating.value) return
  grimoireError.value = ''
  if (grimoireRevealState.value === 'revealed' || roomGrimoireRevealedSeatIds.value.length > 0) {
    const result = await updateRoomSeatTokenRolesOnServer(undefined, { grimoireRevealed: false })
    if (!result) {
      grimoireError.value = 'Не удалось отменить раскрытие ролей.'
      return
    }
  }
  try {
    await updateSharedStorytellerState({ grimoire_open: false })
  } catch {
    grimoireError.value = 'Не удалось отменить раскрытие гримуара.'
  }
}

async function closeVictoryPresentation() {
  if (seatTokenRolesUpdating.value) return
  grimoireError.value = ''
  const result = await updateRoomSeatTokenRolesOnServer(undefined, {
    victoryPresentationDismissed: true,
  })
  if (!result) {
    grimoireError.value = 'Не удалось закрыть показ результата.'
    return
  }
}

async function finishGameWithAlignment(alignment) {
  if (!isStorytellerUser.value || grimoireRevealState.value !== 'revealed' || firstNightUpdating.value) return
  const normalizedAlignment = String(alignment ?? '').trim().toLowerCase()
  if (!['good', 'evil'].includes(normalizedAlignment)) return

  grimoireError.value = ''
  const result = await updateRoomStatusOnServer(`finished:${normalizedAlignment}`)
  if (result?.ok) return

  grimoireError.value = result?.message || 'Не удалось завершить игру.'
}

watch([roomIdentifier, roomGameUuid, isStorytellerUser], () => {
  grimoireError.value = ''
})

watch([localReminderStorageKey, roomGameUuid, () => roomScript.value?.id], () => {
  localGrimoireRoles.value = {}
})

function openTimeOfDaySetupModal() {
  if (!isStorytellerUser.value) {
    return
  }

  timeOfDayStatusMessage.value = ''
  openTimeOfDayModal()
}

async function handleTimeOfDayAction(nextStatus) {
  if (!isStorytellerUser.value || firstNightUpdating.value) {
    return
  }

  const normalizedStatus = String(nextStatus ?? '').trim().toLowerCase()
  if (!normalizedStatus) {
    return
  }

  if ((isWaitStartStatus.value && !canStartFirstNightFromWaitStart.value) || timeOfDayModalActions.value.length === 0) {
    timeOfDayStatusMessage.value = timeOfDayBlockedMessage.value
    return
  }

  const result = await updateRoomStatusOnServer(normalizedStatus)
  if (result?.ok) {
    timeOfDayModalOpen.value = false
    timeOfDayStatusMessage.value = ''
    return
  }

  const nextMessage = String(result?.message ?? '').trim()
  timeOfDayStatusMessage.value = nextMessage || 'Не удалось обновить время суток.'
}

function closeTimerModalDialog() {
  if (timerUpdating.value) {
    return
  }

  timerModalOpen.value = false
}

function openTimerSetupModal() {
  openTimerModal()
}

async function handleClearGrimoire() {
  if (!isStorytellerUser.value || nominationUpdating.value) {
    return
  }

  playNavOpen.value = false
  clearGrimoireConfirmOpen.value = true
}

function closeClearGrimoireConfirmModal() {
  if (clearGrimoireConfirmSubmitting.value) {
    return
  }

  clearGrimoireConfirmOpen.value = false
}

async function confirmClearGrimoire() {
  if (clearGrimoireConfirmSubmitting.value) {
    return
  }

  clearGrimoireConfirmSubmitting.value = true

  try {
    const cleared = await clearRoomGrimoireOnServer()
    if (cleared) {
      clearGrimoireConfirmOpen.value = false
    }
  } finally {
    clearGrimoireConfirmSubmitting.value = false
  }
}

async function handleStartRoomTimer(payload) {
  const nextTimer = await updateRoomTimerOnServer(payload ?? {})
  if (nextTimer) {
    timerModalOpen.value = false
  }
}

async function handleClearRoomTimer() {
  const cleared = await clearRoomTimerOnServer()
  if (cleared) {
    timerModalOpen.value = false
  }
}

async function handleOpenScriptSelectModal() {
  if (!isStorytellerUser.value || hasOpenModal()) {
    return
  }

  openScriptSelectModal()
  await loadAvailableScripts({ force: true })
}

async function handleSelectRoomScript(scriptId) {
  if (scriptUpdating.value) {
    return
  }

  const selection = scriptId && typeof scriptId === 'object' ? scriptId : { scriptId }
  const normalizedScriptId = Number(selection.scriptId)
  if (!Number.isInteger(normalizedScriptId) || normalizedScriptId < 1) {
    return
  }

  const normalizedVersionId = selection.versionId === null || selection.versionId === undefined
    ? null
    : Number(selection.versionId)
  if (
    Number(roomScript.value?.id ?? 0) === normalizedScriptId
    && Number(roomScript.value?.versionId ?? 0) === Number(normalizedVersionId ?? 0)
  ) {
    scriptSelectModalOpen.value = false
    return
  }

  pendingScriptSelection.value = {
    scriptId: normalizedScriptId,
    versionId: normalizedVersionId,
  }
  if (!isWaitStartStatus.value) {
    scriptChangeConfirmOpen.value = true
    return
  }

  const nextScript = await updateRoomScriptOnServer(normalizedScriptId, normalizedVersionId)
  if (nextScript) {
    scriptSelectModalOpen.value = false
    pendingScriptSelection.value = null
  }
}

function closeScriptChangeConfirm() {
  if (scriptChangeConfirmSubmitting.value) return
  scriptChangeConfirmOpen.value = false
  pendingScriptSelection.value = null
}

async function confirmRoomScriptChange() {
  const selection = pendingScriptSelection.value
  if (!selection || scriptChangeConfirmSubmitting.value) return

  scriptChangeConfirmSubmitting.value = true
  try {
    const cleared = await clearRoomGrimoireOnServer()
    if (!cleared) return

    const nextScript = await updateRoomScriptOnServer(selection.scriptId, selection.versionId)
    if (!nextScript) return

    scriptChangeConfirmOpen.value = false
    pendingScriptSelection.value = null
    scriptSelectModalOpen.value = false
  } finally {
    scriptChangeConfirmSubmitting.value = false
  }
}

async function handleDistributeRoles(payload) {
  if (roleDealSubmitting.value || seatTokenRolesUpdating.value || !canDealRolesNow.value) return
  roleDealError.value = ''
  if (!isStorytellerUser.value) {
    return
  }

  const townsfolkRoleIds = Array.isArray(payload?.townsfolkRoleIds) ? payload.townsfolkRoleIds : []
  const outsiderRoleIds = Array.isArray(payload?.outsiderRoleIds) ? payload.outsiderRoleIds : []
  const minionRoleIds = Array.isArray(payload?.minionRoleIds) ? payload.minionRoleIds : []
  const demonRoleIds = Array.isArray(payload?.demonRoleIds) ? payload.demonRoleIds : []

  const selectedRoleIds = [
    ...townsfolkRoleIds,
    ...outsiderRoleIds,
    ...minionRoleIds,
    ...demonRoleIds,
  ]
    .map((value) => String(value ?? '').trim())
    .filter((value) => value.length > 0)

  const seatIds = roleDealTargetSeatIds.value
  if (!seatIds.length || selectedRoleIds.length !== seatIds.length) {
    roleDealError.value = 'Состав стола изменился. Проверьте количество оставшихся ролей.'
    return
  }

  const shuffledRoleIds = shuffled(selectedRoleIds)
  const nextSeatRoleMap = {}

  seatIds.forEach((seatId, index) => {
    const roleId = shuffledRoleIds[index]
    if (typeof roleId === 'string' && roleId.length > 0) {
      nextSeatRoleMap[seatId] = roleId
    }
  })

  roleDealSubmitting.value = true
  try {
    const updatedSeatRoleMap = await updateRoomSeatTokenRolesOnServer(nextSeatRoleMap, {
      onlyUnassigned: true,
      setStatusFirstNight: isWaitStartStatus.value && !isGardenerLegendActive.value,
      revealSeatIds: isGardenerLegendActive.value || isTorLegendActive.value ? [] : seatIds,
      hiddenSeatIds: isGardenerLegendActive.value || isTorLegendActive.value ? seatIds : [],
    })
    if (updatedSeatRoleMap && typeof updatedSeatRoleMap === 'object') {
      roleDealModalOpen.value = false
      if (Array.isArray(payload?.bluffRoleIds)) await saveBluffRoles(payload.bluffRoleIds)
    } else {
      roleDealError.value = 'Не удалось раздать роли. Попробуйте ещё раз.'
    }
  } finally {
    roleDealSubmitting.value = false
  }
}

async function handleClearEmptySeats() {
  if (chairsUpdating.value) {
    return
  }

  const occupiedSeatSet = new Set(occupiedTableSeatIds.value)
  const nextSeatIds = tableSeatIds.value.filter((seatId) => occupiedSeatSet.has(Number(seatId)))
  await updateRoomSeatIdsOnServer(nextSeatIds)
}

async function handleAddSeat() {
  if (chairsUpdating.value) {
    return
  }

  const existingSeatIds = new Set([...tableSeatIds.value, ...occupiedTableSeatIds.value].map(Number))
  let nextSeatId = null

  for (let seatId = 1; seatId <= 20; seatId += 1) {
    if (!existingSeatIds.has(seatId)) {
      nextSeatId = seatId
      break
    }
  }

  if (nextSeatId === null) {
    return
  }

  await updateRoomSeatIdsOnServer([...tableSeatIds.value, nextSeatId])
}

async function handleRemoveSeatFromTable(seatId) {
  if (chairsUpdating.value) {
    return
  }

  const normalizedSeatId = Number(seatId)
  if (!Number.isInteger(normalizedSeatId) || normalizedSeatId < 1) {
    return
  }

  await updateRoomSeatIdsOnServer(tableSeatIds.value, { removeSeatId: normalizedSeatId })
}

async function handleNominationBegin(payload) {
  if (!isStorytellerUser.value) {
    return
  }

  const nominatorSeatId = Number(payload?.nominatorSeatId ?? 0)
  const nomineeSeatId = Number(payload?.nomineeSeatId ?? 0)
  if (
    !Number.isInteger(nominatorSeatId) ||
    nominatorSeatId < 1 ||
    !Number.isInteger(nomineeSeatId) ||
    nomineeSeatId < 1
  ) {
    return
  }

  await updateRoomNominationOnServer({
    nominatorSeatId,
    nomineeSeatId,
  })
}

async function handleNominationProcessStart(payload) {
  if (!isStorytellerUser.value) {
    return
  }

  const sweepTransitionMs = Math.min(Math.max(Math.round(Number(nominationSweepTransitionMs.value ?? 500)), 50), 5000)
  const sweepHoldMs = Math.min(Math.max(Math.round(Number(nominationSweepHoldMs.value ?? 100)), 0), 5000)
  const sweepStepMs = Math.max(1, sweepTransitionMs + sweepHoldMs)

  await startRoomNominationProcessOnServer({
    withCountdown: Boolean(payload?.withCountdown),
    secretBallot: Boolean(payload?.secretBallot),
    sweepTransitionMs,
    sweepStepMs,
  })
}

async function handleNominationMark() {
  if (!isStorytellerUser.value) {
    return
  }

  await toggleRoomNominationMarkOnServer()
}

async function handleNominationClose() {
  if (!isStorytellerUser.value) {
    return
  }

  await clearRoomNominationOnServer()
}

function openChatPanelAndConversation(member) {
  const targetUserId = Number(member?.id ?? 0)
  if (!Number.isInteger(targetUserId) || targetUserId < 1) {
    return false
  }

  if (!chatOpen.value) {
    toggleLeftSpoiler('chat')
  }

  return openPrivateConversation({
    userId: targetUserId,
    label: String(member?.name ?? '').trim(),
  })
}

const incomingCalls = ref([])
const outgoingCall = ref(null)
const callBusy = ref(false)
watch(roomIdentifier, () => {
  incomingCalls.value = []
  outgoingCall.value = null
})

function reportCallError(error) {
  seatNotice.value = error?.response?.data?.message || 'Не удалось установить звонок.'
  seatNoticeKey.value++
}

function canCallMember(member) {
  if (!member || Number(member.id) === currentUserNumericId.value) return false
  const channel = selectedChannel.value
  if (channel.startsWith('call-') && voiceRoomUsersById.value[channel]?.includes(String(member.id))) return false
  if (isStorytellerUser.value || member.table_seat === 'storyteller') return true
  return !isSpectatorUser.value && !isNightPhase.value && Boolean(member.table_seat)
}

async function handleSeatMemberCallAction(member) {
  if (!canCallMember(member) || callBusy.value || voiceBusy.value || outgoingCall.value) return
  callBusy.value = true
  const identifier = roomIdentifier.value
  try {
    const { data } = await apiClient.post(`/rooms/${encodeURIComponent(identifier)}/calls/${member.id}`)
    if (roomIdentifier.value === identifier) outgoingCall.value = { ...data, name: member.name }
  } catch (error) {
    reportCallError(error)
  } finally {
    callBusy.value = false
  }
}

let callRingtone
watch(incomingCalls, (invites, previous) => {
  const freshInviteArrived = invites.some(invite => !previous.some(old => old.channel === invite.channel))
  if (freshInviteArrived && settingsStore.chatSound !== false) {
    callRingtone ??= new Audio(incomingCallSound)
    playAudioElementWithVolume(callRingtone, settingsStore.chatNotificationVolumePercent)
  }
})
onBeforeUnmount(() => callRingtone?.pause())

function handleVoiceCall(event) {
  if (event.kind === 'invite') {
    if (!incomingCalls.value.some(invite => invite.channel === event.channel)) {
      incomingCalls.value = [...incomingCalls.value, event]
    }
  } else if (outgoingCall.value?.channel === event.channel) {
    outgoingCall.value = null
    if (event.kind === 'accepted') void selectChannel(event.destination)
    else {
      seatNotice.value = 'Собеседник отклонил звонок.'
      seatNoticeKey.value++
    }
  }
}

async function answerVoiceCall(channel, accepted) {
  const invite = incomingCalls.value.find(item => item.channel === channel)
  if (!invite || (accepted && (callBusy.value || voiceBusy.value))) return
  incomingCalls.value = incomingCalls.value.filter(item => item.channel !== channel)
  callBusy.value = true
  try {
    const { data } = await apiClient.post(`/rooms/${encodeURIComponent(invite.identifier)}/calls/${invite.channel}/answer`, { accepted })
    if (accepted && invite.identifier === roomIdentifier.value) await selectChannel(data.destination)
  } catch (error) {
    reportCallError(error)
  } finally {
    callBusy.value = false
  }
}

function storytellerActionsAvailable(member) {
  return member.id !== Number(authStore.user?.id) || (isStorytellerUser.value && storytellers.value.length > 1)
}

async function openStorytellerMenu(event, member) {
  if (!storytellerActionsAvailable(member)) return

  event.preventDefault()
  event.stopPropagation()
  const trigger = event.currentTarget
  const isOwnAvatar = member.id === Number(authStore.user?.id)
  const anchor = trigger.getBoundingClientRect()
  const left = event.clientX || anchor.left
  const top = event.clientY || anchor.bottom
  const menu = {
    member,
    trigger,
    left,
    top,
    shortcuts: isOwnAvatar ? [] : storytellerContactActions.filter(action => action.key !== 'call' || canCallMember(member)),
  }
  storytellerMenuError.value = ''
  storytellerMenu.value = menu
  await nextTick()
  const menuElement = storytellerMenuRef.value?.$el
  if (!menuElement || storytellerMenu.value?.member.id !== member.id) return

  const margin = 8
  storytellerMenu.value = {
    ...menu,
    left: Math.max(margin, Math.min(left, window.innerWidth - menuElement.offsetWidth - margin)),
    top: Math.max(margin, Math.min(top, window.innerHeight - menuElement.offsetHeight - margin)),
  }
  menuElement.querySelector('button:not(:disabled)')?.focus({ preventScroll: true })
}

function closeStorytellerMenu(restoreFocus = false) {
  if (restoreFocus) storytellerMenu.value?.trigger.focus({ preventScroll: true })
  storytellerMenu.value = null
}

function handleStorytellerMenuPointerdown(event) {
  if (storytellerMenu.value && !storytellerMenuRef.value?.$el.contains(event.target)) {
    closeStorytellerMenu()
  }
}

async function handleStorytellerMenuAction(action) {
  const member = storytellerMenu.value?.member
  if (!member) return
  closeStorytellerMenu(true)

  if (action === 'call') {
    handleSeatMemberCallAction(member)
  } else if (action === 'message') {
    openChatPanelAndConversation(member)
  } else if (action === 'remove-storyteller' && isStorytellerUser.value && !moderationBusy.value) {
    await handleRoomModeration(member.id, action)
    storytellerMenuError.value = moderationError.value
  }
}

watch(storytellers, (members) => {
  const member = storytellerMenu.value?.member
  if (member && (!storytellerActionsAvailable(member) || !members.some(host => host.id === member.id))) {
    closeStorytellerMenu()
  }
})

watch(isStorytellerUser, (isStoryteller, wasStoryteller) => {
  if (wasStoryteller && !isStoryteller) clearAllNightInfoUiState()
})

function handleSeatTokenClick(seatId) {
  if (hasGrimoireAccess.value) return
  if (!authStore.isAuthenticated) {
    return
  }

  const normalizedSeatId = Number(seatId)
  if (!Number.isInteger(normalizedSeatId) || normalizedSeatId < 1) {
    return
  }

  if (isStorytellerUser.value) {
    openStorytellerSeatRoleModal(normalizedSeatId)
    return
  }

  void loadAvailableTravelers()
  openSeatTokenRoleModal(normalizedSeatId)
}

const deathPreview = ref(null)

function previewDeathSeats(seats, field) {
  const preview = deathPreview.value
  if (!preview) return seats
  const otherSeats = seats.filter(id => id !== preview.seatId)
  return preview[field] ? [...otherSeats, preview.seatId] : otherSeats
}

const displayedDeadSeats = computed(() => previewDeathSeats(roomDeadSeatIds.value, 'dead'))
const displayedPendingDeaths = computed(() => isStorytellerUser.value
  ? previewDeathSeats(roomModeration.value?.pending_death_seats ?? [], 'pending')
  : [])

async function handleOccupiedSeatAction(payload) {
  const action = String(payload?.action ?? '').trim()
  const seatId = Number(payload?.seatId ?? 0)
  const member = payload?.member && typeof payload.member === 'object' ? payload.member : null
  const memberId = Number(member?.id ?? 0)

  if (!action || !Number.isInteger(seatId) || seatId < 1) {
    return
  }

  if (action === 'toggle-local-alignment') {
    toggleLocalRoleAlignment(seatId)
    return
  }

  if (action === 'update-seat-role') {
    if (memberId > 0) await updateSeatRoleFromStorytellerToken(seatId)
    return
  }

  if (action === 'toggle-mark') {
    await toggleRoomSeatMarkOnServer(seatId)
    return
  }

  if (action === 'toggle-dead') {
    if (deathPreview.value || seatStateUpdating.value) return
    const dead = roomDeadSeatIds.value.includes(seatId)
    const hidden = isNightPhase.value && !dead
    deathPreview.value = {
      seatId,
      dead: !hidden && !dead,
      pending: hidden && !displayedPendingDeaths.value.includes(seatId),
    }
    try {
      await toggleRoomSeatDeadOnServer(seatId)
    } finally {
      deathPreview.value = null
    }
    return
  }

  if (action === 'toggle-dead-vote') {
    await toggleDeadVoteOnServer(seatId)
    return
  }

  if (action === 'wake-seat') {
    openWakeInfoModal(seatId)
    return
  }

  if (!Number.isInteger(memberId) || memberId < 1) {
    return
  }

  if (action === 'message') {
    openChatPanelAndConversation(member)
    return
  }

  if (action === 'call') {
    handleSeatMemberCallAction(member)
  }
}

function openReminderTokensModalForSeat(seatId) {
  const normalizedSeatId = Number(seatId)
  if (!authStore.isAuthenticated || !Number.isInteger(normalizedSeatId) || normalizedSeatId < 1) return
  reminderTokensSeatId.value = normalizedSeatId
  reminderTokensModalOpen.value = true
}

function closeReminderTokensModal() {
  if (reminderTokensSubmitting.value) return
  reminderTokensModalOpen.value = false
  reminderTokensSeatId.value = null
}

async function saveReminderTokens(tokens) {
  if (!authStore.isAuthenticated || reminderTokensSubmitting.value) return
  const seatId = Number(reminderTokensSeatId.value ?? 0)
  if (!Number.isInteger(seatId) || seatId < 1) return

  reminderTokensSubmitting.value = true
  try {
    if (!isStorytellerUser.value) {
      const normalizedTokens = normalizeLocalReminderTokens({ [seatId]: tokens })[String(seatId)] ?? []
      const nextTokensBySeat = { ...localSeatReminderTokens.value }
      const selectedIds = new Set(normalizedTokens.map((token) => token.id))

      Object.entries(nextTokensBySeat).forEach(([otherSeatId, otherTokens]) => {
        if (Number(otherSeatId) === seatId) return
        nextTokensBySeat[otherSeatId] = otherTokens.filter((token) =>
          isRepeatableAlignmentReminderToken(token) || !selectedIds.has(token.id),
        )
      })

      nextTokensBySeat[seatId] = normalizedTokens
      localSeatReminderTokens.value = normalizeLocalReminderTokens(nextTokensBySeat)
      reminderTokensModalOpen.value = false
      reminderTokensSeatId.value = null
      return
    }

    const result = await updateRoomSeatReminderTokensOnServer(seatId, 'add', tokens.at(-1))
    if (result !== null) {
      reminderTokensModalOpen.value = false
      reminderTokensSeatId.value = null
    }
  } finally {
    reminderTokensSubmitting.value = false
  }
}

async function removeReminderToken(payload) {
  if (!authStore.isAuthenticated || reminderTokensSubmitting.value) return
  const seatId = Number(payload?.seatId ?? 0)
  const rawToken = payload?.token
  const tokenId = rawToken && typeof rawToken === 'object'
    ? String(rawToken.id ?? '').trim()
    : `legacy:${String(rawToken ?? '').trim()}`
  if (!Number.isInteger(seatId) || seatId < 1 || !tokenId || tokenId === 'legacy:') return

  if (!isStorytellerUser.value) {
    const currentLocalTokens = localSeatReminderTokens.value?.[seatId] ?? []
    if (!currentLocalTokens.some((token) => String(token?.id ?? '') === tokenId)) return
    localSeatReminderTokens.value = normalizeLocalReminderTokens({
      ...localSeatReminderTokens.value,
      [seatId]: currentLocalTokens.filter((token) => String(token?.id ?? '') !== tokenId),
    })
    return
  }

  reminderTokensSubmitting.value = true
  try {
    await updateRoomSeatReminderTokensOnServer(seatId, 'remove', tokenId)
  } finally {
    reminderTokensSubmitting.value = false
  }
}

async function confirmLeaveGame() {
  if (leaveConfirmSubmitting.value) {
    return
  }

  leaveConfirmSubmitting.value = true

  try {
    if (leaveActionIsSeat.value) {
      const seatLeft = await leaveSeatOnServer()
      if (seatLeft) {
        leaveConfirmOpen.value = false
      }

      return
    }

    await leaveRoomOnServer()
    leaveConfirmOpen.value = false
    await router.push('/')
  } finally {
    leaveConfirmSubmitting.value = false
  }
}

function isTypingTarget(target) {
  if (!(target instanceof HTMLElement)) {
    return false
  }

  if (target.isContentEditable || target.closest('[contenteditable=\"true\"]')) {
    return true
  }

  const tagName = String(target.tagName || '').toLowerCase()
  return tagName === 'input' || tagName === 'textarea' || tagName === 'select'
}

function findHotkeyActionIdByCode(code) {
  const normalizedCode = String(code ?? '').trim()
  if (!normalizedCode) {
    return ''
  }

  const hotkeysMap = settingsHotkeys.value ?? {}
  const entries = Object.entries(hotkeysMap)
  const matchedEntry = entries.find(([, value]) => String(value ?? '').trim() === normalizedCode)

  return matchedEntry ? String(matchedEntry[0] ?? '') : ''
}

function handlePlayHotkeys(event) {
  if (!event || event.defaultPrevented || event.repeat) {
    return
  }

  if (event.ctrlKey || event.altKey || event.metaKey) {
    return
  }

  if (event.key === 'Escape' && storytellerMenu.value) {
    closeStorytellerMenu(true)
    return
  }

  if (settingsModalOpen.value || storytellerInvitation.value) {
    return
  }

  const target = event.target instanceof HTMLElement ? event.target : document.activeElement
  if (isTypingTarget(target)) {
    return
  }

  if (event.key === 'Escape' && seatSettingsActive.value && !playNavOpen.value) {
    closeSeatSettings()
    return
  }

  if (event.key === 'Escape' && fiddlerPicking.value && !nominationUpdating.value && !playNavOpen.value) {
    cancelFiddlerPicking()
    return
  }

  if (event.key === 'Escape' && grimoireRevealState.value && !playNavOpen.value) {
    void cancelGrimoireReveal()
    return
  }

  const actionId = findHotkeyActionIdByCode(event.code)
  if (!actionId) {
    return
  }

  event.preventDefault()

  if (actionId === HOTKEY_ACTION_IDS.participants) {
    openParticipantsModal()
    return
  }

  if (actionId === HOTKEY_ACTION_IDS.settings) {
    openSettingsModal()
    return
  }

  if (actionId === HOTKEY_ACTION_IDS.roles) {
    openScriptRolesModal()
    return
  }

  if (actionId === HOTKEY_ACTION_IDS.raiseHand) {
    toggleRaisedHand({ fromNomination: isNominationActive.value })
    return
  }

  if (!isStorytellerUser.value) {
    return
  }

  if (actionId === HOTKEY_ACTION_IDS.chairs) {
    toggleSeatSettings()
    return
  }

  if (actionId === HOTKEY_ACTION_IDS.timer) {
    openTimerSetupModal()
    return
  }

  if (actionId === HOTKEY_ACTION_IDS.script) {
    void handleOpenScriptSelectModal()
    return
  }

  if (actionId === HOTKEY_ACTION_IDS.legends) {
    handleOpenLegendsModal()
    return
  }

  if (actionId === HOTKEY_ACTION_IDS.dealRoles) {
    handleOpenRoleDealModal()
    return
  }

  if (actionId === HOTKEY_ACTION_IDS.timeOfDay) {
    openTimeOfDaySetupModal()
  }
}

onMounted(async () => {
  window.addEventListener('keydown', handlePlayHotkeys)
  window.addEventListener('pointerdown', handleStorytellerMenuPointerdown)
  window.addEventListener('resize', dismissStorytellerMenu)
  await loadStorytellerInfo()
  await loadRoomPresence()
  await loadAvailableFabled()
  await loadAvailableTravelers()
})

onBeforeUnmount(() => {
  seatNotice.value = ''
  window.removeEventListener('keydown', handlePlayHotkeys)
  window.removeEventListener('pointerdown', handleStorytellerMenuPointerdown)
  window.removeEventListener('resize', dismissStorytellerMenu)
  stopRoomPresencePolling()
  clearRoomPresenceChannel()
  clearAllNightInfoUiState()
})

function dismissStorytellerMenu() {
  closeStorytellerMenu()
}

</script>

<template>
  <section
    class="play-page"
    :class="{
      'voice-open': voiceOpen,
      'chat-open': chatOpen,
      'bluffs-open': canSeeBluffsSpoiler && bluffsOpen,
      'legends-open': canSeeLegendsSpoiler && legendsOpen,
      'is-menu-open': playNavOpen,
      'is-night-phase': isNightPhase,
      'is-grimoire-revealing': isGrimoirePresentationActive,
      'has-grimoire-winner': showVictoryPresentation,
      'grimoire-winner-good': isGameFinished && roomStatusMeta.alignment === 'good',
      'grimoire-winner-evil': isGameFinished && roomStatusMeta.alignment === 'evil',
    }"
  >
    <AppNotification
      v-for="incomingCall in incomingCalls"
      :key="incomingCall.channel"
      title="Входящий звонок"
      icon="ri-phone-line"
      :message="incomingCall.name"
      :duration="40000"
      @close="answerVoiceCall(incomingCall.channel, false)"
    >
      <template #actions>
        <button type="button" :disabled="callBusy || voiceBusy" @click="answerVoiceCall(incomingCall.channel, true)">Ответить</button>
        <button type="button" :disabled="callBusy" @click="answerVoiceCall(incomingCall.channel, false)">Отклонить</button>
      </template>
    </AppNotification>
    <AppNotification
      v-if="outgoingCall"
      :key="outgoingCall.channel"
      title="Вызов отправлен"
      :message="outgoingCall.name"
      :duration="45000"
      @close="outgoingCall = null"
    />
    <AppNotification
      v-if="seatNotice"
      :key="seatNoticeKey"
      :message="seatNotice"
      :duration="6000"
      error
      @close="seatNotice = ''"
    />
    <Transition name="grimoire-dim">
      <div v-if="isGrimoirePresentationActive" class="grimoire-screen-dim" aria-hidden="true"></div>
    </Transition>
    <aside class="left-rail" @scroll.capture="dismissStorytellerMenu">
      <div v-if="storytellers.length" class="storytellers-row" aria-label="Рассказчики">
        <div
          class="storytellers-layout"
          :class="{ 'has-pair': storytellers.length === 2, 'has-cohosts': storytellers.length > 2 }"
          :style="{ '--cohost-columns': Math.ceil((storytellers.length - 1) / 2) }"
        >
          <div v-for="group in storytellerGroups" :key="group.className" :class="group.className">
            <div
              v-for="storyteller in group.members"
              :key="storyteller.id"
              class="storyteller-seat"
              :class="{
                'is-offline': !storyteller.isOnline,
                'is-in-private-voice': privateVoiceMemberIds.includes(String(storyteller.id)),
                'is-private-voice-view': inVoiceChannel,
                'is-menu-open': storytellerMenu?.member.id === storyteller.id,
              }"
              :title="storyteller.name"
              :tabindex="storytellerActionsAvailable(storyteller) ? 0 : undefined"
              :aria-haspopup="storytellerActionsAvailable(storyteller) ? 'menu' : undefined"
              @contextmenu="openStorytellerMenu($event, storyteller)"
            >
              <div class="storyteller-avatar">
                <TableMediaTrack v-if="cameras[storyteller.id]" :track="cameras[storyteller.id]" />
                <img
                  v-else
                  :src="storyteller.avatar || storytellerAvatar"
                  :alt="`Аватар рассказчика ${storyteller.name}`"
                  @error="handleStorytellerAvatarError"
                />
                <VoiceLevelBar :level="voiceLevels[storyteller.id]" />
              </div>
              <i v-if="!storyteller.isOnline" class="storyteller-status-icon ri-wifi-off-line" aria-hidden="true"></i>
              <transition name="storyteller-raised-hand">
                <div v-if="storyteller.hand_raised" class="storyteller-raised-hand" aria-hidden="true">
                  <HandRaiseIcon class="storyteller-raised-hand-icon" />
                </div>
              </transition>
              <div class="storyteller-name">
                <span>{{ storyteller.name }}</span>
                <span
                  v-if="participantAudioStates[String(storyteller.id)]?.microphoneEnabled === false"
                  class="storyteller-audio-status is-microphone-muted"
                  role="img"
                  aria-label="Микрофон выключен"
                  title="Микрофон выключен"
                ><i class="ri-mic-off-line" aria-hidden="true"></i></span>
                <span
                  v-if="participantAudioStates[String(storyteller.id)]?.speakerEnabled === false"
                  class="storyteller-audio-status is-speaker-muted"
                  role="img"
                  aria-label="Звук выключен"
                  title="Звук выключен"
                ><i class="ri-volume-mute-line" aria-hidden="true"></i></span>
              </div>
            </div>
          </div>
        </div>
      </div>
      <p v-if="storytellerMenuError" class="play-rail-error" role="alert">{{ storytellerMenuError }}</p>

      <TableMediaTrack
        v-for="track in audioTracks"
        :key="track.sid"
        :track="track"
        :muted="!speakerEnabled"
        audio
      />
      <VoiceSpoiler
        v-if="voiceChannels.length || activeCallIds.length || inVoiceChannel"
        :call-ids="activeCallIds"
        :may-join-calls="mayJoinCalls"
        :join-locked="channelsLocked"
        :open="voiceOpen"
        :rooms="voiceChannels"
        :selected-room-id="selectedChannel"
        :disabled="voiceBusy"
        :room-users-by-id="voiceDisplayUsersById"
        @toggle="toggleLeftSpoiler('voice')"
        @move-room="selectChannel"
        @leave-room="selectChannel()"
      />

      <ChatSpoiler
        :open="chatOpen"
        :has-unread="hasUnreadChats"
        :tabs="chatTabs"
        :active-tab="activeChatTab"
        :messages="chatMessagesWithRoleColors"
        :draft="chatDraft"
        :show-input="canWriteToActiveChat"
        :compact="settingsStore.chatCompact"
        @toggle="toggleLeftSpoiler('chat')"
        @select-tab="selectChatTab"
        @update:draft="chatDraft = $event"
        @send-message="sendChatMessage"
      />

      <p v-if="bluffError" class="play-bluff-error" role="alert">{{ bluffError }}</p>

      <BluffsSpoiler
        v-if="canSeeBluffsSpoiler"
        :open="bluffsOpen"
        :slots="bluffDisplaySlots"
        @toggle="toggleLeftSpoiler('bluffs')"
        @select-slot="handleBluffSlotSelect"
      />

      <LegendsSpoiler
        v-if="canSeeLegendsSpoiler"
        :open="legendsOpen"
        :legends="legendsWithScenarioRules"
        :can-manage="isStorytellerUser"
        :submitting="legendsUpdating || seatTokenRolesUpdating"
        :dealable-legend-ids="gardenerLegendIds"
        :can-deal-roles="isWaitStartStatus && hasDistributedRolesForAllSeats"
        :vote-legend-id="fiddlerLegendId"
        :can-start-vote="canPickFiddlerCandidates"
        @toggle="toggleLeftSpoiler('legends')"
        @open-picker="handleOpenLegendsModal"
        @remove-legend="removeLegendSelection"
        @deal-roles="handleLegendDealRoles"
        @start-vote="startFiddlerPicking"
      />
    </aside>
    <Transition name="context-menu">
      <TableContextMenu
        v-if="storytellerMenu"
        ref="storytellerMenuRef"
        :label="`Действия для ${storytellerMenu.member.name}`"
        :left="storytellerMenu.left"
        :top="storytellerMenu.top"
        :shortcuts="storytellerMenu.shortcuts"
        :items="isStorytellerUser ? [removeStorytellerAction] : []"
        :disabled-action="moderationBusy ? 'remove-storyteller' : ''"
        fixed
        @action="handleStorytellerMenuAction"
      />
    </Transition>

    <main class="table-main">
      <Transition name="grimoire-stage">
        <div v-if="showVictoryPresentation" key="winner" class="grimoire-center grimoire-victory-message" role="status">
          <div class="grimoire-victory-emblem" aria-hidden="true">
            <i :class="roomStatusMeta.alignment === 'good' ? 'ri-sun-line' : 'ri-moon-clear-line'"></i>
          </div>
          <strong>{{ grimoireWinnerLabel }}</strong>
        </div>
        <div v-else-if="grimoireRevealState === 'masked'" key="covered" class="grimoire-center grimoire-center-action">
          <button type="button" class="grimoire-reveal-button" :disabled="seatTokenRolesUpdating" @click="revealGrimoireRoles">
            <i class="ri-book-open-line" aria-hidden="true"></i>
            <span>{{ seatTokenRolesUpdating ? 'Раскрываем…' : 'Раскрыть роли' }}</span>
          </button>
          <p>Можно раскрывать жетоны по одному</p>
        </div>
      </Transition>
      <div class="table-canvas-overlay table-canvas-overlay--left">
        <div class="table-script-panel">
          <h1 class="table-script-head">
            <span class="table-script-icon" aria-hidden="true">
              <img
                v-if="roomScript.image && !roomScriptImageFailed"
                :src="roomScript.image"
                :alt="roomScript.name"
                loading="lazy"
                @error="handleRoomScriptImageError"
              />
              <i v-else class="ri-file-list-3-line"></i>
            </span>
            <button type="button" class="table-script-title-button" @click="openScriptRolesModal">
              <span class="table-script-title" :style="roomScriptTitleStyle">{{ roomScript.name }}</span>
            </button>
          </h1>
        </div>

        <Transition name="table-timer">
          <div v-if="roomTimerVisible" class="table-timer-badge" :class="roomTimerBadgeClass">
            <span class="table-timer-dial" :style="roomTimerProgressStyle" aria-hidden="true">
              <i :class="roomTimerIsPaused ? 'ri-pause-line' : 'ri-timer-2-line'"></i>
            </span>
            <div class="table-timer-main">
              <strong role="timer" aria-label="Оставшееся время">{{ roomTimerFormatted }}</strong>
              <span class="table-timer-meta">{{ roomTimerMetaText }}</span>
            </div>
          </div>
        </Transition>
      </div>

      <div class="table-canvas-overlay table-canvas-overlay--right" :class="{ 'is-menu-open': playNavOpen }">
        <div class="table-head-right">
          <button
            v-if="canOpenPlayerNightInfo"
            class="play-night-info-button"
            type="button"
            aria-label="Открыть ночную информацию"
            @click="openPlayerNightInfoConversation"
          >
            <i class="ri-moon-foggy-line" aria-hidden="true"></i>
            <span>Ночная информация</span>
          </button>

          <div class="play-media-controls" aria-label="Управление устройствами">
            <button
              class="play-media-toggle"
              :class="{ 'is-off': !speakerEnabled || audioBlocked }"
              type="button"
              :aria-pressed="speakerEnabled"
              :aria-label="speakerEnabled && !audioBlocked ? 'Выключить динамик' : 'Включить динамик'"
              @click="toggleSpeaker"
            >
              <i :class="speakerEnabled && !audioBlocked ? 'ri-volume-up-line' : 'ri-volume-mute-line'" aria-hidden="true"></i>
            </button>

            <button
              class="play-media-toggle"
              :class="{ 'is-off': !microphoneEnabled }"
              type="button"
              :disabled="voiceBusy || nominationMicForcedMute || !mayPublishVoice"
              :aria-pressed="microphoneEnabled"
              :aria-label="microphoneEnabled ? 'Выключить микрофон' : 'Включить микрофон'"
              @click="toggleMicrophone"
            >
              <i :class="microphoneEnabled ? 'ri-mic-line' : 'ri-mic-off-line'" aria-hidden="true"></i>
            </button>

            <button
              class="play-media-toggle"
              :class="{ 'is-off': !cameraEnabled }"
              type="button"
              :disabled="cameraBusy || cameraConnecting || isSpectatorUser"
              :aria-pressed="cameraEnabled"
              :aria-label="cameraEnabled ? 'Выключить камеру' : 'Включить камеру'"
              @click="toggleCamera"
            >
              <i :class="cameraEnabled ? 'ri-camera-line' : 'ri-camera-off-line'" aria-hidden="true"></i>
            </button>
          </div>

          <div class="play-nav" :class="{ open: playNavOpen }">
            <button class="play-nav-toggle" type="button" @click="playNavOpen = !playNavOpen" :aria-expanded="playNavOpen" :aria-label="playNavOpen ? 'Закрыть меню' : 'Открыть меню'">
              <i class="ri-menu-4-line" aria-hidden="true"></i>
            </button>
            <button v-if="playNavOpen" class="play-nav-backdrop" type="button" @click="playNavOpen = false" aria-label="Закрыть меню"></button>

            <GrimoireAccess
              ref="grimoireAccess"
              :key="roomIdentifier"
              :identifier="roomIdentifier"
              :storyteller="isStorytellerUser"
              @update="spectatorGrimoire = $event"
            />
            <nav class="play-nav-links" :inert="!playNavOpen" aria-label="Меню игры">
              <div class="play-menu-tabs ui-tabs" role="tablist" aria-label="Разделы меню">
                <button v-for="tab in playMenuTabs" :key="tab.id" type="button" class="ui-tab" role="tab" :aria-selected="playMenuTab === tab.id" :class="{ 'is-active': playMenuTab === tab.id }" @click="playMenuTab = tab.id">{{ tab.label }}</button>
              </div>
              <AnimatedContent :content-key="playMenuTab">
                <div v-if="playMenuTab === 'game' && isStorytellerUser" class="play-menu-pane" role="tabpanel" aria-label="Партия">
                  <button class="play-nav-link play-nav-action" type="button" @click="handleOpenScriptSelectModal"><i class="ri-book-open-line" aria-hidden="true"></i><span>Набор</span></button>
                  <button class="play-nav-link play-nav-action" type="button" @click="handleOpenRoleDealModal"><i class="ri-shuffle-line" aria-hidden="true"></i><span>Раздать роли</span></button>
                  <button class="play-nav-link play-nav-action" type="button" @click="openTimerSetupModal"><i class="ri-timer-line" aria-hidden="true"></i><span>Таймер</span></button>
                  <button class="play-nav-link play-nav-action" type="button" @click="openTimeOfDaySetupModal"><i class="ri-moon-clear-line" aria-hidden="true"></i><span>Время суток</span></button>

                </div>
                <div v-else-if="playMenuTab === 'room'" class="play-menu-pane" role="tabpanel" aria-label="Комната">
                  <button class="play-nav-link play-nav-action" type="button" @click="openParticipantsModal"><i class="ri-team-line" aria-hidden="true"></i><span>Участники</span></button>
                  <button v-if="isStorytellerUser" class="play-nav-link play-nav-action" type="button" @click="handleReturnEveryoneToTable"><i class="ri-corner-up-left-line" aria-hidden="true"></i><span>На главный стол</span></button>
                  <button v-if="isStorytellerUser" class="play-nav-link play-nav-action" type="button" :aria-pressed="seatSettingsActive" @click="toggleSeatSettings"><i class="ri-layout-grid-line" aria-hidden="true"></i><span>Стулья</span></button>
                  <button v-if="isStorytellerUser" class="play-nav-link play-nav-action is-danger" type="button" :disabled="nominationUpdating" @click="handleClearGrimoire"><i class="ri-eraser-line" aria-hidden="true"></i><span>Очистить гримуар</span></button>
                  <button
                    v-if="isStorytellerUser && canRevealGrimoire"
                    class="play-nav-link play-nav-action"
                    type="button"
                    :disabled="Boolean(roomNomination) || nominationUpdating"
                    :title="roomNomination ? 'Сначала закройте текущее голосование' : undefined"
                    @click="openGrimoireReveal"
                  >
                    <i class="ri-book-3-line" aria-hidden="true"></i><span>Раскрыть гримуар</span>
                  </button>
                  <button
                    v-if="isSpectatorUser"
                    class="play-nav-link play-nav-action"
                    type="button"
                    :disabled="grimoireAccess?.busy || spectatorGrimoire.status === 'pending' || hasGrimoireAccess"
                    @click="grimoireAccess?.request()"
                  >
                    <i class="ri-book-open-line" aria-hidden="true"></i>
                    <span>{{ hasGrimoireAccess ? 'Доступ к гримуару предоставлен' : spectatorGrimoire.status === 'pending' ? 'Запрос отправлен' : 'Запросить доступ к гримуару' }}</span>
                  </button>
                  <p v-if="isSpectatorUser && grimoireAccess?.error" role="alert">{{ grimoireAccess.error }}</p>
                </div>
                <div v-else class="play-menu-pane" role="tabpanel" aria-label="Личное">
                  <button v-if="hasUserTableSeat" class="play-nav-link play-nav-action" type="button" :disabled="handUpdating" @click="toggleRaisedHand"><HandRaiseIcon class="play-nav-hand-icon" aria-hidden="true" /><span>{{ handActionLabel }}</span></button>
                  <button class="play-nav-link play-nav-action" type="button" @click="openSettingsModal"><i class="ri-settings-3-line" aria-hidden="true"></i><span>Настройки</span></button>
                  <button class="play-nav-link play-nav-action play-nav-leave" type="button" @click="leaveGame"><i :class="leaveActionIconClass" aria-hidden="true"></i><span>{{ leaveActionLabel }}</span></button>
                </div>
              </AnimatedContent>
            </nav>
          </div>
        </div>
      </div>

      <GameTable
        :cameras="cameras"
        :voice-levels="voiceLevels"
        :audio-states="participantAudioStates"
        :voice-participants="voiceDisplayUsersById[selectedChannel] ?? []"
        :voice-channel-active="inVoiceChannel"
        :voice-member-ids="privateVoiceMemberIds"
        v-if="!isPresenceLoading"
        :members="roomMembers"
        :seat-ids="tableSeatIds"
        :seat-token-roles="displayedGrimoireSeatTokenRoles"
        :reminder-tokens="displayedReminderTokensBySeat"
        :reminder-role-catalog="roomScriptReminderRoles"
        :removable-reminder-token-ids="localReminderTokenIds"
        :seat-token-orders="tableSeatTokenOrders"
        :night-info-seat-states="visibleNightInfoSeatStates"
        :dead-seat-ids="displayedDeadSeats"
        :pending-death-seats="displayedPendingDeaths"
        :dead-vote-used-seat-ids="roomDeadVoteUsedSeatIds"
        :banshee-ability-seat-ids="roomBansheeAbilitySeatIds"
        :is-night-phase="isNightPhase"
        :grimoire-reveal-state="grimoireRevealState"
        :grimoire-revealed-seat-ids="roomGrimoireRevealedSeatIds"
        :can-take-seat="isSpectatorUser"
        :taking-seat="seatUpdating"
        :can-manage-seats="isStorytellerUser"
        :can-manage-reminder-tokens="authStore.isAuthenticated && !hasGrimoireAccess"
        :managing-seats="tableSeatMenuBusy"
        :seat-settings-active="seatSettingsActive && isStorytellerUser"
        :seat-swap-error="seatSwapError"
        :can-call-member="canCallMember"
        :current-user-id="authStore.user?.id ?? 0"
        :current-user-table-seat="authStore.user?.table_seat ?? ''"
        :neighbor-seat-ids="neighborTableSeatIds"
        :raised-hand-user-ids="raisedHandUserIds"
        :nomination-state="roomNomination"
        :nomination-microphone-stage="nominationMicrophoneStage"
        :table-vote-error="tableVoteError"
        :fiddler-picking="fiddlerPicking"
        @table-vote="updateTableVote"
        @cancel-fiddler-picking="cancelFiddlerPicking"
        :persistent-marked-seat-ids="roomMarkedSeatIds"
        :nomination-syncing="nominationUpdating"
        :hand-updating="handUpdating"
        :role-deal="roomRoleDeal"
        :wake-seat-pick-active="isNightInfoSeatPickerActive"
        @take-seat="handleTakeSeat"
        @remove-seat="handleRemoveSeatFromTable"
        @swap-seat-players="swapRoomSeatPlayersOnServer"
        @occupied-seat-action="handleOccupiedSeatAction"
        @reminder-add="openReminderTokensModalForSeat"
        @reminder-remove="removeReminderToken"
        @seat-token-click="handleSeatTokenClick"
        @grimoire-reveal-seat="revealGrimoireRoleForSeat"
        @wake-seat-pick="handleWakeInfoSeatPicked"
        @nomination-begin="handleNominationBegin"
        @nomination-process-start="handleNominationProcessStart"
        @nomination-mark="handleNominationMark"
        @nomination-close="handleNominationClose"
        @nomination-microphone-stage="advanceNominationMicrophoneStage"
        @toggle-raised-hand="toggleRaisedHand"
        @dead-vote-used="handleDeadVoteUsed"
        @add-seat="handleAddSeat"
        @clear-empty-seats="handleClearEmptySeats"
        @close-seat-settings="closeSeatSettings"
      />
      <div v-else class="play-table-loader" role="status" aria-live="polite" aria-busy="true">
        <div class="play-table-loader-card">
          <i class="ri-loader-4-line play-table-loader-icon" aria-hidden="true"></i>
          <p>Загружаем игровой стол...</p>
        </div>
      </div>
      <Transition name="grimoire-controls">
        <div v-if="isGrimoirePresentationActive && isStorytellerUser && !seatSettingsActive" class="grimoire-reveal-controls">
          <div v-if="showVictoryPresentation" class="grimoire-actions" role="group" aria-label="Управление показом результата">
            <button type="button" class="grimoire-win-button" :disabled="seatTokenRolesUpdating" @click="closeVictoryPresentation">
              <i class="ri-close-line" aria-hidden="true"></i><span>{{ seatTokenRolesUpdating ? 'Закрываем…' : 'Закрыть' }}</span>
            </button>
          </div>
          <div v-else class="grimoire-actions" role="group" aria-label="Завершение игры">
            <button type="button" class="grimoire-win-button is-good" :disabled="grimoireRevealState !== 'revealed' || firstNightUpdating" @click="finishGameWithAlignment('good')">
              <i class="ri-sun-line" aria-hidden="true"></i><span>Победа добра</span>
            </button>
            <button type="button" class="grimoire-win-button is-evil" :disabled="grimoireRevealState !== 'revealed' || firstNightUpdating" @click="finishGameWithAlignment('evil')">
              <i class="ri-moon-clear-line" aria-hidden="true"></i><span>Победа зла</span>
            </button>
            <button type="button" class="grimoire-win-button" :disabled="seatTokenRolesUpdating || firstNightUpdating" @click="cancelGrimoireReveal">
              <span>Отмена</span>
            </button>
          </div>
          <p v-if="grimoireError" class="grimoire-reveal-error" role="alert">{{ grimoireError }}</p>
        </div>
      </Transition>
      <ReminderTokensModal
        :visible="reminderTokensModalOpen && authStore.isAuthenticated"
        :seat-id="getTableSeatNumber(tableSeatIds, reminderTokensSeatId)"
        :all-roles="roomScriptReminderRoles"
        :table-roles="tableReminderRoles"
        :active-npcs="roomFabled"
        :tokens="displayedReminderTokensBySeat[Number(reminderTokensSeatId ?? 0)] ?? []"
        :used-tokens="usedReminderTokens"
        :submitting="reminderTokensSubmitting"
        @close="closeReminderTokensModal"
        @save="saveReminderTokens"
      />
    </main>

    <section class="play-status-cards" aria-label="Статус игры">
      <p class="status-pill">
        <i class="ri-timer-line" aria-hidden="true"></i>
        {{ roomStatusLabel }}
      </p>
      <p class="status-pill status-pill--townsfolk">
        <i class="ri-group-line" aria-hidden="true"></i>
        Горожан: {{ townsfolkCount }}
      </p>
      <p class="status-pill status-pill--outsider">
        <i class="ri-user-unfollow-line" aria-hidden="true"></i>
        Изгоев: {{ outsiderCount }}
      </p>
      <p class="status-pill status-pill--minion">
        <i class="ri-sword-line" aria-hidden="true"></i>
        Приспешников: {{ minionCount }}
      </p>
      <p class="status-pill status-pill--demon">
        <i class="ri-skull-line" aria-hidden="true"></i>
        Демонов: {{ demonCount }}
      </p>
    </section>

    <Transition name="modal" :duration="180" appear>
      <RoleSelectModal
        v-if="roleModalOpen"
        :characters="bluffSelectableRoles"
        modal-title="Выбор роли для блефа"
        :selected-role-id="selectedRoleId"
        @close="closeRoleSelect"
        @select-role="changeBluffRole"
        @clear-role="changeBluffRole(null)"
      />
    </Transition>
    <Transition name="modal" :duration="180" appear>
      <RoleSelectModal
        v-if="seatTokenRoleModalOpen"
        :characters="assignableRoomScriptRoles"
        :travelers="availableTravelers"
        :selected-role-id="selectedSeatTokenRoleId"
        :dimmed-role-ids="seatTokenRoleModalDimmedRoleIds"
        :modal-title="seatTokenRoleModalTitle"
        @close="closeSeatTokenRoleModal"
        @select-role="setSeatTokenRoleForActiveSeat"
        @clear-role="clearSeatTokenRoleForActiveSeat"
      />
    </Transition>
    <Transition name="modal" :duration="180" appear>
      <RoleSelectModal
        v-if="storytellerSeatRoleModalOpen && isStorytellerUser"
        :characters="assignableRoomScriptRoles"
        :travelers="availableTravelers"
        :selected-role-id="storytellerSeatRoleSelectedId"
        :dimmed-role-ids="storytellerSeatRoleModalDimmedRoleIds"
        :modal-title="storytellerSeatRoleModalTitle"
        @close="closeStorytellerSeatRoleModal"
        @select-role="assignStorytellerSeatRole"
        @clear-role="clearStorytellerSeatRole"
      />
    </Transition>
    <Transition name="modal" :duration="180" appear>
      <FabledSelectModal
        v-if="legendsModalOpen && isStorytellerUser"
        :legends="availableFabled"
        :selected-legend-ids="selectedLegendIds"
        :bootlegger-rules="roomBootleggerRules"
        :submitting="legendsUpdating"
        @close="closeLegendsModal"
        @toggle-legend="toggleLegendSelection"
      />
    </Transition>

    <Transition name="modal" :duration="180" appear>
      <SettingsModal v-if="settingsModalOpen" @close="settingsModalOpen = false" />
    </Transition>
    <Transition name="modal" :duration="180" appear>
      <ParticipantsModal
        v-if="participantsModalOpen"
        :members="roomMembers"
        :seat-ids="tableSeatIds"
        :can-call-member="canCallMember"
        @call="handleSeatMemberCallAction"
        :can-moderate="isStorytellerUser"
        :pending-user-ids="roomModeration?.pending_user_ids"
        :grimoire-requests="spectatorGrimoire.requests"
        :moderation-busy="moderationBusy"
        :moderation-error="moderationError"
        @moderate="handleRoomModeration"
        @close="participantsModalOpen = false"
      />
    </Transition>
    <Transition name="modal" :duration="180" appear>
      <LeaveGameConfirmModal
        v-if="storytellerInvitation"
        title="Приглашение стать рассказчиком"
        :description="`${storytellerInvitation.inviter_name} предлагает вам вести эту игру вместе. Если вы примете приглашение, ваше место за столом освободится.`"
        confirm-label="Принять"
        cancel-label="Отклонить"
        submitting-label="Отправляем…"
        :destructive="false"
        :submitting="invitationBusy"
        :error="invitationError"
        @confirm="handleStorytellerInvitation(true)"
        @close="handleStorytellerInvitation(false)"
      />
    </Transition>
    <Transition name="modal" :duration="180" appear>
      <ScriptSelectModal
        v-if="scriptSelectModalOpen && isStorytellerUser"
        :scripts="availableScripts"
        :favorite-scripts="favoriteScripts"
        :current-script-id="roomScript.id"
        :current-script-version-id="roomScript.versionId"
        :loading="scriptsLoading"
        :submitting="scriptUpdating"
        @close="closeScriptSelectModal"
        @select-script="handleSelectRoomScript"
      />
    </Transition>
    <Transition name="modal" :duration="180" appear>
      <RoleDealModal
        v-if="roleDealModalOpen && isStorytellerUser"
        :roles="roomScriptRoles"
        :initial-bluff-role-ids="bluffRoleIds"
        :assigned-role-ids="assignedRoleDealIds"
        :submitting="roleDealSubmitting || seatTokenRolesUpdating"
        :error-message="roleDealError"
        :is-available="canDealRolesNow"
        :gardener-active="isGardenerLegendActive"
        :tor-active="isTorLegendActive"
        :pope-active="isPopeLegendActive"
        :required-townsfolk="roleDealRequirements.townsfolk"
        :required-outsider="roleDealRequirements.outsider"
        :required-minion="roleDealRequirements.minion"
        :required-demon="roleDealRequirements.demon"
        :seats-count="roleDealRequirements.seatsCount"
        :total-players-count="roleDealRequirements.seatsCount + travelerSeatCount"
        :already-assigned-players-count="travelerSeatCount"
        @close="closeRoleDealModal"
        @distribute="handleDistributeRoles"
      />
    </Transition>
    <Transition name="modal" :duration="180" appear>
      <TimerModal
        v-if="timerModalOpen && isStorytellerUser"
        :timer="roomTimerModalState"
        :submitting="timerUpdating"
        @close="closeTimerModalDialog"
        @start="handleStartRoomTimer"
        @clear="handleClearRoomTimer"
      />
    </Transition>
    <Transition name="modal" :duration="180" appear>
      <TimeOfDayModal
        v-if="timeOfDayModalOpen && isStorytellerUser"
        :submitting="firstNightUpdating"
        title="Время суток"
        :description="timeOfDayModalDescription"
        :actions="timeOfDayModalActions"
        submitting-label="Переходим..."
        @close="closeTimeOfDayModalDialog"
        @action="handleTimeOfDayAction"
      />
    </Transition>
    <Transition name="modal" :duration="180" appear>
      <WakeInfoModal
        ref="wakeInfoModalRef"
        v-if="wakeInfoModalOpen && isStorytellerUser"
        :visible="!wakeInfoSeatPickerActive"
        :is-first-night="isFirstNightOrderPhase"
        :seat-id="Number(wakeInfoSeatId ?? 0)"
        :seat-ids="tableSeatIds"
        :members="roomMembers"
        :roles="roomScriptRoles"
        :travelers="availableTravelers"
        :bluff-role-ids="bluffRoleIds"
        :bluff-characters="roomScriptRoles"
        :bluff-selectable-characters="bluffSelectableRoles"
        :seat-role-ids="roomSeatTokenRoleIds"
        :seat-token-roles="displayedGrimoireSeatTokenRoles"
        :target-role="wakeInfoTargetRole"
        :storyteller-hints="wakeInfoStorytellerHints"
        @pick-player="handleWakeInfoPickPlayer"
        @submit-sequence="handleWakeInfoSubmit"
        @update-bluff-roles="saveBluffRoles"
        @close="closeWakeInfoModal"
      />
    </Transition>
    <Transition name="modal" :duration="180" appear>
      <NightInfoExchangeModal
        ref="incomingNightInfoModalRef"
        v-if="incomingNightInfoCurrent"
        :visible="incomingNightInfoModalOpen && !incomingNightInfoSeatPickerActive"
        :incoming-night-info="incomingNightInfoCurrent"
        :conversation-history="incomingNightInfoConversationHistory"
        modal-title="Ночная информация"
        :current-user-id="currentUserNumericId"
        :storyteller-user-id="storytellerUserId"
        :roles="roomScriptRoles"
        :travelers="availableTravelers"
        :seat-ids="tableSeatIds"
        :members="roomMembers"
        :seat-role-ids="roomSeatTokenRoleIds"
        :seat-token-roles="displayedGrimoireSeatTokenRoles"
        :bluff-role-ids="bluffRoleIds"
        :bluff-characters="roomScriptRoles"
        :bluff-selectable-characters="bluffSelectableRoles"
        :submitting="incomingNightInfoSubmitting"
        :show-numbers="false"
        :hidden-quick-card-ids="['good', 'evil']"
        :center-quick-signals="true"
        @pick-player="handleIncomingNightInfoPickPlayer"
        @submit-sequence="handleIncomingNightInfoSubmit"
        @update-bluff-roles="saveBluffRoles"
        @open-grimoire="openNightGrimoire"
        @close="closeIncomingNightInfoModal"
      />
    </Transition>
    <Transition name="modal" :duration="180" appear>
      <NightInfoExchangeModal
        ref="storytellerNightReplyModalRef"
        v-if="storytellerNightReplyCurrent && storytellerNightReplyModalOpen"
        :visible="storytellerNightReplyModalOpen && !storytellerNightReplySeatPickerActive"
        :incoming-night-info="storytellerNightReplyCurrent"
        :conversation-history="storytellerNightReplyConversationHistory"
        :modal-title="storytellerNightReplyModalTitle"
        :current-user-id="currentUserNumericId"
        :storyteller-user-id="storytellerUserId"
        :roles="roomScriptRoles"
        :travelers="availableTravelers"
        :seat-ids="tableSeatIds"
        :members="roomMembers"
        :seat-role-ids="roomSeatTokenRoleIds"
        :seat-token-roles="displayedGrimoireSeatTokenRoles"
        :bluff-role-ids="bluffRoleIds"
        :bluff-characters="roomScriptRoles"
        :bluff-selectable-characters="bluffSelectableRoles"
        :submitting="storytellerNightReplySubmitting"
        :show-statement-cards="true"
        :can-send-grimoire="storytellerNightReplyCanSendGrimoire"
        :storyteller-hints="nightReplyStorytellerHints"
        @pick-player="handleStorytellerNightReplyPickPlayer"
        @submit-sequence="handleStorytellerNightReplySubmit"
        @update-bluff-roles="saveBluffRoles"
        @open-grimoire="openNightGrimoire"
        @close="closeStorytellerNightReplyModal"
      />
    </Transition>
    <NightGrimoireModal
      v-if="nightGrimoireModalOpen"
      :grimoire="nightGrimoireSnapshot"
      :roles="roomScriptRoles"
      :travelers="availableTravelers"
      :reminder-roles="roomScriptReminderRoles"
      :can-apply-to-table="authStore.isAuthenticated && !isStorytellerUser"
      @apply-to-table="applyNightGrimoireToTable"
      @close="closeNightGrimoire"
    />
    <Transition name="modal" :duration="180" appear>
      <ScriptRolesModal
        v-if="scriptRolesModalOpen"
        :script-name="roomScript.name"
        :script-color="roomScript.color"
        :roles="roomScriptRoles"
        :special-roles="roomScriptSpecialRoles"
        :seats="roomSeatIds"
        :seat-role-ids="roomSeatTokenRoleIds"
        :lil-monsta-seat-ids="lilMonstaSeatIds"
        :can-wake-players="isStorytellerUser && isNightPhase"
        @wake-seat="handleScriptRoleWake"
        @close="scriptRolesModalOpen = false"
      />
    </Transition>
    <Transition name="modal" :duration="180" appear>
      <LeaveGameConfirmModal
        v-if="leaveConfirmOpen || leaveConfirmSubmitting"
        :submitting="leaveConfirmSubmitting"
        :title="leaveConfirmTitle"
        :description="leaveConfirmDescription"
        :confirm-label="leaveConfirmButtonLabel"
        :submitting-label="leaveConfirmSubmittingLabel"
        @close="closeLeaveConfirmModal"
        @confirm="confirmLeaveGame"
      />
    </Transition>
    <Transition name="modal" :duration="180" appear>
      <LeaveGameConfirmModal
        v-if="scriptChangeConfirmOpen || scriptChangeConfirmSubmitting"
        :submitting="scriptChangeConfirmSubmitting"
        title="Сменить сценарий?"
        description="Текущая партия завершится. Гримуар, роли, метки и голоса будут очищены, а комната вернётся к подготовке новой игры. Продолжить?"
        confirm-label="Сменить сценарий"
        submitting-label="Очищаем гримуар…"
        @close="closeScriptChangeConfirm"
        @confirm="confirmRoomScriptChange"
      />
    </Transition>
    <Transition name="modal" :duration="180" appear>
      <LeaveGameConfirmModal
        v-if="clearGrimoireConfirmOpen || clearGrimoireConfirmSubmitting"
        :submitting="clearGrimoireConfirmSubmitting"
        title="Очистить Гримуар?"
        description="Это действие удалит все роли токенов на столе, снимет все метки и переведет комнату в статус ожидания начала."
        confirm-label="Очистить Гримуар"
        submitting-label="Очищаем..."
        @close="closeClearGrimoireConfirmModal"
        @confirm="confirmClearGrimoire"
      />
    </Transition>
  </section>
</template>

<style scoped lang="scss" src="@/assets/scss/pages/play.scss"></style>
