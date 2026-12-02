<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import Token from '@/components/Token.vue'
import { getTableSeatNumber } from '@/lib/tableSeatNumber'
import { useNightStatements, shouldInsertNightBreak } from '@/features/play/useNightStatements'
import RoleSelectModal from '@/components/RoleSelectModal.vue'
import NightInfoHints from '@/components/NightInfoHints.vue'

const props = defineProps({
  visible: {
    type: Boolean,
    default: true,
  },
  isFirstNight: {
    type: Boolean,
    default: false,
  },
  seatId: {
    type: Number,
    default: 0,
  },
  seatIds: {
    type: Array,
    default: () => [],
  },
  members: {
    type: Array,
    default: () => [],
  },
  roles: {
    type: Array,
    default: () => [],
  },
  travelers: {
    type: Array,
    default: () => [],
  },
  bluffRoleIds: {
    type: Array,
    default: () => [null, null, null],
  },
  bluffCharacters: {
    type: Array,
    default: () => [],
  },
  bluffSelectableCharacters: {
    type: Array,
    default: () => [],
  },
  seatRoleIds: {
    type: Object,
    default: () => ({}),
  },
  seatTokenRoles: {
    type: Object,
    default: () => ({}),
  },
  targetRole: {
    type: Object,
    default: null,
  },
  storytellerHints: { type: Array, default: () => [] },
})

const emit = defineEmits(['close', 'pick-player', 'submit-sequence', 'update-bluff-roles'])

const selectedCards = ref([])
const rolePickerOpen = ref(false)
const bluffPickerOpen = ref(false)
const bluffRolePickerOpen = ref(false)
const activeBluffPickerSlot = ref(null)
const bluffDraftSlots = ref([null, null, null])
const customMessageModalOpen = ref(false)
const customMessageDraft = ref('')
const customMessageInputRef = ref(null)
const ROLE_TEAM_TONE_MAP = Object.freeze({
  townsfolk: 'townsfolk',
  outsider: 'outsider',
  minion: 'minion',
  demon: 'demon',
  traveler: 'traveler',
})

const quickCards = [
  { id: 'understood', label: 'Понятно', icon: 'ri-check-double-line' },
  { id: 'yes', label: 'Да', icon: 'ri-check-line' },
  { id: 'no', label: 'Нет', icon: 'ri-close-line' },
  { id: 'good', label: 'Добро', icon: 'ri-sparkling-2-line' },
  { id: 'evil', label: 'Зло', icon: 'ri-skull-line' },
]

const numberCards = Array.from({ length: 7 }, (_, index) => ({
  id: `number-${index}`,
  label: String(index),
  kind: 'number',
}))

const actionCards = [
  { id: 'player', label: 'Игрок', icon: 'ri-user-3-line', kind: 'action' },
  { id: 'role', label: 'Роль', icon: 'ri-shield-user-line', kind: 'action' },
  { id: 'custom-message', label: 'Пользовательское сообщение', icon: 'ri-chat-1-line', kind: 'action' },
]

const statementCards = [
  { id: 'use-your-ability', label: 'Использовать вашу способность?', icon: 'ri-magic-line', kind: 'statement', tone: 'neutral' },
  { id: 'make-a-choice', label: 'Сделайте выбор.', icon: 'ri-checkbox-multiple-line', kind: 'statement', tone: 'neutral' },
  { id: 'these-are-your-bluffs', label: 'Это ваши блефы', icon: 'ri-ghost-line', kind: 'statement', tone: 'red' },
  { id: 'this-is-demon', label: 'Это демон', icon: 'ri-skull-2-line', kind: 'statement', tone: 'red' },
  { id: 'these-are-your-minions', label: 'Это ваши приспешники', icon: 'ri-sword-line', kind: 'statement', tone: 'red' },
  { id: 'you-are-now', label: 'Вы теперь', icon: 'ri-repeat-line', kind: 'statement', tone: 'purple' },
  { id: 'this-player', label: 'Этот игрок', icon: 'ri-user-shared-line', kind: 'statement', tone: 'purple' },
  { id: 'this-role-chose-you', label: 'Эта роль выбрала вас', icon: 'ri-focus-3-line', kind: 'statement', tone: 'purple' },
]

function extractSeatNumber(value) {
  const rawValue = String(value ?? '').trim().toLowerCase()
  if (!rawValue) {
    return null
  }

  const seatMatch = rawValue.match(/^seat[-_\s]?(\d+)$/)
  const numericMatch = rawValue.match(/^(\d+)$/)
  const parsed = Number(seatMatch?.[1] ?? numericMatch?.[1] ?? 0)
  return Number.isInteger(parsed) && parsed > 0 ? parsed : null
}

const normalizedSeatId = computed(() => {
  const seatId = Number(props.seatId ?? 0)
  return Number.isInteger(seatId) && seatId > 0 ? seatId : null
})

const wakeTargetMember = computed(() => {
  const seatId = normalizedSeatId.value
  if (!seatId) {
    return null
  }

  return props.members.find((member) => extractSeatNumber(member?.table_seat) === seatId) ?? null
})

const wakeTargetLabel = computed(() => {
  const memberName = String(wakeTargetMember.value?.name ?? '').trim()
  if (memberName) {
    return memberName
  }

  const seatId = normalizedSeatId.value
  return seatId ? `Место ${getTableSeatNumber(props.seatIds, seatId)}` : ''
})

const wakeModalTitle = computed(() => {
  const targetLabel = wakeTargetLabel.value
  return targetLabel ? `Разбудить: ${targetLabel}` : 'Разбудить'
})

const wakeTargetRoleName = computed(() => String(props.targetRole?.name ?? '').trim() || 'Роль не выбрана')
const wakeTargetRoleImage = computed(() => String(props.targetRole?.image ?? '').trim())
const canSendGrimoire = computed(() => ['spy', 'widow'].includes(String(props.targetRole?.id ?? '').trim().toLowerCase()))
const wakeTargetRoleReminder = computed(() => {
  if (!props.targetRole || typeof props.targetRole !== 'object') {
    return ''
  }

  const reminder = props.isFirstNight
    ? props.targetRole.firstNightReminder
    : props.targetRole.otherNightReminder

  return String(reminder ?? '').trim()
})
const wakeTargetRoleReminderTitle = computed(() => (props.isFirstNight ? 'Инструкция первой ночи' : 'Инструкция другой ночи'))
const wakeSelectableRoles = computed(() =>
  (Array.isArray(props.roles) ? props.roles : []).filter((role) => role && typeof role === 'object'),
)
const wakeSelectableTravelers = computed(() =>
  (Array.isArray(props.travelers) ? props.travelers : []).filter((traveler) => traveler && typeof traveler === 'object'),
)
const wakeBluffRoles = computed(() =>
  (Array.isArray(props.bluffCharacters) ? props.bluffCharacters : []).filter((role) => role && typeof role === 'object'),
)
const wakeSelectableBluffRoles = computed(() =>
  (Array.isArray(props.bluffSelectableCharacters) ? props.bluffSelectableCharacters : []).filter((role) => role && typeof role === 'object'),
)
const wakeRoleMap = computed(() => {
  const roleMap = new Map()

  wakeSelectableRoles.value.forEach((role) => {
    const roleId = normalizeRoleSelectionId(role?.id)
    if (!roleId) {
      return
    }

    roleMap.set(roleId, role)
  })

  wakeSelectableTravelers.value.forEach((traveler) => {
    const travelerId = normalizeRoleSelectionId(traveler?.tokenRoleId ?? `traveler:${traveler?.id}`)
    if (!travelerId) {
      return
    }

    roleMap.set(travelerId, traveler)
  })

  return roleMap
})
const wakeBluffRoleMap = computed(() => {
  const roleMap = new Map()

  wakeBluffRoles.value.forEach((role) => {
    const roleId = normalizeRoleSelectionId(role?.id)
    if (!roleId) {
      return
    }

    roleMap.set(roleId, role)
  })

  return roleMap
})
const wakeSeatEntries = computed(() =>
  (Array.isArray(props.seatIds) ? props.seatIds : [])
    .map((value) => Number(value))
    .filter((value) => Number.isInteger(value) && value > 0)
    .map((seatId) => {
      const member = props.members.find((entry) => extractSeatNumber(entry?.table_seat) === seatId) ?? null
      const roleId = normalizeRoleSelectionId(props.seatRoleIds?.[seatId])
      const boardRole = props.seatTokenRoles?.[seatId]
      const role = boardRole && typeof boardRole === 'object'
        ? boardRole
        : (roleId ? wakeRoleMap.value.get(roleId) ?? null : null)
      const label = String(member?.name ?? '').trim() || `Место ${getTableSeatNumber(props.seatIds, seatId)}`

      return {
        seatId,
        member,
        roleId,
        role,
        label,
      }
    }),
)
const activeBluffRoleId = computed(() => {
  const slotIndex = Number(activeBluffPickerSlot.value)
  if (!Number.isInteger(slotIndex) || slotIndex < 0 || slotIndex > 2) {
    return null
  }

  return bluffDraftSlots.value[slotIndex] ?? null
})
const bluffDraftDisplaySlots = computed(() =>
  bluffDraftSlots.value.map((roleId, index) => {
    const normalizedRoleId = normalizeRoleSelectionId(roleId)
    const role = normalizedRoleId ? wakeBluffRoleMap.value.get(normalizedRoleId) ?? null : null
    const roleName = String(role?.name ?? '').trim()

    return {
      index,
      roleId: normalizedRoleId,
      role,
      ariaLabel: roleName ? `Блеф ${index + 1}: ${roleName}` : `Выбрать роль для блефа ${index + 1}`,
      imageSrc: String(role?.image ?? '').trim(),
      arcLabel: roleName,
      tooltip: String(role?.ability ?? '').trim(),
      team: String(role?.team ?? '').trim(),
      selected: Boolean(normalizedRoleId),
    }
  }),
)

const statements = useNightStatements({
  append: pushCard,
  entries: wakeSeatEntries,
  targetRole: () => props.targetRole,
  pickPlayer: () => emit('pick-player'),
  pickRole: () => { rolePickerOpen.value = true },
})

function appendPlayerSelection(selection) { statements.appendPlayerSelection(selection) }

function getRoleTone(team) {
  return ROLE_TEAM_TONE_MAP[String(team ?? '').trim()] ?? ''
}

function normalizeBluffRoleIds(value) {
  const normalized = Array.isArray(value) ? value.slice(0, 3) : []

  while (normalized.length < 3) {
    normalized.push(null)
  }

  return normalized.map((roleId) => {
    const normalizedRoleId = normalizeRoleSelectionId(roleId)
    return normalizedRoleId || null
  })
}

function pushCard(card) {
  const label = String(card?.label ?? '').trim()
  if (!label) {
    return
  }

  selectedCards.value = [
    ...selectedCards.value,
    {
      id: `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
      kind: String(card?.kind ?? 'text').trim() || 'text',
      label,
      icon: String(card?.icon ?? '').trim(),
      imageSrc: String(card?.imageSrc ?? '').trim(),
      tone: String(card?.tone ?? '').trim(),
      lineBreak: card?.lineBreak !== false,
    },
  ]
}

function appendSequenceCard(card) {
  pushCard(card)
}

function removeCard(cardId) {
  selectedCards.value = selectedCards.value.filter((card) => card.id !== cardId)
}

function clearCards() {
  selectedCards.value = []
}

function closeCustomMessageModal() {
  customMessageModalOpen.value = false
  customMessageDraft.value = ''
}

function openBluffPicker() {
  bluffDraftSlots.value = normalizeBluffRoleIds(props.bluffRoleIds)
  activeBluffPickerSlot.value = null
  bluffRolePickerOpen.value = false
  bluffPickerOpen.value = true
}

function closeBluffPicker() {
  bluffRolePickerOpen.value = false
  activeBluffPickerSlot.value = null
  bluffPickerOpen.value = false
  bluffDraftSlots.value = normalizeBluffRoleIds(props.bluffRoleIds)
}

function openBluffRolePicker(slotIndex) {
  const normalizedSlotIndex = Number(slotIndex)
  if (!Number.isInteger(normalizedSlotIndex) || normalizedSlotIndex < 0 || normalizedSlotIndex > 2) {
    return
  }

  activeBluffPickerSlot.value = normalizedSlotIndex
  bluffRolePickerOpen.value = true
}

function closeBluffRolePicker() {
  bluffRolePickerOpen.value = false
  activeBluffPickerSlot.value = null
}

function handleBluffRoleSelect(roleId) {
  const slotIndex = Number(activeBluffPickerSlot.value)
  if (!Number.isInteger(slotIndex) || slotIndex < 0 || slotIndex > 2) {
    bluffRolePickerOpen.value = false
    return
  }

  const normalizedRoleId = normalizeRoleSelectionId(roleId)
  bluffDraftSlots.value[slotIndex] = normalizedRoleId || null
  closeBluffRolePicker()
}

function clearBluffRoleSelection() {
  const slotIndex = Number(activeBluffPickerSlot.value)
  if (!Number.isInteger(slotIndex) || slotIndex < 0 || slotIndex > 2) {
    bluffRolePickerOpen.value = false
    return
  }

  bluffDraftSlots.value[slotIndex] = null
  closeBluffRolePicker()
}

function acceptBluffPicker() {
  const nextBluffRoleIds = normalizeBluffRoleIds(bluffDraftSlots.value)
  emit('update-bluff-roles', nextBluffRoleIds)

  pushCard(statementCards.find((card) => card.id === 'these-are-your-bluffs'))

  nextBluffRoleIds.forEach((roleId) => {
    if (!roleId) {
      return
    }

    const role = wakeBluffRoleMap.value.get(roleId) ?? null
    const label = String(role?.name ?? '').trim()
    if (!label) {
      return
    }

    appendSequenceCard({
      kind: 'role',
      label,
      imageSrc: String(role?.image ?? '').trim(),
      tone: getRoleTone(role?.team),
      lineBreak: false,
    })
  })

  bluffPickerOpen.value = false
  bluffRolePickerOpen.value = false
  activeBluffPickerSlot.value = null
}

function closeModal() {
  rolePickerOpen.value = false
  bluffRolePickerOpen.value = false
  bluffPickerOpen.value = false
  activeBluffPickerSlot.value = null
  closeCustomMessageModal()
  emit('close')
}

function submitSequence() {
  if (selectedCards.value.length === 0) {
    return
  }

  emit(
    'submit-sequence',
    selectedCards.value.map((card) => ({
      id: card.id,
      kind: card.kind,
      label: card.label,
      icon: card.icon,
      imageSrc: card.imageSrc,
      tone: card.tone,
      lineBreak: card.lineBreak,
    })),
  )

  closeModal()
}

function openCustomMessageModal() {
  customMessageDraft.value = ''
  customMessageModalOpen.value = true
  nextTick(() => {
    customMessageInputRef.value?.focus?.()
  })
}

function submitCustomMessage() {
  const label = String(customMessageDraft.value ?? '').trim()
  if (!label) {
    closeCustomMessageModal()
    return
  }

  appendSequenceCard({
    kind: 'text',
    label,
  })
  closeCustomMessageModal()
}

function appendSeatCard(seatEntry, tone = '') {
  if (!seatEntry || typeof seatEntry !== 'object') {
    return
  }

  appendSequenceCard({
    kind: 'action',
    label: String(seatEntry.label ?? '').trim() || `Место ${getTableSeatNumber(props.seatIds, seatEntry.seatId)}`,
    icon: 'ri-user-3-line',
    tone: String(tone ?? '').trim(),
    lineBreak: false,
  })
}

function handleActionCardClick(card) {
  const actionId = String(card?.id ?? '')

  if (actionId === 'player') {
    statements.reset()
    emit('pick-player')
    return
  }

  if (actionId === 'role') {
    statements.reset()
    rolePickerOpen.value = true
    return
  }

  if (actionId === 'custom-message') {
    openCustomMessageModal()
    return
  }

  pushCard(card)
}

function handleStatementCardClick(card) {
  if (statements.handleStatement(card)) return

  const statementId = String(card?.id ?? '').trim()

  if (statementId === 'these-are-your-bluffs') {
    openBluffPicker()
    return
  }

  pushCard(card)

  if (statementId === 'this-is-demon') {
    const demonSeat = wakeSeatEntries.value.find((entry) => String(entry?.role?.team ?? '').trim() === 'demon')
    if (demonSeat) {
      appendSeatCard(demonSeat, getRoleTone(demonSeat.role?.team))
    }

    return
  }

  if (statementId === 'these-are-your-minions') {
    wakeSeatEntries.value
      .filter((entry) => String(entry?.role?.team ?? '').trim() === 'minion')
      .forEach((entry) => {
        appendSeatCard(entry, getRoleTone(entry.role?.team))
      })
  }
}

function normalizeRoleSelectionId(value) {
  if (value === null || value === undefined) {
    return ''
  }

  return String(value).trim()
}

function handleWakeRoleSelect(roleId) {
  const normalizedRoleId = normalizeRoleSelectionId(roleId)
  if (!normalizedRoleId) {
    rolePickerOpen.value = false
    return
  }

  const selectedRole =
    wakeSelectableRoles.value.find((role) => normalizeRoleSelectionId(role.id) === normalizedRoleId) ??
    wakeSelectableTravelers.value.find((traveler) => normalizeRoleSelectionId(traveler.tokenRoleId ?? `traveler:${traveler.id}`) === normalizedRoleId) ??
    null

  const label = String(selectedRole?.name ?? '').trim()
  if (!label) {
    rolePickerOpen.value = false
    return
  }

  if (!statements.appendSelectedRole(selectedRole)) {
    appendSequenceCard({
      kind: 'role',
      label,
      imageSrc: String(selectedRole?.image ?? '').trim(),
      tone: getRoleTone(selectedRole?.team),
    })
  }

  rolePickerOpen.value = false
}

function closeWakeRolePicker() {
  statements.reset()
  rolePickerOpen.value = false
}

function handleEscape(event) {
  if (event.key !== 'Escape') {
    return
  }

  if (customMessageModalOpen.value) {
    closeCustomMessageModal()
    return
  }

  if (bluffRolePickerOpen.value) {
    closeBluffRolePicker()
    return
  }

  if (rolePickerOpen.value) {
    statements.reset()
    rolePickerOpen.value = false
    return
  }

  if (bluffPickerOpen.value) {
    closeBluffPicker()
    return
  }

  closeModal()
}

onMounted(() => {
  window.addEventListener('keydown', handleEscape)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleEscape)
})

defineExpose({
  appendPlayerSelection,
  appendSequenceCard,
})
</script>

<template>
  <div class="modal-group">
    <Transition name="modal" :duration="180">
      <div
        v-show="visible && !rolePickerOpen && !customMessageModalOpen && !bluffPickerOpen && !bluffRolePickerOpen"
        class="wake-info-modal-backdrop"
        @click.self="closeModal"
      >
        <section class="wake-info-modal" role="dialog" aria-modal="true" aria-label="Разбудить">
          <header class="wake-info-modal-header">
            <div class="wake-info-modal-title-wrap">
              <div class="wake-info-modal-role">
                <h3>{{ wakeModalTitle }}</h3>
                <div class="wake-info-modal-role-meta">
                  <img
                    v-if="wakeTargetRoleImage"
                    class="wake-info-modal-role-icon"
                    :src="wakeTargetRoleImage"
                    :alt="wakeTargetRoleName"
                  />
                  <span class="wake-info-modal-role-name">{{ wakeTargetRoleName }}</span>
                </div>
              </div>
            </div>

            <button type="button" class="wake-info-modal-close" aria-label="Закрыть окно пробуждения" @click="closeModal">
              <i class="ri-close-line" aria-hidden="true"></i>
            </button>
          </header>

          <div class="wake-info-modal-body">
            <NightInfoHints :hints="storytellerHints" />
            <section v-if="wakeTargetRoleReminder" class="wake-info-reminder-card">
              <div class="wake-info-section-head">
                <h4>{{ wakeTargetRoleReminderTitle }}</h4>
              </div>

              <p class="wake-info-reminder-copy">{{ wakeTargetRoleReminder }}</p>
            </section>

            <section v-if="selectedCards.length > 0" class="wake-info-preview-card">
              <div class="wake-info-section-head">
                <h4>Последовательность</h4>
                <button type="button" class="wake-info-clear-button" @click="clearCards">Очистить</button>
              </div>

              <div class="wake-info-preview-list">
                <template v-for="(card, index) in selectedCards" :key="card.id">
                  <span v-if="shouldInsertNightBreak(selectedCards, index)" class="wake-info-preview-break" aria-hidden="true"></span>
                  <button
                    type="button"
                    class="wake-info-preview-item"
                    :class="[`is-${card.kind}`, card.tone ? `is-tone-${card.tone}` : '']"
                    @click="removeCard(card.id)"
                  >
                    <img v-if="card.imageSrc" class="wake-info-preview-item-image" :src="card.imageSrc" :alt="card.label" />
                    <i v-else-if="card.icon" :class="card.icon" aria-hidden="true"></i>
                    <span>{{ card.label }}</span>
                  </button>
                </template>
              </div>
            </section>

            <div class="wake-info-controls-grid">
              <section class="wake-info-section">
                <div class="wake-info-section-head">
                  <h4>Быстрые сигналы</h4>
                </div>

                <div class="wake-info-text-grid">
                  <button
                    v-for="card in quickCards"
                    :key="card.id"
                    type="button"
                    class="wake-info-text-card"
                    @click="pushCard(card)"
                  >
                    <i :class="card.icon" aria-hidden="true"></i>
                    <span>{{ card.label }}</span>
                  </button>
                </div>
              </section>

              <section class="wake-info-section">
                <div class="wake-info-section-head">
                  <h4>Числа</h4>
                </div>

                <div class="wake-info-number-grid">
                  <button
                    v-for="card in numberCards"
                    :key="card.id"
                    type="button"
                    class="wake-info-number-card"
                    @click="pushCard(card)"
                  >
                    {{ card.label }}
                  </button>
                </div>
              </section>
            </div>

            <div class="wake-info-action-grid">
              <button
                v-for="card in actionCards"
                :key="card.id"
                type="button"
                class="wake-info-action-card"
                @click="handleActionCardClick(card)"
              >
                <i :class="card.icon" aria-hidden="true"></i>
                <span>{{ card.label }}</span>
              </button>
              <button
                v-if="canSendGrimoire"
                type="button"
                class="wake-info-action-card"
                @click="pushCard({ kind: 'grimoire', label: 'Просмотреть гримуар', icon: 'ri-book-3-line' })"
              >
                <i class="ri-book-3-line" aria-hidden="true"></i>
                <span>Просмотреть гримуар</span>
              </button>
            </div>

            <div class="wake-info-statement-grid">
              <button
                v-for="card in statementCards"
                :key="card.id"
                type="button"
                class="wake-info-statement-card"
                :class="`is-tone-${card.tone}`"
                @click="handleStatementCardClick(card)"
              >
                <i :class="card.icon" aria-hidden="true"></i>
                <span>{{ card.label }}</span>
              </button>
            </div>

            <div v-if="selectedCards.length > 0" class="wake-info-submit-row">
              <button type="button" class="wake-info-submit-button" @click="submitSequence">
                <i class="ri-send-plane-2-line" aria-hidden="true"></i>
                <span>Отправить</span>
              </button>
            </div>
          </div>
        </section>
      </div>
    </Transition>

    <Transition name="modal" :duration="180" appear>
      <div v-if="customMessageModalOpen" class="wake-info-custom-modal-backdrop" @click.self="closeCustomMessageModal">
        <section class="wake-info-custom-modal" role="dialog" aria-modal="true" aria-label="Пользовательское сообщение">
          <header class="wake-info-custom-modal-header">
            <h3>Пользовательское сообщение</h3>
          </header>

          <div class="wake-info-custom-modal-body">
            <textarea
              ref="customMessageInputRef"
              v-model="customMessageDraft"
              class="wake-info-custom-modal-textarea"
              rows="4"
              placeholder="Введите сообщение"
            ></textarea>
          </div>

          <footer class="wake-info-custom-modal-footer">
            <button type="button" class="wake-info-custom-modal-button" @click="closeCustomMessageModal">Отмена</button>
            <button type="button" class="wake-info-custom-modal-button is-primary" @click="submitCustomMessage">Принять</button>
          </footer>
        </section>
      </div>
    </Transition>

    <Transition name="modal" :duration="180" appear>
      <div v-if="bluffPickerOpen && !bluffRolePickerOpen" class="wake-info-custom-modal-backdrop" @click.self="closeBluffPicker">
        <section class="wake-info-custom-modal wake-info-bluff-modal" role="dialog" aria-modal="true" aria-label="Выбор блефов">
          <header class="wake-info-custom-modal-header">
            <h3>Это ваши блефы</h3>
          </header>

          <div class="wake-info-custom-modal-body wake-info-bluff-modal-body">
            <div class="wake-info-bluff-grid" aria-label="Слоты блефов">
              <div
                v-for="slot in bluffDraftDisplaySlots"
                :key="`wake-bluff-slot-${slot.index}`"
                class="wake-info-bluff-token-wrap"
              >
                <Token
                  class="wake-info-bluff-token"
                  :aria-label="slot.ariaLabel"
                  :image-src="slot.imageSrc"
                  :arc-label="slot.arcLabel"
                  :tooltip="slot.tooltip"
                  :team="slot.team || 'townsfolk'"
                  :selected="slot.selected"
                  @click="openBluffRolePicker(slot.index)"
                />
              </div>
            </div>
          </div>

          <footer class="wake-info-custom-modal-footer">
            <button type="button" class="wake-info-custom-modal-button" @click="closeBluffPicker">Отмена</button>
            <button type="button" class="wake-info-custom-modal-button is-primary" @click="acceptBluffPicker">Принять</button>
          </footer>
        </section>
      </div>
    </Transition>

    <Transition name="modal" :duration="180" appear>
      <RoleSelectModal
        v-if="rolePickerOpen"
        :characters="wakeSelectableRoles"
        :travelers="wakeSelectableTravelers"
        :selected-role-id="null"
        modal-title="Выбор роли"
        @close="closeWakeRolePicker"
        @select-role="handleWakeRoleSelect"
        @clear-role="closeWakeRolePicker"
      />
    </Transition>
    <Transition name="modal" :duration="180" appear>
      <RoleSelectModal
        v-if="bluffRolePickerOpen"
        :characters="wakeSelectableBluffRoles"
        :selected-role-id="activeBluffRoleId"
        :modal-title="`Выбор роли для блефа ${Number(activeBluffPickerSlot ?? 0) + 1}`"
        @close="closeBluffRolePicker"
        @select-role="handleBluffRoleSelect"
        @clear-role="clearBluffRoleSelection"
      />
    </Transition>
  </div>
</template>

<style scoped lang="scss" src="@/assets/scss/components/wake-info-modal.scss"></style>
