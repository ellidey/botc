import { computed, ref, watch } from 'vue'
import { defineStore } from 'pinia'
import { useAuthStore } from '@/stores/auth'
import {
  SOUND_VOLUME_DEFAULT_PERCENT,
  normalizeSoundVolumePercent,
  soundVolumePercentToGain,
} from '@/lib/sound'

const SETTINGS_STORAGE_PREFIX = 'botc.settings'
const NOMINATION_SWEEP_TRANSITION_DEFAULT_MS = 500
const NOMINATION_SWEEP_HOLD_DEFAULT_MS = 100
const NOMINATION_SWEEP_TRANSITION_MIN_MS = 50
const NOMINATION_SWEEP_TRANSITION_MAX_MS = 5000
const NOMINATION_SWEEP_HOLD_MIN_MS = 0
const NOMINATION_SWEEP_HOLD_MAX_MS = 5000

export const HOTKEY_ACTION_IDS = Object.freeze({
  participants: 'participants',
  settings: 'settings',
  roles: 'roles',
  raiseHand: 'raiseHand',
  chairs: 'chairs',
  timer: 'timer',
  script: 'script',
  legends: 'legends',
  dealRoles: 'dealRoles',
  timeOfDay: 'timeOfDay',
})

export const DEFAULT_HOTKEYS = Object.freeze({
  [HOTKEY_ACTION_IDS.participants]: 'KeyU',
  [HOTKEY_ACTION_IDS.settings]: 'KeyQ',
  [HOTKEY_ACTION_IDS.roles]: 'KeyC',
  [HOTKEY_ACTION_IDS.raiseHand]: 'Space',
  [HOTKEY_ACTION_IDS.chairs]: 'Digit1',
  [HOTKEY_ACTION_IDS.timer]: 'KeyZ',
  [HOTKEY_ACTION_IDS.script]: 'Digit2',
  [HOTKEY_ACTION_IDS.legends]: 'Digit4',
  [HOTKEY_ACTION_IDS.dealRoles]: 'Digit3',
  [HOTKEY_ACTION_IDS.timeOfDay]: 'KeyN',
})

const DEFAULT_SETTINGS = Object.freeze({
  soundVolumePercent: SOUND_VOLUME_DEFAULT_PERCENT,
  chatNotificationVolumePercent: SOUND_VOLUME_DEFAULT_PERCENT,
  timerGongVolumePercent: SOUND_VOLUME_DEFAULT_PERCENT,
  nominationSweepVolumePercent: SOUND_VOLUME_DEFAULT_PERCENT,
  nominationSweepTransitionMs: NOMINATION_SWEEP_TRANSITION_DEFAULT_MS,
  nominationSweepHoldMs: NOMINATION_SWEEP_HOLD_DEFAULT_MS,
  microphone: { deviceId: '', gain: 100, threshold: -80, echoCancellation: true, noiseSuppression: true, autoGain: false },
  voiceVolumePercent: SOUND_VOLUME_DEFAULT_PERCENT,
  chatTimestamps: true,
  chatSound: true,
  chatCompact: false,
  hotkeys: DEFAULT_HOTKEYS,
})

function normalizeHotkeyCode(value, fallback = '') {
  const raw = String(value ?? '').trim()
  if (!raw) return fallback

  if (/^(Key[A-Z]|Digit[0-9]|Space|Minus|Equal|BracketLeft|BracketRight|Backslash|Semicolon|Quote|Comma|Period|Slash|Backquote)$/.test(raw)) {
    return raw
  }

  return fallback
}

function normalizeHotkeys(rawHotkeys) {
  const source = rawHotkeys && typeof rawHotkeys === 'object' ? rawHotkeys : {}

  return {
    [HOTKEY_ACTION_IDS.participants]: normalizeHotkeyCode(
      source[HOTKEY_ACTION_IDS.participants],
      DEFAULT_HOTKEYS[HOTKEY_ACTION_IDS.participants],
    ),
    [HOTKEY_ACTION_IDS.settings]: normalizeHotkeyCode(
      source[HOTKEY_ACTION_IDS.settings],
      DEFAULT_HOTKEYS[HOTKEY_ACTION_IDS.settings],
    ),
    [HOTKEY_ACTION_IDS.roles]: normalizeHotkeyCode(
      source[HOTKEY_ACTION_IDS.roles],
      DEFAULT_HOTKEYS[HOTKEY_ACTION_IDS.roles],
    ),
    [HOTKEY_ACTION_IDS.raiseHand]: normalizeHotkeyCode(
      source[HOTKEY_ACTION_IDS.raiseHand],
      DEFAULT_HOTKEYS[HOTKEY_ACTION_IDS.raiseHand],
    ),
    [HOTKEY_ACTION_IDS.chairs]: normalizeHotkeyCode(
      source[HOTKEY_ACTION_IDS.chairs],
      DEFAULT_HOTKEYS[HOTKEY_ACTION_IDS.chairs],
    ),
    [HOTKEY_ACTION_IDS.timer]: normalizeHotkeyCode(
      source[HOTKEY_ACTION_IDS.timer],
      DEFAULT_HOTKEYS[HOTKEY_ACTION_IDS.timer],
    ),
    [HOTKEY_ACTION_IDS.script]: normalizeHotkeyCode(
      source[HOTKEY_ACTION_IDS.script],
      DEFAULT_HOTKEYS[HOTKEY_ACTION_IDS.script],
    ),
    [HOTKEY_ACTION_IDS.legends]: normalizeHotkeyCode(
      source[HOTKEY_ACTION_IDS.legends],
      DEFAULT_HOTKEYS[HOTKEY_ACTION_IDS.legends],
    ),
    [HOTKEY_ACTION_IDS.dealRoles]: normalizeHotkeyCode(
      source[HOTKEY_ACTION_IDS.dealRoles],
      DEFAULT_HOTKEYS[HOTKEY_ACTION_IDS.dealRoles],
    ),
    [HOTKEY_ACTION_IDS.timeOfDay]: normalizeHotkeyCode(
      source[HOTKEY_ACTION_IDS.timeOfDay],
      DEFAULT_HOTKEYS[HOTKEY_ACTION_IDS.timeOfDay],
    ),
  }
}

function parseStoredSettings(rawValue) {
  if (!rawValue) return null

  try {
    const parsed = JSON.parse(rawValue)
    return parsed && typeof parsed === 'object' ? parsed : null
  } catch {
    return null
  }
}

function normalizeBoolean(value, fallback) {
  if (typeof value === 'boolean') return value
  return fallback
}

function normalizeMsInteger(value, fallback, { min, max }) {
  const parsed = Number(value)
  if (!Number.isFinite(parsed)) {
    return fallback
  }

  const rounded = Math.round(parsed)
  return Math.min(Math.max(rounded, min), max)
}

function normalizeNominationSweepTransitionMs(value, fallback = DEFAULT_SETTINGS.nominationSweepTransitionMs) {
  return normalizeMsInteger(value, fallback, {
    min: NOMINATION_SWEEP_TRANSITION_MIN_MS,
    max: NOMINATION_SWEEP_TRANSITION_MAX_MS,
  })
}

function normalizeNominationSweepHoldMs(value, fallback = DEFAULT_SETTINGS.nominationSweepHoldMs) {
  return normalizeMsInteger(value, fallback, {
    min: NOMINATION_SWEEP_HOLD_MIN_MS,
    max: NOMINATION_SWEEP_HOLD_MAX_MS,
  })
}

function normalizeMicrophone(value) {
  const defaults = DEFAULT_SETTINGS.microphone
  return {
    deviceId: typeof value?.deviceId === 'string' ? value.deviceId : defaults.deviceId,
    gain: normalizeMsInteger(value?.gain, defaults.gain, { min: 0, max: 100 }),
    threshold: normalizeMsInteger(value?.threshold, defaults.threshold, { min: -80, max: -10 }),
    echoCancellation: normalizeBoolean(value?.echoCancellation, defaults.echoCancellation),
    noiseSuppression: normalizeBoolean(value?.noiseSuppression, defaults.noiseSuppression),
    autoGain: normalizeBoolean(value?.autoGain, defaults.autoGain),
  }
}

function normalizeStoredSettings(rawSettings) {
  const source = rawSettings && typeof rawSettings === 'object' ? rawSettings : {}
  const legacySoundVolumePercent = normalizeSoundVolumePercent(
    source.soundVolumePercent,
    DEFAULT_SETTINGS.soundVolumePercent,
  )

  return {
    microphone: normalizeMicrophone(source.microphone),
    voiceVolumePercent: normalizeSoundVolumePercent(source.voiceVolumePercent, DEFAULT_SETTINGS.voiceVolumePercent),
    soundVolumePercent: legacySoundVolumePercent,
    chatNotificationVolumePercent: normalizeSoundVolumePercent(
      source.chatNotificationVolumePercent,
      legacySoundVolumePercent,
    ),
    timerGongVolumePercent: normalizeSoundVolumePercent(
      source.timerGongVolumePercent,
      legacySoundVolumePercent,
    ),
    nominationSweepVolumePercent: normalizeSoundVolumePercent(
      source.nominationSweepVolumePercent,
      legacySoundVolumePercent,
    ),
    nominationSweepTransitionMs: normalizeNominationSweepTransitionMs(
      source.nominationSweepTransitionMs,
      DEFAULT_SETTINGS.nominationSweepTransitionMs,
    ),
    nominationSweepHoldMs: normalizeNominationSweepHoldMs(
      source.nominationSweepHoldMs,
      DEFAULT_SETTINGS.nominationSweepHoldMs,
    ),
    chatTimestamps: normalizeBoolean(source.chatTimestamps, DEFAULT_SETTINGS.chatTimestamps),
    chatSound: normalizeBoolean(source.chatSound, DEFAULT_SETTINGS.chatSound),
    chatCompact: normalizeBoolean(source.chatCompact, DEFAULT_SETTINGS.chatCompact),
    hotkeys: normalizeHotkeys(source.hotkeys),
  }
}

export const useSettingsStore = defineStore('settings', () => {
  const authStore = useAuthStore()

  const initialized = ref(false)
  const isHydrating = ref(false)
  const soundVolumePercent = ref(DEFAULT_SETTINGS.soundVolumePercent)
  const chatNotificationVolumePercent = ref(DEFAULT_SETTINGS.chatNotificationVolumePercent)
  const timerGongVolumePercent = ref(DEFAULT_SETTINGS.timerGongVolumePercent)
  const nominationSweepVolumePercent = ref(DEFAULT_SETTINGS.nominationSweepVolumePercent)
  const nominationSweepTransitionMs = ref(DEFAULT_SETTINGS.nominationSweepTransitionMs)
  const nominationSweepHoldMs = ref(DEFAULT_SETTINGS.nominationSweepHoldMs)
  const microphone = ref(normalizeMicrophone())
  const voiceVolumePercent = ref(DEFAULT_SETTINGS.voiceVolumePercent)
  const chatTimestamps = ref(DEFAULT_SETTINGS.chatTimestamps)
  const chatSound = ref(DEFAULT_SETTINGS.chatSound)
  const chatCompact = ref(DEFAULT_SETTINGS.chatCompact)
  const hotkeys = ref({ ...DEFAULT_HOTKEYS })

  const storageScope = computed(() => {
    const userId = Number(authStore.user?.id ?? 0)
    return Number.isInteger(userId) && userId > 0 ? `user:${userId}` : 'guest'
  })

  const storageKey = computed(() => `${SETTINGS_STORAGE_PREFIX}.${storageScope.value}`)

  const soundVolumeGain = computed(() => soundVolumePercentToGain(soundVolumePercent.value))

  function applyState(nextState) {
    isHydrating.value = true

    soundVolumePercent.value = normalizeSoundVolumePercent(nextState.soundVolumePercent)
    chatNotificationVolumePercent.value = normalizeSoundVolumePercent(
      nextState.chatNotificationVolumePercent,
      DEFAULT_SETTINGS.chatNotificationVolumePercent,
    )
    timerGongVolumePercent.value = normalizeSoundVolumePercent(
      nextState.timerGongVolumePercent,
      DEFAULT_SETTINGS.timerGongVolumePercent,
    )
    nominationSweepVolumePercent.value = normalizeSoundVolumePercent(
      nextState.nominationSweepVolumePercent,
      DEFAULT_SETTINGS.nominationSweepVolumePercent,
    )
    nominationSweepTransitionMs.value = normalizeNominationSweepTransitionMs(
      nextState.nominationSweepTransitionMs,
      DEFAULT_SETTINGS.nominationSweepTransitionMs,
    )
    nominationSweepHoldMs.value = normalizeNominationSweepHoldMs(
      nextState.nominationSweepHoldMs,
      DEFAULT_SETTINGS.nominationSweepHoldMs,
    )
    microphone.value = normalizeMicrophone(nextState.microphone)
    voiceVolumePercent.value = normalizeSoundVolumePercent(nextState.voiceVolumePercent, DEFAULT_SETTINGS.voiceVolumePercent)
    chatTimestamps.value = normalizeBoolean(nextState.chatTimestamps, DEFAULT_SETTINGS.chatTimestamps)
    chatSound.value = normalizeBoolean(nextState.chatSound, DEFAULT_SETTINGS.chatSound)
    chatCompact.value = normalizeBoolean(nextState.chatCompact, DEFAULT_SETTINGS.chatCompact)
    hotkeys.value = normalizeHotkeys(nextState.hotkeys)

    isHydrating.value = false
  }

  function readCurrentScopeSettings() {
    if (typeof window === 'undefined') {
      return { ...DEFAULT_SETTINGS }
    }

    const rawStored = window.localStorage.getItem(storageKey.value)
    const parsed = parseStoredSettings(rawStored)
    return normalizeStoredSettings(parsed)
  }

  function persistCurrentScopeSettings() {
    if (typeof window === 'undefined' || isHydrating.value) {
      return
    }

    const payload = {
      soundVolumePercent: normalizeSoundVolumePercent(soundVolumePercent.value),
      chatNotificationVolumePercent: normalizeSoundVolumePercent(chatNotificationVolumePercent.value),
      timerGongVolumePercent: normalizeSoundVolumePercent(timerGongVolumePercent.value),
      nominationSweepVolumePercent: normalizeSoundVolumePercent(nominationSweepVolumePercent.value),
      nominationSweepTransitionMs: normalizeNominationSweepTransitionMs(nominationSweepTransitionMs.value),
      nominationSweepHoldMs: normalizeNominationSweepHoldMs(nominationSweepHoldMs.value),
      microphone: normalizeMicrophone(microphone.value),
      voiceVolumePercent: normalizeSoundVolumePercent(voiceVolumePercent.value),
      chatTimestamps: Boolean(chatTimestamps.value),
      chatSound: Boolean(chatSound.value),
      chatCompact: Boolean(chatCompact.value),
      hotkeys: normalizeHotkeys(hotkeys.value),
    }

    window.localStorage.setItem(storageKey.value, JSON.stringify(payload))
  }

  function loadCurrentScopeSettings() {
    applyState(readCurrentScopeSettings())
    initialized.value = true
  }

  function initialize() {
    loadCurrentScopeSettings()
  }

  function setSoundVolumePercent(value) {
    soundVolumePercent.value = normalizeSoundVolumePercent(value)
  }

  function setChatNotificationVolumePercent(value) {
    chatNotificationVolumePercent.value = normalizeSoundVolumePercent(value)
  }

  function setTimerGongVolumePercent(value) {
    timerGongVolumePercent.value = normalizeSoundVolumePercent(value)
  }

  function setNominationSweepVolumePercent(value) {
    nominationSweepVolumePercent.value = normalizeSoundVolumePercent(value)
  }

  function setNominationSweepTransitionMs(value) {
    nominationSweepTransitionMs.value = normalizeNominationSweepTransitionMs(value)
  }

  function setNominationSweepHoldMs(value) {
    nominationSweepHoldMs.value = normalizeNominationSweepHoldMs(value)
  }

  function setHotkey(actionId, code) {
    const normalizedActionId = String(actionId ?? '').trim()
    if (!Object.values(HOTKEY_ACTION_IDS).includes(normalizedActionId)) {
      return
    }

    hotkeys.value = {
      ...hotkeys.value,
      [normalizedActionId]: normalizeHotkeyCode(code, ''),
    }
  }

  function resetHotkeys() {
    hotkeys.value = { ...DEFAULT_HOTKEYS }
  }

  watch(
    storageScope,
    () => {
      if (!initialized.value) return
      loadCurrentScopeSettings()
    },
  )

  watch(
    [
      soundVolumePercent,
      chatNotificationVolumePercent,
      timerGongVolumePercent,
      nominationSweepVolumePercent,
      nominationSweepTransitionMs,
      nominationSweepHoldMs,
      microphone,
      voiceVolumePercent,
      chatTimestamps,
      chatSound,
      chatCompact,
      hotkeys,
    ],
    () => {
      if (!initialized.value) return
      persistCurrentScopeSettings()
    },
    { deep: true },
  )

  return {
    initialized,
    soundVolumePercent,
    soundVolumeGain,
    chatNotificationVolumePercent,
    timerGongVolumePercent,
    nominationSweepVolumePercent,
    nominationSweepTransitionMs,
    nominationSweepHoldMs,
    microphone,
    voiceVolumePercent,
    chatTimestamps,
    chatSound,
    chatCompact,
    hotkeys,
    initialize,
    setSoundVolumePercent,
    setChatNotificationVolumePercent,
    setTimerGongVolumePercent,
    setNominationSweepVolumePercent,
    setNominationSweepTransitionMs,
    setNominationSweepHoldMs,
    setHotkey,
    resetHotkeys,
  }
})
