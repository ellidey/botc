<script setup>
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import SettingsModal from '@/components/SettingsModal.vue'
import defaultAvatarImage from '@/assets/image/avatar.png'

const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()
const navOpen = ref(false)
const settingsModalOpen = ref(false)
const logoutRedirecting = ref(false)

const isPlayRoute = computed(() => route.name === 'play')
const isAuthenticated = computed(() => authStore.isAuthenticated)
const isLogoutLoading = computed(() => authStore.loggingOut || logoutRedirecting.value)
const userName = computed(() => authStore.user?.name || 'Гость')
const userAvatar = computed(() => authStore.user?.avatar || defaultAvatarImage)

function closeNav() {
  navOpen.value = false
}

function handleSettings() {
  closeNav()
  settingsModalOpen.value = true
}

async function handleLogout() {
  closeNav()
  settingsModalOpen.value = false
  logoutRedirecting.value = true

  try {
    await authStore.logout()
    await router.replace('/')
  } finally {
    logoutRedirecting.value = false
  }
}
</script>

<template>
  <div class="app-root" :class="{ 'play-route': isPlayRoute }">
    <div v-if="isLogoutLoading" class="logout-overlay" role="status" aria-live="polite" aria-busy="true">
      <div class="logout-overlay-card">
        <i class="ri-loader-4-line logout-overlay-icon" aria-hidden="true"></i>
        <p>Выходим из аккаунта...</p>
      </div>
    </div>

    <div v-if="!isPlayRoute && navOpen" class="nav-backdrop" @click="closeNav"></div>

    <aside v-if="!isPlayRoute" class="nav-spoiler" :class="{ open: navOpen }">
      <button v-if="!navOpen" class="nav-toggle" type="button" @click="navOpen = true" aria-label="Переключить меню">
        <i class="ri-menu-4-line" aria-hidden="true"></i>
      </button>

      <nav class="nav-links">
        <RouterLink v-if="isAuthenticated" class="nav-account nav-account-link" to="/account" @click="closeNav">
          <div class="nav-avatar" aria-hidden="true">
            <img :src="userAvatar" alt="" />
          </div>
          <div class="nav-account-meta">
            <span>Аккаунт</span>
            <strong>{{ userName }}</strong>
          </div>
        </RouterLink>
        <RouterLink v-else class="nav-account nav-account-link nav-login-card" to="/login" @click="closeNav">
          <div class="nav-avatar nav-avatar-icon" aria-hidden="true">
            <i class="ri-login-circle-line"></i>
          </div>
          <div class="nav-account-meta">
            <span>Авторизация</span>
            <strong>Войти в аккаунт</strong>
          </div>
        </RouterLink>

        <RouterLink class="nav-link" to="/" @click="closeNav">
          <i class="ri-home-5-line" aria-hidden="true"></i>
          <span>Главная</span>
        </RouterLink>

        <button class="nav-button" type="button" @click="handleSettings">
          <i class="ri-settings-3-line" aria-hidden="true"></i>
          <span>Настройки</span>
        </button>

        <button
          v-if="isAuthenticated"
          class="nav-button nav-button-danger"
          type="button"
          :disabled="isLogoutLoading"
          @click="handleLogout"
        >
          <i class="ri-logout-box-r-line" aria-hidden="true"></i>
          <span>Выход</span>
        </button>

      </nav>
    </aside>

    <main class="app-main" :class="{ 'play-main': isPlayRoute }">
      <RouterView />
    </main>

    <SettingsModal v-if="settingsModalOpen" @close="settingsModalOpen = false" />
  </div>
</template>

<style scoped lang="scss" src="@/assets/scss/layout/app.scss"></style>






