const localImages = import.meta.glob([
  '/src/assets/image/Trouble Brewing/*.webp',
  '/src/assets/image/roles/*.png',
], { eager: true, query: '?url', import: 'default' })

const imagesByName = new Map(Object.entries(localImages).map(([path, url]) => [
  path.split('/').pop().replace(/\.(png|webp)$/, ''), url,
]))

// IDs used by the bundled Russian scripts, in their original numerical order.
const scriptRoleNames = {
  defaultrussian: [
    'washerwoman', 'librarian', 'investigator', 'chef', 'empath', 'fortuneteller',
    'undertaker', 'monk', 'ravenkeeper', 'virgin', 'slayer', 'soldier', 'mayor',
    'butler', 'drunk', 'recluse', 'saint', 'poisoner', 'spy', 'scarletwoman', 'baron', 'imp',
  ],
  badmoonrisingrussion: [
    'sailor', 'chambermaid', 'exorcist', 'innkeeper', 'gambler', 'gossip', 'courtier',
    'professor', 'minstrel', 'tealady', 'pacifist', 'fool', 'tinker', 'moonchild',
    'goon', 'lunatic', 'godfather', 'devilsadvocate', 'assassin', 'mastermind',
    'zombuul', 'pukka', 'shabaloth', 'po', 'grandmother',
  ],
  sectsvioletsrussion: [
    'clockmaker', 'dreamer', 'snakecharmer', 'mathematician', 'flowergirl', 'towncrier',
    'oracle', 'savant', 'seamstress', 'philosopher', 'artist', 'juggler', 'sage',
    'mutant', 'sweetheart', 'barber', 'klutz', 'eviltwin', 'witch', 'cerenovus',
    'pithag', 'fanggu', 'vigormortis', 'nodashii', 'vortox',
  ],
}

const legacyEditions = {
  defaultrussian: 'tb',
  badmoonrisingrussion: 'bmr',
  sectsvioletsrussion: 'snv',
}

export function resolveAlignmentImages(role) {
  // Published versions can contain a snapshot from before alignment images existed.
  const source = role.image
  let base = typeof source === 'string'
    ? source.match(/^(\/images\/scripts\/roles\/[a-z]+\/[a-z0-9]+)_[ge]\.webp$/)?.[1]
    : null

  if (!base && (!source || String(source).startsWith('https://www.bloodstar.xyz/p/ZeroOne/'))) {
    const match = /^(\d*)_(defaultrussian|badmoonrisingrussion|sectsvioletsrussion)$/.exec(role.id)
    const code = match && scriptRoleNames[match[2]][Number(match[1])]
    if (code) base = `/images/scripts/roles/${legacyEditions[match[2]]}/${code}`
  }

  return {
    imageGood: role.imageGood || role.image_good || (base && `${base}_g.webp`),
    imageEvil: role.imageEvil || role.image_evil || (base && `${base}_e.webp`),
  }
}

export function resolveRoleImage(role) {
  const source = Array.isArray(role.image) ? role.image[0] : role.image
  const originalImage = typeof source === 'string' ? source.trim() : ''
  if (originalImage && !originalImage.startsWith('https://www.bloodstar.xyz/p/ZeroOne/')) {
    return originalImage
  }

  const match = /^(\d*)_(defaultrussian|badmoonrisingrussion|sectsvioletsrussion)$/.exec(String(role.id ?? ''))
  const name = match ? scriptRoleNames[match[2]]?.[Number(match[1])] : null
  return imagesByName.get(name) ?? (originalImage || null)
}

export function resolveBundledRoleImage(role) {
  const id = String(role?.id ?? '').trim().toLocaleLowerCase('en')
  if (imagesByName.has(id)) return imagesByName.get(id)

  const match = /^(\d*)_(defaultrussian|badmoonrisingrussion|sectsvioletsrussion)$/.exec(id)
  const name = match ? scriptRoleNames[match[2]]?.[Number(match[1])] : null
  return name ? imagesByName.get(name) ?? null : null
}
