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

<style scoped lang="scss">
.not-found-page {
  min-height: calc(100vh - clamp(20px, 3vw, 36px));
  display: grid;
  place-items: center;
}

.not-found-card {
  width: min(520px, 100%);
  display: grid;
  gap: 10px;
  padding: clamp(14px, 2vw, 20px);
  border: 1px solid var(--color-border);
  border-radius: var(--radius-m);
  background: linear-gradient(150deg, rgba(255, 255, 255, 0.03), rgba(255, 255, 255, 0)), var(--color-surface);
  box-shadow: var(--shadow-soft);
}

.code {
  text-align: center;
  margin: 0;
  font-size: clamp(34px, 7vw, 58px);
  font-weight: 700;
  line-height: 1;
  color: var(--color-accent);
}

h1 {
  text-align: center;
  margin: 0;
  color: var(--color-text);
  font-size: clamp(22px, 3vw, 30px);
  line-height: 1.1;
}

.description {
  text-align: center;
  margin: 0;
  color: var(--color-text-muted);
  font-size: 14px;
}

.back-link {
  justify-self: start;
  min-height: 36px;
  margin: 4px auto;
  padding: 0 12px;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-s);
  text-decoration: none;
  color: var(--color-text);
  background: rgba(106, 167, 255, 0.12);
  transition: border-color 0.22s ease, color 0.22s ease, background-color 0.22s ease;

  &:hover {
    border-color: rgba(106, 167, 255, 0.56);
    color: var(--color-accent);
    background: rgba(106, 167, 255, 0.18);
  }
}
</style>
