// The gate runs on the audio thread so it also works in a background tab.
class MicrophoneGate extends AudioWorkletProcessor {
  constructor() {
    super()
    this.gain = 1
    this.threshold = 0
    this.openUntil = 0
    this.envelope = 0
    this.inputEnvelope = 0
    this.automaticGain = 1
    this.autoGain = false
    this.port.onmessage = ({ data }) => {
      if (data.stop) {
        this.stopped = true
        return
      }
      this.gain = data.gain / 100
      this.threshold = data.threshold <= -80 ? 0 : 10 ** (data.threshold / 20)
      this.autoGain = data.autoGain
    }
  }

  process(inputs, outputs) {
    if (this.stopped) return false
    const input = inputs[0][0]
    const output = outputs[0][0]
    if (!input || !output) return true
    let energy = 0
    for (const sample of input) energy += sample * sample
    if (Math.sqrt(energy / input.length) * this.gain >= this.threshold) {
      this.openUntil = currentTime + 0.15
    }
    const rms = Math.sqrt(energy / input.length)
    const inputSmoothing = 1 - Math.exp(-input.length / (sampleRate * (rms > this.inputEnvelope ? 0.035 : 0.28)))
    this.inputEnvelope += (rms - this.inputEnvelope) * inputSmoothing
    const desiredGain = this.autoGain && this.inputEnvelope > 0.003
      ? Math.min(4, Math.max(0.35, 0.13 / this.inputEnvelope))
      : 1
    this.automaticGain += (desiredGain - this.automaticGain) * 0.045
    const target = currentTime < this.openUntil ? this.gain * this.automaticGain : 0
    const smoothing = 1 - Math.exp(-1 / (sampleRate * (target > this.envelope ? 0.004 : 0.025)))
    for (let i = 0; i < output.length; i++) {
      this.envelope += (target - this.envelope) * smoothing
      output[i] = input[i] * this.envelope
    }
    return true
  }
}
registerProcessor('table-microphone', MicrophoneGate)
