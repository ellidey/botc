<script setup>
import { detectScriptMode, importStorageKey, loadScriptCatalog } from '@/features/scripts/scriptImport'
import ChoiceMenu from '@/components/ChoiceMenu.vue'
const createOptions = [
  { value: 'standard', label: 'Стандартный сценарий' },
  { value: 'advanced', label: 'Авторский сценарий' },
  { value: 'json', label: 'Загрузить JSON' },
]
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import apiClient from '@/lib/api'
import { useAuthStore } from '@/stores/auth'
import heroImage from '@/assets/image/landing/role-cards.png'

const defaultScriptHeader = '/images/scripts/default-header.png'

const router = useRouter()
const authStore = useAuthStore()

const scripts = ref([])
const favoriteScriptIds = ref(new Set())
const loading = ref(true)
const errorMessage = ref('')
const search = ref('')
const category = ref('all')
const currentPage = ref(1)
const pageSize = 12
const sortBy = ref('newest')
const sortMenuOpen = ref(false)
const sortMenuRef = ref(null)
const isAuthenticated = computed(() => authStore.isAuthenticated)

const filters = computed(() => [
  { id: 'all', label: 'Все сценарии' },
  { id: 'official', label: 'Официальные' },
  { id: 'builds', label: 'Базовые' },
  { id: 'custom', label: 'Авторские' },
  ...(isAuthenticated.value ? [{ id: 'mine', label: 'Мои сценарии' }] : []),
  ...(isAuthenticated.value ? [{ id: 'favorites', label: 'Избранное' }] : []),
])

const sortOptions = [
  { id: 'newest', label: 'Сначала новые' },
  { id: 'name', label: 'По названию' },
  { id: 'roles', label: 'Больше ролей' },
  { id: 'discussed', label: 'По обсуждаемым' },
  { id: 'likes', label: 'По лайкам' },
  { id: 'favorites', label: 'По избранным' },
]

const filteredScripts = computed(() => {
  const term = search.value.trim().toLocaleLowerCase('ru')
  const filtered = scripts.value.filter((script) => {
    if (category.value === 'favorites' && !favoriteScriptIds.value.has(script.id)) return false
    if (category.value === 'mine' && Number(script.creator?.id) !== Number(authStore.user?.id)) return false
    if (category.value === 'official' && script.isCommunity) return false
    if (category.value === 'custom' && (!script.isCommunity || !script.isAdvanced)) return false
    if (category.value === 'builds' && (!script.isCommunity || script.isAdvanced)) return false

    const text = [script.name, script.description, script.creator?.name]
      .filter(Boolean)
      .join(' ')
      .toLocaleLowerCase('ru')

    return !term || text.includes(term)
  })

  return filtered.sort((left, right) => {
    if (sortBy.value === 'name') return left.name.localeCompare(right.name, 'ru')
    if (sortBy.value === 'roles') return right.rolesCount - left.rolesCount
    if (sortBy.value === 'discussed') return right.commentsCount - left.commentsCount
    if (sortBy.value === 'likes') return right.likesCount - left.likesCount
    if (sortBy.value === 'favorites') return right.favoritesCount - left.favoritesCount
    return new Date(right.createdAt || 0) - new Date(left.createdAt || 0)
  })
})

const communityCount = computed(() => scripts.value.filter((script) => script.isCommunity).length)
const pageCount = computed(() => Math.ceil(filteredScripts.value.length / pageSize))
const pagedScripts = computed(() => {
  const start = (currentPage.value - 1) * pageSize
  return filteredScripts.value.slice(start, start + pageSize)
})
const currentSortLabel = computed(() => sortOptions.find((option) => option.id === sortBy.value)?.label || sortOptions[0].label)
const filterCounts = computed(() => ({
  all: scripts.value.length,
  official: scripts.value.filter((script) => !script.isCommunity).length,
  custom: scripts.value.filter((script) => script.isCommunity && script.isAdvanced).length,
  builds: scripts.value.filter((script) => script.isCommunity && !script.isAdvanced).length,
  favorites: favoriteScriptIds.value.size,
  mine: scripts.value.filter((script) => Number(script.creator?.id) === Number(authStore.user?.id)).length,
}))

watch([search, category, sortBy], () => {
  currentPage.value = 1
})

function normalizeScript(script) {
  const teams = script?.team_counts && typeof script.team_counts === 'object' ? script.team_counts : {}

  return {
    id: Number(script?.id),
    name: String(script?.name || 'Без названия'),
    description: String(script?.description || ''),
    image: String(script?.image || script?.cover_image || ''),
    coverImage: String(script?.cover_image || script?.image || defaultScriptHeader),
    color: String(script?.color || ''),
    isCommunity: Boolean(script?.is_community),
    creator: script?.creator || null,
    rolesCount: Number(script?.roles_count || 0),
    likesCount: Number(script?.likes_count || 0),
    commentsCount: Number(script?.comments_count || 0),
    favoritesCount: Number(script?.favorites_count || 0),
    isAdvanced: script.editor_mode === 'advanced',
    teamCounts: teams,
    createdAt: String(script?.created_at || ''),
    versions: Array.isArray(script?.versions) ? script.versions : [],
    latestVersion: Array.isArray(script?.versions) ? script.versions[0] || null : null,
    json: Array.isArray(script?.json) ? script.json : [],
  }
}

function errorFrom(error, fallback) {
  const errors = error?.response?.data?.errors
  if (errors && typeof errors === 'object') {
    const first = Object.values(errors).find((messages) => Array.isArray(messages) && messages.length)
    if (first) return first[0]
  }

  return error?.response?.data?.message || error?.message || fallback
}

async function fetchScripts() {
  loading.value = true
  errorMessage.value = ''

  try {
    const { data } = await apiClient.get('/scripts', { params: { _t: Date.now() } })
    scripts.value = (Array.isArray(data?.data) ? data.data : []).map(normalizeScript)
    favoriteScriptIds.value = new Set()
    if (isAuthenticated.value) {
      try {
        const favoritesResponse = await apiClient.get('/me/favorite-scripts')
        const ids = favoritesResponse?.data?.data?.script_ids
        favoriteScriptIds.value = new Set(Array.isArray(ids) ? ids.map(Number) : [])
      } catch {
        favoriteScriptIds.value = new Set()
      }
    }
  } catch (error) {
    errorMessage.value = errorFrom(error, 'Не удалось загрузить сценарии.')
    scripts.value = []
    favoriteScriptIds.value = new Set()
  } finally {
    loading.value = false
  }
}

const importDialog = ref(null)
const importFile = ref(null)
const importError = ref('')
const importing = ref(false)

async function acceptImport() {
  if (!importFile.value || importing.value) return
  importing.value = true
  importError.value = ''
  try {
    const json = JSON.parse((await importFile.value.text()).replace(/^\uFEFF/, ''))
    const mode = detectScriptMode(json, await loadScriptCatalog())
    const id = crypto.getRandomValues(new Uint32Array(2)).join('-')
    sessionStorage.setItem(importStorageKey, JSON.stringify({ id, json }))
    await router.push({ name: 'scenario-create', params: { mode: mode === 'advanced' ? mode : '' }, query: { import: id } })
  } catch (error) {
    importError.value = error instanceof SyntaxError ? 'Файл содержит некорректный JSON.'
      : error.name === 'QuotaExceededError' ? 'Файл слишком большой для локального черновика.'
      : error.message || 'Не удалось загрузить сценарий.'
  } finally {
    importing.value = false
  }
}

function selectImportFile(event) {
  importFile.value = event.target.files[0] || null
  importError.value = ''
}

function requestUpload(mode) {
  if (mode === 'json') {
    importDialog.value.querySelector('form').reset()
    importFile.value = null
    importError.value = ''
    importDialog.value.showModal()
    return
  }
  router.push({ name: 'scenario-create', params: { mode: mode === 'advanced' ? mode : '' } })
}

function toggleSortMenu() {
  sortMenuOpen.value = !sortMenuOpen.value
}

function selectSort(value) {
  sortBy.value = value
  sortMenuOpen.value = false
}

function handleDocumentPointer(event) {
  if (!sortMenuRef.value?.contains(event.target)) {
    sortMenuOpen.value = false
  }
}

function handleDocumentKeydown(event) {
  if (event.key === 'Escape') {
    sortMenuOpen.value = false
  }
}

onMounted(() => {
  fetchScripts()
  document.addEventListener('pointerdown', handleDocumentPointer)
  document.addEventListener('keydown', handleDocumentKeydown)
})

onBeforeUnmount(() => {
  document.removeEventListener('pointerdown', handleDocumentPointer)
  document.removeEventListener('keydown', handleDocumentKeydown)
})
</script>

<template>
  <section class="scenarios-page">
    <dialog ref="importDialog" class="scenario-import-dialog" aria-labelledby="scenario-import-title"
      @cancel="importing && $event.preventDefault()">
      <form @submit.prevent="acceptImport">
        <h2 id="scenario-import-title">Загрузить JSON</h2>
        <label class="import-file">
          <input type="file" accept=".json,application/json" :disabled="importing" @change="selectImportFile">
          <i class="import-file-icon" :class="importFile ? 'ri-file-code-line' : 'ri-folder-open-line'" aria-hidden="true"></i>
          <span>
            <strong>{{ importFile?.name || 'Выбрать файл' }}</strong>
            <small>{{ importFile ? 'Нажмите, чтобы заменить файл' : 'Сценарий в формате .json' }}</small>
          </span>
          <i class="ri-arrow-right-s-line" aria-hidden="true"></i>
        </label>
        <p v-if="importError" role="alert">
          <i class="ri-error-warning-line" aria-hidden="true"></i>
          {{ importError }}
        </p>
        <footer>
          <button type="button" :disabled="importing" @click="importDialog.close()">Отмена</button>
          <button type="submit" :disabled="!importFile || importing">{{ importing ? 'Открываем…' : 'Принять' }}</button>
        </footer>
      </form>
    </dialog>
    <div class="scenarios-shell">
      <header class="scenarios-hero">
        <div class="scenarios-hero-copy">
          <span class="scenarios-eyebrow"><i class="ri-book-open-line" aria-hidden="true"></i> Библиотека историй</span>
          <h1>Сценарии,<br><span>которые создаёт сообщество.</span></h1>
          <p>Знакомые миры и необычные сочетания ролей. Найди историю по душе или поделись своей.</p>
          <ChoiceMenu class="publish-menu" icon="ri-upload-2-line" label="Опубликовать сценарий" :options="createOptions" @choose="requestUpload" />
        </div>
        <div class="scenarios-hero-art" aria-hidden="true">
          <img :src="heroImage" alt="" class="scenario-hero-image">
          <span class="scenario-hero-caption">Каждая история начинается с выбора</span>
        </div>
      </header>

      <section class="scenario-library" aria-labelledby="scenario-library-title">
        <div class="scenario-library-heading">
          <div>
            <span class="scenarios-eyebrow">От классики до экспериментов</span>
            <h2 id="scenario-library-title">Каталог сценариев</h2>
            <p>Просматривай сценарии и знакомься с их составом перед игрой.</p>
          </div>
          <div class="scenario-library-count">
            <strong>{{ scripts.length }}</strong>
            <span>сценариев</span>
            <small>{{ communityCount }} от игроков</small>
          </div>
        </div>

        <div class="scenario-controls">
          <label class="scenario-search">
            <i class="ri-search-line" aria-hidden="true"></i>
            <input v-model="search" type="search" placeholder="Название, автор или описание" aria-label="Поиск сценариев">
          </label>
          <div ref="sortMenuRef" class="scenario-sort">
            <span class="scenario-sort-label">Сортировка</span>
            <button
              class="scenario-sort-trigger"
              type="button"
              aria-label="Сортировка сценариев"
              :aria-expanded="sortMenuOpen"
              aria-haspopup="listbox"
              @click="toggleSortMenu"
            >
              <span>{{ currentSortLabel }}</span>
              <i class="ri-arrow-down-s-line" aria-hidden="true"></i>
            </button>
            <Transition name="scenario-sort-menu">
              <div v-if="sortMenuOpen" class="scenario-sort-options" role="listbox" aria-label="Сортировка сценариев">
                <button
                  v-for="option in sortOptions"
                  :key="option.id"
                  type="button"
                  role="option"
                  :aria-selected="sortBy === option.id"
                  :class="{ 'is-selected': sortBy === option.id }"
                  @click="selectSort(option.id)"
                >
                  <span>{{ option.label }}</span>
                  <i v-if="sortBy === option.id" class="ri-check-line" aria-hidden="true"></i>
                </button>
              </div>
            </Transition>
          </div>
        </div>

        <nav class="scenario-filters" aria-label="Типы сценариев">
          <button
            v-for="filter in filters"
            :key="filter.id"
            type="button"
            :class="{ 'is-active': category === filter.id, 'is-pushed-right': filter.id === 'favorites' }"
            :aria-pressed="category === filter.id"
            @click="category = filter.id"
          >
            <span>{{ filter.label }}</span>
            <small>{{ filterCounts[filter.id] }}</small>
          </button>
        </nav>

        <div v-if="loading" class="scenario-state" role="status">
          <i class="ri-loader-4-line is-spinning" aria-hidden="true"></i>
          <span>Собираем истории…</span>
        </div>
        <div v-else-if="errorMessage" class="scenario-state is-error" role="alert">
          <i class="ri-error-warning-line" aria-hidden="true"></i>
          <span>{{ errorMessage }}</span>
          <button type="button" @click="fetchScripts">Попробовать снова</button>
        </div>
        <div v-else-if="filteredScripts.length" class="scenario-grid">
          <article v-for="(script, index) in pagedScripts" :key="script.id" class="scenario-card" :style="{ '--card-index': index }">
            <button class="scenario-card-art" type="button" :aria-label="`Открыть сценарий ${script.name}`" @click="router.push({ name: 'scenario-detail', params: { id: script.id } })">
              <img v-if="script.coverImage" :src="script.coverImage" :alt="''" loading="lazy">
              <span v-else class="scenario-art-fallback"><i class="ri-moon-clear-line" aria-hidden="true"></i></span>
              <span class="scenario-art-shade"></span>
              <span class="scenario-art-chip" :class="script.isCommunity ? 'is-community' : 'is-official'">
                {{ script.isCommunity ? 'От игроков' : 'Базовый набор' }}
              </span>
              <span v-if="script.isCommunity" class="scenario-card-social" aria-label="Оценки, обсуждение и избранное">
                <span :aria-label="`Лайки: ${script.likesCount}`"><i class="ri-heart-line" aria-hidden="true"></i>{{ script.likesCount }}</span>
                <span :aria-label="`Комментарии: ${script.commentsCount}`"><i class="ri-chat-3-line" aria-hidden="true"></i>{{ script.commentsCount }}</span>
                <span :aria-label="`В избранном: ${script.favoritesCount}`"><i class="ri-bookmark-line" aria-hidden="true"></i>{{ script.favoritesCount }}</span>
              </span>
            </button>

            <div class="scenario-card-body">
              <div class="scenario-card-heading">
                <h3>{{ script.name }}</h3>
                <span class="scenario-role-count"><i class="ri-shapes-line" aria-hidden="true"></i>{{ script.rolesCount }}</span>
              </div>
              <p class="scenario-description">{{ script.description || 'У этого сценария пока нет описания.' }}</p>
              <p v-if="script.isCommunity && script.versions.length > 1 && script.latestVersion" class="scenario-version-note">
                <i class="ri-history-line" aria-hidden="true"></i>
                <span>{{ script.latestVersion.change_note || (Number(script.latestVersion.version) === 1 ? 'Первая версия сценария' : 'Изменения не описаны') }}</span>
              </p>

              <div class="scenario-team-counts" aria-label="Роли по командам">
                <span v-if="script.teamCounts.townsfolk"><i class="ri-sun-line"></i>{{ script.teamCounts.townsfolk }}</span>
                <span v-if="script.teamCounts.outsider"><i class="ri-compass-3-line"></i>{{ script.teamCounts.outsider }}</span>
                <span v-if="script.teamCounts.minion"><i class="ri-bug-line" aria-hidden="true"></i>{{ script.teamCounts.minion }}</span>
                <span v-if="script.teamCounts.demon"><i class="ri-skull-line"></i>{{ script.teamCounts.demon }}</span>
              </div>

              <footer class="scenario-card-footer">
                <div class="scenario-author">
                  <img v-if="script.creator?.avatar" :src="script.creator.avatar" :alt="''" loading="lazy">
                  <span v-else class="scenario-author-avatar"><i class="ri-user-line" aria-hidden="true"></i></span>
                  <span><small>{{ script.isCommunity ? 'Автор' : 'Источник' }}</small><strong>{{ script.creator?.name || 'Midnight Tower' }}</strong></span>
                </div>
                <button type="button" class="scenario-details-link" @click="router.push({ name: 'scenario-detail', params: { id: script.id } })">
                  Подробнее <i class="ri-arrow-right-line" aria-hidden="true"></i>
                </button>
              </footer>
            </div>
          </article>
        </div>
        <div v-else class="scenario-state is-empty">
          <i class="ri-search-eye-line" aria-hidden="true"></i>
          <strong>{{ search ? 'Ничего не нашлось' : category === 'favorites' ? 'Избранное пока пусто' : 'Здесь пока тихо' }}</strong>
          <span>{{ search ? 'Попробуй изменить запрос или выбрать другой раздел.' : category === 'favorites' ? 'Добавляй понравившиеся сценарии в избранное, чтобы быстро находить их здесь.' : 'Поделись первым сценарием, который создало сообщество.' }}</span>
          <button v-if="search" type="button" @click="search = ''; category = 'all'">Сбросить фильтры</button>
          <button v-else-if="category === 'favorites'" type="button" class="scenario-empty-action" @click="category = 'all'">Все сценарии</button>
          <ChoiceMenu v-else class="publish-menu" icon="ri-upload-2-line" label="Опубликовать сценарий" :options="createOptions" @choose="requestUpload" />
        </div>

        <nav v-if="!loading && !errorMessage && pageCount > 1" class="scenario-pagination" aria-label="Страницы сценариев">
          <button type="button" aria-label="Предыдущая страница" :disabled="currentPage === 1" @click="currentPage--">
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
          <button type="button" aria-label="Следующая страница" :disabled="currentPage === pageCount" @click="currentPage++">
            <i class="ri-arrow-right-s-line" aria-hidden="true"></i>
          </button>
          <span>Показано {{ pagedScripts.length }} из {{ filteredScripts.length }}</span>
        </nav>
      </section>
    </div>

  </section>
</template>

<style scoped lang="scss" src="@/assets/scss/pages/scenarios.scss"></style>
