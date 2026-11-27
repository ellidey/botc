<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import apiClient from '@/lib/api'
import { resolveBundledRoleImage, resolveRoleImage } from '@/lib/roleImages'
import { useAuthStore } from '@/stores/auth'

const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()
const script = ref(null)
const loading = ref(true)
const errorMessage = ref('')
const deleteDialogOpen = ref(false)
const deleting = ref(false)
const deleteError = ref('')
const defaultHeader = '/images/scripts/default-header.png'

const teamInfo = {
  townsfolk: { label: 'Горожане', icon: 'ri-sun-line' },
  outsider: { label: 'Изгои', icon: 'ri-compass-3-line' },
  minion: { label: 'Приспешники', icon: 'ri-bug-line' },
  demon: { label: 'Демоны', icon: 'ri-skull-line' },
  traveller: { label: 'Путники', icon: 'ri-road-map-line' },
  traveler: { label: 'Путники', icon: 'ri-road-map-line' },
  fabled: { label: 'Легенды', icon: 'ri-sparkling-line' },
}

const detailGroups = computed(() => {
  const scriptJson = Array.isArray(script.value?.json) ? script.value.json : []
  const metadata = scriptJson.find((entry) => entry && typeof entry === 'object' && entry.id === '_meta')
  const bootleggerRules = Array.isArray(metadata?.bootlegger)
    ? metadata.bootlegger.map((rule) => String(rule || '').trim()).filter(Boolean)
    : []
  const roles = scriptJson
    .filter((entry) => entry && typeof entry === 'object' && entry.team)
    .map((role) => role.id === 'bootlegger' && bootleggerRules.length
      ? { ...role, bootleggerRules }
      : role)

  return Object.entries(teamInfo)
    .filter(([team], index, entries) => entries.findIndex(([candidate]) => teamInfo[candidate].label === teamInfo[team].label) === index)
    .map(([team, info]) => ({
      team,
      ...info,
      roles: roles.filter((role) => role.team === team || (team === 'traveller' && role.team === 'traveler')),
    }))
    .filter((group) => group.roles.length)
})

const totalRoles = computed(() => detailGroups.value.reduce((total, group) => total + group.roles.length, 0))
const isOwner = computed(() => Boolean(
  script.value?.creator?.id
  && authStore.user?.id
  && Number(script.value.creator.id) === Number(authStore.user.id),
))

function displayDate(value) {
  if (!value) return ''
  const date = new Date(value)
  return Number.isNaN(date.getTime())
    ? ''
    : new Intl.DateTimeFormat('ru', { day: 'numeric', month: 'long', year: 'numeric' }).format(date)
}

function extractError(error) {
  const validationErrors = error?.response?.data?.errors
  if (validationErrors && typeof validationErrors === 'object') {
    const first = Object.values(validationErrors).find((messages) => Array.isArray(messages) && messages.length)
    if (first) return first[0]
  }

  return error?.response?.data?.message || error?.message || 'Не удалось загрузить сценарий.'
}

async function loadScript() {
  loading.value = true
  errorMessage.value = ''

  try {
    const { data } = await apiClient.get(`/scripts/${route.params.id}`)
    const result = data?.data
    if (!result) throw new Error('Сценарий не найден.')

    script.value = {
      ...result,
      image: String(result.image || result.cover_image || defaultHeader),
      coverImage: String(result.cover_image || result.image || defaultHeader),
      json: Array.isArray(result.json) ? result.json : [],
      rolesCount: Number(result.roles_count || 0),
    }
  } catch (error) {
    script.value = null
    errorMessage.value = extractError(error)
  } finally {
    loading.value = false
  }
}

function downloadScript() {
  if (!script.value?.json.length) return

  const file = new Blob([JSON.stringify(script.value.json, null, 2)], { type: 'application/json' })
  const url = URL.createObjectURL(file)
  const link = document.createElement('a')
  link.href = url
  link.download = `${script.value.name.replace(/[^\p{L}\p{N}-]+/gu, '-').replace(/^-|-$/g, '') || 'script'}.json`
  document.body.append(link)
  link.click()
  link.remove()
  URL.revokeObjectURL(url)
}

async function deleteScript() {
  if (!isOwner.value || deleting.value) return

  deleting.value = true
  deleteError.value = ''

  try {
    await apiClient.delete(`/scripts/${script.value.id}`)
    deleteDialogOpen.value = false
    await router.push({ name: 'scenarios' })
  } catch (error) {
    deleteError.value = error?.response?.data?.message || 'Не удалось удалить сценарий.'
  } finally {
    deleting.value = false
  }
}

function roleImage(role) {
  return resolveRoleImage(role)
}

function handleRoleImageError(event, role) {
  const fallback = resolveBundledRoleImage(role)
  if (fallback && event.target.src !== new URL(fallback, window.location.href).href) {
    event.target.src = fallback
    return
  }

  event.target.style.visibility = 'hidden'
}

onMounted(loadScript)
watch(() => route.params.id, loadScript)
</script>

<template>
  <main class="scenario-detail-page">
    <div class="scenario-detail-shell">
      <RouterLink class="scenario-detail-back" :to="{ name: 'scenarios' }">
        <i class="ri-arrow-left-line" aria-hidden="true"></i>
        Все сценарии
      </RouterLink>

      <div v-if="loading" class="scenario-detail-state">
        <i class="ri-loader-4-line is-spinning" aria-hidden="true"></i>
        Загружаем сценарий…
      </div>
      <section v-else-if="errorMessage" class="scenario-detail-state is-error" role="alert">
        <i class="ri-error-warning-line" aria-hidden="true"></i>
        <strong>{{ errorMessage }}</strong>
        <RouterLink :to="{ name: 'scenarios' }">Вернуться к каталогу</RouterLink>
      </section>

      <template v-else-if="script">
        <header class="scenario-detail-hero">
          <img class="scenario-detail-cover" :src="script.coverImage" alt="" @error="$event.target.src = defaultHeader">
          <div class="scenario-detail-cover-shade"></div>
          <div class="scenario-detail-hero-content">
            <span class="scenario-detail-kicker">{{ script.is_community ? 'Сценарий сообщества' : 'Базовый набор' }}</span>
            <h1>{{ script.name }}</h1>
            <p class="scenario-detail-author">
              <i class="ri-user-3-line" aria-hidden="true"></i>
              {{ script.creator?.name || 'Midnight Tower' }}
              <template v-if="displayDate(script.created_at)"> · {{ displayDate(script.created_at) }}</template>
            </p>
            <p v-if="script.description" class="scenario-detail-summary">{{ script.description }}</p>
            <div class="scenario-detail-hero-actions">
              <button class="scenario-detail-download" type="button" :disabled="!script.json.length" @click="downloadScript">
                <i class="ri-download-2-line" aria-hidden="true"></i>
                Скачать JSON
              </button>
              <span><i class="ri-shapes-line" aria-hidden="true"></i>{{ totalRoles }} ролей</span>
            </div>
            <div v-if="isOwner" class="scenario-owner-actions">
              <RouterLink class="scenario-owner-edit" :to="{ name: 'scenario-edit', params: { id: script.id } }">
                <i class="ri-edit-line" aria-hidden="true"></i> Редактировать
              </RouterLink>
              <button class="scenario-owner-delete" type="button" @click="deleteDialogOpen = true">
                <i class="ri-delete-bin-line" aria-hidden="true"></i> Удалить
              </button>
            </div>
          </div>
        </header>

        <div v-if="detailGroups.length" class="scenario-detail-groups">
          <section v-for="group in detailGroups" :key="group.team" class="scenario-role-group" :class="{ 'is-fabled': group.team === 'fabled' }">
            <header class="scenario-role-group-heading">
              <span class="scenario-role-group-icon"><i :class="group.icon" aria-hidden="true"></i></span>
              <h2>{{ group.label }}</h2>
              <span class="scenario-role-group-count">{{ group.roles.length }}</span>
            </header>
            <div class="scenario-role-grid">
              <article v-for="role in group.roles" :key="role.id" class="scenario-role-card">
                <img v-if="roleImage(role)" class="scenario-role-image" :src="roleImage(role)" :alt="''" loading="lazy" @error="handleRoleImageError($event, role)">
                <span v-else class="scenario-role-image is-placeholder"><i :class="group.icon" aria-hidden="true"></i></span>
                <div class="scenario-role-copy">
                  <h3>{{ role.name }}</h3>
                  <p>{{ role.ability || 'Способность не указана' }}</p>
                </div>
                <aside v-if="role.bootleggerRules?.length" class="scenario-bootlegger-rules">
                  <div class="scenario-bootlegger-rules-heading">
                    <i class="ri-quill-pen-line" aria-hidden="true"></i>
                    <strong>Правила этого сценария</strong>
                  </div>
                  <ol>
                    <li v-for="(rule, index) in role.bootleggerRules" :key="`${index}-${rule}`">{{ rule }}</li>
                  </ol>
                </aside>
              </article>
            </div>
          </section>
        </div>
        <div v-else class="scenario-detail-state">В этом сценарии пока нет ролей.</div>
      </template>
    </div>

    <Transition name="scenario-delete">
      <div v-if="deleteDialogOpen" class="scenario-delete-backdrop" @click.self="deleteDialogOpen = false">
        <section class="scenario-delete-dialog" role="dialog" aria-modal="true" aria-labelledby="scenario-delete-title">
          <span class="scenario-delete-icon"><i class="ri-delete-bin-line" aria-hidden="true"></i></span>
          <h2 id="scenario-delete-title">Удалить сценарий?</h2>
          <p>«{{ script?.name }}» будет удалён из каталога. Это действие нельзя отменить.</p>
          <p v-if="deleteError" class="scenario-delete-error" role="alert">{{ deleteError }}</p>
          <footer>
            <button type="button" class="scenario-delete-cancel" :disabled="deleting" @click="deleteDialogOpen = false">Отмена</button>
            <button type="button" class="scenario-delete-confirm" :disabled="deleting" @click="deleteScript">
              {{ deleting ? 'Удаляем…' : 'Удалить сценарий' }}
            </button>
          </footer>
        </section>
      </div>
    </Transition>
  </main>
</template>

<style scoped lang="scss" src="@/assets/scss/pages/scenario-detail.scss"></style>
