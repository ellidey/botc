import { getEchoClient } from '../client'

function noop() {}

const ROOM_PRIVATE_MESSAGE_EVENT_NAME = '.room.private.message'
const ROOM_PRIVATE_MESSAGE_SYNC_EVENT_NAME = '.room.private.message.synced'
const ROOM_HAND_UPDATED_EVENT_NAME = '.room.hand.updated'

function normalizeCallback(callback) {
  return typeof callback === 'function' ? callback : noop
}

export function userChatChannelName(userId) {
  return `user.chat.${userId}`
}

export function leaveUserChatChannel(currentChannelName) {
  const channelName = String(currentChannelName || '').trim()
  if (!channelName) return ''

  const echo = getEchoClient()
  if (!echo) return ''

  echo.leave(channelName)
  return ''
}

export function ensureUserChatChannel({
  userId,
  currentChannelName = '',
  onPrivateMessage,
  onPrivateMessageSync,
  onHandUpdated,
  onModeration,
  onVoiceCall,
  onError,
}) {
  const echo = getEchoClient()
  if (!echo) {
    return {
      connected: false,
      channelName: '',
    }
  }

  const normalizedUserId = Number(userId)
  if (!Number.isFinite(normalizedUserId) || normalizedUserId <= 0) {
    return {
      connected: false,
      channelName: '',
    }
  }

  const nextChannelName = userChatChannelName(normalizedUserId)
  if (currentChannelName === nextChannelName) {
    return {
      connected: true,
      channelName: nextChannelName,
    }
  }

  leaveUserChatChannel(currentChannelName)

  const handlePrivateMessage = normalizeCallback(onPrivateMessage)
  const handlePrivateMessageSync = normalizeCallback(onPrivateMessageSync)
  const handleError = normalizeCallback(onError)

  try {
    const channel = echo.private(nextChannelName)

    let binding = channel.listen(ROOM_PRIVATE_MESSAGE_EVENT_NAME, (event) => {
      handlePrivateMessage(event)
    })

    binding = binding.listen(ROOM_PRIVATE_MESSAGE_SYNC_EVENT_NAME, (event) => {
      handlePrivateMessageSync(event)
    })
    binding.listen(ROOM_HAND_UPDATED_EVENT_NAME, normalizeCallback(onHandUpdated))

    binding.listen('.room.voice.call', normalizeCallback(onVoiceCall))
    binding.listen('.room.moderation.updated', normalizeCallback(onModeration))

    binding.error(() => {
      handleError()
    })

    return {
      connected: true,
      channelName: nextChannelName,
    }
  } catch {
    return {
      connected: false,
      channelName: '',
    }
  }
}
