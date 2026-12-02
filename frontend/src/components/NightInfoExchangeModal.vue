<script setup>
import NightInfoHints from '@/components/NightInfoHints.vue'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import Token from '@/components/Token.vue'
import { getTableSeatNumber } from '@/lib/tableSeatNumber'
import { useNightStatements, shouldInsertNightBreak } from '@/features/play/useNightStatements'
import RoleSelectModal from '@/components/RoleSelectModal.vue'

const props = defineProps({
  storytellerHints: { type: Array, default: () => [] },
  visible: {
    type: Boolean,
    default: true,
  },
  incomingNightInfo: {
    type: Object,
    default: null,
  },
  conversationHistory: {
    type: Array,
    default: () => [],
  },
  currentUserId: {
    type: Number,
    default: 0,
  },
  storytellerUserId: {
    type: Number,
    default: 0,
  },
  modalTitle: {
    type: String,
    default: '',
  },
  roles: {
    type: Array,
    default: () => [],
  },
  travelers: {
    type: Array,
    default: () => [],
  },
  seatIds: {
    type: Array,
    default: () => [],
  },
  members: {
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
  submitting: {
    type: Boolean,
    default: false,
  },
  readonly: {
    type: Boolean,
    default: false,
  },
  showNumbers: {
    type: Boolean,
    default: true,
  },
  hiddenQuickCardIds: {
    type: Array,
    default: () => [],
  },
  centerQuickSignals: {
    type: Boolean,
    default: false,
  },
  showStatementCards: {
    type: Boolean,
    default: false,
  },
  canSendGrimoire: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['close', 'pick-player', 'submit-sequence', 'update-bluff-roles', 'open-grimoire'])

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

function normalizeRoleSelectionId(value) {
  if (value === null || value === undefined) {
    return ''
  }

  return String(value).trim()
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

function getRoleTone(team) {
  return ROLE_TEAM_TONE_MAP[String(team ?? '').trim()] ?? ''
}

const visibleQuickCards = computed(() => {
  const hiddenCardIds = new Set(
    (Array.isArray(props.hiddenQuickCardIds) ? props.hiddenQuickCardIds : [])
      .map((value) => String(value ?? '').trim())
      .filter((value) => value.length > 0),
  )

  return quickCards.filter((card) => !hiddenCardIds.has(card.id))
})

const selectableRoles = computed(() =>
  (Array.isArray(props.roles) ? props.roles : []).filter((role) => role && typeof role === 'object'),
)
const selectableTravelers = computed(() =>
  (Array.isArray(props.travelers) ? props.travelers : []).filter((traveler) => traveler && typeof traveler === 'object'),
)
const bluffCharacters = computed(() =>
  (Array.isArray(props.bluffCharacters) ? props.bluffCharacters : []).filter((role) => role && typeof role === 'object'),
)
const bluffSelectableRoles = computed(() =>
  (Array.isArray(props.bluffSelectableCharacters) ? props.bluffSelectableCharacters : []).filter((role) => role && typeof role === 'object'),
)
const seatRoleMap = computed(() => {
  const roleMap = new Map()

  selectableRoles.value.forEach((role) => {
    const roleId = normalizeRoleSelectionId(role?.id)
    if (!roleId) {
      return
    }

    roleMap.set(roleId, role)
  })

  selectableTravelers.value.forEach((traveler) => {
    const travelerId = normalizeRoleSelectionId(traveler?.tokenRoleId ?? `traveler:${traveler?.id}`)
    if (!travelerId) {
      return
    }

    roleMap.set(travelerId, traveler)
  })

  return roleMap
})
const bluffRoleMap = computed(() => {
  const roleMap = new Map()

  bluffCharacters.value.forEach((role) => {
    const roleId = normalizeRoleSelectionId(role?.id)
    if (!roleId) {
      return
    }

    roleMap.set(roleId, role)
  })

  return roleMap
})
const seatEntries = computed(() =>
  (Array.isArray(props.seatIds) ? props.seatIds : [])
    .map((value) => Number(value))
    .filter((value) => Number.isInteger(value) && value > 0)
    .map((seatId) => {
      const member = props.members.find((entry) => extractSeatNumber(entry?.table_seat) === seatId) ?? null
      const roleId = normalizeRoleSelectionId(props.seatRoleIds?.[seatId])
      const boardRole = props.seatTokenRoles?.[seatId]
      const role = boardRole && typeof boardRole === 'object'
        ? boardRole
        : (roleId ? seatRoleMap.value.get(roleId) ?? null : null)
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
    const role = normalizedRoleId ? bluffRoleMap.value.get(normalizedRoleId) ?? null : null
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
const historyEntries = computed(() => {
  const history = Array.isArray(props.conversationHistory) && props.conversationHistory.length > 0
    ? props.conversationHistory
    : [props.incomingNightInfo]

  return history
    .filter((entry) => entry && typeof entry === 'object')
    .map((entry, index) => {
      const messages = Array.isArray(entry.messages)
        ? entry.messages
            .filter((message) => message && typeof message === 'object')
            .map((message, messageIndex) => ({
              id: String(message.id ?? `history-${index}-${messageIndex}`),
              kind: String(message.kind ?? 'text').trim() || 'text',
              label: String(message.label ?? '').trim(),
              icon: String(message.icon ?? '').trim(),
              imageSrc: String(message.imageSrc ?? '').trim(),
              tone: String(message.tone ?? '').trim(),
              lineBreak: typeof message.lineBreak === 'boolean' ? message.lineBreak : undefined,
              grimoire: message.grimoire && typeof message.grimoire === 'object' ? message.grimoire : null,
            }))
            .filter((message) => message.label.length > 0)
        : []

      const senderName = String(entry?.sender?.name ?? '').trim()
      const senderLabel = senderName || 'Сообщение'
      const senderId = Number(entry?.sender_id ?? 0)

      return {
        id: String(entry.id ?? `history-entry-${index}`),
        senderLabel,
        senderIsStoryteller: entry.sender_is_storyteller,
        senderId: Number.isInteger(senderId) && senderId > 0 ? senderId : 0,
        messages,
      }
    })
    .filter((entry) => entry.messages.length > 0)
})
const incomingSenderLabel = computed(() => {
  const senderName = String(props.incomingNightInfo?.sender?.name ?? '').trim()
  if (senderName) {
    return senderName
  }

  const seatId = Number(props.incomingNightInfo?.seat_id ?? 0)
  if (Number.isInteger(seatId) && seatId > 0) {
    return `Место ${getTableSeatNumber(props.seatIds, seatId)}`
  }

  return 'Ночная информация'
})
const resolvedModalTitle = computed(() => {
  const providedTitle = String(props.modalTitle ?? '').trim()
  if (providedTitle) {
    return providedTitle
  }

  return `Сообщение от ${incomingSenderLabel.value}`
})

const statements = useNightStatements({
  append: pushCard,
  entries: seatEntries,
  targetRole: () => seatEntries.value.find(entry => entry.seatId === Number(props.incomingNightInfo?.seat_id))?.role,
  pickPlayer: () => emit('pick-player'),
  pickRole: () => { rolePickerOpen.value = true },
})

function appendPlayerSelection(selection) { statements.appendPlayerSelection(selection) }

function pushCard(card) {
  if (props.submitting || props.readonly) {
    return
  }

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

function removeCard(cardId) {
  if (props.submitting || props.readonly) {
    return
  }

  selectedCards.value = selectedCards.value.filter((card) => card.id !== cardId)
}

function clearCards() {
  if (props.submitting || props.readonly) {
    return
  }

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

function closeModal() {
  if (props.submitting) {
    return
  }

  rolePickerOpen.value = false
  bluffRolePickerOpen.value = false
  bluffPickerOpen.value = false
  activeBluffPickerSlot.value = null
  closeCustomMessageModal()
  emit('close')
}

function submitSequence() {
  if (props.submitting || props.readonly || selectedCards.value.length === 0) {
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
}

function openCustomMessageModal() {
  if (props.submitting || props.readonly) {
    return
  }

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

function handleActionCardClick(card) {
  if (props.submitting || props.readonly) {
    return
  }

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

    const role = bluffRoleMap.value.get(roleId) ?? null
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

function handleStatementCardClick(card) {
  if (props.submitting || props.readonly) {
    return
  }

  if (statements.handleStatement(card)) return

  const statementId = String(card?.id ?? '').trim()

  if (statementId === 'these-are-your-bluffs') {
    openBluffPicker()
    return
  }

  pushCard(card)

  if (statementId === 'this-is-demon') {
    const demonSeat = seatEntries.value.find((entry) => String(entry?.role?.team ?? '').trim() === 'demon')
    if (demonSeat) {
      appendSeatCard(demonSeat, getRoleTone(demonSeat.role?.team))
    }

    return
  }

  if (statementId === 'these-are-your-minions') {
    seatEntries.value
      .filter((entry) => String(entry?.role?.team ?? '').trim() === 'minion')
      .forEach((entry) => {
        appendSeatCard(entry, getRoleTone(entry.role?.team))
      })
  }
}

function handleRoleSelect(roleId) {
  const normalizedRoleId = normalizeRoleSelectionId(roleId)
  if (!normalizedRoleId) {
    rolePickerOpen.value = false
    return
  }

  const selectedRole =
    selectableRoles.value.find((role) => normalizeRoleSelectionId(role.id) === normalizedRoleId) ??
    selectableTravelers.value.find((traveler) => normalizeRoleSelectionId(traveler.tokenRoleId ?? `traveler:${traveler.id}`) === normalizedRoleId) ??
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

function closeRolePicker() {
  statements.reset()
  rolePickerOpen.value = false
}

function historyEntryClass(entry) {
  const senderId = Number(entry?.senderId ?? 0)
  const classNames = []

  if (entry.senderIsStoryteller ?? (senderId > 0 && senderId === Number(props.storytellerUserId ?? 0))) {
    classNames.push('is-storyteller')
  }

  if (senderId > 0 && senderId === Number(props.currentUserId ?? 0)) {
    classNames.push('is-self')
  }

  return classNames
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
    bluffRolePickerOpen.value = false
    return
  }

  if (bluffPickerOpen.value) {
    closeBluffPicker()
    return
  }

  if (rolePickerOpen.value) {
    statements.reset()
    rolePickerOpen.value = false
    return
  }

  closeModal()
}

watch(
  () => props.incomingNightInfo?.id,
  () => {
    selectedCards.value = []
    rolePickerOpen.value = false
    bluffPickerOpen.value = false
    bluffRolePickerOpen.value = false
    activeBluffPickerSlot.value = null
    bluffDraftSlots.value = normalizeBluffRoleIds(props.bluffRoleIds)
    closeCustomMessageModal()
  },
  { immediate: true },
)

onMounted(() => {
  window.addEventListener('keydown', handleEscape)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleEscape)
})

defineExpose({
  appendPlayerSelection,
  appendSequenceCard,
  clearCards,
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
        <section class="wake-info-modal night-info-exchange-modal" role="dialog" aria-modal="true" :aria-label="resolvedModalTitle">
          <header class="wake-info-modal-header">
            <div class="wake-info-modal-title-wrap">
              <div class="wake-info-modal-role">
                <h3>{{ resolvedModalTitle }}</h3>
              </div>
            </div>

            <button
              type="button"
              class="wake-info-modal-close"
              aria-label="Закрыть окно ночной информации"
              :disabled="submitting"
              @click="closeModal"
            >
              <i class="ri-close-line" aria-hidden="true"></i>
            </button>
          </header>

          <div class="wake-info-modal-body">
            <NightInfoHints :hints="storytellerHints" />
            <div v-if="historyEntries.length > 0" class="night-info-exchange-history-panel">
              <div class="wake-info-section-head night-info-exchange-section-head">
                <h4>История</h4>
              </div>

              <div class="night-info-exchange-history">
                <div
                  v-for="entry in historyEntries"
                  :key="entry.id"
                  class="night-info-exchange-history-entry"
                  :class="historyEntryClass(entry)"
                >
                  <p class="night-info-exchange-history-sender">{{ entry.senderLabel }}</p>
                  <div class="wake-info-preview-list night-info-exchange-message-list">
                    <template v-for="(card, index) in entry.messages" :key="card.id">
                      <span
                        v-if="shouldInsertNightBreak(entry.messages, index)"
                        class="wake-info-preview-break"
                        aria-hidden="true"
                      ></span>
                      <button
                        v-if="card.kind === 'grimoire' && card.grimoire"
                        type="button"
                        class="wake-info-preview-item night-info-exchange-message-item night-info-exchange-grimoire-button"
                        @click="emit('open-grimoire', card.grimoire)"
                      >
                        <i class="ri-book-3-line" aria-hidden="true"></i>
                        <span>Просмотреть гримуар</span>
                      </button>
                      <div
                        v-else
                        class="wake-info-preview-item night-info-exchange-message-item"
                        :class="[card.tone ? `is-tone-${card.tone}` : '', `is-${card.kind}`]"
                      >
                        <img v-if="card.imageSrc" class="wake-info-preview-item-image" :src="card.imageSrc" :alt="card.label" />
                        <i v-else-if="card.icon" :class="card.icon" aria-hidden="true"></i>
                        <span>{{ card.label }}</span>
                      </div>
                    </template>
                  </div>
                </div>
              </div>
            </div>

            <div v-if="!readonly" class="night-info-exchange-composer">
              <section v-if="selectedCards.length > 0" class="wake-info-preview-card">
                <div class="wake-info-section-head">
                  <h4>Ответ</h4>
                  <button type="button" class="wake-info-clear-button" @click="clearCards">Очистить</button>
                </div>

                <div class="wake-info-preview-list">
                  <template v-for="(card, index) in selectedCards" :key="card.id">
                    <span
                      v-if="shouldInsertNightBreak(selectedCards, index)"
                      class="wake-info-preview-break"
                      aria-hidden="true"
                    ></span>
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

              <div
                class="wake-info-controls-grid"
                :class="{ 'wake-info-controls-grid--single': centerQuickSignals && !showNumbers }"
              >
                <section class="wake-info-section" :class="{ 'wake-info-section--centered': centerQuickSignals }">
                  <div class="wake-info-section-head">
                    <h4>Быстрые сигналы</h4>
                  </div>

                  <div class="wake-info-text-grid">
                    <button
                      v-for="card in visibleQuickCards"
                      :key="card.id"
                      type="button"
                      class="wake-info-text-card"
                      :class="`is-signal-${card.id}`"
                      @click="pushCard(card)"
                    >
                      <i :class="card.icon" aria-hidden="true"></i>
                      <span>{{ card.label }}</span>
                    </button>
                  </div>
                </section>

                <section v-if="showNumbers" class="wake-info-section">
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

              <div v-if="showStatementCards" class="wake-info-statement-grid">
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
                <button type="button" class="wake-info-submit-button" :disabled="submitting" @click="submitSequence">
                  <i class="ri-send-plane-2-line" aria-hidden="true"></i>
                  <span>{{ submitting ? 'Отправляем...' : 'Отправить' }}</span>
                </button>
              </div>
            </div>

            <div v-if="readonly" class="wake-info-submit-row">
              <button type="button" class="wake-info-submit-button" @click="closeModal">
                <i class="ri-check-line" aria-hidden="true"></i>
                <span>Закрыть</span>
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
                :key="`night-info-bluff-slot-${slot.index}`"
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
        :characters="selectableRoles"
        :travelers="selectableTravelers"
        :selected-role-id="null"
        modal-title="Выбор роли"
        @close="closeRolePicker"
        @select-role="handleRoleSelect"
        @clear-role="closeRolePicker"
      />
    </Transition>
    <Transition name="modal" :duration="180" appear>
      <RoleSelectModal
        v-if="bluffRolePickerOpen"
        :characters="bluffSelectableRoles"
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
<style scoped lang="scss" src="@/assets/scss/components/night-info-exchange-modal.scss"></style>
