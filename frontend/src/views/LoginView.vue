<script setup>
import { computed, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import NotFoundView from '@/views/NotFoundView.vue'

const router = useRouter()
const authStore = useAuthStore()

const form = reactive({
  email: '',
  password: '',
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
    })

    statusTone.value = 'success'
    status.value = message

    await router.push('/')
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

<style scoped lang="scss">
.auth-page {
  min-height: calc(100vh - clamp(20px, 3vw, 36px));
  display: grid;
  place-items: center;
}

.auth-card {
  width: min(460px, 100%);
  padding: clamp(12px, 1.8vw, 18px);
  border: 1px solid var(--color-border);
  border-radius: var(--radius-m);
  background: linear-gradient(150deg, rgba(255, 255, 255, 0.03), rgba(255, 255, 255, 0)), var(--color-surface);
  box-shadow: var(--shadow-soft);
  display: grid;
  gap: 16px;
}

.auth-head {
  p {
    margin: 0 0 4px;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--color-text-muted);
  }

  h1 {
    margin: 0;
    font-size: clamp(22px, 3vw, 30px);
    line-height: 1.1;
    color: var(--color-text);
  }
}

.auth-form {
  display: grid;
  gap: 12px;
}

.field {
  display: grid;
  gap: 5px;

  span {
    font-size: 13px;
    color: var(--color-text-muted);
  }

  input {
    height: 40px;
    padding: 0 11px;
    border: 1px solid var(--color-border);
    border-radius: 8px;
    background: rgba(255, 255, 255, 0.02);
    color: var(--color-text);
    font-size: 14px;
    outline: none;
    transition: border-color 0.2s ease, box-shadow 0.2s ease;

    &:focus {
      border-color: rgba(106, 167, 255, 0.6);
      box-shadow: 0 0 0 3px rgba(106, 167, 255, 0.12);
    }
  }
}

.auth-submit {
  min-height: 36px;
  margin-top: 4px;
  padding: 0 12px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-s);
  background: rgba(106, 167, 255, 0.16);
  color: var(--color-text);
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
  transition: border-color 0.2s ease, color 0.2s ease, background-color 0.2s ease, opacity 0.2s ease;

  &:hover {
    border-color: rgba(106, 167, 255, 0.56);
    color: var(--color-accent);
    background: rgba(106, 167, 255, 0.22);
  }

  &:disabled {
    opacity: 0.55;
    cursor: not-allowed;
    color: var(--color-text-muted);
    border-color: var(--color-border);
    background: rgba(255, 255, 255, 0.02);
  }
}

.auth-links {
  display: flex;
  justify-content: space-between;
  gap: 14px;
  flex-wrap: wrap;

  a {
    font-size: 13px;
    color: var(--color-text-muted);
    text-decoration: none;
    transition: color 0.2s ease;

    &:hover {
      color: var(--color-accent);
    }
  }
}

.status-line {
  margin: 0;
  font-size: 13px;
  color: var(--color-text-muted);
}

.status-line.is-error {
  color: #ffb0b0;
}

.status-line.is-success {
  color: #9ac6ff;
}
</style>
