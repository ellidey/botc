import { computed, ref, watch } from 'vue'

const EMPTY_BLUFF_SLOTS = [null, null, null]

function normalizeBluffRoleIds(roleIds) {
  const nextRoleIds = Array.isArray(roleIds) ? roleIds.slice(0, 3) : []
  while (nextRoleIds.length < 3) {
    nextRoleIds.push(null)
  }

  return nextRoleIds.map((roleId) => {
    const normalizedRoleId = String(roleId ?? '').trim()
    return normalizedRoleId.length > 0 ? normalizedRoleId : null
  })
}

export function usePlayBluffs(characters, options = {}) {
  const roleModalOpen = ref(false)
  const activeBluffSlot = ref(null)
  const bluffSlots = ref([...EMPTY_BLUFF_SLOTS])
  const bluffRoleIds = computed(() => [...bluffSlots.value])
  const roomIdentifier = options?.roomIdentifier
  const storageKey = computed(() => {
    const identifier = String(roomIdentifier?.value ?? roomIdentifier ?? '').trim()
    return identifier ? `botc:bluffs:${identifier}` : ''
  })

  const selectedRoleId = computed(() =>
    activeBluffSlot.value === null ? null : bluffSlots.value[activeBluffSlot.value],
  )

  const characterById = computed(() => {
    const mappedCharacters = new Map()
    characters.value.forEach((character) => mappedCharacters.set(character.id, character))
    return mappedCharacters
  })

  function bluffSlotCharacter(index) {
    const characterId = bluffSlots.value[index]
    if (!characterId) return null
    return characterById.value.get(characterId) ?? null
  }

  function bluffSlotImage(index) {
    return bluffSlotCharacter(index)?.image ?? ''
  }

  function bluffSlotArcLabel(index) {
    return bluffSlotCharacter(index)?.name ?? ''
  }

  function bluffSlotTooltip(index) {
    return bluffSlotCharacter(index)?.ability ?? ''
  }

  function bluffSlotAriaLabel(index) {
    const roleName = bluffSlotCharacter(index)?.name
    if (roleName) {
      return `Выбранная роль блефа ${index + 1}: ${roleName}`
    }

    return `Выбрать роль для блефа ${index + 1}`
  }

  const bluffDisplaySlots = computed(() =>
    bluffSlots.value.map((_, index) => ({
      index,
      ariaLabel: bluffSlotAriaLabel(index),
      imageSrc: bluffSlotImage(index),
      arcLabel: bluffSlotArcLabel(index),
      tooltip: bluffSlotTooltip(index),
      team: bluffSlotCharacter(index)?.team ?? '',
      selected: Boolean(bluffSlots.value[index]),
    })),
  )

  function openRoleSelect(slotIndex) {
    activeBluffSlot.value = slotIndex
    roleModalOpen.value = true
  }

  function persistBluffRoles(roleIds) {
    if (typeof window === 'undefined') {
      return
    }

    const key = storageKey.value
    if (!key) {
      return
    }

    const normalizedRoleIds = normalizeBluffRoleIds(roleIds)
    const hasSelectedRoles = normalizedRoleIds.some((roleId) => typeof roleId === 'string' && roleId.length > 0)

    if (!hasSelectedRoles) {
      window.localStorage.removeItem(key)
      return
    }

    window.localStorage.setItem(key, JSON.stringify(normalizedRoleIds))
  }

  function loadPersistedBluffRoles() {
    if (typeof window === 'undefined') {
      bluffSlots.value = [...EMPTY_BLUFF_SLOTS]
      return
    }

    const key = storageKey.value
    if (!key) {
      bluffSlots.value = [...EMPTY_BLUFF_SLOTS]
      return
    }

    try {
      const storedValue = window.localStorage.getItem(key)
      bluffSlots.value = normalizeBluffRoleIds(storedValue ? JSON.parse(storedValue) : [])
    } catch {
      bluffSlots.value = [...EMPTY_BLUFF_SLOTS]
    }
  }

  function closeRoleSelect() {
    roleModalOpen.value = false
    activeBluffSlot.value = null
  }

  function selectBluffRole(characterId) {
    if (activeBluffSlot.value === null) return
    const nextRoleIds = [...bluffSlots.value]
    nextRoleIds[activeBluffSlot.value] = characterId
    bluffSlots.value = normalizeBluffRoleIds(nextRoleIds)
    persistBluffRoles(bluffSlots.value)
    closeRoleSelect()
  }

  function clearBluffRole() {
    if (activeBluffSlot.value === null) return
    const nextRoleIds = [...bluffSlots.value]
    nextRoleIds[activeBluffSlot.value] = null
    bluffSlots.value = normalizeBluffRoleIds(nextRoleIds)
    persistBluffRoles(bluffSlots.value)
    closeRoleSelect()
  }

  function setBluffRoles(roleIds) {
    bluffSlots.value = normalizeBluffRoleIds(roleIds)
    persistBluffRoles(bluffSlots.value)
  }

  function clearBluffs() {
    bluffSlots.value = [...EMPTY_BLUFF_SLOTS]

    if (typeof window === 'undefined') {
      return
    }

    const key = storageKey.value
    if (key) {
      window.localStorage.removeItem(key)
    }
  }

  watch(storageKey, () => {
    loadPersistedBluffRoles()
  }, { immediate: true })

  return {
    roleModalOpen,
    activeBluffSlot,
    selectedRoleId,
    bluffRoleIds,
    bluffDisplaySlots,
    openRoleSelect,
    closeRoleSelect,
    selectBluffRole,
    clearBluffRole,
    setBluffRoles,
    clearBluffs,
  }
}
