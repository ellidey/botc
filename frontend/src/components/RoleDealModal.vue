<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import Token from '@/components/Token.vue'
import AnimatedContent from '@/components/AnimatedContent.vue'
import InfoTooltip from '@/components/InfoTooltip.vue'

const props = defineProps({
  initialBluffRoleIds: { type: Array, default: () => [] },
  assignedRoleIds: { type: Array, default: () => [] },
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
  totalPlayersCount: { type: Number, default: 0 },
  alreadyAssignedPlayersCount: { type: Number, default: 0 },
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
const reminderOnlyRoleHints = new Map([
  ['drunk', 'Добавьте на одного горожанина больше и поставьте ему жетон напоминания «Пьяница».'],
  ['lilmonsta', 'Выберите ещё одного приспешника и поставьте жетон «Демон» на приспешника, который нянчится с Малышом Монстром.'],
])

const selectedTownsfolkRoleIds = ref([])
const selectedOutsiderRoleIds = ref([])
const selectedMinionRoleIds = ref([])
const selectedDemonRoleIds = ref([])
const selectedBluffRoleIds = ref([])
const stepIndex = ref(0)
const draftRoleIds = computed(() => [
  ...selectedTownsfolkRoleIds.value, ...selectedOutsiderRoleIds.value,
  ...selectedMinionRoleIds.value, ...selectedDemonRoleIds.value,
])
const assignedRoleIds = computed(() => props.assignedRoleIds.map(normalizeRoleId).filter(Boolean))
const assignedRoleCounts = computed(() => {
  const counts = new Map()
  for (const id of assignedRoleIds.value) counts.set(id, (counts.get(id) ?? 0) + 1)
  return counts
})
const selectedGameRoleIds = computed(() => [...assignedRoleIds.value, ...draftRoleIds.value])
const isVillageIdiot = (roleId) => normalizeRoleId(roleId) === 'villageidiot'
const bluffRoles = computed(() => {
  const inPlay = new Set(selectedGameRoleIds.value)
  return props.roles.filter(role => ['townsfolk', 'outsider'].includes(role.team)
    && normalizeRoleId(role.id) !== 'drunk'
    && (props.popeActive || isVillageIdiot(role.id) || !inPlay.has(normalizeRoleId(role.id))))
})
const totalSelected = computed(() => selectedGameRoleIds.value.length)
const remainingSeats = computed(() => Math.max(0, Number(props.seatsCount) || 0) - totalSelected.value)
const requiredTownsfolkForSelection = computed(() => Math.max(
  0,
  Number(props.seatsCount) - ['demon', 'minion', 'outsider'].reduce((sum, team) => sum + selectedTeamCount(team), 0),
))
const steps = computed(() => [
  { id: 'demon', title: 'Демон', icon: 'ri-skull-line', roles: demonRoles.value, required: props.requiredDemon, hint: 'Выберите демона, который будет в этой партии.' },
  { id: 'minion', title: 'Приспешники', icon: 'ri-sword-line', roles: minionRoles.value, required: props.requiredMinion, hint: 'Соберите команду зла. Некоторые роли меняют состав игры.' },
  { id: 'outsider', title: 'Изгои', icon: 'ri-user-unfollow-line', roles: outsiderRoles.value, required: props.requiredOutsider, hint: 'Выберите изгоев с учётом способностей выбранных персонажей.' },
  { id: 'townsfolk', title: 'Горожане', icon: 'ri-group-line', roles: townsfolkRoles.value, required: requiredTownsfolkForSelection.value, hint: 'Дополните состав горожанами до нужного числа игроков.' },
  { id: 'bluffs', title: 'Блефы', icon: 'ri-ghost-line', roles: bluffRoles.value, required: 3, hint: 'Выберите три хорошие роли, которых нет в игре. Они станут блефами демона.' },
])
const currentStep = computed(() => steps.value[stepIndex.value])
const isBluffStep = computed(() => currentStep.value.id === 'bluffs')
const selectedOnStep = computed(() => isBluffStep.value ? selectedBluffRoleIds.value.length : selectedTeamCount(currentStep.value.id))
const totalPlayerCount = computed(() => Math.max(0, Number(props.totalPlayersCount) || Number(props.seatsCount) || 0))
const selectedPlayerCount = computed(() => Math.min(
  totalPlayerCount.value,
  totalSelected.value + Math.max(0, Number(props.alreadyAssignedPlayersCount) || 0),
))
const roleById = computed(() => new Map(props.roles.map(role => [normalizeRoleId(role.id), role])))
const selectedBluffs = computed(() => selectedBluffRoleIds.value.map(id => roleById.value.get(id)).filter(Boolean))

function selectCurrentRole(roleId) {
  if (props.submitting) return
  const id = normalizeRoleId(roleId)
  if (!isBluffStep.value) {
    if (reminderOnlyRoleHints.has(id) || isAssignedRoleLocked(id)) return
    handleRoleSelect(currentStep.value.id, roleId)
    return
  }
  if (selectedBluffRoleIds.value.includes(id)) selectedBluffRoleIds.value = selectedBluffRoleIds.value.filter(value => value !== id)
  else if ((props.popeActive || isVillageIdiot(id) || !selectedGameRoleIds.value.includes(id)) && selectedBluffRoleIds.value.length < 3) selectedBluffRoleIds.value = [...selectedBluffRoleIds.value, id]
}

function isCurrentRoleSelected(roleId) {
  return isBluffStep.value ? selectedBluffRoleIds.value.includes(normalizeRoleId(roleId)) : isSelected(currentStep.value.id, roleId)
}

function reminderOnlyRoleHint(role) {
  return reminderOnlyRoleHints.get(normalizeRoleId(role?.id))
}

function assignedCount(roleId) {
  return assignedRoleCounts.value.get(normalizeRoleId(roleId)) ?? 0
}

function isAssignedRoleLocked(roleId) {
  return !isBluffStep.value && assignedCount(roleId) > 0
    && !roleSupportsDuplicateSelection(currentStep.value.id, roleId)
}

function roleSelectionHint(role) {
  const hint = reminderOnlyRoleHint(role) || role.ability || ''
  if (isBluffStep.value || assignedCount(role.id) === 0) return hint
  return ['Уже назначена на столе.', hint].filter(Boolean).join('\n')
}

function changeStep(index) {
  if (!props.submitting) stepIndex.value = Math.max(0, Math.min(4, index))
}

watch(bluffRoles, roles => {
  const available = new Set(roles.map(role => normalizeRoleId(role.id)))
  selectedBluffRoleIds.value = selectedBluffRoleIds.value.filter(id => available.has(id))
})

watch([selectedGameRoleIds, () => props.popeActive], ([roleIds, popeActive]) => {
  if (popeActive) return
  const inPlay = new Set(roleIds.map(normalizeRoleId))
  selectedBluffRoleIds.value = selectedBluffRoleIds.value.filter((id) => isVillageIdiot(id) || !inPlay.has(normalizeRoleId(id)))
}, { flush: 'sync' })

function normalizeRoleId(value) {
  if (value === null || value === undefined) {
    return ''
  }

  return String(value).trim().toLowerCase()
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

function draftCount(target, roleId) {
  const normalizedRoleId = normalizeRoleId(roleId)
  if (!normalizedRoleId) {
    return 0
  }

  return selectionListRef(target).value.reduce(
    (count, currentRoleId) => count + (normalizeRoleId(currentRoleId) === normalizedRoleId ? 1 : 0),
    0,
  )
}

function selectedCount(target, roleId) {
  return assignedCount(roleId) + draftCount(target, roleId)
}

function selectedTeamCount(target) {
  const assignedCountInTeam = assignedRoleIds.value.filter(id => roleById.value.get(id)?.team === target).length
  return assignedCountInTeam + selectionListRef(target).value.length
}

function roleSupportsDuplicateSelection(target, roleId) {
  const normalizedRoleId = normalizeRoleId(roleId)
  return (props.popeActive && (target === 'townsfolk' || target === 'outsider'))
    || (target === 'townsfolk' && normalizedRoleId === 'villageidiot')
}

function showCounterControls(target, roleId) {
  return roleSupportsDuplicateSelection(target, roleId) && isSelected(target, roleId)
}

const selectedRoleDealReminders = computed(() => {
  const selectedRoleIds = new Set(selectedGameRoleIds.value)

  return props.roles.filter((role) => {
    const roleId = normalizeRoleId(role?.id)
    return Boolean(roleId && selectedRoleIds.has(roleId)
      && (roleHasSetupFlag(role) || (Array.isArray(role?.special) && role.special.length > 0)))
  }).flatMap((role) => {
    const reminders = []
    if (roleHasSetupFlag(role)) {
      const ability = String(role.ability ?? '').trim()
      const compositionChange = ability.match(/\[([^\]]+)\]\s*$/)?.[1]?.trim()
      reminders.push({
        key: `${role.id}:setup`,
        title: role.name,
        image: role.image,
        text: compositionChange
          ? `Учитывайте поправку к составу: ${compositionChange}.`
          : `Учитывайте при подборе состава: ${ability || 'роль меняет состав партии'}.`,
      })
    }

    ;(Array.isArray(role.special) ? role.special : [])
      .filter((special) => {
        const name = String(special?.name ?? '').trim().toLowerCase()
        const type = String(special?.type ?? '').trim().toLowerCase()
        const time = String(special?.time ?? '').trim().toLowerCase()
        return special?.affects_role_deal === true
          || ['setup', 'role_deal', 'role-deal', 'distribution'].includes(name)
          || ['setup', 'role_deal', 'role-deal', 'distribution'].includes(type)
          || ['setup', 'role_deal', 'role-deal', 'distribution'].includes(time)
      })
      .forEach((special, index) => {
      const name = String(special?.name ?? '').trim().toLowerCase()
      const type = String(special?.type ?? '').trim().toLowerCase()
      reminders.push({
        key: `${role.id}:special:${index}`,
        title: role.name,
        image: role.image,
        text: `Учитывайте особое правило при раздаче${name ? ` «${name}»` : ''}${type ? ` (${type})` : ''}.`,
      })
    })

    return reminders
  })
})

const storytellerDealReminders = computed(() => [
  ...selectedRoleDealReminders.value,
  ...(props.popeActive ? [{ key: 'npc:pope', title: 'Папа', image: '/images/fabled/pope.webp', text: 'Хорошие роли могут повторяться. Используйте счётчик под ролью и проверьте, чтобы итоговый состав соответствовал числу игроков.' }] : []),
  ...(props.gardenerActive ? [{ key: 'npc:gardener', title: 'Садовник', image: '/images/fabled/gardener.webp', text: 'Раздача скрытая: роли останутся в гримуаре и не откроются игрокам. После раздачи вручную покажите роли игрокам.' }] : []),
  ...(props.torActive ? [{ key: 'npc:tor', title: 'Тор', image: '/images/fabled/tor.webp', text: 'Назначенные роли не открываются игрокам автоматически; сохраняйте их скрытыми до нужного момента.' }] : []),
])

const isReadyToDistribute = computed(() => draftRoleIds.value.length > 0 && remainingSeats.value === 0)

const canDistributeRoles = computed(() => props.isAvailable === true)

function resetSelection() {
  selectedTownsfolkRoleIds.value = []
  selectedOutsiderRoleIds.value = []
  selectedMinionRoleIds.value = []
  selectedDemonRoleIds.value = []
  const availableBluffs = new Set(bluffRoles.value.map(role => normalizeRoleId(role.id)))
  selectedBluffRoleIds.value = [...new Set(props.initialBluffRoleIds.map(normalizeRoleId))]
    .filter(id => availableBluffs.has(id))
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

  if (draftCount(target, normalizedRoleId) === 0 || selectedCount(target, normalizedRoleId) <= 1) {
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
  if (roleSupportsDuplicateSelection(target, roleId)) {
    if (draftCount(target, roleId) > 0) {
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
  const inPlay = new Set(selectedGameRoleIds.value.map(normalizeRoleId))
  const availableBluffIds = props.popeActive
    ? [...selectedBluffRoleIds.value]
    : selectedBluffRoleIds.value.filter((id) => isVillageIdiot(id) || !inPlay.has(normalizeRoleId(id)))
  const hasReminderOnlyRole = draftRoleIds.value.some(id => reminderOnlyRoleHints.has(id))
  if (props.submitting || !canDistributeRoles.value || hasReminderOnlyRole || !isReadyToDistribute.value || (!deferBluffs && availableBluffIds.length !== 3)) {
    return
  }

  emit('distribute', {
    bluffRoleIds: deferBluffs ? null : availableBluffIds,
    townsfolkRoleIds: [...selectedTownsfolkRoleIds.value],
    outsiderRoleIds: [...selectedOutsiderRoleIds.value],
    minionRoleIds: [...selectedMinionRoleIds.value],
    demonRoleIds: [...selectedDemonRoleIds.value],
  })
}

watch(
  () => [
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
        <div class="deal-header-copy">
          <h3>Подготовка партии</h3>
          <p>Выберите роли и блефы демона</p>
        </div>
        <div class="deal-header-actions">
          <div class="deal-player-progress" :aria-label="`Выбрано игроков: ${selectedPlayerCount} из ${totalPlayerCount}`">
            <strong>{{ selectedPlayerCount }}</strong><span>/</span><span>{{ totalPlayerCount }}</span><small>игроков</small>
          </div>
          <button type="button" class="role-deal-modal-close" :disabled="submitting" aria-label="Закрыть" @click="closeModal"><i class="ri-close-line" aria-hidden="true"></i></button>
        </div>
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
                  <div class="deal-role" :class="{ 'is-selected': isCurrentRoleSelected(role.id), 'is-unavailable': reminderOnlyRoleHint(role) }">
                    <Token
                      :class="{ 'role-deal-reminder-only-token': reminderOnlyRoleHint(role) }"
                      :team="role.team"
                      :selected="isCurrentRoleSelected(role.id)"
                      :image-src="role.image || ''"
                      :arc-label="role.name"
                      :tooltip="roleSelectionHint(role)"
                      :aria-label="reminderOnlyRoleHint(role) || isAssignedRoleLocked(role.id) ? role.name : `Выбрать роль ${role.name}`"
                      :aria-pressed="isCurrentRoleSelected(role.id)"
                      :aria-disabled="Boolean(reminderOnlyRoleHint(role)) || isAssignedRoleLocked(role.id) || undefined"
                      :disabled="submitting || (isBluffStep && selectedBluffRoleIds.length === 3 && !isCurrentRoleSelected(role.id))"
                      @click="selectCurrentRole(role.id)"
                    />
                    <i v-if="isCurrentRoleSelected(role.id) && !showCounterControls(currentStep.id, role.id)" class="deal-role-check ri-check-line" aria-hidden="true"></i>
                    <div v-if="!isBluffStep && showCounterControls(currentStep.id, role.id)" class="role-deal-token-counter">
                      <button type="button" :disabled="submitting || draftCount(currentStep.id, role.id) === 0 || selectedCount(currentStep.id, role.id) <= 1" :aria-label="`Уменьшить количество роли ${role.name}`" @click="decrementSelection(currentStep.id, role.id)">−</button>
                      <span>{{ selectedCount(currentStep.id, role.id) }}</span>
                      <button type="button" :disabled="submitting || totalSelected >= seatsCount" :aria-label="`Увеличить количество роли ${role.name}`" @click="incrementSelection(currentStep.id, role.id)">+</button>
                    </div>
                  </div>
                </li>
              </ul>
              <p v-if="!currentStep.roles.length" class="deal-empty">Для этого этапа нет доступных ролей. Можно перейти дальше.</p>

            </section>
          </AnimatedContent>
        </div>

        <footer class="role-deal-actions">
          <p v-if="!submitting && isBluffStep && !isReadyToDistribute" class="deal-error" role="status">
            {{ remainingSeats > 0 ? `Выберите ещё ${remainingSeats} ролей на предыдущих этапах.` : remainingSeats < 0 ? `Уберите ${-remainingSeats} лишних ролей на предыдущих этапах.` : 'Все места уже получили роли.' }}
          </p>
          <p v-if="errorMessage" class="deal-error" role="alert">{{ errorMessage }}</p>
          <aside v-if="storytellerDealReminders.length" class="deal-storyteller-reminders" aria-label="Напоминания рассказчику">
            <h5>Напоминания</h5>
            <div class="deal-reminder-cards">
              <InfoTooltip v-for="reminder in storytellerDealReminders" :key="reminder.key">
                <template #default="{ tooltipId }">
                  <button type="button" class="deal-reminder-card" :aria-label="`Подсказка: ${reminder.title}`" :aria-describedby="tooltipId">
                    <img v-if="reminder.image" :src="reminder.image" alt="" aria-hidden="true" />
                    <span>{{ reminder.title }}</span>
                  </button>
                </template>
                <template #content>
                  <strong>{{ reminder.title }}</strong>
                  <p>{{ reminder.text }}</p>
                </template>
              </InfoTooltip>
            </div>
          </aside>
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
      <div v-else class="role-deal-unavailable"><p>Для новой партии сначала очистите гримуар.</p></div>
    </section>
  </div>
</template>

<style scoped lang="scss" src="@/assets/scss/components/role-deal-modal.scss"></style>
