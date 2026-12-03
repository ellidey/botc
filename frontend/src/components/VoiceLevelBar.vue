<script setup>
defineProps({
  level: { type: Number, default: 0 },
})
</script>

<template>
  <div class="voice-level-bar" aria-hidden="true" :style="{ clipPath: `inset(0 ${(1 - level) * 50}%)` }"></div>
</template>

<style scoped>
.voice-level-bar {
  position: absolute;
  inset: 0;
  z-index: 3;
  pointer-events: none;
  border: 3px solid #54deac;
  border-radius: inherit;
  mask-image: linear-gradient(to top, black 4px, transparent min(24px, 30%));
  transition: clip-path 90ms linear;
}

@media (prefers-reduced-motion: reduce) {
  .voice-level-bar {
    transition: none;
  }
}
</style>
