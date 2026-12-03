import { createRouter, createWebHistory } from 'vue-router'
import { showRoomAccessNotice } from '@/stores/roomAccessNotice'
import { activateTable, joinTable, releaseTable } from '@/lib/tableSession'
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

const pendingSessions = new WeakMap()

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
    const { user: nextUser, session } = await joinTable(identifier)
    pendingSessions.set(to, session)
    if (nextUser?.id) {
      authStore.setUser(nextUser)
    }

    return true
  } catch (error) {
    if (error.response?.status === 409) {
      showRoomAccessNotice('duplicate')
      return { name: 'games-search', replace: true }
    }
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

    },
    {
      path: '/players/:id(\\d+)',
      name: 'player-profile',
      component: () => import('../views/AccountView.vue'),
    },
    {
      path: '/admin/:resource/:record(new|\\d+)',
      name: 'admin-record',
      component: () => import('../views/AdminRecordView.vue'),
      beforeEnter: () => useAuthStore().user?.site_role === 'admin' || { name: 'home' },
    },
    {
      path: '/admin',
      name: 'admin',
      component: () => import('../views/AdminView.vue'),
      beforeEnter: () => useAuthStore().user?.site_role === 'admin' || { name: 'home' },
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

router.beforeResolve((to, from) => {
  if (to.name === 'play' && (from.name !== 'play' || from.params.identifier !== to.params.identifier)) {
    return validatePlayRoom(to)
  }
})

router.afterEach((to, from, failure) => {
  const session = pendingSessions.get(to)
  pendingSessions.delete(to)
  if (failure) {
    if (session) releaseTable(session)
    return
  }
  if (from.name === 'play' && (to.name !== 'play' || session)) releaseTable()
  if (session) activateTable(session, () => {
    showRoomAccessNotice('duplicate')
    void router.replace({ name: 'games-search' })
  })
})

export default router
