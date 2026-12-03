<script setup>
import { computed, onMounted, onBeforeUnmount, ref } from 'vue'
import { useSettingsStore } from '@/stores/settings'
import ChoiceMenu from '@/components/ChoiceMenu.vue'

const settings = useSettingsStore()
const inputs = ref([])
const needsPermission = ref(false)
const requesting = ref(false)
const error = ref('')
const devices = navigator.mediaDevices
const options = computed(() => [
  { value: '', label: 'Системный микрофон' },
  ...inputs.value.map((input, index) => ({ value: input.deviceId, label: input.label || `Микрофон ${index + 1}` })),
])

async function refresh() {
  try {
    const list = (await devices.enumerateDevices()).filter(device => device.kind === 'audioinput')
    inputs.value = list.filter(device => device.deviceId && device.deviceId !== 'default')
    needsPermission.value = !list.some(device => device.label)
  } catch {
    error.value = 'Список микрофонов недоступен. Проверьте разрешения браузера.'
  }
}

async function requestAccess() {
  requesting.value = true
  try {
    const stream = await devices.getUserMedia({ audio: true })
    stream.getTracks().forEach(track => track.stop())
    error.value = ''
    await refresh()
  } catch {
    error.value = 'Разрешите доступ к микрофону в браузере для выбора устройства.'
  } finally {
    requesting.value = false
  }
}
onMounted(() => {
  void refresh()
  devices?.addEventListener('devicechange', refresh)
})
onBeforeUnmount(() => devices?.removeEventListener('devicechange', refresh))
</script>

<template>
  <fieldset class="mic-settings">
    <legend>Микрофон</legend>
    <label class="mic-slider mic-volume-control">
      <span>Громкость голосового чата</span><output>{{ settings.voiceVolumePercent }} %</output>
      <input v-model.number="settings.voiceVolumePercent" type="range" min="0" max="100" />
    </label>
    <ChoiceMenu label="Устройство ввода" icon="ri-mic-line" :options="options"
      :value="settings.microphone.deviceId" @choose="settings.microphone.deviceId = $event" />
    <button v-if="needsPermission" type="button" class="mic-access" :disabled="requesting" @click="requestAccess">
      Разрешить выбор устройства
    </button>
    <small v-if="error" role="status">{{ error }}</small>
    <div class="mic-two-column">
      <label class="mic-slider mic-volume-control">
        <span>Усиление</span><output>{{ settings.microphone.gain }} %</output>
        <input v-model.number="settings.microphone.gain" type="range" min="0" max="100" step="5" />
      </label>
      <label class="mic-slider mic-volume-control">
        <span>Порог срабатывания</span>
        <output>{{ settings.microphone.threshold === -80 ? 'Выкл.' : settings.microphone.threshold + ' дБ' }}</output>
        <input v-model.number="settings.microphone.threshold" type="range" min="-80" max="-10" />
      </label>
    </div>
    <div class="mic-two-column">
      <label class="mic-switch-row mic-compact-switch">
        <span>Эхоподавление</span>
        <input v-model="settings.microphone.echoCancellation" class="settings-switch" type="checkbox" role="switch" />
      </label>
      <label class="mic-switch-row mic-compact-switch">
        <span>Шумоподавление</span>
        <input v-model="settings.microphone.noiseSuppression" class="settings-switch" type="checkbox" role="switch" />
      </label>
    </div>
    <label class="mic-switch-row mic-compact-switch mic-auto-gain">
      <span>Автоматическая регулировка усиления</span>
      <input v-model="settings.microphone.autoGain" class="settings-switch" type="checkbox" role="switch" />
    </label>
  </fieldset>
</template>

<style scoped>
.mic-settings {
  display: grid;
  gap: 16px;
  min-width: 0;
  margin: 0 0 6px;
  padding: 14px;
  border: 1px solid var(--color-border);
  border-radius: 12px;
  color: var(--color-text);
  font-size: 16px;
  accent-color: var(--color-accent);
}

legend {
  padding: 0 5px;
  font-size: 18px;
  font-weight: 600;
}

.mic-slider {
  display: grid;
  grid-template-columns: 1fr auto;
  align-items: center;
  gap: 4px;
}

.mic-volume-control {
  gap: 8px;
  padding: 14px 16px;
  border: 1px solid rgba(var(--color-accent-rgb), .3);
  border-radius: 12px;
  background: rgba(var(--color-accent-rgb), .09);
  font-size: 17px;
  font-weight: 600;
}

.mic-two-column {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
}

.mic-volume-control input {
  height: 24px;
  cursor: pointer;
}

.mic-slider input {
  grid-column: 1 / -1;
  width: 100%;
  margin: 0;
}

.mic-switch-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  min-height: 34px;
  font-size: 16px;
}

.mic-compact-switch {
  min-height: 48px;
  padding: 8px 10px;
  border: 1px solid var(--color-border);
  border-radius: 10px;
  background: rgba(var(--color-surface-rgb), .58);
  font-size: 14px;
}

.mic-auto-gain {
  justify-content: flex-start;
}

.mic-auto-gain input {
  margin-left: auto;
}

@media (max-width: 520px) {
  .mic-two-column {
    grid-template-columns: 1fr;
  }
}

.settings-switch {
  position: relative;
  appearance: none;
  flex: 0 0 48px;
  width: 48px;
  height: 28px;
  margin: 0;
  border: 0;
  border-radius: 999px;
  background: rgba(var(--color-text-rgb), .22);
  cursor: pointer;
  transition: background .18s ease;
}

.settings-switch::after {
  position: absolute;
  top: 3px;
  left: 3px;
  width: 22px;
  height: 22px;
  border-radius: 50%;
  background: white;
  box-shadow: 0 1px 3px rgb(0 0 0 / .2);
  content: '';
  transition: transform .18s ease;
}

.settings-switch:checked { background: rgb(var(--color-accent-rgb)); }
.settings-switch:checked::after { transform: translateX(20px); }
.settings-switch:focus-visible { outline: 2px solid rgb(var(--color-accent-rgb)); outline-offset: 3px; }

output, small {
  color: var(--color-text-muted);
  font-variant-numeric: tabular-nums;
}

.mic-access {
  justify-self: start;
  border: 0;
  border-radius: 8px;
  padding: 6px 10px;
  color: var(--color-text);
  background: rgba(var(--color-accent-rgb), .14);
  cursor: pointer;
}
</style>
