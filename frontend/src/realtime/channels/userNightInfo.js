import { getEchoClient } from '../client'

function noop() {}

const ROOM_NIGHT_INFO_EVENT_NAME = '.room.night-info.sent'
const ROOM_NOMINATION_EVENT_NAME = '.room.nomination.updated'

function normalizeCallback(callback) {
  return typeof callback === 'function' ? callback : noop
}

export function userNightInfoChannelName(userId) {
  return `user.night-info.${userId}`
}

export function leaveUserNightInfoChannel(currentChannelName) {
  const channelName = String(currentChannelName || '').trim()
  if (!channelName) return ''

  const echo = getEchoClient()
  if (!echo) return ''

  echo.leave(channelName)
  return ''
}

export function ensureUserNightInfoChannel({
  userId,
  currentChannelName = '',
  onNightInfo,
  onNomination,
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

  const nextChannelName = userNightInfoChannelName(normalizedUserId)
  if (currentChannelName === nextChannelName) {
    return {
      connected: true,
      channelName: nextChannelName,
    }
  }

  leaveUserNightInfoChannel(currentChannelName)

  const handleNightInfo = normalizeCallback(onNightInfo)
  const handleError = normalizeCallback(onError)

  try {
    const channel = echo.private(nextChannelName)

    const binding = channel.listen(ROOM_NIGHT_INFO_EVENT_NAME, (event) => {
      handleNightInfo(event)
    })
    channel.listen(ROOM_NOMINATION_EVENT_NAME, normalizeCallback(onNomination))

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
