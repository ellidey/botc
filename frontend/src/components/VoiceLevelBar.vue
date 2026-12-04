<script setup>
import { computed } from 'vue'

const props = defineProps({
  level: { type: Number, default: 0 },
  atTop: Boolean,
})

const meterStyle = computed(() => {
  const level = Math.min(1, Math.max(0, props.level || 0))
  return {
    '--voice-inset': `${(1 - level) * 50}%`,
    '--voice-intensity': level,
  }
})
</script>

<template>
  <div
    class="voice-meter"
    :class="{ 'is-speaking': level > 0, 'is-at-top': atTop }"
    :style="meterStyle"
    aria-hidden="true"
  >
    <span class="voice-meter-light"></span>
  </div>
</template>

<style scoped>
.voice-meter {
  position: absolute;
  inset: 0;
  z-index: 3;
  overflow: hidden;
  border-radius: inherit;
  pointer-events: none;
  opacity: 0;
  transition: opacity 240ms ease-out;
}

.voice-meter.is-speaking {
  opacity: 1;
  transition-duration: 80ms;
}

.voice-meter-light {
  position: absolute;
  inset: 0;
  border-radius: inherit;
  clip-path: inset(0 var(--voice-inset));
  background: radial-gradient(ellipse 66% 24% at 50% 108%, rgb(47 220 189 / 54%), transparent);
  transition: clip-path 160ms ease-out;
}

.voice-meter-light::before {
  content: '';
  position: absolute;
  inset: 0;
  border: 3px solid transparent;
  border-radius: inherit;
  background: linear-gradient(90deg, #51c7df, #68edc7 32%, #d7fff1 50%, #68edc7 68%, #51c7df) border-box;
  mask: linear-gradient(#000 0 0) padding-box, linear-gradient(#000 0 0);
  mask-composite: exclude;
}

.voice-meter.is-at-top .voice-meter-light {
  transform: scaleY(-1);
}

.voice-meter-light {
  mask-image: linear-gradient(to top, black 5px, transparent 26%);
}

.voice-meter-light::after {
  content: '';
  position: absolute;
  inset: auto 0 0;
  height: 7px;
  opacity: calc(.25 + var(--voice-intensity) * .55);
  background: repeating-linear-gradient(90deg, transparent 0 4px, rgb(255 255 255 / 70%) 4px 5px);
  mask-image: linear-gradient(to top, black, transparent);
}

@media (prefers-reduced-motion: reduce) {
  .voice-meter,
  .voice-meter-light {
    transition: none;
  }
}
</style>
