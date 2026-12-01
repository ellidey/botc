<script setup>
defineProps({
  hints: { type: Array, default: () => [] },
})
</script>

<template>
  <ul v-if="hints.length" class="night-info-hints" aria-label="Подсказки рассказчику">
    <li v-for="hint in hints" :key="hint.id" class="night-info-hint" :class="`is-${hint.tone}`">
      <i :class="hint.tone === 'warning' ? 'ri-error-warning-line' : 'ri-information-line'" aria-hidden="true"></i>
      <div>
        <strong>{{ hint.title }}</strong>
        <span>{{ hint.detail }}</span>
      </div>
    </li>
  </ul>
</template>

<style scoped lang="scss">
.night-info-hints {
  display: grid;
  gap: 5px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.night-info-hint {
  --hint-rgb: var(--color-accent-rgb);
  display: flex;
  align-items: flex-start;
  gap: 8px;
  padding: 7px 10px;
  border-radius: 9px;
  background: rgba(var(--hint-rgb), 0.13);
  color: var(--color-text);
  font-size: 13px;
  line-height: 1.4;

  &.is-warning {
    --hint-rgb: 220, 153, 55;
  }

  i {
    flex: none;
    color: color-mix(in srgb, rgb(var(--hint-rgb)) 65%, var(--color-text));
    font-size: 16px;
    line-height: 1.15;
  }

  strong {
    margin-inline-end: 7px;
    font-weight: 650;
  }
}
</style>
