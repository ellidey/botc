import { computed, ref, watch } from 'vue'
import lowShortBeepSoundUrl from '@/assets/sound/low-short-beep.wav'
import { playAudioElementWithVolume } from '@/lib/sound'
import { useSettingsStore } from '@/stores/settings'

const INITIAL_CHAT_MESSAGES = {
  private: [],
  'storyteller-direct': [],
  common: [],
  events: [],
}
const STORYTELLER_THREAD_TAB_PREFIX = 'storyteller-thread-'
const PEER_THREAD_TAB_PREFIX = 'peer-thread-'

function createInitialChatMessages() {
  return {
    private: [...INITIAL_CHAT_MESSAGES.private],
    'storyteller-direct': [...INITIAL_CHAT_MESSAGES['storyteller-direct']],
    spectators: [],
    common: [...INITIAL_CHAT_MESSAGES.common],
    events: [...INITIAL_CHAT_MESSAGES.events],
  }
}

function formatMessageTime(date = new Date()) {
  return date.toLocaleTimeString('ru-RU', {
    hour: '2-digit',
    minute: '2-digit',
  })
}

function parseExternalMessageTime(value) {
  const raw = String(value ?? '').trim()
  if (!raw) return ''

  const parsedDate = new Date(raw)
  if (Number.isNaN(parsedDate.getTime())) {
    const plainTimeMatch = raw.match(/^\d{1,2}:\d{2}$/)
    return plainTimeMatch ? raw : ''
  }

  return formatMessageTime(parsedDate)
}

function normalizeCallback(callback) {
  return typeof callback === 'function' ? callback : null
}

function normalizeUserIdList(values) {
  if (!Array.isArray(values)) return []

  const uniqueIds = new Set()
  values.forEach((value) => {
    const userId = Number(value)
    if (Number.isInteger(userId) && userId > 0) {
      uniqueIds.add(userId)
    }
  })

  return [...uniqueIds]
}

function normalizeRoomMembers(values) {
  return Array.isArray(values) ? values : []
}

export function usePlayChat({
  isChatOpen,
  isStorytellerUser,
  isSpectatorUser,
  spectatorGrimoire,
  storytellerName,
  storytellerUserId,
  storytellerIds,
  currentUserId,
  roomMembers,
  allowedPeerPrivateUserIds,
  sendCommonMessageRequest,
  sendStorytellerMessageRequest,
  sendPrivateMessageRequest,
}) {
  const settingsStore = useSettingsStore()
  const activeChatTab = ref('common')
  const chatDraft = ref('')
  const chatMessageSeq = ref(1000)
  const seenEventMessageIds = new Set()
  const seenCommonMessageIds = new Set()
  const seenPrivateMessageIds = new Set()
  const commonMessageSending = ref(false)
  const privateMessageSending = ref(false)
  const requestCommonMessage = normalizeCallback(sendCommonMessageRequest)
  const requestStorytellerMessage = normalizeCallback(sendStorytellerMessageRequest)
  const requestPrivateMessage = normalizeCallback(sendPrivateMessageRequest)
  let storytellerPrivateMessageAudio = null

  const chatMessagesByTab = ref(createInitialChatMessages())
  const storytellerPrivateTabs = ref([])
  const peerPrivateTabs = ref([])
  const hiddenPeerPrivateTabs = ref([])
  const unreadStaticTabs = ref({
    private: false,
    'storyteller-direct': false,
    spectators: false,
    common: false,
  })
  const normalizedAllowedPeerUserIds = computed(
    () => new Set(normalizeUserIdList(allowedPeerPrivateUserIds?.value ?? allowedPeerPrivateUserIds)),
  )
  const normalizedRoomMembers = computed(() => normalizeRoomMembers(roomMembers?.value ?? roomMembers))
  const notificationSoundVolumePercent = computed(() => {
    if (settingsStore.chatSound === false) {
      return 0
    }

    return Number(
      settingsStore.chatNotificationVolumePercent
      ?? settingsStore.soundVolumePercent
      ?? 50,
    )
  })

  function withChatTabUnread(tab) {
    if (!tab || typeof tab !== 'object') {
      return tab
    }

    const tabId = String(tab.id ?? '').trim()
    if (!tabId || tabId === 'events' || Object.prototype.hasOwnProperty.call(tab, 'hasUnread')) {
      return tab
    }

    return {
      ...tab,
      hasUnread: Boolean(unreadStaticTabs.value[tabId]),
    }
  }

  const chatTabs = computed(() => {
    if (isStorytellerUser.value) {
      return [
        ...storytellerPrivateTabs.value,
        { id: 'private', label: 'Приватный' },
        { id: 'spectators', label: 'Зрители' },
        { id: 'common', label: 'Общий' },
        { id: 'events', label: 'События' },
      ]
    }

    const storytellerLabel = storytellerName.value.trim() || 'Ведущий'
    const nonStorytellerTabs = [
      ...peerPrivateTabs.value,
      {
        id: 'storyteller-direct',
        label: storytellerLabel,
        isGold: true,
      },
      { id: 'common', label: 'Общий' },
      { id: 'events', label: 'События' },
    ]

    if (isSpectatorUser.value) {
      return [
        { id: 'spectators', label: 'Зрители' },
        ...(spectatorGrimoire?.value?.granted ? [{ id: 'grimoire-private', label: 'Приватный' }] : []),
        ...storytellerIds.value.map(id => {
          const tabId = peerThreadTabId(id)
          return {
            id: tabId,
            label: roomMemberNameById(id),
            isGold: true,
            hasUnread: peerPrivateTabs.value.some(tab => tab.id === tabId && tab.hasUnread),
          }
        }),
        { id: 'common', label: 'Общий' },
        { id: 'events', label: 'События' },
      ]
    }

    return nonStorytellerTabs
  })

  const chatTabsWithUnread = computed(() => chatTabs.value.map(withChatTabUnread))
  const currentChatMessages = computed(() => {
    if (activeChatTab.value === 'grimoire-private' && spectatorGrimoire?.value?.granted) {
      return (spectatorGrimoire.value.messages ?? []).map(message => ({
        ...message,
        author: [message.author, message.recipient].filter(Boolean).join(' → '),
        time: parseExternalMessageTime(message.created_at),
      }))
    }
    return chatMessagesByTab.value[activeChatTab.value] ?? []
  })
  const hasUnreadChats = computed(() =>
    chatTabsWithUnread.value.some((tab) => tab?.id !== 'events' && Boolean(tab?.hasUnread)),
  )
  const canWriteToActiveChat = computed(() => {
    const activeTabId = String(activeChatTab.value ?? '').trim()

    if (activeTabId === 'events') {
      return false
    }

    if (isSpectatorUser.value) {
      return activeTabId === 'spectators' || storytellerIds.value.some(id => peerThreadTabId(id) === activeTabId)
    }

    if (isStorytellerUser.value && activeTabId === 'private') {
      return false
    }

    return true
  })

  watch(
    chatTabsWithUnread,
    (tabs) => {
      if (!Array.isArray(tabs) || tabs.length === 0) {
        activeChatTab.value = ''
        return
      }

      const hasActiveTab = tabs.some((tab) => tab.id === activeChatTab.value)
      if (hasActiveTab) return

      const defaultTab = tabs.find((tab) => tab.id === 'common')?.id ?? tabs[0].id
      activeChatTab.value = defaultTab
    },
    { immediate: true },
  )

  watch(
    () => isChatSpoilerOpen(),
    (isOpen) => {
      if (!isOpen) return

      const currentTabId = String(activeChatTab.value ?? '').trim()
      if (!currentTabId) return

      clearChatTabUnread(currentTabId)
    },
  )

  watch(
    [normalizedAllowedPeerUserIds, isStorytellerUser],
    ([allowedUserIds, storytellerMode]) => {
      const allowedSet = storytellerMode ? new Set() : (allowedUserIds instanceof Set ? allowedUserIds : new Set())
      restorePeerPrivateTabs(allowedSet)
      removePeerPrivateTabsExcept(allowedSet)
    },
    { immediate: true },
  )

  function selectChatTab(tabId) {
    if (activeChatTab.value === tabId) return
    const previousTabId = activeChatTab.value
    activeChatTab.value = tabId
    clearChatTabUnread(tabId)

    if (isStorytellerUser.value) {
      hideStorytellerThreadTabIfRead(previousTabId)
    }
  }

  function currentUserNumericId() {
    const value = Number(currentUserId?.value ?? currentUserId ?? 0)
    return Number.isFinite(value) && value > 0 ? value : null
  }

  function roomMemberNameById(userId) {
    const normalizedUserId = Number(userId)
    if (!Number.isInteger(normalizedUserId) || normalizedUserId <= 0) {
      return ''
    }

    const member = normalizedRoomMembers.value.find((item) => Number(item?.id) === normalizedUserId)
    return String(member?.name ?? '').trim()
  }

  function isChatSpoilerOpen() {
    if (isChatOpen && typeof isChatOpen === 'object' && 'value' in isChatOpen) {
      return Boolean(isChatOpen.value)
    }

    return Boolean(isChatOpen)
  }

  function setStaticTabUnread(tabId, hasUnread) {
    const normalizedTabId = String(tabId ?? '').trim()
    if (!Object.prototype.hasOwnProperty.call(unreadStaticTabs.value, normalizedTabId)) {
      return
    }

    const nextUnread = Boolean(hasUnread)
    if (Boolean(unreadStaticTabs.value[normalizedTabId]) === nextUnread) {
      return
    }

    unreadStaticTabs.value = {
      ...unreadStaticTabs.value,
      [normalizedTabId]: nextUnread,
    }
  }

  function setChatTabUnread(tabId, hasUnread) {
    const normalizedTabId = String(tabId ?? '').trim()
    if (!normalizedTabId || normalizedTabId === 'events') {
      return
    }

    if (isStorytellerThreadTabId(normalizedTabId)) {
      setStorytellerThreadUnread(normalizedTabId, hasUnread)
      return
    }

    if (isPeerThreadTabId(normalizedTabId)) {
      setPeerThreadUnread(normalizedTabId, hasUnread)
      return
    }

    setStaticTabUnread(normalizedTabId, hasUnread)
  }

  function clearChatTabUnread(tabId) {
    setChatTabUnread(tabId, false)
  }

  function isChatTabVisible(tabId) {
    const normalizedTabId = String(tabId ?? '').trim()
    if (!normalizedTabId) {
      return false
    }

    return activeChatTab.value === normalizedTabId && isChatSpoilerOpen()
  }

  function storytellerNumericId() {
    const value = Number(storytellerUserId?.value ?? storytellerUserId ?? 0)
    return Number.isFinite(value) && value > 0 ? value : null
  }

  function storytellerThreadTabId(userId) {
    const normalizedUserId = Number(userId)
    if (!Number.isFinite(normalizedUserId) || normalizedUserId <= 0) {
      return ''
    }

    return `${STORYTELLER_THREAD_TAB_PREFIX}${normalizedUserId}`
  }

  function isStorytellerThreadTabId(tabId) {
    return String(tabId ?? '').startsWith(STORYTELLER_THREAD_TAB_PREFIX)
  }

  function peerThreadTabId(userId) {
    const normalizedUserId = Number(userId)
    if (!Number.isFinite(normalizedUserId) || normalizedUserId <= 0) {
      return ''
    }

    return `${PEER_THREAD_TAB_PREFIX}${normalizedUserId}`
  }

  function isPeerThreadTabId(tabId) {
    return String(tabId ?? '').startsWith(PEER_THREAD_TAB_PREFIX)
  }

  function storytellerThreadRecipientIdFromTabId(tabId) {
    const normalizedTabId = String(tabId ?? '').trim()
    const match = normalizedTabId.match(/^storyteller-thread-(\d+)$/)
    if (!match) {
      return null
    }

    const recipientId = Number(match[1])
    return Number.isFinite(recipientId) && recipientId > 0 ? recipientId : null
  }

  function peerThreadRecipientIdFromTabId(tabId) {
    const normalizedTabId = String(tabId ?? '').trim()
    const match = normalizedTabId.match(/^peer-thread-(\d+)$/)
    if (!match) {
      return null
    }

    const recipientId = Number(match[1])
    return Number.isFinite(recipientId) && recipientId > 0 ? recipientId : null
  }

  function setStorytellerThreadUnread(tabId, hasUnread) {
    const normalizedTabId = String(tabId ?? '').trim()
    if (!isStorytellerThreadTabId(normalizedTabId)) {
      return
    }

    const existingIndex = storytellerPrivateTabs.value.findIndex((tab) => tab.id === normalizedTabId)
    if (existingIndex < 0) {
      return
    }

    const existingTab = storytellerPrivateTabs.value[existingIndex]
    if (!existingTab || Boolean(existingTab.hasUnread) === Boolean(hasUnread)) {
      return
    }

    const nextTabs = [...storytellerPrivateTabs.value]
    nextTabs[existingIndex] = {
      ...existingTab,
      hasUnread: Boolean(hasUnread),
    }
    storytellerPrivateTabs.value = nextTabs
  }

  function setPeerThreadUnread(tabId, hasUnread) {
    const normalizedTabId = String(tabId ?? '').trim()
    if (!isPeerThreadTabId(normalizedTabId)) {
      return
    }

    const existingIndex = peerPrivateTabs.value.findIndex((tab) => tab.id === normalizedTabId)
    if (existingIndex < 0) {
      return
    }

    const existingTab = peerPrivateTabs.value[existingIndex]
    if (!existingTab || Boolean(existingTab.hasUnread) === Boolean(hasUnread)) {
      return
    }

    const nextTabs = [...peerPrivateTabs.value]
    nextTabs[existingIndex] = {
      ...existingTab,
      hasUnread: Boolean(hasUnread),
    }
    peerPrivateTabs.value = nextTabs
  }

  function clearStorytellerThreadUnread(tabId) {
    setStorytellerThreadUnread(tabId, false)
  }

  function hideStorytellerThreadTabIfRead(tabId) {
    const normalizedTabId = String(tabId ?? '').trim()
    if (!isStorytellerThreadTabId(normalizedTabId)) {
      return
    }

    const existingTab = storytellerPrivateTabs.value.find((tab) => tab.id === normalizedTabId)
    if (!existingTab || existingTab.hasUnread) {
      return
    }

    storytellerPrivateTabs.value = storytellerPrivateTabs.value.filter((tab) => tab.id !== normalizedTabId)
  }

  function ensureChatTabStorage(tabId) {
    const normalizedTabId = String(tabId ?? '').trim()
    if (!normalizedTabId) return

    if (!Array.isArray(chatMessagesByTab.value[normalizedTabId])) {
      chatMessagesByTab.value[normalizedTabId] = []
    }
  }

  function removePeerPrivateTabsExcept(allowedUserIdsSet) {
    if (peerPrivateTabs.value.length === 0) {
      return
    }

    const nextTabs = []
    const hiddenById = new Map(
      hiddenPeerPrivateTabs.value.map((tab) => [String(tab?.id ?? '').trim(), tab]).filter(([tabId]) => tabId),
    )

    peerPrivateTabs.value.forEach((tab) => {
      const tabId = String(tab?.id ?? '').trim()
      const peerUserId = peerThreadRecipientIdFromTabId(tabId)
      if (peerUserId !== null && allowedUserIdsSet.has(peerUserId)) {
        nextTabs.push(tab)
        return
      }

      if (tabId) {
        hiddenById.set(tabId, { ...tab })
      }
    })

    if (nextTabs.length === peerPrivateTabs.value.length) {
      return
    }

    peerPrivateTabs.value = nextTabs
    hiddenPeerPrivateTabs.value = [...hiddenById.values()]
  }

  function restorePeerPrivateTabs(allowedUserIdsSet) {
    if (hiddenPeerPrivateTabs.value.length === 0) {
      return
    }

    const visibleTabIds = new Set(
      peerPrivateTabs.value.map((tab) => String(tab?.id ?? '').trim()).filter((tabId) => tabId.length > 0),
    )
    const nextHiddenTabs = []
    const restoredTabs = []

    hiddenPeerPrivateTabs.value.forEach((tab) => {
      const tabId = String(tab?.id ?? '').trim()
      const peerUserId = peerThreadRecipientIdFromTabId(tabId)

      if (
        tabId &&
        peerUserId !== null &&
        allowedUserIdsSet.has(peerUserId) &&
        !visibleTabIds.has(tabId)
      ) {
        ensureChatTabStorage(tabId)
        restoredTabs.push(tab)
        visibleTabIds.add(tabId)
        return
      }

      nextHiddenTabs.push(tab)
    })

    if (restoredTabs.length > 0) {
      peerPrivateTabs.value = [...peerPrivateTabs.value, ...restoredTabs]
    }

    hiddenPeerPrivateTabs.value = nextHiddenTabs
  }

  function ensureStorytellerPrivateTab({ userId, label }) {
    const tabId = storytellerThreadTabId(userId)
    if (!tabId) {
      return ''
    }

    ensureChatTabStorage(tabId)

    const normalizedLabel = String(label ?? '').trim() || `Игрок ${Number(userId)}`
    const existingIndex = storytellerPrivateTabs.value.findIndex((tab) => tab.id === tabId)

    if (existingIndex < 0) {
      storytellerPrivateTabs.value = [
        ...storytellerPrivateTabs.value,
        { id: tabId, label: normalizedLabel, hasUnread: false },
      ]
      return tabId
    }

    if (!String(label ?? '').trim()) {
      return tabId
    }

    const existingTab = storytellerPrivateTabs.value[existingIndex]
    if (!existingTab || existingTab.label === normalizedLabel) {
      return tabId
    }

    const nextTabs = [...storytellerPrivateTabs.value]
    nextTabs[existingIndex] = {
      ...existingTab,
      label: normalizedLabel,
    }
    storytellerPrivateTabs.value = nextTabs

    return tabId
  }

  function ensurePeerPrivateTab({ userId, label }) {
    const tabId = peerThreadTabId(userId)
    if (!tabId) {
      return ''
    }

    ensureChatTabStorage(tabId)

    const normalizedLabel = String(label ?? '').trim() || `Игрок ${Number(userId)}`
    const existingIndex = peerPrivateTabs.value.findIndex((tab) => tab.id === tabId)
    const hiddenIndex = hiddenPeerPrivateTabs.value.findIndex((tab) => tab.id === tabId)

    if (existingIndex < 0) {
      if (hiddenIndex >= 0) {
        const hiddenTab = hiddenPeerPrivateTabs.value[hiddenIndex]
        const nextHiddenTabs = [...hiddenPeerPrivateTabs.value]
        nextHiddenTabs.splice(hiddenIndex, 1)
        hiddenPeerPrivateTabs.value = nextHiddenTabs

        peerPrivateTabs.value = [
          ...peerPrivateTabs.value,
          {
            ...hiddenTab,
            label: String(label ?? '').trim() || String(hiddenTab?.label ?? '').trim() || normalizedLabel,
          },
        ]
        return tabId
      }

      peerPrivateTabs.value = [
        ...peerPrivateTabs.value,
        { id: tabId, label: normalizedLabel, hasUnread: false },
      ]
      return tabId
    }

    if (!String(label ?? '').trim()) {
      return tabId
    }

    const existingTab = peerPrivateTabs.value[existingIndex]
    if (!existingTab || existingTab.label === normalizedLabel) {
      return tabId
    }

    const nextTabs = [...peerPrivateTabs.value]
    nextTabs[existingIndex] = {
      ...existingTab,
      label: normalizedLabel,
    }
    peerPrivateTabs.value = nextTabs

    return tabId
  }

  function getStorytellerPrivateMessageAudio() {
    if (typeof Audio === 'undefined') {
      return null
    }

    if (storytellerPrivateMessageAudio instanceof Audio) {
      return storytellerPrivateMessageAudio
    }

    try {
      const audio = new Audio(lowShortBeepSoundUrl)
      audio.preload = 'auto'
      storytellerPrivateMessageAudio = audio
      return audio
    } catch {
      storytellerPrivateMessageAudio = null
      return null
    }
  }

  function playStorytellerPrivateMessageNotification() {
    const audio = getStorytellerPrivateMessageAudio()
    if (!audio) {
      return
    }
    playAudioElementWithVolume(audio, notificationSoundVolumePercent.value)
  }

  function pushMessageToTab(tabId, payload) {
    ensureChatTabStorage(tabId)
    const targetMessages = chatMessagesByTab.value[tabId]
    if (!Array.isArray(targetMessages)) {
      return
    }

    targetMessages.push({
      id: chatMessageSeq.value++,
      ...payload,
    })
  }

  function pushExternalEventMessage(message) {
    if (!message || typeof message !== 'object') {
      return
    }

    const text = String(message.text ?? '').trim()
    if (!text) {
      return
    }

    const persistentId = Number(message.id)
    if (Number.isInteger(persistentId) && persistentId > 0) {
      if (seenEventMessageIds.has(persistentId)) {
        return
      }

      seenEventMessageIds.add(persistentId)
    }

    const author = String(message.author ?? '').trim()
    const time = parseExternalMessageTime(message.created_at) || parseExternalMessageTime(message.time) || formatMessageTime()
    const tone = String(message.tone ?? '').trim() || 'event'

    pushMessageToTab('events', {
      author,
      text,
      time,
      tone,
    })
  }

  function pushExternalCommonMessage(message, options = {}) {
    const channel = message?.channel === 'spectators' ? 'spectators' : 'common'
    if (channel === 'spectators' && !isSpectatorUser.value && !isStorytellerUser.value) return
    if (!message || typeof message !== 'object') {
      return
    }

    const text = String(message.text ?? '').trim()
    if (!text) {
      return
    }

    const persistentId = Number(message.id)
    if (Number.isInteger(persistentId) && persistentId > 0) {
      if (seenCommonMessageIds.has(`${channel}:${persistentId}`)) {
        return
      }

      seenCommonMessageIds.add(`${channel}:${persistentId}`)
    }

    const senderId = Number(message.sender_id)
    const ownUserId = currentUserNumericId()
    const isOwnMessage = Number.isFinite(senderId) && senderId > 0 && ownUserId !== null && senderId === ownUserId
    const isStorytellerMessage = storytellerIds.value.includes(senderId)

    const author = isOwnMessage
      ? 'Вы'
      : (String(message.author ?? '').trim() || roomMemberNameById(senderId))
    const time = parseExternalMessageTime(message.created_at) || parseExternalMessageTime(message.time) || formatMessageTime()
    const rawTone = String(message.tone ?? '').trim()
    const source = String(options?.source ?? 'live').trim().toLowerCase() || 'live'
    const tone = isStorytellerMessage
      ? 'storyteller'
      : (isOwnMessage && (rawTone === '' || rawTone === 'common') ? 'me' : (rawTone || 'common'))

    if (!isOwnMessage && source === 'live' && !isChatTabVisible(channel)) {
      setChatTabUnread(channel, true)
    }

    pushMessageToTab(channel, {
      ...(channel === 'spectators' ? { id: persistentId } : {}),
      author,
      text,
      time,
      tone,
      isOwn: isOwnMessage,
      isStoryteller: isStorytellerMessage,
    })
    if (channel === 'spectators' && options.source === 'sync') {
      chatMessagesByTab.value.spectators.sort((left, right) => left.id - right.id)
    }
  }

  function pushExternalPrivateMessage(message, options = {}) {
    if (!message || typeof message !== 'object') {
      return
    }

    const text = String(message.text ?? '').trim()
    if (!text) {
      return
    }

    const persistentId = Number(message.id)
    if (Number.isInteger(persistentId) && persistentId > 0) {
      if (seenPrivateMessageIds.has(persistentId)) {
        return
      }

      seenPrivateMessageIds.add(persistentId)
    }

    const senderId = Number(message.sender_id)
    const recipientId = Number(message.recipient_id)
    const ownUserId = currentUserNumericId()
    const roomStorytellerId = storytellerNumericId()

    const hasOwnUserId = ownUserId !== null
    const isOwnMessage = Number.isFinite(senderId) && senderId > 0 && hasOwnUserId && senderId === ownUserId
    const involvesOwnUser = hasOwnUserId
      && ((Number.isFinite(senderId) && senderId === ownUserId)
        || (Number.isFinite(recipientId) && recipientId === ownUserId))

    if (!involvesOwnUser && !isStorytellerUser.value) {
      return
    }

    const source = String(options?.source ?? 'live').trim().toLowerCase() || 'live'
    const counterpartId = isOwnMessage ? recipientId : senderId
    const messageInvolvesStoryteller = isStorytellerUser.value ? involvesOwnUser : counterpartId === roomStorytellerId
    const counterpartLabel = isOwnMessage ? '' : String(message.author ?? '').trim()

    let targetTab = isStorytellerUser.value ? 'private' : 'storyteller-direct'

    if (isStorytellerUser.value) {
      if (messageInvolvesStoryteller) {
        if (source === 'sync') {
          targetTab = storytellerThreadTabId(counterpartId) || 'private'
        } else {
          targetTab = ensureStorytellerPrivateTab({
            userId: counterpartId,
            label: counterpartLabel,
          }) || 'private'
        }
      } else {
        targetTab = 'private'
      }
    } else if (!isSpectatorUser.value && messageInvolvesStoryteller) {
      targetTab = 'storyteller-direct'
    } else {
      targetTab = ensurePeerPrivateTab({
        userId: counterpartId,
        label: counterpartLabel,
      }) || 'private'
    }

    const isIncomingForStoryteller = isStorytellerUser.value && !isOwnMessage
    if (isIncomingForStoryteller && source === 'live') {
      if (!isChatTabVisible(targetTab)) {
        setChatTabUnread(targetTab, true)
      }

      if (messageInvolvesStoryteller) {
        playStorytellerPrivateMessageNotification()
      }
    }

    const isIncomingForPlayer = !isStorytellerUser.value && !isOwnMessage
    if (isIncomingForPlayer && source === 'live' && !isChatTabVisible(targetTab)) {
      setChatTabUnread(targetTab, true)
    }
    if (isIncomingForPlayer && source === 'live') {
      playStorytellerPrivateMessageNotification()
    }
    const senderLabel = isOwnMessage
      ? 'Вы'
      : (String(message.author ?? '').trim() || roomMemberNameById(senderId))
    const recipientLabel = String(message.recipient ?? '').trim() || roomMemberNameById(recipientId)
    const author = targetTab === 'private' && senderLabel && recipientLabel
      ? `${senderLabel} -> ${recipientLabel}`
      : senderLabel
    const time = parseExternalMessageTime(message.created_at) || parseExternalMessageTime(message.time) || formatMessageTime()
    const rawTone = String(message.tone ?? '').trim()

    const isStorytellerSender = roomStorytellerId !== null
      ? (Number.isFinite(senderId) && senderId === roomStorytellerId)
      : false
    const isStorytellerMessage = isStorytellerUser.value
      ? false
      : (isOwnMessage
        ? false
        : (roomStorytellerId !== null
          ? isStorytellerSender
          : true))

    const tone = isStorytellerMessage
      ? 'storyteller'
      : (isOwnMessage ? 'me' : (rawTone || 'private'))

    pushMessageToTab(targetTab, {
      author,
      text,
      time,
      tone,
      isOwn: isOwnMessage,
      isStoryteller: isStorytellerSender,
    })
  }

  async function sendCommonChatMessage() {
    if (!requestCommonMessage || commonMessageSending.value) {
      return
    }

    const text = chatDraft.value.trim()
    if (!text) {
      return
    }

    commonMessageSending.value = true

    try {
      const message = await requestCommonMessage({ text, channel: activeChatTab.value })
      if (message && typeof message === 'object') {
        pushExternalCommonMessage(message)
      }
      chatDraft.value = ''
    } catch {
      // Keep draft for retry.
    } finally {
      commonMessageSending.value = false
    }
  }

  async function sendStorytellerDirectChatMessage() {
    if (!requestStorytellerMessage || privateMessageSending.value) {
      return
    }

    const text = chatDraft.value.trim()
    if (!text) {
      return
    }

    privateMessageSending.value = true

    try {
      const message = await requestStorytellerMessage({ text })
      if (message && typeof message === 'object') {
        pushExternalPrivateMessage(message)
      }
      chatDraft.value = ''
    } catch {
      // Keep draft for retry.
    } finally {
      privateMessageSending.value = false
    }
  }

  function activePrivateThreadRecipientId() {
    const activeTabId = String(activeChatTab.value ?? '').trim()
    if (!activeTabId) {
      return null
    }

    if (isStorytellerThreadTabId(activeTabId)) {
      return storytellerThreadRecipientIdFromTabId(activeTabId)
    }

    if (isPeerThreadTabId(activeTabId)) {
      return peerThreadRecipientIdFromTabId(activeTabId)
    }

    return null
  }

  async function sendStorytellerPrivateReplyMessage() {
    if (!requestPrivateMessage || privateMessageSending.value) {
      return
    }

    const recipientId = activePrivateThreadRecipientId()
    if (recipientId === null) {
      return
    }

    const text = chatDraft.value.trim()
    if (!text) {
      return
    }

    privateMessageSending.value = true

    try {
      const message = await requestPrivateMessage({ recipientId, text })
      if (message && typeof message === 'object') {
        pushExternalPrivateMessage(message, { source: 'live' })
      }
      chatDraft.value = ''
    } catch {
      // Keep draft for retry.
    } finally {
      privateMessageSending.value = false
    }
  }

  function openPrivateConversation({ userId, label = '' } = {}) {
    const normalizedUserId = Number(userId)
    if (!Number.isFinite(normalizedUserId) || normalizedUserId <= 0) {
      return false
    }

    const ownUserId = currentUserNumericId()
    if (ownUserId !== null && normalizedUserId === ownUserId) {
      return false
    }

    if (isSpectatorUser.value && !storytellerIds.value.includes(normalizedUserId)) return false

    const roomStorytellerId = storytellerNumericId()
    let nextTabId = ''

    if (isStorytellerUser.value) {
      nextTabId = ensureStorytellerPrivateTab({
        userId: normalizedUserId,
        label,
      })
    } else if (!isSpectatorUser.value && roomStorytellerId !== null && normalizedUserId === roomStorytellerId) {
      nextTabId = 'storyteller-direct'
    } else {
      nextTabId = ensurePeerPrivateTab({
        userId: normalizedUserId,
        label,
      })
    }

    if (!nextTabId) {
      return false
    }

    selectChatTab(nextTabId)
    return true
  }

  async function sendChatMessage() {
    if (!canWriteToActiveChat.value) return

    if (['common', 'spectators'].includes(activeChatTab.value)) {
      await sendCommonChatMessage()
      return
    }

    if (activeChatTab.value === 'storyteller-direct') {
      await sendStorytellerDirectChatMessage()
      return
    }

    if (isStorytellerUser.value && isStorytellerThreadTabId(activeChatTab.value)) {
      await sendStorytellerPrivateReplyMessage()
      return
    }

    if (isPeerThreadTabId(activeChatTab.value)) {
      await sendStorytellerPrivateReplyMessage()
      return
    }

    const text = chatDraft.value.trim()
    if (!text) return

    const targetMessages = chatMessagesByTab.value[activeChatTab.value]
    if (!targetMessages) return

    const isEventsTab = activeChatTab.value === 'events'
    targetMessages.push({
      id: chatMessageSeq.value++,
      author: isEventsTab ? '' : 'Вы',
      text,
      time: formatMessageTime(),
      tone: isEventsTab ? 'event' : 'me',
    })

    chatDraft.value = ''
  }

  function clearChatState() {
    chatMessagesByTab.value = createInitialChatMessages()
    storytellerPrivateTabs.value = []
    peerPrivateTabs.value = []
    hiddenPeerPrivateTabs.value = []
    unreadStaticTabs.value = {
      private: false,
      'storyteller-direct': false,
      spectators: false,
      common: false,
    }
    chatDraft.value = ''
    activeChatTab.value = 'common'
    seenEventMessageIds.clear()
    seenCommonMessageIds.clear()
    seenPrivateMessageIds.clear()
  }

  return {
    activeChatTab,
    chatDraft,
    chatTabs: chatTabsWithUnread,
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
  }
}
