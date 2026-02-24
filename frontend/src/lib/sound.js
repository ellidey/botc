const MIN_VOLUME_PERCENT = 0
const MAX_VOLUME_PERCENT = 100
const DEFAULT_VOLUME_PERCENT = 50

let sharedAudioContext = null
const mediaNodeChainByAudio = new WeakMap()

function clampNumber(value, min, max) {
  const normalized = Number(value)
  if (!Number.isFinite(normalized)) return min
  return Math.min(max, Math.max(min, normalized))
}

export function normalizeSoundVolumePercent(value, fallback = DEFAULT_VOLUME_PERCENT) {
  const fallbackValue = clampNumber(fallback, MIN_VOLUME_PERCENT, MAX_VOLUME_PERCENT)
  const normalized = Number(value)
  if (!Number.isFinite(normalized)) {
    return Math.round(fallbackValue)
  }

  return Math.round(clampNumber(normalized, MIN_VOLUME_PERCENT, MAX_VOLUME_PERCENT))
}

export function soundVolumePercentToGain(value) {
  const percent = normalizeSoundVolumePercent(value)
  if (percent <= 50) {
    return percent / 50
  }

  return 1 + (percent - 50) / 50
}

function getAudioContext() {
  if (typeof window === 'undefined') return null

  const AudioContextClass = window.AudioContext || window.webkitAudioContext
  if (!AudioContextClass) return null

  if (!sharedAudioContext) {
    try {
      sharedAudioContext = new AudioContextClass()
    } catch {
      sharedAudioContext = null
    }
  }

  return sharedAudioContext
}

function ensureMediaChain(audio) {
  if (!(audio instanceof Audio)) return null

  const existing = mediaNodeChainByAudio.get(audio)
  if (existing) {
    if (existing.context?.state === 'suspended') {
      existing.context.resume().catch(() => {})
    }
    return existing
  }

  const context = getAudioContext()
  if (!context) return null

  try {
    const source = context.createMediaElementSource(audio)
    const gainNode = context.createGain()

    source.connect(gainNode)
    gainNode.connect(context.destination)

    const chain = { context, gainNode }
    mediaNodeChainByAudio.set(audio, chain)

    if (context.state === 'suspended') {
      context.resume().catch(() => {})
    }

    return chain
  } catch {
    return null
  }
}

export function applyAudioElementVolume(audio, volumePercent) {
  if (!(audio instanceof Audio)) {
    return null
  }

  const gain = soundVolumePercentToGain(volumePercent)
  const clampedElementVolume = Math.max(0, Math.min(1, gain))
  audio.volume = clampedElementVolume

  if (gain > 1) {
    const chain = ensureMediaChain(audio)
    if (chain?.gainNode) {
      chain.gainNode.gain.value = gain
      return { gain, boosted: true }
    }
  }

  const chain = mediaNodeChainByAudio.get(audio)
  if (chain?.gainNode) {
    chain.gainNode.gain.value = 1
  }

  return { gain, boosted: false }
}

export function playAudioElementWithVolume(audio, volumePercent) {
  if (!(audio instanceof Audio)) {
    return
  }

  applyAudioElementVolume(audio, volumePercent)

  try {
    audio.currentTime = 0
    const maybePromise = audio.play()
    if (maybePromise && typeof maybePromise.catch === 'function') {
      maybePromise.catch(() => {})
    }
  } catch {
    // Ignore autoplay restrictions and playback errors.
  }
}

export const SOUND_VOLUME_DEFAULT_PERCENT = DEFAULT_VOLUME_PERCENT
