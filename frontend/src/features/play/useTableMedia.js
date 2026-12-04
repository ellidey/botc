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
  const participantAudioStates = shallowRef({})
  const selectedChannel = ref('')
  const cameraEnabled = ref(false)
  const mayPublishVoice = ref(false)
  const announceVoiceChannel = ref(false)
  const microphoneEnabled = ref(false)
  const nominationMicForcedMute = ref(false)
  const speakerEnabled = ref(true)
  const audioBlocked = ref(false)
  const voiceBusy = ref(false)
  const cameraBusy = ref(false)
  const cameraReady = ref(false)
  const settings = useSettingsStore()
  const meter = createVoiceMeter(levels => { voiceLevels.value = levels })
  let microphoneStateBeforeNominationMute = null
  let nominationMicSync = Promise.resolve()
  watch(() => settings.voiceVolumePercent, value => {
    const volume = value / 25
    for (const track of audioTracks.value) track.setVolume(volume)
  })
  let disposed = false

  function parseParticipantAudioState(value) {
    if (value === 'true') return true
    if (value === 'false') return false
    return null
  }

  function refresh() {
    const images = {}
    const participantsByChannel = Object.create(null)
    const audioStates = Object.create(null)
    const room = video.value
    if (room?.state === ConnectionState.Connected) {
      for (const person of [room.localParticipant, ...room.remoteParticipants.values()]) {
        const publication = person.getTrackPublication(Track.Source.Camera)
        if (publication?.track && !publication.isMuted) images[person.identity] = publication.track
        const channel = person.attributes.voiceChannel
        if (channel) (participantsByChannel[channel] ??= []).push(person.identity)
        audioStates[person.identity] = {
          microphoneEnabled: parseParticipantAudioState(person.attributes.microphoneEnabled),
          speakerEnabled: parseParticipantAudioState(person.attributes.speakerEnabled),
        }
      }
    }
    roomUsers.value = participantsByChannel
    participantAudioStates.value = audioStates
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
      void participant.setAttributes({
        voiceChannel: announceVoiceChannel.value ? selectedChannel.value : '',
        microphoneEnabled: String(microphoneEnabled.value),
        speakerEnabled: String(speakerEnabled.value),
      }).catch(() => {})
    }
  }

  watch(() => [selectedChannel.value, microphoneEnabled.value, speakerEnabled.value], announceChannel)

  async function close(slot) {
    const room = slot.value
    slot.value = null
    if (slot === voice) {
      announceVoiceChannel.value = false
      mayPublishVoice.value = false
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
    if (channel.startsWith('call-')) {
      // Return both participants to the table when either one hangs up.
      let waitingForPeer
      const returnAfterCall = () => {
        const needsHost = spectator.value && channel.startsWith('call-grimoire-')
        const peers = [...room.remoteParticipants.values()]
        const hasPartner = needsHost ? peers.some(peer => peer.metadata === 'storyteller') : peers.length > 0
        if (active() && !hasPartner) {
          if (voiceBusy.value) waitingForPeer = setTimeout(returnAfterCall, 150)
          else void selectChannel('table')
        }
      }
      room.on(RoomEvent.Connected, () => {
        waitingForPeer = setTimeout(returnAfterCall, 15000)
      })
      room.on(RoomEvent.ParticipantDisconnected, returnAfterCall)
      room.on(RoomEvent.Disconnected, () => clearTimeout(waitingForPeer))
    }
    room.on(RoomEvent.Disconnected, () => {
      if (!active()) return
      void close(slot).then(() => {
        if (slot === voice && spectator.value && !disposed && !voice.value && currentTableSessionId()) {
          void selectChannel('table')
        }
      })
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
      if (slot === voice) {
        mayPublishVoice.value = data.can_publish !== false
        announceVoiceChannel.value = data.announce_channel !== false
        selectedChannel.value = channel
      }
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
        let room = await connect(voice, channel)
        if (!room && channel !== 'table' && !disposed && identifier.value === table) {
          room = await connect(voice, 'table')
        }
        if (room && mayPublishVoice.value && resumeMicrophone && !nominationMicForcedMute.value) await setDevice(room, 'microphone', true)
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

  watch([nominationMicForcedMute, microphoneEnabled], ([forcedMute, enabled]) => {
    if (forcedMute && enabled && voice.value) {
      void setDevice(voice.value, 'microphone', false)
    }
  })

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
    if (voiceBusy.value || nominationMicForcedMute.value) return
    if (!selectedChannel.value) await selectChannel()
    if (!voice.value || !selectedChannel.value || !mayPublishVoice.value) return
    voiceBusy.value = true
    try {
      await setDevice(voice.value, 'microphone', !microphoneEnabled.value)
    } finally {
      voiceBusy.value = false
    }
  }

  async function setNominationMicMuted(muted) {
    const shouldMute = Boolean(muted)
    if (shouldMute && !nominationMicForcedMute.value) {
      microphoneStateBeforeNominationMute = microphoneEnabled.value
    }
    nominationMicForcedMute.value = shouldMute
    nominationMicSync = nominationMicSync.catch(() => {}).then(async () => {
      if (nominationMicForcedMute.value) {
        if (microphoneEnabled.value && voice.value) await setDevice(voice.value, 'microphone', false)
        return
      }

      const shouldRestoreMicrophone = microphoneStateBeforeNominationMute === true
      microphoneStateBeforeNominationMute = null
      if (shouldRestoreMicrophone && mayPublishVoice.value && voice.value && !microphoneEnabled.value) {
        await setDevice(voice.value, 'microphone', true)
      }
    })
    return nominationMicSync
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
    cameras, audioTracks, voiceLevels, roomUsers, participantAudioStates, selectedChannel, cameraEnabled, microphoneEnabled,
    speakerEnabled, audioBlocked, voiceBusy, cameraBusy, nominationMicForcedMute, mayPublishVoice, selectChannel, toggleCamera,
    toggleMicrophone, setNominationMicMuted, toggleSpeaker, cameraConnecting: computed(() => !!video.value && !cameraReady.value),
  }
}
