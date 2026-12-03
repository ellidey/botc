import moduleUrl from './microphone-worklet.js?url&no-inline'

export function microphoneProcessor(settings) {
  let source
  let node
  let destination
  return {
    name: 'table-microphone',
    async init({ audioContext, track }) {
      await audioContext.audioWorklet.addModule(moduleUrl)
      node = new AudioWorkletNode(audioContext, this.name, { outputChannelCount: [1] })
      this.update()
      source = audioContext.createMediaStreamSource(new MediaStream([track]))
      destination = audioContext.createMediaStreamDestination()
      source.connect(node).connect(destination)
      this.processedTrack = destination.stream.getAudioTracks()[0]
    },
    update() {
      const { gain, threshold, autoGain } = settings.microphone
      node?.port.postMessage({ gain, threshold, autoGain })
    },
    async restart(options) {
      await this.destroy()
      await this.init(options)
    },
    async destroy() {
      source?.disconnect()
      node?.disconnect()
      node?.port.postMessage({ stop: true })
      node?.port.close()
      this.processedTrack?.stop()
      node = null
      this.processedTrack = undefined
    },
  }
}
