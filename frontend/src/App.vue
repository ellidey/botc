<script setup>
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import SettingsModal from '@/components/SettingsModal.vue'
import defaultAvatarImage from '@/assets/image/avatar.png'
import lightDefaultAvatarImage from '@/assets/image/avatar-white.png'
import logoImage from '@/assets/image/logo.svg'
import { useThemeStore } from '@/stores/theme'

const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()
const themeStore = useThemeStore()
const navOpen = ref(false)
const settingsModalOpen = ref(false)
const logoutRedirecting = ref(false)

const isPlayRoute = computed(() => route.name === 'play')
const isScenariosRoute = computed(() => route.path === '/scenarios' || route.path.startsWith('/scenarios/'))
const routeTransitionKey = computed(() => `${String(route.name)}:${String(route.params.identifier || '')}`)
const isAuthenticated = computed(() => authStore.isAuthenticated)
const isLogoutLoading = computed(() => authStore.loggingOut || logoutRedirecting.value)
const userName = computed(() => authStore.user?.name || 'Гость')
const userAvatar = computed(() => {
  if (authStore.user?.avatar) return authStore.user.avatar
  return themeStore.activeTheme.mode === 'light' ? lightDefaultAvatarImage : defaultAvatarImage
})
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
    <header v-if="!isPlayRoute" class="app-toolbar site-header">
      <RouterLink to="/" class="site-brand" aria-label="Midnight Tower home">
        <span class="site-brand-logo" :style="{ '--site-logo-mask': `url(${logoImage})` }" aria-hidden="true"></span>
        <span class="site-brand-copy"><strong>Midnight Tower</strong><small>Blood on the Clocktower community</small></span>
      </RouterLink>
      <nav class="site-nav" aria-label="Main navigation">
        <RouterLink to="/games" active-class="router-link-active">Поиск игр</RouterLink>
        <RouterLink to="/scenarios" :class="{ 'router-link-active': isScenariosRoute }" :aria-current="isScenariosRoute ? 'page' : undefined">Сценарии</RouterLink>
        <RouterLink v-if="authStore.user?.site_role === 'admin'" to="/admin">Управление</RouterLink>
      </nav>
      <div class="site-auth-actions">
        <RouterLink v-if="isAuthenticated" to="/account" class="site-profile-link">
          <img :src="userAvatar" alt=""><span>{{ userName }}</span>
        </RouterLink>
        <template v-else>
          <RouterLink to="/login" class="site-login-link">Войти</RouterLink>
          <RouterLink to="/register" class="site-register-link">Регистрация</RouterLink>
        </template>
      </div>
    </header>
    <div v-if="isLogoutLoading" class="logout-overlay" role="status" aria-live="polite" aria-busy="true">
      <div class="logout-overlay-card">
        <i class="ri-loader-4-line logout-overlay-icon" aria-hidden="true"></i>
        <p>Выходим из аккаунта...</p>
      </div>
    </div>

    <main class="app-main" :class="{ 'play-main': isPlayRoute }">
      <RouterView v-slot="{ Component }">
        <Transition name="page" mode="out-in">
          <component :is="Component" :key="routeTransitionKey" />
        </Transition>
      </RouterView>
    </main>

    <footer v-if="!isPlayRoute" class="site-footer">
      <RouterLink to="/" class="site-footer-brand"><span class="site-brand-logo" :style="{ '--site-logo-mask': `url(${logoImage})` }" aria-hidden="true"></span><span>Midnight Tower</span></RouterLink>
      <div class="site-footer-credits">
        <p>Создано ZeroOne для сообщества.</p>
        <a
          class="site-ccc-link"
          href="https://bloodontheclocktower.com/pages/community-created-content-policy"
          target="_blank"
          rel="noopener noreferrer"
          aria-label="Community Created Content policy"
        >
          <img :src="'/images/community/ccc-sleeve.png'" alt="Community Created Content">
        </a>
      </div>
      <button class="site-settings-link" type="button" @click="handleSettings"><i class="ri-settings-3-line" aria-hidden="true"></i><span>Настройки</span></button>
    </footer>

    <Transition name="modal" :duration="180" appear>
      <SettingsModal v-if="settingsModalOpen" @close="settingsModalOpen = false" />
    </Transition>
  </div>
</template>

<style scoped lang="scss" src="@/assets/scss/layout/app.scss"></style>






