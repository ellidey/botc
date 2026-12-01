export function isLilMonstaDemonReminder(token) {
  if (String(token?.label ?? '').trim().toLowerCase() !== 'демон') return false

  const ownerId = String(token.role_id ?? '').trim().toLowerCase()
  return ownerId === 'lilmonsta' || (!ownerId && String(token.id ?? '').toLowerCase().startsWith('lilmonsta:'))
}

export function getNightWakeOrder(role, firstNight) {
  const order = Number(firstNight ? role.firstNight : role.otherNight)
  if (Number.isFinite(order) && order > 0) return order

  // The legacy catalog has no wake-up priority for Lil' Monsta.
  return role.id === 'lilmonsta' ? (firstNight ? 20.5 : 10.5) : 0
}
