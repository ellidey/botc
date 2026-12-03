// Measure the actual published/subscribed sound, including the microphone gate.
export function createVoiceMeter(onLevels) {
  let context
  let timer
  let previous = {}
  const inputs = new Map()

  function resume() {
    if (context?.state === 'suspended') void context.resume().catch(() => {})
  }

  function sample() {
    const levels = {}
    for (const [id, input] of inputs) {
      const track = input.publication.track?.mediaStreamTrack
      if (!track || input.publication.isMuted) continue
      if (track !== input.track) {
        input.source?.disconnect()
        input.source = context.createMediaStreamSource(new MediaStream([track]))
        input.source.connect(input.analyser)
        input.track = track
      }
      let rms = input.person.audioLevel
      if (context.state === 'running') {
        input.analyser.getFloatTimeDomainData(input.buffer)
        let energy = 0
        for (const value of input.buffer) energy += value * value
        rms = Math.sqrt(energy / input.buffer.length)
      }
      // Map the speech range (-58 to -20 dBFS) to the entire avatar width.
      const level = Math.min(1, Math.max(0, (20 * Math.log10(rms) + 58) / 38))
      if (level > 0) levels[id] = Math.round(level * 50) / 50
    }
    if (Object.keys(levels).length !== Object.keys(previous).length ||
        Object.keys(levels).some(id => levels[id] !== previous[id])) {
      previous = levels
      onLevels(levels)
    }
  }

  function sync(participants) {
    const live = new Set()
    for (const [person, publication] of participants) {
      if (!publication?.track || publication.isMuted) continue
      live.add(person.identity)
      if (!context) {
        context = new AudioContext()
        document.addEventListener('pointerdown', resume)
        document.addEventListener('keydown', resume)
      }
      if (!inputs.has(person.identity)) {
        const analyser = context.createAnalyser()
        analyser.fftSize = 2048
        inputs.set(person.identity, { analyser, buffer: new Float32Array(analyser.fftSize) })
      }
      Object.assign(inputs.get(person.identity), { person, publication })
    }
    for (const [id, input] of inputs) {
      if (live.has(id)) continue
      input.source?.disconnect()
      input.analyser.disconnect()
      inputs.delete(id)
    }
    if (inputs.size && !timer) timer = setInterval(sample, 60)
    if (!inputs.size) {
      clearInterval(timer)
      timer = null
      sample()
    }
  }

  function dispose() {
    sync([])
    document.removeEventListener('pointerdown', resume)
    document.removeEventListener('keydown', resume)
    if (context) void context.close()
    context = null
  }

  return { sync, dispose }
}
