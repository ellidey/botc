import { computed, ref } from 'vue'
import { defineStore, storeToRefs } from 'pinia'
import { useScriptSetStore } from './scriptSet.js'

const initialPlayers = [
  { id: 1, name: 'Место 1', seat: 1 },
  { id: 2, name: 'Место 2', seat: 2 },
  { id: 3, name: 'Место 3', seat: 3 },
  { id: 4, name: 'Место 4', seat: 4 },
  { id: 5, name: 'Место 5', seat: 5 },
  { id: 6, name: 'Место 6', seat: 6 },
  { id: 7, name: 'Место 7', seat: 7 },
  { id: 8, name: 'Место 8', seat: 8 },
  { id: 9, name: 'Место 9', seat: 9 },
  { id: 10, name: 'Место 10', seat: 10 },
  { id: 11, name: 'Место 11', seat: 11 },
]

const initialRooms = [
  { id: 'monastery', name: 'Монастырь' },
  { id: 'church', name: 'Церковь' },
  { id: 'cemetery', name: 'Кладбище' },
  { id: 'library', name: 'Библиотека' },
  { id: 'laboratory', name: 'Лаборатория' },
]

const defaultRoomId = null
const DEFAULT_TABLE_SEAT_IDS = Array.from({ length: 12 }, (_, index) => index + 1)
const MAX_TABLE_SEAT_ID = 20

export const usePlayTableStore = defineStore('playTable', () => {
  const scriptSetStore = useScriptSetStore()
  const { characters } = storeToRefs(scriptSetStore)

  const players = ref(
    initialPlayers.map((player) => ({
      ...player,
      isAlive: true,
      handRaised: false,
      roomId: defaultRoomId,
      characterId: null,
    })),
  )

  const rooms = ref(initialRooms)
  const tableSeatIds = ref([...DEFAULT_TABLE_SEAT_IDS])
  const phase = ref('day')
  const dayCounter = ref(1)
  const selectedPlayerId = ref(players.value[0]?.id ?? null)

  const selectedPlayer = computed(() => players.value.find((player) => player.id === selectedPlayerId.value) ?? null)
  const aliveCount = computed(() => players.value.filter((player) => player.isAlive).length)
  const raisedHandsCount = computed(() => players.value.filter((player) => player.handRaised).length)

  function getPlayer(playerId = selectedPlayerId.value) {
    if (!playerId) return null
    return players.value.find((player) => player.id === playerId) ?? null
  }

  function selectPlayer(playerId) {
    selectedPlayerId.value = playerId
  }

  function togglePhase() {
    if (phase.value === 'day') {
      phase.value = 'night'
      return
    }

    phase.value = 'day'
    dayCounter.value += 1
  }

  function toggleHand(playerId = selectedPlayerId.value) {
    const player = getPlayer(playerId)
    if (!player) return

    player.handRaised = !player.handRaised
  }

  function toggleLifeState(playerId = selectedPlayerId.value) {
    const player = getPlayer(playerId)
    if (!player) return

    player.isAlive = !player.isAlive
  }

  function movePlayerToRoom(roomId, playerId = selectedPlayerId.value) {
    const player = getPlayer(playerId)
    if (!player || !roomId || player.roomId === roomId) return

    const room = rooms.value.find((item) => item.id === roomId)
    if (!room) return

    player.roomId = roomId
  }

  function leavePlayerRoom(playerId = selectedPlayerId.value) {
    const player = getPlayer(playerId)
    if (!player || !player.roomId) return

    player.roomId = null
  }

  function assignCharacter(characterId, playerId = selectedPlayerId.value) {
    const player = getPlayer(playerId)
    if (!player || !characterId) return

    const character = characters.value.find((item) => item.id === characterId)
    if (!character) return

    player.characterId = characterId
  }

  function clearCharacter(playerId = selectedPlayerId.value) {
    const player = getPlayer(playerId)
    if (!player || !player.characterId) return

    player.characterId = null
  }

  function requestPrivateChat(playerId = selectedPlayerId.value) {
    const player = getPlayer(playerId)
    if (!player) return
  }

  function resetHands() {
    players.value.forEach((player) => {
      player.handRaised = false
    })
  }

  function normalizeSeatId(value) {
    const parsed = Number(value)
    if (!Number.isInteger(parsed)) return null
    if (parsed < 1 || parsed > MAX_TABLE_SEAT_ID) return null
    return parsed
  }

  function normalizeSeatIdList(values) {
    if (!Array.isArray(values)) return []

    const uniqueSeatIds = new Set()
    values.forEach((value) => {
      const seatId = normalizeSeatId(value)
      if (seatId !== null) {
        uniqueSeatIds.add(seatId)
      }
    })

    return [...uniqueSeatIds].sort((left, right) => left - right)
  }

  function setTableSeatIds(nextSeatIds) {
    tableSeatIds.value = normalizeSeatIdList(nextSeatIds)
  }

  function addTableSeat() {
    const existingSeatIds = new Set(tableSeatIds.value)

    for (let seatId = 1; seatId <= MAX_TABLE_SEAT_ID; seatId += 1) {
      if (!existingSeatIds.has(seatId)) {
        tableSeatIds.value = [...tableSeatIds.value, seatId].sort((left, right) => left - right)
        return seatId
      }
    }

    return null
  }

  function clearEmptyTableSeats(occupiedSeatIds = []) {
    const occupiedSet = new Set(normalizeSeatIdList(occupiedSeatIds))
    tableSeatIds.value = tableSeatIds.value.filter((seatId) => occupiedSet.has(seatId))
  }

  function clearAllTableSeats() {
    tableSeatIds.value = []
  }

  return {
    players,
    rooms,
    tableSeatIds,
    characters,
    phase,
    dayCounter,
    selectedPlayerId,
    selectedPlayer,
    aliveCount,
    raisedHandsCount,
    selectPlayer,
    togglePhase,
    toggleHand,
    toggleLifeState,
    movePlayerToRoom,
    leavePlayerRoom,
    assignCharacter,
    clearCharacter,
    requestPrivateChat,
    resetHands,
    setTableSeatIds,
    addTableSeat,
    clearEmptyTableSeats,
    clearAllTableSeats,
  }
})
