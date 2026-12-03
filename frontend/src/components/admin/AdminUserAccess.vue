<script setup>
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import api from '@/lib/api'
import { useAuthStore } from '@/stores/auth'

const props = defineProps({ id: String })
const auth = useAuthStore()
const router = useRouter()
const state = ref(null)
const error = ref('')
const pending = ref(null)
const busy = ref(false)
const url = '/admin/users/' + props.id
const date = value => value ? new Date(value).toLocaleString('ru') : '—'
async function load() {
  state.value = (await api.get(url + '/access')).data
}
onMounted(async () => {
  try { await load() } catch (e) { error.value = e.message }
})
async function apply() {
  busy.value = true
  error.value = ''
  try {
    if (pending.value === 'ban') await api.put(url + '/ban', { banned: !state.value.banned_at })
    else await api.delete(url + '/sessions/' + pending.value)
    if (pending.value === state.value.current) {
      await auth.syncSession()
      await router.replace({ name: 'login' })
      return
    }
    pending.value = null
    await load()
  } catch (e) { error.value = e.response?.data?.message || e.message }
  finally { busy.value = false }
}
</script>
<template>
  <section class="admin-card admin-access">
    <header>
      <h2>Доступ к сайту</h2>
      <RouterLink class="admin-link primary" :to="{ name: 'player-profile', params: { id } }" target="_blank" rel="noopener">Публичный профиль ↗</RouterLink>
    </header>
    <template v-if="state">
      <p>{{ state.banned_at ? 'Заблокирован с ' + date(state.banned_at) : 'Аккаунт активен' }}</p>
      <button v-if="Number(id) !== auth.user?.id" type="button" @click="pending = 'ban'">{{ state.banned_at ? 'Разблокировать' : 'Заблокировать на сайте' }}</button>
      <h3>Сессии авторизации · {{ state.sessions.length }}</h3>
      <p v-if="!state.sessions.length">Активных сессий нет.</p>
      <div v-for="session in state.sessions" :key="session.id" class="admin-session">
        <div><strong>Сессия #{{ session.id }} {{ session.id === state.current ? '· текущая' : '' }}</strong>
          <small>Вход {{ date(session.created_at) }} · Активность {{ date(session.last_used_at) }}</small>
        </div>
        <button type="button" @click="pending = session.id">Завершить</button>
      </div>
      <div v-if="pending" class="admin-confirm">
        <p>{{ pending === 'ban' ? (state.banned_at ? 'Разрешить пользователю снова входить на сайт?' : 'Заблокировать вход и завершить все сессии пользователя?') : 'Завершить сессию #' + pending + '?' }}</p>
        <button :disabled="busy" @click="pending = null">Отмена</button>
        <button :disabled="busy" class="danger" @click="apply">Подтвердить</button>
      </div>
    </template>
    <p v-if="error" role="alert">{{ error }}</p>
  </section>
</template>
