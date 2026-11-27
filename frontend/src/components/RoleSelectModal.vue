<script setup>
import AnimatedContent from '@/components/AnimatedContent.vue'
import { computed, ref, watch } from 'vue'
import Token from '@/components/Token.vue'

const props = defineProps({
  characters: {
    type: Array,
    default: () => [],
  },
  travelers: {
    type: Array,
    default: () => [],
  },
  selectedRoleId: {
    type: [String, Number],
    default: null,
  },
  dimmedRoleIds: {
    type: Array,
    default: () => [],
  },
  modalTitle: {
    type: String,
    default: 'Выбрать роль для блефа',
  },
})

const emit = defineEmits(['close', 'select-role', 'clear-role'])
const activeRoleTab = ref('scenario')
const teamGroups = [{ team: 'townsfolk' }, { team: 'outsider' }, { team: 'minion' }, { team: 'demon' }]

function normalizeSelectableRoleId(value) {
  if (value === null || value === undefined) {
    return null
  }

  const normalized = String(value).trim()
  return normalized.length > 0 ? normalized : null
}

const selectedRoleIdNormalized = computed(() => normalizeSelectableRoleId(props.selectedRoleId))
const isClearSelected = computed(() => selectedRoleIdNormalized.value === null)
const dimmedRoleIdsSet = computed(() =>
  new Set(
    (Array.isArray(props.dimmedRoleIds) ? props.dimmedRoleIds : [])
      .map((value) => normalizeSelectableRoleId(value))
      .filter((value) => value !== null),
  ),
)

function isSelectedRole(roleId) {
  const normalizedRoleId = normalizeSelectableRoleId(roleId)
  return normalizedRoleId !== null && selectedRoleIdNormalized.value === normalizedRoleId
}

function isDimmedRole(roleId) {
  const normalizedRoleId = normalizeSelectableRoleId(roleId)
  return normalizedRoleId !== null && dimmedRoleIdsSet.value.has(normalizedRoleId)
}

const groupedCharacters = computed(() =>
  teamGroups
    .map((group) => ({
      ...group,
      characters: props.characters.filter((character) => character.team === group.team),
    }))
    .filter((group) => group.characters.length > 0),
)

const travelerCharacters = computed(() =>
  (Array.isArray(props.travelers) ? props.travelers : [])
    .map((traveler) => {
      if (!traveler || typeof traveler !== 'object') {
        return null
      }

      const travelerId = Number(traveler.id ?? 0)
      if (!Number.isInteger(travelerId) || travelerId < 1) {
        return null
      }

      const travelerName = String(traveler.name ?? '').trim()
      if (!travelerName) {
        return null
      }

      return {
        id: travelerId,
        tokenRoleId: `traveler:${travelerId}`,
        name: travelerName,
        image: typeof traveler.image === 'string' ? traveler.image : '',
        description: typeof traveler.description === 'string' ? traveler.description : '',
      }
    })
    .filter((traveler) => traveler && typeof traveler === 'object'),
)

const hasTravelerTab = computed(() => travelerCharacters.value.length > 0)

watch(
  hasTravelerTab,
  (nextHasTravelerTab) => {
    if (!nextHasTravelerTab && activeRoleTab.value !== 'scenario') {
      activeRoleTab.value = 'scenario'
    }
  },
  { immediate: true },
)
</script>

<template>
  <div class="role-modal-backdrop" @click.self="emit('close')">
    <section class="role-modal" role="dialog" aria-modal="true" :aria-label="modalTitle">
      <header class="role-modal-header">
        <h3>{{ modalTitle }}</h3>
        <button class="role-modal-close" type="button" @click="emit('close')" aria-label="Закрыть выбор роли">
          <i class="ri-close-line" aria-hidden="true"></i>
        </button>
      </header>

      <div class="role-modal-body">
        <div v-if="hasTravelerTab" class="role-modal-tabs ui-tabs" role="tablist" aria-label="Типы ролей">
          <button
            class="role-modal-tab ui-tab"
            type="button"
            role="tab"
            :class="{ 'is-active': activeRoleTab === 'scenario' }"
            :aria-selected="activeRoleTab === 'scenario'"
            @click="activeRoleTab = 'scenario'"
          >
            Роли сценария
          </button>
          <button
            class="role-modal-tab ui-tab"
            type="button"
            role="tab"
            :class="{ 'is-active': activeRoleTab === 'travelers' }"
            :aria-selected="activeRoleTab === 'travelers'"
            @click="activeRoleTab = 'travelers'"
          >
            Путешественники
          </button>
        </div>

        <AnimatedContent :content-key="activeRoleTab">
          <div class="role-groups">
            <template v-if="activeRoleTab === 'scenario'">
              <section v-for="group in groupedCharacters" :key="group.team" class="role-group">
                <ul class="role-token-grid">
                  <li v-for="character in group.characters" :key="character.id">
                    <div
                      class="role-token-item"
                      :class="{ active: isSelectedRole(character.id), 'is-dimmed': isDimmedRole(character.id), [group.team]: true }"
                    >
                      <Token
                        :team="character.team"
                        :aria-label="`Выбрать роль ${character.name}`"
                        :image-src="character.image"
                        :arc-label="character.name"
                        :tooltip="character.ability"
                        :selected="isSelectedRole(character.id)"
                        @click="emit('select-role', character.id)"
                      />
                    </div>
                  </li>
                </ul>
              </section>
            </template>

            <template v-else>
              <section class="role-group">
                <ul class="role-token-grid">
                  <li v-for="traveler in travelerCharacters" :key="traveler.tokenRoleId">
                    <div
                      class="role-token-item traveler"
                      :class="{ active: isSelectedRole(traveler.tokenRoleId), 'is-dimmed': isDimmedRole(traveler.tokenRoleId) }"
                    >
                      <Token
                        team="traveler"
                        :aria-label="`Выбрать роль ${traveler.name}`"
                        :image-src="traveler.image"
                        :arc-label="traveler.name"
                        :tooltip="traveler.description"
                        :selected="isSelectedRole(traveler.tokenRoleId)"
                        @click="emit('select-role', traveler.tokenRoleId)"
                      />
                    </div>
                  </li>
                </ul>
              </section>
            </template>

            <section class="role-group role-group-reset">
              <ul class="role-token-grid">
                <li>
                  <div class="role-token-item role-token-item-empty" :class="{ active: isClearSelected }">
                    <Token
                      class="role-token"
                      aria-label="Очистить слот роли"
                      :selected="isClearSelected"
                      @click="emit('clear-role')"
                    />
                  </div>
                </li>
              </ul>
            </section>
          </div>
        </AnimatedContent>
      </div>
    </section>
  </div>
</template>

<style scoped lang="scss" src="@/assets/scss/components/role-select-modal.scss"></style>
