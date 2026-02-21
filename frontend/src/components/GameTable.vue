<script setup>
import { computed } from 'vue'
import Token from '@/components/Token.vue'

const TABLE_SEAT_COUNT = 12

const tableSeats = computed(() => {
  const angleStep = (Math.PI * 2) / TABLE_SEAT_COUNT

  return Array.from({ length: TABLE_SEAT_COUNT }, (_, index) => {
    const angle = angleStep * index - Math.PI / 2

    return {
      id: index + 1,
      x: Math.cos(angle),
      y: Math.sin(angle),
    }
  })
})

function tableSeatStyle(seat) {
  let top = 'auto'
  let bottom = '-11px'
  let background = 'var(--seat-image-1)';
  let transform = 'none';

  if (seat.y <= -0.3) {
    top = '-11px'
    bottom = 'auto'
  }

  if (seat.y.toFixed(1) === '-1.0' && seat.x.toFixed(1) === '0.0') {
      background = 'var(--seat-image-1)'
  } else if (seat.y < 0 && seat.x > -1 && seat.x < 0) {
      background = 'var(--seat-image-2)'
  } else if (seat.y < 0 && seat.x < 1 && seat.x > 0) {
    background = 'var(--seat-image-2)'
    transform = 'scale(-1, 1)'
  } else if (seat.y.toFixed(1) === '0.0' && seat.x.toFixed(1) === '-1.0') {
    background = 'var(--seat-image-3)'
  } else if (seat.y.toFixed(1) === '0.0' && seat.x.toFixed(1) === '1.0') {
    background = 'var(--seat-image-3)'
    transform = 'scale(-1, 1)'
  } else if (seat.y < 1 && seat.y > 0 && seat.x > -1 && seat.x < 0) {
    background = 'var(--seat-image-4)'
  } else if (seat.y < 1 && seat.y > 0 && seat.x > 0 && seat.x < 1) {
    background = 'var(--seat-image-4)'
    transform = 'scale(-1, 1)'
  } else if (seat.y.toFixed(1) === '1.0' && seat.x.toFixed(1) === '0.0') {
    background = 'var(--seat-image-5)'
  }

  return {
    '--seat-x': seat.x.toFixed(6),
    '--seat-y': seat.y.toFixed(6),
    '--seat-top': top,
    '--seat-bottom': bottom,
    '--seat-background': background,
    '--seat-transform': transform,
    '--token-size': '9vh'
  }
}
</script>

<template>
  <section class="table-canvas">
    <div class="table-ring" :aria-label="`Игровой стол на ${TABLE_SEAT_COUNT} мест`">
      <div
        v-for="seat in tableSeats"
        :key="`table-token-${seat.id}`"
        class="table-token"
        :style="tableSeatStyle(seat)"
      >
        <Token class="table-seat-token" :aria-label="`Место ${seat.id}`" />
      </div>

      <div
        v-for="seat in tableSeats"
        :key="`table-player-${seat.id}`"
        class="table-player"
        :style="tableSeatStyle(seat)"
      >
        <div class="table-player-avatar">
          <div class="avatar"></div>
          <p>Место {{ seat.id }}</p>
        </div>
      </div>
    </div>
  </section>
</template>

<style scoped lang="scss" src="@/assets/scss/components/game-table.scss"></style>