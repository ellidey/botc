import { computed, ref, watch } from 'vue'
import lowShortBeepSoundUrl from '@/assets/sound/low-short-beep.wav'

const INITIAL_CHAT_MESSAGES = {
  private: [],
  'storyteller-direct': [],
  common: [],
  events: [],
}
const STORYTELLER_THREAD_TAB_PREFIX = 'storyteller-thread-'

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

export function usePlayChat({
  isChatOpen,
  isStorytellerUser,
  isSpectatorUser,
  storytellerName,
  storytellerUserId,
  currentUserId,
  sendCommonMessageRequest,
  sendStorytellerMessageRequest,
  sendPrivateMessageRequest,
}) {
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

  const chatMessagesByTab = ref({
    private: [...INITIAL_CHAT_MESSAGES.private],
    'storyteller-direct': [...INITIAL_CHAT_MESSAGES['storyteller-direct']],
    common: [...INITIAL_CHAT_MESSAGES.common],
    events: [...INITIAL_CHAT_MESSAGES.events],
  })
  const storytellerPrivateTabs = ref([])
  const unreadStaticTabs = ref({
    private: false,
    'storyteller-direct': false,
    common: false,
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
        { id: 'common', label: 'Общий' },
        { id: 'events', label: 'События' },
      ]
    }

    const storytellerLabel = storytellerName.value.trim() || 'Ведущий'
    const nonStorytellerTabs = [
      {
        id: 'storyteller-direct',
        label: storytellerLabel,
        isGold: true,
      },
      { id: 'common', label: 'Общий' },
      { id: 'events', label: 'События' },
    ]

    if (isSpectatorUser.value) {
      return [{ id: 'private', label: 'Приватный' }, ...nonStorytellerTabs]
    }

    return nonStorytellerTabs
  })

  const chatTabsWithUnread = computed(() => chatTabs.value.map(withChatTabUnread))
  const currentChatMessages = computed(() => chatMessagesByTab.value[activeChatTab.value] ?? [])
  const hasUnreadChats = computed(() =>
    chatTabsWithUnread.value.some((tab) => tab?.id !== 'events' && Boolean(tab?.hasUnread)),
  )
  const activeChatTabLabel = computed(
    () => chatTabsWithUnread.value.find((tab) => tab.id === activeChatTab.value)?.label ?? 'Чат',
  )

  const chatInputPlaceholder = computed(() =>
    activeChatTab.value === 'events'
      ? 'Добавить запись в журнал событий'
      : `Сообщение в канал «${activeChatTabLabel.value}»`,
  )

  const canWriteToActiveChat = computed(() => {
    if (activeChatTab.value === 'events') {
      return false
    }

    if (isSpectatorUser.value) {
      return activeChatTab.value === 'storyteller-direct'
    }

    if (isStorytellerUser.value && activeChatTab.value === 'private') {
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

  function storytellerThreadRecipientIdFromTabId(tabId) {
    const normalizedTabId = String(tabId ?? '').trim()
    const match = normalizedTabId.match(/^storyteller-thread-(\d+)$/)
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

    try {
      audio.currentTime = 0
      const maybePromise = audio.play()
      if (maybePromise && typeof maybePromise.catch === 'function') {
        maybePromise.catch(() => {})
      }
    } catch {
      // Ignore browser autoplay restrictions.
    }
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
    if (!message || typeof message !== 'object') {
      return
    }

    const text = String(message.text ?? '').trim()
    if (!text) {
      return
    }

    const persistentId = Number(message.id)
    if (Number.isInteger(persistentId) && persistentId > 0) {
      if (seenCommonMessageIds.has(persistentId)) {
        return
      }

      seenCommonMessageIds.add(persistentId)
    }

    const senderId = Number(message.sender_id)
    const ownUserId = currentUserNumericId()
    const roomStorytellerId = storytellerNumericId()
    const isOwnMessage = Number.isFinite(senderId) && senderId > 0 && ownUserId !== null && senderId === ownUserId
    const isStorytellerMessage = Number.isFinite(senderId)
      && senderId > 0
      && roomStorytellerId !== null
      && senderId === roomStorytellerId

    const author = isOwnMessage ? 'Вы' : String(message.author ?? '').trim()
    const time = parseExternalMessageTime(message.created_at) || parseExternalMessageTime(message.time) || formatMessageTime()
    const rawTone = String(message.tone ?? '').trim()
    const source = String(options?.source ?? 'live').trim().toLowerCase() || 'live'
    const tone = isStorytellerMessage
      ? 'storyteller'
      : (isOwnMessage && (rawTone === '' || rawTone === 'common') ? 'me' : (rawTone || 'common'))

    if (!isOwnMessage && source === 'live' && !isChatTabVisible('common')) {
      setChatTabUnread('common', true)
    }

    pushMessageToTab('common', {
      author,
      text,
      time,
      tone,
    })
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
    let targetTab = isStorytellerUser.value ? 'private' : 'storyteller-direct'
    if (isStorytellerUser.value) {
      const counterpartId = isOwnMessage ? recipientId : senderId
      const counterpartLabel = isOwnMessage ? '' : String(message.author ?? '').trim()

      if (source === 'sync') {
        targetTab = storytellerThreadTabId(counterpartId) || 'private'
      } else {
        targetTab = ensureStorytellerPrivateTab({
          userId: counterpartId,
          label: counterpartLabel,
        }) || 'private'
      }
    }

    const isIncomingForStoryteller = isStorytellerUser.value && !isOwnMessage
    if (isIncomingForStoryteller && source === 'live') {
      if (!isChatTabVisible(targetTab)) {
        setStorytellerThreadUnread(targetTab, true)
      }
      playStorytellerPrivateMessageNotification()
    }
    const isIncomingForPlayer = !isStorytellerUser.value && !isOwnMessage
    if (isIncomingForPlayer && source === 'live' && !isChatTabVisible(targetTab)) {
      setChatTabUnread(targetTab, true)
    }
    if (isIncomingForPlayer && source === 'live') {
      playStorytellerPrivateMessageNotification()
    }
    const author = isOwnMessage ? 'Вы' : String(message.author ?? '').trim()
    const time = parseExternalMessageTime(message.created_at) || parseExternalMessageTime(message.time) || formatMessageTime()
    const rawTone = String(message.tone ?? '').trim()

    const isStorytellerMessage = isStorytellerUser.value
      ? false
      : (isOwnMessage
        ? false
        : (roomStorytellerId !== null
          ? Number.isFinite(senderId) && senderId === roomStorytellerId
          : true))

    const tone = isStorytellerMessage
      ? 'storyteller'
      : (isOwnMessage ? 'me' : (rawTone || 'private'))

    pushMessageToTab(targetTab, {
      author,
      text,
      time,
      tone,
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
      const message = await requestCommonMessage({ text })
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

  async function sendStorytellerPrivateReplyMessage() {
    if (!requestPrivateMessage || privateMessageSending.value) {
      return
    }

    const recipientId = storytellerThreadRecipientIdFromTabId(activeChatTab.value)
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

  async function sendChatMessage() {
    if (!canWriteToActiveChat.value) return

    if (activeChatTab.value === 'common') {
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

  return {
    activeChatTab,
    chatDraft,
    chatTabs: chatTabsWithUnread,
    hasUnreadChats,
    currentChatMessages,
    chatInputPlaceholder,
    canWriteToActiveChat,
    selectChatTab,
    sendChatMessage,
    pushExternalEventMessage,
    pushExternalCommonMessage,
    pushExternalPrivateMessage,
  }
}
