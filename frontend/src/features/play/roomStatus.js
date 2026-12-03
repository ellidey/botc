export function parseRoomDayNightStatus(rawStatus) {
  const status = String(rawStatus ?? '').trim().toLowerCase()
  if (!status) {
    return { type: 'unknown', status: '' }
  }

  if (status === 'wait:start') {
    return { type: 'wait-start', status }
  }

  if (status === 'wait:first_night') {
    return { type: 'wait-first-night', status }
  }

  const finishedMatch = status.match(/^finished:(good|evil)$/)
  if (finishedMatch) {
    return { type: 'finished', status, alignment: finishedMatch[1] }
  }

  const normalizedStatus = status === 'night:first' ? 'night:1' : status

  const nightMatch = normalizedStatus.match(/^night:(\d+)$/)
  if (nightMatch) {
    const value = Number(nightMatch[1])
    if (Number.isInteger(value) && value >= 1) {
      return {
        type: 'night',
        status: normalizedStatus,
        value,
      }
    }
  }

  const dayMatch = normalizedStatus.match(/^day:(\d+)$/)
  if (dayMatch) {
    const value = Number(dayMatch[1])
    if (Number.isInteger(value) && value >= 1) {
      return {
        type: 'day',
        status: normalizedStatus,
        value,
      }
    }
  }

  return {
    type: 'unknown',
    status: normalizedStatus,
  }
}

export function formatRoomStatus(meta) {
  if (meta.type === 'wait-start') return 'Ожидание начала'
  if (meta.type === 'wait-first-night') return 'Ожидание первой ночи'
  if (meta.type === 'night') return `Ночь ${meta.value}`
  if (meta.type === 'day') return `День ${meta.value}`
  if (meta.type === 'finished') return meta.alignment === 'good' ? 'Победа добра' : 'Победа зла'
  if (meta.status) return meta.status
  return 'Неизвестно'
}
