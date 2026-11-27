<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import Token from '@/components/Token.vue'
import AnimatedContent from '@/components/AnimatedContent.vue'
import InfoTooltip from '@/components/InfoTooltip.vue'

const props = defineProps({
  initialBluffRoleIds: { type: Array, default: () => [] },
  submitting: { type: Boolean, default: false },
  errorMessage: { type: String, default: '' },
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
const selectedBluffRoleIds = ref([])
const stepIndex = ref(0)
const steps = computed(() => [
  { id: 'demon', title: 'Демон', icon: 'ri-skull-line', roles: demonRoles.value, required: props.requiredDemon, hint: 'Выберите демона, который будет в этой партии.' },
  { id: 'minion', title: 'Приспешники', icon: 'ri-sword-line', roles: minionRoles.value, required: props.requiredMinion, hint: 'Соберите команду зла. Некоторые роли меняют состав игры.' },
  { id: 'outsider', title: 'Изгои', icon: 'ri-user-unfollow-line', roles: outsiderRoles.value, required: props.requiredOutsider, hint: 'Выберите изгоев с учётом способностей выбранных персонажей.' },
  { id: 'townsfolk', title: 'Горожане', icon: 'ri-group-line', roles: townsfolkRoles.value, required: props.requiredTownsfolk, hint: 'Дополните состав горожанами до нужного числа игроков.' },
  { id: 'bluffs', title: 'Блефы', icon: 'ri-ghost-line', roles: bluffRoles.value, required: 3, hint: 'Выберите три хорошие роли, которых нет в игре. Они станут блефами демона.' },
])
const currentStep = computed(() => steps.value[stepIndex.value])
const isBluffStep = computed(() => currentStep.value.id === 'bluffs')
const selectedGameRoleIds = computed(() => [
  ...selectedTownsfolkRoleIds.value, ...selectedOutsiderRoleIds.value,
  ...selectedMinionRoleIds.value, ...selectedDemonRoleIds.value,
])
const bluffRoles = computed(() => {
  const inPlay = new Set(selectedGameRoleIds.value)
  return props.roles.filter(role => ['townsfolk', 'outsider'].includes(role.team) && !inPlay.has(normalizeRoleId(role.id)))
})
const selectedOnStep = computed(() => isBluffStep.value ? selectedBluffRoleIds.value.length : selectionListRef(currentStep.value.id).value.length)
const totalSelected = computed(() => selectedGameRoleIds.value.length)
const remainingSeats = computed(() => Math.max(0, Number(props.seatsCount) || 0) - totalSelected.value)
const roleById = computed(() => new Map(props.roles.map(role => [normalizeRoleId(role.id), role])))
const selectedBluffs = computed(() => selectedBluffRoleIds.value.map(id => roleById.value.get(id)).filter(Boolean))

function selectCurrentRole(roleId) {
  if (props.submitting) return
  if (!isBluffStep.value) { handleRoleSelect(currentStep.value.id, roleId); return }
  const id = normalizeRoleId(roleId)
  if (selectedBluffRoleIds.value.includes(id)) selectedBluffRoleIds.value = selectedBluffRoleIds.value.filter(value => value !== id)
  else if (selectedBluffRoleIds.value.length < 3) selectedBluffRoleIds.value = [...selectedBluffRoleIds.value, id]
}

function isCurrentRoleSelected(roleId) {
  return isBluffStep.value ? selectedBluffRoleIds.value.includes(normalizeRoleId(roleId)) : isSelected(currentStep.value.id, roleId)
}

function changeStep(index) {
  if (!props.submitting) stepIndex.value = Math.max(0, Math.min(4, index))
}

watch(bluffRoles, roles => {
  const available = new Set(roles.map(role => normalizeRoleId(role.id)))
  selectedBluffRoleIds.value = selectedBluffRoleIds.value.filter(id => available.has(id))
})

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
  return roleSupportsDuplicateSelection(target) && isSelected(target, roleId)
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

const isReadyToDistribute = computed(() => totalSelected.value > 0 && totalSelected.value === Math.max(0, Number(props.seatsCount) || 0))

const canDistributeRoles = computed(() => props.isAvailable === true)

function resetSelection() {
  selectedTownsfolkRoleIds.value = []
  selectedOutsiderRoleIds.value = []
  selectedMinionRoleIds.value = []
  selectedDemonRoleIds.value = []
  selectedBluffRoleIds.value = [...new Set(props.initialBluffRoleIds.map(normalizeRoleId))]
    .filter(id => props.roles.some(role => normalizeRoleId(role.id) === id && ['townsfolk', 'outsider'].includes(role.team)))
    .slice(0, 3)
  stepIndex.value = 0
}

function closeModal() {
  if (props.submitting) return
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

function submitDistribute(deferBluffs = false) {
  if (props.submitting || !canDistributeRoles.value || !isReadyToDistribute.value || (!deferBluffs && selectedBluffRoleIds.value.length !== 3)) {
    return
  }

  emit('distribute', {
    bluffRoleIds: deferBluffs ? null : [...selectedBluffRoleIds.value],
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

watch(() => props.roles.map(role => role.id).join(','), resetSelection)

onMounted(() => {
  resetSelection()
  window.addEventListener('keydown', handleEscape)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleEscape)
})
</script>

<template>
  <div class="role-deal-modal-backdrop" @click.self="closeModal">
    <section class="role-deal-modal" role="dialog" aria-modal="true" aria-label="Подготовка партии" :aria-busy="submitting">
      <header class="role-deal-modal-header">
        <div>
          <div class="deal-title">
            <h3>Подготовка партии</h3>
            <InfoTooltip v-if="gardenerActive || torActive || popeActive || hasSetupSelectedRole">
              <template #default="{ tooltipId }"><button type="button" class="deal-notes-trigger" aria-label="Особенности состава" :aria-describedby="tooltipId"><i class="ri-information-line" aria-hidden="true"></i></button></template>
              <template #content>
                <strong>Особенности состава</strong>
                <p v-if="hasSetupSelectedRole">Выбраны роли, меняющие состав. Числа на этапах — базовая рекомендация; итоговое количество должно совпадать с числом мест.</p>
                <p v-if="popeActive">«Папа»: хорошие роли могут повторяться. Используйте + и − под выбранной ролью.</p>
                <p v-if="gardenerActive">«Садовник»: роли сохранятся в гримуаре без смены этапа и будут скрыты от игроков до отдельной раздачи.</p>
                <p v-if="torActive">«Тор»: игроки не увидят роли до дальнейшего решения ведущего.</p>
              </template>
            </InfoTooltip>
          </div>
          <p>Выберите роли и блефы демона</p>
        </div>
        <button type="button" class="role-deal-modal-close" :disabled="submitting" aria-label="Закрыть" @click="closeModal"><i class="ri-close-line" aria-hidden="true"></i></button>
      </header>

      <template v-if="canDistributeRoles">
        <nav class="deal-steps ui-tabs" role="tablist" aria-label="Этапы подготовки">
          <button v-for="(step, index) in steps" :key="step.id" class="deal-step ui-tab" role="tab" :aria-selected="index === stepIndex" :aria-label="step.title" :disabled="submitting" type="button" @click="changeStep(index)">
            <i :class="step.icon" aria-hidden="true"></i><span>{{ step.title }}</span>
          </button>
        </nav>

        <div class="role-deal-modal-body">
          <AnimatedContent :content-key="currentStep.id">
            <section class="deal-stage" :aria-label="currentStep.title">
              <header class="deal-stage-head">
                <div><h4>{{ currentStep.title }}</h4><p>{{ currentStep.hint }}</p></div>
                <span class="deal-count">{{ selectedOnStep }} <span>/ {{ currentStep.required }}</span></span>
              </header>

              <div v-if="isBluffStep" class="deal-bluff-preview" aria-label="Выбранные блефы">
                <button v-for="index in 3" :key="index" type="button" :disabled="submitting || !selectedBluffs[index - 1]" :aria-label="selectedBluffs[index - 1] ? `Убрать блеф ${selectedBluffs[index - 1].name}` : `Блеф ${index}`" @click="selectCurrentRole(selectedBluffs[index - 1].id)">
                  <img v-if="selectedBluffs[index - 1]" :src="selectedBluffs[index - 1].image" alt="" /><i v-else class="ri-add-line" aria-hidden="true"></i>
                  <span>{{ selectedBluffs[index - 1]?.name || 'Блеф' }}</span>
                </button>
              </div>

              <ul class="role-deal-token-grid" :aria-label="`Выбор: ${currentStep.title}`">
                <li v-for="role in currentStep.roles" :key="role.id">
                  <div class="deal-role" :class="{ 'is-selected': isCurrentRoleSelected(role.id) }">
                    <Token :team="role.team" :selected="isCurrentRoleSelected(role.id)" :image-src="role.image || ''" :arc-label="role.name" :tooltip="role.ability || ''" :aria-label="`Выбрать роль ${role.name}`" :aria-pressed="isCurrentRoleSelected(role.id)" :disabled="submitting || (isBluffStep && selectedBluffRoleIds.length === 3 && !isCurrentRoleSelected(role.id))" @click="selectCurrentRole(role.id)" />
                    <i v-if="isCurrentRoleSelected(role.id)" class="deal-role-check ri-check-line" aria-hidden="true"></i>
                    <div v-if="!isBluffStep && showCounterControls(currentStep.id, role.id)" class="role-deal-token-counter">
                      <button type="button" :disabled="submitting || selectedCount(currentStep.id, role.id) <= 1" :aria-label="`Уменьшить количество роли ${role.name}`" @click="decrementSelection(currentStep.id, role.id)">−</button>
                      <span>{{ selectedCount(currentStep.id, role.id) }}</span>
                      <button type="button" :disabled="submitting" :aria-label="`Увеличить количество роли ${role.name}`" @click="incrementSelection(currentStep.id, role.id)">+</button>
                    </div>
                  </div>
                </li>
              </ul>
              <p v-if="!currentStep.roles.length" class="deal-empty">Для этого этапа нет доступных ролей. Можно перейти дальше.</p>
            </section>
          </AnimatedContent>
        </div>

        <footer class="role-deal-actions">
          <p v-if="isBluffStep && !isReadyToDistribute" class="deal-error" role="status">
            {{ remainingSeats > 0 ? `Выберите ещё ${remainingSeats} ролей на предыдущих этапах.` : `Уберите ${-remainingSeats} лишних ролей на предыдущих этапах.` }}
          </p>
          <p v-if="errorMessage" class="deal-error" role="alert">{{ errorMessage }}</p>
          <div class="role-deal-actions-buttons">
            <button type="button" class="role-deal-action" :disabled="submitting" @click="stepIndex ? changeStep(stepIndex - 1) : closeModal()">{{ stepIndex ? 'Назад' : 'Отмена' }}</button>
            <div class="deal-next-actions">
              <button v-if="isBluffStep" type="button" class="deal-defer" :disabled="submitting || !isReadyToDistribute" @click="submitDistribute(true)">Блефы позже</button>
              <button v-if="!isBluffStep" type="button" class="role-deal-action is-primary" :disabled="submitting" @click="changeStep(stepIndex + 1)">Далее</button>
              <button v-else type="button" class="role-deal-action is-primary" :disabled="submitting || !isReadyToDistribute || selectedBluffRoleIds.length !== 3" @click="submitDistribute(false)">{{ submitting ? 'Раздаём…' : 'Раздать роли' }}</button>
            </div>
          </div>
        </footer>
      </template>
      <div v-else class="role-deal-unavailable"><p>Раздача доступна на этапе ожидания начала. Для новой партии сначала очистите гримуар.</p></div>
    </section>
  </div>
</template>

<style scoped lang="scss" src="@/assets/scss/components/role-deal-modal.scss"></style>
