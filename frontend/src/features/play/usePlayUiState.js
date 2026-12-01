import { ref } from 'vue'

export function usePlayUiState() {
  const voiceOpen = ref(true)
  const chatOpen = ref(false)
  const bluffsOpen = ref(false)
  const legendsOpen = ref(false)
  const playNavOpen = ref(false)

  const speakerEnabled = ref(true)
  const microphoneEnabled = ref(true)
  const cameraEnabled = ref(true)

  const settingsModalOpen = ref(false)
  const participantsModalOpen = ref(false)
  const seatSettingsActive = ref(false)
  const scriptSelectModalOpen = ref(false)
  const timerModalOpen = ref(false)
  const scriptRolesModalOpen = ref(false)
  const roleDealModalOpen = ref(false)
  const timeOfDayModalOpen = ref(false)

  function toggleLeftSpoiler(target) {
    const nextVoiceState = target === 'voice' ? !voiceOpen.value : false
    const nextChatState = target === 'chat' ? !chatOpen.value : false
    const nextBluffsState = target === 'bluffs' ? !bluffsOpen.value : false
    const nextLegendsState = target === 'legends' ? !legendsOpen.value : false

    voiceOpen.value = nextVoiceState
    chatOpen.value = nextChatState
    bluffsOpen.value = nextBluffsState
    legendsOpen.value = nextLegendsState
  }

  function openSettingsModal() {
    playNavOpen.value = false
    settingsModalOpen.value = true
  }

  function openParticipantsModal() {
    playNavOpen.value = false
    participantsModalOpen.value = true
  }

  function toggleSeatSettings() {
    playNavOpen.value = false
    seatSettingsActive.value = !seatSettingsActive.value
  }

  function openScriptSelectModal() {
    playNavOpen.value = false
    scriptSelectModalOpen.value = true
  }

  function openTimerModal() {
    playNavOpen.value = false
    timerModalOpen.value = true
  }

  function openScriptRolesModal() {
    scriptRolesModalOpen.value = true
  }

  function openRoleDealModal() {
    playNavOpen.value = false
    roleDealModalOpen.value = true
  }

  function openTimeOfDayModal() {
    playNavOpen.value = false
    timeOfDayModalOpen.value = true
  }

  function toggleSpeaker() {
    speakerEnabled.value = !speakerEnabled.value
  }

  function toggleMicrophone() {
    microphoneEnabled.value = !microphoneEnabled.value
  }

  function toggleCamera() {
    cameraEnabled.value = !cameraEnabled.value
  }

  return {
    voiceOpen,
    chatOpen,
    bluffsOpen,
    legendsOpen,
    playNavOpen,
    speakerEnabled,
    microphoneEnabled,
    cameraEnabled,
    settingsModalOpen,
    participantsModalOpen,
    seatSettingsActive,
    scriptSelectModalOpen,
    timerModalOpen,
    scriptRolesModalOpen,
    roleDealModalOpen,
    timeOfDayModalOpen,
    toggleLeftSpoiler,
    openSettingsModal,
    openParticipantsModal,
    toggleSeatSettings,
    openScriptSelectModal,
    openTimerModal,
    openScriptRolesModal,
    openRoleDealModal,
    openTimeOfDayModal,
    toggleSpeaker,
    toggleMicrophone,
    toggleCamera,
  }
}
