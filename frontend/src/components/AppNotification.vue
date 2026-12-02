<script setup>
import { onMounted, onBeforeUnmount } from 'vue'

const props = defineProps({
  message: { type: String, required: true },
  title: String,
  icon: String,
  error: Boolean,
  duration: { type: Number, default: 10000 },
})
const emit = defineEmits(['close'])
let timer
onMounted(() => {
  timer = setTimeout(() => emit('close'), props.duration)
})
onBeforeUnmount(() => clearTimeout(timer))
</script>

<template>
  <Teleport to="#app-notifications">
    <article :class="{ error }" :style="{ '--duration': duration + 'ms' }" :role="error ? 'alert' : 'status'">
      <button class="dismiss" type="button" aria-label="Закрыть уведомление" @click="emit('close')">×</button>
      <strong v-if="title"><i v-if="icon" :class="icon" aria-hidden="true"></i> {{ title }}</strong>
      <p>{{ message }}</p>
      <div v-if="$slots.actions" class="actions"><slot name="actions" /></div>
      <slot />
      <span class="notice-time" aria-hidden="true"></span>
    </article>
  </Teleport>
</template>

<style scoped>
:global(#app-notifications) {
  position: fixed;
  bottom: max(18px, env(safe-area-inset-bottom));
  right: max(18px, env(safe-area-inset-right));
  z-index: 1200;
  width: min(310px, calc(100vw - 36px));
  display: grid;
  gap: 8px;
  color: var(--color-text);
}
article.error {
  --notice-color: var(--color-danger);
}
article {
  position: relative;
  padding: 14px;
  border-radius: 14px;
  overflow: hidden;
  background: var(--color-surface);
  border: 1px solid rgba(var(--color-border-rgb), .65);
  backdrop-filter: blur(20px);
  box-shadow: 0 4px 18px #0002;
  font-size: 13px;
}
strong {
  display: block;
  padding-right: 26px;
  overflow-wrap: anywhere;
  font-size: 14px;
}
p {
  margin: 4px 20px 6px 0;
  line-height: 1.4;
  color: var(--color-text-muted);
}
.actions {
  display: flex;
  gap: 6px;
}
article :deep(button) {
  border: 0;
  border-radius: 8px;
  padding: 7px 10px;
  background: var(--ui-inset);
  color: inherit;
  font: inherit;
  cursor: pointer;
  transition: background 150ms ease;
}
article :deep(button):hover {
  background: rgba(var(--color-accent-rgb), 0.18);
}
article :deep(button):disabled {
  opacity: 0.5;
}
article .dismiss {
  position: absolute;
  right: 7px;
  top: 7px;
  padding: 3px 8px;
  background: transparent;
  font-size: 20px;
}

.notice-time {
  position: absolute;
  inset: auto 0 0;
  height: 3px;
  background: var(--notice-color, var(--color-accent));
  transform-origin: left;
  animation: notice-countdown var(--duration) linear forwards;
}
@keyframes notice-countdown {
  from { transform: scaleX(1); }
  to { transform: scaleX(0); }
}
</style>
