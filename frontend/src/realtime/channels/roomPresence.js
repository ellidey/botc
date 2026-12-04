import { getEchoClient } from '../client'

function noop() {}

const ROOM_PRESENCE_EVENT_NAMES = [
  '.room.table.joined',
  '.room.seat.joined',
  '.room.seat.left',
  '.room.table.left',
  '.room.presence.synced',
  '.room.hand.updated',
  '.room.nomination.updated',
  '.room.grimoire.cleared',
  '.room.script.updated',
  '.room.timer.updated',
  '.room.voice.return-to-table',
]

const ROOM_TABLE_MESSAGE_EVENT_NAME = '.room.table.message'
const ROOM_COMMON_MESSAGE_EVENT_NAME = '.room.common.message'
const ROOM_MESSAGE_SYNC_EVENT_NAME = '.room.message.synced'

function normalizeCallback(callback) {
  return typeof callback === 'function' ? callback : noop
}

export function roomPresenceChannelName(roomId) {
  return `presence.room.${roomId}`
}

export function leaveRoomPresenceChannel(currentChannelName) {
  const channelName = String(currentChannelName || '').trim()
  if (!channelName) return ''

  const echo = getEchoClient()
  if (!echo) return ''

  echo.leave(channelName)
  return ''
}

export function ensureRoomPresenceChannel({
  roomId,
  currentChannelName = '',
  onHere,
  onJoining,
  onLeaving,
  onPresenceEvent,
  onTableMessage,
  onCommonMessage,
  onMessageSync,
  onError,
}) {
  const echo = getEchoClient()
  if (!echo) {
    return {
      connected: false,
      channelName: '',
    }
  }

  const nextChannelName = roomPresenceChannelName(roomId)
  if (currentChannelName === nextChannelName) {
    return {
      connected: true,
      channelName: nextChannelName,
    }
  }

  leaveRoomPresenceChannel(currentChannelName)

  const handleHere = normalizeCallback(onHere)
  const handleJoining = normalizeCallback(onJoining)
  const handleLeaving = normalizeCallback(onLeaving)
  const handlePresenceEvent = normalizeCallback(onPresenceEvent)
  const handleTableMessage = normalizeCallback(onTableMessage)
  const handleCommonMessage = normalizeCallback(onCommonMessage)
  const handleMessageSync = normalizeCallback(onMessageSync)
  const handleError = normalizeCallback(onError)

  try {
    const channel = echo.join(nextChannelName)

    let binding = channel
      .here((members) => {
        handleHere(members)
      })
      .joining((member) => {
        handleJoining(member)
      })
      .leaving((member) => {
        handleLeaving(member)
      })

    ROOM_PRESENCE_EVENT_NAMES.forEach((eventName) => {
      binding = binding.listen(eventName, (event) => {
        handlePresenceEvent(eventName, event)
      })
    })

    binding = binding.listen(ROOM_TABLE_MESSAGE_EVENT_NAME, (event) => {
      handleTableMessage(event)
    })

    binding = binding.listen(ROOM_COMMON_MESSAGE_EVENT_NAME, (event) => {
      handleCommonMessage(event)
    })

    binding = binding.listen(ROOM_MESSAGE_SYNC_EVENT_NAME, (event) => {
      handleMessageSync(event)
    })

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
