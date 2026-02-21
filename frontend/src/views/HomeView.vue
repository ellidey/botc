<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import apiClient from '@/lib/api'
import JoinSessionModal from '@/components/JoinSessionModal.vue'
import CreateGameModal from '@/components/CreateGameModal.vue'
import { useAuthStore } from '@/stores/auth'

const router = useRouter()
const authStore = useAuthStore()
const isAuthenticated = computed(() => authStore.isAuthenticated)
const createModalOpen = ref(false)
const joinModalOpen = ref(false)
const roomsLoading = ref(false)
const roomsError = ref('')
const games = ref([])
const ROOM_REFRESH_MS = 5000
const isFetchingRooms = ref(false)
let roomRefreshTimer = null

const roomTypeMeta = {
  public: {
    label: 'Публичная',
    tone: 'public',
  },
  private: {
    label: 'Приватная',
    tone: 'private',
  },
}

function toNumber(value, fallback = 0) {
  const parsed = Number(value)
  return Number.isFinite(parsed) ? parsed : fallback
}

function extractErrorMessage(error, fallback) {
  const responseData = error?.response?.data

  if (responseData?.errors && typeof responseData.errors === 'object') {
    const firstError = Object.values(responseData.errors).find((entry) => Array.isArray(entry) && entry.length > 0)
    if (firstError) {
      return firstError[0]
    }
  }

  return responseData?.message || error?.message || fallback
}

function mapRoomToGame(room) {
  const roomType = String(room?.type ?? 'private').toLowerCase()
  const roomTypeConfig = roomTypeMeta[roomType] ?? roomTypeMeta.private

  const players = toNumber(room?.players_count, 0)
  const maxPlayers = toNumber(room?.max_players, 20)
  const spectators = toNumber(room?.spectators_count, 0)

  return {
    id: room?.identifier || `room-${room?.id ?? Math.random().toString(16).slice(2)}`,
    roomName: room?.identifier || `Комната #${room?.id ?? '—'}`,
    script: room?.script || '—',
    storyteller: room?.creator?.name || '—',
    players,
    maxPlayers,
    spectators,
    phase: roomTypeConfig.label,
    phaseTone: roomTypeConfig.tone,
  }
}

async function fetchRooms(options = {}) {
  const { silent = false } = options
  if (isFetchingRooms.value) {
    return
  }

  isFetchingRooms.value = true

  if (!silent) {
    roomsLoading.value = true
  }

  roomsError.value = ''

  try {
    const { data } = await apiClient.get('/rooms', {
      params: { _t: Date.now() },
    })

    const rooms = Array.isArray(data?.data) ? data.data : []
    games.value = rooms.map(mapRoomToGame)
  } catch (error) {
    games.value = []
    roomsError.value = extractErrorMessage(error, 'Не удалось загрузить список комнат.')
  } finally {
    isFetchingRooms.value = false
    if (!silent) {
      roomsLoading.value = false
    }
  }
}

function openCreateModal() {
  if (!isAuthenticated.value) {
    return
  }

  createModalOpen.value = true
}

function closeCreateModal() {
  createModalOpen.value = false
}

function openJoinModal() {
  if (!isAuthenticated.value) {
    return
  }

  joinModalOpen.value = true
}

function closeJoinModal() {
  joinModalOpen.value = false
}

async function handleCreateGame({ sessionId, visibility }) {
  try {
    const identifier = sessionId.trim()
    await apiClient.post('/rooms', {
      identifier,
      type: visibility,
    })

    closeCreateModal()
    await fetchRooms({ silent: true })

    router.push({
      name: 'play',
      params: { identifier },
    })
  } catch (error) {
    roomsError.value = extractErrorMessage(error, 'Не удалось создать игру.')
  }
}

function handleJoinBySession(sessionId) {
  closeJoinModal()
  router.push({
    name: 'play',
    params: { identifier: sessionId.trim() },
  })
}

function goToLogin() {
  router.push('/login')
}

function startRoomAutoRefresh() {
  stopRoomAutoRefresh()
  roomRefreshTimer = window.setInterval(() => {
    fetchRooms({ silent: true })
  }, ROOM_REFRESH_MS)
}

function stopRoomAutoRefresh() {
  if (roomRefreshTimer !== null) {
    window.clearInterval(roomRefreshTimer)
    roomRefreshTimer = null
  }
}

onMounted(() => {
  fetchRooms()
  startRoomAutoRefresh()
})

onBeforeUnmount(() => {
  stopRoomAutoRefresh()
})
</script>

<template>
  <section class="games-page">
    <div class="games-card">
      <header class="games-head">
        <h1>Выбор игр</h1>
        <p>Выберите комнату и подключитесь к текущей партии</p>
      </header>

      <div class="games-actions">
        <template v-if="isAuthenticated">
          <button type="button" class="games-action is-primary" @click="openCreateModal">
            <i class="ri-add-line" aria-hidden="true"></i>
            <span>Создать игру</span>
          </button>
          <button type="button" class="games-action" @click="openJoinModal">
            <i class="ri-login-box-line" aria-hidden="true"></i>
            <span>Присоединиться</span>
          </button>
        </template>

        <div v-else class="games-auth-warning" role="note">
          <div class="games-auth-warning-text">
            <i class="ri-information-line" aria-hidden="true"></i>
            <span>Для участия в игре необходимо авторизоваться.</span>
          </div>
          <button type="button" class="games-action is-primary" @click="goToLogin">
            <i class="ri-login-circle-line" aria-hidden="true"></i>
            <span>Войти</span>
          </button>
        </div>
      </div>

      <div class="games-table-wrap">
        <table class="games-table">
          <thead>
            <tr>
              <th>Комната</th>
              <th>Сценарий</th>
              <th>Рассказчик</th>
              <th>Игроки</th>
              <th>Тип</th>
              <th class="action-head"></th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="roomsLoading" class="table-state-row">
              <td colspan="6">
                <span class="table-state">
                  <i class="ri-loader-4-line spin" aria-hidden="true"></i>
                  Загрузка комнат...
                </span>
              </td>
            </tr>

            <tr v-else-if="roomsError" class="table-state-row">
              <td colspan="6">
                <span class="table-state is-error">
                  <i class="ri-error-warning-line" aria-hidden="true"></i>
                  {{ roomsError }}
                </span>
              </td>
            </tr>

            <tr v-else-if="games.length === 0" class="table-state-row">
              <td colspan="6">
                <span class="table-state">
                  <i class="ri-inbox-line" aria-hidden="true"></i>
                  Список комнат пуст.
                </span>
              </td>
            </tr>

            <template v-else>
              <tr v-for="game in games" :key="game.id">
                <td class="room-col">{{ game.roomName }}</td>
                <td>{{ game.script }}</td>
                <td>{{ game.storyteller }}</td>
                <td>
                  <div class="players-meta">
                    <span class="players-item">
                      <i class="ri-user-3-line" aria-hidden="true"></i>
                      {{ game.players }}/{{ game.maxPlayers }}
                    </span>
                    <span v-if="game.spectators > 0" class="players-item spectators-item">
                      <i class="ri-eye-line" aria-hidden="true"></i>
                      {{ game.spectators }}
                    </span>
                  </div>
                </td>
                <td>
                  <span class="phase-pill" :class="`is-${game.phaseTone}`">{{ game.phase }}</span>
                </td>
                <td class="action-col">
                  <RouterLink class="open-room" :to="{ name: 'play', params: { identifier: game.id } }">
                    Открыть
                    <i class="ri-arrow-right-up-line" aria-hidden="true"></i>
                  </RouterLink>
                </td>
              </tr>
            </template>
          </tbody>
        </table>
      </div>
    </div>

    <CreateGameModal
      v-if="createModalOpen"
      @close="closeCreateModal"
      @submit="handleCreateGame"
    />

    <JoinSessionModal
      v-if="joinModalOpen"
      @close="closeJoinModal"
      @submit="handleJoinBySession"
    />
  </section>
</template>

<style scoped lang="scss" src="@/assets/scss/pages/home.scss"></style>
