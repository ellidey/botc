import { createRouter, createWebHistory } from 'vue-router'
import { showRoomAccessNotice } from '@/stores/roomAccessNotice'
import apiClient from '@/lib/api'
import { useAuthStore } from '@/stores/auth'
import HomeView from '../views/HomeView.vue'
import GamesSearchView from '../views/GamesSearchView.vue'

function toNotFoundLocation(to) {
  const pathMatch = String(to.path || '/')
    .replace(/^\/+/, '')
    .split('/')
    .filter(Boolean)

  return {
    name: 'not-found',
    params: { pathMatch },
  }
}

async function validatePlayRoom(to) {
  const authStore = useAuthStore()

  if (!authStore.isAuthenticated) {
    return toNotFoundLocation(to)
  }

  const identifier = String(to.params.identifier ?? '').trim()
  if (!identifier) {
    return toNotFoundLocation(to)
  }

  try {
    const { data } = await apiClient.post(`/rooms/${encodeURIComponent(identifier)}/join`)
    const nextUser = data?.data ?? null
    if (nextUser?.id) {
      authStore.setUser(nextUser)
    }

    return true
  } catch (error) {
    if (error.response?.status === 403) {
      showRoomAccessNotice('banned')
      return { name: 'games-search', replace: true }
    }
    return toNotFoundLocation(to)
  }
}

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    {
      path: '/',
      name: 'home',
      component: HomeView,
    },
    {
      path: '/games',
      name: 'games-search',
      component: GamesSearchView,
    },
    {
      path: '/scenarios',
      name: 'scenarios',
      component: () => import('../views/ScenariosView.vue'),
    },
    {
      path: '/scenarios/create/:mode(advanced)?',
      name: 'scenario-create',
      component: () => import('../views/ScenarioCreateView.vue'),
      beforeEnter: (to) => {
        const authStore = useAuthStore()

        if (!authStore.isAuthenticated) {
          return { name: 'login', query: { redirect: to.fullPath } }
        }

        return true
      },
    },
    {
      path: '/scenarios/:id(\\d+)/edit/:mode(advanced)?',
      name: 'scenario-edit',
      component: () => import('../views/ScenarioCreateView.vue'),
      beforeEnter: (to) => {
        const authStore = useAuthStore()

        if (!authStore.isAuthenticated) {
          return { name: 'login', query: { redirect: to.fullPath } }
        }

        return true
      },
    },
    {
      path: '/scenarios/:id(\\d+)',
      name: 'scenario-detail',
      component: () => import('../views/ScenarioDetailView.vue'),
    },
    {
      path: '/api-check',
      name: 'api-check',
      component: () => import('../views/ApiCheckView.vue'),
    },
    {
      path: '/play/:identifier',
      name: 'play',
      component: () => import('../views/PlayView.vue'),
      beforeEnter: validatePlayRoom,
    },
    {
      path: '/account',
      name: 'account',
      component: () => import('../views/AccountView.vue'),
    },
    {
      path: '/login',
      name: 'login',
      component: () => import('../views/LoginView.vue'),
      meta: { guestOnly: true },
    },
    {
      path: '/recover',
      name: 'recover',
      component: () => import('../views/RecoverView.vue'),
      meta: { guestOnly: true },
    },
    {
      path: '/register',
      name: 'register',
      component: () => import('../views/RegisterView.vue'),
      meta: { guestOnly: true },
    },
    {
      path: '/:pathMatch(.*)*',
      name: 'not-found',
      component: () => import('../views/NotFoundView.vue'),
    },
  ],
})

export default router
