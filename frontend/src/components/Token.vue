<script setup>
import { computed, onBeforeUnmount, onMounted, ref, useAttrs } from 'vue'
import tokenImage from '@/assets/image/token.png'

const props = defineProps({
  ariaLabel: {
    type: String,
    default: 'Токен',
  },
  team: {
    type: String,
    default: 'townsfolk'
  },
  imageSrc: {
    type: String,
    default: '',
  },
  arcLabel: {
    type: String,
    default: '',
  },
  tooltip: {
    type: String,
    default: '',
  },
  selected: {
    type: Boolean,
    default: false,
  },
  orderLabel: {
    type: [String, Number],
    default: '',
  },
})

const emit = defineEmits(['click'])
const attrs = useAttrs()
const arcPathId = `token-arc-${Math.random().toString(36).slice(2, 10)}`
const tooltipId = `token-tooltip-${Math.random().toString(36).slice(2, 10)}`
const tokenElement = ref(null)
const tooltipVisible = ref(false)
const tooltipPosition = ref({
  left: 0,
  top: 0,
  maxWidth: 320,
  placement: 'top',
})
const hasTooltip = computed(() => Boolean(props.tooltip && props.tooltip.trim().length))
const normalizedOrderLabel = computed(() => String(props.orderLabel ?? '').trim())
const hasOrderLabel = computed(() => normalizedOrderLabel.value.length > 0)

function updateTooltipPosition() {
  const element = tokenElement.value
  if (!element) return

  const rect = element.getBoundingClientRect()
  const viewportWidth = window.innerWidth
  const viewportHeight = window.innerHeight
  const margin = 12
  const maxWidth = Math.min(340, viewportWidth - margin * 2)

  let placement = 'top'
  if (rect.top < 150 && rect.bottom + 150 < viewportHeight) {
    placement = 'bottom'
  }

  const left = Math.min(Math.max(rect.left + rect.width / 2, margin + 20), viewportWidth - margin - 20)
  const top = placement === 'top' ? rect.top - 10 : rect.bottom + 10

  tooltipPosition.value = {
    left,
    top,
    maxWidth,
    placement,
  }
}

function showTooltip() {
  if (!hasTooltip.value) return
  updateTooltipPosition()
  tooltipVisible.value = true
}

function hideTooltip() {
  tooltipVisible.value = false
}

function handleClick() {
  hideTooltip()
  emit('click')
}

function handleViewportChange() {
  if (!tooltipVisible.value) return
  updateTooltipPosition()
}

onMounted(() => {
  window.addEventListener('resize', handleViewportChange)
  window.addEventListener('scroll', handleViewportChange, true)
})

onBeforeUnmount(() => {
  window.removeEventListener('resize', handleViewportChange)
  window.removeEventListener('scroll', handleViewportChange, true)
})
</script>

<template>
  <button
    ref="tokenElement"
    v-bind="attrs"
    class="token"
    :class="{ 'is-selected': selected, [team]: true }"
    type="button"
    :style="{ backgroundImage: `url(${tokenImage})` }"
    :aria-label="ariaLabel"
    :aria-describedby="hasTooltip ? tooltipId : undefined"
    @mouseenter="showTooltip"
    @mouseleave="hideTooltip"
    @focus="showTooltip"
    @blur="hideTooltip"
    @click="handleClick"
  >
    <span v-if="hasOrderLabel" class="token-order-badge" aria-hidden="true">{{ normalizedOrderLabel }}</span>
    <span v-if="imageSrc" class="token-role-icon" :style="{ backgroundImage: `url(${imageSrc})` }" aria-hidden="true"></span>

    <svg v-if="arcLabel" class="token-role-arc" viewBox="0 0 100 116" aria-hidden="true">
      <path :id="arcPathId" d="M -4 0 A 1 1 0 0 0 102 0" fill="none"></path>
      <text :class="{ 'is-long': arcLabel.length > 12, 'is-very-long': arcLabel.length > 16 }">
        <textPath :href="`#${arcPathId}`" startOffset="50%">{{ arcLabel }}</textPath>
      </text>
    </svg>
  </button>

  <Teleport to="body">
    <transition name="token-tooltip-fade">
      <div
        v-if="tooltipVisible && hasTooltip"
        :id="tooltipId"
        class="token-tooltip"
        :class="`is-${tooltipPosition.placement}`"
        :style="{
          left: `${tooltipPosition.left}px`,
          top: `${tooltipPosition.top}px`,
          maxWidth: `${tooltipPosition.maxWidth}px`,
        }"
        role="tooltip"
      >
        {{ tooltip }}
      </div>
    </transition>
  </Teleport>
</template>

<style scoped lang="scss" src="@/assets/scss/components/token.scss"></style>






