<script setup>
import { computed, onBeforeUnmount, ref } from 'vue'
import { useAuthStore } from '@/stores/auth'
import NotFoundView from '@/views/NotFoundView.vue'
import Token from '@/components/Token.vue'
import ChangeNameModal from '@/components/ChangeNameModal.vue'
import ChangeEmailModal from '@/components/ChangeEmailModal.vue'
import ChangePasswordModal from '@/components/ChangePasswordModal.vue'
import investigatorImage from '@/assets/image/Trouble Brewing/investigator.webp'
import monkImage from '@/assets/image/Trouble Brewing/monk.webp'
import impImage from '@/assets/image/Trouble Brewing/imp.webp'

const authStore = useAuthStore()
const isBlockedByAuth = computed(() => !authStore.isAuthenticated)

const profileName = ref('ZeroOne')
const profileEmail = ref('zeroone@botc.local')

const avatarPreview = ref('')
const avatarFileName = ref('')
const profileStatus = ref('')
const nameStatus = ref('')
const emailStatus = ref('')
const passwordStatus = ref('')

const nameModalOpen = ref(false)
const emailModalOpen = ref(false)
const passwordModalOpen = ref(false)

const accountStats = {
  registrationDate: '12 февраля 2026',
  playedGames: 48,
  winRate: 62,
  hostedGames: 15,
  topScenario: 'Trouble Brewing',
}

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

const userInitials = computed(() =>
  profileName.value
    .trim()
    .replace(/([a-zа-я])([A-ZА-Я])/g, '$1 $2')
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((chunk) => chunk[0])
    .join('')
    .toUpperCase() || 'ZO',
)

let avatarObjectUrl = null

function clearStatuses() {
  profileStatus.value = ''
  nameStatus.value = ''
  emailStatus.value = ''
  passwordStatus.value = ''
}

function handleAvatarChange(event) {
  clearStatuses()

  const file = event.target.files?.[0]
  if (!file) {
    return
  }

  if (avatarObjectUrl) {
    URL.revokeObjectURL(avatarObjectUrl)
  }

  avatarObjectUrl = URL.createObjectURL(file)
  avatarPreview.value = avatarObjectUrl
  avatarFileName.value = file.name
  profileStatus.value = 'Аватар обновлен.'
}

function openNameModal() {
  clearStatuses()
  nameModalOpen.value = true
}

function closeNameModal() {
  nameModalOpen.value = false
}

function handleNameChange(nextName) {
  profileName.value = nextName
  nameModalOpen.value = false
  nameStatus.value = 'Ник успешно обновлен.'
}

function openEmailModal() {
  clearStatuses()
  emailModalOpen.value = true
}

function closeEmailModal() {
  emailModalOpen.value = false
}

function handleEmailChange(nextEmail) {
  profileEmail.value = nextEmail
  emailModalOpen.value = false
  emailStatus.value = 'Email успешно обновлен.'
}

function openPasswordModal() {
  clearStatuses()
  passwordModalOpen.value = true
}

function closePasswordModal() {
  passwordModalOpen.value = false
}

function handlePasswordChange() {
  passwordModalOpen.value = false
  passwordStatus.value = 'Пароль успешно изменен.'
}

onBeforeUnmount(() => {
  if (avatarObjectUrl) {
    URL.revokeObjectURL(avatarObjectUrl)
  }
})
</script>

<template>
  <NotFoundView v-if="isBlockedByAuth" />

  <section v-else class="account-page">
    <div class="account-layout">
      <article class="account-panel profile-card">
        <div class="profile-main">
          <div class="avatar-box" aria-hidden="true">
            <img v-if="avatarPreview" :src="avatarPreview" alt="" />
            <span v-else>{{ userInitials }}</span>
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

            <button type="button" class="password-btn" @click="openPasswordModal">Сменить пароль</button>
          </div>
        </div>

        <div class="avatar-controls">
          <label class="avatar-upload">
            <i class="ri-image-edit-line" aria-hidden="true"></i>
            <span>Изменить аватар</span>
            <input type="file" accept="image/*" @change="handleAvatarChange" />
          </label>
          <small>{{ avatarFileName || 'Файл не выбран' }}</small>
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

    <ChangeNameModal
      v-if="nameModalOpen"
      :current-name="profileName"
      @close="closeNameModal"
      @submit="handleNameChange"
    />

    <ChangeEmailModal
      v-if="emailModalOpen"
      :current-email="profileEmail"
      @close="closeEmailModal"
      @submit="handleEmailChange"
    />

    <ChangePasswordModal
      v-if="passwordModalOpen"
      @close="closePasswordModal"
      @submit="handlePasswordChange"
    />
  </section>
</template>

<style scoped lang="scss">
.account-page {
  min-height: calc(100vh - clamp(20px, 3vw, 36px));
}

.account-layout {
  width: min(960px, 100%);
  margin: 0 auto;
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(230px, 280px);
  gap: 8px;
}

.account-panel {
  border: 1px solid var(--color-border);
  border-radius: var(--radius-m);
  background: linear-gradient(150deg, rgba(255, 255, 255, 0.03), rgba(255, 255, 255, 0)), var(--color-surface);
  box-shadow: var(--shadow-soft);
}

.profile-card {
  padding: 10px;
  display: grid;
  gap: 8px;
}

.profile-main {
  display: flex;
  align-items: center;
  gap: 12px;
}

.avatar-box {
  width: 148px;
  height: 148px;
  border-radius: 16px;
  border: 1px solid rgba(106, 167, 255, 0.45);
  background: linear-gradient(165deg, rgba(106, 167, 255, 0.24), rgba(106, 167, 255, 0.08));
  color: var(--color-text);
  font-size: 44px;
  font-weight: 700;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  flex: 0 0 auto;

  img {
    width: 100%;
    height: 100%;
    object-fit: cover;
  }
}

.profile-info {
  min-width: 0;
  flex: 1 1 auto;
  display: grid;
  gap: 7px;
}

.info-row {
  display: grid;
  grid-template-columns: 56px 1fr 34px;
  align-items: center;
  gap: 8px;
  min-height: 38px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-s);
  background: var(--color-surface-2);
  padding: 0 7px;
}

.info-label {
  font-size: 12px;
  color: var(--color-text-muted);
}

.info-value {
  min-width: 0;
  font-size: 15px;
  color: var(--color-text);
  font-weight: 600;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.icon-action {
  width: 34px;
  height: 34px;
  border: 1px solid transparent;
  border-radius: 7px;
  background: transparent;
  color: var(--color-text-muted);
  display: inline-flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: border-color 0.2s ease, color 0.2s ease, background-color 0.2s ease;

  &:hover {
    border-color: rgba(106, 167, 255, 0.56);
    color: var(--color-accent);
    background: rgba(106, 167, 255, 0.12);
  }
}

.password-btn {
  justify-self: start;
  min-height: 32px;
  padding: 0 10px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-s);
  background: var(--color-surface-2);
  color: var(--color-text);
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
  transition: border-color 0.2s ease, color 0.2s ease, background-color 0.2s ease;

  &:hover {
    border-color: rgba(106, 167, 255, 0.56);
    color: var(--color-accent);
    background: rgba(106, 167, 255, 0.12);
  }
}

.avatar-controls {
  display: flex;
  align-items: center;
  gap: 8px;

  small {
    font-size: 12px;
    color: var(--color-text-muted);
  }
}

.avatar-upload {
  min-height: 32px;
  padding: 0 10px;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-s);
  background: var(--color-surface-2);
  color: var(--color-text);
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
  transition: border-color 0.2s ease, color 0.2s ease, background-color 0.2s ease;

  &:hover {
    border-color: rgba(106, 167, 255, 0.56);
    color: var(--color-accent);
    background: rgba(106, 167, 255, 0.12);
  }

  input {
    display: none;
  }
}

.roles-section {
  display: grid;
  gap: 6px;
  padding-top: 6px;
  border-top: 1px solid var(--color-border);

  h3 {
    margin: 0;
    font-size: 15px;
    font-weight: 600;
    color: var(--color-text);
  }
}

.roles-list {
  margin: 0;
  padding: 0;
  list-style: none;
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.role-item {
  --token-size: 100px;
  display: flex;
  justify-content: center;
}

.status-line {
  margin: 0;
  font-size: 12px;
  color: var(--color-text-muted);
}

.stats-card {
  padding: 8px;
  display: grid;
  gap: 6px;
  align-content: start;
}

.panel-head {
  p {
    margin: 0 0 2px;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--color-text-muted);
  }

  h2 {
    margin: 0;
    color: var(--color-text);
    font-size: 20px;
    line-height: 1.1;
    font-weight: 700;
  }
}

.stats-grid {
  margin: 0;
  display: grid;
  grid-template-columns: 1fr;
  gap: 5px;

  div {
    border: 1px solid var(--color-border);
    border-radius: var(--radius-s);
    padding: 7px 8px;
    background: var(--color-surface-2);
  }

  dt {
    margin-bottom: 2px;
    font-size: 11px;
    color: var(--color-text-muted);
  }

  dd {
    margin: 0;
    font-size: 14px;
    color: var(--color-text);
    font-weight: 600;
  }
}

@media (max-width: 900px) {
  .account-layout {
    grid-template-columns: 1fr;
  }

  .stats-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 620px) {
  .account-page {
    min-height: auto;
  }

  .profile-main {
    flex-direction: column;
    align-items: flex-start;
  }

  .avatar-box {
    width: 132px;
    height: 132px;
  }

  .stats-grid {
    grid-template-columns: 1fr;
  }
}
</style>

