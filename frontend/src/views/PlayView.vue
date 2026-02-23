<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router'
import { storeToRefs } from 'pinia'
import apiClient from '@/lib/api'
import { ensureRealtimeConnection } from '@/lib/realtime'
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
import ScriptRolesModal from '@/components/ScriptRolesModal.vue'

const playStore = usePlayTableStore()
const router = useRouter()
const route = useRoute()
const authStore = useAuthStore()
const { players, rooms, characters, phase, dayCounter, selectedPlayer } = storeToRefs(playStore)

const voiceOpen = ref(true)
const chatOpen = ref(false)
const bluffsOpen = ref(false)
const playNavOpen = ref(false)
const speakerEnabled = ref(true)
const microphoneEnabled = ref(true)
const cameraEnabled = ref(true)
const roleModalOpen = ref(false)
const settingsModalOpen = ref(false)
const participantsModalOpen = ref(false)
const scriptRolesModalOpen = ref(false)
const leavingRoom = ref(false)
const leftRoomSynced = ref(false)
const activeBluffSlot = ref(null)
const bluffSlots = ref([null, null, null])
const activeChatTab = ref('common')
const chatDraft = ref('')
const chatMessageSeq = ref(1000)
const roomMembers = ref([])
const roomPresenceRoomId = ref(null)
let roomPresenceTimer = null
let roomPresenceChannelName = ''
const ROOM_PRESENCE_REFRESH_MS = 5000

const chatTabs = [
  { id: 'seat-1', label: 'Место 1' },
  { id: 'seat-3', label: 'Место 3' },
  { id: 'storyteller', label: 'Ведущий' },
  { id: 'common', label: 'Общий' },
  { id: 'events', label: 'События' },
]

const chatMessagesByTab = ref({
  'seat-1': [
    { id: 1, author: 'Место 1', text: 'Я в приватной комнате. Слышно?', time: '21:04', tone: 'seat-one' },
    { id: 2, author: 'Вы', text: 'Да, связь чистая.', time: '21:05', tone: 'me' },
  ],
  'seat-3': [
    { id: 3, author: 'Место 3', text: 'Мне кажется, сегодня надо голосовать иначе.', time: '21:06', tone: 'seat-three' },
    { id: 4, author: 'Вы', text: 'Принял. Обсудим позже.', time: '21:07', tone: 'me' },
  ],
  storyteller: [
    { id: 5, author: 'Ведущий', text: 'Ночь начнется через минуту. Завершайте разговоры.', time: '21:08', tone: 'storyteller' },
    { id: 6, author: 'Вы', text: 'Принято.', time: '21:09', tone: 'me' },
  ],
  common: [
    { id: 7, author: 'Место 1', text: 'Кто готов к обсуждению?', time: '21:10', tone: 'seat-one' },
    { id: 8, author: 'Место 3', text: 'Я готов.', time: '21:10', tone: 'seat-three' },
    { id: 9, author: 'Вы', text: 'Начинаем с фактов по ночи.', time: '21:11', tone: 'me' },
  ],
  events: [
    { id: 10, author: 'Событие', text: 'День 1 начался.', time: '21:00', tone: 'event' },
    { id: 11, author: 'Событие', text: 'Голосование открыто.', time: '21:12', tone: 'event' },
  ],
})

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
const selectedRoleId = computed(() =>
  activeBluffSlot.value === null ? null : bluffSlots.value[activeBluffSlot.value],
)
const characterById = computed(() => {
  const mappedCharacters = new Map()
  characters.value.forEach((character) => mappedCharacters.set(character.id, character))
  return mappedCharacters
})
const roomIdentifier = computed(() => String(route.params.identifier ?? '').trim())
const storytellerName = ref('Ведущий')
const storytellerAvatar = ref(defaultAvatarImage)
const roomScript = ref({
  name: '—',
  image: null,
})
const roomScriptRoles = ref([])
const roomScriptImageFailed = ref(false)
const SCRIPT_ROLE_TEAMS = new Set(['townsfolk', 'outsider', 'minion', 'demon'])

function mapRoomScript(script) {
  if (script && typeof script === 'object') {
    return {
      name: String(script.name || '—'),
      image: typeof script.image === 'string' && script.image.trim().length > 0 ? script.image.trim() : null,
    }
  }

  if (typeof script === 'string' && script.trim().length > 0) {
    return {
      name: script.trim(),
      image: null,
    }
  }

  return {
    name: '—',
    image: null,
  }
}

function applyRoomScript(script) {
  roomScript.value = mapRoomScript(script)
  roomScriptRoles.value = mapScriptRoles(script)
  roomScriptImageFailed.value = false
}

function handleRoomScriptImageError() {
  roomScriptImageFailed.value = true
}

function mapScriptRoles(script) {
  const roles = Array.isArray(script?.json) ? script.json : []

  return roles
    .filter(
      (role) =>
        role &&
        typeof role === 'object' &&
        SCRIPT_ROLE_TEAMS.has(String(role.team ?? '')) &&
        String(role.name ?? '').trim().length > 0,
    )
    .map((role, index) => ({
      id: String(role.id ?? `${role.team}-${role.name}-${index}`),
      name: String(role.name ?? '').trim(),
      team: String(role.team ?? '').trim(),
      image: typeof role.image === 'string' && role.image.trim().length > 0 ? role.image.trim() : null,
      ability: String(role.ability ?? '').trim(),
    }))
}

function bluffSlotCharacter(index) {
  const characterId = bluffSlots.value[index]
  if (!characterId) return null
  return characterById.value.get(characterId) ?? null
}

function bluffSlotImage(index) {
  return bluffSlotCharacter(index)?.image ?? ''
}

function bluffSlotArcLabel(index) {
  return bluffSlotCharacter(index)?.name ?? ''
}

function bluffSlotTooltip(index) {
  return bluffSlotCharacter(index)?.ability ?? ''
}

function bluffSlotAriaLabel(index) {
  const roleName = bluffSlotCharacter(index)?.name
  if (roleName) {
    return `Выбранная роль блефа ${index + 1}: ${roleName}`
  }

  return `Выбрать роль для блефа ${index + 1}`
}

const bluffDisplaySlots = computed(() =>
  bluffSlots.value.map((_, index) => ({
    index,
    ariaLabel: bluffSlotAriaLabel(index),
    imageSrc: bluffSlotImage(index),
    arcLabel: bluffSlotArcLabel(index),
    tooltip: bluffSlotTooltip(index),
    team: bluffSlotCharacter(index)?.team ?? '',
    selected: Boolean(bluffSlots.value[index]),
  })),
)

function openRoleSelect(slotIndex) {
  activeBluffSlot.value = slotIndex
  roleModalOpen.value = true
}

function closeRoleSelect() {
  roleModalOpen.value = false
  activeBluffSlot.value = null
}

function selectBluffRole(characterId) {
  if (activeBluffSlot.value === null) return
  bluffSlots.value[activeBluffSlot.value] = characterId
  closeRoleSelect()
}

function clearBluffRole() {
  if (activeBluffSlot.value === null) return
  bluffSlots.value[activeBluffSlot.value] = null
  closeRoleSelect()
}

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

function toggleLeftSpoiler(target) {
  const nextVoiceState = target === 'voice' ? !voiceOpen.value : false
  const nextChatState = target === 'chat' ? !chatOpen.value : false
  const nextBluffsState = target === 'bluffs' ? !bluffsOpen.value : false

  voiceOpen.value = nextVoiceState
  chatOpen.value = nextChatState
  bluffsOpen.value = nextBluffsState
}

const currentChatMessages = computed(() => chatMessagesByTab.value[activeChatTab.value] ?? [])
const activeChatTabLabel = computed(
  () => chatTabs.find((tab) => tab.id === activeChatTab.value)?.label ?? 'Чат',
)
const chatInputPlaceholder = computed(() =>
  activeChatTab.value === 'events'
    ? 'Добавить запись в журнал событий'
    : `Сообщение в канал «${activeChatTabLabel.value}»`,
)

function formatMessageTime(date = new Date()) {
  return date.toLocaleTimeString('ru-RU', {
    hour: '2-digit',
    minute: '2-digit',
  })
}

function selectChatTab(tabId) {
  if (activeChatTab.value === tabId) return
  activeChatTab.value = tabId
}

function sendChatMessage() {
  const text = chatDraft.value.trim()
  if (!text) return

  const targetMessages = chatMessagesByTab.value[activeChatTab.value]
  if (!targetMessages) return

  const isEventsTab = activeChatTab.value === 'events'
  targetMessages.push({
    id: chatMessageSeq.value++,
    author: isEventsTab ? 'Событие' : 'Вы',
    text,
    time: formatMessageTime(),
    tone: isEventsTab ? 'event' : 'me',
  })

  chatDraft.value = ''
}

function applyStorytellerFromUser(user) {
  if (!user) return

  const nextName = String(user.name ?? '').trim()
  storytellerName.value = nextName || 'Ведущий'
  storytellerAvatar.value = user.avatar || defaultAvatarImage
}

async function loadStorytellerInfo() {
  const identifier = roomIdentifier.value
  if (!identifier) return

  try {
    const { data } = await apiClient.get(`/rooms/${encodeURIComponent(identifier)}`, {
      params: { _t: Date.now() },
    })
    const roomData = data?.data ?? null
    applyRoomScript(roomData?.script ?? null)
    const creator = roomData?.creator ?? null

    if (creator) {
      applyStorytellerFromUser(creator)
      return
    }
  } catch {
    // Fallback below.
  }

  if (authStore.user?.table_seat === 'storyteller') {
    applyStorytellerFromUser(authStore.user)
  }
}

function handleStorytellerAvatarError() {
  storytellerAvatar.value = defaultAvatarImage
}

function normalizeRoomMember(member) {
  if (!member || typeof member !== 'object') return null

  const memberId = Number(member.id)
  if (!Number.isFinite(memberId) || memberId <= 0) {
    return null
  }

  return {
    id: memberId,
    name: String(member.name ?? `Игрок ${memberId}`),
    avatar:
      typeof member.avatar === 'string' && member.avatar.trim().length > 0 ? member.avatar.trim() : null,
    table_seat:
      typeof member.table_seat === 'string' && member.table_seat.trim().length > 0
        ? member.table_seat.trim()
        : null,
  }
}

function syncStorytellerFromRoomMembers() {
  const storyteller = roomMembers.value.find((member) => member.table_seat === 'storyteller')
  if (!storyteller) return

  applyStorytellerFromUser(storyteller)
}

function applyRoomMembers(members) {
  const normalizedMembers = []

  if (Array.isArray(members)) {
    members.forEach((member) => {
      const normalizedMember = normalizeRoomMember(member)
      if (normalizedMember) {
        normalizedMembers.push(normalizedMember)
      }
    })
  }

  roomMembers.value = normalizedMembers
  syncStorytellerFromRoomMembers()
}

function upsertRoomMember(member) {
  const normalizedMember = normalizeRoomMember(member)
  if (!normalizedMember) return

  const nextMembers = [...roomMembers.value]
  const existingIndex = nextMembers.findIndex((item) => item.id === normalizedMember.id)

  if (existingIndex >= 0) {
    nextMembers[existingIndex] = normalizedMember
  } else {
    nextMembers.push(normalizedMember)
  }

  roomMembers.value = nextMembers
  syncStorytellerFromRoomMembers()
}

function removeRoomMember(member) {
  const normalizedMember = normalizeRoomMember(member)
  const memberId = normalizedMember?.id ?? Number(member?.id ?? member)

  if (!Number.isFinite(memberId) || memberId <= 0) {
    return
  }

  roomMembers.value = roomMembers.value.filter((item) => item.id !== memberId)
  syncStorytellerFromRoomMembers()
}

function getEchoClient() {
  if (typeof window === 'undefined') return null

  const maybeEcho = window.Echo
  if (!maybeEcho) return null

  if (typeof maybeEcho.join !== 'function' || typeof maybeEcho.leave !== 'function') {
    return null
  }

  return maybeEcho
}

function leaveRoomPresenceChannel() {
  const echo = getEchoClient()
  if (!echo || !roomPresenceChannelName) return

  echo.leave(roomPresenceChannelName)
  roomPresenceChannelName = ''
}

function ensureRoomPresenceChannel(roomId) {
  const echo = getEchoClient()
  if (!echo) {
    return false
  }

  const channelName = `presence.room.${roomId}`
  if (roomPresenceChannelName === channelName) {
    return true
  }

  leaveRoomPresenceChannel()

  try {
    const channel = echo.join(channelName)

    channel
      .here((members) => {
        applyRoomMembers(members)
      })
      .joining((member) => {
        upsertRoomMember(member)
      })
      .leaving((member) => {
        removeRoomMember(member)
      })
      .listen('.room.presence.updated', (event) => {
        const members = event?.members
        if (Array.isArray(members)) {
          applyRoomMembers(members)
          return
        }

        if (event?.kind === 'joined') {
          upsertRoomMember(event?.member)
          return
        }

        if (event?.kind === 'left') {
          removeRoomMember(event?.member)
        }
      })
      .error(() => {
        roomPresenceChannelName = ''
        startRoomPresencePolling()
      })

    roomPresenceChannelName = channelName
    stopRoomPresencePolling()
    return true
  } catch {
    roomPresenceChannelName = ''
    return false
  }
}

async function loadRoomPresence(options = {}) {
  const { silent = false } = options
  const identifier = roomIdentifier.value

  if (!authStore.isAuthenticated || !identifier) {
    applyRoomMembers([])
    roomPresenceRoomId.value = null
    leaveRoomPresenceChannel()
    stopRoomPresencePolling()
    return
  }

  if (authStore.token) {
    await ensureRealtimeConnection(authStore.token)
  }

  try {
    const { data } = await apiClient.get(`/rooms/${encodeURIComponent(identifier)}/presence`, {
      params: { _t: Date.now() },
    })

    const members = Array.isArray(data?.data?.members) ? data.data.members : []
    applyRoomMembers(members)

    const nextRoomId = Number(data?.data?.room?.id)
    if (Number.isFinite(nextRoomId) && nextRoomId > 0) {
      roomPresenceRoomId.value = nextRoomId

      if (!ensureRoomPresenceChannel(nextRoomId)) {
        startRoomPresencePolling()
      }
    } else {
      roomPresenceRoomId.value = null
      startRoomPresencePolling()
    }
  } catch {
    if (!silent) {
      applyRoomMembers([])
    }

    startRoomPresencePolling()
  }
}

function startRoomPresencePolling() {
  if (typeof window === 'undefined' || roomPresenceTimer !== null) return

  roomPresenceTimer = window.setInterval(() => {
    loadRoomPresence({ silent: true })
  }, ROOM_PRESENCE_REFRESH_MS)
}

function stopRoomPresencePolling() {
  if (typeof window === 'undefined' || roomPresenceTimer === null) return

  window.clearInterval(roomPresenceTimer)
  roomPresenceTimer = null
}

function openSettingsModal() {
  playNavOpen.value = false
  settingsModalOpen.value = true
}

function openParticipantsModal() {
  playNavOpen.value = false
  participantsModalOpen.value = true
}

function openScriptRolesModal() {
  scriptRolesModalOpen.value = true
}

function toggleSpeaker() {
  speakerEnabled.value = !speakerEnabled.value
}

function toggleMicrophone() {
  microphoneEnabled.value = !microphoneEnabled.value
}

function toggleCamera() {
  cameraEnabled.value = !cameraEnabled.value
}

async function leaveGame() {
  playNavOpen.value = false
  await leaveRoomOnServer()
  await router.push('/')
}

async function leaveRoomOnServer() {
  if (leftRoomSynced.value || leavingRoom.value) return
  if (!authStore.isAuthenticated) {
    leftRoomSynced.value = true
    return
  }

  const identifier = roomIdentifier.value
  if (!identifier) {
    leftRoomSynced.value = true
    return
  }

  leavingRoom.value = true

  try {
    const { data } = await apiClient.post(`/rooms/${encodeURIComponent(identifier)}/leave`)
    const nextUser = data?.data ?? null

    if (nextUser?.id) {
      authStore.setUser(nextUser)
    } else {
      authStore.patchUser({
        room_id: null,
        table_seat: null,
      })
    }
  } catch {
    authStore.patchUser({
      room_id: null,
      table_seat: null,
    })
  } finally {
    leavingRoom.value = false
    leftRoomSynced.value = true
    applyRoomMembers([])
    roomPresenceRoomId.value = null
  }
}

onMounted(() => {
  loadStorytellerInfo()
  startRoomPresencePolling()
  loadRoomPresence()
})

onBeforeUnmount(() => {
  stopRoomPresencePolling()
  leaveRoomPresenceChannel()
})

onBeforeRouteLeave(async () => {
  stopRoomPresencePolling()
  leaveRoomPresenceChannel()
  await leaveRoomOnServer()
  return true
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
        :tabs="chatTabs"
        :active-tab="activeChatTab"
        :messages="currentChatMessages"
        :draft="chatDraft"
        :input-placeholder="chatInputPlaceholder"
        :show-input="activeChatTab !== 'events'"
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
              <button class="play-nav-link play-nav-action" type="button" @click="openSettingsModal">
                <i class="ri-settings-3-line" aria-hidden="true"></i>
                <span>Настройки</span>
              </button>
              <button class="play-nav-link play-nav-action play-nav-leave" type="button" @click="leaveGame">
                <i class="ri-logout-box-r-line" aria-hidden="true"></i>
                <span>Покинуть игру</span>
              </button>
            </nav>
          </div>
        </div>
      </header>

      <GameTable />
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
    <ScriptRolesModal
      v-if="scriptRolesModalOpen"
      :script-name="roomScript.name"
      :roles="roomScriptRoles"
      @close="scriptRolesModalOpen = false"
    />
  </section>
</template>

<style scoped lang="scss" src="@/assets/scss/pages/play.scss"></style>






