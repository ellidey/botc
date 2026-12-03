<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import 'emoji-picker-element'
import russianEmojiI18n from 'emoji-picker-element/i18n/ru_RU'
import { orderedNightRoles } from '@/features/play/constants/nightOrder'
import apiClient from '@/lib/api'
import { resolveBundledRoleImage, resolveRoleImage } from '@/lib/roleImages'
import russianDjinnJinxes from '@/features/scripts/djinn-jinxes.ru.json'
import { useAuthStore } from '@/stores/auth'
import { useThemeStore } from '@/stores/theme'
import defaultAvatarImage from '@/assets/image/avatar.png'
import lightDefaultAvatarImage from '@/assets/image/avatar-white.png'
import ScriptVersionSelect from '@/components/ScriptVersionSelect.vue'

const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()
const themeStore = useThemeStore()
const script = ref(null)
const loading = ref(true)
const versionUpdating = ref(false)
const versionError = ref('')
const errorMessage = ref('')
const deleteDialogOpen = ref(false)
const deleting = ref(false)
const deleteError = ref('')
const isFavorite = ref(false)
const favoriteUpdating = ref(false)
const favoriteError = ref('')
const isLiked = ref(false)
const likeUpdating = ref(false)
const likeError = ref('')
const comments = ref([])
const commentsLoading = ref(false)
const commentsError = ref('')
const commentBody = ref('')
const commentSubmitting = ref(false)
const commentError = ref('')
const deletingCommentId = ref(null)
const emojiPickerOpen = ref(false)
const emojiPickerContainer = ref(null)
const commentTextarea = ref(null)
const emojiPickerElement = ref(null)
let activeEmojiPicker = null
const defaultHeader = '/images/scripts/default-header.png'
const defaultCommentAvatar = computed(() => (
  themeStore.activeTheme.mode === 'light' ? lightDefaultAvatarImage : defaultAvatarImage
))

function handleCommentAvatarError(event) {
  event.target.src = defaultCommentAvatar.value
}

function closeEmojiPickerOnOutsideClick(event) {
  const container = emojiPickerContainer.value
  const eventPath = event.composedPath?.() || []
  if (container && !eventPath.includes(container) && !container.contains(event.target)) {
    emojiPickerOpen.value = false
  }
}

function insertCommentEmoji(event) {
  const emoji = event.detail?.unicode
  if (!emoji) return

  const textarea = commentTextarea.value
  const current = commentBody.value
  const start = textarea?.selectionStart ?? current.length
  const end = textarea?.selectionEnd ?? current.length
  const updated = `${current.slice(0, start)}${emoji}${current.slice(end)}`
  if (updated.length > 2000) return

  commentBody.value = updated
  emojiPickerOpen.value = false
  nextTick(() => {
    textarea?.focus()
    const cursor = start + emoji.length
    textarea?.setSelectionRange(cursor, cursor)
  })
}

watch(emojiPickerOpen, async (isOpen) => {
  if (!isOpen) {
    activeEmojiPicker?.removeEventListener('emoji-click', insertCommentEmoji)
    activeEmojiPicker = null
    document.removeEventListener('pointerdown', closeEmojiPickerOnOutsideClick)
    return
  }

  await nextTick()
  document.addEventListener('pointerdown', closeEmojiPickerOnOutsideClick)
  const picker = emojiPickerElement.value
  if (!picker) return
  picker.locale = 'ru'
  picker.i18n = russianEmojiI18n
  picker.dataSource = 'https://cdn.jsdelivr.net/npm/emoji-picker-element-data@^1/ru/emojibase/data.json'
  picker.addEventListener('emoji-click', insertCommentEmoji)
  activeEmojiPicker = picker
})

onBeforeUnmount(() => {
  activeEmojiPicker?.removeEventListener('emoji-click', insertCommentEmoji)
  document.removeEventListener('pointerdown', closeEmojiPickerOnOutsideClick)
})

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
  const rolesById = new Map(roles.map((role) => [String(role.id || ''), role]))
  const displayRoles = roles.map((role) => {
    if (role.id === 'bootlegger' && bootleggerRules.length) return { ...role, bootleggerRules }
    if (role.id !== 'djinn' || !Array.isArray(role.djinn_rules)) return role

    return {
      ...role,
      djinnRules: role.djinn_rules.map((rule) => ({
        ...rule,
        reason: russianDjinnJinxes[`${rule.first_id}:${rule.second_id}`]
          || russianDjinnJinxes[`${rule.second_id}:${rule.first_id}`]
          || rule.reason,
        firstRole: rolesById.get(String(rule.first_id || '')),
        secondRole: rolesById.get(String(rule.second_id || '')),
      })),
    }
  })

  return Object.entries(teamInfo)
    .filter(([team], index, entries) => entries.findIndex(([candidate]) => teamInfo[candidate].label === teamInfo[team].label) === index)
    .map(([team, info]) => ({
      team,
      ...info,
      roles: displayRoles.filter((role) => role.team === team || (team === 'traveller' && role.team === 'traveler')),
    }))
    .filter((group) => group.roles.length)
})

const sections = { roles: 'Роли сценария', first: 'Первая ночь', other: 'Другие ночи' }
const section = ref('roles')
const nightRoles = computed(() => orderedNightRoles(
  (script.value?.json ?? []).filter(role => role?.team),
  section.value === 'first',
))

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

function displayCommentDate(value) {
  if (!value) return ''
  const date = new Date(value)
  return Number.isNaN(date.getTime())
    ? ''
    : new Intl.DateTimeFormat('ru', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }).format(date)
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
      versions: Array.isArray(result.versions) ? result.versions : [],
      likes_count: Number(result.likes_count || 0),
      comments_count: Number(result.comments_count || 0),
    }
    isLiked.value = Boolean(result.is_liked)
    isFavorite.value = false
    favoriteError.value = ''
    likeError.value = ''
    if (authStore.isAuthenticated && result.is_community) {
      try {
        const favoritesResponse = await apiClient.get('/me/favorite-scripts')
        const favoriteIds = favoritesResponse?.data?.data?.script_ids
        isFavorite.value = Array.isArray(favoriteIds)
          && favoriteIds.some((id) => Number(id) === Number(result.id))
      } catch {
        isFavorite.value = false
      }
    }

    commentsLoading.value = Boolean(result.is_community)
    commentsError.value = ''
    comments.value = []
    if (result.is_community) {
      try {
        const commentsResponse = await apiClient.get(`/scripts/${result.id}/comments`)
        if (String(route.params.id) === String(result.id)) {
          comments.value = Array.isArray(commentsResponse?.data?.data) ? commentsResponse.data.data : []
        }
      } catch (error) {
        commentsError.value = error?.response?.data?.message || 'Не удалось загрузить комментарии.'
      } finally {
        commentsLoading.value = false
      }
    }
  } catch (error) {
    script.value = null
    errorMessage.value = extractError(error)
  } finally {
    loading.value = false
  }
}

async function selectScriptVersion(version) {
  if (!script.value || versionUpdating.value || Number(version.id) === Number(script.value.version_id)) return

  versionUpdating.value = true
  versionError.value = ''
  try {
    const { data } = await apiClient.get(`/scripts/${script.value.id}`, { params: { version_id: version.id } })
    const result = data?.data
    if (!result) throw new Error('Не удалось загрузить эту версию сценария.')
    script.value = {
      ...script.value,
      ...result,
      image: String(result.image || result.cover_image || defaultHeader),
      coverImage: String(result.cover_image || result.image || defaultHeader),
      json: Array.isArray(result.json) ? result.json : [],
      rolesCount: Number(result.roles_count || 0),
      versions: Array.isArray(result.versions) ? result.versions : script.value.versions,
    }
  } catch (error) {
    versionError.value = extractError(error)
  } finally {
    versionUpdating.value = false
  }
}

async function toggleLike() {
  if (!script.value || !authStore.isAuthenticated || likeUpdating.value) return

  likeUpdating.value = true
  likeError.value = ''
  try {
    const response = isLiked.value
      ? await apiClient.delete(`/scripts/${script.value.id}/like`)
      : await apiClient.put(`/scripts/${script.value.id}/like`)
    const result = response?.data?.data
    isLiked.value = Boolean(result?.is_liked)
    script.value.likes_count = Number(result?.likes_count ?? script.value.likes_count)
  } catch (error) {
    likeError.value = error?.response?.data?.message || 'Не удалось обновить отметку «Нравится».'
  } finally {
    likeUpdating.value = false
  }
}

async function submitComment() {
  const body = commentBody.value.trim()
  if (!script.value || !authStore.isAuthenticated || !body || commentSubmitting.value) return

  commentSubmitting.value = true
  commentError.value = ''
  try {
    const { data } = await apiClient.post(`/scripts/${script.value.id}/comments`, { body })
    if (data?.data) comments.value.unshift(data.data)
    script.value.comments_count = Number(script.value.comments_count || 0) + 1
    commentBody.value = ''
  } catch (error) {
    commentError.value = error?.response?.data?.message || 'Не удалось добавить комментарий.'
  } finally {
    commentSubmitting.value = false
  }
}

async function deleteComment(comment) {
  if (!comment?.can_delete || deletingCommentId.value !== null) return

  deletingCommentId.value = Number(comment.id)
  try {
    await apiClient.delete(`/scripts/${script.value.id}/comments/${comment.id}`)
    comments.value = comments.value.filter((item) => Number(item.id) !== Number(comment.id))
    script.value.comments_count = Math.max(0, Number(script.value.comments_count || 0) - 1)
  } catch (error) {
    commentsError.value = error?.response?.data?.message || 'Не удалось удалить комментарий.'
  } finally {
    deletingCommentId.value = null
  }
}

async function toggleFavorite() {
  if (!script.value?.is_community || !authStore.isAuthenticated || favoriteUpdating.value) return

  favoriteUpdating.value = true
  favoriteError.value = ''
  try {
    if (isFavorite.value) {
      await apiClient.delete(`/scripts/${script.value.id}/favorite`)
    } else {
      await apiClient.put(`/scripts/${script.value.id}/favorite`)
    }
    isFavorite.value = !isFavorite.value
  } catch (error) {
    favoriteError.value = error?.response?.data?.message || 'Не удалось обновить избранное.'
  } finally {
    favoriteUpdating.value = false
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
          <div v-if="script.is_community" class="scenario-favorite-control">
            <button
              v-if="authStore.isAuthenticated"
              class="scenario-favorite-button"
              :class="{ 'is-active': isFavorite }"
              type="button"
              :disabled="favoriteUpdating"
              :aria-pressed="isFavorite"
              @click="toggleFavorite"
            >
              <i :class="isFavorite ? 'ri-heart-fill' : 'ri-heart-line'" aria-hidden="true"></i>
              {{ favoriteUpdating ? 'Сохраняем…' : isFavorite ? 'В избранном' : 'В избранное' }}
            </button>
            <RouterLink
              v-else
              class="scenario-favorite-button"
              :to="{ name: 'login', query: { redirect: route.fullPath } }"
            >
              <i class="ri-heart-line" aria-hidden="true"></i>
              Войти, чтобы добавить
            </RouterLink>
            <p v-if="favoriteError" class="scenario-favorite-error" role="alert">{{ favoriteError }}</p>
            <ScriptVersionSelect
              v-if="script.versions?.length > 1"
              :versions="script.versions"
              :model-value="script.version_id"
              :disabled="versionUpdating"
              @select="selectScriptVersion"
            />
          </div>
          <div class="scenario-detail-hero-content">
            <span class="scenario-detail-kicker">{{ script.is_community ? 'Сценарий сообщества' : 'Базовый набор' }}</span>
            <h1>{{ script.name }}</h1>
            <p class="scenario-detail-author">
              <i class="ri-user-3-line" aria-hidden="true"></i>
              <RouterLink v-if="script.creator?.id" :to="{ name: 'player-profile', params: { id: script.creator.id } }">{{ script.creator.name }}</RouterLink>
              <span v-else>Midnight Tower</span>
              <template v-if="displayDate(script.created_at)"> · {{ displayDate(script.created_at) }}</template>
            </p>
            <p v-if="script.description" class="scenario-detail-summary">{{ script.description }}</p>
            <div class="scenario-detail-hero-actions">
              <button class="scenario-detail-download" type="button" :disabled="!script.json.length" @click="downloadScript">
                <i class="ri-download-2-line" aria-hidden="true"></i>
                Скачать JSON
              </button>
              <button
                v-if="script.is_community && authStore.isAuthenticated"
                class="scenario-like-button"
                :class="{ 'is-active': isLiked }"
                type="button"
                :disabled="likeUpdating"
                :aria-pressed="isLiked"
                @click="toggleLike"
              >
                <i :class="isLiked ? 'ri-heart-fill' : 'ri-heart-line'" aria-hidden="true"></i>
                {{ likeUpdating ? 'Сохраняем…' : 'Нравится' }}
                <span>{{ script.likes_count }}</span>
              </button>
              <RouterLink
                v-else-if="script.is_community"
                class="scenario-like-button"
                :to="{ name: 'login', query: { redirect: route.fullPath } }"
              >
                <i class="ri-heart-line" aria-hidden="true"></i>
                Нравится <span>{{ script.likes_count }}</span>
              </RouterLink>
              <span><i class="ri-shapes-line" aria-hidden="true"></i>{{ totalRoles }} ролей</span>
            </div>
            <p v-if="script.is_community && likeError" class="scenario-social-error" role="alert">{{ likeError }}</p>
            <div v-if="isOwner" class="scenario-owner-actions">
              <RouterLink class="scenario-owner-edit" :to="{ name: 'scenario-edit', params: { id: script.id, mode: script.editor_mode === 'advanced' ? 'advanced' : '' } }">
                <i class="ri-edit-line" aria-hidden="true"></i> Редактировать
              </RouterLink>
              <button class="scenario-owner-delete" type="button" @click="deleteDialogOpen = true">
                <i class="ri-delete-bin-line" aria-hidden="true"></i> Удалить
              </button>
            </div>
          </div>
        </header>

        <section v-if="script.is_community && script.versions?.length > 1" class="scenario-version-changelog" aria-label="Изменения версии сценария">
          <div class="scenario-version-changelog-icon"><i class="ri-history-line" aria-hidden="true"></i></div>
          <div>
            <span>Изменения · версия {{ script.version }}</span>
            <p>{{ script.change_note || 'Изменения не описаны' }}</p>
            <small v-if="versionUpdating" role="status">Загружаем выбранную версию…</small>
            <small v-if="versionError" class="has-error" role="alert">{{ versionError }}</small>
          </div>
        </section>

        <div class="scenario-section-switch" role="group" aria-label="Состав сценария и порядок пробуждения">
          <button v-for="(label, key) in sections" :key="key" type="button"
            :aria-pressed="section === key" @click="section = key">
            {{ label }}
          </button>
        </div>

        <div v-if="section !== 'roles'" :key="section" class="scenario-night-panel">
          <h2>Порядок пробуждения</h2>
          <ol v-if="nightRoles.length" class="scenario-night-list">
            <li v-for="(role, index) in nightRoles" :key="role.id">
              <span class="wake-number" aria-hidden="true">{{ index + 1 }}</span>
              <img v-if="roleImage(role)" :src="roleImage(role)" alt="" loading="lazy"
                @error="handleRoleImageError($event, role)">
              <div class="scenario-role-copy">
                <h3>{{ role.name }}</h3>
                <p v-if="role.reminder">{{ role.reminder }}</p>
              </div>
            </li>
          </ol>
          <p v-else>Для этой ночи в сценарии нет пробуждений.</p>
        </div>
        <div v-else-if="detailGroups.length" class="scenario-detail-groups">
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
                <aside v-if="role.djinnRules?.length" class="scenario-djinn-rules">
                  <div class="scenario-djinn-rules-heading">
                    <i class="ri-links-line" aria-hidden="true"></i>
                    <strong>Особые правила Джинна</strong>
                  </div>
                  <article v-for="rule in role.djinnRules" :key="`${rule.first_id}:${rule.second_id}`">
                    <div class="scenario-djinn-rule-pair">
                      <span v-if="rule.firstRole" :title="rule.firstRole.name">
                        <img v-if="rule.firstRole.image" :src="rule.firstRole.image" :alt="rule.firstRole.name">
                        <small>{{ rule.firstRole.name }}</small>
                      </span>
                      <i class="ri-links-line" aria-hidden="true"></i>
                      <span v-if="rule.secondRole" :title="rule.secondRole.name">
                        <img v-if="rule.secondRole.image" :src="rule.secondRole.image" :alt="rule.secondRole.name">
                        <small>{{ rule.secondRole.name }}</small>
                      </span>
                    </div>
                    <p>{{ rule.reason }}</p>
                  </article>
                </aside>
              </article>
            </div>
          </section>
        </div>
        <div v-else class="scenario-detail-state">В этом сценарии пока нет ролей.</div>

        <section v-if="script.is_community" class="scenario-comments" aria-labelledby="scenario-comments-title">
          <header class="scenario-comments-heading">
            <div>
              <span class="scenario-comments-kicker"><i class="ri-chat-3-line" aria-hidden="true"></i> Обсуждение</span>
              <h2 id="scenario-comments-title">Комментарии <span>{{ script.comments_count }}</span></h2>
            </div>
          </header>

          <form v-if="authStore.isAuthenticated" class="scenario-comment-form" @submit.prevent="submitComment">
            <label class="scenario-comment-field">
              <span class="scenario-comment-avatar">
                <img
                  :src="authStore.user?.avatar || defaultCommentAvatar"
                  alt=""
                  @error="handleCommentAvatarError"
                >
              </span>
              <textarea
                ref="commentTextarea"
                v-model="commentBody"
                maxlength="2000"
                rows="2"
                placeholder="Напишите комментарий"
                aria-label="Текст комментария"
              ></textarea>
            </label>
            <div class="scenario-comment-form-footer">
              <span>{{ commentBody.length }}/2000</span>
              <div ref="emojiPickerContainer" class="scenario-comment-tools">
                <button
                  type="button"
                  class="scenario-emoji-toggle"
                  :aria-expanded="emojiPickerOpen"
                  aria-label="Добавить эмодзи"
                  title="Добавить эмодзи"
                  @click="emojiPickerOpen = !emojiPickerOpen"
                ><i class="ri-emotion-happy-line" aria-hidden="true"></i></button>
                <div v-if="emojiPickerOpen" class="scenario-emoji-popover">
                  <emoji-picker ref="emojiPickerElement" class="scenario-emoji-picker"></emoji-picker>
                </div>
              </div>
              <button type="submit" :disabled="commentSubmitting || !commentBody.trim()">
                <i :class="commentSubmitting ? 'ri-loader-4-line is-spinning' : 'ri-send-plane-line'" aria-hidden="true"></i>
                {{ commentSubmitting ? 'Отправляем…' : 'Отправить' }}
              </button>
            </div>
            <p v-if="commentError" class="scenario-social-error" role="alert">{{ commentError }}</p>
          </form>
          <RouterLink v-else class="scenario-comment-login" :to="{ name: 'login', query: { redirect: route.fullPath } }">
            Войдите, чтобы оставить комментарий
            <i class="ri-arrow-right-line" aria-hidden="true"></i>
          </RouterLink>

          <p v-if="commentsError" class="scenario-comments-error" role="alert">{{ commentsError }}</p>
          <div v-if="commentsLoading" class="scenario-comments-state" role="status">
            <i class="ri-loader-4-line is-spinning" aria-hidden="true"></i> Загружаем комментарии…
          </div>
          <div v-else-if="comments.length" class="scenario-comment-list">
            <article v-for="comment in comments" :key="comment.id" class="scenario-comment">
              <span class="scenario-comment-avatar">
                <img
                  :src="comment.user?.avatar || defaultCommentAvatar"
                  alt=""
                  @error="handleCommentAvatarError"
                >
              </span>
              <div class="scenario-comment-content">
                <header>
                  <strong>{{ comment.user?.name || 'Пользователь' }}</strong>
                  <time :datetime="comment.created_at">{{ displayCommentDate(comment.created_at) }}</time>
                  <button
                    v-if="comment.can_delete"
                    type="button"
                    :disabled="deletingCommentId === Number(comment.id)"
                    aria-label="Удалить комментарий"
                    @click="deleteComment(comment)"
                  >
                    <i class="ri-delete-bin-line" aria-hidden="true"></i>
                  </button>
                </header>
                <p>{{ comment.body }}</p>
              </div>
            </article>
          </div>
          <div v-else-if="!commentsLoading" class="scenario-comments-state is-empty">
            Пока нет комментариев. Начните обсуждение.
          </div>
        </section>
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
