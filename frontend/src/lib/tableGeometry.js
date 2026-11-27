export function getTableGeometry(width, height, seatCount) {
  const size = Math.min(width || 800, height || 600)
  const avatarRatio = seatCount < 11 ? 0.18 : seatCount < 12 ? 0.16 : seatCount < 16 ? 0.14 : 0.125
  const avatarSize = size * avatarRatio
  // Caption: 14px text, line height, padding, border and gap; plus an edge inset.
  const playerOrbit = Math.max(0, size / 2 - (avatarSize + 2) / 2 - 44)
  // Let tokens slightly overlap the inner edge of the avatars.
  const tokenOrbit = Math.max(0, playerOrbit - avatarSize * 0.75)
  const angle = Math.sin(Math.PI / Math.max(2, seatCount))
  const separatedTokenSize = Math.max(0, 2 * tokenOrbit * angle - 6)
  const tokenSize = Math.min(size * (seatCount < 12 ? 0.12 : 0.11), avatarSize, separatedTokenSize)
  return { size, avatarSize, playerOrbit, tokenOrbit, tokenSize }
}
