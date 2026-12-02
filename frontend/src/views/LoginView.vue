<script setup>
import { computed, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import NotFoundView from '@/views/NotFoundView.vue'

const router = useRouter()
const route = useRoute()
const authStore = useAuthStore()

const form = reactive({
  email: '',
  password: '',
  remember: false,
})

const status = ref('')
const statusTone = ref('neutral')
const isBlockedByAuth = computed(() => authStore.isAuthenticated)

const isEmailValid = computed(() => /.+@.+\..+/.test(form.email))
const canSubmit = computed(() => isEmailValid.value && form.password.trim().length > 0)

function extractErrorMessage(error, fallback = 'Не удалось выполнить вход.') {
  const responseData = error?.response?.data

  if (responseData?.errors && typeof responseData.errors === 'object') {
    const firstError = Object.values(responseData.errors).find((entry) => Array.isArray(entry) && entry.length > 0)
    if (firstError) {
      return firstError[0]
    }
  }

  return responseData?.message || error?.message || fallback
}

async function handleSubmit() {
  if (!canSubmit.value || authStore.loading) {
    statusTone.value = 'error'
    status.value = 'Проверьте email и пароль.'
    return
  }

  try {
    const message = await authStore.login({
      email: form.email.trim(),
      password: form.password,
      remember: form.remember,
    })

    statusTone.value = 'success'
    status.value = message

    const redirectPath = typeof route.query.redirect === 'string'
      && route.query.redirect.startsWith('/')
      && !route.query.redirect.startsWith('//')
      ? route.query.redirect
      : '/'
    await router.push(redirectPath)
  } catch (error) {
    statusTone.value = 'error'
    status.value = extractErrorMessage(error)
  }
}
</script>

<template>
  <NotFoundView v-if="isBlockedByAuth" />

  <section v-else class="auth-page">
    <div class="auth-card">
      <header class="auth-head">
        <p>Авторизация</p>
        <h1>Вход в аккаунт</h1>
      </header>

      <form class="auth-form" @submit.prevent="handleSubmit">
        <label class="field">
          <span>Email</span>
          <input v-model="form.email" type="email" autocomplete="email" />
        </label>

        <label class="field">
          <span>Пароль</span>
          <input v-model="form.password" type="password" autocomplete="current-password" />
        </label>

        <label class="remember-field">
          <input v-model="form.remember" type="checkbox" />
          <span>Запомнить меня на месяц</span>
        </label>

        <button type="submit" class="auth-submit" :disabled="!canSubmit || authStore.loading">
          {{ authStore.loading ? 'Вход...' : 'Войти' }}
        </button>
      </form>

      <div class="auth-links">
        <RouterLink to="/recover">Восстановить доступ</RouterLink>
        <RouterLink to="/register">Регистрация</RouterLink>
      </div>

      <p v-if="status" class="status-line" :class="`is-${statusTone}`">{{ status }}</p>
    </div>
  </section>
</template>

<style scoped lang="scss" src="@/assets/scss/pages/login.scss"></style>






