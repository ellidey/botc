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

<style scoped lang="scss" src="@/assets/scss/components/role-select-modal.scss"></style>







