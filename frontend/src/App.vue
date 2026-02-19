<script setup>
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()
const navOpen = ref(false)

const isPlayRoute = computed(() => route.path === '/play')
const isAuthenticated = computed(() => authStore.isAuthenticated)
const userName = computed(() => authStore.user?.name || 'Гость')
const userInitials = computed(() =>
  userName.value
    .trim()
    .replace(/([a-zа-я])([A-ZА-Я])/g, '$1 $2')
    .split(/\s+/)
    .slice(0, 2)
    .map((chunk) => chunk[0])
    .join('')
    .toUpperCase(),
)

function closeNav() {
  navOpen.value = false
}

function handleSettings() {
  closeNav()
}

async function handleLogout() {
  closeNav()
  await authStore.logout()
  await router.replace('/')
}
</script>

<template>
  <div class="app-root" :class="{ 'play-route': isPlayRoute }">
    <div v-if="!isPlayRoute && navOpen" class="nav-backdrop" @click="closeNav"></div>

    <aside v-if="!isPlayRoute" class="nav-spoiler" :class="{ open: navOpen }">
      <button v-if="!navOpen" class="nav-toggle" type="button" @click="navOpen = true" aria-label="Переключить меню">
        <i class="ri-menu-4-line" aria-hidden="true"></i>
      </button>

      <nav class="nav-links">
        <RouterLink v-if="isAuthenticated" class="nav-account nav-account-link" to="/account" @click="closeNav">
          <div class="nav-avatar" aria-hidden="true">{{ userInitials }}</div>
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

        <button v-if="isAuthenticated" class="nav-button" type="button" @click="handleSettings">
          <i class="ri-settings-3-line" aria-hidden="true"></i>
          <span>Настройки</span>
        </button>

        <button v-if="isAuthenticated" class="nav-button nav-button-danger" type="button" @click="handleLogout">
          <i class="ri-logout-box-r-line" aria-hidden="true"></i>
          <span>Выход</span>
        </button>

      </nav>
    </aside>

    <main class="app-main" :class="{ 'play-main': isPlayRoute }">
      <RouterView />
    </main>
  </div>
</template>

<style scoped lang="scss">
.app-root {
  min-height: 100vh;
}

.app-root.play-route {
  height: 100vh;
  overflow: hidden;
}

.nav-spoiler {
  position: fixed;
  top: 12px;
  right: 12px;
  z-index: 130;
  width: 51px;
  box-sizing: border-box;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-s);
  background: rgba(17, 22, 29, 0.96);
  box-shadow: var(--shadow-soft);
  overflow: hidden;
  transition: width 0.36s cubic-bezier(0.22, 1, 0.36, 1), box-shadow 0.36s ease;
}

.nav-backdrop {
  position: fixed;
  inset: 0;
  z-index: 120;
  background: rgba(0, 0, 0, 0.18);
}

.nav-spoiler.open {
  width: 232px;
}

.nav-toggle {
  width: 100%;
  height: 51px;
  box-sizing: border-box;
  padding: 0;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border: 0;
  border-bottom: 1px solid transparent;
  background: transparent;
  color: var(--color-text);
  cursor: pointer;
  font-size: 18px;
  transition: color 0.28s ease, background-color 0.28s ease, border-color 0.28s ease;

  &:hover {
    color: var(--color-accent);
    background: rgba(255, 255, 255, 0.02);
  }
}

.nav-links {
  display: none;
  gap: 3px;
  padding: 4px;
  opacity: 0;
  transform: translateY(-6px);
  pointer-events: none;
  overflow: hidden;
  transition: opacity 0.3s ease, transform 0.3s ease;
}

.nav-spoiler.open .nav-links {
  display: grid;
  opacity: 1;
  transform: translateY(0);
  pointer-events: auto;
}

.nav-link {
  display: grid;
  grid-template-columns: 20px 1fr;
  align-items: center;
  gap: 8px;
  min-height: 36px;
  padding: 6px 8px;
  border: 1px solid transparent;
  border-radius: var(--radius-s);
  color: var(--color-text-muted);
  text-decoration: none;
  font-size: 13px;
  font-weight: 500;
  transition: border-color 0.24s ease, color 0.24s ease, background-color 0.24s ease;

  span {
    white-space: nowrap;
  }

  &:hover {
    color: var(--color-text);
    border-color: var(--color-border);
    background: rgba(255, 255, 255, 0.02);
  }

  &.router-link-exact-active {
    color: var(--color-accent);
    border-color: var(--color-border);
    background: rgba(106, 167, 255, 0.08);
  }
}

.nav-account {
  display: grid;
  grid-template-columns: 42px 1fr;
  align-items: center;
  gap: 10px;
  min-height: 58px;
  padding: 8px 9px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-s);
  background: rgba(255, 255, 255, 0.02);
  margin-bottom: 2px;
}

.nav-account-link {
  text-decoration: none;
  transition: border-color 0.24s ease, background-color 0.24s ease;

  &:hover {
    border-color: rgba(106, 167, 255, 0.56);
    background: rgba(106, 167, 255, 0.08);
  }

  &.router-link-exact-active {
    border-color: rgba(106, 167, 255, 0.56);
    background: rgba(106, 167, 255, 0.12);
  }
}

.nav-avatar {
  width: 42px;
  height: 42px;
  border-radius: 8px;
  border: 1px solid rgba(106, 167, 255, 0.45);
  background: linear-gradient(165deg, rgba(106, 167, 255, 0.24), rgba(106, 167, 255, 0.08));
  color: var(--color-text);
  font-size: 14px;
  font-weight: 700;
  display: inline-flex;
  align-items: center;
  justify-content: center;
}

.nav-avatar-icon {
  font-size: 24px;
  color: var(--color-accent);
}

.nav-login-card {
  .nav-account-meta strong {
    color: var(--color-accent);
  }
}

.nav-account-meta {
  min-width: 0;
  display: grid;
  gap: 2px;

  span {
    font-size: 10px;
    color: var(--color-text-muted);
    text-transform: uppercase;
    letter-spacing: 0.04em;
  }

  strong {
    min-width: 0;
    font-size: 13px;
    color: var(--color-text);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }
}

.nav-button {
  width: 100%;
  display: grid;
  grid-template-columns: 20px 1fr;
  align-items: center;
  gap: 8px;
  min-height: 36px;
  padding: 6px 8px;
  border: 1px solid transparent;
  border-radius: var(--radius-s);
  background: transparent;
  color: var(--color-text-muted);
  font-size: 13px;
  font-weight: 500;
  text-align: left;
  cursor: pointer;
  transition: border-color 0.24s ease, color 0.24s ease, background-color 0.24s ease;

  span {
    white-space: nowrap;
  }

  &:hover {
    color: var(--color-text);
    border-color: var(--color-border);
    background: rgba(255, 255, 255, 0.02);
  }
}

.nav-button-danger:hover {
  color: #ff9b9b;
  border-color: rgba(255, 120, 120, 0.38);
  background: rgba(255, 120, 120, 0.08);
}

.app-main {
  min-height: 100vh;
  padding: clamp(10px, 1.4vw, 18px);
}

.app-main.play-main {
  height: 100vh;
  padding: 0;
}
</style>
