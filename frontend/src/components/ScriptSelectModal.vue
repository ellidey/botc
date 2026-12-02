<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import ScriptVersionSelect from '@/components/ScriptVersionSelect.vue'

const props = defineProps({
  scripts: {
    type: Array,
    default: () => [],
  },
  favoriteScripts: {
    type: Array,
    default: () => [],
  },
  currentScriptId: {
    type: Number,
    default: null,
  },
  currentScriptVersionId: {
    type: Number,
    default: null,
  },
  loading: {
    type: Boolean,
    default: false,
  },
  submitting: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['close', 'select-script'])
const activeTab = ref('standard')
const searchTerm = ref('')
const currentPage = ref(1)
const versionSelections = ref({})
const pageSize = 8
const modalBody = ref(null)
const scriptList = computed(() => Array.isArray(props.scripts) ? props.scripts : [])
const favoriteScriptList = computed(() => Array.isArray(props.favoriteScripts) ? props.favoriteScripts : [])
const displayedScripts = computed(() => activeTab.value === 'favorites' ? favoriteScriptList.value : scriptList.value)
const filteredScripts = computed(() => {
  const query = searchTerm.value.trim().toLocaleLowerCase('ru')
  if (!query) return displayedScripts.value

  return displayedScripts.value.filter((script) => [script.name, script.description]
    .filter(Boolean)
    .join(' ')
    .toLocaleLowerCase('ru')
    .includes(query))
})
const pageCount = computed(() => Math.ceil(filteredScripts.value.length / pageSize))
const pagedScripts = computed(() => {
  const start = (currentPage.value - 1) * pageSize
  return filteredScripts.value.slice(start, start + pageSize)
})

watch([activeTab, searchTerm, currentPage], ([tab, query], [previousTab, previousQuery]) => {
  if (tab !== previousTab || query !== previousQuery) currentPage.value = 1
  if (modalBody.value) modalBody.value.scrollTop = 0
})

watch(activeTab, (tab) => {
  if (tab === 'standard') searchTerm.value = ''
})

function closeModal() {
  emit('close')
}

function handleEscape(event) {
  if (event.key === 'Escape') {
    closeModal()
  }
}

function selectedVersionId(script) {
  if (versionSelections.value[script.id]) return Number(versionSelections.value[script.id])
  const versions = Array.isArray(script?.versions) ? script.versions : []
  if (!versions.length) return null
  if (Number(props.currentScriptId) === Number(script.id)) {
    const current = versions.find((version) => Number(version.id) === Number(props.currentScriptVersionId))
    if (current) return Number(current.id)
  }
  return Number(versions[0].id)
}

function isCurrentSelection(script) {
  return Number(props.currentScriptId) === Number(script.id)
    && Number(selectedVersionId(script) ?? 0) === Number(props.currentScriptVersionId ?? 0)
}

function updateVersionSelection(script, versionId) {
  versionSelections.value = { ...versionSelections.value, [script.id]: Number(versionId) }
}

function selectScript(script) {
  if (props.submitting) {
    return
  }

  emit('select-script', { scriptId: Number(script.id), versionId: selectedVersionId(script) })
}

function handleImageError(event) {
  const element = event?.target
  if (!(element instanceof HTMLImageElement)) {
    return
  }

  const fallback = '/images/scripts/default.png'
  if (!element.src.endsWith(fallback)) {
    element.src = fallback
    return
  }

  element.style.display = 'none'
}

function scriptTitleStyle(script) {
  const color = typeof script?.color === 'string' ? script.color.trim() : ''
  if (!color) {
    return undefined
  }

  return {
    '--script-title-gradient': `linear-gradient(92deg, var(--color-text) 0%, ${color} 100%)`,
  }
}

onMounted(() => {
  window.addEventListener('keydown', handleEscape)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleEscape)
})
</script>

<template>
  <div class="script-select-modal-backdrop" @click.self="closeModal">
    <section class="script-select-modal" role="dialog" aria-modal="true" aria-label="Выбор сценария">
      <header class="script-select-modal-header">
        <div class="script-select-modal-heading">
          <h3>Набор</h3>
          <p>Выберите сценарий для текущей комнаты.</p>
        </div>

        <button type="button" class="script-select-modal-close" aria-label="Закрыть" @click="closeModal">
          <i class="ri-close-line" aria-hidden="true"></i>
        </button>
      </header>

      <div v-if="!loading && favoriteScriptList.length" class="script-select-modal-controls">
        <nav v-if="favoriteScriptList?.length" class="script-select-tabs" aria-label="Категории наборов">
          <button
            type="button"
            :class="{ 'is-active': activeTab === 'standard' }"
            :aria-pressed="activeTab === 'standard'"
            @click="activeTab = 'standard'"
          >
            Стандартные
          </button>
          <button
            type="button"
            :class="{ 'is-active': activeTab === 'favorites' }"
            :aria-pressed="activeTab === 'favorites'"
            @click="activeTab = 'favorites'"
          >
            Избранное <span>{{ favoriteScriptList?.length ?? 0 }}</span>
          </button>
        </nav>

        <label v-if="activeTab === 'favorites'" class="script-select-search">
          <i class="ri-search-line" aria-hidden="true"></i>
          <input v-model="searchTerm" type="search" placeholder="Поиск наборов" aria-label="Поиск наборов">
          <button
            v-if="searchTerm"
            type="button"
            class="script-select-search-clear"
            aria-label="Очистить поиск"
            @click="searchTerm = ''"
          >
            <i class="ri-close-line" aria-hidden="true"></i>
          </button>
        </label>
      </div>

      <div ref="modalBody" class="script-select-modal-body">
        <div v-if="loading" class="script-select-modal-state" role="status" aria-live="polite">
          <i class="ri-loader-4-line is-spinning" aria-hidden="true"></i>
          <span>Загружаем сценарии...</span>
        </div>

        <template v-else>
          <Transition name="script-select-tab" mode="out-in">
            <div :key="activeTab" class="script-select-tab-panel">
              <div v-if="!filteredScripts.length" class="script-select-modal-state">
                <i :class="activeTab === 'favorites' ? 'ri-heart-line' : 'ri-scroll-to-bottom-line'" aria-hidden="true"></i>
                <span>{{ searchTerm ? 'По этому запросу наборы не найдены.' : activeTab === 'favorites' ? 'В избранном пока нет наборов.' : 'Сценарии не найдены.' }}</span>
              </div>

              <ul v-else class="script-select-list" :class="{ 'is-favorites': activeTab === 'favorites' }">
                <li v-for="script in pagedScripts" :key="script.id" class="script-select-item">
                  <div class="script-select-card" :class="{ 'is-active': isCurrentSelection(script), 'has-versions': script.versions?.length > 1 }">
                    <button
                      type="button"
                      class="script-select-button"
                      :class="{ 'is-active': isCurrentSelection(script) }"
                      :disabled="submitting"
                      @click="selectScript(script)"
                    >
                      <span class="script-select-icon" aria-hidden="true">
                        <img v-if="script.image" :src="script.image" :alt="script.name" @error="handleImageError" />
                        <i v-else class="ri-ghost-2-line"></i>
                      </span>
                      <span class="script-select-meta">
                        <strong :style="scriptTitleStyle(script)">{{ script.name }}</strong>
                        <p v-if="script.description" class="script-select-description">{{ script.description }}</p>
                        <small v-if="isCurrentSelection(script)">Текущий сценарий<span v-if="script.versions?.length > 1"> · версия {{ script.versions?.find((item) => Number(item.id) === Number(currentScriptVersionId))?.version ?? '—' }}</span></small>
                        <small v-else>Выбрать сценарий</small>
                      </span>
                      <span class="script-select-tail" aria-hidden="true">
                        <i v-if="isCurrentSelection(script)" class="ri-check-line"></i>
                        <i v-else class="ri-arrow-right-s-line"></i>
                      </span>
                    </button>
                    <div v-if="script.versions?.length > 1" class="script-select-card-version">
                      <a
                        class="script-select-open-detail"
                        :href="`/scenarios/${script.id}`"
                        target="_blank"
                        rel="noopener noreferrer"
                        @click.stop
                      >
                        Просмотр сценария <i class="ri-arrow-up-right-line" aria-hidden="true"></i>
                      </a>
                      <ScriptVersionSelect
                        compact
                        :versions="script.versions"
                        :model-value="selectedVersionId(script)"
                        :disabled="submitting"
                        @update:model-value="updateVersionSelection(script, $event)"
                      />
                    </div>
                  </div>
                </li>
              </ul>

            </div>
          </Transition>
        </template>
      </div>

      <footer v-if="!loading && pageCount > 1" class="script-select-modal-footer">
        <nav class="script-select-pagination" aria-label="Страницы наборов">
          <button
            type="button"
            aria-label="Предыдущая страница наборов"
            :disabled="currentPage === 1"
            @click="currentPage--"
          >
            <i class="ri-arrow-left-s-line" aria-hidden="true"></i>
          </button>
          <button
            v-for="pageNumber in pageCount"
            :key="pageNumber"
            type="button"
            :aria-label="`Страница ${pageNumber}`"
            :aria-current="currentPage === pageNumber ? 'page' : undefined"
            :class="{ 'is-active': currentPage === pageNumber }"
            @click="currentPage = pageNumber"
          >
            {{ pageNumber }}
          </button>
          <button
            type="button"
            aria-label="Следующая страница наборов"
            :disabled="currentPage === pageCount"
            @click="currentPage++"
          >
            <i class="ri-arrow-right-s-line" aria-hidden="true"></i>
          </button>
        </nav>
      </footer>
    </section>
  </div>
</template>

<style scoped lang="scss" src="@/assets/scss/components/script-select-modal.scss"></style>
