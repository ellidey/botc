<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import Token from '@/components/Token.vue'
import goodReminderImage from '@/assets/image/good.webp'
import evilReminderImage from '@/assets/image/evil.webp'

const props = defineProps({
  grimoire: {
    type: Object,
    default: () => ({ seats: [] }),
  },
  roles: {
    type: Array,
    default: () => [],
  },
  travelers: {
    type: Array,
    default: () => [],
  },
  reminderRoles: {
    type: Array,
    default: () => [],
  },
  canApplyToTable: Boolean,
})

const emit = defineEmits(['close', 'apply-to-table'])

const roleById = computed(() => {
  const roleMap = new Map(
    [...props.reminderRoles, ...props.roles].map((role) => [String(role?.id ?? '').trim(), role]),
  )
  const travelerList = Array.isArray(props.travelers) ? props.travelers : []
  travelerList.forEach((traveler) => {
    const rawId = String(traveler?.tokenRoleId ?? traveler?.role_id ?? '').trim()
    const roleId = rawId.startsWith('traveler:') ? rawId : `traveler:${traveler?.id ?? ''}`
    if (roleId !== 'traveler:') {
      roleMap.set(roleId, {
        ...traveler,
        id: roleId,
        team: 'traveler',
        ability: traveler?.description ?? '',
      })
    }
  })
  return roleMap
})
const seats = computed(() => (Array.isArray(props.grimoire?.seats) ? props.grimoire.seats : [])
  .map((seat) => {
    const seatId = Number(seat?.seat_id ?? 0)
    const seatNumber = Number(seat?.seat_number) || seatId
    const roleId = String(seat?.role_id ?? '').trim()
    const role = roleById.value.get(roleId) ?? null
    const reminders = (Array.isArray(seat?.reminder_tokens) ? seat.reminder_tokens : [])
      .filter((token) => token && typeof token === 'object' && String(token.label ?? '').trim())
    return { seatId, seatNumber, roleId, role, reminders }
  })
  .filter((seat) => seat.seatId > 0 && (seat.roleId || seat.reminders.length > 0))
  .sort((left, right) => left.seatNumber - right.seatNumber))

const selectedSeatId = ref(null)
const selectedSeat = computed(() => seats.value.find(seat => seat.seatId === selectedSeatId.value) ?? seats.value[0])
const teamNames = {
  townsfolk: 'Горожанин',
  outsider: 'Изгой',
  minion: 'Приспешник',
  demon: 'Демон',
  traveler: 'Странник',
}
const roleTokenSize = 64
const reminderTokenSize = 48
const reminderStride = reminderTokenSize + 8
const firstReminderOffset = (roleTokenSize + reminderTokenSize) / 2 + 8

const seatSpacing = computed(() => Math.sin(Math.PI / Math.max(2, seats.value.length)))
const minimumBoardSize = computed(() => Math.ceil((roleTokenSize + 8) / seatSpacing.value + roleTokenSize + 24))

function tokenPosition(seatIndex, inwardOffset = '0px') {
  const angle = -Math.PI / 2 + 2 * Math.PI * seatIndex / seats.value.length
  const radius = `(50cqi - ${roleTokenSize / 2 + 12}px - ${inwardOffset})`

  return {
    left: `calc(50% + ${Math.cos(angle)} * ${radius})`,
    top: `calc(50% + ${Math.sin(angle)} * ${radius})`,
  }
}

function reminderRowStride(seatIndex) {
  const spaces = Math.max(1, seats.value[seatIndex].reminders.length - 1)
  const edgePadding = roleTokenSize / 2 + 12 + firstReminderOffset + reminderTokenSize / 2
  return `min(var(--reminder-step), (100cqi - ${edgePadding}px) / ${spaces})`
}

function reminderPosition(seatIndex, reminderIndex) {
  return tokenPosition(seatIndex, `(${firstReminderOffset}px + ${reminderIndex} * ${reminderRowStride(seatIndex)})`)
}

function reminderRowHitArea(seatIndex, count) {
  return {
    ...tokenPosition(seatIndex),
    width: `calc(${firstReminderOffset + reminderTokenSize / 2}px + ${count - 1} * ${reminderRowStride(seatIndex)})`,
    rotate: `${90 + 360 * seatIndex / seats.value.length}deg`,
  }
}

function selectAdjacentSeat(direction) {
  const count = seats.value.length
  if (!count) return
  const index = seats.value.indexOf(selectedSeat.value)
  selectedSeatId.value = seats.value[(index + direction + count) % count].seatId
}

function reminderRole(token) {
  const roleId = String(token?.role_id ?? '').trim()
  if (roleId) {
    return props.reminderRoles.find((role) => String(role?.id ?? '').trim() === roleId)
      ?? roleById.value.get(roleId)
      ?? null
  }

  const label = String(token?.label ?? '').trim()
  return props.reminderRoles.find((role) => {
    const labels = [
      ...(Array.isArray(role?.reminders) ? role.reminders : []),
      ...(Array.isArray(role?.remindersGlobal) ? role.remindersGlobal : []),
      ...(Array.isArray(role?.reminders_global) ? role.reminders_global : []),
    ]
    return labels.some((value) => String(value ?? '').trim() === label)
  }) ?? null
}

function reminderIconStyle(token) {
  const label = String(token?.label ?? '').trim()
  const role = reminderRole(token)
  let image = ''
  if (label.toLocaleLowerCase('ru') === 'добро') image = goodReminderImage
  else if (label.toLocaleLowerCase('ru') === 'зло') image = evilReminderImage
  else if (String(token?.id ?? '').startsWith('custom:')) image = 'var(--image-other-reminder)'
  else image = String(role?.image ?? '').trim()

  return {
    backgroundImage: image.startsWith('var(') ? image : image ? `url("${image}")` : 'var(--image-other-reminder)',
  }
}

function reminderLabelPathId(seatId, index) {
  return `night-grimoire-reminder-${seatId}-${index}`
}

function handleKeydown(event) {
  if (event.key === 'Escape') emit('close')
}

onMounted(() => {
  window.addEventListener('keydown', handleKeydown)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleKeydown)
})
</script>

<template>
  <Teleport to="body">
    <div class="night-grimoire-backdrop" @click.self="emit('close')">
      <section class="night-grimoire-modal" role="dialog" aria-modal="true" aria-label="Гримуар">
        <header class="night-grimoire-header">
          <h2>Гримуар</h2>
          <div class="night-grimoire-actions">
            <button
              v-if="canApplyToTable && seats.length"
              type="button"
              class="night-grimoire-apply"
              @click="emit('apply-to-table', seats)"
            >
              Перенести на стол
            </button>
            <button type="button" class="night-grimoire-close" aria-label="Закрыть гримуар" @click="emit('close')">
              <i class="ri-close-line" aria-hidden="true"></i>
            </button>
          </div>
        </header>

        <div v-if="seats.length" class="night-grimoire-layout">
          <div class="night-grimoire-board-scroll">
            <div
              class="night-grimoire-board"
              :style="{
                '--min-board-size': `${minimumBoardSize}px`,
                '--role-token-size': `${roleTokenSize}px`,
                '--reminder-size': `${reminderTokenSize}px`,
                '--expanded-reminder-step': `${reminderStride}px`,
              }"
            >
              <span class="night-grimoire-seal" aria-hidden="true"></span>
              <div v-for="(seat, seatIndex) in seats" :key="seat.seatId" class="night-grimoire-seat">
                <span
                  v-if="seat.reminders.length"
                  class="night-grimoire-reminder-hit-area"
                  :style="reminderRowHitArea(seatIndex, seat.reminders.length)"
                  aria-hidden="true"
                ></span>
                <Token
                  class="night-grimoire-role-token"
                  :style="tokenPosition(seatIndex)"
                  :aria-label="`Место ${seat.seatNumber}, ${seat.role?.name || seat.roleId || 'без роли'}`"
                  :aria-pressed="seat.seatId === selectedSeat.seatId"
                  :selected="seat.seatId === selectedSeat.seatId"
                  @click="selectedSeatId = seat.seatId"
                  :team="seat.role?.team || 'townsfolk'"
                  :image-src="seat.role?.image || ''"
                  :arc-label="seat.role?.name || seat.roleId || `Место ${seat.seatNumber}`"
                />

                <button
                  v-for="(token, reminderIndex) in seat.reminders"
                  :key="`${seat.seatId}:${token.id || token.label}:${reminderIndex}`"
                  type="button"
                  class="night-grimoire-reminder"
                  :style="reminderPosition(seatIndex, reminderIndex)"
                  :title="token.label"
                  :aria-label="`${token.label}. Показать напоминания места ${seat.seatNumber}`"
                  @click="selectedSeatId = seat.seatId"
                >
                  <span class="night-grimoire-reminder-icon" :style="reminderIconStyle(token)" aria-hidden="true"></span>
                  <svg class="night-grimoire-reminder-label" viewBox="0 0 100 116" aria-hidden="true">
                    <path :id="reminderLabelPathId(seat.seatId, reminderIndex)" d="M -4 0 A 1 1 0 0 0 102 0" fill="none" />
                    <text :class="{ 'is-long': token.label.length > 12, 'is-very-long': token.label.length > 16 }">
                      <textPath :href="`#${reminderLabelPathId(seat.seatId, reminderIndex)}`" startOffset="50%">{{ token.label }}</textPath>
                    </text>
                  </svg>
                </button>
              </div>
            </div>
          </div>
          <aside class="night-grimoire-details" aria-label="Выбранное место">
            <div class="night-grimoire-seat-nav">
              <strong>Место {{ selectedSeat.seatNumber }}</strong>
              <div v-if="seats.length > 1">
                <button type="button" aria-label="Предыдущее место" @click="selectAdjacentSeat(-1)">
                  <i class="ri-arrow-left-s-line" aria-hidden="true"></i>
                </button>
                <button type="button" aria-label="Следующее место" @click="selectAdjacentSeat(1)">
                  <i class="ri-arrow-right-s-line" aria-hidden="true"></i>
                </button>
              </div>
            </div>
            <div :key="selectedSeat.seatId" class="night-grimoire-seat-info">
              <img v-if="selectedSeat.role?.image" :src="selectedSeat.role.image" alt="" />
              <small v-if="teamNames[selectedSeat.role?.team]">{{ teamNames[selectedSeat.role.team] }}</small>
              <h3>{{ selectedSeat.role?.name || selectedSeat.roleId || 'Без роли' }}</h3>
              <p v-if="selectedSeat.role?.ability">{{ selectedSeat.role.ability }}</p>
              <h4>Жетоны напоминаний</h4>
              <ul v-if="selectedSeat.reminders.length">
                <li v-for="(token, i) in selectedSeat.reminders" :key="token.id || i">
                  <span :style="reminderIconStyle(token)" aria-hidden="true"></span>{{ token.label }}
                </li>
              </ul>
              <p v-else class="night-grimoire-no-reminders">Нет жетонов</p>
            </div>
          </aside>
        </div>
        <p v-else class="night-grimoire-empty">В отправленном гримуаре нет ролей и жетонов.</p>
      </section>
    </div>
  </Teleport>
</template>

<style scoped lang="scss">
.night-grimoire-backdrop {
  position: fixed;
  z-index: 1250;
  inset: 0;
  display: grid;
  place-items: center;
  padding: 18px;
  overflow: hidden;
  background: rgba(6, 8, 14, 0.72);
  backdrop-filter: blur(10px);
  animation: night-grimoire-fade-in 180ms ease both;
}

.night-grimoire-modal {
  box-sizing: border-box;
  width: min(100%, 980px);
  display: grid;
  padding: clamp(14px, 2vw, 22px);
  gap: 14px;
  border-radius: 24px;
  color: var(--color-text);
  background: var(--color-surface);
  box-shadow: 0 12px 40px rgb(0 0 0 / 22%);
  animation: night-grimoire-rise-in 220ms ease-out both;
}

.night-grimoire-header,
.night-grimoire-seat-nav,
.night-grimoire-seat-nav > div {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 6px;
}

.night-grimoire-header h2 {
  margin: 0;
  font-size: clamp(22px, 3vw, 30px);
  letter-spacing: -0.035em;
}

.night-grimoire-actions {
  display: flex;
  align-items: center;
  gap: 8px;
}

.night-grimoire-apply {
  padding: 8px 12px;
  border: 0;
  border-radius: 12px;
  background: rgba(var(--color-accent-rgb), 0.15);
  color: var(--color-text);
  font: inherit;
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
  transition: background 140ms ease;

  &:hover {
    background: rgba(var(--color-accent-rgb), 0.26);
  }
}

.night-grimoire-close,
.night-grimoire-seat-nav button {
  display: grid;
  place-items: center;
  width: 34px;
  height: 34px;
  border: 0;
  border-radius: 50%;
  color: var(--color-text);
  background: rgba(var(--color-text-rgb), 0.07);
  cursor: pointer;
  font-size: 19px;
  transition: background 140ms ease;

  &:hover {
    background: rgba(var(--color-accent-rgb), 0.17);
  }
}

.night-grimoire-layout {
  display: grid;
  grid-template-columns: minmax(0, 1fr) clamp(220px, 25vw, 280px);
  gap: 16px;
  align-items: stretch;
}

.night-grimoire-board-scroll {
  min-width: 0;
  max-height: 72dvh;
  overflow: auto;
  border-radius: 18px;
  scrollbar-width: thin;
  background: var(--color-surface-2);
}

.night-grimoire-board {
  container-type: inline-size;
  position: relative;
  width: max(var(--min-board-size), min(100%, 70dvh));
  aspect-ratio: 1;
  margin-inline: auto;
  background: radial-gradient(circle, rgba(var(--color-accent-rgb), 0.11), transparent 68%);
}

.night-grimoire-seal {
  position: absolute;
  inset: calc(50% - 34px);
  pointer-events: none;
  background: rgb(var(--color-accent-rgb));
  opacity: 0.32;
  mask: url('@/assets/image/logo.svg') center / contain no-repeat;
}

.night-grimoire-details {
  min-height: 0;
  display: flex;
  flex-direction: column;
  padding: 4px 4px 0;
}

.night-grimoire-seat-nav {
  flex: none;
  padding-bottom: 10px;
  border-bottom: 1px solid var(--color-border);
}

.night-grimoire-seat-info {
  flex: 1 1 0;
  min-height: 0;
  padding: 16px 3px 4px;
  overflow: auto;
  overflow-wrap: anywhere;
  scrollbar-width: thin;
  animation: night-grimoire-fade-in 160ms ease;

  img {
    display: block;
    width: clamp(54px, 10vh, 94px);
    aspect-ratio: 1;
    object-fit: contain;
    margin-bottom: 8px;
  }

  small, .night-grimoire-no-reminders {
    color: var(--color-text-muted);
  }

  h3 {
    margin: 4px 0 8px;
    font-size: clamp(20px, 2.4vw, 28px);
    line-height: 1.12;
  }

  p, ul {
    margin: 0;
    font-size: 15px;
    line-height: 1.5;
  }

  h4 {
    margin: 20px 0 6px;
    font-size: 14px;
  }

  ul {
    padding: 0;
    list-style: none;
  }

  li {
    display: flex;
    align-items: center;
    gap: 8px;
    padding-block: 3px;
  }

  li span {
    flex: none;
    width: 24px;
    height: 24px;
    background: center / contain no-repeat;
  }
}

.night-grimoire-empty {
  padding: 24px;
  margin: 0;
  border-radius: 16px;
  color: var(--color-text-muted);
  text-align: center;
  background: var(--color-surface-2);
}

:deep(.token.night-grimoire-role-token) {
  --token-size: var(--role-token-size);
  position: absolute;
  z-index: 3;
  translate: -50% -50%;
}

.night-grimoire-seat {
  --reminder-step: 16px;
  display: contents;
}

.night-grimoire-seat:is(:hover, :has(:focus-visible)) {
  --reminder-step: var(--expanded-reminder-step);

  .night-grimoire-reminder-hit-area {
    pointer-events: auto;
  }

  .night-grimoire-reminder {
    z-index: 5;
  }
}

.night-grimoire-reminder-hit-area {
  position: absolute;
  z-index: 2;
  height: var(--reminder-size);
  translate: 0 -50%;
  transform-origin: left center;
  pointer-events: none;
}

.night-grimoire-reminder {
  position: absolute;
  z-index: 1;
  transform: translate(-50%, -50%);
  box-sizing: border-box;
  width: var(--reminder-size);
  height: var(--reminder-size);
  padding: 0;
  border: 1px solid rgba(var(--color-border-rgb), 0.8);
  border-radius: 50%;
  background: var(--image-reminder-token) center / cover;
  box-shadow: 0 3px 12px rgba(0, 0, 0, 0.28);
  cursor: pointer;
  transition: left 180ms ease, top 180ms ease;
}

.night-grimoire-reminder-icon {
  position: absolute;
  top: 42%;
  left: 50%;
  width: 86%;
  height: 86%;
  transform: translate(-50%, -50%);
  background-position: center;
  background-repeat: no-repeat;
  background-size: contain;
}

.night-grimoire-reminder-label {
  position: absolute;
  left: 0;
  bottom: -46%;
  width: 100%;
  height: 100%;
  overflow: visible;
  fill: var(--color-text);
  font-size: clamp(10px, calc(var(--reminder-size) * 0.32), 18px);
  font-weight: 600;
  letter-spacing: 0;
  text-anchor: middle;
}

.night-grimoire-reminder-label text.is-long {
  font-size: clamp(9px, calc(var(--reminder-size) * 0.27), 15px);
}

.night-grimoire-reminder-label text.is-very-long {
  font-size: clamp(8px, calc(var(--reminder-size) * 0.23), 13px);
}

@keyframes night-grimoire-fade-in {
  from { opacity: 0; }
  to { opacity: 1; }
}

@keyframes night-grimoire-rise-in {
  from { opacity: 0; transform: translateY(8px) scale(0.985); }
  to { opacity: 1; transform: translateY(0) scale(1); }
}

@media (max-width: 660px) and (orientation: portrait) {
  .night-grimoire-layout {
    grid-template-columns: 1fr;
    gap: 10px;
  }

  .night-grimoire-board-scroll {
    max-height: 46dvh;
  }

  .night-grimoire-board {
    width: max(var(--min-board-size), min(100%, 44dvh));
  }

  .night-grimoire-details {
    height: min(27dvh, 220px);
  }

  .night-grimoire-seat-info img {
    float: right;
    width: 54px;
    margin: 0 0 4px 10px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .night-grimoire-backdrop,
  .night-grimoire-modal,
  .night-grimoire-seat-info {
    animation: none;
  }

  .night-grimoire-reminder {
    transition: none;
  }
}
</style>
