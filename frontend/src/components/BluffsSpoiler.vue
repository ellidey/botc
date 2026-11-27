<script setup>
import CollapsePanel from '@/components/CollapsePanel.vue'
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
    <button class="spoiler-head spoiler-head-button" :aria-expanded="open" type="button" @click="$emit('toggle')">
      <h2 class="spoiler-title">
        <i class="ri-ghost-2-line" aria-hidden="true"></i>
        Блефы
      </h2>
    </button>

    <CollapsePanel :open="open">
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
    </CollapsePanel>
  </section>
</template>

<style scoped lang="scss" src="@/assets/scss/components/bluffs-spoiler.scss"></style>






