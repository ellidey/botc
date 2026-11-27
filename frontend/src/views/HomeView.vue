<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import apiClient from '@/lib/api'
import JoinSessionModal from '@/components/JoinSessionModal.vue'
import CreateGameModal from '@/components/CreateGameModal.vue'
import { useAuthStore } from '@/stores/auth'
import impRoleImage from '@/assets/image/Trouble Brewing/imp.webp'
import oracleRoleImage from '@/assets/image/Trouble Brewing/fortuneteller.webp'
import artistRoleImage from '@/assets/image/Trouble Brewing/washerwoman.webp'
import landingRoleCards from '@/assets/image/landing/role-cards.png'
import landingBloodMoon from '@/assets/image/landing/blood-moon.png'
import landingJesterMask from '@/assets/image/landing/jester-mask.png'
import landingClocktower from '@/assets/image/landing/clocktower.png'
import landingCardSpread from '@/assets/image/landing/img-1.png'
import landingRedMoon from '@/assets/image/landing/img-2.png'
import landingJesterScene from '@/assets/image/landing/img-3.png'
import landingVillageTower from '@/assets/image/landing/img-4.png'
import darkTokenShellImage from '@/assets/image/token.png'
import lightTokenShellImage from '@/assets/image/token-white.png'
import { useThemeStore } from '@/stores/theme'
import washerwomanToken from '@/assets/image/Trouble Brewing/washerwoman.webp'
import impToken from '@/assets/image/Trouble Brewing/imp.webp'
import poisonerToken from '@/assets/image/Trouble Brewing/poisoner.webp'

const router = useRouter()
const authStore = useAuthStore()
const themeStore = useThemeStore()
const tokenShellImage = computed(() => (
  themeStore.activeTheme.mode === 'light' ? lightTokenShellImage : darkTokenShellImage
))
const roleShowcase = [
  { name: 'Гадалка', team: 'townsfolk', image: oracleRoleImage, text: 'Каждую ночь ищет демона.' },
  { name: 'Прачка', team: 'townsfolk', image: artistRoleImage, text: 'Начинает игру с важной зацепкой.' },
  { name: 'Демон', team: 'demon', image: impRoleImage, text: 'Ночью выбирает, кто не увидит рассвет.' },
]
const teamShowcase = [
  { title: 'Горожане', en: 'Townsfolk', icon: 'ri-group-line', color: 'townsfolk', image: oracleRoleImage, copy: 'Ищут улики, делятся знаниями и защищают деревню.' },
  { title: 'Изгои', en: 'Outsiders', icon: 'ri-moon-line', color: 'outsider', image: artistRoleImage, copy: 'Необычные способности меняют ход расследования.' },
  { title: 'Приспешники', en: 'Minions', icon: 'ri-bug-line', color: 'minions', image: impRoleImage, copy: 'Путают следы и помогают демону скрыться.' },
  { title: 'Демоны', en: 'Demons', icon: 'ri-skull-line', color: 'demons', image: impRoleImage, copy: 'Ночью выбирают жертву. Днём убеждают всех в своей невиновности.' },
]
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
const revealObserverRef = ref(null)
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

  const revealObserver = new IntersectionObserver((entries, observer) => {
    entries.forEach((entry) => {
      if (!entry.isIntersecting) return
      entry.target.classList.add('is-visible')
      observer.unobserve(entry.target)
    })
  }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' })
  document.querySelectorAll('.reveal-section').forEach((section) => revealObserver.observe(section))
  revealObserverRef.value = revealObserver
})

onBeforeUnmount(() => {
  stopRoomAutoRefresh()
  revealObserverRef.value?.disconnect()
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
    <div class="games-stack">
      <div class="games-card landing-hero">
        <div class="landing-hero-main">
        <div class="landing-copy">
        <header class="games-head">
          <span class="games-eyebrow">Кровь на часовой башне</span>
          <h1>Хорошая история<br>начинается за столом.</h1>
          <p>Найдите свою компанию, выберите сценарий и начните игру.</p>
        </header>

        <div id="landing-actions" class="games-actions">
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
        </div>
        <div class="landing-art" aria-hidden="true">
          <img class="landing-art-photo" :src="landingVillageTower" alt="">
          <div class="landing-art-photo-shade"></div>
          <div class="landing-art-orbit orbit-one"></div><div class="landing-art-orbit orbit-two"></div>
          <div class="landing-float-token token-blue" aria-hidden="true"><img class="token-shell" :src="tokenShellImage" alt=""><img class="token-face" :src="washerwomanToken" alt=""></div>
          <div class="landing-float-token token-red" aria-hidden="true"><img class="token-shell" :src="tokenShellImage" alt=""><img class="token-face" :src="impToken" alt=""></div>
          <div class="landing-float-token token-gold" aria-hidden="true"><img class="token-shell" :src="tokenShellImage" alt=""><img class="token-face" :src="poisonerToken" alt=""></div>
          <div class="landing-art-label"><i class="ri-moon-line"></i><span>Деревня засыпает</span></div>
        </div>
        </div>

        <div class="landing-highlights" aria-label="Возможности игры">
          <article class="landing-highlight"><span class="landing-highlight-icon"><i class="ri-team-line" aria-hidden="true"></i></span><div><h2>Соберите компанию</h2><p>Создайте комнату или присоединитесь к друзьям по коду.</p></div></article>
          <article class="landing-highlight"><span class="landing-highlight-icon"><i class="ri-user-search-line" aria-hidden="true"></i></span><div><h2>Ведите свою историю</h2><p>Раздавайте роли, ведите гримуар и делитесь ночной информацией.</p></div></article>
          <article class="landing-highlight"><span class="landing-highlight-icon"><i class="ri-chat-voice-line" aria-hidden="true"></i></span><div><h2>Играйте вместе</h2><p>Общайтесь голосом и в чате прямо за игровым столом.</p></div></article>
          <article class="landing-highlight"><span class="landing-highlight-icon"><i class="ri-book-open-line" aria-hidden="true"></i></span><div><h2>Изучайте сценарии</h2><p>Открывайте новые роли, команды и неожиданные повороты.</p></div></article>
        </div>

        <section class="landing-how" aria-labelledby="landing-how-title">
          <div class="landing-how-heading"><span class="games-eyebrow">Один мир — две стороны игры</span><h2 id="landing-how-title">День для истины.<br>Ночь для тайн.</h2><p>За столом каждый разговор меняет ход расследования. С наступлением ночи роли просыпаются, а рассказчик ведёт игру дальше.</p></div>
          <div class="landing-how-points"><article><i class="ri-sun-line"></i><div><strong>Днём</strong><p>Обсуждайте улики, спорьте и решайте, кому доверять.</p></div></article><article><i class="ri-moon-clear-line"></i><div><strong>Ночью</strong><p>Тайные способности вступают в игру. Рассказчик управляет ходом партии.</p></div></article></div>
        </section>

      </div>

      <section class="landing-roles reveal-section">
        <div class="landing-section-heading"><span>Каждая партия — новая история</span><h2>Кому ты поверишь?</h2><p>У каждого своя правда. У каждого своя роль.</p></div>
        <div class="landing-role-grid">
          <article v-for="(role, index) in roleShowcase" :key="role.name" class="landing-role-card" :class="`is-${role.team}`" :style="{ '--role-index': index }">
            <span class="landing-role-glow"></span><img :src="role.image" :alt="role.name" loading="lazy"><span class="landing-role-team">{{ role.team === 'demon' ? 'Демон' : 'Горожанин' }}</span><h3>{{ role.name }}</h3><p>{{ role.text }}</p>
          </article>
        </div>
      </section>

      <section class="landing-story reveal-section">
        <div class="landing-story-art" :style="{ '--story-image': `url(${landingJesterScene})` }"><span>Не всё так просто</span></div>
        <div class="landing-story-copy"><span class="landing-section-kicker">Обсуждай. Сомневайся. Проверяй.</span><h2>У каждого есть своя версия правды.</h2><p>Голосовой чат и обсуждение за столом помогают собрать улики воедино. Но кому можно доверять, если даже тишина может быть частью плана?</p><button type="button" class="landing-text-link" @click="isAuthenticated ? openCreateModal() : goToLogin()">Сесть за стол <i class="ri-arrow-right-line"></i></button></div>
      </section>

      <section class="landing-how-it-works reveal-section">
        <header><span class="landing-section-kicker">Три шага до первой партии</span><h2>Как это работает?</h2><p>Всё нужное для игры — в одном месте.</p></header>
        <div class="landing-steps">
          <article><span class="step-index">01</span><i class="ri-user-add-line"></i><h3>Собери компанию</h3><p>Создай комнату и пригласи друзей или присоединись по коду.</p></article>
          <article><span class="step-index">02</span><i class="ri-shield-user-line"></i><h3>Выбери сценарий</h3><p>Расставь места, раздай роли и приготовься к первой ночи.</p></article>
          <article><span class="step-index">03</span><i class="ri-sparkling-2-line"></i><h3>Играй свою роль</h3><p>Общайся, ищи улики и помоги деревне пережить рассвет.</p></article>
        </div>
      </section>

      <section id="roles" class="landing-teams reveal-section">
        <header><span class="landing-section-kicker">Ни одна партия не похожа на другую</span><h2>Роли и сценарии</h2><p>У каждой стороны свои цели. Кому достанется твоя верность?</p></header>
        <div class="landing-team-grid">
          <article v-for="(team, index) in teamShowcase" :key="team.color" class="landing-team-card" :class="`team-${team.color}`" :style="{ '--team-art': `url(${[landingCardSpread, landingJesterScene, landingRoleCards, landingRedMoon][index]})` }">
            <img :src="team.image" :alt="team.title" loading="lazy"><div class="team-card-shade"></div><div class="team-card-content"><i :class="team.icon"></i><h3>{{ team.title }}</h3><span>{{ team.en }}</span><p>{{ team.copy }}</p></div>
          </article>
        </div>
        <p class="landing-teams-note">«Trouble Brewing», «Bad Moon Rising» и другие истории ждут за столом.</p>
      </section>

      <section class="landing-tools reveal-section">
        <div class="landing-tools-copy"><span class="landing-section-kicker">Для рассказчиков</span><h2>Вся партия — перед глазами.</h2><p>Следи за ролями и ходом ночи, сохраняй важные заметки и управляй темпом игры. Всё нужное рассказчику собрано рядом с игровым столом.</p><button type="button" class="landing-text-link" @click="isAuthenticated ? openCreateModal() : goToLogin()">Попробовать инструменты <i class="ri-arrow-right-line"></i></button></div>
        <div class="landing-tools-art"><img :src="landingCardSpread" alt="Карты ролей на столе" loading="lazy"><span>Гримуар рассказчика</span></div>
        <div class="landing-tool-grid"><article><i class="ri-book-2-line"></i><div><h3>Гримуар</h3><p>Роли и состояние партии на одном столе.</p></div></article><article><i class="ri-timer-line"></i><div><h3>Таймеры</h3><p>Темп дня и голосования под контролем.</p></div></article><article><i class="ri-sticky-note-line"></i><div><h3>Заметки</h3><p>Записывай важные детали расследования.</p></div></article><article><i class="ri-moon-clear-line"></i><div><h3>Ночная фаза</h3><p>Порядок пробуждения и обмен информацией.</p></div></article></div>
      </section>

      <section class="landing-faq reveal-section"><header><span class="landing-section-kicker">Есть вопросы?</span><h2>Начать проще, чем кажется</h2></header><div class="landing-faq-list"><details><summary>Нужно ли знать правила, чтобы начать?</summary><p>Нет. Выберите сценарий, а рассказчик поможет разобраться с ролями по ходу партии.</p></details><details><summary>Можно ли играть своей компанией?</summary><p>Да. Создайте комнату и поделитесь её кодом с друзьями.</p></details><details><summary>Кто такой рассказчик?</summary><p>Рассказчик ведёт игру, управляет гримуаром и помогает истории двигаться дальше.</p></details><details><summary>Сколько длится партия?</summary><p>Зависит от сценария и компании. Каждый раунд чередует обсуждение днём и тайные действия ночью.</p></details></div></section>

      <section class="landing-bottom reveal-section"><span class="landing-section-kicker">Когда деревня проснётся</span><h2>Твой ход начинается здесь.</h2><div class="games-actions"><button v-if="isAuthenticated" type="button" class="games-action is-primary" @click="openCreateModal"><i class="ri-add-line"></i><span>Создать игру</span></button><button v-else type="button" class="games-action is-primary" @click="goToLogin"><i class="ri-login-circle-line"></i><span>Войти и начать</span></button><button v-if="isAuthenticated" type="button" class="games-action" @click="openJoinModal"><i class="ri-login-box-line"></i><span>Есть код комнаты?</span></button></div></section>
    </div>

    <Transition name="modal" :duration="180" appear>
      <CreateGameModal
        v-if="createModalOpen"
        :submitting="creatingGame"
        :error-message="createGameError"
        @close="closeCreateModal"
        @submit="handleCreateGame"
      />
    </Transition>

    <Transition name="modal" :duration="180" appear>
      <JoinSessionModal
        v-if="joinModalOpen"
        @close="closeJoinModal"
        @submit="handleJoinBySession"
      />
    </Transition>

    <div v-if="creatingGame" class="create-room-overlay" role="status" aria-live="polite" aria-busy="true">
      <div class="create-room-overlay-card">
        <i class="ri-loader-4-line create-room-overlay-icon" aria-hidden="true"></i>
        <p>Создаем комнату и подключаем...</p>
      </div>
    </div>
  </section>
</template>

<style scoped lang="scss" src="@/assets/scss/pages/home.scss"></style>
