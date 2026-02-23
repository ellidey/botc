import { computed, ref } from 'vue'

export function usePlayBluffs(characters) {
  const roleModalOpen = ref(false)
  const activeBluffSlot = ref(null)
  const bluffSlots = ref([null, null, null])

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

  function closeRoleSelect() {
    roleModalOpen.value = false
    activeBluffSlot.value = null
  }

  function selectBluffRole(characterId) {
    if (activeBluffSlot.value === null) return
    bluffSlots.value[activeBluffSlot.value] = characterId
    closeRoleSelect()
  }

  function clearBluffRole() {
    if (activeBluffSlot.value === null) return
    bluffSlots.value[activeBluffSlot.value] = null
    closeRoleSelect()
  }

  return {
    roleModalOpen,
    selectedRoleId,
    bluffDisplaySlots,
    openRoleSelect,
    closeRoleSelect,
    selectBluffRole,
    clearBluffRole,
  }
}

