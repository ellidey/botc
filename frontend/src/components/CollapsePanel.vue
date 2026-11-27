<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'

defineProps({ open: Boolean })
const content = ref(null)
const height = ref(0)
let observer

onMounted(() => {
  observer = new ResizeObserver(() => {
    height.value = content.value?.getBoundingClientRect().height ?? 0
  })
  observer.observe(content.value)
  height.value = content.value.getBoundingClientRect().height
})

onBeforeUnmount(() => observer?.disconnect())
</script>

<template>
  <div class="collapse-panel" :class="{ 'is-expanded': open }" :style="{ height: open ? `${height}px` : '0px' }" :inert="!open" :aria-hidden="!open">
    <div ref="content" class="collapse-panel-content"><slot /></div>
  </div>
</template>
