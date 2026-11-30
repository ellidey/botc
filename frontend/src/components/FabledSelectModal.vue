<script setup>
import AnimatedContent from '@/components/AnimatedContent.vue'
import { computed, ref, watch } from 'vue'
import Token from '@/components/Token.vue'

const props = defineProps({
  legends: {
    type: Array,
    default: () => [],
  },
  selectedLegendIds: {
    type: Array,
    default: () => [],
  },
  bootleggerRules: { type: Array, default: () => [] },
  submitting: {
    type: Boolean,
    default: false,
  },
  modalTitle: {
    type: String,
    default: 'Выбор легенд',
  },
})

const emit = defineEmits(['close', 'toggle-legend'])
const activeTab = ref('storyteller')

const groupedLegends = computed(() => {
  const sourceLegends = Array.isArray(props.legends) ? props.legends : []

  return {
    storyteller: sourceLegends.filter((legend) => String(legend?.type ?? '').trim() === 'storyteller'),
    chronicler: sourceLegends.filter((legend) => String(legend?.type ?? '').trim() === 'chronicler'),
  }
})

const visibleLegends = computed(() => groupedLegends.value[activeTab.value] ?? [])

watch(
  groupedLegends,
  (nextGroups) => {
    if ((nextGroups[activeTab.value] ?? []).length > 0) {
      return
    }

    activeTab.value = (nextGroups.storyteller?.length ?? 0) > 0 ? 'storyteller' : 'chronicler'
  },
  { immediate: true },
)

function isLegendSelected(legendId) {
  return props.selectedLegendIds.includes(Number(legendId))
}

function handleToggleLegend(legendId) {
  if (props.submitting) {
    return
  }

  emit('toggle-legend', legendId)
}

function legendTooltip(legend) {
  const description = String(legend?.description ?? '').trim()
  const imagePath = String(legend?.image ?? '').split('?')[0].split('/').pop()?.toLowerCase() ?? ''
  const name = String(legend?.name ?? '').trim().toLocaleLowerCase('ru')
  const isBootlegger = imagePath.startsWith('bootlegger.') || ['контрабандист', 'бутлегер'].includes(name)
  const rules = isBootlegger
    ? props.bootleggerRules.map((rule) => String(rule ?? '').trim()).filter(Boolean)
    : []
  if (!rules.length) return description

  const scenarioRules = `Правила этого сценария:\n${rules.map((rule) => `• ${rule}`).join('\n')}`
  return [description, scenarioRules].filter(Boolean).join('\n\n')
}
</script>

<template>
  <div class="fabled-modal-backdrop" @click.self="emit('close')">
    <section class="fabled-modal" role="dialog" aria-modal="true" :aria-label="modalTitle">
      <header class="fabled-modal-header">
        <h3>{{ modalTitle }}</h3>
        <button class="fabled-modal-close" type="button" aria-label="Закрыть выбор легенд" @click="emit('close')">
          <i class="ri-close-line" aria-hidden="true"></i>
        </button>
      </header>

      <div class="fabled-modal-tabs ui-tabs" role="tablist" aria-label="Категории легенд">
        <button
          class="fabled-modal-tab ui-tab"
          type="button"
          role="tab"
          :class="{ 'is-active': activeTab === 'storyteller' }"
          :aria-selected="activeTab === 'storyteller'"
          :disabled="submitting"
          @click="activeTab = 'storyteller'"
        >
          Сказочники
        </button>
        <button
          class="fabled-modal-tab ui-tab"
          type="button"
          role="tab"
          :class="{ 'is-active': activeTab === 'chronicler' }"
          :aria-selected="activeTab === 'chronicler'"
          :disabled="submitting"
          @click="activeTab = 'chronicler'"
        >
          Летописцы
        </button>
      </div>

      <div class="fabled-modal-body">
        <AnimatedContent :content-key="activeTab">
          <ul class="fabled-token-grid">
            <li v-for="legend in visibleLegends" :key="legend.id">
              <div class="fabled-token-button" :class="{ 'is-selected': isLegendSelected(legend.id) }">
                <Token
                  class="fabled-token-control"
                  team="fabled"
                  :aria-label="`Выбрать легенду ${legend.name}`"
                  :image-src="legend.image"
                  :arc-label="legend.name"
                  :tooltip="legendTooltip(legend)"
                  :selected="isLegendSelected(legend.id)"
                  @click="handleToggleLegend(legend.id)"
                />
              </div>
            </li>
          </ul>
        </AnimatedContent>
      </div>
    </section>
  </div>
</template>

<style scoped lang="scss" src="@/assets/scss/components/fabled-select-modal.scss"></style>
