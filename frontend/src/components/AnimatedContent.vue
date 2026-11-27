<script setup>
import { ref } from 'vue'

defineProps({ contentKey: { type: [String, Number], required: true } })
const container = ref(null)

function lockHeight(element) {
  container.value.style.height = `${element.getBoundingClientRect().height}px`
}

function resize(element) {
  container.value.style.height = `${element.getBoundingClientRect().height}px`
}

function releaseHeight() {
  container.value.style.height = ''
}
</script>

<template>
  <div ref="container" class="animated-content">
    <Transition name="tab-content" mode="out-in" @before-leave="lockHeight" @enter="resize" @after-enter="releaseHeight" @enter-cancelled="releaseHeight">
      <div :key="contentKey" class="animated-content-pane"><slot /></div>
    </Transition>
  </div>
</template>
