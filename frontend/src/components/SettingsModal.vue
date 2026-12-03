<script setup>
import MicrophoneSettings from '@/components/MicrophoneSettings.vue'
import AnimatedContent from '@/components/AnimatedContent.vue'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { storeToRefs } from 'pinia'
import { soundVolumePercentToGain } from '@/lib/sound'
import apiClient from '@/lib/api'
import defaultAvatarImage from '@/assets/image/avatar.png'
import lightDefaultAvatarImage from '@/assets/image/avatar-white.png'
import { useAuthStore } from '@/stores/auth'
import { useThemeStore } from '@/stores/theme'
import { HOTKEY_ACTION_IDS, useSettingsStore } from '@/stores/settings'

const emit = defineEmits(['close'])
const themeStore = useThemeStore()
const settingsStore = useSettingsStore()
const { themes, activeThemeId } = storeToRefs(themeStore)
const {
  chatNotificationVolumePercent,
  timerGongVolumePercent,
  nominationSweepVolumePercent,
  nominationSweepTransitionMs,
  nominationSweepHoldMs,
  chatTimestamps,
  chatSound,
  chatCompact,
  hotkeys,
} = storeToRefs(settingsStore)

const activeTab = ref('general')
const authStore = useAuthStore()
const bans = ref([])
const bansLoading = ref(false)
const bansError = ref('')
const unbanningUserId = ref(null)
const defaultBanAvatar = computed(() => themeStore.activeTheme.mode === 'light' ? lightDefaultAvatarImage : defaultAvatarImage)

async function loadBans() {
  bansLoading.value = true
  bansError.value = ''
  try {
    const { data } = await apiClient.get('/me/table-bans')
    bans.value = data.data
  } catch {
    bansError.value = 'Не удалось загрузить банлист.'
  } finally {
    bansLoading.value = false
  }
}

async function unbanUser(userId) {
  unbanningUserId.value = userId
  bansError.value = ''
  try {
    await apiClient.delete(`/me/table-bans/${userId}`)
    bans.value = bans.value.filter(user => user.id !== userId)
  } catch {
    bansError.value = 'Не удалось снять бан.'
  } finally {
    unbanningUserId.value = null
  }
}

watch(activeTab, (tab) => {
  if (tab === 'bans' && !bansLoading.value) void loadBans()
})
const capturingHotkeyActionId = ref('')

const hotkeyActions = [
  {
    id: HOTKEY_ACTION_IDS.participants,
    label: 'Открыть список участников',
    note: 'Работает у всех игроков',
    storytellerOnly: false,
  },
  {
    id: HOTKEY_ACTION_IDS.settings,
    label: 'Открыть настройки',
    note: 'Работает у всех игроков',
    storytellerOnly: false,
  },
  {
    id: HOTKEY_ACTION_IDS.roles,
    label: 'Открыть список ролей',
    note: 'Работает у всех игроков',
    storytellerOnly: false,
  },
  {
    id: HOTKEY_ACTION_IDS.raiseHand,
    label: 'Поднять / опустить руку',
    note: 'Если вы сидите за столом',
    storytellerOnly: false,
  },
  {
    id: HOTKEY_ACTION_IDS.chairs,
    label: 'Открыть управление местами',
    note: 'Только ведущий',
    storytellerOnly: true,
  },
  {
    id: HOTKEY_ACTION_IDS.timer,
    label: 'Открыть управление таймером',
    note: 'Только ведущий',
    storytellerOnly: true,
  },
  {
    id: HOTKEY_ACTION_IDS.script,
    label: 'Открыть выбор набора',
    note: 'Только ведущий',
    storytellerOnly: true,
  },
  {
    id: HOTKEY_ACTION_IDS.legends,
    label: 'Открыть легенды',
    note: 'Только ведущий',
    storytellerOnly: true,
  },
  {
    id: HOTKEY_ACTION_IDS.dealRoles,
    label: 'Открыть раздачу ролей',
    note: 'Только ведущий',
    storytellerOnly: true,
  },
  {
    id: HOTKEY_ACTION_IDS.timeOfDay,
    label: 'Открыть время суток',
    note: 'Только ведущий',
    storytellerOnly: true,
  },
]

const chatNotificationVolumePercentModel = computed({
  get: () => Number(chatNotificationVolumePercent.value ?? 50),
  set: (value) => settingsStore.setChatNotificationVolumePercent(value),
})

const timerGongVolumePercentModel = computed({
  get: () => Number(timerGongVolumePercent.value ?? 50),
  set: (value) => settingsStore.setTimerGongVolumePercent(value),
})

const nominationSweepVolumePercentModel = computed({
  get: () => Number(nominationSweepVolumePercent.value ?? 50),
  set: (value) => settingsStore.setNominationSweepVolumePercent(value),
})

const nominationSweepTransitionMsModel = computed({
  get: () => Number(nominationSweepTransitionMs.value ?? 500),
  set: (value) => settingsStore.setNominationSweepTransitionMs(value),
})

const nominationSweepHoldMsModel = computed({
  get: () => Number(nominationSweepHoldMs.value ?? 100),
  set: (value) => settingsStore.setNominationSweepHoldMs(value),
})

function volumeHintByPercent(value) {
  const percent = Number(value ?? 50)
  const gain = Number(soundVolumePercentToGain(percent) ?? 1)

  if (percent > 50) {
    return `Усиление текущего звука: x${gain.toFixed(2)}`
  }

  if (percent === 50) {
    return '50% — базовая громкость звуков'
  }

  return `${Math.round(gain * 100)}% от базовой громкости`
}

const chatNotificationVolumeHint = computed(() => volumeHintByPercent(chatNotificationVolumePercentModel.value))
const timerGongVolumeHint = computed(() => volumeHintByPercent(timerGongVolumePercentModel.value))
const nominationSweepVolumeHint = computed(() => volumeHintByPercent(nominationSweepVolumePercentModel.value))
const nominationSweepTimingTotalMs = computed(
  () => Math.max(0, Number(nominationSweepTransitionMsModel.value ?? 0)) + Math.max(0, Number(nominationSweepHoldMsModel.value ?? 0)),
)

const hasCustomHotkeys = computed(() => {
  const currentHotkeys = hotkeys.value ?? {}

  return hotkeyActions.some((action) => {
    const currentCode = String(currentHotkeys[action.id] ?? '').trim()
    const defaultCode = getDefaultHotkeyByActionId(action.id)
    return currentCode !== defaultCode
  })
})

function getDefaultHotkeyByActionId(actionId) {
  switch (actionId) {
    case HOTKEY_ACTION_IDS.participants:
      return 'KeyU'
    case HOTKEY_ACTION_IDS.settings:
      return 'KeyQ'
    case HOTKEY_ACTION_IDS.roles:
      return 'KeyC'
    case HOTKEY_ACTION_IDS.raiseHand:
      return 'Space'
    case HOTKEY_ACTION_IDS.chairs:
      return 'Digit1'
    case HOTKEY_ACTION_IDS.timer:
      return 'KeyZ'
    case HOTKEY_ACTION_IDS.script:
      return 'Digit0'
    case HOTKEY_ACTION_IDS.legends:
      return 'Digit4'
    case HOTKEY_ACTION_IDS.dealRoles:
      return 'Digit3'
    case HOTKEY_ACTION_IDS.timeOfDay:
      return 'KeyN'
    default:
      return ''
  }
}

function normalizeHotkeyLabel(code) {
  const raw = String(code ?? '').trim()
  if (!raw) return 'Не назначено'

  const keyMatch = raw.match(/^Key([A-Z])$/)
  if (keyMatch) return keyMatch[1]

  const digitMatch = raw.match(/^Digit([0-9])$/)
  if (digitMatch) return digitMatch[1]

  const specialLabels = {
    Space: 'Пробел',
    Minus: '-',
    Equal: '=',
    BracketLeft: '[',
    BracketRight: ']',
    Backslash: '\\',
    Semicolon: ';',
    Quote: "'",
    Comma: ',',
    Period: '.',
    Slash: '/',
    Backquote: '`',
  }

  return specialLabels[raw] ?? raw
}

function closeModal() {
  if (capturingHotkeyActionId.value) {
    capturingHotkeyActionId.value = ''
  }

  emit('close')
}

function selectTheme(themeId) {
  themeStore.setTheme(themeId)
}

function beginHotkeyCapture(actionId) {
  capturingHotkeyActionId.value = String(actionId ?? '')
}

function clearHotkey(actionId) {
  settingsStore.setHotkey(actionId, '')
  if (capturingHotkeyActionId.value === actionId) {
    capturingHotkeyActionId.value = ''
  }
}

function resetHotkeysToDefaults() {
  settingsStore.resetHotkeys()
  capturingHotkeyActionId.value = ''
}

function isModifierKey(event) {
  const key = String(event?.key ?? '')
  return ['Shift', 'Control', 'Alt', 'Meta'].includes(key)
}

function handleWindowKeydown(event) {
  if (capturingHotkeyActionId.value) {
    if (isModifierKey(event)) {
      return
    }

    if (event.key === 'Escape') {
      event.preventDefault()
      capturingHotkeyActionId.value = ''
      return
    }

    if (event.key === 'Backspace' || event.key === 'Delete') {
      event.preventDefault()
      settingsStore.setHotkey(capturingHotkeyActionId.value, '')
      capturingHotkeyActionId.value = ''
      return
    }

    const code = String(event.code ?? '').trim()
    if (!code) {
      return
    }

    if (event.ctrlKey || event.altKey || event.metaKey) {
      return
    }

    event.preventDefault()
    event.stopPropagation()

    settingsStore.setHotkey(capturingHotkeyActionId.value, code)
    capturingHotkeyActionId.value = ''
    return
  }

  if (event.key === 'Escape') {
    closeModal()
  }
}

onMounted(() => {
  window.addEventListener('keydown', handleWindowKeydown)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleWindowKeydown)
})
</script>

<template>
  <div class="settings-modal-backdrop" @click.self="closeModal">
    <section class="settings-modal" role="dialog" aria-modal="true" aria-label="Настройки">
      <header class="settings-modal-header">
        <h3>Настройки</h3>
        <div class="settings-tabs ui-tabs" role="tablist" aria-label="Вкладки настроек">
          <button
            class="settings-tab ui-tab"
            type="button"
            role="tab"
            :class="{ 'is-active': activeTab === 'general' }"
            :aria-selected="activeTab === 'general'"
            @click="activeTab = 'general'"
          >
            Общие
          </button>
          <button
            class="settings-tab ui-tab"
            type="button"
            role="tab"
            :class="{ 'is-active': activeTab === 'chat' }"
            :aria-selected="activeTab === 'chat'"
            @click="activeTab = 'chat'"
          >
            Чат
          </button>
          <button
            class="settings-tab ui-tab"
            type="button"
            role="tab"
            :class="{ 'is-active': activeTab === 'hotkeys' }"
            :aria-selected="activeTab === 'hotkeys'"
            @click="activeTab = 'hotkeys'"
          >
            Горячие клавиши
          </button>
          <button
            v-if="authStore.isAuthenticated"
            class="settings-tab ui-tab"
            type="button"
            role="tab"
            :class="{ 'is-active': activeTab === 'bans' }"
            :aria-selected="activeTab === 'bans'"
            @click="activeTab = 'bans'"
          >
            Банлист
          </button>
        </div>

        <button type="button" class="settings-modal-close" aria-label="Закрыть настройки" @click="closeModal">
          <i class="ri-close-line" aria-hidden="true"></i>
        </button>
      </header>

      <div class="settings-modal-body">
        <AnimatedContent :content-key="activeTab">
          <section v-if="activeTab === 'general'" class="settings-pane">
            <div class="settings-theme-block">
              <p class="settings-theme-title">Тема интерфейса</p>
              <ul class="settings-theme-list" role="radiogroup" aria-label="Выбор темы интерфейса">
                <li v-for="theme in themes" :key="theme.id">
                  <button
                    class="settings-theme-option"
                    type="button"
                    role="radio"
                    :class="{ 'is-active': activeThemeId === theme.id }"
                    :aria-checked="activeThemeId === theme.id"
                    @click="selectTheme(theme.id)"
                  >
                    <span class="theme-palette" aria-hidden="true">
                      <span
                        v-for="(color, index) in theme.preview"
                        :key="`${theme.id}-${index}`"
                        class="theme-swatch"
                        :style="{ backgroundColor: color }"
                      ></span>
                    </span>

                    <span class="theme-meta">
                      <strong>{{ theme.name }}</strong>
                    </span>

                    <i v-if="activeThemeId === theme.id" class="ri-check-line" aria-hidden="true"></i>
                  </button>
                </li>
              </ul>
            </div>

            <div class="settings-sound-block">
              <div class="settings-sound-head">
                <p class="settings-theme-title">Громкость звуков</p>
                <strong class="settings-sound-percent">Отдельно по типам</strong>
              </div>

              <label class="settings-range-field">
                <span class="settings-range-label">Уведомление чата</span>
                <div class="settings-range-controls">
                  <input
                    v-model.number="chatNotificationVolumePercentModel"
                    class="settings-range-input"
                    type="range"
                    min="0"
                    max="100"
                    step="1"
                  />
                  <input
                    v-model.number="chatNotificationVolumePercentModel"
                    class="settings-range-number"
                    type="number"
                    min="0"
                    max="100"
                    step="1"
                  />
                </div>
                <small class="settings-range-hint">{{ chatNotificationVolumeHint }}</small>
              </label>

              <label class="settings-range-field">
                <span class="settings-range-label">Таймер (гонг)</span>
                <div class="settings-range-controls">
                  <input
                    v-model.number="timerGongVolumePercentModel"
                    class="settings-range-input"
                    type="range"
                    min="0"
                    max="100"
                    step="1"
                  />
                  <input
                    v-model.number="timerGongVolumePercentModel"
                    class="settings-range-number"
                    type="number"
                    min="0"
                    max="100"
                    step="1"
                  />
                </div>
                <small class="settings-range-hint">{{ timerGongVolumeHint }}</small>
              </label>

              <label class="settings-range-field">
                <span class="settings-range-label">Номинация (звук стрелки)</span>
                <div class="settings-range-controls">
                  <input
                    v-model.number="nominationSweepVolumePercentModel"
                    class="settings-range-input"
                    type="range"
                    min="0"
                    max="100"
                    step="1"
                  />
                  <input
                    v-model.number="nominationSweepVolumePercentModel"
                    class="settings-range-number"
                    type="number"
                    min="0"
                    max="100"
                    step="1"
                  />
                </div>
                <small class="settings-range-hint">{{ nominationSweepVolumeHint }}</small>
              </label>
            </div>

            <div class="settings-sound-block">
              <div class="settings-sound-head">
                <p class="settings-theme-title">Номинация: тайминги стрелки</p>
                <strong class="settings-sound-percent">{{ nominationSweepTimingTotalMs }} мс шаг</strong>
              </div>

              <label class="settings-range-field">
                <span class="settings-range-label">Анимация поворота стрелки (мс)</span>
                <div class="settings-range-controls">
                  <input
                    v-model.number="nominationSweepTransitionMsModel"
                    class="settings-range-input"
                    type="range"
                    min="50"
                    max="5000"
                    step="10"
                  />
                  <input
                    v-model.number="nominationSweepTransitionMsModel"
                    class="settings-range-number"
                    type="number"
                    min="50"
                    max="5000"
                    step="10"
                  />
                </div>
                <small class="settings-range-hint">Это время движения стрелки между местами. Работает при запуске номинации ведущим.</small>
              </label>

              <label class="settings-range-field">
                <span class="settings-range-label">Задержка стрелки на месте (мс)</span>
                <div class="settings-range-controls">
                  <input
                    v-model.number="nominationSweepHoldMsModel"
                    class="settings-range-input"
                    type="range"
                    min="0"
                    max="5000"
                    step="10"
                  />
                  <input
                    v-model.number="nominationSweepHoldMsModel"
                    class="settings-range-number"
                    type="number"
                    min="0"
                    max="5000"
                    step="10"
                  />
                </div>
                <small class="settings-range-hint">Отправляется на сервер как часть запуска номинации и синхронизируется всем игрокам.</small>
              </label>
            </div>
          </section>

          <section v-else-if="activeTab === 'chat'" class="settings-pane">
            <MicrophoneSettings />
            <div class="settings-chat-options">
              <label class="settings-check settings-chat-option">
                <span>Показывать время сообщений</span>
                <input v-model="chatTimestamps" class="settings-switch" type="checkbox" role="switch" />
              </label>

              <label class="settings-check settings-chat-option">
                <span>Звуковые уведомления чата</span>
                <input v-model="chatSound" class="settings-switch" type="checkbox" role="switch" />
              </label>

              <label class="settings-check settings-chat-option">
                <span>Компактный режим сообщений</span>
                <input v-model="chatCompact" class="settings-switch" type="checkbox" role="switch" />
              </label>
            </div>
          </section>

          <section v-else-if="activeTab === 'bans'" class="settings-pane settings-bans-pane">
            <p class="settings-bans-note">Эти пользователи не могут присоединяться к играм, где вы рассказчик.</p>
            <p v-if="bansError" class="settings-bans-error" role="alert">{{ bansError }}</p>
            <p v-if="bansLoading" class="settings-bans-note" role="status">Загружаем банлист…</p>
            <p v-else-if="!bans.length && !bansError" class="settings-bans-note">Банлист пуст.</p>
            <ul v-else class="settings-bans-list">
              <li v-for="user in bans" :key="user.id" class="settings-ban">
                <img :src="user.avatar || defaultBanAvatar" alt="" />
                <strong>{{ user.name }}</strong>
                <button
                  class="settings-hotkeys-reset"
                  type="button"
                  :disabled="unbanningUserId !== null"
                  @click="unbanUser(user.id)"
                >
                  {{ unbanningUserId === user.id ? 'Снимаем бан…' : 'Снять бан' }}
                </button>
              </li>
            </ul>
          </section>

          <section v-else class="settings-pane settings-hotkeys-pane">
            <div class="settings-hotkeys-toolbar">
              <p class="settings-theme-title">Настройка горячих клавиш для страницы игры</p>
              <button
                type="button"
                class="settings-hotkeys-reset"
                :disabled="!hasCustomHotkeys"
                @click="resetHotkeysToDefaults"
              >
                Сбросить по умолчанию
              </button>
            </div>

            <ul class="hotkeys-list" aria-label="Список горячих клавиш">
              <li v-for="action in hotkeyActions" :key="action.id" class="hotkey-row">
                <div class="hotkey-meta">
                  <strong class="hotkey-title">{{ action.label }}</strong>
                  <span class="hotkey-note" :class="{ 'is-storyteller': action.storytellerOnly }">{{ action.note }}</span>
                </div>

                <div class="hotkey-bindings">
                  <button
                    type="button"
                    class="hotkey-key-button"
                    :class="{ 'is-capturing': capturingHotkeyActionId === action.id }"
                    @click="beginHotkeyCapture(action.id)"
                  >
                    {{ capturingHotkeyActionId === action.id ? 'Нажмите клавишу...' : normalizeHotkeyLabel(hotkeys?.[action.id]) }}
                  </button>
                  <button type="button" class="hotkey-clear-button" @click="clearHotkey(action.id)" aria-label="Очистить клавишу">
                    <i class="ri-close-line" aria-hidden="true"></i>
                  </button>
                </div>
              </li>
            </ul>

            <p class="settings-hotkeys-help">
              Назначение: нажмите на кнопку с клавишей и затем нажмите новую клавишу. `Esc` — отмена, `Delete`/`Backspace` — очистка.
            </p>
          </section>
        </AnimatedContent>
      </div>
    </section>
  </div>
</template>

<style scoped lang="scss" src="@/assets/scss/components/settings-modal.scss"></style>
