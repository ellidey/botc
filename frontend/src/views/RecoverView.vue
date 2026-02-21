<script setup>
import { computed, reactive, ref } from 'vue'
import { useAuthStore } from '@/stores/auth'
import NotFoundView from '@/views/NotFoundView.vue'

const authStore = useAuthStore()

const form = reactive({
  email: '',
})

const status = ref('')
const isBlockedByAuth = computed(() => authStore.isAuthenticated)
const isEmailValid = computed(() => /.+@.+\..+/.test(form.email))

function handleSubmit() {
  if (!isEmailValid.value) {
    status.value = 'Введите корректный email.'
    return
  }

  status.value = 'Инструкция по восстановлению отправлена на email.'
}
</script>

<template>
  <NotFoundView v-if="isBlockedByAuth" />

  <section v-else class="auth-page">
    <div class="auth-card">
      <header class="auth-head">
        <p>Восстановление</p>
        <h1>Восстановление доступа</h1>
      </header>

      <form class="auth-form" @submit.prevent="handleSubmit">
        <label class="field">
          <span>Email</span>
          <input v-model="form.email" type="email" autocomplete="email" />
        </label>

        <button type="submit" class="auth-submit" :disabled="!isEmailValid">Отправить</button>
      </form>

      <div class="auth-links">
        <RouterLink to="/login">Назад ко входу</RouterLink>
        <RouterLink to="/register">Регистрация</RouterLink>
      </div>

      <p v-if="status" class="status-line">{{ status }}</p>
    </div>
  </section>
</template>

<style scoped lang="scss" src="@/assets/scss/pages/recover.scss"></style>






