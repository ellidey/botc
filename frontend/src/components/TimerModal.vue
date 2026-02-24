<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

const props = defineProps({
  timer: {
    type: Object,
    default: () => ({}),
  },
  submitting: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['close', 'start', 'clear'])

function initialTimerFormFromProps() {
  const durationSeconds = Number(props.timer?.durationSeconds)
  const pauseOnNominations = Boolean(props.timer?.pauseOnNominations)

  if (Number.isInteger(durationSeconds) && durationSeconds > 0) {
    if (durationSeconds % 60 === 0) {
      return {
        unit: 'minutes',
        value: Math.max(1, Math.floor(durationSeconds / 60)),
        pauseOnNominations,
      }
    }

    return {
      unit: 'seconds',
      value: durationSeconds,
      pauseOnNominations,
    }
  }

  return {
    unit: 'minutes',
    value: 1,
    pauseOnNominations,
  }
}

const initialForm = initialTimerFormFromProps()
const timerUnit = ref(initialForm.unit)
const timerValue = ref(initialForm.value)
const pauseOnNominations = ref(initialForm.pauseOnNominations)

const timerStatus = computed(() => String(props.timer?.status ?? '').trim().toLowerCase())
const timerRemainingSeconds = computed(() => {
  const value = Number(props.timer?.remainingSeconds)
  if (!Number.isFinite(value) || value < 0) {
    return 0
  }

  return Math.floor(value)
})
const hasActiveTimer = computed(
  () =>
    Boolean(props.timer?.isActive)
    && (timerStatus.value === 'paused' || timerRemainingSeconds.value > 0),
)
const canSubmit = computed(() => {
  const value = Number(timerValue.value)
  return Number.isInteger(value) && value > 0 && !props.submitting
})
const currentStatusLabel = computed(() => {
  const status = timerStatus.value
  if (!hasActiveTimer.value) return 'Не запущен'
  if (status === 'paused') return 'На паузе'
  if (status === 'running') return 'Запущен'
  return 'Не запущен'
})
const currentRemainingText = computed(() => String(props.timer?.formatted ?? '00:00'))

function closeModal() {
  if (props.submitting) {
    return
  }

  emit('close')
}

function handleEscape(event) {
  if (event.key === 'Escape') {
    closeModal()
  }
}

function submitTimer() {
  if (!canSubmit.value) {
    return
  }

  emit('start', {
    unit: timerUnit.value === 'seconds' ? 'seconds' : 'minutes',
    value: Number(timerValue.value),
    pauseOnNominations: pauseOnNominations.value,
  })
}

function clearTimer() {
  if (props.submitting || !hasActiveTimer.value) {
    return
  }

  emit('clear')
}

onMounted(() => {
  window.addEventListener('keydown', handleEscape)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleEscape)
})
</script>

<template>
  <div class="timer-modal-backdrop" @click.self="closeModal">
    <section class="timer-modal" role="dialog" aria-modal="true" aria-label="Таймер">
      <header class="timer-modal-header">
        <div>
          <h3>Таймер</h3>
          <p>Управление общим таймером стола.</p>
        </div>

        <button type="button" class="timer-modal-close" aria-label="Закрыть" @click="closeModal">
          <i class="ri-close-line" aria-hidden="true"></i>
        </button>
      </header>

      <div class="timer-modal-body">
        <div class="timer-modal-current" :class="{ 'is-active': hasActiveTimer }">
          <div class="timer-modal-current-left">
            <span class="timer-modal-current-label">Текущее состояние</span>
            <strong>{{ currentStatusLabel }}</strong>
            <small v-if="hasActiveTimer">{{ currentRemainingText }}</small>
          </div>
          <i class="ri-timer-2-line" aria-hidden="true"></i>
        </div>

        <div class="timer-form-grid">
          <div class="timer-unit-switch" role="group" aria-label="Единица измерения">
            <button
              type="button"
              class="timer-unit-button"
              :class="{ 'is-active': timerUnit === 'minutes' }"
              :disabled="submitting"
              @click="timerUnit = 'minutes'"
            >
              Минуты
            </button>
            <button
              type="button"
              class="timer-unit-button"
              :class="{ 'is-active': timerUnit === 'seconds' }"
              :disabled="submitting"
              @click="timerUnit = 'seconds'"
            >
              Секунды
            </button>
          </div>

          <label class="timer-input-field">
            <span>{{ timerUnit === 'minutes' ? 'Количество минут' : 'Количество секунд' }}</span>
            <input
              v-model.number="timerValue"
              type="number"
              min="1"
              max="1440"
              inputmode="numeric"
              :disabled="submitting"
            />
          </label>

          <label class="timer-checkbox-field">
            <input v-model="pauseOnNominations" type="checkbox" :disabled="submitting" />
            <span>Ставить на паузу при номинациях</span>
          </label>
        </div>

        <div class="timer-modal-actions">
          <button type="button" class="timer-action-button is-primary" :disabled="!canSubmit" @click="submitTimer">
            <i class="ri-play-circle-line" aria-hidden="true"></i>
            <span>{{ submitting ? 'Сохраняем...' : 'Запустить' }}</span>
          </button>

          <button
            v-if="hasActiveTimer"
            type="button"
            class="timer-action-button is-danger"
            :disabled="submitting"
            @click="clearTimer"
          >
            <i class="ri-stop-circle-line" aria-hidden="true"></i>
            <span>Закончить</span>
          </button>
        </div>
      </div>
    </section>
  </div>
</template>

<style scoped lang="scss" src="@/assets/scss/components/timer-modal.scss"></style>
