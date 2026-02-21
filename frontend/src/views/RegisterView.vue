<script setup>
import { computed, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import NotFoundView from '@/views/NotFoundView.vue'

const router = useRouter()
const authStore = useAuthStore()

const form = reactive({
  name: '',
  email: '',
  password: '',
  passwordConfirmation: '',
})

const status = ref('')
const statusTone = ref('neutral')
const isBlockedByAuth = computed(() => authStore.isAuthenticated)

const isEmailValid = computed(() => /.+@.+\..+/.test(form.email))
const isNameValid = computed(() => form.name.trim().length >= 2)
const passwordTooShort = computed(() => Boolean(form.password) && form.password.length < 8)
const passwordMismatch = computed(
  () => Boolean(form.passwordConfirmation) && form.password !== form.passwordConfirmation,
)
const canSubmit = computed(
  () => isNameValid.value && isEmailValid.value && form.password.length >= 8 && form.password === form.passwordConfirmation,
)

function extractErrorMessage(error, fallback = 'Не удалось зарегистрироваться.') {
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
    status.value = 'Проверьте введенные данные.'
    return
  }

  try {
    const message = await authStore.register({
      email: form.email.trim(),
      name: form.name.trim(),
      password: form.password,
      password_confirmation: form.passwordConfirmation,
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
        <p>Регистрация</p>
        <h1>Создание аккаунта</h1>
      </header>

      <form class="auth-form" @submit.prevent="handleSubmit">
        <label class="field">
          <span>Имя</span>
          <input v-model="form.name" type="text" autocomplete="name" />
        </label>

        <label class="field">
          <span>Email</span>
          <input v-model="form.email" type="email" autocomplete="email" />
        </label>

        <label class="field">
          <span>Пароль</span>
          <input v-model="form.password" type="password" autocomplete="new-password" />
        </label>

        <label class="field">
          <span>Повторите пароль</span>
          <input v-model="form.passwordConfirmation" type="password" autocomplete="new-password" />
        </label>

        <p v-if="passwordTooShort" class="field-note">Пароль должен быть не короче 8 символов.</p>
        <p v-if="passwordMismatch" class="field-note">Пароли не совпадают.</p>

        <button type="submit" class="auth-submit" :disabled="!canSubmit || authStore.loading">
          {{ authStore.loading ? 'Регистрация...' : 'Зарегистрироваться' }}
        </button>
      </form>

      <div class="auth-links">
        <RouterLink to="/login">Уже есть аккаунт</RouterLink>
        <RouterLink to="/recover">Восстановить доступ</RouterLink>
      </div>

      <p v-if="status" class="status-line" :class="`is-${statusTone}`">{{ status }}</p>
    </div>
  </section>
</template>

<style scoped lang="scss" src="@/assets/scss/pages/register.scss"></style>






