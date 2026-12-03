import { computed, onBeforeUnmount, ref, shallowRef, watch } from 'vue'
import { Room, RoomEvent, Track, ConnectionState } from 'livekit-client'
import { useSettingsStore } from '@/stores/settings'
import { microphoneProcessor } from './microphoneProcessor'
import { createVoiceMeter } from './voiceMeter'
import apiClient from '@/lib/api'
import { currentTableSessionId } from '@/lib/tableSession'

export function useTableMedia(identifier, spectator, reportError) {
  const video = shallowRef(null)
  const voice = shallowRef(null)
  const cameras = shallowRef({})
  const audioTracks = shallowRef([])
  const voiceLevels = shallowRef({})
  const roomUsers = ref({})
  const selectedChannel = ref('')
  const cameraEnabled = ref(false)
  const microphoneEnabled = ref(false)
  const speakerEnabled = ref(true)
  const audioBlocked = ref(false)
  const voiceBusy = ref(false)
  const cameraBusy = ref(false)
  const cameraReady = ref(false)
  const settings = useSettingsStore()
  const meter = createVoiceMeter(levels => { voiceLevels.value = levels })
  watch(() => settings.voiceVolumePercent, value => {
    const volume = value / 25
    for (const track of audioTracks.value) track.setVolume(volume)
  })
  let disposed = false

  function refresh() {
    const images = {}
    const participantsByChannel = Object.create(null)
    const room = video.value
    if (room?.state === ConnectionState.Connected) {
      for (const person of [room.localParticipant, ...room.remoteParticipants.values()]) {
        const publication = person.getTrackPublication(Track.Source.Camera)
        if (publication?.track && !publication.isMuted) images[person.identity] = publication.track
        const channel = person.attributes.voiceChannel
        if (channel) (participantsByChannel[channel] ??= []).push(person.identity)
      }
    }
    roomUsers.value = participantsByChannel
    cameras.value = images
    cameraEnabled.value = !!room?.localParticipant.isCameraEnabled
    cameraReady.value = room?.state === ConnectionState.Connected
    const members = voice.value ? [voice.value.localParticipant, ...voice.value.remoteParticipants.values()] : []
    meter.sync(members.map(person => [person, person.getTrackPublication(Track.Source.Microphone)]))
    const peers = voice.value?.remoteParticipants.values() ?? []
    audioTracks.value = Array.from(peers, (person) => person.getTrackPublication(Track.Source.Microphone)?.track).filter(Boolean)
    const volume = settings.voiceVolumePercent / 25
    for (const track of audioTracks.value) track.setVolume(volume)
    microphoneEnabled.value = !!voice.value?.localParticipant.isMicrophoneEnabled
    audioBlocked.value = voice.value?.canPlaybackAudio === false
  }

  function announceChannel() {
    const participant = video.value?.localParticipant
    if (cameraReady.value && participant) {
      void participant.setAttributes({ voiceChannel: selectedChannel.value }).catch(() => {})
    }
  }

  async function close(slot) {
    const room = slot.value
    slot.value = null
    if (slot === voice) {
      selectedChannel.value = ''
      announceChannel()
    }
    refresh()
    await room?.disconnect()
  }

  async function connect(slot, channel) {
    const room = new Room({ webAudioMix: true })
    slot.value = room
    const active = () => !disposed && slot.value === room
    for (const event of [
      RoomEvent.TrackSubscribed, RoomEvent.TrackUnsubscribed, RoomEvent.LocalTrackPublished,
      RoomEvent.LocalTrackUnpublished, RoomEvent.TrackMuted, RoomEvent.TrackUnmuted,
      RoomEvent.ParticipantConnected, RoomEvent.ParticipantDisconnected, RoomEvent.ParticipantAttributesChanged,
      RoomEvent.AudioPlaybackStatusChanged, RoomEvent.ConnectionStateChanged,
    ]) {
      room.on(event, () => { if (active()) refresh() })
    }
    room.on(RoomEvent.Disconnected, () => {
      if (!active()) return
      void close(slot)
    })

    try {
      const { data } = await apiClient.post('/rooms/' + encodeURIComponent(identifier.value) + '/media', {
        table_session: currentTableSessionId(),
        channel,
      })
      if (!active()) return
      await room.connect(data.url, data.token)
      if (!active()) {
        await room.disconnect()
        return
      }
      if (slot === voice) selectedChannel.value = channel
      refresh()
      announceChannel()
      return room
    } catch (error) {
      if (active()) {
        await close(slot)
        reportError(error.response?.data?.message || 'Не удалось подключиться к медиасерверу.')
      }
    }
  }

  async function selectChannel(channel = 'table') {
    if (voiceBusy.value || selectedChannel.value === channel) return
    voiceBusy.value = true
    const resumeMicrophone = microphoneEnabled.value
    const table = identifier.value
    try {
      await close(voice)
      if (channel && !disposed && identifier.value === table) {
        const room = await connect(voice, channel)
        if (room && resumeMicrophone) await setDevice(room, 'microphone', true)
      }
    } finally {
      voiceBusy.value = false
    }
  }

  function captureOptions() {
    const { deviceId, echoCancellation, noiseSuppression } = settings.microphone
    return { deviceId: deviceId || 'default', echoCancellation, noiseSuppression, autoGainControl: false }
  }

  async function setMicrophone(room, enabled) {
    const participant = room.localParticipant
    if (!enabled) {
      const track = participant.getTrackPublication(Track.Source.Microphone)?.track
      if (track) await participant.unpublishTrack(track)
      return
    }
    const [track] = await participant.createTracks({ audio: captureOptions(), video: false })
    try {
      await track.setProcessor(microphoneProcessor(settings))
      if (voice.value !== room) {
        track.stop()
        return
      }
      await participant.publishTrack(track, { source: Track.Source.Microphone })
    } catch (error) {
      track.stop()
      throw error
    }
  }

  function localMicrophone() {
    return voice.value?.localParticipant.getTrackPublication(Track.Source.Microphone)?.track
  }

  watch(() => [settings.microphone.gain, settings.microphone.threshold, settings.microphone.autoGain], () => {
    localMicrophone()?.getProcessor()?.update()
  })

  watch(() => [settings.microphone.deviceId, settings.microphone.echoCancellation, settings.microphone.noiseSuppression], async () => {
    const track = localMicrophone()
    if (!track) return
    try {
      await track.restartTrack(captureOptions())
    } catch {
      if (track === localMicrophone()) reportError('Не удалось применить настройки микрофона. Проверьте выбранное устройство.')
    }
  })

  async function setDevice(room, kind, enabled) {
    try {
      if (kind === 'camera') await room.localParticipant.setCameraEnabled(enabled, { resolution: { width: 320, height: 240 } })
      else await setMicrophone(room, enabled)
    } catch {
      if (!disposed) reportError(kind === 'camera'
        ? 'Не удалось включить камеру. Проверьте устройство и разрешение браузера.'
        : 'Не удалось включить микрофон. Проверьте устройство и разрешение браузера.')
    } finally {
      refresh()
    }
  }

  async function toggleCamera() {
    if (cameraBusy.value || spectator.value) return
    cameraBusy.value = true
    try {
      const room = video.value || await connect(video, 'video')
      if (room?.state === ConnectionState.Connected) await setDevice(room, 'camera', !cameraEnabled.value)
    } finally {
      cameraBusy.value = false
    }
  }

  async function toggleMicrophone() {
    if (voiceBusy.value) return
    if (!selectedChannel.value) await selectChannel()
    if (!voice.value || !selectedChannel.value) return
    voiceBusy.value = true
    try {
      await setDevice(voice.value, 'microphone', !microphoneEnabled.value)
    } finally {
      voiceBusy.value = false
    }
  }

  async function toggleSpeaker() {
    if (!audioBlocked.value) speakerEnabled.value = !speakerEnabled.value
    else speakerEnabled.value = true
    if (speakerEnabled.value) {
      try {
        await voice.value?.startAudio()
      } catch {
        reportError('Браузер заблокировал воспроизведение звука.')
      }
    }
  }

  watch([identifier, spectator], () => {
    void close(video)
    if (identifier.value && currentTableSessionId()) void connect(video, 'video')
  }, { immediate: true })
  watch(identifier, () => {
    void close(voice)
    if (identifier.value && currentTableSessionId()) void selectChannel()
  }, { immediate: true })
  onBeforeUnmount(() => {
    disposed = true
    void close(voice)
    void close(video)
    meter.dispose()
  })

  return {
    cameras, audioTracks, voiceLevels, roomUsers, selectedChannel, cameraEnabled, microphoneEnabled,
    speakerEnabled, audioBlocked, voiceBusy, cameraBusy, selectChannel, toggleCamera,
    toggleMicrophone, toggleSpeaker, cameraConnecting: computed(() => !!video.value && !cameraReady.value),
  }
}
