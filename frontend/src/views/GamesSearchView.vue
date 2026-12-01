<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import CreateGameModal from '@/components/CreateGameModal.vue'
import JoinSessionModal from '@/components/JoinSessionModal.vue'
import apiClient from '@/lib/api'
import { useAuthStore } from '@/stores/auth'
import gameSearchArt from '@/assets/image/landing/blood-moon.png'

const defaultScriptIcon = '/images/scripts/default.png'

const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()

const isAuthenticated = computed(() => authStore.isAuthenticated)
const query = ref('')
const filter = ref('all')
const rooms = ref([])
const roomsLoading = ref(true)
const roomsRefreshing = ref(false)
const roomsError = ref('')
const activeRoom = ref(null)
const activeRoomLoading = ref(false)
const activeRoomError = ref('')
const activeRoomActionLoading = ref(false)
const joinModalOpen = ref(false)
const createModalOpen = ref(false)
const creatingRoom = ref(false)
const createError = ref('')
const joiningRoomId = ref('')
const tableAccessMessage = computed(() => {
  if (route.query.tableAccess === 'banned') return 'Один из рассказчиков добавил вас в банлист.'
  if (route.query.tableAccess === 'kicked') return 'Рассказчик удалил вас из комнаты.'
  if (route.query.tableAccess === 'removed') return 'Вы больше не состоите в этой комнате.'
  return ''
})

const filters = [
  { id: 'all', label: 'Все комнаты' },
  { id: 'waiting', label: 'Собирают игроков' },
  { id: 'running', label: 'Играют сейчас' },
]

const filteredRooms = computed(() => {
  const search = query.value.trim().toLocaleLowerCase('ru')

  return rooms.value.filter((room) => {
    const matchesFilter = filter.value === 'all'
      || (filter.value === 'running' && room.isRunning)
      || (filter.value === 'waiting' && !room.isRunning)
    const searchableText = [room.identifier, room.script.name, room.storyteller]
      .join(' ')
      .toLocaleLowerCase('ru')

    return matchesFilter && (!search || searchableText.includes(search))
  })
})
let roomsRequestActive = false

const roomCountLabel = computed(() => {
  const count = filteredRooms.value.length
  const lastTwo = count % 100
  const last = count % 10
  const word = lastTwo >= 11 && lastTwo <= 14
    ? 'комнат'
    : last === 1
      ? 'комната'
      : last >= 2 && last <= 4
        ? 'комнаты'
        : 'комнат'

  return `${count} ${word}`
})

function mapScript(script) {
  if (script && typeof script === 'object') {
    const image = typeof script.image === 'string' ? script.image.trim() : ''
    return {
      name: String(script.name || 'Сценарий не выбран'),
      image: image || defaultScriptIcon,
    }
  }

  return { name: typeof script === 'string' && script ? script : 'Сценарий не выбран', image: defaultScriptIcon }
}

function mapRoom(room) {
  const status = String(room?.status || '')
  const isRunning = /^(night|day):/i.test(status)
  const seatCount = Array.isArray(room?.table_seat_ids) ? room.table_seat_ids.length : 0

  return {
    identifier: String(room?.identifier || ''),
    status,
    isRunning,
    script: mapScript(room?.script),
    storyteller: String(room?.creator?.name || 'Рассказчик'),
    storytellerAvatar: String(room?.creator?.avatar || ''),
    players: Number(room?.players_count || 0),
    spectators: Number(room?.spectators_count || 0),
    seatCount,
    createdAt: room?.created_at || '',
  }
}

function errorMessage(error, fallback) {
  return error?.response?.data?.message || error?.message || fallback
}

async function fetchRooms({ silent = false } = {}) {
  if (roomsRequestActive) return
  roomsRequestActive = true

  if (silent) {
    roomsRefreshing.value = true
  } else {
    roomsLoading.value = true
  }
  roomsError.value = ''

  try {
    const { data } = await apiClient.get('/rooms', { params: { _t: Date.now() } })
    const roomList = Array.isArray(data?.data) ? data.data : []
    rooms.value = roomList.map(mapRoom)
  } catch (error) {
    roomsError.value = errorMessage(error, 'Не удалось загрузить открытые комнаты.')
    if (!silent) rooms.value = []
  } finally {
    roomsRequestActive = false
    roomsLoading.value = false
    roomsRefreshing.value = false
  }
}

async function fetchActiveRoom() {
  if (!isAuthenticated.value || !Number(authStore.user?.room_id)) {
    activeRoom.value = null
    return
  }

  activeRoomLoading.value = true
  activeRoomError.value = ''

  try {
    const { data } = await apiClient.get('/rooms/current', { params: { _t: Date.now() } })
    activeRoom.value = data?.data?.identifier ? mapRoom(data.data) : null
  } catch (error) {
    activeRoom.value = null
    activeRoomError.value = errorMessage(error, 'Не удалось проверить вашу текущую игру.')
  } finally {
    activeRoomLoading.value = false
  }
}

async function openRoom(identifier) {
  if (!identifier || joiningRoomId.value) return

  if (!isAuthenticated.value) {
    await router.push({ name: 'login', query: { redirect: route.fullPath } })
    return
  }

  joiningRoomId.value = identifier
  try {
    await router.push({ name: 'play', params: { identifier } })
  } finally {
    joiningRoomId.value = ''
  }
}

function submitJoin(identifier) {
  joinModalOpen.value = false
  openRoom(String(identifier || '').trim())
}

async function leaveActiveRoom() {
  if (!activeRoom.value?.identifier || activeRoomActionLoading.value) return

  activeRoomActionLoading.value = true
  activeRoomError.value = ''
  try {
    const { data } = await apiClient.post(`/rooms/${encodeURIComponent(activeRoom.value.identifier)}/leave`)
    if (data?.data?.id) {
      authStore.setUser(data.data)
    } else {
      authStore.patchUser({ room_id: null, table_seat: null })
    }
    activeRoom.value = null
  } catch (error) {
    activeRoomError.value = errorMessage(error, 'Не удалось покинуть комнату.')
  } finally {
    activeRoomActionLoading.value = false
  }
}

async function createRoom({ sessionId, visibility }) {
  if (creatingRoom.value) return

  creatingRoom.value = true
  createError.value = ''
  try {
    const identifier = String(sessionId || '').trim()
    await apiClient.post('/rooms', { identifier, type: visibility })
    createModalOpen.value = false
    await router.push({ name: 'play', params: { identifier } })
  } catch (error) {
    createError.value = errorMessage(error, 'Не удалось создать комнату.')
  } finally {
    creatingRoom.value = false
  }
}

function formatCreatedAt(date) {
  if (!date) return ''
  const parsed = new Date(date)
  if (Number.isNaN(parsed.getTime())) return ''
  return new Intl.DateTimeFormat('ru', { day: 'numeric', month: 'short' }).format(parsed)
}

function playerCountLabel(count) {
  const lastTwo = count % 100
  const last = count % 10
  const word = lastTwo >= 11 && lastTwo <= 14
    ? 'игроков'
    : last === 1
      ? 'игрок'
      : last >= 2 && last <= 4
        ? 'игрока'
        : 'игроков'

  return `${count} ${word}`
}

let refreshTimer
onMounted(() => {
  fetchRooms()
  fetchActiveRoom()
  refreshTimer = window.setInterval(() => fetchRooms({ silent: true }), 8000)
})

onBeforeUnmount(() => window.clearInterval(refreshTimer))
</script>

<template>
  <section class="games-search-page">
    <div class="games-search-shell">
      <section class="games-search-hero">
        <div class="games-search-hero-copy">
          <span class="games-search-eyebrow"><i class="ri-moon-clear-line" aria-hidden="true"></i> Полуночная Башня</span>
          <h1>Найди стол<br><span>Начни историю</span></h1>
          <p>Открытые комнаты, готовые к новой партии. Выбирай сценарий и присоединяйся к расследованию.</p>
          <div class="games-search-hero-actions">
            <button v-if="isAuthenticated" class="games-search-primary" type="button" @click="createModalOpen = true">
              <i class="ri-add-line" aria-hidden="true"></i> Создать комнату
            </button>
            <button v-else class="games-search-primary" type="button" @click="router.push('/login')">
              <i class="ri-login-circle-line" aria-hidden="true"></i> Войти и играть
            </button>
            <button class="games-search-secondary" type="button" @click="joinModalOpen = true">
              <i class="ri-key-2-line" aria-hidden="true"></i> Войти по коду
            </button>
          </div>
        </div>
        <div class="games-search-hero-art" aria-hidden="true">
          <img class="games-search-art-image" :src="gameSearchArt" alt="">
        </div>
      </section>

      <p v-if="tableAccessMessage" class="room-access-message" role="status">{{ tableAccessMessage }}</p>

      <section v-if="isAuthenticated && (activeRoomLoading || activeRoom || activeRoomError)" class="current-game-panel">
        <span class="current-game-icon"><i class="ri-door-open-line" aria-hidden="true"></i></span>
        <div class="current-game-copy">
          <span class="current-game-kicker">Ваша игра</span>
          <strong v-if="activeRoom">Комната {{ activeRoom.identifier }}</strong>
          <strong v-else-if="activeRoomLoading">Проверяем активную игру…</strong>
          <strong v-else>Не удалось проверить активную игру</strong>
          <small v-if="activeRoom">{{ activeRoom.script.name }} · {{ activeRoom.storyteller }}</small>
          <small v-else-if="activeRoomError">{{ activeRoomError }}</small>
        </div>
        <div v-if="activeRoom" class="current-game-actions">
          <button class="games-search-primary compact" type="button" @click="openRoom(activeRoom.identifier)">
            Вернуться к игре <i class="ri-arrow-right-line" aria-hidden="true"></i>
          </button>
          <button class="current-game-leave" type="button" :disabled="activeRoomActionLoading" @click="leaveActiveRoom">
            {{ activeRoomActionLoading ? 'Выходим…' : 'Покинуть' }}
          </button>
        </div>
      </section>

      <section class="room-browser" aria-labelledby="room-browser-title">
        <header class="room-browser-heading">
          <div>
            <span class="games-search-eyebrow">Открытые столы</span>
            <h2 id="room-browser-title">Поиск игры</h2>
            <p>Подберите комнату по названию, сценарию или рассказчику.</p>
          </div>
          <button class="room-refresh-button" type="button" :disabled="roomsRefreshing" @click="fetchRooms({ silent: true })">
            <i class="ri-refresh-line" :class="{ 'is-spinning': roomsRefreshing }" aria-hidden="true"></i>
            <span>Обновить</span>
          </button>
        </header>

        <label class="room-search-field">
          <i class="ri-search-line" aria-hidden="true"></i>
          <input v-model="query" type="search" placeholder="Название комнаты, сценарий или рассказчик" aria-label="Поиск комнат">
          <kbd>/</kbd>
        </label>

        <div class="room-browser-toolbar">
          <div class="room-filters" role="tablist" aria-label="Фильтр комнат">
            <button
              v-for="item in filters"
              :key="item.id"
              type="button"
              role="tab"
              :aria-selected="filter === item.id"
              :class="{ 'is-active': filter === item.id }"
              @click="filter = item.id"
            >{{ item.label }}</button>
          </div>
          <span class="room-results-count">{{ roomCountLabel }}</span>
        </div>

        <div v-if="roomsLoading" class="room-browser-state">
          <i class="ri-loader-4-line is-spinning" aria-hidden="true"></i>
          <span>Ищем открытые столы…</span>
        </div>
        <div v-else-if="roomsError" class="room-browser-state is-error" role="alert">
          <i class="ri-error-warning-line" aria-hidden="true"></i>
          <span>{{ roomsError }}</span>
          <button type="button" @click="fetchRooms()">Попробовать снова</button>
        </div>
        <div v-else-if="filteredRooms.length" class="room-card-grid">
          <article v-for="room in filteredRooms" :key="room.identifier" class="room-card">
            <div class="room-card-topline">
              <span class="room-status" :class="room.isRunning ? 'is-running' : 'is-waiting'">
                <span></span>{{ room.isRunning ? 'Игра идёт' : 'Набор игроков' }}
              </span>
              <span v-if="formatCreatedAt(room.createdAt)" class="room-created-at">{{ formatCreatedAt(room.createdAt) }}</span>
            </div>

            <div class="room-card-title-row">
              <div class="room-script-art" :class="{ 'has-image': room.script.image }">
                <img v-if="room.script.image" :src="room.script.image" :alt="''" loading="lazy">
                <i v-else class="ri-book-open-line" aria-hidden="true"></i>
              </div>
              <div class="room-card-title">
                <h3>{{ room.identifier }}</h3>
                <p>{{ room.script.name }}</p>
              </div>
            </div>

            <div class="room-card-storyteller">
              <img v-if="room.storytellerAvatar" :src="room.storytellerAvatar" alt="" loading="lazy">
              <span v-else class="storyteller-placeholder"><i class="ri-user-voice-line" aria-hidden="true"></i></span>
              <span><small>Рассказчик</small><strong>{{ room.storyteller }}</strong></span>
            </div>

            <div class="room-card-meta">
              <span><i class="ri-group-line" aria-hidden="true"></i>{{ room.seatCount ? `${room.players} / ${room.seatCount} игроков` : playerCountLabel(room.players) }}</span>
              <span v-if="room.spectators"><i class="ri-eye-line" aria-hidden="true"></i>{{ room.spectators }} зр.</span>
            </div>

            <button
              class="room-card-join"
              type="button"
              :disabled="joiningRoomId === room.identifier"
              @click="openRoom(room.identifier)"
            >
              {{ joiningRoomId === room.identifier ? 'Подключаем…' : 'Подключиться' }}
              <i class="ri-arrow-right-line" aria-hidden="true"></i>
            </button>
          </article>
        </div>
        <div v-else class="room-browser-state is-empty">
          <i class="ri-ghost-line" aria-hidden="true"></i>
          <strong>{{ query ? 'Ничего не нашлось' : 'Пока нет открытых комнат' }}</strong>
          <span>{{ query ? 'Измени запрос или фильтр и попробуй ещё раз.' : 'Создай комнату или вернись чуть позже — новые истории скоро появятся.' }}</span>
          <button v-if="query" type="button" @click="query = ''; filter = 'all'">Сбросить поиск</button>
          <button v-else-if="isAuthenticated" type="button" class="games-search-primary" @click="createModalOpen = true">Создать первую комнату</button>
        </div>
      </section>
    </div>

    <Transition name="modal" :duration="180" appear>
      <JoinSessionModal v-if="joinModalOpen" title="Подключиться по коду" @close="joinModalOpen = false" @submit="submitJoin" />
    </Transition>
    <Transition name="modal" :duration="180" appear>
      <CreateGameModal
        v-if="createModalOpen"
        :submitting="creatingRoom"
        :error-message="createError"
        @close="createModalOpen = false"
        @submit="createRoom"
      />
    </Transition>
  </section>
</template>

<style scoped lang="scss" src="@/assets/scss/pages/games-search.scss"></style>
