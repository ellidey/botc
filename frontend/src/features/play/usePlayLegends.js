import { computed, ref } from 'vue'

function normalizeLegend(legend) {
  if (!legend || typeof legend !== 'object') {
    return null
  }

  const id = Number(legend.id ?? 0)
  if (!Number.isInteger(id) || id < 1) {
    return null
  }

  const name = String(legend.name ?? '').trim()
  if (!name) {
    return null
  }

  const type = String(legend.type ?? '').trim()
  if (type !== 'storyteller' && type !== 'chronicler') {
    return null
  }

  return {
    id,
    name,
    image: typeof legend.image === 'string' && legend.image.trim().length > 0 ? legend.image.trim() : null,
    description: typeof legend.description === 'string' ? legend.description.trim() : '',
    type,
  }
}

export function usePlayLegends(legends, selectedLegendsSource, options = {}) {
  const legendsModalOpen = ref(false)
  const legendsUpdating = ref(false)

  const updateLegendIds =
    typeof options?.updateLegendIds === 'function' ? options.updateLegendIds : async () => null

  const availableLegends = computed(() => {
    const sourceLegends = Array.isArray(legends?.value) ? legends.value : Array.isArray(legends) ? legends : []

    return sourceLegends
      .map((legend) => normalizeLegend(legend))
      .filter((legend) => legend && typeof legend === 'object')
  })

  const legendById = computed(() => {
    const mappedLegends = new Map()

    availableLegends.value.forEach((legend) => {
      mappedLegends.set(legend.id, legend)
    })

    return mappedLegends
  })

  const selectedLegends = computed(() => {
    const sourceLegends = Array.isArray(selectedLegendsSource?.value)
      ? selectedLegendsSource.value
      : Array.isArray(selectedLegendsSource)
        ? selectedLegendsSource
        : []

    return sourceLegends
      .map((legend) => normalizeLegend(legend))
      .filter((legend) => legend && typeof legend === 'object')
  })

  const selectedLegendIds = computed(() =>
    selectedLegends.value
      .map((legend) => legend.id)
      .filter((legendId) => legendById.value.has(legendId)),
  )

  const legendDisplaySlots = computed(() =>
    selectedLegends.value.map((legend) => ({
      id: legend.id,
      ariaLabel: `Легенда ${legend.name}`,
      imageSrc: legend.image ?? '',
      arcLabel: legend.name ?? '',
      tooltip: legend.description ?? '',
      selected: true,
    })),
  )

  function openLegendsModal() {
    legendsModalOpen.value = true
  }

  function closeLegendsModal() {
    legendsModalOpen.value = false
  }

  async function updateSelectedLegendIds(nextLegendIds) {
    legendsUpdating.value = true

    try {
      await updateLegendIds(nextLegendIds)
    } finally {
      legendsUpdating.value = false
    }
  }

  async function toggleLegendSelection(legendId) {
    const normalizedLegendId = Number(legendId)
    if (
      legendsUpdating.value ||
      !Number.isInteger(normalizedLegendId) ||
      normalizedLegendId < 1 ||
      !legendById.value.has(normalizedLegendId)
    ) {
      return
    }

    const nextLegendIds = [...selectedLegendIds.value]
    const existingIndex = nextLegendIds.indexOf(normalizedLegendId)

    if (existingIndex >= 0) {
      nextLegendIds.splice(existingIndex, 1)
    } else {
      nextLegendIds.push(normalizedLegendId)
    }

    await updateSelectedLegendIds(nextLegendIds)
  }

  async function removeLegendSelection(legendId) {
    const normalizedLegendId = Number(legendId)
    if (
      legendsUpdating.value ||
      !Number.isInteger(normalizedLegendId) ||
      normalizedLegendId < 1 ||
      !legendById.value.has(normalizedLegendId)
    ) {
      return
    }

    const nextLegendIds = selectedLegendIds.value.filter((value) => value !== normalizedLegendId)
    await updateSelectedLegendIds(nextLegendIds)
  }

  return {
    legendsModalOpen,
    legendsUpdating,
    selectedLegendIds,
    selectedLegends,
    legendDisplaySlots,
    openLegendsModal,
    closeLegendsModal,
    toggleLegendSelection,
    removeLegendSelection,
  }
}
