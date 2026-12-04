<script setup>
import { computed, defineAsyncComponent, ref, watch } from 'vue'
import { useAuthStore } from '@/stores/auth'
import NotFoundView from '@/views/NotFoundView.vue'
import { useRoute, useRouter } from 'vue-router'
import apiClient from '@/lib/api'
import ChangeNameModal from '@/components/ChangeNameModal.vue'
import ChangeEmailModal from '@/components/ChangeEmailModal.vue'
import ChangePasswordModal from '@/components/ChangePasswordModal.vue'
import defaultAvatarImage from '@/assets/image/avatar.png'
import lightDefaultAvatarImage from '@/assets/image/avatar-white.png'
import { useThemeStore } from '@/stores/theme'

const ProfileGameCharts = defineAsyncComponent(() => import('@/components/ProfileGameCharts.vue'))
const ProfileAvatarEditor = defineAsyncComponent(() => import('@/components/ProfileAvatarEditor.vue'))
const ProfileRanking = defineAsyncComponent(() => import('@/components/ProfileRanking.vue'))
const avatarDraft = ref(null)
const collection = ref('created')
const library = ref({ favorites: [], activity: [] })
const authStore = useAuthStore()
const themeStore = useThemeStore()
const route = useRoute()
const router = useRouter()
const personal = computed(() => route.name === 'account')
const playerId = computed(() => personal.value ? authStore.user?.id : route.params.id)
const record = ref(null)
const loading = ref(false)
const loadError = ref('')
const missing = ref(false)
const retry = ref(0)
const tab = ref('profile')
const tabs = [
  { id: 'profile', title: 'Публичный профиль', icon: 'ri-user-line' },
  { id: 'scripts', title: 'Сценарии', icon: 'ri-book-open-line' },
  { id: 'activity', title: 'История активности', icon: 'ri-history-line' },
  { id: 'stats', title: 'Статистика', icon: 'ri-bar-chart-line' },
  { id: 'privacy', title: 'Приватность', icon: 'ri-eye-line' },
  { id: 'security', title: 'Безопасность', icon: 'ri-lock-line' },
]
const privacyOptions = [
  ['online', 'Статус онлайн'],
  ['last_seen_at', 'Время последнего посещения'],
  ['game', 'Текущая игра'],
  ['created_at', 'Дата регистрации'],
  ['scripts', 'Список созданных сценариев'],
  ['games', 'Последние игры, статистика партий и частые роли'],
  ['stats', 'Статистика сценариев'],
]
const visibleTabs = computed(() => tabs.filter(item => {
  if (personal.value || item.id === 'profile') return true
  if (item.id === 'scripts') return Boolean(record.value?.scripts)
  if (item.id === 'stats') return Boolean(record.value?.games || record.value?.stats)
  return false
}))
const savingPrivacy = ref(false)
const privacyMessage = ref('')
async function changePrivacy(key, event) {
  const profile = record.value
  const settings = { ...profile.privacy, [key]: event.target.checked }
  savingPrivacy.value = true
  privacyMessage.value = ''
  try {
    const { data } = await apiClient.put('/me/profile/privacy', settings)
    profile.privacy = data.data
    privacyMessage.value = 'Настройки сохранены.'
  } catch {
    event.target.checked = profile.privacy[key]
    privacyMessage.value = 'Не удалось сохранить настройку.'
  } finally {
    savingPrivacy.value = false
  }
}

const activityIcons = {
  'Опубликован сценарий': 'ri-book-open-line',
  'Добавлен в избранное': 'ri-bookmark-line',
  'Поставлен лайк': 'ri-heart-line',
  'Проведена партия': 'ri-mic-line',
}
const pageSize = 12
const scriptPage = ref(1)
const scripts = computed(() => collection.value === 'created' ? record.value?.scripts ?? [] : library.value.favorites)
const pageCount = computed(() => Math.ceil(scripts.value.length / pageSize))
const pageScripts = computed(() => {
  const offset = (scriptPage.value - 1) * pageSize
  return scripts.value.slice(offset, offset + pageSize)
})
watch([collection, playerId], () => { scriptPage.value = 1 })

const metrics = [
  { key: 'scripts', label: 'Опубликовано сценариев', icon: 'ri-book-open-line' },
  { key: 'likes', label: 'Получено лайков', icon: 'ri-heart-line' },
  { key: 'favorites', label: 'Добавлений в избранное', icon: 'ri-bookmark-line' },
  { key: 'comments', label: 'Комментариев к сценариям', icon: 'ri-chat-3-line' },
]

watch([playerId, retry, personal], async ([id], _, onCleanup) => {
  const controller = new AbortController()
  onCleanup(() => controller.abort())
  record.value = null
  avatarDraft.value = null
  collection.value = 'created'
  library.value = { favorites: [], activity: [] }
  tab.value = 'profile'
  missing.value = false
  loadError.value = ''
  loading.value = Boolean(id)
  if (!id) return

  try {
    const config = { signal: controller.signal }
    const [profile, personalData] = await Promise.all([
      apiClient.get(personal.value ? '/me/profile' : `/players/${id}`, config),
      personal.value ? apiClient.get('/me/profile-library', config) : null,
    ])
    if (controller.signal.aborted) return
    record.value = profile.data.data
    if (personalData) library.value = personalData.data.data
  } catch (error) {
    if (controller.signal.aborted) return
    missing.value = error.response?.status === 404
    loadError.value = 'Не удалось загрузить профиль.'
  } finally {
    if (!controller.signal.aborted) loading.value = false
  }
}, { immediate: true })

watch(() => tab.value === 'profile' && record.value?.id, (id, _, onCleanup) => {
  if (!id) return
  const controller = new AbortController()
  let pending = false
  async function refresh() {
    if (pending || document.hidden) return
    pending = true
    try {
      const { data } = await apiClient.get(personal.value ? '/me/profile/presence' : `/players/${id}/presence`, { signal: controller.signal })
      if (!controller.signal.aborted && record.value?.id === id) record.value.presence = data.data
    } catch {
      // Keep the last known presence until the next successful refresh.
    } finally {
      pending = false
    }
  }
  refresh()
  const timer = window.setInterval(refresh, 30000)
  document.addEventListener('visibilitychange', refresh)
  onCleanup(() => {
    controller.abort()
    window.clearInterval(timer)
    document.removeEventListener('visibilitychange', refresh)
  })
})

const player = computed(() => personal.value ? authStore.user : record.value)
const profileStatus = ref('')
const nameStatus = ref('')
const emailStatus = ref('')
const passwordStatus = ref('')
const loggingOut = ref(false)

const nameModalOpen = ref(false)
const emailModalOpen = ref(false)
const passwordModalOpen = ref(false)

const profileName = computed(() => {
  const name = player.value?.name?.trim()
  return name && name.length ? name : 'Без имени'
})

const profileEmail = computed(() => {
  const email = authStore.user?.email?.trim()
  return email && email.length ? email : '—'
})

const profileAvatar = computed(() => {
  if (player.value?.avatar) return player.value.avatar
  return themeStore.activeTheme.mode === 'light' ? lightDefaultAvatarImage : defaultAvatarImage
})
const isAvatarUpdating = computed(() => authStore.updatingAvatar)
const isNameUpdating = computed(() => authStore.updatingName)
const isEmailUpdating = computed(() => authStore.updatingEmail)
const isPasswordUpdating = computed(() => authStore.updatingPassword)

function formatLastSeen(value) {
  const date = new Date(value)
  const today = new Date()
  const yesterday = new Date()
  yesterday.setDate(today.getDate() - 1)
  let day = date.toLocaleDateString('ru-RU', { day: 'numeric', month: 'long', year: 'numeric' })
  if (date.toDateString() === today.toDateString()) day = 'сегодня'
  if (date.toDateString() === yesterday.toDateString()) day = 'вчера'
  return day + ' в ' + date.toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' })
}

function formatRegistrationDate(value) {
  if (!value) return '—'

  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return '—'

  return date.toLocaleDateString('ru-RU', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  })
}

function clearStatuses() {
  profileStatus.value = ''
  nameStatus.value = ''
  emailStatus.value = ''
  passwordStatus.value = ''
}

async function logout() {
  if (loggingOut.value) return
  loggingOut.value = true
  try {
    await authStore.logout()
    await router.replace('/')
  } finally {
    loggingOut.value = false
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

function avatarSaved(message) {
  avatarDraft.value = null
  profileStatus.value = message
}

function openNameModal() {
  clearStatuses()
  nameModalOpen.value = true
}

function closeNameModal() {
  nameModalOpen.value = false
}

async function handleNameChange(nextName) {
  try {
    const message = await authStore.updateName(nextName)
    nameModalOpen.value = false
    nameStatus.value = message
  } catch (error) {
    nameStatus.value = extractErrorMessage(error, 'Не удалось обновить ник.')
  }
}

function openEmailModal() {
  clearStatuses()
  emailModalOpen.value = true
}

function closeEmailModal() {
  emailModalOpen.value = false
}

async function handleEmailChange(nextEmail) {
  try {
    const message = await authStore.updateEmail(nextEmail)
    emailModalOpen.value = false
    emailStatus.value = message
  } catch (error) {
    emailStatus.value = extractErrorMessage(error, 'Не удалось обновить email.')
  }
}

function openPasswordModal() {
  clearStatuses()
  passwordModalOpen.value = true
}

function closePasswordModal() {
  passwordModalOpen.value = false
}

async function handlePasswordChange(payload) {
  try {
    const message = await authStore.updatePassword({
      current_password: payload.currentPassword,
      password: payload.newPassword,
      password_confirmation: payload.newPassword,
    })
    passwordModalOpen.value = false
    passwordStatus.value = message
  } catch (error) {
    passwordStatus.value = extractErrorMessage(error, 'Не удалось изменить пароль.')
  }
}

</script>

<template>
  <NotFoundView v-if="missing || (personal && !authStore.isAuthenticated)" />
  <main v-else class="account-page" :class="{ 'account-profile-tab': personal && tab === 'profile' }">
    <div v-if="loading" class="account-state" role="status">Загружаем профиль…</div>
    <div v-else-if="loadError" class="account-state" role="alert">
      {{ loadError }}
      <button @click="retry++">Повторить</button>
    </div>
    <template v-else-if="record">
      <aside class="account-sidebar">
        <h2>{{ personal ? 'Мой аккаунт' : 'Профиль игрока' }}</h2>
        <nav aria-label="Разделы профиля">
          <button v-for="item in visibleTabs" :key="item.id"
            :aria-current="tab === item.id ? 'page' : undefined" @click="tab = item.id">
            <i :class="item.icon" aria-hidden="true"></i>{{ item.title }}
          </button>
        </nav>
      </aside>

      <Transition name="account-pane" mode="out-in">
        <section :key="tab" class="account-panel">
          <template v-if="tab === 'profile'">
            <div class="profile-cover"></div>
            <div class="profile-content">
              <div class="profile-identity">
                <img class="portrait" :src="profileAvatar" :alt="profileName" />
                <div class="identity-copy">
                  <div class="profile-heading">
                    <h1>{{ profileName }}</h1>
                    <span v-if="typeof record.presence.online === 'boolean'" class="presence" :class="{ online: record.presence.online }">
                      {{ record.presence.online ? 'Онлайн' : 'Оффлайн' }}
                    </span>
                  </div>
                  <p v-if="!record.presence.online && record.presence.last_seen_at">
                    Последний онлайн <time :datetime="record.presence.last_seen_at">{{ formatLastSeen(record.presence.last_seen_at) }}</time>
                  </p>
                  <p v-if="record.created_at">В сообществе с {{ formatRegistrationDate(record.created_at) }}</p>
                </div>
              </div>
              <div v-if="record.presence.game" class="current-game">
                <i class="ri-gamepad-line" aria-hidden="true"></i>
                <div>
                  <small>Сейчас за столом</small>
                  <strong>{{ record.presence.game.name }}</strong>
                  <span v-if="record.presence.game.script">{{ record.presence.game.script }}</span>
                </div>
                <RouterLink v-if="record.presence.game.identifier" class="table-link"
                  :to="authStore.isAuthenticated
                    ? { name: 'play', params: { identifier: record.presence.game.identifier } }
                    : { name: 'login', query: { redirect: '/play/' + encodeURIComponent(record.presence.game.identifier) } }">
                  Перейти за стол <i class="ri-arrow-right-line" aria-hidden="true"></i>
                </RouterLink>
              </div>
              <div v-if="personal" class="actions">
                <button :disabled="isAvatarUpdating" @click="avatarDraft = profileAvatar">
                  <i class="ri-crop-line"></i>Редактировать аватар
                </button>
                <button @click="openNameModal">Изменить ник</button>
                <RouterLink :to="{ name: 'player-profile', params: { id: playerId } }">Открыть публичный профиль ↗</RouterLink>
                <button class="logout-action" type="button" :disabled="loggingOut" @click="logout">
                  <i class="ri-logout-box-r-line" aria-hidden="true"></i>
                  {{ loggingOut ? 'Выходим…' : 'Выйти из аккаунта' }}
                </button>
              </div>
              <p v-if="personal && (profileStatus || nameStatus)" role="status">{{ profileStatus || nameStatus }}</p>
              <template v-if="record.games">
                <h2>Последние игры</h2>
                <ol v-if="record.games.recent.length" class="recent-games">
                  <li v-for="game in record.games.recent" :key="game.id">
                    <div class="game-summary">
                      <div>
                        <time :datetime="game.finished_at">{{ formatRegistrationDate(game.finished_at) }}</time>
                        <h3>{{ game.script || 'Сценарий не указан' }}</h3>
                      </div>
                      <span class="game-outcome" :class="game.winner">
                        {{ game.winner === 'good' ? 'Победа добра' : game.winner === 'evil' ? 'Победа зла' : 'Исход неизвестен' }}
                      </span>
                    </div>
                    <p v-if="game.hosts.length">{{ game.hosts.length === 1 ? 'Рассказчик' : 'Рассказчики' }} · {{ game.hosts.join(', ') }}</p>
                    <details v-if="game.players.length">
                      <summary>
                        <i class="ri-group-line" aria-hidden="true"></i>
                        Игроки <small>{{ game.players.length }}</small>
                        <i class="ri-arrow-down-s-line roster-arrow" aria-hidden="true"></i>
                      </summary>
                      <div class="game-roster">
                        <RouterLink v-for="player in game.players" :key="player.id"
                          :to="{ name: 'player-profile', params: { id: player.id } }">
                          {{ player.name }}
                        </RouterLink>
                      </div>
                    </details>
                  </li>
                </ol>
                <p v-else>Пока нет завершённых игр.</p>
              </template>
            </div>
          </template>
          <div v-else-if="tab === 'scripts'" class="panel-body">
            <h1>Сценарии</h1>
            <div v-if="personal" class="actions collection-tabs">
              <button :aria-pressed="collection === 'created'" @click="collection = 'created'">Созданные · {{ record.scripts.length }}</button>
              <button :aria-pressed="collection === 'favorites'" @click="collection = 'favorites'">Избранные · {{ library.favorites.length }}</button>
            </div>
            <ul class="script-list script-gallery">
              <li v-for="script in pageScripts" :key="script.id">
                <RouterLink :to="{ name: 'scenario-detail', params: { id: script.id } }">
                  <img :src="script.cover_image || '/images/scripts/default-header.png'" alt="" loading="lazy" />
                  <strong>{{ script.name }}</strong><i class="ri-arrow-right-s-line"></i>
                </RouterLink>
              </li>
            </ul>
            <nav v-if="pageCount > 1" class="gallery-pages" aria-label="Страницы сценариев">
              <button :disabled="scriptPage === 1" aria-label="Предыдущая страница" @click="scriptPage--"><i class="ri-arrow-left-s-line"></i></button>
              <span aria-live="polite">{{ scriptPage }} из {{ pageCount }}</span>
              <button :disabled="scriptPage === pageCount" aria-label="Следующая страница" @click="scriptPage++"><i class="ri-arrow-right-s-line"></i></button>
            </nav>
            <p v-if="!scripts.length">Здесь пока нет сценариев.</p>
          </div>
          <div v-else-if="tab === 'activity' && personal" class="panel-body">
            <h1>История активности</h1>
            <ol v-if="library.activity.length" class="activity-list">
              <li v-for="(event, index) in library.activity" :key="index">
                <i class="event-icon" :class="activityIcons[event.action] || 'ri-flag-line'" aria-hidden="true"></i>
                <time>{{ formatRegistrationDate(event.date) }}</time>
                <strong>{{ event.action }}</strong>
                <RouterLink v-if="event.script_id" :to="{ name: 'scenario-detail', params: { id: event.script_id } }">{{ event.name }}</RouterLink>
                <span v-else>{{ event.name }}</span>
              </li>
            </ol>
            <p v-else>Здесь появятся ваши партии и действия со сценариями.</p>
          </div>
          <div v-else-if="tab === 'stats'" class="panel-body">
            <h1>Статистика</h1>
            <ProfileGameCharts v-if="record.games" :games="record.games" />
            <div v-if="record.games" class="rankings">
              <ProfileRanking title="Частые сценарии" :rows="record.games.packs" :played="record.games.played" />
              <ProfileRanking title="Частые роли" tokens :rows="record.games.roles" :played="record.games.played" />
            </div>
            <h2 v-if="record.stats">Сценарии и отклик игроков</h2>
            <dl v-if="record.stats" class="metric-grid community-metrics">
              <div v-for="metric in metrics" :key="metric.key">
                <dt><i :class="metric.icon"></i>{{ metric.label }}</dt>
                <dd>{{ record.stats[metric.key] }}</dd>
              </div>
            </dl>
          </div>
          <div v-else-if="personal && tab === 'privacy'" class="panel-body">
            <h1>Приватность</h1>
            <p>Выберите, что увидят посетители вашего публичного профиля.</p>
            <label v-for="[key, label] in privacyOptions" :key="key" class="setting-row privacy-row">
              {{ label }}
              <input type="checkbox" role="switch" :checked="record.privacy[key]" :disabled="savingPrivacy"
                @change="changePrivacy(key, $event)" />
            </label>
            <p role="status">{{ privacyMessage }}</p>
          </div>
          <div v-else-if="personal" class="panel-body">
            <h1>Безопасность</h1>
            <div class="setting-row">
              <div><h2>Электронная почта</h2><p>{{ profileEmail }}</p></div>
              <button @click="openEmailModal">Изменить</button>
            </div>
            <div class="setting-row">
              <h2>Пароль</h2>
              <button @click="openPasswordModal">Сменить пароль</button>
            </div>
            <p v-if="emailStatus || passwordStatus" role="status">{{ emailStatus || passwordStatus }}</p>
          </div>
        </section>
      </Transition>
    </template>

    <ProfileAvatarEditor v-if="personal && avatarDraft" :initial-image="avatarDraft" @close="avatarDraft = null" @saved="avatarSaved" />
    <Transition name="modal" :duration="180" appear>
      <ChangeNameModal
        v-if="nameModalOpen"
        :current-name="profileName"
        :submitting="isNameUpdating"
        @close="closeNameModal"
        @submit="handleNameChange"
      />
    </Transition>

    <Transition name="modal" :duration="180" appear>
      <ChangeEmailModal
        v-if="emailModalOpen"
        :current-email="profileEmail"
        :submitting="isEmailUpdating"
        @close="closeEmailModal"
        @submit="handleEmailChange"
      />
    </Transition>

    <Transition name="modal" :duration="180" appear>
      <ChangePasswordModal
        v-if="passwordModalOpen"
        :submitting="isPasswordUpdating"
        @close="closePasswordModal"
        @submit="handlePasswordChange"
      />
    </Transition>
  </main>
</template>

<style scoped lang="scss" src="@/assets/scss/pages/account.scss"></style>
