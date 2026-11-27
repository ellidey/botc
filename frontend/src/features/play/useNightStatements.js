import { ref } from 'vue'

export function shouldInsertNightBreak(cards, index) {
  if (index <= 0) return false
  const card = cards[index]
  return typeof card?.lineBreak === 'boolean' ? card.lineBreak : card?.kind === 'statement'
}

export function useNightStatements({ append, entries, targetRole, pickPlayer, pickRole }) {
  const pendingPlayer = ref(null)
  const pendingRole = ref(null)

  function appendRole(role) {
    if (!role?.name) return
    append({ kind: 'role', label: role.name, imageSrc: role.image || '', tone: role.team || '', lineBreak: false })
  }

  function reset() { pendingPlayer.value = null; pendingRole.value = null }

  function handleStatement(card) {
    reset()
    if (card.id === 'you-are-now') {
      const role = targetRole()
      append(card)
      appendRole(role)
      const alignment = role?.alignment || (['minion', 'demon'].includes(role?.team) ? 'evil' : ['townsfolk', 'outsider'].includes(role?.team) ? 'good' : '')
      if (['good', 'evil'].includes(alignment)) append({ kind: 'text', label: alignment === 'evil' ? 'Зло' : 'Добро', icon: alignment === 'evil' ? 'ri-skull-line' : 'ri-sparkling-2-line', tone: alignment === 'evil' ? 'red' : 'townsfolk', lineBreak: false })
      return true
    }
    if (card.id === 'this-player') {
      pendingPlayer.value = card
      pickPlayer()
      return true
    }
    if (card.id === 'this-role-chose-you') {
      pendingRole.value = card
      pickRole()
      return true
    }
    return false
  }

  function appendPlayerSelection(selection) {
    const entry = entries.value.find(entry => entry.seatId === Number(selection.seatId))
    const statement = pendingPlayer.value
    pendingPlayer.value = null
    if (statement) append(statement)
    append({ kind: 'action', label: entry?.label || selection.label || `Место ${selection.seatId}`, icon: 'ri-user-3-line', lineBreak: !statement })
    if (statement) appendRole(entry?.role)
  }

  function appendSelectedRole(role) {
    const statement = pendingRole.value
    pendingRole.value = null
    if (!statement) return false
    append(statement)
    appendRole(role)
    return true
  }

  return { handleStatement, appendPlayerSelection, appendSelectedRole, reset }
}
