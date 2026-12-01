const STATUS_HINTS = {
  poisoned: ['Отравлен', 'Способность не действует. Если роль получает информацию, она может быть ложной.'],
  drunk: ['Пьян', 'Способность не действует. Если роль получает информацию, она может быть ложной.'],
  noAbility: ['Нет способности', 'Учитывайте потерю способности при подготовке сообщения.'],
  spent: ['Способность использована', 'Учтите, что одноразовая способность уже отмечена как использованная.'],
  madness: ['Безумие', 'На игроке есть метка безумия. Проверьте её условие перед сообщением.'],
  protected: ['Защищён', 'Учитывайте защиту, если ночное действие связано со смертью игрока.'],
}

function normalizeLabel(token) {
  return String(typeof token === 'string' ? token : token?.label ?? '')
    .trim().toLowerCase().replaceAll('ё', 'е')
}

function tokenOwner(token) {
  return String(token?.role_id || token?.id?.split(':')[0] || '').toLowerCase()
}

function reminderStatus(token) {
  const label = normalizeLabel(token)
  if (/^(отравлен[аы]?|poisoned)$/.test(label)) return 'poisoned'
  if (/^(пьян([аы]|ица)?|drunk)( \d+)?$/.test(label)) return 'drunk'
  if (/^(нет способности|без способности|no ability)$/.test(label)) return 'noAbility'
  if (/^(истрачено|попытка использована|способность использована|used)$/.test(label)) return 'spent'
  if (/^(безумен|помешан)$/.test(label)) return 'madness'
  if (label === 'защищен') return 'protected'
  return ''
}

export function getNightInfoHints({ seatId, night, rolesBySeat, remindersBySeat, deadSeatIds, setupOutsiderCount }) {
  const role = rolesBySeat[seatId]
  const tokens = remindersBySeat[seatId] ?? []
  const statuses = new Set(tokens.map(reminderStatus).filter(Boolean))
  const hints = [...statuses].map((id) => {
    const [title, detail] = STATUS_HINTS[id]
    return { id, title, detail, tone: ['madness', 'protected'].includes(id) ? 'info' : 'warning' }
  })

  if (tokens.some(token => tokenOwner(token) === 'exorcist' && normalizeLabel(token) === 'выбран')
    && (role?.team === 'demon' || tokens.some(token => tokenOwner(token) === 'lilmonsta' && normalizeLabel(token) === 'демон'))) {
    hints.push({
      id: 'exorcist',
      title: 'Выбран Экзорцистом',
      detail: 'Если способность Экзорциста подействовала, разбудите Демона только для сообщения об Экзорцисте.',
      tone: 'warning',
    })
  }

  if (role?.team === 'demon' && tokens.some(token => tokenOwner(token) === 'princess' && normalizeLabel(token) === 'не убивает')) {
    hints.push({ id: 'princess', title: 'Демон не убивает', detail: 'На Демоне стоит жетон Принцессы на эту ночь.', tone: 'warning' })
  }

  const minstrelSeats = Object.keys(remindersBySeat).filter(sourceSeat => (
    remindersBySeat[sourceSeat].some(token => tokenOwner(token) === 'minstrel' && normalizeLabel(token) === 'все пьяны')
  ))
  if (minstrelSeats.some(sourceSeat => Number(sourceSeat) !== seatId)
    && role && !['traveler', 'traveller'].includes(role.team) && role.id !== 'minstrel') {
    hints.push({ id: 'minstrel', title: 'Все пьяны · Менестрель', detail: 'Проверьте, действует ли ещё общая метка опьянения.', tone: 'warning' })
  }

  const xaans = Object.entries(rolesBySeat).filter(([, seatRole]) => seatRole?.id === 'xaan')
  const xaanCanAct = xaans.some(([sourceSeat]) => (
    !deadSeatIds.includes(Number(sourceSeat))
    && !minstrelSeats.some(minstrelSeat => minstrelSeat !== sourceSeat)
    && !(remindersBySeat[sourceSeat] ?? []).some(token => ['poisoned', 'drunk', 'noAbility'].includes(reminderStatus(token)))
  ))
  const isXaanNight = setupOutsiderCount > 0 && night === setupOutsiderCount
  const hasXaanMarker = setupOutsiderCount == null && xaans.some(([sourceSeat]) => (
    (remindersBySeat[sourceSeat] ?? []).some(token => tokenOwner(token) === 'xaan' && /^[xх]$/.test(normalizeLabel(token)))
  ))
  const isTownsfolk = role?.team === 'townsfolk' && !tokens.some(token => normalizeLabel(token) === 'пьяница')

  if (isXaanNight && xaanCanAct && (role?.id === 'xaan' || isTownsfolk)) {
    hints.push({ id: 'xaan', title: `Ночь X · Ксаан · ночь ${night}`, detail: 'Все Горожане отравлены до заката.', tone: 'warning' })
  } else if (role?.id === 'xaan' || (hasXaanMarker && xaanCanAct && isTownsfolk)) {
    if (isXaanNight || hasXaanMarker || setupOutsiderCount == null) {
      const detail = isXaanNight
        ? 'Сегодня ночь X. Проверьте, действует ли способность Ксаана.'
        : 'Сверьте номер ночи с числом Изгоев при подготовке. Если это ночь X и способность Ксаана действует, все Горожане отравлены до заката.'
      hints.push({ id: 'xaan', title: 'Ночь X · Ксаан', detail, tone: 'warning' })
    }
  }

  if (role?.id === 'summoner' && night === 3) {
    hints.push({ id: 'summoner', title: 'Третья ночь · Призыватель', detail: 'Если способность действует, Призыватель выбирает игрока и роль злого Демона для него.', tone: 'info' })
  }

  if (role?.id === 'riot' && night === 3) {
    hints.push({ id: 'riot', title: 'Перед третьим днём · Бунт', detail: 'Подготовьте превращение Приспешников в Бунт с наступлением дня.', tone: 'info' })
  }

  if (role?.id === 'leviathan' && night === 6) {
    hints.push({ id: 'leviathan', title: 'Перед шестым днём · Левиафан', detail: 'С наступлением шестого дня зло побеждает, если способность Левиафана действует.', tone: 'info' })
  }

  return hints
}
