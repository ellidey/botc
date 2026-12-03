<script setup>
import { ref, watch } from 'vue'

const props = defineProps({
  track: { type: Object, required: true },
  audio: Boolean,
  muted: Boolean,
})
const element = ref(null)

watch([element, () => props.track], ([target, track], _, cleanup) => {
  if (!target) return
  track.attach(target)
  target.muted = !props.audio || props.muted
  cleanup(() => track.detach(target))
})
</script>

<template>
  <audio v-if="audio" ref="element" autoplay :muted="muted" />
  <video v-else ref="element" class="table-camera-feed" autoplay playsinline muted />
</template>

<style scoped>
.table-camera-feed {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: cover;
  pointer-events: none;
}
</style>
