<script setup>
import CollapsePanel from '@/components/CollapsePanel.vue'
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import Token from '@/components/Token.vue'

const props = defineProps({
  open: {
    type: Boolean,
    default: false,
  },
  legends: {
    type: Array,
    default: () => [],
  },
  canManage: {
    type: Boolean,
    default: false,
  },
  submitting: {
    type: Boolean,
    default: false,
  },
  dealableLegendIds: {
    type: Array,
    default: () => [],
  },
  canDealRoles: {
    type: Boolean,
    default: false,
  },
  voteLegendId: {
    type: Number,
    default: null,
  },
  canStartVote: Boolean,
})

const emit = defineEmits(['toggle', 'open-picker', 'remove-legend', 'deal-roles', 'start-vote'])

const spoilerElement = ref(null)
const legendMenuElement = ref(null)
const activeLegendMenuId = ref(null)
const activeLegendMenuStyle = ref({})
const activeLegendTriggerElement = ref(null)

function hideLegendMenuUntilPositioned() {
  activeLegendMenuStyle.value = {
    left: '-9999px',
    top: '-9999px',
    visibility: 'hidden',
  }
}

function setLegendMenuElement(element) {
  legendMenuElement.value = element instanceof HTMLElement ? element : null
}

function closeLegendMenu() {
  activeLegendMenuId.value = null
  activeLegendMenuStyle.value = {}
  activeLegendTriggerElement.value = null
  legendMenuElement.value = null
}

function handleDocumentPointerDown(event) {
  if (!activeLegendMenuId.value) {
    return
  }

  const rootElement = spoilerElement.value
  if (rootElement instanceof HTMLElement && rootElement.contains(event.target)) {
    return
  }

  const menuElement = legendMenuElement.value
  if (menuElement instanceof HTMLElement && menuElement.contains(event.target)) {
    return
  }

  closeLegendMenu()
}

function updateLegendMenuPosition() {
  if (typeof window === 'undefined') {
    return
  }

  const triggerElement = activeLegendTriggerElement.value
  const menuElement = legendMenuElement.value
  if (!(triggerElement instanceof HTMLElement) || !(menuElement instanceof HTMLElement)) {
    return
  }

  const triggerRect = triggerElement.getBoundingClientRect()
  const menuRect = { width: menuElement.offsetWidth, height: menuElement.offsetHeight }
  const viewportWidth = window.innerWidth || document.documentElement?.clientWidth || 0
  const viewportHeight = window.innerHeight || document.documentElement?.clientHeight || 0
  const gutter = 8
  const offset = 14

  const centeredLeft = triggerRect.left + (triggerRect.width / 2) - (menuRect.width / 2)
  let left = Math.max(gutter, Math.min(centeredLeft, viewportWidth - menuRect.width - gutter))
  let top = triggerRect.bottom + offset

  const fitsBelow = top + menuRect.height <= viewportHeight - gutter
  if (!fitsBelow) {
    const rightLeft = triggerRect.right + offset
    const fitsRight = rightLeft + menuRect.width <= viewportWidth - gutter

    if (fitsRight) {
      left = rightLeft
      top = Math.max(gutter, Math.min(triggerRect.top, viewportHeight - menuRect.height - gutter))
    } else {
      const leftSide = triggerRect.left - menuRect.width - offset
      const fitsLeft = leftSide >= gutter

      if (fitsLeft) {
        left = leftSide
        top = Math.max(gutter, Math.min(triggerRect.top, viewportHeight - menuRect.height - gutter))
      } else {
        const topAbove = triggerRect.top - menuRect.height - offset
        top = topAbove >= gutter
          ? topAbove
          : Math.max(gutter, viewportHeight - menuRect.height - gutter)
      }
    }
  }

  activeLegendMenuStyle.value = {
    left: `${Math.round(left)}px`,
    top: `${Math.round(top)}px`,
    visibility: 'visible',
  }
}

function scheduleLegendMenuPositionUpdate() {
  void nextTick(() => {
    updateLegendMenuPosition()
  })
}

function handleViewportChange() {
  if (!activeLegendMenuId.value) {
    return
  }

  updateLegendMenuPosition()
}

function openLegendMenu(legendId, event) {
  if (!props.canManage || props.submitting) {
    return
  }

  const normalizedLegendId = Number(legendId)
  if (!Number.isInteger(normalizedLegendId) || normalizedLegendId < 1) {
    return
  }

  if (activeLegendMenuId.value === normalizedLegendId) {
    closeLegendMenu()
    return
  }

  const triggerElement = event?.currentTarget instanceof HTMLElement
    ? event.currentTarget.closest('.legend-token-item') ?? event.currentTarget
    : event?.target instanceof HTMLElement
      ? event.target.closest('.legend-token-item')
      : null

  if (!(triggerElement instanceof HTMLElement)) {
    return
  }

  hideLegendMenuUntilPositioned()
  activeLegendTriggerElement.value = triggerElement
  activeLegendMenuId.value = normalizedLegendId
  scheduleLegendMenuPositionUpdate()
}

function handleRemoveLegend(legendId) {
  if (!props.canManage || props.submitting) {
    return
  }

  emit('remove-legend', legendId)
  closeLegendMenu()
}

function handleStartVote() {
  if (!props.canManage || props.submitting || !props.canStartVote) return

  closeLegendMenu()
  emit('start-vote')
}

function canShowDealRolesAction(legendId) {
  const normalizedLegendId = Number(legendId)
  if (!Number.isInteger(normalizedLegendId) || normalizedLegendId < 1) {
    return false
  }

  return props.dealableLegendIds.some((value) => Number(value) === normalizedLegendId)
}

function handleDealRoles(legendId) {
  if (!props.canManage || props.submitting || !props.canDealRoles) {
    return
  }

  emit('deal-roles', legendId)
  closeLegendMenu()
}

watch(
  () => props.legends.map((legend) => Number(legend?.id ?? 0)).filter((legendId) => legendId > 0).join(','),
  (legendIdsKey) => {
    if (!legendIdsKey) {
      closeLegendMenu()
      return
    }

    const normalizedActiveLegendId = Number(activeLegendMenuId.value ?? 0)
    if (normalizedActiveLegendId < 1) {
      return
    }

    const visibleLegendIds = new Set(
      legendIdsKey
        .split(',')
        .map((value) => Number(value))
        .filter((value) => Number.isInteger(value) && value > 0),
    )

    if (!visibleLegendIds.has(normalizedActiveLegendId)) {
      closeLegendMenu()
      return
    }

    scheduleLegendMenuPositionUpdate()
  },
)

watch(
  () => props.open,
  (isOpen) => {
    if (!isOpen) {
      closeLegendMenu()
    }
  },
)

onMounted(() => {
  document.addEventListener('pointerdown', handleDocumentPointerDown)
  window.addEventListener('resize', handleViewportChange)
  window.addEventListener('scroll', handleViewportChange, true)
})

onBeforeUnmount(() => {
  document.removeEventListener('pointerdown', handleDocumentPointerDown)
  window.removeEventListener('resize', handleViewportChange)
  window.removeEventListener('scroll', handleViewportChange, true)
})
</script>

<template>
  <section ref="spoilerElement" class="side-spoiler legends-spoiler" :class="{ 'is-open': open }">
    <button class="spoiler-head spoiler-head-button" :aria-expanded="open" type="button" @click="$emit('toggle')">
      <h2 class="spoiler-title">
        <i class="ri-book-marked-line" aria-hidden="true"></i>
        Легенды
      </h2>
    </button>

    <CollapsePanel :open="open">
      <div class="spoiler-body">
        <div class="legends-grid" :class="{ 'is-centered': !canManage }" aria-label="Выбранные легенды">
          <div
            v-for="legend in legends"
            :key="legend.id"
            class="legend-token-item"
            @contextmenu.prevent="openLegendMenu(legend.id, $event)"
          >
            <Token
              class="legend-token-button"
              team="fabled"
              :aria-label="legend.ariaLabel"
              :image-src="legend.imageSrc"
              :arc-label="legend.arcLabel"
              :tooltip="legend.tooltip"
              :selected="legend.selected"
              @click="openLegendMenu(legend.id, $event)"
            />

            <Teleport to="body">
              <Transition name="context-menu">
                <div
                  v-if="canManage && activeLegendMenuId === legend.id"
                  :key="legend.id"
                  :ref="setLegendMenuElement"
                  class="legend-context-menu"
                  :style="activeLegendMenuStyle"
                  role="menu"
                  @click.stop
                >
                  <button
                    v-if="canShowDealRolesAction(legend.id)"
                    class="legend-context-action legend-context-action--deal"
                    type="button"
                    role="menuitem"
                    :disabled="submitting || !canDealRoles"
                    @click.stop="handleDealRoles(legend.id)"
                  >
                    <i class="ri-send-plane-2-line" aria-hidden="true"></i>
                    <span>Раздать роли</span>
                  </button>
                  <button
                    v-if="legend.id === voteLegendId"
                    class="legend-context-action legend-context-action--deal"
                    type="button"
                    role="menuitem"
                    :disabled="submitting || !canStartVote"
                    @click.stop="handleStartVote"
                  >
                    <i class="ri-checkbox-circle-line" aria-hidden="true"></i>
                    <span>Начать голосование</span>
                  </button>
                  <button
                    class="legend-context-action legend-context-action--remove"
                    type="button"
                    role="menuitem"
                    :disabled="submitting"
                    @click.stop="handleRemoveLegend(legend.id)"
                  >
                    <i class="ri-close-circle-line" aria-hidden="true"></i>
                    <span>Убрать</span>
                  </button>
                </div>
              </Transition>
            </Teleport>
          </div>

          <button
            v-if="canManage"
            type="button"
            class="legend-add-button"
            aria-label="Выбрать легенды"
            :disabled="submitting"
            @click="$emit('open-picker')"
          >
            <i class="ri-add-line" aria-hidden="true"></i>
          </button>
        </div>
      </div>
    </CollapsePanel>
  </section>
</template>

<style scoped lang="scss" src="@/assets/scss/components/legends-spoiler.scss"></style>
