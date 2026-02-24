import { computed, ref } from 'vue'

const ROOM_PRESENCE_REFRESH_MS = 5000
const SCRIPT_ROLE_TEAMS = new Set(['townsfolk', 'outsider', 'minion', 'demon'])
const DEFAULT_TABLE_SEAT_IDS = Array.from({ length: 12 }, (_, index) => index + 1)
const MAX_TABLE_SEAT_ID = 20

function mapRoomScript(script) {
  if (script && typeof script === 'object') {
    return {
      name: String(script.name || '—'),
      image: typeof script.image === 'string' && script.image.trim().length > 0 ? script.image.trim() : null,
    }
  }

  if (typeof script === 'string' && script.trim().length > 0) {
    return {
      name: script.trim(),
      image: null,
    }
  }

  return {
    name: '—',
    image: null,
  }
}

function mapScriptRoles(script) {
  const roles = Array.isArray(script?.json) ? script.json : []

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
      image: typeof role.image === 'string' && role.image.trim().length > 0 ? role.image.trim() : null,
      ability: String(role.ability ?? '').trim(),
    }))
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
  onEventMessage,
  onCommonMessage,
  onPrivateMessage,
}) {
  const emitEventMessage = typeof onEventMessage === 'function' ? onEventMessage : () => {}
  const emitCommonMessage = typeof onCommonMessage === 'function' ? onCommonMessage : () => {}
  const emitPrivateMessage = typeof onPrivateMessage === 'function' ? onPrivateMessage : () => {}

  const storytellerName = ref('Ведущий')
  const storytellerAvatar = ref(defaultAvatarImage)

  const roomScript = ref({
    name: '—',
    image: null,
  })
  const roomScriptRoles = ref([])
  const roomScriptImageFailed = ref(false)

  const roomMembers = ref([])
  const roomSeatIds = ref([...DEFAULT_TABLE_SEAT_IDS])
  const roomPresenceRoomId = ref(null)
  const seatUpdating = ref(false)
  const seatReleaseUpdating = ref(false)
  const chairsUpdating = ref(false)
  const isPresenceLoading = ref(true)
  const presenceInitialized = ref(false)
  const leavingRoom = ref(false)
  const leavingSeat = ref(false)
  const leftRoomSynced = ref(false)

  let roomPresenceTimer = null
  let roomPresenceChannelName = ''
  let userChatRealtimeChannelName = ''
  let connectedMemberIds = new Set()
  let hasPresenceRoster = false

  const isStorytellerUser = computed(() => {
    const seat = String(authStore.user?.table_seat ?? '').trim().toLowerCase()
    return seat === 'storyteller'
  })

  const isSpectatorUser = computed(() => {
    if (!authStore.user) return false
    const seat = String(authStore.user?.table_seat ?? '').trim()
    return seat.length === 0
  })

  function applyRoomScript(script) {
    roomScript.value = mapRoomScript(script)
    roomScriptRoles.value = mapScriptRoles(script)
    roomScriptImageFailed.value = false
  }

  function applyStorytellerFromUser(user) {
    if (!user) return

    const nextName = String(user.name ?? '').trim()
    storytellerName.value = nextName || 'Ведущий'
    storytellerAvatar.value = user.avatar || defaultAvatarImage
  }

  async function loadStorytellerInfo() {
    const identifier = roomIdentifier.value
    if (!identifier) return

    try {
      const { data } = await apiClient.get(`/rooms/${encodeURIComponent(identifier)}`, {
        params: { _t: Date.now() },
      })
      const roomData = data?.data ?? null
      applyRoomScript(roomData?.script ?? null)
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

  function handleStorytellerAvatarError() {
    storytellerAvatar.value = defaultAvatarImage
  }

  function handleRoomScriptImageError() {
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

    return [...uniqueSeatIds].sort((left, right) => left - right)
  }

  function applyRoomSeatIds(values) {
    roomSeatIds.value = normalizeRoomSeatIds(values)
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

    return {
      id: memberId,
      name: String(member.name ?? `Игрок ${memberId}`),
      avatar:
        typeof member.avatar === 'string' && member.avatar.trim().length > 0 ? member.avatar.trim() : null,
      table_seat:
        typeof member.table_seat === 'string' && member.table_seat.trim().length > 0
          ? member.table_seat.trim()
          : null,
      isOnline: isMemberOnline(memberId),
    }
  }

  function syncStorytellerFromRoomMembers() {
    const storyteller = roomMembers.value.find((member) => member.table_seat === 'storyteller')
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

  function extractSeatNumber(tableSeat) {
    const value = String(tableSeat ?? '').trim().toLowerCase()
    if (!value) return null

    const seatMatch = value.match(/^seat[-_\s]?(\d+)$/)
    const numericMatch = value.match(/^(\d+)$/)
    const seatString = seatMatch?.[1] ?? numericMatch?.[1] ?? null
    if (!seatString) return null

    const parsedSeat = Number(seatString)
    if (!Number.isInteger(parsedSeat) || parsedSeat < 1 || parsedSeat > 12) {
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
    connectedMemberIds = new Set()
    hasPresenceRoster = false
  }

  function handleRoomPresenceEvent(eventName, event) {
    if (eventName === '.room.presence.synced') {
      if (Array.isArray(event?.table_seat_ids)) {
        applyRoomSeatIds(event.table_seat_ids)
      }

      const syncedMembers = event?.members
      if (Array.isArray(syncedMembers)) {
        applyRoomMembers(syncedMembers)
      } else if (event?.updated_member) {
        upsertRoomMember(event.updated_member)
      }

      return
    }

    if (eventName === '.room.table.joined') {
      upsertRoomMember(event?.player)
      return
    }

    if (eventName === '.room.table.left') {
      removeRoomMember(event?.player)
      return
    }

    if (eventName === '.room.seat.joined') {
      const playerId = Number(event?.player_id)
      const seat = typeof event?.seat === 'string' ? event.seat : null
      const updated = updateRoomMemberSeat(playerId, seat)

      if (Number(authStore.user?.id) === playerId) {
        authStore.patchUser({
          table_seat: seat,
        })
      }

      if (!updated && Number(authStore.user?.id) === playerId) {
        upsertRoomMember({
          id: authStore.user?.id,
          name: authStore.user?.name,
          avatar: authStore.user?.avatar,
          table_seat: seat,
        })
      }

      return
    }

    if (eventName === '.room.seat.left') {
      const playerId = Number(event?.player_id)
      updateRoomMemberSeat(playerId, null)

      if (Number(authStore.user?.id) === playerId) {
        authStore.patchUser({
          table_seat: null,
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

  function connectRoomPresenceChannel(roomId) {
    const normalizedRoomId = Number(roomId)
    if (!Number.isFinite(normalizedRoomId) || normalizedRoomId <= 0) {
      return false
    }

    const presenceChannel = ensureRoomPresenceChannel({
      roomId: normalizedRoomId,
      currentChannelName: roomPresenceChannelName,
      onHere: applyPresenceSnapshot,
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
      onError: () => {
        userChatRealtimeChannelName = ''
      },
    })

    userChatRealtimeChannelName = userChatChannel.channelName
    return userChatChannel.connected
  }

  async function loadRoomPresence(options = {}) {
    const { silent = false } = options
    const identifier = roomIdentifier.value

    if (!authStore.isAuthenticated || !identifier) {
      applyRoomMembers([])
      applyRoomSeatIds(DEFAULT_TABLE_SEAT_IDS)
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

    const knownRoomId = Number(authStore.user?.room_id)
    if (Number.isFinite(knownRoomId) && knownRoomId > 0) {
      connectRoomPresenceChannel(knownRoomId)
    }

    try {
      const { data } = await apiClient.get(`/rooms/${encodeURIComponent(identifier)}/presence`, {
        params: {
          _t: Date.now(),
          sync_messages: silent ? 0 : 1,
        },
      })

      const members = Array.isArray(data?.data?.members) ? data.data.members : []
      applyRoomMembers(members)
      applyRoomSeatIds(data?.data?.room?.table_seat_ids)

      const nextRoomId = Number(data?.data?.room?.id)
      if (Number.isFinite(nextRoomId) && nextRoomId > 0) {
        roomPresenceRoomId.value = nextRoomId
        connectRoomPresenceChannel(nextRoomId)
      } else {
        roomPresenceRoomId.value = null
        clearRoomPresenceChannel()
        startRoomPresencePolling()
      }
    } catch {
      if (!silent) {
        applyRoomMembers([])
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
    if (!Number.isInteger(normalizedSeat) || normalizedSeat < 1 || normalizedSeat > 12) {
      return
    }

    if (isSeatOccupiedByAnotherPlayer(normalizedSeat)) {
      return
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
        })
      }
    } catch {
      await loadRoomPresence({ silent: true })
    } finally {
      seatUpdating.value = false
    }
  }

  async function updateRoomSeatIdsOnServer(nextSeatIds) {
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
      })

      const payloadSeatIds = data?.data?.table_seat_ids
      if (Array.isArray(payloadSeatIds)) {
        applyRoomSeatIds(payloadSeatIds)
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
        })
      } else {
        authStore.patchUser({
          table_seat: null,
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

  async function releaseSeatForUserOnServer(userId) {
    if (seatReleaseUpdating.value || chairsUpdating.value || !authStore.isAuthenticated || !isStorytellerUser.value) {
      return false
    }

    const identifier = roomIdentifier.value
    if (!identifier) {
      return false
    }

    const normalizedUserId = Number(userId)
    if (!Number.isInteger(normalizedUserId) || normalizedUserId < 1) {
      return false
    }

    seatReleaseUpdating.value = true

    try {
      await apiClient.post(`/rooms/${encodeURIComponent(identifier)}/seat/release`, {
        user_id: normalizedUserId,
      })
      return true
    } catch {
      await loadRoomPresence({ silent: true })
      return false
    } finally {
      seatReleaseUpdating.value = false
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
        })
      }
    } catch {
      authStore.patchUser({
        room_id: null,
        table_seat: null,
      })
    } finally {
      leavingRoom.value = false
      leftRoomSynced.value = true
      applyRoomMembers([])
      roomPresenceRoomId.value = null
    }
  }

  return {
    roomMembers,
    roomSeatIds,
    seatUpdating,
    seatReleaseUpdating,
    chairsUpdating,
    isPresenceLoading,
    storytellerName,
    storytellerAvatar,
    roomScript,
    roomScriptRoles,
    roomScriptImageFailed,
    isStorytellerUser,
    isSpectatorUser,
    handleStorytellerAvatarError,
    handleRoomScriptImageError,
    loadStorytellerInfo,
    loadRoomPresence,
    startRoomPresencePolling,
    stopRoomPresencePolling,
    clearRoomPresenceChannel,
    updateRoomSeatIdsOnServer,
    takeSeat,
    leaveSeatOnServer,
    releaseSeatForUserOnServer,
    leaveRoomOnServer,
  }
}
