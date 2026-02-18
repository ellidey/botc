<script setup>
import { computed } from 'vue'
import Token from '@/components/Token.vue'

const props = defineProps({
  characters: {
    type: Array,
    default: () => [],
  },
  selectedRoleId: {
    type: [String, Number],
    default: null,
  },
  modalTitle: {
    type: String,
    default: 'Выбрать роль для блефа',
  },
})

defineEmits(['close', 'select-role', 'clear-role'])

const teamGroups = [{ team: 'townsfolk' }, { team: 'outsider' }, { team: 'minion' }, { team: 'demon' }]

const groupedCharacters = computed(() =>
  teamGroups
    .map((group) => ({
      ...group,
      characters: props.characters.filter((character) => character.team === group.team),
    }))
    .filter((group) => group.characters.length > 0),
)

const TEAM_TOKEN_COLORS = {
  townsfolk: {
    hover: 'rgba(77, 144, 255, 0.9)',
    active: 'rgba(77, 144, 255, 1)',
    glow: 'rgba(77, 144, 255, 0.86)',
  },
  outsider: {
    hover: 'rgba(74, 220, 255, 0.9)',
    active: 'rgba(74, 220, 255, 1)',
    glow: 'rgba(74, 220, 255, 0.86)',
  },
  minion: {
    hover: 'rgba(255, 163, 71, 0.9)',
    active: 'rgba(255, 163, 71, 1)',
    glow: 'rgba(255, 163, 71, 0.86)',
  },
  demon: {
    hover: 'rgba(255, 87, 87, 0.9)',
    active: 'rgba(255, 87, 87, 1)',
    glow: 'rgba(255, 87, 87, 0.86)',
  },
}
</script>

<template>
  <div class="role-modal-backdrop" @click.self="$emit('close')">
    <section class="role-modal" role="dialog" aria-modal="true" :aria-label="modalTitle">
      <header class="role-modal-header">
        <h3>{{ modalTitle }}</h3>
        <button class="role-modal-close" type="button" @click="$emit('close')" aria-label="Закрыть выбор роли">
          <i class="ri-close-line" aria-hidden="true"></i>
        </button>
      </header>

      <div class="role-modal-body">
        <div class="role-groups">
          <section v-for="group in groupedCharacters" :key="group.team" class="role-group">
            <ul class="role-token-grid">
              <li v-for="character in group.characters" :key="character.id">
                <div class="role-token-item" :class="{ active: selectedRoleId === character.id, [group.team]: true }">
                  <Token
                    :team="character.team"
                    :aria-label="`Выбрать роль ${character.name}`"
                    :image-src="character.image"
                    :arc-label="character.name"
                    :tooltip="character.ability"
                    :selected="selectedRoleId === character.id"
                    @click="$emit('select-role', character.id)"
                  />
                </div>
              </li>
            </ul>
          </section>

          <section class="role-group role-group-reset">
            <ul class="role-token-grid">
              <li>
                <div class="role-token-item role-token-item-empty" :class="{ active: selectedRoleId === null }">
                  <Token
                    class="role-token"
                    aria-label="Очистить слот роли"
                    :selected="selectedRoleId === null"
                    @click="$emit('clear-role')"
                  />
                </div>
              </li>
            </ul>
          </section>
        </div>
      </div>
    </section>
  </div>
</template>

<style scoped lang="scss">
.role-modal-backdrop {
  position: fixed;
  inset: 0;
  z-index: 240;
  display: grid;
  place-items: center;
  padding: 14px;
  background: rgba(4, 8, 13, 0.68);
}

.role-modal {
  width: min(1000px, calc(100vw - 28px));
  max-height: min(78vh, 720px);
  border: 1px solid var(--color-border);
  border-radius: var(--radius-m);
  background: rgba(17, 22, 29, 0.98);
  box-shadow: var(--shadow-soft);
  display: flex;
  flex-direction: column;
  overflow: hidden;
}

.role-modal-header {
  min-height: 50px;
  padding: 8px 10px 8px 12px;
  border-bottom: 1px solid var(--color-border);
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;

  h3 {
    margin: 0;
    font-size: 14px;
    font-weight: 600;
    color: var(--color-text);
  }
}

.role-modal-close {
  width: 32px;
  height: 32px;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: rgba(255, 255, 255, 0.02);
  color: var(--color-text-muted);
  display: inline-flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: color 0.2s ease, border-color 0.2s ease, background-color 0.2s ease;

  &:hover {
    color: var(--color-text);
    border-color: rgba(106, 167, 255, 0.55);
    background: rgba(106, 167, 255, 0.08);
  }
}

.role-modal-body {
  flex: 1 1 auto;
  min-height: 0;
  overflow: auto;
  padding: 10px;
  scrollbar-width: thin;
  scrollbar-color: rgba(106, 167, 255, 0.45) rgba(255, 255, 255, 0.03);
}

.role-modal-body::-webkit-scrollbar {
  width: 10px;
  height: 10px;
}

.role-modal-body::-webkit-scrollbar-track {
  background: rgba(255, 255, 255, 0.03);
}

.role-modal-body::-webkit-scrollbar-thumb {
  background: rgba(106, 167, 255, 0.45);
  border-radius: 999px;
  border: 2px solid transparent;
  background-clip: content-box;
}

.role-modal-body::-webkit-scrollbar-thumb:hover {
  background: rgba(106, 167, 255, 0.65);
  background-clip: content-box;
}

.role-groups {
  display: grid;
  gap: 14px;
}

.role-group {
  display: grid;
  gap: 8px;
}

.role-token-grid {
  margin: 0;
  padding: 0;
  list-style: none;
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 10px;
}

.role-token-grid > li {
  flex: 0 0 118px;
  display: flex;
  justify-content: center;
}

.role-token-item {
  --token-size: clamp(84px, 8.4vw, 110px);
  min-height: calc(var(--token-size) + 24px);
  width: 100%;
  border: 1px solid var(--color-border);
  border-radius: 8px;
  background: rgba(255, 255, 255, 0.01);
  padding: 6px;
  display: flex;
  align-items: center;
  justify-content: center;
  transition: border-color 0.2s ease, background-color 0.2s ease;

  &.active {
    border-color: rgba(106, 167, 255, 0.75);
    background: rgba(106, 167, 255, 0.08);
  }

  &.townsfolk.active {
    border-color: rgba(77, 144, 255, 0.78);
    background: rgba(77, 144, 255, 0.1);
  }

  &.outsider.active {
    border-color: rgba(74, 220, 255, 0.78);
    background: rgba(74, 220, 255, 0.1);
  }

  &.minion.active {
    border-color: rgba(255, 163, 71, 0.78);
    background: rgba(255, 163, 71, 0.1);
  }

  &.demon.active {
    border-color: rgba(255, 87, 87, 0.78);
    background: rgba(255, 87, 87, 0.1);
  }
}

.role-token-item-empty {
  border-style: dashed;
}

@media (max-width: 640px) {
  .role-modal {
    width: calc(100vw - 16px);
  }

  .role-token-grid {
    gap: 8px;
  }

  .role-token-grid > li {
    flex-basis: 102px;
  }

  .role-token-item {
    --token-size: clamp(78px, 21vw, 100px);
    min-height: calc(var(--token-size) + 20px);
    padding: 5px;
  }
}
</style>
