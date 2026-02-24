<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { storeToRefs } from 'pinia'
import apiClient from '@/lib/api'
import {
  ensureRealtimeConnection,
  ensureRoomPresenceChannel,
  leaveRoomPresenceChannel,
  ensureUserChatChannel,
  leaveUserChatChannel,
} from '@/realtime'
import { useAuthStore } from '@/stores/auth'
import { usePlayTableStore } from '@/stores/playTable'
import defaultAvatarImage from '@/assets/image/avatar.png'
import RoleSelectModal from '@/components/RoleSelectModal.vue'
import SettingsModal from '@/components/SettingsModal.vue'
import VoiceSpoiler from '@/components/VoiceSpoiler.vue'
import ChatSpoiler from '@/components/ChatSpoiler.vue'
import BluffsSpoiler from '@/components/BluffsSpoiler.vue'
import GameTable from '@/components/GameTable.vue'
import ParticipantsModal from '@/components/ParticipantsModal.vue'
import ChairsModal from '@/components/ChairsModal.vue'
import ScriptRolesModal from '@/components/ScriptRolesModal.vue'
import LeaveGameConfirmModal from '@/components/LeaveGameConfirmModal.vue'
import { usePlayUiState } from '@/features/play/usePlayUiState'
import { usePlayChat } from '@/features/play/usePlayChat'
import { usePlayBluffs } from '@/features/play/usePlayBluffs'
import { usePlayRoom } from '@/features/play/usePlayRoom'

const playStore = usePlayTableStore()
const router = useRouter()
const route = useRoute()
const authStore = useAuthStore()
const { players, rooms, tableSeatIds, characters, phase, dayCounter, selectedPlayer } = storeToRefs(playStore)
let appendRoomEventMessage = () => {}
let appendRoomCommonMessage = () => {}
let appendRoomPrivateMessage = () => {}

const roomIdentifier = computed(() => String(route.params.identifier ?? '').trim())
const leaveConfirmOpen = ref(false)
const leaveConfirmSubmitting = ref(false)

const {
  voiceOpen,
  chatOpen,
  bluffsOpen,
  playNavOpen,
  speakerEnabled,
  microphoneEnabled,
  cameraEnabled,
  settingsModalOpen,
  participantsModalOpen,
  chairsModalOpen,
  scriptRolesModalOpen,
  toggleLeftSpoiler,
  openSettingsModal,
  openParticipantsModal,
  openChairsModal,
  openScriptRolesModal,
  toggleSpeaker,
  toggleMicrophone,
  toggleCamera,
} = usePlayUiState()

const {
  roomMembers,
  roomSeatIds,
  seatUpdating,
  chairsUpdating,
  isPresenceLoading,
  storytellerName,
  storytellerAvatar,
  roomScript,
  roomScriptRoles,
  roomScriptImageFailed,
  isStorytellerUser,
  isSpectatorUser,
  handleStorytellerAvatarError,
  handleRoomScriptImageError,
  loadStorytellerInfo,
  loadRoomPresence,
  startRoomPresencePolling,
  stopRoomPresencePolling,
  clearRoomPresenceChannel,
  updateRoomSeatIdsOnServer,
  takeSeat,
  leaveSeatOnServer,
  leaveRoomOnServer,
} = usePlayRoom({
  authStore,
  roomIdentifier,
  apiClient,
  defaultAvatarImage,
  ensureRealtimeConnection,
  ensureRoomPresenceChannel,
  leaveRoomPresenceChannel,
  ensureUserChatChannel,
  leaveUserChatChannel,
  onEventMessage: (message) => appendRoomEventMessage(message),
  onCommonMessage: (message, meta) => appendRoomCommonMessage(message, meta),
  onPrivateMessage: (message, meta) => appendRoomPrivateMessage(message, meta),
})

const storytellerUserId = computed(() => {
  const storyteller = roomMembers.value.find((member) => member.table_seat === 'storyteller')
  const value = Number(storyteller?.id ?? 0)
  return Number.isFinite(value) && value > 0 ? value : 0
})

const {
  activeChatTab,
  chatDraft,
  chatTabs,
  hasUnreadChats,
  currentChatMessages,
  chatInputPlaceholder,
  canWriteToActiveChat,
  selectChatTab,
  sendChatMessage,
  pushExternalEventMessage,
  pushExternalCommonMessage,
  pushExternalPrivateMessage,
} = usePlayChat({
  isChatOpen: chatOpen,
  isStorytellerUser,
  isSpectatorUser,
  storytellerName,
  storytellerUserId,
  currentUserId: computed(() => Number(authStore.user?.id ?? 0) || 0),
  sendCommonMessageRequest: async ({ text }) => {
    const identifier = roomIdentifier.value
    if (!identifier) {
      return null
    }

    const { data } = await apiClient.post(`/rooms/${encodeURIComponent(identifier)}/messages/common`, { text })
    return data?.data ?? null
  },
  sendStorytellerMessageRequest: async ({ text }) => {
    const identifier = roomIdentifier.value
    if (!identifier) {
      return null
    }

    const { data } = await apiClient.post(`/rooms/${encodeURIComponent(identifier)}/messages/storyteller`, { text })
    return data?.data ?? null
  },
  sendPrivateMessageRequest: async ({ recipientId, text }) => {
    const identifier = roomIdentifier.value
    if (!identifier) {
      return null
    }

    const { data } = await apiClient.post(`/rooms/${encodeURIComponent(identifier)}/messages/private`, {
      recipient_id: recipientId,
      text,
    })
    return data?.data ?? null
  },
})
appendRoomEventMessage = pushExternalEventMessage
appendRoomCommonMessage = pushExternalCommonMessage
appendRoomPrivateMessage = pushExternalPrivateMessage

const {
  roleModalOpen,
  selectedRoleId,
  bluffDisplaySlots,
  openRoleSelect,
  closeRoleSelect,
  selectBluffRole,
  clearBluffRole,
} = usePlayBluffs(characters)

const seatedPlayers = computed(() => [...players.value].sort((left, right) => left.seat - right.seat))
const phaseLabel = computed(() => (phase.value === 'day' ? 'День' : 'Ночь'))

const characterTeamById = computed(() => {
  const teams = new Map()
  characters.value.forEach((character) => teams.set(character.id, character.team))
  return teams
})

function countPlayersByTeam(team) {
  return players.value.reduce((count, player) => {
    const playerTeam = characterTeamById.value.get(player.characterId)
    return playerTeam === team ? count + 1 : count
  }, 0)
}

const townsfolkCount = computed(() => countPlayersByTeam('townsfolk'))
const outsiderCount = computed(() => countPlayersByTeam('outsider'))
const minionCount = computed(() => countPlayersByTeam('minion'))
const demonCount = computed(() => countPlayersByTeam('demon'))

function playersInRoom(roomId) {
  return seatedPlayers.value.filter((player) => player.roomId === roomId)
}

function roomUsers(roomId) {
  const names = playersInRoom(roomId).map((player) => player.name)
  return names.length ? names.join(', ') : ''
}

const voiceRoomUsersById = computed(() =>
  Object.fromEntries(rooms.value.map((room) => [room.id, roomUsers(room.id)])),
)
const hasUserTableSeat = computed(() => String(authStore.user?.table_seat ?? '').trim().length > 0)
const occupiedTableSeatIds = computed(() => {
  const seatIds = new Set()

  roomMembers.value.forEach((member) => {
    const value = String(member?.table_seat ?? '').trim().toLowerCase()
    if (!value) return

    const seatMatch = value.match(/^seat[-_\s]?(\d+)$/)
    const numericMatch = value.match(/^(\d+)$/)
    const parsed = Number(seatMatch?.[1] ?? numericMatch?.[1] ?? 0)
    if (Number.isInteger(parsed) && parsed > 0) {
      seatIds.add(parsed)
    }
  })

  return [...seatIds].sort((left, right) => left - right)
})
watch(
  roomSeatIds,
  (nextSeatIds) => {
    playStore.setTableSeatIds(nextSeatIds)
  },
  { immediate: true },
)
const leaveActionIsSeat = computed(() => hasUserTableSeat.value)
const leaveActionLabel = computed(() => {
  if (!leaveActionIsSeat.value) {
    return 'Покинуть игру'
  }

  return isStorytellerUser.value ? 'Уйти с рассказчика' : 'Покинуть стул'
})
const leaveConfirmTitle = computed(() => {
  if (!leaveActionIsSeat.value) {
    return 'Покинуть игру?'
  }

  return isStorytellerUser.value ? 'Уйти с места рассказчика?' : 'Покинуть стул?'
})
const leaveConfirmDescription = computed(() => {
  if (!leaveActionIsSeat.value) {
    return 'Вы действительно хотите покинуть комнату? Это действие освободит ваше место за столом.'
  }

  if (isStorytellerUser.value) {
    return 'Вы останетесь в комнате, но перейдете в наблюдатели.'
  }

  return 'Вы останетесь в комнате и перейдете в наблюдатели.'
})
const leaveConfirmButtonLabel = computed(() => leaveActionLabel.value)
const leaveConfirmSubmittingLabel = computed(() =>
  leaveActionIsSeat.value ? 'Освобождаем место...' : 'Выходим...',
)
const leaveActionIconClass = computed(() =>
  leaveActionIsSeat.value ? 'ri-door-open-line' : 'ri-logout-box-r-line',
)

function leaveGame() {
  playNavOpen.value = false
  leaveConfirmOpen.value = true
}

function closeLeaveConfirmModal() {
  if (leaveConfirmSubmitting.value) {
    return
  }

  leaveConfirmOpen.value = false
}

function closeChairsModal() {
  chairsModalOpen.value = false
}

async function handleClearEmptySeats() {
  if (chairsUpdating.value) {
    return
  }

  const occupiedSeatSet = new Set(occupiedTableSeatIds.value)
  const nextSeatIds = tableSeatIds.value.filter((seatId) => occupiedSeatSet.has(Number(seatId)))
  await updateRoomSeatIdsOnServer(nextSeatIds)
}

async function handleAddSeat() {
  if (chairsUpdating.value) {
    return
  }

  const existingSeatIds = new Set(tableSeatIds.value.map((seatId) => Number(seatId)))
  let nextSeatId = null

  for (let seatId = 1; seatId <= 20; seatId += 1) {
    if (!existingSeatIds.has(seatId)) {
      nextSeatId = seatId
      break
    }
  }

  if (nextSeatId === null) {
    return
  }

  await updateRoomSeatIdsOnServer([...tableSeatIds.value, nextSeatId])
}

async function handleClearAllSeats() {
  if (chairsUpdating.value) {
    return
  }

  await updateRoomSeatIdsOnServer([])
}

async function handleRemoveSeatFromTable(seatId) {
  if (chairsUpdating.value) {
    return
  }

  const normalizedSeatId = Number(seatId)
  if (!Number.isInteger(normalizedSeatId) || normalizedSeatId < 1) {
    return
  }

  if (occupiedTableSeatIds.value.includes(normalizedSeatId)) {
    return
  }

  const nextSeatIds = tableSeatIds.value.filter((value) => Number(value) !== normalizedSeatId)
  await updateRoomSeatIdsOnServer(nextSeatIds)
}

async function confirmLeaveGame() {
  if (leaveConfirmSubmitting.value) {
    return
  }

  leaveConfirmSubmitting.value = true

  try {
    if (leaveActionIsSeat.value) {
      const seatLeft = await leaveSeatOnServer()
      if (seatLeft) {
        leaveConfirmOpen.value = false
      }

      return
    }

    await leaveRoomOnServer()
    leaveConfirmOpen.value = false
    await router.push('/')
  } finally {
    leaveConfirmSubmitting.value = false
  }
}

onMounted(async () => {
  await loadStorytellerInfo()
  await loadRoomPresence()
})

onBeforeUnmount(() => {
  stopRoomPresencePolling()
  clearRoomPresenceChannel()
})

</script>

<template>
  <section class="play-page" :class="{ 'voice-open': voiceOpen, 'chat-open': chatOpen, 'bluffs-open': bluffsOpen }">
    <aside class="left-rail">
      <div class="storyteller-seat" aria-label="Место ведущего">
        <img
          class="storyteller-avatar"
          :src="storytellerAvatar"
          :alt="`Аватар ведущего ${storytellerName}`"
          @error="handleStorytellerAvatarError"
        />
        <span>{{ storytellerName }}</span>
      </div>

      <VoiceSpoiler
        :open="voiceOpen"
        :rooms="rooms"
        :selected-room-id="selectedPlayer?.roomId ?? null"
        :disabled="!selectedPlayer"
        :room-users-by-id="voiceRoomUsersById"
        @toggle="toggleLeftSpoiler('voice')"
        @move-room="playStore.movePlayerToRoom"
        @leave-room="playStore.leavePlayerRoom"
      />

      <ChatSpoiler
        :open="chatOpen"
        :has-unread="hasUnreadChats"
        :tabs="chatTabs"
        :active-tab="activeChatTab"
        :messages="currentChatMessages"
        :draft="chatDraft"
        :input-placeholder="chatInputPlaceholder"
        :show-input="canWriteToActiveChat"
        @toggle="toggleLeftSpoiler('chat')"
        @select-tab="selectChatTab"
        @update:draft="chatDraft = $event"
        @send-message="sendChatMessage"
      />

      <BluffsSpoiler
        :open="bluffsOpen"
        :slots="bluffDisplaySlots"
        @toggle="toggleLeftSpoiler('bluffs')"
        @select-slot="openRoleSelect"
      />
    </aside>

    <main class="table-main">
      <header class="table-header">
        <h1 class="table-script-head">
          <span class="table-script-icon" aria-hidden="true">
            <img
              v-if="roomScript.image && !roomScriptImageFailed"
              :src="roomScript.image"
              :alt="roomScript.name"
              loading="lazy"
              @error="handleRoomScriptImageError"
            />
            <i v-else class="ri-file-list-3-line"></i>
          </span>
          <button type="button" class="table-script-title-button" @click="openScriptRolesModal">
            <span class="table-script-title">{{ roomScript.name }}</span>
          </button>
        </h1>

        <div class="table-head-right">
          <div class="play-media-controls" aria-label="Управление устройствами">
            <button
              class="play-media-toggle"
              :class="{ 'is-off': !speakerEnabled }"
              type="button"
              :aria-pressed="speakerEnabled"
              :aria-label="speakerEnabled ? 'Выключить динамик' : 'Включить динамик'"
              @click="toggleSpeaker"
            >
              <i :class="speakerEnabled ? 'ri-volume-up-line' : 'ri-volume-mute-line'" aria-hidden="true"></i>
            </button>

            <button
              class="play-media-toggle"
              :class="{ 'is-off': !microphoneEnabled }"
              type="button"
              :aria-pressed="microphoneEnabled"
              :aria-label="microphoneEnabled ? 'Выключить микрофон' : 'Включить микрофон'"
              @click="toggleMicrophone"
            >
              <i :class="microphoneEnabled ? 'ri-mic-line' : 'ri-mic-off-line'" aria-hidden="true"></i>
            </button>

            <button
              class="play-media-toggle"
              :class="{ 'is-off': !cameraEnabled }"
              type="button"
              :aria-pressed="cameraEnabled"
              :aria-label="cameraEnabled ? 'Выключить камеру' : 'Включить камеру'"
              @click="toggleCamera"
            >
              <i :class="cameraEnabled ? 'ri-camera-line' : 'ri-camera-off-line'" aria-hidden="true"></i>
            </button>
          </div>

          <div class="play-nav" :class="{ open: playNavOpen }">
            <button class="play-nav-toggle" type="button" @click="playNavOpen = !playNavOpen" aria-label="Открыть меню">
              <i class="ri-menu-4-line" aria-hidden="true"></i>
            </button>
            <button v-if="playNavOpen" class="play-nav-backdrop" type="button" @click="playNavOpen = false" aria-label="Закрыть меню"></button>

            <nav class="play-nav-links">
              <button class="play-nav-link play-nav-action" type="button" @click="openParticipantsModal">
                <i class="ri-team-line" aria-hidden="true"></i>
                <span>Участники</span>
              </button>
              <button v-if="isStorytellerUser" class="play-nav-link play-nav-action" type="button" @click="openChairsModal">
                <i class="ri-layout-grid-line" aria-hidden="true"></i>
                <span>Стулья</span>
              </button>
              <button class="play-nav-link play-nav-action" type="button" @click="openSettingsModal">
                <i class="ri-settings-3-line" aria-hidden="true"></i>
                <span>Настройки</span>
              </button>
              <button class="play-nav-link play-nav-action play-nav-leave" type="button" @click="leaveGame">
                <i :class="leaveActionIconClass" aria-hidden="true"></i>
                <span>{{ leaveActionLabel }}</span>
              </button>
            </nav>
          </div>
        </div>
      </header>

      <GameTable
        v-if="!isPresenceLoading"
        :members="roomMembers"
        :seat-ids="tableSeatIds"
        :can-take-seat="isSpectatorUser"
        :taking-seat="seatUpdating"
        :can-manage-seats="isStorytellerUser"
        :managing-seats="chairsUpdating"
        @take-seat="takeSeat"
        @remove-seat="handleRemoveSeatFromTable"
      />
      <div v-else class="play-table-loader" role="status" aria-live="polite" aria-busy="true">
        <div class="play-table-loader-card">
          <i class="ri-loader-4-line play-table-loader-icon" aria-hidden="true"></i>
          <p>Загружаем игровой стол...</p>
        </div>
      </div>
    </main>

    <section class="play-status-cards" aria-label="Статус игры">
      <p class="status-pill">
        <i class="ri-timer-line" aria-hidden="true"></i>
        {{ phaseLabel }} {{ dayCounter }}
      </p>
      <p class="status-pill status-pill--townsfolk">
        <i class="ri-group-line" aria-hidden="true"></i>
        Горожан: {{ townsfolkCount }}
      </p>
      <p class="status-pill status-pill--outsider">
        <i class="ri-user-unfollow-line" aria-hidden="true"></i>
        Изгоев: {{ outsiderCount }}
      </p>
      <p class="status-pill status-pill--minion">
        <i class="ri-sword-line" aria-hidden="true"></i>
        Приспешников: {{ minionCount }}
      </p>
      <p class="status-pill status-pill--demon">
        <i class="ri-skull-line" aria-hidden="true"></i>
        Демонов: {{ demonCount }}
      </p>
    </section>

    <RoleSelectModal
      v-if="roleModalOpen"
      :characters="characters"
      modal-title="Выбор роли для блефа"
      :selected-role-id="selectedRoleId"
      @close="closeRoleSelect"
      @select-role="selectBluffRole"
      @clear-role="clearBluffRole"
    />

    <SettingsModal v-if="settingsModalOpen" @close="settingsModalOpen = false" />
    <ParticipantsModal v-if="participantsModalOpen" :members="roomMembers" @close="participantsModalOpen = false" />
    <ChairsModal
      v-if="chairsModalOpen && isStorytellerUser"
      @close="closeChairsModal"
      @clear-empty="handleClearEmptySeats"
      @add-seat="handleAddSeat"
      @clear-all="handleClearAllSeats"
    />
    <ScriptRolesModal
      v-if="scriptRolesModalOpen"
      :script-name="roomScript.name"
      :roles="roomScriptRoles"
      @close="scriptRolesModalOpen = false"
    />
    <LeaveGameConfirmModal
      v-if="leaveConfirmOpen || leaveConfirmSubmitting"
      :submitting="leaveConfirmSubmitting"
      :title="leaveConfirmTitle"
      :description="leaveConfirmDescription"
      :confirm-label="leaveConfirmButtonLabel"
      :submitting-label="leaveConfirmSubmittingLabel"
      @close="closeLeaveConfirmModal"
      @confirm="confirmLeaveGame"
    />
  </section>
</template>

<style scoped lang="scss" src="@/assets/scss/pages/play.scss"></style>
