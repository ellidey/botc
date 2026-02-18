<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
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
})

const emit = defineEmits(['click'])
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

<style scoped lang="scss">
.token {
  --token-color: 184, 184, 184;
  &.townsfolk {
    --token-color: 77, 144, 255;
  }
  &.outsider {
    --token-color: 74, 220, 255;
  }
  &.minion {
    --token-color: 255, 163, 71;
  }
  &.demon {
    --token-color: 255, 87, 87;
  }

  width: var(--token-size);
  height: var(--token-size);
  position: relative;
  flex: 0 0 auto;
  overflow: visible;
  padding: 0;
  appearance: none;
  cursor: pointer;
  border-radius: 50%;
  border: 2px solid rgba(106, 167, 255, 0.15);
  box-shadow:
    inset 0 0 0 1px rgba(0, 0, 0, 0.35),
    0 4px 12px rgba(0, 0, 0, 0.22);
  background-color: rgba(106, 167, 255, 0.08);
  background-position: center;
  background-size: cover;
  background-repeat: no-repeat;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  transition: border-color 0.2s ease, transform 0.2s ease, box-shadow 0.2s ease;

  &:hover {
    border-color: rgba(var(--token-color), 0.9);
    transform: translateY(-1px);
  }

  &.is-selected {
    border-color: rgba(var(--token-color), 0.5);
    &:hover {
      border-color: rgba(var(--token-color), 0.9);
    }
  }

  &:focus-visible {
    outline: 2px solid rgba(106, 167, 255, 0.7);
    outline-offset: 2px;
  }
}

.token-role-icon {
  width: 90%;
  height: 90%;
  border-radius: 50%;
  transform: translateY(-8%);
  background-position: center;
  background-size: contain;
  background-repeat: no-repeat;
  filter: drop-shadow(0 1px 2px rgba(0, 0, 0, 0.55));
  pointer-events: none;
}

.token-role-arc {
  position: absolute;
  left: 0;
  bottom: -48%;
  width: 100%;
  height: 100%;
  overflow: visible;
  pointer-events: none;
}

.token-role-arc text {
  fill: #f5f7fb;
  font-size: 13px;
  font-weight: 700;
  letter-spacing: 0;
  text-anchor: middle;
  paint-order: stroke;
  stroke: rgba(7, 10, 14, 0.9);
  stroke-width: 1.8px;
}

.token-tooltip {
  position: fixed;
  z-index: 650;
  padding: 10px 12px;
  border: 1px solid var(--color-border);
  border-radius: 8px;
  background: rgba(11, 16, 22, 0.97);
  box-shadow: var(--shadow-soft);
  color: var(--color-text);
  font-size: 12px;
  line-height: 1.4;
  text-align: left;
  pointer-events: none;
  white-space: normal;
  overflow-wrap: anywhere;
}

.token-tooltip.is-top {
  transform: translate(-50%, -100%);
}

.token-tooltip.is-bottom {
  transform: translate(-50%, 0);
}

.token-tooltip::after {
  content: '';
  position: absolute;
  left: 50%;
  width: 10px;
  height: 10px;
  background: rgba(11, 16, 22, 0.97);
  border: 1px solid var(--color-border);
  transform: translateX(-50%) rotate(45deg);
}

.token-tooltip.is-top::after {
  bottom: -6px;
  border-top: 0;
  border-left: 0;
}

.token-tooltip.is-bottom::after {
  top: -6px;
  border-right: 0;
  border-bottom: 0;
}

.token-tooltip-fade-enter-active,
.token-tooltip-fade-leave-active {
  transition: opacity 0.16s ease;
}

.token-tooltip-fade-enter-from,
.token-tooltip-fade-leave-to {
  opacity: 0;
}

</style>
