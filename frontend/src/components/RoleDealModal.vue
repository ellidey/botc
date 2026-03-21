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
  gardenerActive: {
    type: Boolean,
    default: false,
  },
  torActive: {
    type: Boolean,
    default: false,
  },
  popeActive: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['close', 'distribute'])

const selectedTownsfolkRoleIds = ref([])
const selectedOutsiderRoleIds = ref([])
const selectedMinionRoleIds = ref([])
const selectedDemonRoleIds = ref([])

function normalizeRoleId(value) {
  if (value === null || value === undefined) {
    return ''
  }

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

function selectionListRef(target) {
  if (target === 'townsfolk') return selectedTownsfolkRoleIds
  if (target === 'outsider') return selectedOutsiderRoleIds
  if (target === 'minion') return selectedMinionRoleIds
  return selectedDemonRoleIds
}

function selectedCount(target, roleId) {
  const normalizedRoleId = normalizeRoleId(roleId)
  if (!normalizedRoleId) {
    return 0
  }

  return selectionListRef(target).value.reduce(
    (count, currentRoleId) => count + (normalizeRoleId(currentRoleId) === normalizedRoleId ? 1 : 0),
    0,
  )
}

function roleSupportsDuplicateSelection(target) {
  return props.popeActive && (target === 'townsfolk' || target === 'outsider')
}

function showCounterControls(target, roleId) {
  return props.popeActive && isSelected(target, roleId)
}

function canIncrementSelection(target) {
  return roleSupportsDuplicateSelection(target)
}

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

  const listRef = selectionListRef(target)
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

function incrementSelection(target, roleId) {
  const normalizedRoleId = normalizeRoleId(roleId)
  if (!normalizedRoleId) {
    return
  }

  const listRef = selectionListRef(target)
  listRef.value = [...listRef.value, normalizedRoleId]
}

function clearSelection(target, roleId) {
  const normalizedRoleId = normalizeRoleId(roleId)
  if (!normalizedRoleId) {
    return
  }

  selectionListRef(target).value = selectionListRef(target).value
    .filter((currentRoleId) => normalizeRoleId(currentRoleId) !== normalizedRoleId)
}

function decrementSelection(target, roleId) {
  const normalizedRoleId = normalizeRoleId(roleId)
  if (!normalizedRoleId) {
    return
  }

  const currentCount = selectedCount(target, normalizedRoleId)
  if (currentCount <= 1) {
    return
  }

  const nextSelected = [...selectionListRef(target).value]
  const existingIndex = nextSelected.findIndex((currentRoleId) => normalizeRoleId(currentRoleId) === normalizedRoleId)
  if (existingIndex < 0) {
    return
  }

  nextSelected.splice(existingIndex, 1)
  selectionListRef(target).value = nextSelected
}

function handleRoleSelect(target, roleId) {
  if (roleSupportsDuplicateSelection(target)) {
    if (selectedCount(target, roleId) > 0) {
      clearSelection(target, roleId)
      return
    }

    incrementSelection(target, roleId)
    return
  }

  toggleSelection(target, roleId)
}

function isSelected(target, roleId) {
  return selectedCount(target, roleId) > 0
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
  () => [
    props.requiredTownsfolk,
    props.requiredOutsider,
    props.requiredMinion,
    props.requiredDemon,
    props.seatsCount,
    props.popeActive,
  ],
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
                <div class="role-deal-token-shell">
                  <Token
                    class="role-deal-token"
                    :selected="isSelected('townsfolk', role.id)"
                    :team="role.team"
                    :image-src="role.image || ''"
                    :arc-label="role.name"
                    :tooltip="role.ability || ''"
                    :aria-label="`Выбрать роль ${role.name}`"
                    @click="handleRoleSelect('townsfolk', role.id)"
                  />

                  <div v-if="showCounterControls('townsfolk', role.id)" class="role-deal-token-counter">
                    <button
                      type="button"
                      class="role-deal-token-counter-button"
                      :disabled="selectedCount('townsfolk', role.id) <= 1"
                      :aria-label="`Уменьшить количество роли ${role.name}`"
                      @click.stop="decrementSelection('townsfolk', role.id)"
                    >
                      <i class="ri-subtract-line" aria-hidden="true"></i>
                    </button>
                    <span class="role-deal-token-counter-value">{{ selectedCount('townsfolk', role.id) }}</span>
                    <button
                      type="button"
                      class="role-deal-token-counter-button"
                      :aria-label="`Увеличить количество роли ${role.name}`"
                      @click.stop="incrementSelection('townsfolk', role.id)"
                    >
                      <i class="ri-add-line" aria-hidden="true"></i>
                    </button>
                  </div>
                </div>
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
                <div class="role-deal-token-shell">
                  <Token
                    class="role-deal-token"
                    :selected="isSelected('outsider', role.id)"
                    :team="role.team"
                    :image-src="role.image || ''"
                    :arc-label="role.name"
                    :tooltip="role.ability || ''"
                    :aria-label="`Выбрать роль ${role.name}`"
                    @click="handleRoleSelect('outsider', role.id)"
                  />

                  <div v-if="showCounterControls('outsider', role.id)" class="role-deal-token-counter">
                    <button
                      type="button"
                      class="role-deal-token-counter-button"
                      :disabled="selectedCount('outsider', role.id) <= 1"
                      :aria-label="`Уменьшить количество роли ${role.name}`"
                      @click.stop="decrementSelection('outsider', role.id)"
                    >
                      <i class="ri-subtract-line" aria-hidden="true"></i>
                    </button>
                    <span class="role-deal-token-counter-value">{{ selectedCount('outsider', role.id) }}</span>
                    <button
                      type="button"
                      class="role-deal-token-counter-button"
                      :aria-label="`Увеличить количество роли ${role.name}`"
                      @click.stop="incrementSelection('outsider', role.id)"
                    >
                      <i class="ri-add-line" aria-hidden="true"></i>
                    </button>
                  </div>
                </div>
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
                <div class="role-deal-token-shell">
                  <Token
                    class="role-deal-token"
                    :selected="isSelected('minion', role.id)"
                    :team="role.team"
                    :image-src="role.image || ''"
                    :arc-label="role.name"
                    :tooltip="role.ability || ''"
                    :aria-label="`Выбрать роль ${role.name}`"
                    @click="handleRoleSelect('minion', role.id)"
                  />

                  <div v-if="showCounterControls('minion', role.id)" class="role-deal-token-counter">
                    <button
                      type="button"
                      class="role-deal-token-counter-button"
                      :disabled="selectedCount('minion', role.id) <= 1"
                      :aria-label="`Уменьшить количество роли ${role.name}`"
                      @click.stop="decrementSelection('minion', role.id)"
                    >
                      <i class="ri-subtract-line" aria-hidden="true"></i>
                    </button>
                    <span class="role-deal-token-counter-value">{{ selectedCount('minion', role.id) }}</span>
                    <button
                      type="button"
                      class="role-deal-token-counter-button"
                      :disabled="!canIncrementSelection('minion')"
                      :aria-label="`Увеличить количество роли ${role.name}`"
                      @click.stop="incrementSelection('minion', role.id)"
                    >
                      <i class="ri-add-line" aria-hidden="true"></i>
                    </button>
                  </div>
                </div>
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
                <div class="role-deal-token-shell">
                  <Token
                    class="role-deal-token"
                    :selected="isSelected('demon', role.id)"
                    :team="role.team"
                    :image-src="role.image || ''"
                    :arc-label="role.name"
                    :tooltip="role.ability || ''"
                    :aria-label="`Выбрать роль ${role.name}`"
                    @click="handleRoleSelect('demon', role.id)"
                  />

                  <div v-if="showCounterControls('demon', role.id)" class="role-deal-token-counter">
                    <button
                      type="button"
                      class="role-deal-token-counter-button"
                      :disabled="selectedCount('demon', role.id) <= 1"
                      :aria-label="`Уменьшить количество роли ${role.name}`"
                      @click.stop="decrementSelection('demon', role.id)"
                    >
                      <i class="ri-subtract-line" aria-hidden="true"></i>
                    </button>
                    <span class="role-deal-token-counter-value">{{ selectedCount('demon', role.id) }}</span>
                    <button
                      type="button"
                      class="role-deal-token-counter-button"
                      :disabled="!canIncrementSelection('demon')"
                      :aria-label="`Увеличить количество роли ${role.name}`"
                      @click.stop="incrementSelection('demon', role.id)"
                    >
                      <i class="ri-add-line" aria-hidden="true"></i>
                    </button>
                  </div>
                </div>
              </div>
            </li>
          </ul>
        </article>
      </div>

      <div v-else class="role-deal-unavailable">
        <p>
          Раздача ролей доступна только на этапе «Ожидание начала игры». Сейчас этот этап завершен. Чтобы начать новую
          раздачу, очистите гримуар перед новой игрой.
        </p>
      </div>

      <footer v-if="canDistributeRoles" class="role-deal-actions">
        <div v-if="gardenerActive || torActive || popeActive || hasSetupSelectedRole" class="role-deal-warning-stack">
          <p v-if="gardenerActive" class="role-deal-warning" role="status" aria-live="polite">
            Легенда «Садовник» активна: роли сохранятся в гримуаре, но статус комнаты не изменится, а игроки не увидят
            свои роли, пока ведущий не раздаст их отдельно.
          </p>
          <p v-if="torActive" class="role-deal-warning" role="status" aria-live="polite">
            Легенда «Тор» активна: раздача ролей пройдет как обычно, но игроки за столом не увидят свои роли до
            дальнейших решений ведущего.
          </p>
          <p v-if="popeActive" class="role-deal-warning" role="status" aria-live="polite">
            Легенда «Папа» активна: хорошие роли можно повторять. Нажмите на роль, чтобы поставить 1 экземпляр, затем
            используйте кнопки + и - для изменения количества.
          </p>
          <p v-if="hasSetupSelectedRole" class="role-deal-warning" role="status" aria-live="polite">
            Внимание: выбраны роли, которые изменяют настройки игры. Учтите это при старте партии.
          </p>
        </div>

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
