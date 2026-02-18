<script setup>
import { computed, ref } from 'vue'
import { storeToRefs } from 'pinia'
import { usePlayTableStore } from '@/stores/playTable'
import RoleSelectModal from '@/components/RoleSelectModal.vue'
import VoiceSpoiler from '@/components/VoiceSpoiler.vue'
import ChatSpoiler from '@/components/ChatSpoiler.vue'
import BluffsSpoiler from '@/components/BluffsSpoiler.vue'
import GameTable from '@/components/GameTable.vue'

const playStore = usePlayTableStore()
const { players, rooms, characters, phase, dayCounter, selectedPlayer } = storeToRefs(playStore)

const voiceOpen = ref(true)
const chatOpen = ref(false)
const bluffsOpen = ref(false)
const playNavOpen = ref(false)
const roleModalOpen = ref(false)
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
              <RouterLink class="play-nav-link" to="/" @click="playNavOpen = false">
                <i class="ri-home-5-line" aria-hidden="true"></i>
                <span>Главная</span>
              </RouterLink>
              <RouterLink class="play-nav-link" to="/play" @click="playNavOpen = false">
                <i class="ri-sword-line" aria-hidden="true"></i>
                <span>Игра</span>
              </RouterLink>
              <RouterLink class="play-nav-link" to="/api-check" @click="playNavOpen = false">
                <i class="ri-pulse-line" aria-hidden="true"></i>
                <span>Проверка API</span>
              </RouterLink>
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
  </section>
</template>

<style scoped lang="scss">
.play-page {
  --top-offset: 74px;
  --edge-gap: 12px;
  --inner-gap: 12px;
  --voice-width: min(380px, 34vw);
  --storyteller-size: var(--voice-width);
  --rail-spoiler-height: min(360px, 36vh);
  --chat-spoiler-height: min(400px, 42vh);
  position: fixed;
  inset: 0;
  width: 100vw;
  height: 100vh;
  overflow: hidden;
}

.play-nav-backdrop {
  position: fixed;
  inset: 0;
  z-index: 0;
  border: 0;
  padding: 0;
  background: rgba(0, 0, 0, 0.18);
}

.left-rail {
  position: fixed;
  top: var(--edge-gap);
  bottom: var(--edge-gap);
  left: var(--edge-gap);
  width: var(--voice-width);
  display: flex;
  flex-direction: column;
  gap: var(--inner-gap);
  z-index: 80;
  min-height: 0;
  overflow-y: auto;
  overflow-x: hidden;
}

.side-spoiler {
  position: relative;
  width: 100%;
  min-height: 50px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-m);
  background: rgba(17, 22, 29, 0.96);
  box-shadow: var(--shadow-soft);
  overflow: hidden;
  z-index: 70;
  display: flex;
  flex-direction: column;
}

.bluffs-spoiler {
  flex: 0 0 auto;
  height: var(--rail-spoiler-height);
  max-height: var(--rail-spoiler-height);
  min-height: 50px;
}

.bluffs-spoiler .spoiler-body {
  width: 100%;
  max-width: 100%;
  max-height: calc(var(--rail-spoiler-height) - 50px);
  transform-origin: top left;
}

.bluffs-spoiler {
  height: auto;
  max-height: none;
}

.bluffs-spoiler .spoiler-body {
  flex: 0 0 auto;
  max-height: none;
}

.spoiler-head {
  min-height: 50px;
  padding: 9px 8px;
  border-bottom: 1px solid var(--color-border);
  display: flex;
  align-items: center;
  gap: 8px;
}

.bluffs-spoiler .spoiler-head {
  justify-content: flex-start;
}

.spoiler-head-button {
  width: 100%;
  border: 0;
  background: transparent;
  color: var(--color-text);
  text-align: left;
  cursor: pointer;
  transition: background-color 0.22s ease;

  &:hover {
    background: rgba(255, 255, 255, 0.02);
  }

  &:focus-visible {
    outline: 1px solid rgba(106, 167, 255, 0.7);
    outline-offset: -1px;
  }
}

.bluffs-spoiler .spoiler-head-button {
  width: 100%;
  max-width: 100%;
}

.spoiler-title {
  margin: 0;
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-size: 14px;
  font-weight: 600;
  white-space: nowrap;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  transition: opacity 0.26s ease, transform 0.32s ease;

  i {
    color: var(--color-accent);
  }
}

.spoiler-body {
  flex: 1;
  min-height: 0;
  overflow: hidden;
  padding: 8px;
  opacity: 1;
  transform: translateX(0);
  transition:
    max-height 0.34s cubic-bezier(0.22, 1, 0.36, 1),
    opacity 0.26s ease,
    transform 0.34s cubic-bezier(0.22, 1, 0.36, 1),
    padding 0.26s ease;
}

.spoiler-scroll {
  width: 100%;
  height: 100%;
  min-height: 0;
  overflow: auto;
}

.play-page:not(.bluffs-open) .bluffs-spoiler .spoiler-body {
  max-height: 0;
  padding-top: 0;
  padding-bottom: 0;
  opacity: 0;
  transform: translateY(-6px);
  pointer-events: none;
  overflow: hidden;
}

.play-page:not(.bluffs-open) .bluffs-spoiler .spoiler-head {
  border-bottom-color: transparent;
}

.play-page:not(.bluffs-open) .bluffs-spoiler {
  height: 50px;
  max-height: 50px;
}

.bluff-orbs {
  --token-size: clamp(72px, 7.2vw, 96px);
  display: flex;
  justify-content: center;
  align-items: center;
  flex-wrap: nowrap;
  gap: 12px;
}

.bluff-slot {
  min-width: 0;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0;
}

.table-main {
  position: fixed;
  top: 0;
  bottom: var(--edge-gap);
  left: calc(var(--edge-gap) + var(--voice-width) + var(--inner-gap));
  right: var(--edge-gap);
  min-width: 0;
  display: flex;
  flex-direction: column;
  justify-content: flex-start;
  align-items: stretch;
  gap: 10px;
  padding-top: var(--edge-gap);
  transition: left 0.4s cubic-bezier(0.22, 1, 0.36, 1);
}

.table-header {
  flex: 0 0 auto;
  min-height: 51px;
  height: 51px;
  padding: 0 0 0 10px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-m);
  background: rgba(17, 22, 29, 0.86);
  display: flex;
  flex-direction: row;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  min-width: 0;

  h1 {
    margin: 0;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: clamp(18px, 1.2vw, 22px);
    font-weight: 700;

    i {
      color: var(--color-accent);
    }
  }
}

.table-head-right {
  margin-left: auto;
  min-width: 0;
  display: flex;
  align-items: center;
  gap: 10px;
}

.status-row {
  display: flex;
  flex-direction: row;
  align-items: center;
  gap: 8px;
  flex: 1 1 auto;
  max-width: 100%;
  overflow-x: auto;
  overflow-y: hidden;
  justify-content: flex-end;
}

.status-pill {
  margin: 0;
  padding: 6px 10px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-s);
  background: rgba(255, 255, 255, 0.02);
  font-size: 12px;
  color: var(--color-text-muted);
  display: inline-flex;
  align-items: center;
  gap: 6px;
  white-space: nowrap;
  max-width: 100%;
}

.play-nav {
  position: relative;
  flex: 0 0 auto;
  z-index: 110;
}

.play-nav-toggle {
  position: relative;
  z-index: 2;
  width: 51px;
  height: 51px;
  border: 0;
  padding: 0;
  background: transparent;
  color: var(--color-text);
  display: inline-flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  font-size: 18px;
  transition: color 0.24s ease, background-color 0.24s ease;

  &:hover {
    color: var(--color-accent);
    background: rgba(255, 255, 255, 0.02);
  }
}

.play-nav-links {
  position: absolute;
  z-index: 2;
  top: calc(100% + 8px);
  right: 0;
  width: 208px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-s);
  background: rgba(17, 22, 29, 0.98);
  box-shadow: var(--shadow-soft);
  display: grid;
  gap: 2px;
  padding: 4px;
  opacity: 0;
  transform: translateY(-6px);
  pointer-events: none;
  transition: opacity 0.24s ease, transform 0.24s ease;
}

.play-nav.open .play-nav-links {
  opacity: 1;
  transform: translateY(0);
  pointer-events: auto;
}

.play-nav-link {
  display: grid;
  grid-template-columns: 20px 1fr;
  align-items: center;
  gap: 8px;
  min-height: 36px;
  padding: 6px 8px;
  border: 1px solid transparent;
  border-radius: var(--radius-s);
  color: var(--color-text-muted);
  text-decoration: none;
  font-size: 13px;
  font-weight: 500;
  transition: border-color 0.24s ease, color 0.24s ease, background-color 0.24s ease;

  span {
    white-space: nowrap;
  }

  &:hover {
    color: var(--color-text);
    border-color: var(--color-border);
    background: rgba(255, 255, 255, 0.02);
  }

  &.router-link-exact-active {
    color: var(--color-accent);
    border-color: var(--color-border);
    background: rgba(106, 167, 255, 0.08);
  }
}

.storyteller-seat {
  position: relative;
  width: min(260px, 72%);
  align-self: center;
  flex: 0 0 auto;
  aspect-ratio: 1 / 1;
  border: 1px solid rgba(106, 167, 255, 0.55);
  border-radius: 8px;
  background: rgba(106, 167, 255, 0.08);
  box-shadow: inset 0 0 0 1px rgba(0, 0, 0, 0.38);
  display: grid;
  grid-template-rows: 1fr auto;
  align-items: center;
  justify-items: center;
  padding: 10px 10px 8px;
  z-index: 90;
  color: var(--color-text);

  i {
    color: var(--color-accent);
    font-size: clamp(19px, 2.2vw, 26px);
    line-height: 1;
  }

  span {
    width: 100%;
    text-align: center;
    font-size: clamp(11px, 1.2vw, 13px);
    font-weight: 600;
    line-height: 1.1;
    white-space: nowrap;
  }
}

.status-row {
  scrollbar-width: thin;
  scrollbar-color: rgba(106, 167, 255, 0.45) rgba(255, 255, 255, 0.02);
}

.status-row::-webkit-scrollbar {
  width: 10px;
  height: 10px;
}

.status-row::-webkit-scrollbar-track {
  background: rgba(255, 255, 255, 0.02);
}

.status-row::-webkit-scrollbar-thumb {
  background: rgba(106, 167, 255, 0.45);
  border-radius: 999px;
  border: 2px solid transparent;
  background-clip: content-box;
}

.status-row::-webkit-scrollbar-thumb:hover {
  background: rgba(106, 167, 255, 0.65);
  background-clip: content-box;
}

.spoiler-scroll {
  scrollbar-width: none;
  -ms-overflow-style: none;
}

.spoiler-scroll::-webkit-scrollbar {
  width: 0;
  height: 0;
}

.left-rail {
  scrollbar-width: none;
  -ms-overflow-style: none;
}

.left-rail::-webkit-scrollbar {
  width: 0;
  height: 0;
}

@media (max-width: 1540px) {
  .play-page {
    --voice-width: min(350px, 33vw);
  }
}

@media (max-width: 1120px) {
  .play-page {
    --voice-width: min(320px, 48vw);
  }
}

@media (max-width: 900px) {
  .play-page {
    --voice-width: min(340px, 84vw);
  }

  .table-main {
    left: var(--edge-gap) !important;
    right: var(--edge-gap) !important;
  }

  .side-spoiler {
    z-index: 90;
  }
}

@media (max-width: 560px) {
  .play-page {
    --edge-gap: 8px;
    --inner-gap: 8px;
    --top-offset: 68px;
    --voice-width: min(280px, 88vw);
  }

  .storyteller-seat {
    border-radius: 7px;
    padding: 8px 8px 7px;
  }
}
</style>
