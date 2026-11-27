export function getTableGeometry(width, height, seatCount) {
  const size = Math.min(width || 800, height || 600)
  const avatarRatio = seatCount < 11 ? 0.18 : seatCount < 12 ? 0.16 : seatCount < 16 ? 0.14 : 0.125
  const avatarSize = size * avatarRatio
  // Caption: 14px text, line height, padding, border and gap; plus an edge inset.
  const playerOrbit = Math.max(0, size / 2 - (avatarSize + 2) / 2 - 44)
  const angle = Math.sin(Math.PI / Math.max(2, seatCount))
  const tokenSizeTarget = Math.min(size * (seatCount < 12 ? 0.15 : 0.14), avatarSize)
  let tokenSize = tokenSizeTarget
  let tokenOrbit = 0

  // Keep the token edge overlapping each player's inner avatar edge by 32px.
  for (let attempt = 0; attempt < 4; attempt += 1) {
    tokenOrbit = Math.max(0, playerOrbit - avatarSize / 2 - tokenSize / 2 + 32)
    const separatedTokenSize = Math.max(0, 2 * tokenOrbit * angle - 6)
    tokenSize = Math.min(tokenSizeTarget, separatedTokenSize)
  }

  tokenOrbit = Math.max(0, playerOrbit - avatarSize / 2 - tokenSize / 2 + 32)
  return { size, avatarSize, playerOrbit, tokenOrbit, tokenSize }
}
