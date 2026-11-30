<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import Token from '@/components/Token.vue'
import { getTableGeometry } from '@/lib/tableGeometry'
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
})

const emit = defineEmits(['close'])
const stageElement = ref(null)
const stageSize = ref(720)
let stageResizeObserver = null

const roleById = computed(() => {
  const roleMap = new Map(
    (Array.isArray(props.roles) ? props.roles : []).map((role) => [String(role?.id ?? '').trim(), role]),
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
    const roleId = String(seat?.role_id ?? '').trim()
    const role = roleById.value.get(roleId) ?? null
    const reminders = (Array.isArray(seat?.reminder_tokens) ? seat.reminder_tokens : [])
      .filter((token) => token && typeof token === 'object' && String(token.label ?? '').trim())
    return { seatId, roleId, role, reminders }
  })
  .filter((seat) => seat.seatId > 0 && (seat.role || seat.reminders.length > 0))
  .sort((left, right) => left.seatId - right.seatId))

const roleTokenSize = computed(() => {
  const count = Math.max(1, seats.value.length)
  return Math.round(getTableGeometry(stageSize.value, stageSize.value, count).tokenSize * 1.18)
})
function updateStageSize() {
  const element = stageElement.value
  if (element instanceof HTMLElement) {
    stageSize.value = Math.max(1, Math.min(element.clientWidth, element.clientHeight))
  }
}

function seatAngle(index) {
  return (-90 + (360 * index) / Math.max(1, seats.value.length)) * (Math.PI / 180)
}

function seatPositionStyle(index) {
  const angle = seatAngle(index)
  const radius = seatRoleRingRadiusPercent()
  return {
    left: `${50 + Math.cos(angle) * radius}%`,
    top: `${50 + Math.sin(angle) * radius}%`,
    '--token-size': `${roleTokenSize.value}px`,
  }
}

function reminderLayout(seatIndex) {
  const reminderCount = Math.max(1, seats.value[seatIndex]?.reminders.length ?? 0)
  const roleRadius = (stageSize.value * seatRoleRingRadiusPercent()) / 100
  const roleGap = 8
  const centerGap = 4
  const tokenGap = 6
  const maximumSize = (
    roleRadius - roleTokenSize.value / 2 - roleGap - centerGap - tokenGap * (reminderCount - 1)
  ) / reminderCount
  const size = Math.max(8, Math.min(
    roleTokenSize.value * 0.48,
    stageSize.value * 0.08,
    maximumSize,
  ))
  const firstRadius = roleRadius - roleTokenSize.value / 2 - roleGap - size / 2
  const lastRadius = size / 2 + centerGap
  const stride = reminderCount > 1
    ? Math.max(size + tokenGap, (firstRadius - lastRadius) / (reminderCount - 1))
    : 0

  return { size, firstRadius, stride }
}

function reminderPositionStyle(seatIndex, reminderIndex) {
  const angle = seatAngle(seatIndex)
  const { size, firstRadius, stride } = reminderLayout(seatIndex)
  const reminderRadius = Math.max(size / 2 + 2, firstRadius - reminderIndex * stride)
  return {
    left: `${50 + Math.cos(angle) * (reminderRadius / stageSize.value) * 100}%`,
    top: `${50 + Math.sin(angle) * (reminderRadius / stageSize.value) * 100}%`,
    '--reminder-size': `${size}px`,
  }
}

function seatRoleRingRadiusPercent() {
  return Math.min(40, 47 - (roleTokenSize.value / stageSize.value) * 50)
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
  updateStageSize()
  if (typeof ResizeObserver !== 'undefined' && stageElement.value) {
    stageResizeObserver = new ResizeObserver(updateStageSize)
    stageResizeObserver.observe(stageElement.value)
  }
  window.addEventListener('keydown', handleKeydown)
})

onBeforeUnmount(() => {
  stageResizeObserver?.disconnect()
  window.removeEventListener('keydown', handleKeydown)
})
</script>

<template>
  <Teleport to="body">
    <div class="night-grimoire-backdrop" @click.self="emit('close')">
      <section class="night-grimoire-modal" role="dialog" aria-modal="true" aria-label="Гримуар">
        <header class="night-grimoire-header">
          <div>
            <p>Ночная информация</p>
            <h2>Гримуар</h2>
          </div>
          <button type="button" class="night-grimoire-close" aria-label="Закрыть гримуар" @click="emit('close')">
            <i class="ri-close-line" aria-hidden="true"></i>
          </button>
        </header>

        <div class="night-grimoire-stage-wrap">
          <div ref="stageElement" class="night-grimoire-stage" :class="{ 'is-empty': seats.length === 0 }">
            <p v-if="seats.length === 0" class="night-grimoire-empty">В отправленном гримуаре нет ролей и жетонов.</p>
            <template v-for="(seat, seatIndex) in seats" :key="`grimoire-seat-${seat.seatId}`">
              <Token
                v-if="seat.role"
                class="night-grimoire-role-token"
                :style="seatPositionStyle(seatIndex)"
                :aria-label="`Роль: ${seat.role.name}`"
                :team="seat.role.team || 'townsfolk'"
                :image-src="seat.role.image || ''"
                :arc-label="seat.role.name || ''"
                :tooltip="seat.role.ability || ''"
              />

              <div
                v-for="(token, reminderIndex) in seat.reminders"
                :key="`${seat.seatId}:${token.id || token.label}:${reminderIndex}`"
                class="night-grimoire-reminder"
                :style="reminderPositionStyle(seatIndex, reminderIndex)"
                :title="token.label"
                :aria-label="`Жетон напоминания: ${token.label}`"
              >
                <span class="night-grimoire-reminder-icon" :style="reminderIconStyle(token)" aria-hidden="true"></span>
                <svg class="night-grimoire-reminder-label" viewBox="0 0 100 116" aria-hidden="true">
                  <path :id="reminderLabelPathId(seat.seatId, reminderIndex)" d="M -4 0 A 1 1 0 0 0 102 0" fill="none" />
                  <text :class="{ 'is-long': token.label.length > 12, 'is-very-long': token.label.length > 16 }">
                    <textPath :href="`#${reminderLabelPathId(seat.seatId, reminderIndex)}`" startOffset="50%">{{ token.label }}</textPath>
                  </text>
                </svg>
              </div>
            </template>
          </div>
        </div>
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
  width: min(960px, 100%);
  max-height: min(94vh, 980px);
  display: flex;
  flex-direction: column;
  gap: 10px;
  padding: clamp(14px, 2.4vw, 24px);
  overflow: hidden;
  border: 1px solid var(--color-border);
  border-radius: 24px;
  color: var(--color-text);
  background: var(--color-surface);
  box-shadow: 0 22px 70px rgba(0, 0, 0, 0.38);
  animation: night-grimoire-rise-in 220ms cubic-bezier(0.2, 0.8, 0.2, 1) both;
}

.night-grimoire-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
}

.night-grimoire-header p,
.night-grimoire-header h2 {
  margin: 0;
}

.night-grimoire-header p {
  color: var(--color-text-muted);
  font-size: 13px;
}

.night-grimoire-header h2 {
  margin-top: 3px;
  font-size: clamp(21px, 3vw, 28px);
}

.night-grimoire-close {
  width: 40px;
  height: 40px;
  flex: 0 0 auto;
  border: 1px solid var(--color-border);
  border-radius: 50%;
  color: var(--color-text);
  background: var(--color-surface-2);
  cursor: pointer;
  transition: transform 160ms ease, background 160ms ease;
}

.night-grimoire-close:hover {
  transform: scale(1.05);
  background: var(--ui-inset);
}

.night-grimoire-stage {
  position: relative;
  width: min(72vw, 68vh, 760px, calc(94vh - 150px));
  max-width: 100%;
  aspect-ratio: 1;
  flex: 0 0 auto;
  justify-self: center;
  align-self: center;
  margin: auto;
  border-radius: 50%;
  background: radial-gradient(circle, rgba(var(--color-surface-2-rgb), 0.24) 0 22%, transparent 66%);
}

.night-grimoire-stage-wrap {
  display: grid;
  flex: 1 1 auto;
  min-height: 0;
  width: 100%;
  place-items: center;
  overflow: hidden;
}

.night-grimoire-stage.is-empty {
  display: grid;
  place-items: center;
}

.night-grimoire-empty {
  max-width: 240px;
  color: var(--color-text-muted);
  text-align: center;
}

.night-grimoire-role-token,
.night-grimoire-reminder {
  position: absolute;
  transform: translate(-50%, -50%);
}

:deep(.token.night-grimoire-role-token) {
  position: absolute;
  transform: translate(-50%, -50%);
  width: var(--token-size);
  height: var(--token-size);
}

:deep(.token.night-grimoire-role-token:hover) {
  transform: translate(-50%, -50%) !important;
}

.night-grimoire-reminder {
  width: var(--reminder-size);
  height: var(--reminder-size);
  border: 1px solid rgba(var(--color-border-rgb), 0.8);
  border-radius: 50%;
  background-image: var(--image-reminder-token);
  background-position: center;
  background-size: cover;
  box-shadow: 0 3px 12px rgba(0, 0, 0, 0.28);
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

@media (max-width: 560px) {
  .night-grimoire-backdrop { padding: 8px; }
  .night-grimoire-modal { border-radius: 18px; }
  .night-grimoire-stage { width: min(84vw, 62vh, calc(94vh - 150px)); }
}
</style>
