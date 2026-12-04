<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import defaultAvatarImage from '@/assets/image/avatar.png'
import lightDefaultAvatarImage from '@/assets/image/avatar-white.png'
import { getTableSeatNumber } from '@/lib/tableSeatNumber'
import { useThemeStore } from '@/stores/theme'

const props = defineProps({
  seatIds: { type: Array, default: () => [] },
  canModerate: Boolean,
  canCallMember: { type: Function, required: true },
  grimoireRequests: { type: Array, default: () => [] },
  pendingUserIds: { type: Array, default: () => [] },
  moderationBusy: Boolean,
  moderationError: { type: String, default: '' },
  members: {
    type: Array,
    default: () => [],
  },
})

const emit = defineEmits(['close', 'moderate', 'call'])
const confirmation = ref(null)
const cancelConfirmationButton = ref(null)
const modal = ref(null)
const actionsMenu = ref(null)
const activeMemberId = ref(null)
const menuTop = ref(0)
let menuTrigger = null
let confirmationTrigger = null
const themeStore = useThemeStore()
const themedDefaultAvatarImage = computed(() => (
  themeStore.activeTheme.mode === 'light' ? lightDefaultAvatarImage : defaultAvatarImage
))

function closeModal() {
  emit('close')
}

function extractSeatNumber(tableSeat) {
  const value = String(tableSeat ?? '').trim().toLowerCase()
  const matched = value.match(/^seat[-_\s]?(\d+)$/)
  if (!matched) return null

  const parsedNumber = Number(matched[1])
  return Number.isFinite(parsedNumber) ? parsedNumber : null
}

const sortedMembers = computed(() =>
  props.members.filter(member => member && typeof member === 'object').map((member, index) => {
    const tableSeat = String(member.table_seat ?? '').trim().toLowerCase()
    const isStoryteller = tableSeat === 'storyteller'
    const seatId = extractSeatNumber(tableSeat)
    const seatNumber = seatId === null ? null : getTableSeatNumber(props.seatIds, seatId)

    return {
      id: Number(member.id),
      key: member.id ?? `member-${index}`,
      name: String(member.name ?? '').trim() || 'Игрок',
      avatar: (typeof member.avatar === 'string' && member.avatar.trim()) || themedDefaultAvatarImage.value,
      isOnline: member.isOnline !== false,
      table_seat: tableSeat,
      isStoryteller,
      isSpectator: !isStoryteller && seatNumber === null,
      seatLabel: isStoryteller ? 'Рассказчик' : seatNumber === null ? '' : `Место ${seatNumber}`,
      order: isStoryteller ? 0 : seatNumber ?? Number.MAX_SAFE_INTEGER,
    }
  }).sort((left, right) => left.order - right.order || left.name.localeCompare(right.name, 'ru')),
)

const onlineCount = computed(() => sortedMembers.value.filter(member => member.isOnline).length)
const participantGroups = computed(() => [
  { title: 'За столом', members: sortedMembers.value.filter(member => !member.isSpectator) },
  { title: 'Зрители', members: sortedMembers.value.filter(member => member.isSpectator) },
].filter(group => group.members.length))

const menuMember = computed(() => sortedMembers.value.find(member => member.id === activeMemberId.value))
const canModerateMember = computed(() => props.canModerate && menuMember.value && !menuMember.value.isStoryteller)

async function toggleActions(event, memberId) {
  if (activeMemberId.value === memberId) {
    closeActions()
    return
  }

  const trigger = event.currentTarget
  confirmation.value = null
  menuTrigger = trigger
  activeMemberId.value = memberId
  await nextTick()
  if (menuTrigger !== trigger || !actionsMenu.value || !modal.value) return

  const modalRect = modal.value.getBoundingClientRect()
  const triggerRect = trigger.getBoundingClientRect()
  const menuHeight = actionsMenu.value.offsetHeight
  const bottomLimit = modalRect.height - menuHeight - 8
  const below = triggerRect.bottom - modalRect.top + 6
  const above = triggerRect.top - modalRect.top - menuHeight - 6
  menuTop.value = Math.max(8, Math.min(below <= bottomLimit ? below : above, bottomLimit))
  actionsMenu.value.querySelector('a[href]')?.focus({ preventScroll: true })
}

function closeActions(restoreFocus = false) {
  if (restoreFocus) menuTrigger?.focus({ preventScroll: true })
  activeMemberId.value = null
  menuTrigger = null
}

async function chooseAction(action) {
  const member = menuMember.value
  if (!canModerateMember.value || props.moderationBusy) return

  if (action === 'invite' || action.startsWith('grimoire-')) {
    closeActions(true)
    emit('moderate', member.id, action)
    return
  }

  confirmationTrigger = menuTrigger
  closeActions()
  confirmation.value = { member, action }
  await nextTick()
  cancelConfirmationButton.value?.focus({ preventScroll: true })
}

function handleOutsidePointer(event) {
  if (activeMemberId.value === null) return
  if (menuTrigger?.contains(event.target) || actionsMenu.value?.contains(event.target)) return
  closeActions()
}

function handleMenuFocusout(event) {
  if (event.relatedTarget === menuTrigger || event.currentTarget.contains(event.relatedTarget)) return
  closeActions()
}

async function cancelConfirmation() {
  confirmation.value = null
  const trigger = confirmationTrigger
  confirmationTrigger = null
  await nextTick()
  trigger?.focus({ preventScroll: true })
}

async function confirmModeration() {
  if (!confirmation.value || props.moderationBusy) return

  const { member, action } = confirmation.value
  confirmation.value = null
  confirmationTrigger = null
  emit('moderate', member.id, action)
  await nextTick()
  modal.value?.focus({ preventScroll: true })
}

function handleEscape(event) {
  if (event.key !== 'Escape') return
  if (activeMemberId.value !== null) closeActions(true)
  else if (confirmation.value) void cancelConfirmation()
  else return closeModal()
  event.preventDefault()
  event.stopImmediatePropagation()
}

function handleAvatarError(event) {
  const imageElement = event?.target
  if (!(imageElement instanceof HTMLImageElement)) {
    return
  }

  if (imageElement.getAttribute('src') !== themedDefaultAvatarImage.value) {
    imageElement.src = themedDefaultAvatarImage.value
  }
}

onMounted(() => {
  window.addEventListener('keydown', handleEscape, true)
  window.addEventListener('pointerdown', handleOutsidePointer)
  window.addEventListener('resize', handleResize)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleEscape, true)
  window.removeEventListener('pointerdown', handleOutsidePointer)
  window.removeEventListener('resize', handleResize)
})

function handleResize() {
  closeActions()
}
</script>

<template>
  <div class="participants-modal-backdrop" @click.self="closeModal">
    <section
      ref="modal"
      class="participants-modal"
      role="dialog"
      aria-modal="true"
      aria-labelledby="participants-modal-title"
      tabindex="-1"
      :inert="Boolean(confirmation)"
    >
      <header class="participants-modal-header">
        <div>
          <h3 id="participants-modal-title">Участники стола</h3>
          <p v-if="sortedMembers.length" class="participants-summary">
            В сети {{ onlineCount }} из {{ sortedMembers.length }}
          </p>
        </div>

        <button type="button" class="participants-modal-close" aria-label="Закрыть список участников" @click="closeModal">
          <i class="ri-close-line" aria-hidden="true"></i>
        </button>
      </header>

      <div class="participants-modal-body" @scroll="closeActions()">
        <p v-if="moderationError" class="participant-moderation-error" role="alert">{{ moderationError }}</p>
        <section v-for="group in participantGroups" :key="group.title" class="participants-group">
          <h4>{{ group.title }}</h4>
          <ul class="participants-list">
            <li
              v-for="member in group.members"
              :key="member.key"
              class="participant-item"
              :class="{ 'is-storyteller': member.isStoryteller, 'is-offline': !member.isOnline }"
            >
              <img
                class="participant-avatar"
                :src="member.avatar"
                alt=""
                decoding="async"
                @error="handleAvatarError"
              />
              <div class="participant-meta">
                <strong>{{ member.name }}</strong>
                <span v-if="member.seatLabel">{{ member.seatLabel }}</span>
              </div>
              <div class="participant-trailing">
                <span class="participant-status">{{ member.isOnline ? 'В сети' : 'Не в сети' }}</span>
                <button
                  v-if="member.id > 0"
                  type="button"
                  class="participant-actions-toggle"
                  :aria-label="`Действия для ${member.name}`"
                  :aria-expanded="menuMember?.id === member.id"
                  :aria-controls="menuMember?.id === member.id ? 'participant-actions-menu' : undefined"
                  @click="toggleActions($event, member.id)"
                >
                  <i class="ri-more-fill" aria-hidden="true"></i>
                </button>
              </div>
            </li>
          </ul>
        </section>

        <div v-if="!participantGroups.length" class="participants-empty">
          <i class="ri-group-line" aria-hidden="true"></i>
          <p>На столе пока нет участников.</p>
        </div>
      </div>
      <Transition name="participant-actions-popover">
        <div
          v-if="menuMember"
          id="participant-actions-menu"
          ref="actionsMenu"
          class="participant-actions-popover"
          :style="{ top: `${menuTop}px` }"
          role="group"
          :aria-label="`Действия для ${menuMember.name}`"
          @focusout="handleMenuFocusout"
        >
          <RouterLink
            :to="{ name: 'player-profile', params: { id: menuMember.id } }"
            target="_blank"
            rel="noopener"
            :aria-label="`Открыть профиль участника ${menuMember.name} в новой вкладке`"
            @click="closeActions(true)"
          >
            <i class="ri-profile-line" aria-hidden="true"></i>
            Открыть профиль
          </RouterLink>
          <button
            v-if="canCallMember(menuMember)"
            type="button"
            @click="emit('call', menuMember); closeActions(true)"
          >
            <i class="ri-phone-line" aria-hidden="true"></i>
            Позвонить
          </button>
          <template v-if="canModerateMember">
            <template v-if="menuMember.isSpectator">
              <button v-if="grimoireRequests.some(item => item.user_id === menuMember.id && ['pending', 'declined'].includes(item.status))" type="button" :disabled="moderationBusy" @click="chooseAction('grimoire-accept')">
                <i class="ri-book-open-line" aria-hidden="true"></i>
                Дать доступ к гримуару
              </button>
              <button v-if="grimoireRequests.some(item => item.user_id === menuMember.id && item.status === 'accepted')" type="button" :disabled="moderationBusy" @click="chooseAction('grimoire-revoke')">
                <i class="ri-lock-line" aria-hidden="true"></i>
                Отозвать доступ к гримуару
              </button>
            </template>
            <button type="button" :disabled="moderationBusy || pendingUserIds.includes(menuMember.id)" @click="chooseAction('invite')">
              <i :class="pendingUserIds.includes(menuMember.id) ? 'ri-check-line' : 'ri-user-star-line'" aria-hidden="true"></i>
              {{ pendingUserIds.includes(menuMember.id) ? 'Приглашение отправлено' : 'Предложить стать рассказчиком' }}
            </button>
            <button type="button" class="is-danger" :disabled="moderationBusy" @click="chooseAction('kick')">
              <i class="ri-logout-box-r-line" aria-hidden="true"></i>
              Выгнать
            </button>
            <button type="button" class="is-danger" :disabled="moderationBusy" @click="chooseAction('ban')">
              <i class="ri-forbid-line" aria-hidden="true"></i>
              Забанить
            </button>
          </template>
        </div>
      </Transition>
    </section>

    <Transition name="participant-confirm">
      <div v-if="confirmation" class="participant-confirm-backdrop" @click.self="cancelConfirmation">
        <section
          class="participant-confirm-dialog"
          role="alertdialog"
          aria-modal="true"
          aria-labelledby="participant-confirm-title"
          aria-describedby="participant-confirm-description"
        >
          <div class="participant-confirm-person">
            <img class="participant-avatar" :src="confirmation.member.avatar" alt="" @error="handleAvatarError" />
            <div>
              <h4 id="participant-confirm-title">
                {{ confirmation.action === 'ban' ? 'Забанить участника?' : 'Выгнать из комнаты?' }}
              </h4>
              <strong>{{ confirmation.member.name }}</strong>
            </div>
          </div>
          <p id="participant-confirm-description">
            {{ confirmation.action === 'ban'
              ? 'Участник покинет комнату и потеряет доступ к вашим играм. Снять бан можно в настройках.'
              : 'Участник покинет комнату и сможет присоединиться снова.' }}
          </p>
          <footer class="participant-confirm-actions">
            <button ref="cancelConfirmationButton" type="button" @click="cancelConfirmation">Отмена</button>
            <button class="is-danger" type="button" :disabled="moderationBusy" @click="confirmModeration">
              {{ confirmation.action === 'ban' ? 'Забанить' : 'Выгнать' }}
            </button>
          </footer>
        </section>
      </div>
    </Transition>
  </div>
</template>

<style scoped lang="scss" src="@/assets/scss/components/participants-modal.scss"></style>
