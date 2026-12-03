import { computed, ref, watch } from 'vue'
import { getTableSeatNumber } from '@/lib/tableSeatNumber'

const STORAGE_PREFIX = 'botc.play.seat-token-roles'
const MAX_SEAT_ID = 20

function normalizeSeatId(value) {
  const parsed = Number(value)
  if (!Number.isInteger(parsed) || parsed < 1 || parsed > MAX_SEAT_ID) {
    return null
  }

  return parsed
}

function normalizeRoleId(value) {
  if (value === null || value === undefined) {
    return null
  }

  const normalized = String(value).trim()
  return normalized.length > 0 ? normalized : null
}

function parseStoredSeatRoles(rawValue) {
  if (!rawValue) return {}

  try {
    const parsed = JSON.parse(rawValue)
    return parsed && typeof parsed === 'object' ? parsed : {}
  } catch {
    return {}
  }
}

function normalizeSeatRoleMap(rawValue) {
  const source = rawValue && typeof rawValue === 'object' ? rawValue : {}
  const nextMap = {}

  Object.entries(source).forEach(([seatKey, roleId]) => {
    const seatId = normalizeSeatId(seatKey)
    const normalizedRoleId = normalizeRoleId(roleId)
    if (seatId === null || normalizedRoleId === null) {
      return
    }

    nextMap[seatId] = normalizedRoleId
  })

  return nextMap
}

export function useSeatTokenRoles({
  tableSeatIds,
  roomIdentifier,
  roles,
  travelers,
  fallbackSeatRoleIds,
  useSharedRoles,
}) {
  const seatTokenRoleIds = ref({})
  const seatTokenRoleModalOpen = ref(false)
  const activeSeatTokenSeatId = ref(null)
  const hydratingFromSession = ref(false)

  const storageKey = computed(() => {
    const identifier = String(roomIdentifier?.value ?? roomIdentifier ?? '').trim()
    return identifier ? `${STORAGE_PREFIX}:${identifier}` : ''
  })

  const roleById = computed(() => {
    const mappedRoles = new Map()
    const roleList = Array.isArray(roles?.value) ? roles.value : Array.isArray(roles) ? roles : []
    const travelerList = Array.isArray(travelers?.value)
      ? travelers.value
      : Array.isArray(travelers)
        ? travelers
        : []

    roleList.forEach((role) => {
      if (!role || typeof role !== 'object') return
      const roleId = normalizeRoleId(role.id)
      if (!roleId) return

      mappedRoles.set(roleId, role)
    })

    travelerList.forEach((traveler) => {
      if (!traveler || typeof traveler !== 'object') {
        return
      }

      const rawTravelerId = traveler.tokenRoleId ?? traveler.role_id ?? traveler.id
      const travelerId = Number(rawTravelerId)
      const roleId = normalizeRoleId(
        typeof rawTravelerId === 'string' && rawTravelerId.startsWith('traveler:')
          ? rawTravelerId
          : Number.isInteger(travelerId) && travelerId > 0
            ? `traveler:${travelerId}`
            : '',
      )
      const travelerName = String(traveler.name ?? '').trim()

      if (!roleId || !travelerName) {
        return
      }

      mappedRoles.set(roleId, {
        id: roleId,
        name: travelerName,
        team: 'traveler',
        image: typeof traveler.image === 'string' ? traveler.image.trim() : '',
        imageGood: typeof traveler.imageGood === 'string' ? traveler.imageGood.trim() : '',
        imageEvil: typeof traveler.imageEvil === 'string' ? traveler.imageEvil.trim() : '',
        ability: typeof traveler.description === 'string' ? traveler.description.trim() : '',
      })
    })

    return mappedRoles
  })

  const fallbackSeatTokenRoleIds = computed(() => {
    const source = fallbackSeatRoleIds?.value ?? fallbackSeatRoleIds ?? {}
    return normalizeSeatRoleMap(source)
  })

  const seatTokenRolesBySeatId = computed(() => {
    const mappedRoles = {}

    Object.entries(fallbackSeatTokenRoleIds.value).forEach(([seatKey, roleId]) => {
      const normalizedSeatId = normalizeSeatId(seatKey)
      const normalizedRoleId = normalizeRoleId(roleId)
      if (normalizedSeatId === null || !normalizedRoleId) {
        return
      }

      const role = roleById.value.get(normalizedRoleId)
      if (!role) {
        return
      }

      mappedRoles[normalizedSeatId] = role
    })

    if (useSharedRoles?.value) return mappedRoles

    Object.entries(seatTokenRoleIds.value).forEach(([seatKey, roleId]) => {
      const normalizedSeatId = normalizeSeatId(seatKey)
      const normalizedRoleId = normalizeRoleId(roleId)
      if (normalizedSeatId === null || !normalizedRoleId) {
        return
      }

      const role = roleById.value.get(normalizedRoleId)
      if (!role) {
        return
      }

      mappedRoles[normalizedSeatId] = role
    })

    return mappedRoles
  })

  const selectedSeatTokenRoleId = computed(() => {
    const seatId = activeSeatTokenSeatId.value
    if (!Number.isInteger(seatId) || seatId < 1) {
      return null
    }

    return seatTokenRoleIds.value[seatId] ?? fallbackSeatTokenRoleIds.value[seatId] ?? null
  })

  const seatTokenRoleModalTitle = computed(() => {
    const seatId = activeSeatTokenSeatId.value
    if (!Number.isInteger(seatId) || seatId < 1) {
      return 'Выбрать роль для места'
    }

    return `Выбрать роль для места ${getTableSeatNumber(tableSeatIds?.value ?? [], seatId)}`
  })

  function persistSeatTokenRoles() {
    if (hydratingFromSession.value || typeof window === 'undefined') {
      return
    }

    const key = storageKey.value
    if (!key) {
      return
    }

    const normalizedMap = normalizeSeatRoleMap(seatTokenRoleIds.value)
    if (Object.keys(normalizedMap).length === 0) {
      window.sessionStorage.removeItem(key)
      return
    }

    window.sessionStorage.setItem(key, JSON.stringify(normalizedMap))
  }

  function loadSeatTokenRolesFromSession() {
    if (typeof window === 'undefined') {
      seatTokenRoleIds.value = {}
      return
    }

    hydratingFromSession.value = true
    try {
      const key = storageKey.value
      if (!key) {
        seatTokenRoleIds.value = {}
        return
      }

      const stored = parseStoredSeatRoles(window.sessionStorage.getItem(key))
      seatTokenRoleIds.value = normalizeSeatRoleMap(stored)
    } finally {
      hydratingFromSession.value = false
    }
  }

  function pruneSeatTokenRolesByAvailableRoles() {
    if (roleById.value.size === 0) {
      return
    }

    const nextMap = {}
    let changed = false

    Object.entries(seatTokenRoleIds.value).forEach(([seatKey, roleId]) => {
      const normalizedSeatId = normalizeSeatId(seatKey)
      const normalizedRoleId = normalizeRoleId(roleId)

      const isTravelerRoleId = normalizedRoleId ? normalizedRoleId.startsWith('traveler:') : false
      if (
        normalizedSeatId === null ||
        !normalizedRoleId ||
        (!roleById.value.has(normalizedRoleId) && !isTravelerRoleId)
      ) {
        changed = true
        return
      }

      nextMap[normalizedSeatId] = normalizedRoleId
    })

    if (changed) {
      seatTokenRoleIds.value = nextMap
    }
  }

  function openSeatTokenRoleModal(seatId) {
    const normalizedSeatId = normalizeSeatId(seatId)
    if (normalizedSeatId === null) {
      return
    }

    activeSeatTokenSeatId.value = normalizedSeatId
    seatTokenRoleModalOpen.value = true
  }

  function closeSeatTokenRoleModal() {
    seatTokenRoleModalOpen.value = false
    activeSeatTokenSeatId.value = null
  }

  function setSeatTokenRoleForActiveSeat(roleId) {
    const seatId = activeSeatTokenSeatId.value
    const normalizedRoleId = normalizeRoleId(roleId)
    if (!Number.isInteger(seatId) || seatId < 1 || !normalizedRoleId) {
      return
    }

    if (roleById.value.size > 0 && !roleById.value.has(normalizedRoleId)) {
      return
    }

    seatTokenRoleIds.value = {
      ...seatTokenRoleIds.value,
      [seatId]: normalizedRoleId,
    }

    closeSeatTokenRoleModal()
  }

  function clearSeatTokenRoleForActiveSeat() {
    const seatId = activeSeatTokenSeatId.value
    if (!Number.isInteger(seatId) || seatId < 1) {
      return
    }

    if (!Object.prototype.hasOwnProperty.call(seatTokenRoleIds.value, seatId)) {
      closeSeatTokenRoleModal()
      return
    }

    const nextMap = { ...seatTokenRoleIds.value }
    delete nextMap[seatId]
    seatTokenRoleIds.value = nextMap
    closeSeatTokenRoleModal()
  }

  function clearAllSeatTokenRoles() {
    if (Object.keys(seatTokenRoleIds.value).length === 0) {
      closeSeatTokenRoleModal()
      return
    }

    seatTokenRoleIds.value = {}
    closeSeatTokenRoleModal()
  }

  function replaceSeatTokenRoles(nextSeatRoleMap) {
    const normalizedMap = normalizeSeatRoleMap(nextSeatRoleMap)
    seatTokenRoleIds.value = normalizedMap
    closeSeatTokenRoleModal()
  }

  watch(storageKey, () => {
    closeSeatTokenRoleModal()
    loadSeatTokenRolesFromSession()
  }, { immediate: true })

  watch(roleById, () => {
    pruneSeatTokenRolesByAvailableRoles()
  })

  watch(seatTokenRoleIds, () => {
    persistSeatTokenRoles()
  }, { deep: true })

  return {
    seatTokenRoleIds,
    seatTokenRolesBySeatId,
    seatTokenRoleModalOpen,
    activeSeatTokenSeatId,
    selectedSeatTokenRoleId,
    seatTokenRoleModalTitle,
    openSeatTokenRoleModal,
    closeSeatTokenRoleModal,
    setSeatTokenRoleForActiveSeat,
    clearSeatTokenRoleForActiveSeat,
    clearAllSeatTokenRoles,
    replaceSeatTokenRoles,
  }
}
