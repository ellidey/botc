<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import JoinSessionModal from '@/components/JoinSessionModal.vue'
import CreateGameModal from '@/components/CreateGameModal.vue'

const games = [
  {
    id: 'room-1',
    roomName: 'Сумеречный Город',
    script: 'Trouble Brewing',
    storyteller: 'Артем',
    players: 12,
    maxPlayers: 15,
    spectators: 6,
    phase: 'День',
    phaseTone: 'day',
  },
  {
    id: 'room-2',
    roomName: 'Черная Колокольня',
    script: 'Trouble Brewing',
    storyteller: 'Марина',
    players: 9,
    maxPlayers: 12,
    spectators: 3,
    phase: 'Ночь',
    phaseTone: 'night',
  },
  {
    id: 'room-3',
    roomName: 'Северная Площадь',
    script: 'Trouble Brewing',
    storyteller: 'Илья',
    players: 7,
    maxPlayers: 10,
    spectators: 11,
    phase: 'Обсуждение',
    phaseTone: 'discussion',
  },
  {
    id: 'room-4',
    roomName: 'Теневой Двор',
    script: 'Trouble Brewing',
    storyteller: 'Ольга',
    players: 14,
    maxPlayers: 15,
    spectators: 2,
    phase: 'Голосование',
    phaseTone: 'vote',
  },
]

const router = useRouter()
const createModalOpen = ref(false)
const joinModalOpen = ref(false)

function openCreateModal() {
  createModalOpen.value = true
}

function closeCreateModal() {
  createModalOpen.value = false
}

function openJoinModal() {
  joinModalOpen.value = true
}

function closeJoinModal() {
  joinModalOpen.value = false
}

function handleCreateGame({ sessionId, visibility }) {
  closeCreateModal()
  router.push({
    path: '/play',
    query: { session: sessionId, visibility },
  })
}

function handleJoinBySession(sessionId) {
  closeJoinModal()
  router.push({
    path: '/play',
    query: { session: sessionId },
  })
}
</script>

<template>
  <section class="games-page">
    <div class="games-card">
      <header class="games-head">
        <h1>Выбор игр</h1>
        <p>Выберите комнату и подключитесь к текущей партии</p>
      </header>

      <div class="games-actions">
        <button type="button" class="games-action is-primary" @click="openCreateModal">
          <i class="ri-add-line" aria-hidden="true"></i>
          <span>Создать игру</span>
        </button>
        <button type="button" class="games-action" @click="openJoinModal">
          <i class="ri-login-box-line" aria-hidden="true"></i>
          <span>Присоединиться</span>
        </button>
      </div>

      <div class="games-table-wrap">
        <table class="games-table">
          <thead>
            <tr>
              <th>Комната</th>
              <th>Сценарий</th>
              <th>Рассказчик</th>
              <th>Игроки</th>
              <th>Фаза</th>
              <th class="action-head"></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="game in games" :key="game.id">
              <td class="room-col">{{ game.roomName }}</td>
              <td>{{ game.script }}</td>
              <td>{{ game.storyteller }}</td>
              <td>
                <div class="players-meta">
                  <span class="players-item">
                    <i class="ri-user-3-line" aria-hidden="true"></i>
                    {{ game.players }}/{{ game.maxPlayers }}
                  </span>
                  <span v-if="game.spectators > 0" class="players-item spectators-item">
                    <i class="ri-eye-line" aria-hidden="true"></i>
                    {{ game.spectators }}
                  </span>
                </div>
              </td>
              <td>
                <span class="phase-pill" :class="`is-${game.phaseTone}`">{{ game.phase }}</span>
              </td>
              <td class="action-col">
                <RouterLink class="open-room" to="/play">
                  Открыть
                  <i class="ri-arrow-right-up-line" aria-hidden="true"></i>
                </RouterLink>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <CreateGameModal
      v-if="createModalOpen"
      @close="closeCreateModal"
      @submit="handleCreateGame"
    />

    <JoinSessionModal
      v-if="joinModalOpen"
      @close="closeJoinModal"
      @submit="handleJoinBySession"
    />
  </section>
</template>

<style scoped lang="scss">
.games-page {
  min-height: calc(100vh - clamp(20px, 3vw, 36px));
  display: grid;
  place-items: center;
}

.games-card {
  width: min(1180px, 100%);
  display: grid;
  gap: 14px;
  padding: clamp(12px, 1.8vw, 18px);
  border: 1px solid var(--color-border);
  border-radius: var(--radius-m);
  background: linear-gradient(150deg, rgba(255, 255, 255, 0.03), rgba(255, 255, 255, 0)), var(--color-surface);
  box-shadow: var(--shadow-soft);
}

.games-head {
  text-align: center;

  h1 {
    margin: 0;
    font-size: clamp(20px, 2.2vw, 28px);
    font-weight: 700;
    color: var(--color-text);
  }

  p {
    margin: 6px 0 0;
    color: var(--color-text-muted);
    font-size: 13px;
  }
}

.games-table-wrap {
  overflow: auto;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-s);
  background: var(--color-surface-2);
}

.games-actions {
  display: flex;
  justify-content: center;
  gap: 8px;
  flex-wrap: wrap;
}

.games-action {
  min-height: 34px;
  padding: 0 12px;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-s);
  background: var(--color-surface-2);
  color: var(--color-text);
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
  transition: border-color 0.2s ease, color 0.2s ease, background-color 0.2s ease;

  &:hover {
    border-color: rgba(106, 167, 255, 0.56);
    color: var(--color-accent);
    background: rgba(106, 167, 255, 0.12);
  }
}

.games-action.is-primary {
  background: rgba(106, 167, 255, 0.16);
}

.games-table {
  width: 100%;
  min-width: 800px;
  border-collapse: collapse;

  th,
  td {
    padding: 11px 12px;
    border-bottom: 1px solid var(--color-border);
    text-align: left;
    font-size: 13px;
    color: var(--color-text);
    vertical-align: middle;
  }

  th {
    font-size: 11px;
    font-weight: 600;
    color: var(--color-text-muted);
    text-transform: uppercase;
    letter-spacing: 0.04em;
    background: rgba(255, 255, 255, 0.02);
    position: sticky;
    top: 0;
    z-index: 1;
  }

  tbody tr {
    transition: background-color 0.22s ease;
  }

  tbody tr:hover {
    background: rgba(255, 255, 255, 0.02);
  }

  tbody tr:last-child td {
    border-bottom: 0;
  }
}

.room-col {
  font-weight: 650;
}

.players-meta {
  display: inline-flex;
  align-items: center;
  gap: 10px;
}

.players-item {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  white-space: nowrap;

  i {
    color: var(--color-text-muted);
    font-size: 14px;
  }
}

.spectators-item {
  color: var(--color-text-muted);
}

.action-head,
.action-col {
  text-align: right;
}

.phase-pill.is-day {
  border-color: rgba(106, 167, 255, 0.46);
  color: rgba(154, 198, 255, 0.98);
}

.phase-pill.is-night {
  border-color: rgba(173, 144, 255, 0.46);
  color: rgba(203, 187, 255, 0.98);
}

.phase-pill.is-discussion {
  border-color: rgba(74, 220, 255, 0.46);
  color: rgba(152, 233, 255, 0.98);
}

.phase-pill.is-vote {
  border-color: rgba(255, 163, 71, 0.46);
  color: rgba(255, 206, 150, 0.98);
}

.phase-pill {
  padding: 4px 8px;
  border: 1px solid var(--color-border);
  border-radius: 999px;
  font-size: 11px;
  font-weight: 600;
  line-height: 1;
  color: var(--color-text-muted);
  background: rgba(255, 255, 255, 0.02);
}

.open-room {
  min-height: 30px;
  padding: 0 10px;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-s);
  text-decoration: none;
  font-size: 12px;
  font-weight: 600;
  color: var(--color-text);
  background: rgba(106, 167, 255, 0.1);
  transition: border-color 0.2s ease, color 0.2s ease, background-color 0.2s ease;

  &:hover {
    border-color: rgba(106, 167, 255, 0.56);
    color: var(--color-accent);
    background: rgba(106, 167, 255, 0.16);
  }
}

@media (max-width: 620px) {
  .games-page {
    min-height: auto;
    place-items: stretch;
  }

  .games-card {
    gap: 10px;
  }

  .games-head p {
    font-size: 12px;
  }
}
</style>
