<script setup>
defineProps({
  double: Boolean,
})

const handPath = 'M288 32c0-17.7-14.3-32-32-32s-32 14.3-32 32l0 208c0 8.8-7.2 16-16 16s-16-7.2-16-16l0-176c0-17.7-14.3-32-32-32s-32 14.3-32 32l0 272c0 1.5 0 3.1 .1 4.6L67.6 283c-16-15.2-41.3-14.6-56.6 1.4S-3.6 325.7 12.4 341L124.8 448c43.1 41.1 100.4 64 160 64l19.2 0c97.2 0 176-78.8 176-176l0-208c0-17.7-14.3-32-32-32s-32 14.3-32 32l0 112c0 8.8-7.2 16-16 16s-16-7.2-16-16l0-176c0-17.7-14.3-32-32-32s-32 14.3-32 32l0 176c0 8.8-7.2 16-16 16s-16-7.2-16-16l0-208z'
</script>

<template>
  <svg
    class="svg-inline--fa fa-hand emote-icon"
    :class="{ 'is-double': double }"
    data-prefix="fas"
    data-icon="hand"
    role="img"
    :viewBox="double ? '0 0 1088 512' : '0 0 512 512'"
    fill="currentColor"
    aria-hidden="true"
  >
    <path :d="handPath" :transform="double ? 'translate(512 0) scale(-1 1)' : undefined" />
    <path v-if="double" :d="handPath" transform="translate(576 0)" />
  </svg>
</template>
