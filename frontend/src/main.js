import 'remixicon/fonts/remixicon.css'
import './assets/main.scss'

import { createApp, watch } from 'vue'
import { createPinia } from 'pinia'
import { useAuthStore } from '@/stores/auth'
import { useSettingsStore } from '@/stores/settings'
import { useThemeStore } from '@/stores/theme'
import { disconnectRealtime, ensureRealtimeConnection } from '@/realtime'

import App from './App.vue'
import router from './router'

function hideAppPreloader() {
  const preloader = document.getElementById('app-preloader')
  if (!preloader) return

  preloader.classList.add('is-hidden')
  window.setTimeout(() => {
    preloader.remove()
  }, 320)
}

async function bootstrap() {
  const app = createApp(App)
  const pinia = createPinia()

  app.use(pinia)
  const themeStore = useThemeStore(pinia)
  themeStore.initialize()

  const authStore = useAuthStore(pinia)
  authStore.initialize()
  await authStore.syncSession()

  const settingsStore = useSettingsStore(pinia)
  settingsStore.initialize()

  if (authStore.token) {
    await ensureRealtimeConnection(authStore.token)
  }

  watch(
    () => authStore.token,
    (nextToken) => {
      if (nextToken) {
        ensureRealtimeConnection(nextToken)
        return
      }

      disconnectRealtime()
    },
  )

  app.use(router)
  app.mount('#app')
  hideAppPreloader()
}

bootstrap().catch(() => {
  hideAppPreloader()
})
