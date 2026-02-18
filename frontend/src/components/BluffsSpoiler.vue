<script setup>
import Token from '@/components/Token.vue'

const props = defineProps({
  open: {
    type: Boolean,
    default: false,
  },
  slots: {
    type: Array,
    default: () => [],
  },
})

defineEmits(['toggle', 'select-slot'])
</script>

<template>
  <section class="side-spoiler bluffs-spoiler" :class="{ 'is-open': open }">
    <button class="spoiler-head spoiler-head-button" type="button" @click="$emit('toggle')">
      <h2 class="spoiler-title">
        <i class="ri-ghost-2-line" aria-hidden="true"></i>
        Блефы
      </h2>
    </button>

    <div class="spoiler-body">
      <div class="bluff-orbs" aria-label="Слоты блефов">
        <div v-for="slot in props.slots" :key="`bluff-slot-${slot.index}`" class="bluff-slot">
          <Token
            :aria-label="slot.ariaLabel"
            :image-src="slot.imageSrc"
            :arc-label="slot.arcLabel"
            :tooltip="slot.tooltip"
            :team="slot.team"
            :selected="slot.selected"
            @click="$emit('select-slot', slot.index)"
          />
        </div>
      </div>
    </div>
  </section>
</template>

<style scoped lang="scss">
.side-spoiler {
  position: relative;
  width: 100%;
  min-height: 50px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-m);
  background: rgba(17, 22, 29, 0.96);
  box-shadow: var(--shadow-soft);
  overflow: hidden;
  z-index: 70;
  display: flex;
  flex-direction: column;
}

.bluffs-spoiler {
  flex: 0 0 auto;
  min-height: 50px;
  height: auto;
  max-height: none;
}

.spoiler-head {
  min-height: 50px;
  padding: 9px 8px;
  border-bottom: 1px solid var(--color-border);
  display: flex;
  align-items: center;
  justify-content: flex-start;
  gap: 8px;
}

.spoiler-head-button {
  width: 100%;
  border: 0;
  background: transparent;
  color: var(--color-text);
  text-align: left;
  cursor: pointer;
  transition: background-color 0.22s ease;

  &:hover {
    background: rgba(255, 255, 255, 0.02);
  }

  &:focus-visible {
    outline: 1px solid rgba(106, 167, 255, 0.7);
    outline-offset: -1px;
  }
}

.spoiler-title {
  margin: 0;
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-size: 14px;
  font-weight: 600;
  white-space: nowrap;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  transition: opacity 0.26s ease, transform 0.32s ease;

  i {
    color: var(--color-accent);
  }
}

.spoiler-body {
  flex: 0 0 auto;
  min-height: 0;
  overflow: hidden;
  padding: 8px;
  opacity: 1;
  transform: translateX(0);
  max-height: none;
  transition:
    max-height 0.34s cubic-bezier(0.22, 1, 0.36, 1),
    opacity 0.26s ease,
    transform 0.34s cubic-bezier(0.22, 1, 0.36, 1),
    padding 0.26s ease;
}

.bluffs-spoiler:not(.is-open) .spoiler-body {
  max-height: 0;
  padding-top: 0;
  padding-bottom: 0;
  opacity: 0;
  transform: translateY(-6px);
  pointer-events: none;
  overflow: hidden;
}

.bluffs-spoiler:not(.is-open) .spoiler-head {
  border-bottom-color: transparent;
}

.bluffs-spoiler:not(.is-open) {
  height: 50px;
  max-height: 50px;
}

.bluff-orbs {
  --token-size: clamp(72px, 7.2vw, 96px);
  display: flex;
  justify-content: center;
  align-items: center;
  flex-wrap: nowrap;
  gap: 12px;
}

.bluff-slot {
  min-width: 0;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0;
}
</style>
