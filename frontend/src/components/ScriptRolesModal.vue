<script setup>
import AnimatedContent from '@/components/AnimatedContent.vue'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import Token from '@/components/Token.vue'
import russianDjinnJinxes from '@/features/scripts/djinn-jinxes.ru.json'
import { getNightWakeOrder } from '@/features/play/constants/lilMonsta'

const props = defineProps({
  canWakePlayers: { type: Boolean, default: false },
  scriptName: {
    type: String,
    default: 'Сценарий',
  },
  scriptColor: {
    type: String,
    default: '',
  },
  roles: {
    type: Array,
    default: () => [],
  },
  specialRoles: { type: Array, default: () => [] },
  seats: {
    type: Array,
    default: () => [],
  },
  seatRoleIds: {
    type: Object,
    default: () => ({}),
  },
  lilMonstaSeatIds: { type: Array, default: () => [] },
})

const emit = defineEmits(['close', 'wake-seat'])

const TAB_IDS = Object.freeze({
  scriptRoles: 'script-roles',
  firstNight: 'first-night',
  otherNights: 'other-nights',
})

const activeTabId = ref(TAB_IDS.scriptRoles)

const roleGroups = [
  { team: 'townsfolk', title: 'Горожане' },
  { team: 'outsider', title: 'Изгои' },
  { team: 'minion', title: 'Приспешники' },
  { team: 'demon', title: 'Демоны' },
]

function normalizeRoleId(value) {
  return String(value ?? '').trim()
}

const seatIdsByRole = computed(() => {
  const byRole = new Map()
  const seats = new Set(props.seats.map(Number))
  for (const [seatKey, roleId] of Object.entries(props.seatRoleIds ?? {})) {
    const seatId = Number(seatKey)
    const id = normalizeRoleId(roleId)
    if (!id || id === 'lilmonsta' || !Number.isInteger(seatId) || seatId < 1 || !seats.has(seatId)) continue
    if (!byRole.has(id)) byRole.set(id, [])
    byRole.get(id).push(seatId)
  }
  if (props.lilMonstaSeatIds.length) byRole.set('lilmonsta', [...props.lilMonstaSeatIds])
  for (const ids of byRole.values()) ids.sort((a, b) => a - b)
  return byRole
})

function wakeTargets(role) {
  if (!props.canWakePlayers) return []

  const id = normalizeRoleId(role.id)
  if (id === 'lilmonsta') return teamWakeTargets('minion').map(target => target.seatId)

  return seatIdsByRole.value.get(id) ?? []
}

function wakeSeat(seatId) {
  if (props.canWakePlayers) emit('wake-seat', seatId)
}

function teamWakeTargets(team) {
  return rolesOnTable.value
    .filter(role => role.team === team && role.id !== 'lilmonsta')
    .flatMap(role => wakeTargets(role).map(seatId => ({ role, seatId })))
}

function compareRolesByName(left, right) {
  const leftName = String(left?.name ?? '').trim()
  const rightName = String(right?.name ?? '').trim()
  return leftName.localeCompare(rightName, 'ru')
}

const groupedRoles = computed(() =>
  roleGroups
    .map((group) => ({
      ...group,
      roles: props.roles.filter((role) => String(role?.team ?? '').trim() === group.team),
    }))
    .filter((group) => group.roles.length > 0),
)

const roleIdsOnTable = computed(() => {
  const ids = new Set(props.lilMonstaSeatIds.length ? ['lilmonsta'] : [])
  const seatRoleMap = props.seatRoleIds && typeof props.seatRoleIds === 'object' ? props.seatRoleIds : {}

  Object.values(seatRoleMap).forEach((roleId) => {
    const normalizedRoleId = normalizeRoleId(roleId)
    if (!normalizedRoleId || normalizedRoleId === 'lilmonsta') {
      return
    }

    ids.add(normalizedRoleId)
  })

  return ids
})

const rolesOnTable = computed(() => {
  const ids = roleIdsOnTable.value
  if (ids.size === 0) {
    return []
  }

  return props.roles.filter((role) => ids.has(normalizeRoleId(role?.id)))
})

const rolesForNightOrder = computed(() => {
  if (!props.canWakePlayers || rolesOnTable.value.length === 0) return props.roles
  return rolesOnTable.value
})

const djinnRuleGroups = computed(() => {
  const djinn = props.specialRoles.find((role) => role.id === 'djinn')
  if (!djinn) return []
  const roleById = new Map(props.roles.map((role) => [normalizeRoleId(role.id), role]))
  return djinn.djinnRules.map((rule) => ({
    ...rule,
    reason: russianDjinnJinxes[`${rule.first_id}:${rule.second_id}`]
      || russianDjinnJinxes[`${rule.second_id}:${rule.first_id}`]
      || String(rule.reason ?? ''),
    firstRole: roleById.get(normalizeRoleId(rule.first_id)),
    secondRole: roleById.get(normalizeRoleId(rule.second_id)),
  })).filter((rule) => rule.reason)
})

const firstNightRoles = computed(() =>
  rolesForNightOrder.value
    .map((role) => ({
      ...role,
      order: getNightWakeOrder(role, true),
      reminder: String(role?.firstNightReminder ?? '').trim(),
    }))
    .filter((role) => role.order > 0)
    .sort((left, right) => {
      const orderDiff = Number(left.order) - Number(right.order)
      if (orderDiff !== 0) {
        return orderDiff
      }

      return compareRolesByName(left, right)
    }),
)

const otherNightRoles = computed(() =>
  rolesForNightOrder.value
    .map((role) => ({
      ...role,
      order: getNightWakeOrder(role, false),
      reminder: String(role?.otherNightReminder ?? '').trim(),
    }))
    .filter((role) => role.order > 0)
    .sort((left, right) => {
      const orderDiff = Number(left.order) - Number(right.order)
      if (orderDiff !== 0) {
        return orderDiff
      }

      return compareRolesByName(left, right)
    }),
)

const scriptNameStyle = computed(() => {
  const color = String(props.scriptColor ?? '').trim()
  if (!color) {
    return undefined
  }

  return {
    '--script-title-gradient': `linear-gradient(92deg, var(--color-text) 0%, ${color} 100%)`,
  }
})

function closeModal() {
  emit('close')
}

function handleEscape(event) {
  if (event.key === 'Escape') {
    closeModal()
  }
}

onMounted(() => {
  window.addEventListener('keydown', handleEscape)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleEscape)
})
</script>

<template>
  <div class="script-roles-modal-backdrop" @click.self="closeModal">
    <section class="script-roles-modal" role="dialog" aria-modal="true" :aria-label="`Роли сценария ${scriptName}`">
      <header class="script-roles-modal-header">
        <h3>
          Роли сценария:
          <span class="script-roles-modal-script-name" :style="scriptNameStyle">{{ scriptName }}</span>
        </h3>
        <button type="button" class="script-roles-modal-close" aria-label="Закрыть список ролей" @click="closeModal">
          <i class="ri-close-line" aria-hidden="true"></i>
        </button>
      </header>

      <nav class="script-roles-tabs ui-tabs" role="tablist" aria-label="Вкладки ролей сценария">
        <button
          type="button"
          class="script-roles-tab ui-tab"
          role="tab"
          :class="{ 'is-active': activeTabId === TAB_IDS.scriptRoles }"
          :aria-selected="activeTabId === TAB_IDS.scriptRoles"
          @click="activeTabId = TAB_IDS.scriptRoles"
        >
          Роли сценария
        </button>
        <button
          type="button"
          class="script-roles-tab ui-tab"
          role="tab"
          :class="{ 'is-active': activeTabId === TAB_IDS.firstNight }"
          :aria-selected="activeTabId === TAB_IDS.firstNight"
          @click="activeTabId = TAB_IDS.firstNight"
        >
          Первая ночь
        </button>
        <button
          type="button"
          class="script-roles-tab ui-tab"
          role="tab"
          :class="{ 'is-active': activeTabId === TAB_IDS.otherNights }"
          :aria-selected="activeTabId === TAB_IDS.otherNights"
          @click="activeTabId = TAB_IDS.otherNights"
        >
          Другие ночи
        </button>
      </nav>

      <div class="script-roles-modal-body">
        <AnimatedContent :content-key="activeTabId">
          <template v-if="activeTabId === TAB_IDS.scriptRoles">
            <p v-if="groupedRoles.length === 0" class="script-roles-empty">Для этого сценария роли пока не загружены.</p>

            <section
              v-for="group in groupedRoles"
              :key="group.team"
              class="script-role-group"
              :class="`is-${group.team}`"
              :aria-label="group.title"
            >
              <h4>{{ group.title }}</h4>

              <ul class="script-role-list">
                <li v-for="role in group.roles" :key="role.id" class="script-role-item">
                  <div class="script-role-token">
                    <Token
                      :team="role.team"
                      :aria-label="role.name"
                      :image-src="role.image"
                      :arc-label="role.name"
                    />
                  </div>

                  <div class="script-role-meta">
                    <strong>{{ role.name }}</strong>
                    <p>{{ role.ability || 'Описание отсутствует.' }}</p>
                  </div>
                </li>
              </ul>
            </section>

            <section v-if="djinnRuleGroups.length" class="script-djinn-rules" aria-label="Особые правила Джинна">
              <header class="script-djinn-rules-header">
                <div class="script-role-token">
                  <Token team="fabled" aria-label="Джинн" :image-src="specialRoles.find((role) => role.id === 'djinn')?.image" arc-label="Джинн" />
                </div>
                <div class="script-role-meta">
                  <strong>Джинн · особые правила</strong>
                  <p>Применяются при сочетании указанных ролей в сценарии.</p>
                </div>
              </header>
              <ul class="script-djinn-rule-list">
                <li v-for="(rule, index) in djinnRuleGroups" :key="`${rule.first_id}:${rule.second_id}:${index}`">
                  <div class="script-djinn-rule-roles">
                    <Token v-if="rule.firstRole" :team="rule.firstRole.team" :aria-label="rule.firstRole.name" :image-src="rule.firstRole.image" :arc-label="rule.firstRole.name" />
                    <span class="script-djinn-rule-plus" aria-hidden="true">+</span>
                    <Token v-if="rule.secondRole" :team="rule.secondRole.team" :aria-label="rule.secondRole.name" :image-src="rule.secondRole.image" :arc-label="rule.secondRole.name" />
                  </div>
                  <p>{{ rule.reason }}</p>
                </li>
              </ul>
            </section>
          </template>

          <template v-else-if="activeTabId === TAB_IDS.firstNight">
            <p v-if="firstNightRoles.length === 0" class="script-roles-empty">На столе нет ролей которые должны проснуться в первую ночь.</p>

            <ul v-else class="script-night-list">
              <li class="script-night-item is-phase">
                <span class="script-night-order">1</span>

                <div class="script-role-meta">
                  <strong>Сумерки</strong>
                  <p>Начните фазу первой ночи</p>
                </div>
              </li>
              <template v-if="props.seats.length >= 7">
                <li class="script-night-item is-phase">
                  <span class="script-night-order">2</span>

                  <div class="script-role-meta">
                    <strong>Информация о демоне</strong>
                    <p>
                      Разбудите всех приспешников: отправьте "Это демон" и игрока с ролью демона.
                      Отправьте "Это приспешники" и игроков с ролями остальных приспешников.
                    </p>
                    <div v-if="teamWakeTargets('minion').length" class="script-night-actions">
                      <button v-for="target in teamWakeTargets('minion')" :key="target.seatId" type="button" class="script-night-wake" :aria-label="`Разбудить: ${target.role.name}, место ${target.seatId}`" @click="wakeSeat(target.seatId)">
                        <i class="ri-moon-clear-line" aria-hidden="true"></i>
                        <span>Разбудить · {{ target.role.name }} · {{ target.seatId }}</span>
                      </button>
                    </div>
                  </div>
                </li>

                <li class="script-night-item is-phase">
                  <span class="script-night-order">3</span>

                  <div class="script-role-meta">
                    <strong>Информация о приспешниках</strong>
                    <p>
                      Разбудите демона: отправьте "Это приспешники" и игроков с ролями приспешников.
                    </p>
                    <div v-if="teamWakeTargets('demon').length" class="script-night-actions">
                      <button v-for="target in teamWakeTargets('demon')" :key="target.seatId" type="button" class="script-night-wake" :aria-label="`Разбудить: ${target.role.name}, место ${target.seatId}`" @click="wakeSeat(target.seatId)">
                        <i class="ri-moon-clear-line" aria-hidden="true"></i>
                        <span>Разбудить · {{ target.role.name }} · {{ target.seatId }}</span>
                      </button>
                    </div>
                  </div>
                </li>
              </template>

              <li v-for="(role, index) in firstNightRoles" :key="`first-night-${role.id}`" class="script-night-item">
                <span class="script-night-order">{{ index + (props.seats.length >= 7 ? 4 : 2) }}</span>

                <div class="script-role-token">
                  <Token
                    :team="role.team"
                    :aria-label="role.name"
                    :image-src="role.image"
                    :arc-label="role.name"
                    :tooltip="role.ability || ''"
                  />
                </div>

                <div class="script-role-meta">
                  <strong>{{ role.name }}</strong>
                  <p>{{ role.reminder || 'Напоминание отсутствует.' }}</p>
                  <div v-if="wakeTargets(role).length" class="script-night-actions">
                    <button v-for="seatId in wakeTargets(role)" :key="seatId" type="button" class="script-night-wake" :aria-label="`Разбудить: ${role.name}, место ${seatId}`" @click="wakeSeat(seatId)">
                      <i class="ri-moon-clear-line" aria-hidden="true"></i>
                      <span>{{ wakeTargets(role).length > 1 ? `Разбудить · место ${seatId}` : 'Разбудить' }}</span>
                    </button>
                  </div>
                </div>
              </li>

              <li class="script-night-item is-phase">
                <span class="script-night-order">{{ firstNightRoles.length + (props.seats.length >= 7 ? 4 : 2) }}</span>

                <div class="script-role-meta">
                  <strong>Рассвет</strong>
                  <p>
                    Завершите ночную фазу и перейдите в день.
                  </p>
                </div>
              </li>
            </ul>
          </template>

          <template v-else>
            <p v-if="otherNightRoles.length === 0" class="script-roles-empty">На столе нет ролей которые просыпаются в другие ночи.</p>

            <ul v-else class="script-night-list">
              <li class="script-night-item is-phase">
                <span class="script-night-order">1</span>

                <div class="script-role-meta">
                  <strong>Сумерки</strong>
                  <p>Начните фазу первой ночи</p>
                </div>
              </li>

              <li v-for="(role, index) in otherNightRoles" :key="`other-night-${role.id}`" class="script-night-item">
                <span class="script-night-order">{{ index + 2 }}</span>

                <div class="script-role-token">
                  <Token
                    :team="role.team"
                    :aria-label="role.name"
                    :image-src="role.image"
                    :arc-label="role.name"
                    :tooltip="role.ability || ''"
                  />
                </div>

                <div class="script-role-meta">
                  <strong>{{ role.name }}</strong>
                  <p>{{ role.reminder || 'Напоминание отсутствует.' }}</p>
                  <div v-if="wakeTargets(role).length" class="script-night-actions">
                    <button v-for="seatId in wakeTargets(role)" :key="seatId" type="button" class="script-night-wake" :aria-label="`Разбудить: ${role.name}, место ${seatId}`" @click="wakeSeat(seatId)">
                      <i class="ri-moon-clear-line" aria-hidden="true"></i>
                      <span>{{ wakeTargets(role).length > 1 ? `Разбудить · место ${seatId}` : 'Разбудить' }}</span>
                    </button>
                  </div>
                </div>
              </li>

              <li class="script-night-item is-phase">
                <span class="script-night-order">{{ otherNightRoles.length +  2 }}</span>

                <div class="script-role-meta">
                  <strong>Рассвет</strong>
                  <p>
                    Завершите ночную фазу и перейдите в день.
                  </p>
                </div>
              </li>
            </ul>
          </template>
        </AnimatedContent>
      </div>
    </section>
  </div>
</template>

<style scoped lang="scss" src="@/assets/scss/components/script-roles-modal.scss"></style>
