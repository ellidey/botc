import { getNightWakeOrder } from './lilMonsta'

export function orderedNightRoles(roles, firstNight) {
  return roles.map(role => ({
    ...role,
    order: getNightWakeOrder(role, firstNight),
    reminder: String((firstNight ? role.firstNightReminder : role.otherNightReminder) ?? '').trim(),
  }))
    .filter(role => role.order > 0)
    .sort((left, right) => left.order - right.order
      || String(left.name ?? '').trim().localeCompare(String(right.name ?? '').trim(), 'ru'))
}
