<script setup>
import { computed, onMounted, ref } from 'vue'
import { useAuthStore } from '@/stores/auth'
import NotFoundView from '@/views/NotFoundView.vue'
import Token from '@/components/Token.vue'
import ChangeNameModal from '@/components/ChangeNameModal.vue'
import ChangeEmailModal from '@/components/ChangeEmailModal.vue'
import ChangePasswordModal from '@/components/ChangePasswordModal.vue'
import investigatorImage from '@/assets/image/Trouble Brewing/investigator.webp'
import monkImage from '@/assets/image/Trouble Brewing/monk.webp'
import impImage from '@/assets/image/Trouble Brewing/imp.webp'
import defaultAvatarImage from '@/assets/image/avatar.png'
import lightDefaultAvatarImage from '@/assets/image/avatar-white.png'
import { useThemeStore } from '@/stores/theme'

const authStore = useAuthStore()
const themeStore = useThemeStore()
const isBlockedByAuth = computed(() => !authStore.isAuthenticated)

const avatarFileName = ref('')
const profileStatus = ref('')
const nameStatus = ref('')
const emailStatus = ref('')
const passwordStatus = ref('')

const nameModalOpen = ref(false)
const emailModalOpen = ref(false)
const passwordModalOpen = ref(false)

const profileName = computed(() => {
  const name = authStore.user?.name?.trim()
  return name && name.length ? name : 'Без имени'
})

const profileEmail = computed(() => {
  const email = authStore.user?.email?.trim()
  return email && email.length ? email : '—'
})

const profileAvatar = computed(() => {
  if (authStore.user?.avatar) return authStore.user.avatar
  return themeStore.activeTheme.mode === 'light' ? lightDefaultAvatarImage : defaultAvatarImage
})
const isAvatarUpdating = computed(() => authStore.updatingAvatar)
const isNameUpdating = computed(() => authStore.updatingName)
const isEmailUpdating = computed(() => authStore.updatingEmail)
const isPasswordUpdating = computed(() => authStore.updatingPassword)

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

function toNumber(value, fallback = 0) {
  const parsed = Number(value)
  return Number.isFinite(parsed) ? parsed : fallback
}

const accountStats = computed(() => ({
  registrationDate: formatRegistrationDate(authStore.user?.created_at),
  playedGames: toNumber(authStore.user?.played_games, 0),
  winRate: toNumber(authStore.user?.win_rate, 0),
  hostedGames: toNumber(authStore.user?.hosted_games, 0),
  topScenario: authStore.user?.top_scenario || '—',
}))

const frequentRoles = [
  {
    id: 'investigator',
    name: 'Следователь',
    team: 'townsfolk',
    image: investigatorImage,
    ability: 'В первую ночь вы узнаете двух игроков, один из которых является Приспешником.',
  },
  {
    id: 'monk',
    name: 'Монах',
    team: 'townsfolk',
    image: monkImage,
    ability: 'Каждую ночь выбирайте игрока: он защищен от Демона этой ночью.',
  },
  {
    id: 'imp',
    name: 'Имп',
    team: 'demon',
    image: impImage,
    ability: 'Каждую ночь выбирайте игрока: он умирает.',
  },
]

function clearStatuses() {
  profileStatus.value = ''
  nameStatus.value = ''
  emailStatus.value = ''
  passwordStatus.value = ''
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

async function handleAvatarChange(event) {
  clearStatuses()

  const input = event.target
  const file = input?.files?.[0]
  if (!file) {
    return
  }

  avatarFileName.value = file.name

  try {
    const message = await authStore.updateAvatar(file)
    profileStatus.value = message
  } catch (error) {
    profileStatus.value = extractErrorMessage(error, 'Не удалось обновить аватар.')
  } finally {
    if (input) {
      input.value = ''
    }
  }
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

onMounted(async () => {
  if (!authStore.isAuthenticated) return

  await authStore.syncSession()
})
</script>

<template>
  <NotFoundView v-if="isBlockedByAuth" />

  <section v-else class="account-page">
    <div class="account-layout">
      <article class="account-panel profile-card">
        <div class="profile-main">
          <div class="avatar-box" aria-hidden="true">
            <img :src="profileAvatar" alt="" />
          </div>

          <div class="profile-info">
            <div class="info-row">
              <span class="info-label">Ник</span>
              <span class="info-value">{{ profileName }}</span>
              <button type="button" class="icon-action" aria-label="Изменить ник" @click="openNameModal">
                <i class="ri-pencil-line" aria-hidden="true"></i>
              </button>
            </div>

            <div class="info-row">
              <span class="info-label">Email</span>
              <span class="info-value">{{ profileEmail }}</span>
              <button type="button" class="icon-action" aria-label="Изменить email" @click="openEmailModal">
                <i class="ri-mail-settings-line" aria-hidden="true"></i>
              </button>
            </div>

            <button type="button" class="password-btn" :disabled="isPasswordUpdating" @click="openPasswordModal">
              {{ isPasswordUpdating ? 'Обновление...' : 'Сменить пароль' }}
            </button>
          </div>
        </div>

        <div class="avatar-controls">
          <label class="avatar-upload" :class="{ 'is-loading': isAvatarUpdating }">
            <i class="ri-image-edit-line" aria-hidden="true"></i>
            <span>{{ isAvatarUpdating ? 'Загрузка...' : 'Изменить аватар' }}</span>
            <input type="file" accept="image/*" :disabled="isAvatarUpdating" @change="handleAvatarChange" />
          </label>
          <small>{{ isAvatarUpdating ? 'Файл загружается...' : avatarFileName || 'Файл не выбран' }}</small>
        </div>

        <section class="roles-section">
          <h3>Частые роли</h3>
          <ul class="roles-list">
            <li v-for="role in frequentRoles" :key="role.id" class="role-item">
              <Token
                :team="role.team"
                :aria-label="`Токен роли ${role.name}`"
                :image-src="role.image"
                :arc-label="role.name"
                :tooltip="role.ability"
                :style="{ '--token-size': '80px' }"
              />
            </li>
          </ul>
        </section>

        <p v-if="profileStatus" class="status-line">{{ profileStatus }}</p>
        <p v-if="nameStatus" class="status-line">{{ nameStatus }}</p>
        <p v-if="emailStatus" class="status-line">{{ emailStatus }}</p>
        <p v-if="passwordStatus" class="status-line">{{ passwordStatus }}</p>
      </article>

      <aside class="account-panel stats-card">
        <header class="panel-head">
          <p>Информация</p>
        </header>

        <dl class="stats-grid">
          <div>
            <dt>Дата регистрации</dt>
            <dd>{{ accountStats.registrationDate }}</dd>
          </div>
          <div>
            <dt>Сыграно игр</dt>
            <dd>{{ accountStats.playedGames }}</dd>
          </div>
          <div>
            <dt>Процент побед</dt>
            <dd>{{ accountStats.winRate }}%</dd>
          </div>
          <div>
            <dt>Проведено игр</dt>
            <dd>{{ accountStats.hostedGames }}</dd>
          </div>
          <div>
            <dt>Частый сценарий</dt>
            <dd>{{ accountStats.topScenario }}</dd>
          </div>
        </dl>
      </aside>
    </div>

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
  </section>
</template>

<style scoped lang="scss" src="@/assets/scss/pages/account.scss"></style>
