<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import apiClient from '@/lib/api'
import JoinSessionModal from '@/components/JoinSessionModal.vue'
import CreateGameModal from '@/components/CreateGameModal.vue'
import { useAuthStore } from '@/stores/auth'

const router = useRouter()
const authStore = useAuthStore()
const isAuthenticated = computed(() => authStore.isAuthenticated)
const createModalOpen = ref(false)
const createGameError = ref('')
const joinModalOpen = ref(false)
const roomsLoading = ref(false)
const roomsError = ref('')
const activeRoomLoading = ref(false)
const activeRoomActionLoading = ref(false)
const activeRoomError = ref('')
const activeRoom = ref(null)
const games = ref([])
const creatingGame = ref(false)
const ROOM_REFRESH_MS = 5000
const isFetchingRooms = ref(false)
let roomRefreshTimer = null
const hasActiveRoom = computed(() => Boolean(activeRoom.value?.identifier))
const showActiveRoomBanner = computed(
  () => isAuthenticated.value && (activeRoomLoading.value || hasActiveRoom.value || Boolean(activeRoomError.value)),
)

function toNumber(value, fallback = 0) {
  const parsed = Number(value)
  return Number.isFinite(parsed) ? parsed : fallback
}

function mapScript(script) {
  if (script && typeof script === 'object') {
    return {
      name: String(script.name || '—'),
      image: typeof script.image === 'string' && script.image.length > 0 ? script.image : null,
      description: typeof script.description === 'string' ? script.description : '',
      color: typeof script.color === 'string' && script.color.trim().length > 0 ? script.color.trim() : null,
    }
  }

  if (typeof script === 'string' && script.length > 0) {
    return {
      name: script,
      image: null,
      description: '',
      color: null,
    }
  }

  return {
    name: '—',
    image: null,
    description: '',
    color: null,
  }
}

function scriptTitleStyle(script) {
  const color = typeof script?.color === 'string' ? script.color.trim() : ''
  if (!color) {
    return undefined
  }

  return {
    '--script-title-gradient': `linear-gradient(92deg, var(--color-text) 0%, ${color} 100%)`,
  }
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
  const players = toNumber(room?.players_count, 0)
  const spectators = toNumber(room?.spectators_count, 0)

  return {
    id: room?.identifier || `room-${room?.id ?? Math.random().toString(16).slice(2)}`,
    roomName: room?.identifier || `Комната #${room?.id ?? '—'}`,
    script: mapScript(room?.script),
    storyteller: room?.creator?.name || '—',
    players,
    spectators,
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
    games.value = rooms
      .filter((room) => String(room?.type ?? 'private').toLowerCase() === 'public')
      .map(mapRoomToGame)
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

function mapActiveRoom(room) {
  if (!room || typeof room !== 'object') return null

  const identifier = String(room.identifier ?? '').trim()
  if (!identifier) return null

  return {
    identifier,
    script: mapScript(room.script),
    storyteller: room?.creator?.name || '—',
  }
}

async function fetchActiveRoom() {
  activeRoomError.value = ''

  if (!isAuthenticated.value) {
    activeRoom.value = null
    return
  }

  const roomId = Number(authStore.user?.room_id)
  if (!Number.isFinite(roomId) || roomId <= 0) {
    activeRoom.value = null
    return
  }

  activeRoomLoading.value = true

  try {
    const { data } = await apiClient.get('/rooms/current', {
      params: { _t: Date.now() },
    })
    const mappedRoom = mapActiveRoom(data?.data ?? null)
    activeRoom.value = mappedRoom

    if (!mappedRoom && authStore.user?.room_id) {
      authStore.patchUser({
        room_id: null,
        table_seat: null,
      })
    }
  } catch (error) {
    activeRoom.value = null
    activeRoomError.value = extractErrorMessage(error, 'Не удалось получить активную комнату.')
  } finally {
    activeRoomLoading.value = false
  }
}

function reconnectToActiveRoom() {
  const identifier = String(activeRoom.value?.identifier ?? '').trim()
  if (!identifier || activeRoomActionLoading.value) {
    return
  }

  router.push({
    name: 'play',
    params: { identifier },
  })
}

async function leaveActiveRoom() {
  const identifier = String(activeRoom.value?.identifier ?? '').trim()
  if (!identifier || activeRoomActionLoading.value) {
    return
  }

  activeRoomActionLoading.value = true
  activeRoomError.value = ''

  try {
    const { data } = await apiClient.post(`/rooms/${encodeURIComponent(identifier)}/leave`)
    const nextUser = data?.data ?? null

    if (nextUser?.id) {
      authStore.setUser(nextUser)
    } else {
      authStore.patchUser({
        room_id: null,
        table_seat: null,
      })
    }

    activeRoom.value = null
  } catch (error) {
    activeRoomError.value = extractErrorMessage(error, 'Не удалось покинуть текущую комнату.')
  } finally {
    activeRoomActionLoading.value = false
  }
}

function openCreateModal() {
  if (!isAuthenticated.value) {
    return
  }

  createGameError.value = ''
  createModalOpen.value = true
}

function closeCreateModal() {
  createGameError.value = ''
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
  if (creatingGame.value) {
    return
  }

  creatingGame.value = true
  createGameError.value = ''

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
    creatingGame.value = false
    createGameError.value = extractErrorMessage(error, 'Не удалось создать комнату.')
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
  fetchActiveRoom()
})

onBeforeUnmount(() => {
  stopRoomAutoRefresh()
})

watch(
  () => [isAuthenticated.value, authStore.user?.room_id],
  ([nextIsAuthenticated, nextRoomId], [prevIsAuthenticated, prevRoomId]) => {
    if (!nextIsAuthenticated) {
      activeRoomError.value = ''
      activeRoom.value = null
      return
    }

    if (nextIsAuthenticated !== prevIsAuthenticated || nextRoomId !== prevRoomId) {
      fetchActiveRoom()
    }
  },
)
</script>

<template>
  <section class="games-page">
    <div class="games-stack" :class="{ 'has-active-room': showActiveRoomBanner }">
      <div v-if="showActiveRoomBanner" class="active-room-banner">
        <div class="active-room-banner-head">
          <i class="ri-door-open-line" aria-hidden="true"></i>
          <strong>Текущая игра</strong>
        </div>

        <p v-if="activeRoomLoading" class="active-room-banner-state">
          <i class="ri-loader-4-line spin" aria-hidden="true"></i>
          Проверяем активную комнату...
        </p>

        <p v-else-if="activeRoomError" class="active-room-banner-state is-error">
          <i class="ri-error-warning-line" aria-hidden="true"></i>
          {{ activeRoomError }}
        </p>

        <template v-else-if="hasActiveRoom">
          <div class="active-room-banner-meta">
            <span class="active-room-chip">
              <i class="ri-hashtag" aria-hidden="true"></i>
              {{ activeRoom.identifier }}
            </span>
            <span class="active-room-chip">
              <i class="ri-user-star-line" aria-hidden="true"></i>
              {{ activeRoom.storyteller }}
            </span>
            <span class="active-room-chip">
              <i class="ri-ghost-2-line" aria-hidden="true"></i>
              <span class="active-room-script-name" :style="scriptTitleStyle(activeRoom.script)">{{ activeRoom.script.name }}</span>
            </span>
          </div>

          <div class="active-room-banner-actions">
            <button type="button" class="games-action is-primary" :disabled="activeRoomActionLoading" @click="reconnectToActiveRoom">
              <i class="ri-login-box-line" aria-hidden="true"></i>
              <span>Переподключиться</span>
            </button>
            <button type="button" class="games-action" :disabled="activeRoomActionLoading" @click="leaveActiveRoom">
              <i class="ri-logout-box-r-line" aria-hidden="true"></i>
              <span>{{ activeRoomActionLoading ? 'Выходим...' : 'Покинуть' }}</span>
            </button>
          </div>
        </template>
      </div>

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
                <th class="action-head"></th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="roomsLoading" class="table-state-row">
                <td colspan="5">
                  <span class="table-state">
                    <i class="ri-loader-4-line spin" aria-hidden="true"></i>
                    Загрузка комнат...
                  </span>
                </td>
              </tr>

              <tr v-else-if="roomsError" class="table-state-row">
                <td colspan="5">
                  <span class="table-state is-error">
                    <i class="ri-error-warning-line" aria-hidden="true"></i>
                    {{ roomsError }}
                  </span>
                </td>
              </tr>

              <tr v-else-if="games.length === 0" class="table-state-row">
                <td colspan="5">
                  <span class="table-state">
                    <i class="ri-inbox-line" aria-hidden="true"></i>
                    Список комнат пуст.
                  </span>
                </td>
              </tr>

              <template v-else>
                <tr v-for="game in games" :key="game.id">
                  <td class="room-col">{{ game.roomName }}</td>
                  <td>
                    <div class="script-meta">
                      <span class="script-icon" aria-hidden="true">
                        <img
                          v-if="game.script.image"
                          :src="game.script.image"
                          :alt="game.script.name"
                          loading="lazy"
                        />
                        <i v-else class="ri-file-list-3-line"></i>
                      </span>
                      <span class="script-title" :style="scriptTitleStyle(game.script)">{{ game.script.name }}</span>
                    </div>
                  </td>
                  <td>{{ game.storyteller }}</td>
                  <td>
                    <div class="players-meta">
                      <span class="players-item">
                        <i class="ri-user-3-line" aria-hidden="true"></i>
                        {{ game.players }}
                      </span>
                      <span v-if="game.spectators > 0" class="players-item spectators-item">
                        <i class="ri-eye-line" aria-hidden="true"></i>
                        {{ game.spectators }}
                      </span>
                    </div>
                  </td>
                  <td class="action-col">
                    <RouterLink
                      v-if="isAuthenticated"
                      class="open-room"
                      :to="{ name: 'play', params: { identifier: game.id } }"
                    >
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
    </div>

    <CreateGameModal
      v-if="createModalOpen"
      :submitting="creatingGame"
      :error-message="createGameError"
      @close="closeCreateModal"
      @submit="handleCreateGame"
    />

    <JoinSessionModal
      v-if="joinModalOpen"
      @close="closeJoinModal"
      @submit="handleJoinBySession"
    />

    <div v-if="creatingGame" class="create-room-overlay" role="status" aria-live="polite" aria-busy="true">
      <div class="create-room-overlay-card">
        <i class="ri-loader-4-line create-room-overlay-icon" aria-hidden="true"></i>
        <p>Создаем комнату и подключаем...</p>
      </div>
    </div>
  </section>
</template>

<style scoped lang="scss" src="@/assets/scss/pages/home.scss"></style>
