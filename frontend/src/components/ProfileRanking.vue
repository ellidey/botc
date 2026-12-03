<script setup>
import { RouterLink } from 'vue-router'
import Token from '@/components/Token.vue'

const props = defineProps({
  title: String,
  rows: Array,
  played: Number,
  tokens: Boolean,
})

function details(row) {
  const share = props.played ? 100 * row.total / props.played : 0
  return `Партий: ${row.total} · ${share.toLocaleString('ru', { maximumFractionDigits: 1 })}% от сыгранных`
}
</script>

<template>
  <section class="ranking">
    <h3>{{ title }}</h3>
    <ul v-if="rows.length" :class="{ tokens }">
      <li v-for="row in rows" :key="row.id ?? row.label">
        <Token v-if="tokens" :arc-label="row.label" :image-src="row.image || ''"
          :aria-label="row.label" :tooltip="details(row)" />
        <component v-else :is="row.id ? RouterLink : 'span'" class="scenario" tabindex="0"
          :to="row.id ? { name: 'scenario-detail', params: { id: row.id } } : undefined">
          {{ row.label }}
          <small role="tooltip">{{ details(row) }}</small>
        </component>
      </li>
    </ul>
    <p v-else>Пока нет завершённых партий с такими данными.</p>
  </section>
</template>

<style scoped>
.ranking {
  min-width: 0;
  padding: 18px;
  border-radius: 16px;
  background: var(--tile);
}
h3 { margin: 0 0 16px; }
ul {
  list-style: none;
  padding: 0;
  margin: 0;
  display: grid;
  gap: 8px;
}
.tokens {
  --token-size: clamp(66px, 6vw, 90px);
  display: flex;
  flex-wrap: wrap;
}
.scenario {
  color: inherit;
  text-decoration: none;
  transition: background-color 150ms ease;
  display: block;
  position: relative;
  padding: 8px 12px;
  background: var(--tile);
  border-radius: 10px;
}
a.scenario:hover, a.scenario:focus-visible {
  background: rgba(var(--color-accent-rgb), .12);
}
small {
  display: none;
  position: absolute;
  bottom: 100%;
  left: 0;
  z-index: 1;
  background: var(--color-surface);
  border-radius: 9px;
  padding: 8px 12px;
  box-shadow: var(--ui-modal-shadow);
}
.scenario:hover small, .scenario:focus small { display: block; }
</style>
