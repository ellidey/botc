import apiClient from '@/lib/api'

export const DJINN_CODE = 'npc:djinn'

export const teamInfo = {
  townsfolk: { label: 'Горожане' },
  outsider: { label: 'Изгои' },
  minion: { label: 'Приспешники' },
  demon: { label: 'Демоны' },
  traveller: { label: 'Путники' },
}
export const fabledTypes = {
  storyteller: { label: 'Сказочники' },
  chronicler: { label: 'Летописцы' },
}

export async function loadScriptCatalog() {
  const [{ data: rolesData }, { data: fabledData }] = await Promise.all([
    apiClient.get('/roles'),
    apiClient.get('/fabled'),
  ])
  const baseRoles = (Array.isArray(rolesData?.data) ? rolesData.data : []).map((role) => ({
    definition: role.definition,
    id: Number(role.id),
    code: String(role.code || ''),
    name: String(role.name || ''),
    team: String(role.team || ''),
    edition: String(role.edition || ''),
    alignment: String(role.alignment || ''),
    description: String(role.description || ''),
    image: String(role.image || ''),
  })).filter((role) => role.code && teamInfo[role.team] && role.team !== 'fabled')
  const npcRoles = (Array.isArray(fabledData?.data) ? fabledData.data : []).map((npc) => {
    const image = typeof npc.image === 'string' ? npc.image : ''
    const imageCode = image.match(/\/([^/]+)\.[a-zA-Z0-9]+$/)?.[1]
    const normalizedName = String(npc.name || '').toLocaleLowerCase('ru')
    const nameCode = ['bootlegger', 'контрабандист', 'бутлегер'].includes(normalizedName) ? 'bootlegger' : ''
    const id = imageCode || nameCode || `fabled-${npc.id}`
    const ability = String(npc.description || '')
    const npcType = fabledTypes[npc.type] ? npc.type : 'storyteller'

    return {
      id: npc.id,
      code: `npc:${id}`,
      name: String(npc.name || ''),
      team: 'fabled',
      npcType,
      filterTeam: npcType,
      edition: 'fabled',
      alignment: 'neutral',
      description: ability,
      image,
      scriptEntry: {
        id,
        name: String(npc.name || ''),
        team: 'fabled',
        edition: 'fabled',
        ability,
        image,
      },
    }
  }).filter((npc) => npc.name)

  if (!npcRoles.some((npc) => npc.code === DJINN_CODE)) {
    const djinn = {
      id: 'djinn',
      code: DJINN_CODE,
      name: 'Джинн',
      team: 'fabled',
      npcType: 'storyteller',
      filterTeam: 'storyteller',
      edition: 'fabled',
      alignment: 'neutral',
      description: 'Используйте особое правило Джинна. Все игроки знают, что это такое.',
      image: '/images/fabled/djinn.webp',
    }
    djinn.scriptEntry = {
      id: 'djinn',
      name: djinn.name,
      team: 'fabled',
      edition: 'fabled',
      ability: djinn.description,
      image: djinn.image,
    }
    npcRoles.push(djinn)
  }

  if (!npcRoles.some((npc) => npc.code === 'npc:bootlegger')) {
    const bootlegger = {
      id: 'bootlegger',
      code: 'npc:bootlegger',
      name: 'Контрабандист',
      team: 'fabled',
      npcType: 'storyteller',
      filterTeam: 'storyteller',
      edition: 'fabled',
      alignment: 'neutral',
      description: 'В этом сценарии есть авторские персонажи или правила.',
      image: '/images/fabled/bootlegger.webp',
    }
    bootlegger.scriptEntry = {
      id: 'bootlegger',
      name: bootlegger.name,
      team: 'fabled',
      edition: 'fabled',
      ability: bootlegger.description,
      image: bootlegger.image,
    }
    npcRoles.push(bootlegger)
  }

  return [...baseRoles, ...npcRoles]
}

export function resolveScriptEntry(entry, catalog) {
  const id = typeof entry === 'string' ? entry : entry?.id || entry?.code
  const known = catalog.find(role => role.code === id || role.code === `npc:${id}`)
  if (!entry?.team) {
    if (!known) throw new Error(`Неизвестный код роли: ${id || 'без кода'}`)
    return known
  }
  const team = entry.team === 'traveler' ? 'traveller' : entry.team
  if (!id || id === '_meta' || !entry.name?.trim() || !(Object.hasOwn(teamInfo, team) || team === 'fabled')) {
    throw new Error('Для каждой роли нужны код, название и команда.')
  }
  const original = known?.definition || known?.scriptEntry
  if (original && !entry.homebrew &&
      Object.keys(entry).every(key => JSON.stringify(entry[key]) === JSON.stringify(original[key]))) {
    return known
  }
  const npcType = team === 'fabled' ? known?.npcType || 'storyteller' : undefined
  return {
    ...known,
    code: known?.code || `custom:${id}`,
    name: entry.name, description: entry.ability || '', team, npcType,
    filterTeam: npcType || team, edition: known?.edition || 'custom',
    image: Array.isArray(entry.image) ? entry.image[0] : entry.image,
    scriptEntry: { ...entry, team },
  }
}

export const importStorageKey = 'scenario-json-import'

export function detectScriptMode(json, catalog) {
  if (!Array.isArray(json)) throw new Error('В JSON ожидается массив персонажей.')
  const entries = json.filter(entry => entry?.id !== '_meta')
  if (!entries.length) throw new Error('В файле нет персонажей.')
  const roles = entries.map(entry => resolveScriptEntry(entry, catalog))
  if (new Set(roles.map(role => role.code)).size !== roles.length) {
    throw new Error('Коды персонажей должны быть уникальными.')
  }
  return roles.some(role => !catalog.includes(role)) ? 'advanced' : 'standard'
}
