<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import apiClient from '@/lib/api'
import { useAuthStore } from '@/stores/auth'
import officialDjinnJinxes from '@/features/scripts/djinn-jinxes.json'
import russianDjinnJinxes from '@/features/scripts/djinn-jinxes.ru.json'

const router = useRouter()
const route = useRoute()
const authStore = useAuthStore()

const roles = ref([])
const selectedCodes = ref(new Set())
const loading = ref(true)
const loadError = ref('')
const search = ref('')
const activeTeam = ref('all')
const roleLibrary = ref(null)
const roleCatalog = ref(null)
const name = ref('')
const description = ref('')
const coverFile = ref(null)
const coverPreview = ref('')
const removeExistingCover = ref(false)
const scriptMetadata = ref({ id: '_meta' })
const bootleggerRules = ref([])
const autoAddedDjinn = ref(false)
const submitting = ref(false)
const submitError = ref('')
const saveDialogOpen = ref(false)
const editScriptId = computed(() => String(route.params.id || ''))
const isEditing = computed(() => editScriptId.value !== '')
const DJINN_CODE = 'npc:djinn'

const teamInfo = {
  townsfolk: { label: 'Горожане' },
  outsider: { label: 'Изгои' },
  minion: { label: 'Приспешники' },
  demon: { label: 'Демоны' },
  traveller: { label: 'Путники' },
}
const fabledTypes = {
  storyteller: { label: 'Сказочники' },
  chronicler: { label: 'Летописцы' },
}

const teams = [
  { id: 'all', label: 'Все роли' },
  ...Object.entries(teamInfo).map(([id, team]) => ({ id, label: team.label })),
  ...Object.entries(fabledTypes).map(([id, type]) => ({ id, label: type.label })),
]

const editionNames = {
  tb: 'Назревающая беда',
  bmr: 'Восход кровавой луны',
  snv: 'Секты и Фиалки',
  experimental: 'Экспериментальные',
}
const editionOrder = { tb: 0, bmr: 1, snv: 2, experimental: 3, fabled: 4 }
const teamOrder = { townsfolk: 0, outsider: 1, minion: 2, demon: 3, traveller: 4, fabled: 5 }

const filteredRoles = computed(() => {
  const query = search.value.trim().toLocaleLowerCase('ru')

  return roles.value.filter((role) => {
    if (activeTeam.value !== 'all' && (role.filterTeam || role.team) !== activeTeam.value) return false

    const searchable = `${role.name} ${role.code} ${role.description}`.toLocaleLowerCase('ru')
    return !query || searchable.includes(query)
  }).sort((left, right) =>
    (editionOrder[left.edition] ?? 99) - (editionOrder[right.edition] ?? 99)
    || (teamOrder[left.team] ?? 99) - (teamOrder[right.team] ?? 99)
    || left.name.localeCompare(right.name, 'ru'),
  )
})

const catalogGroups = computed(() => [
  ...Object.entries(editionNames).map(([edition, label]) => ({
    edition,
    label,
    roles: filteredRoles.value.filter((role) => role.edition === edition),
  })),
  ...Object.entries(fabledTypes).map(([type, info]) => ({
    edition: type,
    label: info.label,
    roles: filteredRoles.value.filter((role) => role.team === 'fabled' && role.npcType === type),
  })),
].filter((group) => group.roles.length))
const selectedRoles = computed(() => roles.value
  .filter((role) => selectedCodes.value.has(role.code))
  .sort((left, right) =>
    (editionOrder[left.edition] ?? 99) - (editionOrder[right.edition] ?? 99)
    || (teamOrder[left.team] ?? 99) - (teamOrder[right.team] ?? 99)
    || left.name.localeCompare(right.name, 'ru'),
  ))
const selectedDjinnRules = computed(() => {
  const selectedById = new Map()
  for (const role of selectedRoles.value) {
    const roleId = role.code.startsWith('npc:')
      ? role.code.slice(4)
      : role.code.startsWith('custom:')
        ? role.code.slice(7)
        : role.code
    if (roleId && role.team !== 'fabled') selectedById.set(roleId, role)
  }

  const matched = new Map()
  for (const character of officialDjinnJinxes) {
    const firstRole = selectedById.get(character.id)
    if (!firstRole) continue

    for (const jinx of character.jinx || []) {
      const secondRole = selectedById.get(jinx.id)
      if (!secondRole) continue

      const key = [character.id, jinx.id].sort().join(':')
      matched.set(key, {
        firstId: character.id,
        secondId: jinx.id,
        firstRole,
        secondRole,
        reason: russianDjinnJinxes[`${character.id}:${jinx.id}`] || jinx.reason,
      })
    }
  }

  return [...matched.values()]
})
const primaryTeams = ['townsfolk', 'outsider', 'minion', 'demon']
const selectedTeamCounts = computed(() => Object.fromEntries(
  primaryTeams.map((team) => [team, selectedRoles.value.filter((role) => role.team === team).length]),
))
const canSaveScenario = computed(() => primaryTeams.every((team) => selectedTeamCounts.value[team] > 0))
const selectedGroups = computed(() => primaryTeams
  .map((team) => ({
    team,
    label: teamInfo[team].label,
    roles: selectedRoles.value.filter((role) => role.team === team),
  }))
  .concat(selectedRoles.value.some((role) => role.team === 'traveller')
    ? [{ team: 'traveller', label: teamInfo.traveller.label, roles: selectedRoles.value.filter((role) => role.team === 'traveller') }]
    : [])
  .concat(Object.entries(fabledTypes)
    .filter(([type]) => selectedRoles.value.some((role) => role.team === 'fabled' && role.npcType === type))
    .map(([type, info]) => ({
      team: `fabled-${type}`,
      label: info.label,
      roles: selectedRoles.value.filter((role) => role.team === 'fabled' && role.npcType === type),
    }))))
const rolePluralRules = new Intl.PluralRules('ru')
const selectedCountLabel = computed(() => {
  const count = selectedRoles.value.length
  const forms = { one: 'роль', few: 'роли', many: 'ролей', other: 'ролей' }
  return `${count} ${forms[rolePluralRules.select(count)]} в сценарии`
})
const storytellerName = computed(() => authStore.user?.name || 'Рассказчик')

watch(selectedDjinnRules, (rules) => {
  const next = new Set(selectedCodes.value)
  if (rules.length > 0 && !next.has(DJINN_CODE)) {
    next.add(DJINN_CODE)
    autoAddedDjinn.value = true
    selectedCodes.value = next
  } else if (rules.length === 0 && autoAddedDjinn.value) {
    next.delete(DJINN_CODE)
    autoAddedDjinn.value = false
    selectedCodes.value = next
  }
})

function toggleRole(role) {
  if (role.code === DJINN_CODE && autoAddedDjinn.value && selectedDjinnRules.value.length > 0) return

  const next = new Set(selectedCodes.value)
  if (next.has(role.code)) {
    next.delete(role.code)
  } else {
    next.add(role.code)
    if (role.code === 'npc:bootlegger' && bootleggerRules.value.length === 0) {
      bootleggerRules.value = ['']
    }
  }
  selectedCodes.value = next
}

function addBootleggerRule() {
  bootleggerRules.value = [...bootleggerRules.value, '']
}

function removeBootleggerRule(index) {
  bootleggerRules.value = bootleggerRules.value.filter((_, ruleIndex) => ruleIndex !== index)
}

function removeRole(code) {
  if (code === DJINN_CODE && autoAddedDjinn.value && selectedDjinnRules.value.length > 0) return

  const next = new Set(selectedCodes.value)
  next.delete(code)
  selectedCodes.value = next
}

function clearRoles() {
  selectedCodes.value = new Set()
}

async function focusTeam(team) {
  activeTeam.value = team
  search.value = ''
  await nextTick()
  roleCatalog.value?.scrollTo({ top: 0, behavior: 'smooth' })
  roleLibrary.value?.scrollIntoView({ behavior: 'smooth', block: 'nearest' })
}

function openSaveDialog() {
  if (!canSaveScenario.value) return
  submitError.value = ''
  saveDialogOpen.value = true
}

function closeSaveDialog() {
  if (submitting.value) return
  saveDialogOpen.value = false
  submitError.value = ''
}

function clearCover() {
  if (coverPreview.value.startsWith('blob:')) URL.revokeObjectURL(coverPreview.value)
  coverFile.value = null
  coverPreview.value = ''
  removeExistingCover.value = isEditing.value
}

function selectCover(event) {
  const file = event.target.files?.[0]
  if (!file) return

  if (!file.type.startsWith('image/')) {
    submitError.value = 'Выбери файл изображения.'
    event.target.value = ''
    return
  }
  if (file.size > 5 * 1024 * 1024) {
    submitError.value = 'Размер обложки не должен превышать 5 МБ.'
    event.target.value = ''
    return
  }

  submitError.value = ''
  if (coverPreview.value.startsWith('blob:')) URL.revokeObjectURL(coverPreview.value)
  coverFile.value = file
  coverPreview.value = URL.createObjectURL(file)
  removeExistingCover.value = false
}

function errorFrom(error, fallback) {
  const errors = error?.response?.data?.errors
  if (errors && typeof errors === 'object') {
    const first = Object.values(errors).find((messages) => Array.isArray(messages) && messages.length)
    if (first) return first[0]
  }

  return error?.response?.data?.message || error?.message || fallback
}

async function loadRoles() {
  loading.value = true
  loadError.value = ''

  try {
    const [{ data: rolesData }, { data: fabledData }] = await Promise.all([
      apiClient.get('/roles'),
      apiClient.get('/fabled'),
    ])
    const baseRoles = (Array.isArray(rolesData?.data) ? rolesData.data : []).map((role) => ({
      id: Number(role.id),
      code: String(role.code || ''),
      name: String(role.name || ''),
      team: String(role.team || ''),
      edition: String(role.edition || ''),
      alignment: String(role.alignment || ''),
      description: String(role.description || ''),
      image: String(role.image || ''),
    })).filter((role) => role.code && teamInfo[role.team] && role.team !== 'fabled')
    const npcRoles = (Array.isArray(fabledData?.data) ? fabledData.data : []).map((npc) => {
      const image = typeof npc.image === 'string' ? npc.image : ''
      const imageCode = image.match(/\/([^/]+)\.[a-zA-Z0-9]+$/)?.[1]
      const normalizedName = String(npc.name || '').toLocaleLowerCase('ru')
      const nameCode = ['bootlegger', 'контрабандист', 'бутлегер'].includes(normalizedName) ? 'bootlegger' : ''
      const id = imageCode || nameCode || `fabled-${npc.id}`
      const ability = String(npc.description || '')
      const npcType = fabledTypes[npc.type] ? npc.type : 'storyteller'

      return {
        id: npc.id,
        code: `npc:${id}`,
        name: String(npc.name || ''),
        team: 'fabled',
        npcType,
        filterTeam: npcType,
        edition: 'fabled',
        alignment: 'neutral',
        description: ability,
        image,
        scriptEntry: {
          id,
          name: String(npc.name || ''),
          team: 'fabled',
          edition: 'fabled',
          ability,
          image,
        },
      }
    }).filter((npc) => npc.name)

    if (!npcRoles.some((npc) => npc.code === DJINN_CODE)) {
      const djinn = {
        id: 'djinn',
        code: DJINN_CODE,
        name: 'Джинн',
        team: 'fabled',
        npcType: 'storyteller',
        filterTeam: 'storyteller',
        edition: 'fabled',
        alignment: 'neutral',
        description: 'Используйте особое правило Джинна. Все игроки знают, что это такое.',
        image: '/images/fabled/djinn.webp',
      }
      djinn.scriptEntry = {
        id: 'djinn',
        name: djinn.name,
        team: 'fabled',
        edition: 'fabled',
        ability: djinn.description,
        image: djinn.image,
      }
      npcRoles.push(djinn)
    }

    if (!npcRoles.some((npc) => npc.code === 'npc:bootlegger')) {
      const bootlegger = {
        id: 'bootlegger',
        code: 'npc:bootlegger',
        name: 'Контрабандист',
        team: 'fabled',
        npcType: 'storyteller',
        filterTeam: 'storyteller',
        edition: 'fabled',
        alignment: 'neutral',
        description: 'В этом сценарии есть авторские персонажи или правила.',
        image: '/images/fabled/bootlegger.webp',
      }
      bootlegger.scriptEntry = {
        id: 'bootlegger',
        name: bootlegger.name,
        team: 'fabled',
        edition: 'fabled',
        ability: bootlegger.description,
        image: bootlegger.image,
      }
      npcRoles.push(bootlegger)
    }

    roles.value = [...baseRoles, ...npcRoles]

    if (isEditing.value) {
      await loadScenarioForEdit()
    }
  } catch (error) {
    loadError.value = errorFrom(error, 'Не удалось загрузить справочник ролей.')
  } finally {
    loading.value = false
  }
}

async function loadScenarioForEdit() {
  try {
    const { data } = await apiClient.get(`/scripts/${editScriptId.value}`)
    const script = data?.data
    if (!script) throw new Error('Сценарий не найден.')
    if (Number(script.creator?.id) !== Number(authStore.user?.id)) {
      throw new Error('Редактировать сценарий может только его создатель.')
    }

    name.value = String(script.name || '')
    description.value = String(script.description || '')
    coverPreview.value = String(script.cover_image || script.image || '')
    scriptMetadata.value = (Array.isArray(script.json) ? script.json : [])
      .find((entry) => entry && typeof entry === 'object' && entry.id === '_meta') || { id: '_meta' }

    const nextSelectedCodes = new Set()
    const additionalRoles = []
    const entries = Array.isArray(script.json) ? script.json.slice(1) : []

    for (const entry of entries) {
      if (!entry || typeof entry !== 'object' || !entry.team || !entry.id) continue

      const candidateCode = entry.team === 'fabled' ? `npc:${entry.id}` : String(entry.id)
      const availableRole = roles.value.find((role) => role.code === candidateCode)
      if (availableRole) {
        nextSelectedCodes.add(availableRole.code)
        continue
      }

      const code = `custom:${entry.id}`
      nextSelectedCodes.add(code)
      additionalRoles.push({
        id: `custom-${entry.id}`,
        code,
        name: String(entry.name || entry.id),
        team: String(entry.team),
        edition: String(entry.edition || 'custom'),
        alignment: String(entry.alignment || ''),
        description: String(entry.ability || ''),
        image: String(entry.image || ''),
        scriptEntry: entry,
      })
    }

    if (additionalRoles.length) roles.value = [...roles.value, ...additionalRoles]
    selectedCodes.value = nextSelectedCodes
    const savedBootleggerRules = scriptMetadata.value.bootlegger
    autoAddedDjinn.value = Boolean(scriptMetadata.value.djinn_auto_added)
    bootleggerRules.value = Array.isArray(savedBootleggerRules)
      ? savedBootleggerRules.map((rule) => String(rule || ''))
      : nextSelectedCodes.has('npc:bootlegger') ? [''] : []
  } catch (error) {
    loadError.value = errorFrom(error, 'Не удалось загрузить сценарий для редактирования.')
  }
}

async function publishScenario() {
  if (submitting.value || !name.value.trim() || selectedRoles.value.length === 0) return

  submitting.value = true
  submitError.value = ''

  try {
    const nextMetadata = { ...scriptMetadata.value }
    if (autoAddedDjinn.value) nextMetadata.djinn_auto_added = true
    else delete nextMetadata.djinn_auto_added

    const payload = {
      name: name.value.trim(),
      description: description.value.trim() || null,
      json: [
        {
          ...nextMetadata,
          id: '_meta',
          name: name.value.trim(),
          author: storytellerName.value,
          ...(selectedCodes.value.has('npc:bootlegger')
            ? { bootlegger: bootleggerRules.value.map((rule) => rule.trim()).filter(Boolean) }
            : {}),
        },
        ...selectedRoles.value.map((role) => {
          if (role.code === DJINN_CODE) {
            return {
              ...role.scriptEntry,
              ...(selectedDjinnRules.value.length
                ? {
                    djinn_rules: selectedDjinnRules.value.map((rule) => ({
                      first_id: rule.firstId,
                      second_id: rule.secondId,
                      reason: rule.reason,
                    })),
                  }
                : {}),
            }
          }

          return role.scriptEntry || role.code
        }),
      ],
    }
    if (!selectedCodes.value.has('npc:bootlegger')) delete payload.json[0].bootlegger
    const formData = new FormData()
    formData.append('name', payload.name)
    if (payload.description) formData.append('description', payload.description)
    if (coverFile.value) formData.append('cover_image', coverFile.value)
    if (removeExistingCover.value) formData.append('remove_cover', '1')
    if (isEditing.value) formData.append('_method', 'PUT')
    formData.append('json', JSON.stringify(payload.json))

    if (isEditing.value) {
      await apiClient.post(`/scripts/${editScriptId.value}`, formData)
    } else {
      await apiClient.post('/scripts', formData)
    }
    saveDialogOpen.value = false
    await router.push(isEditing.value
      ? { name: 'scenario-detail', params: { id: editScriptId.value } }
      : { name: 'scenarios' })
  } catch (error) {
    submitError.value = errorFrom(error, 'Не удалось опубликовать сценарий.')
  } finally {
    submitting.value = false
  }
}

onMounted(loadRoles)
onBeforeUnmount(clearCover)
</script>

<template>
  <main class="scenario-builder-page">
    <div class="scenario-builder-shell">
      <header class="scenario-builder-header">
        <RouterLink class="scenario-builder-back" to="/scenarios">
          <i class="ri-arrow-left-line" aria-hidden="true"></i>
          Все сценарии
        </RouterLink>
        <div class="scenario-builder-title-row">
          <div>
            <span class="scenario-builder-eyebrow"><i class="ri-magic-line" aria-hidden="true"></i> Конструктор</span>
            <h1>{{ isEditing ? 'Редактировать сценарий' : 'Собери сценарий' }}</h1>
            <p>{{ isEditing ? 'Измени состав персонажей или описание сценария.' : 'Выбери персонажей слева — они появятся в сценарии.' }}</p>
          </div>
        </div>
      </header>

      <div class="scenario-builder-layout">
        <aside ref="roleLibrary" class="scenario-builder-library" aria-labelledby="role-library-title">
          <div class="scenario-builder-section-heading">
            <div>
              <span class="scenario-builder-overline">Каталог</span>
              <h2 id="role-library-title">Персонажи</h2>
            </div>
            <span class="scenario-builder-role-total">{{ roles.length }} ролей</span>
          </div>

          <label class="scenario-builder-search">
            <i class="ri-search-line" aria-hidden="true"></i>
            <input v-model="search" type="search" placeholder="Найти роль" aria-label="Найти роль">
            <kbd v-if="search">{{ filteredRoles.length }}</kbd>
          </label>

          <div class="scenario-builder-filter-panel">
            <div class="scenario-builder-filter-label">Команда</div>
            <nav class="scenario-builder-team-tabs" aria-label="Команды ролей">
              <button
                v-for="team in teams"
                :key="team.id"
                type="button"
                :class="{ 'is-active': activeTeam === team.id }"
                :aria-pressed="activeTeam === team.id"
                @click="activeTeam = team.id"
              >{{ team.label }}</button>
            </nav>
          </div>

          <div v-if="loading" class="scenario-builder-state" role="status">
            <i class="ri-loader-4-line is-spinning" aria-hidden="true"></i>
            Загружаем роли…
          </div>
          <div v-else-if="loadError" class="scenario-builder-state is-error" role="alert">
            <i class="ri-error-warning-line" aria-hidden="true"></i>
            <span>{{ loadError }}</span>
            <button type="button" @click="loadRoles">Попробовать снова</button>
          </div>
          <div v-else-if="filteredRoles.length" ref="roleCatalog" class="scenario-builder-catalog" aria-label="Каталог ролей">
            <section v-for="group in catalogGroups" :key="group.edition" class="scenario-builder-catalog-group">
              <h3>{{ group.label }}<span>{{ group.roles.length }}</span></h3>
              <div class="scenario-builder-catalog-list">
                <button
                  v-for="role in group.roles"
                  :key="role.code"
                  class="scenario-builder-catalog-role"
                  :class="{ 'is-selected': selectedCodes.has(role.code) }"
                  type="button"
                  :disabled="role.code === DJINN_CODE && autoAddedDjinn && selectedDjinnRules.length > 0"
                  :title="role.code === DJINN_CODE && autoAddedDjinn ? 'Джинн добавлен автоматически из-за пересечения ролей' : ''"
                  :aria-pressed="selectedCodes.has(role.code)"
                  @click="toggleRole(role)"
                >
                  <span class="scenario-builder-catalog-token">
                    <img v-if="role.image" :src="role.image" :alt="''" loading="lazy" @error="$event.target.style.display = 'none'">
                  </span>
                  <span class="scenario-builder-catalog-copy"><strong>{{ role.name }}</strong></span>
                  <span class="scenario-builder-catalog-mark" aria-hidden="true">
                    <i :class="selectedCodes.has(role.code) ? 'ri-check-line' : 'ri-add-line'"></i>
                  </span>
                </button>
              </div>
            </section>
          </div>
          <div v-else class="scenario-builder-state is-empty">
            <i class="ri-search-eye-line" aria-hidden="true"></i>
            <strong>Роли не найдены</strong>
            <span>Измени запрос или фильтры.</span>
            <button type="button" @click="search = ''; activeTeam = 'all'">Сбросить фильтры</button>
          </div>
        </aside>

        <section class="scenario-builder-selected" aria-labelledby="selected-roles-title">
          <header class="scenario-builder-selected-heading">
            <div>
              <span class="scenario-builder-overline">Сценарий</span>
              <h2 id="selected-roles-title">Выбранные персонажи</h2>
              <p>Здесь собраны роли, которые войдут в сценарий.</p>
            </div>
            <button v-if="selectedRoles.length" class="scenario-builder-clear" type="button" @click="clearRoles">Очистить</button>
          </header>

          <div class="scenario-builder-category-grid">
            <section v-for="group in selectedGroups" :key="group.team" class="scenario-builder-category">
              <header>
                <h3>{{ group.label }}</h3>
                <span>{{ group.roles.length }}</span>
              </header>
              <div v-if="group.roles.length" class="scenario-builder-selected-grid">
                <article
                  v-for="role in group.roles"
                  :key="role.code"
                  class="scenario-builder-selected-role"
                  :class="{ 'is-special': role.code === DJINN_CODE || role.code === 'npc:bootlegger' }"
                >
                  <button
                    class="scenario-builder-selected-card"
                    :class="{ 'is-special-trigger': role.code === DJINN_CODE || role.code === 'npc:bootlegger' }"
                    type="button"
                    :disabled="role.code === DJINN_CODE && autoAddedDjinn && selectedDjinnRules.length > 0"
                    :title="role.code === DJINN_CODE && autoAddedDjinn ? 'Уберите конфликтующие роли, чтобы удалить Джинна' : ''"
                    :aria-label="role.code === DJINN_CODE && autoAddedDjinn ? 'Джинн добавлен автоматически из-за пересечения ролей' : `Убрать роль ${role.name} из сценария`"
                    @click="removeRole(role.code)"
                  >
                    <span class="scenario-builder-selected-card-heading">
                      <span class="scenario-builder-selected-token">
                        <img v-if="role.image" :src="role.image" :alt="''" loading="lazy" @error="$event.target.style.display = 'none'">
                      </span>
                      <span class="scenario-builder-selected-card-title">
                        <span class="scenario-builder-selected-team">{{ role.npcType ? fabledTypes[role.npcType].label : editionNames[role.edition] || role.edition }}</span>
                        <strong>{{ role.name }}</strong>
                      </span>
                    </span>
                    <span class="scenario-builder-selected-description">{{ role.description || 'Для этой роли пока нет описания.' }}</span>
                  </button>
                  <div
                    v-if="role.code === 'npc:bootlegger' || (role.code === DJINN_CODE && selectedDjinnRules.length)"
                    class="scenario-builder-special-card-details"
                  >
                    <div v-if="role.code === 'npc:bootlegger'" class="scenario-builder-bootlegger-rules">
                      <div>
                        <strong>Дополнительные правила</strong>
                        <span>Каждая строка будет отдельным правилом Контрабандиста.</span>
                      </div>
                      <label v-for="(rule, index) in bootleggerRules" :key="index" class="scenario-builder-bootlegger-rule">
                        <span class="scenario-builder-rule-number">{{ index + 1 }}</span>
                        <input v-model="bootleggerRules[index]" type="text" :aria-label="`Правило Контрабандиста ${index + 1}`" :placeholder="`Правило ${index + 1}`">
                        <button type="button" :aria-label="`Удалить правило ${index + 1}`" @click="removeBootleggerRule(index)">
                          <i class="ri-close-line" aria-hidden="true"></i>
                        </button>
                      </label>
                      <button class="scenario-builder-add-rule" type="button" @click="addBootleggerRule">
                        <i class="ri-add-line" aria-hidden="true"></i> Добавить строку
                      </button>
                    </div>
                    <section
                      v-if="role.code === DJINN_CODE && selectedDjinnRules.length"
                      class="scenario-builder-djinn-rules"
                      aria-label="Особые правила Джинна"
                    >
                      <header>
                        <strong>Особые правила</strong>
                        <span>Добавлены автоматически для пересекающихся ролей в этом сценарии.</span>
                      </header>
                      <article v-for="rule in selectedDjinnRules" :key="`${rule.firstId}:${rule.secondId}`">
                        <div class="scenario-builder-djinn-pair" :aria-label="`${rule.firstRole.name} и ${rule.secondRole.name}`">
                          <img :src="rule.firstRole.image" :alt="rule.firstRole.name" :title="rule.firstRole.name">
                          <i class="ri-links-line" aria-hidden="true"></i>
                          <img :src="rule.secondRole.image" :alt="rule.secondRole.name" :title="rule.secondRole.name">
                        </div>
                        <p>{{ rule.reason }}</p>
                      </article>
                    </section>
                  </div>
                </article>
              </div>
              <div v-if="!group.roles.length" class="scenario-builder-category-empty">
                <span>В этой команде пока нет ролей.</span>
                <button type="button" @click="focusTeam(group.team)">Показать роли</button>
              </div>
            </section>
          </div>

          <footer class="scenario-builder-builder-actions">
            <div class="scenario-builder-builder-summary">
              <span>{{ selectedCountLabel }}</span>
              <small v-if="!canSaveScenario">Добавь хотя бы по одной роли горожан, изгоев, приспешников и демонов.</small>
            </div>
            <button class="scenario-builder-publish" type="button" :disabled="!canSaveScenario" @click="openSaveDialog">
              <i class="ri-save-3-line" aria-hidden="true"></i>
              Сохранить сценарий
            </button>
          </footer>
        </section>
      </div>
    </div>

    <Transition name="scenario-save">
      <div v-if="saveDialogOpen" class="scenario-save-overlay" @click.self="closeSaveDialog" @keydown.esc="closeSaveDialog">
        <form class="scenario-save-dialog" role="dialog" aria-modal="true" aria-labelledby="scenario-save-title" @submit.prevent="publishScenario">
          <header>
            <div>
              <span class="scenario-builder-overline">Сохранение сценария</span>
              <h2 id="scenario-save-title">{{ isEditing ? 'Обнови свою историю' : 'Расскажи о своей истории' }}</h2>
              <p>{{ selectedRoles.length }} персонажей в сценарии.</p>
            </div>
            <button type="button" aria-label="Закрыть" @click="closeSaveDialog"><i class="ri-close-line" aria-hidden="true"></i></button>
          </header>

          <label class="scenario-builder-field">
            <span>Название</span>
            <input v-model="name" type="text" maxlength="100" placeholder="Например, Тени над деревней" required autofocus>
          </label>

          <label class="scenario-builder-field">
            <span>Описание <small>необязательно</small></span>
            <textarea v-model="description" rows="3" maxlength="3000" placeholder="Расскажи, чем эта история отличается"></textarea>
          </label>

          <div class="scenario-builder-field scenario-builder-cover-field">
            <span>Обложка <small>необязательно, до 5 МБ</small></span>
            <label class="scenario-builder-cover-picker" :class="{ 'has-preview': coverPreview }">
              <img v-if="coverPreview" :src="coverPreview" alt="Предпросмотр обложки">
              <span v-else class="scenario-builder-cover-placeholder">
                <i class="ri-image-add-line" aria-hidden="true"></i>
                <strong>Выбрать изображение</strong>
                <small>JPG, PNG или WebP</small>
              </span>
              <input type="file" accept="image/jpeg,image/png,image/webp" @change="selectCover">
            </label>
            <button v-if="coverPreview" class="scenario-builder-cover-remove" type="button" @click="clearCover">
              <i class="ri-close-line" aria-hidden="true"></i> Удалить обложку
            </button>
          </div>

          <p v-if="submitError" class="scenario-builder-error" role="alert">{{ submitError }}</p>

          <footer class="scenario-builder-actions">
            <button class="scenario-builder-cancel" type="button" :disabled="submitting" @click="closeSaveDialog">Назад</button>
            <button class="scenario-builder-publish" type="submit" :disabled="submitting || !name.trim()">
              <i v-if="submitting" class="ri-loader-4-line is-spinning" aria-hidden="true"></i>
              <i v-else class="ri-upload-2-line" aria-hidden="true"></i>
              {{ submitting ? 'Сохраняем…' : isEditing ? 'Сохранить изменения' : 'Опубликовать сценарий' }}
            </button>
          </footer>
        </form>
      </div>
    </Transition>
  </main>
</template>

<style scoped lang="scss" src="@/assets/scss/pages/scenario-create.scss"></style>
