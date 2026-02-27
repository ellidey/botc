<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import Token from '@/components/Token.vue'

const props = defineProps({
  roles: {
    type: Array,
    default: () => [],
  },
  isAvailable: {
    type: Boolean,
    default: true,
  },
  requiredTownsfolk: {
    type: Number,
    default: 0,
  },
  requiredOutsider: {
    type: Number,
    default: 0,
  },
  requiredMinion: {
    type: Number,
    default: 0,
  },
  requiredDemon: {
    type: Number,
    default: 0,
  },
  seatsCount: {
    type: Number,
    default: 0,
  },
})

const emit = defineEmits(['close', 'distribute'])

const selectedTownsfolkRoleIds = ref([])
const selectedOutsiderRoleIds = ref([])
const selectedMinionRoleIds = ref([])
const selectedDemonRoleIds = ref([])

function normalizeRoleId(value) {
  if (value === null || value === undefined) return ''
  return String(value).trim()
}

function roleHasSetupFlag(role) {
  const setup = role?.setup
  if (setup === true) return true
  if (typeof setup === 'number') return setup > 0
  if (typeof setup === 'string') {
    const normalized = setup.trim().toLowerCase()
    return normalized.length > 0 && normalized !== 'false' && normalized !== '0' && normalized !== 'no'
  }
  if (Array.isArray(setup)) return setup.length > 0
  if (setup && typeof setup === 'object') return Object.keys(setup).length > 0
  return false
}

const townsfolkRoles = computed(() =>
  props.roles.filter((role) => String(role?.team ?? '').trim().toLowerCase() === 'townsfolk'),
)
const outsiderRoles = computed(() =>
  props.roles.filter((role) => String(role?.team ?? '').trim().toLowerCase() === 'outsider'),
)
const minionRoles = computed(() =>
  props.roles.filter((role) => String(role?.team ?? '').trim().toLowerCase() === 'minion'),
)
const demonRoles = computed(() =>
  props.roles.filter((role) => String(role?.team ?? '').trim().toLowerCase() === 'demon'),
)

const hasSetupSelectedRole = computed(() => {
  const selectedRoleIds = new Set([
    ...selectedTownsfolkRoleIds.value,
    ...selectedOutsiderRoleIds.value,
    ...selectedMinionRoleIds.value,
    ...selectedDemonRoleIds.value,
  ])

  return props.roles.some((role) => {
    const roleId = normalizeRoleId(role?.id)
    if (!roleId || !selectedRoleIds.has(roleId)) {
      return false
    }

    return roleHasSetupFlag(role)
  })
})

const isReadyToDistribute = computed(() => {
  const totalSelected = selectedTownsfolkRoleIds.value.length
    + selectedOutsiderRoleIds.value.length
    + selectedMinionRoleIds.value.length
    + selectedDemonRoleIds.value.length

  return totalSelected === Math.max(0, Number(props.seatsCount) || 0)
})
const canDistributeRoles = computed(() => props.isAvailable === true)

function resetSelection() {
  selectedTownsfolkRoleIds.value = []
  selectedOutsiderRoleIds.value = []
  selectedMinionRoleIds.value = []
  selectedDemonRoleIds.value = []
}

function closeModal() {
  emit('close')
}

function handleEscape(event) {
  if (event.key === 'Escape') {
    closeModal()
  }
}

function toggleSelection(target, roleId) {
  const normalizedRoleId = normalizeRoleId(roleId)
  if (!normalizedRoleId) {
    return
  }

  const listRef = target === 'townsfolk'
    ? selectedTownsfolkRoleIds
    : target === 'outsider'
      ? selectedOutsiderRoleIds
      : target === 'minion'
        ? selectedMinionRoleIds
        : selectedDemonRoleIds

  const selected = listRef.value
  const existingIndex = selected.indexOf(normalizedRoleId)
  if (existingIndex >= 0) {
    const nextSelected = [...selected]
    nextSelected.splice(existingIndex, 1)
    listRef.value = nextSelected
    return
  }

  listRef.value = [...selected, normalizedRoleId]
}

function isSelected(target, roleId) {
  const normalizedRoleId = normalizeRoleId(roleId)
  if (!normalizedRoleId) return false

  if (target === 'townsfolk') return selectedTownsfolkRoleIds.value.includes(normalizedRoleId)
  if (target === 'outsider') return selectedOutsiderRoleIds.value.includes(normalizedRoleId)
  if (target === 'minion') return selectedMinionRoleIds.value.includes(normalizedRoleId)
  return selectedDemonRoleIds.value.includes(normalizedRoleId)
}

function submitDistribute() {
  if (!canDistributeRoles.value || !isReadyToDistribute.value) {
    return
  }

  emit('distribute', {
    townsfolkRoleIds: [...selectedTownsfolkRoleIds.value],
    outsiderRoleIds: [...selectedOutsiderRoleIds.value],
    minionRoleIds: [...selectedMinionRoleIds.value],
    demonRoleIds: [...selectedDemonRoleIds.value],
  })
}

watch(
  () => [props.requiredTownsfolk, props.requiredOutsider, props.requiredMinion, props.requiredDemon, props.seatsCount],
  () => {
    resetSelection()
  },
)
watch(
  () => props.isAvailable,
  (isAvailable) => {
    if (!isAvailable) {
      resetSelection()
    }
  },
)

onMounted(() => {
  window.addEventListener('keydown', handleEscape)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleEscape)
})
</script>

<template>
  <div class="role-deal-modal-backdrop" @click.self="closeModal">
    <section class="role-deal-modal" role="dialog" aria-modal="true" aria-label="Раздать роли">
      <header class="role-deal-modal-header">
        <div>
          <h3>Раздать роли</h3>
          <p>Выберите роли для текущего количества мест за столом.</p>
        </div>

        <button type="button" class="role-deal-modal-close" aria-label="Закрыть" @click="closeModal">
          <i class="ri-close-line" aria-hidden="true"></i>
        </button>
      </header>

      <div v-if="canDistributeRoles" class="role-deal-grid">
        <article class="role-deal-card">
          <header class="role-deal-card-head">
            <h4>Горожане</h4>
            <span>{{ selectedTownsfolkRoleIds.length }}/{{ requiredTownsfolk }}</span>
          </header>

          <ul class="role-deal-token-grid">
            <li v-for="role in townsfolkRoles" :key="`townsfolk-${role.id}`">
              <div class="role-deal-token-item">
                <Token
                  class="role-deal-token"
                  :selected="isSelected('townsfolk', role.id)"
                  :team="role.team"
                  :image-src="role.image || ''"
                  :arc-label="role.name"
                  :tooltip="role.ability || ''"
                  :aria-label="`Выбрать роль ${role.name}`"
                  @click="toggleSelection('townsfolk', role.id)"
                />
              </div>
            </li>
          </ul>
        </article>

        <article class="role-deal-card">
          <header class="role-deal-card-head">
            <h4>Изгои</h4>
            <span>{{ selectedOutsiderRoleIds.length }}/{{ requiredOutsider }}</span>
          </header>

          <ul class="role-deal-token-grid">
            <li v-for="role in outsiderRoles" :key="`outsider-${role.id}`">
              <div class="role-deal-token-item">
                <Token
                  class="role-deal-token"
                  :selected="isSelected('outsider', role.id)"
                  :team="role.team"
                  :image-src="role.image || ''"
                  :arc-label="role.name"
                  :tooltip="role.ability || ''"
                  :aria-label="`Выбрать роль ${role.name}`"
                  @click="toggleSelection('outsider', role.id)"
                />
              </div>
            </li>
          </ul>
        </article>

        <article class="role-deal-card">
          <header class="role-deal-card-head">
            <h4>Приспешники</h4>
            <span>{{ selectedMinionRoleIds.length }}/{{ requiredMinion }}</span>
          </header>

          <ul class="role-deal-token-grid">
            <li v-for="role in minionRoles" :key="`minion-${role.id}`">
              <div class="role-deal-token-item">
                <Token
                  class="role-deal-token"
                  :selected="isSelected('minion', role.id)"
                  :team="role.team"
                  :image-src="role.image || ''"
                  :arc-label="role.name"
                  :tooltip="role.ability || ''"
                  :aria-label="`Выбрать роль ${role.name}`"
                  @click="toggleSelection('minion', role.id)"
                />
              </div>
            </li>
          </ul>
        </article>

        <article class="role-deal-card">
          <header class="role-deal-card-head">
            <h4>Демоны</h4>
            <span>{{ selectedDemonRoleIds.length }}/{{ requiredDemon }}</span>
          </header>

          <ul class="role-deal-token-grid">
            <li v-for="role in demonRoles" :key="`demon-${role.id}`">
              <div class="role-deal-token-item">
                <Token
                  class="role-deal-token"
                  :selected="isSelected('demon', role.id)"
                  :team="role.team"
                  :image-src="role.image || ''"
                  :arc-label="role.name"
                  :tooltip="role.ability || ''"
                  :aria-label="`Выбрать роль ${role.name}`"
                  @click="toggleSelection('demon', role.id)"
                />
              </div>
            </li>
          </ul>
        </article>
      </div>

      <div v-else class="role-deal-unavailable">
        <p>
          Раздача ролей доступна только на этапе «Ожидание начала игры». Сейчас этот этап завершён. Чтобы начать новую раздачу, очистите гримуар перед новой игрой.
        </p>
      </div>

      <footer v-if="canDistributeRoles" class="role-deal-actions">
        <p v-if="hasSetupSelectedRole" class="role-deal-warning" role="status" aria-live="polite">
          Внимание: выбраны роли, которые изменяют настройки игры. Учтите это при старте.
        </p>
        <div class="role-deal-actions-buttons">
          <button type="button" class="role-deal-action role-deal-action--ghost" @click="closeModal">
            Отмена
          </button>
          <button
            type="button"
            class="role-deal-action role-deal-action--primary"
            :disabled="!isReadyToDistribute"
            @click="submitDistribute"
          >
            Раздать роли
          </button>
        </div>
      </footer>
    </section>
  </div>
</template>

<style scoped lang="scss" src="@/assets/scss/components/role-deal-modal.scss"></style>
