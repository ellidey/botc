<template>
  <section class="not-found-page">
    <div class="not-found-card">
      <p class="code">404</p>
      <h1>Страница не найдена</h1>
      <p class="description">Похоже, такого адреса не существует или он был перемещен.</p>
      <RouterLink class="back-link" to="/">
        <i class="ri-arrow-left-line" aria-hidden="true"></i>
        <span>Вернуться на главную</span>
      </RouterLink>
    </div>
  </section>
</template>

<style scoped lang="scss" src="@/assets/scss/pages/not-found.scss"></style>






