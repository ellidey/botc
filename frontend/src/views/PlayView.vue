<script setup>
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import { storeToRefs } from 'pinia'
import { usePlayTableStore } from '@/stores/playTable'
import RoleSelectModal from '@/components/RoleSelectModal.vue'
import SettingsModal from '@/components/SettingsModal.vue'
import VoiceSpoiler from '@/components/VoiceSpoiler.vue'
import ChatSpoiler from '@/components/ChatSpoiler.vue'
import BluffsSpoiler from '@/components/BluffsSpoiler.vue'
import GameTable from '@/components/GameTable.vue'

const playStore = usePlayTableStore()
const router = useRouter()
const { players, rooms, characters, phase, dayCounter, selectedPlayer } = storeToRefs(playStore)

const voiceOpen = ref(true)
const chatOpen = ref(false)
const bluffsOpen = ref(false)
const playNavOpen = ref(false)
const roleModalOpen = ref(false)
const settingsModalOpen = ref(false)
const activeBluffSlot = ref(null)
const bluffSlots = ref([null, null, null])
const activeChatTab = ref('common')
const chatDraft = ref('')
const chatMessageSeq = ref(1000)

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

const currentVoiceRoomLabel = computed(() => {
  const roomId = selectedPlayer.value?.roomId
  if (!roomId) return 'Главная площадь'

  return rooms.value.find((room) => room.id === roomId)?.name ?? 'Главная площадь'
})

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
  return names.length ? names.join(', ') : 'Пусто'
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

function openSettingsModal() {
  playNavOpen.value = false
  settingsModalOpen.value = true
}

async function leaveGame() {
  playNavOpen.value = false
  await router.push('/')
}

</script>

<template>
  <section class="play-page" :class="{ 'voice-open': voiceOpen, 'chat-open': chatOpen, 'bluffs-open': bluffsOpen }">
    <aside class="left-rail">
      <div class="storyteller-seat" aria-label="Место ведущего">
        <i class="ri-magic-line" aria-hidden="true"></i>
        <span>Ведущий</span>
      </div>

      <VoiceSpoiler
        :open="voiceOpen"
        :rooms="rooms"
        :selected-room-id="selectedPlayer?.roomId ?? null"
        :disabled="!selectedPlayer"
        :room-users-by-id="voiceRoomUsersById"
        @toggle="toggleLeftSpoiler('voice')"
        @move-room="playStore.movePlayerToRoom"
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
        <h1>
          <i class="ri-voiceprint-line" aria-hidden="true"></i>
          {{ currentVoiceRoomLabel }}
        </h1>

        <div class="table-head-right">
          <div class="status-row">
            <p class="status-pill">
              <i class="ri-timer-line" aria-hidden="true"></i>
              {{ phaseLabel }} {{ dayCounter }}
            </p>
            <p class="status-pill">
              <i class="ri-group-line" aria-hidden="true"></i>
              Гаражан: {{ townsfolkCount }}
            </p>
            <p class="status-pill">
              <i class="ri-user-unfollow-line" aria-hidden="true"></i>
              Изгоев: {{ outsiderCount }}
            </p>
            <p class="status-pill">
              <i class="ri-sword-line" aria-hidden="true"></i>
              Приспешников: {{ minionCount }}
            </p>
            <p class="status-pill">
              <i class="ri-skull-line" aria-hidden="true"></i>
              Демонов: {{ demonCount }}
            </p>
          </div>

          <div class="play-nav" :class="{ open: playNavOpen }">
            <button class="play-nav-toggle" type="button" @click="playNavOpen = !playNavOpen" aria-label="Открыть меню">
              <i class="ri-menu-4-line" aria-hidden="true"></i>
            </button>
            <button v-if="playNavOpen" class="play-nav-backdrop" type="button" @click="playNavOpen = false" aria-label="Закрыть меню"></button>

            <nav class="play-nav-links">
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
  </section>
</template>

<style scoped lang="scss" src="@/assets/scss/pages/play.scss"></style>






