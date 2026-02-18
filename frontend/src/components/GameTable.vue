<script setup>
import { computed } from 'vue'
import Token from '@/components/Token.vue'
import seatImage1 from '@/assets/image/seat-1.png'
import seatImage2 from '@/assets/image/seat-2.png'
import seatImage3 from '@/assets/image/seat-3.png'
import seatImage4 from '@/assets/image/seat-4.png'
import seatImage5 from '@/assets/image/seat-5.png'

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
  let background = seatImage1;
  let transform = 'none';

  if (seat.y <= -0.3) {
    top = '-11px'
    bottom = 'auto'
  }

  if (seat.y.toFixed(1) === '-1.0' && seat.x.toFixed(1) === '0.0') {
      background = seatImage1
  } else if (seat.y < 0 && seat.x > -1 && seat.x < 0) {
      background = seatImage2
  } else if (seat.y < 0 && seat.x < 1 && seat.x > 0) {
    background = seatImage2
    transform = 'scale(-1, 1)'
  } else if (seat.y.toFixed(1) === '0.0' && seat.x.toFixed(1) === '-1.0') {
    background = seatImage3
  } else if (seat.y.toFixed(1) === '0.0' && seat.x.toFixed(1) === '1.0') {
    background = seatImage3
    transform = 'scale(-1, 1)'
  } else if (seat.y < 1 && seat.y > 0 && seat.x > -1 && seat.x < 0) {
    background = seatImage4
  } else if (seat.y < 1 && seat.y > 0 && seat.x > 0 && seat.x < 1) {
    background = seatImage4
    transform = 'scale(-1, 1)'
  } else if (seat.y.toFixed(1) === '1.0' && seat.x.toFixed(1) === '0.0') {
    background = seatImage5
  }

  return {
    '--seat-x': seat.x.toFixed(6),
    '--seat-y': seat.y.toFixed(6),
    '--seat-top': top,
    '--seat-bottom': bottom,
    '--seat-background': 'url(' + background + ')',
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

<style scoped lang="scss">
.table-canvas {
  position: relative;
  flex: 1 1 auto;
  min-height: 0;
  min-width: 0;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-m);
  background: #0d1218;
  overflow: hidden;
}

.table-ring {
  --ring-size: 85vh;
  --seat-orbit: calc(var(--ring-size) * 0.45);
  position: absolute;
  left: 50%;
  top: 50%;
  width: var(--ring-size);
  height: var(--ring-size);
  transform: translate(-50%, -50%);
  border-radius: 50%;
  background: radial-gradient(
    circle at center,
    rgba(106, 167, 255, 0.2) 0%,
    rgba(106, 167, 255, 0.03) 45%,
    rgba(6, 9, 13, 0) 70%
  );
}

.table-token {
  --seat-orbit: calc(65vh * 0.45);
  --seat-token-size: clamp(34px, 3.1vmin, 50px);
  position: absolute;
  left: 50%;
  top: 50%;
  transform: translate(calc(var(--seat-x) * var(--seat-orbit) - 50%), calc(var(--seat-y) * var(--seat-orbit) - 50%));
  z-index: 5;
  border-radius: 100%;
  background-color: #0e131a;
  padding: 0;
}

.table-player {
  --seat-token-size: clamp(34px, 3.1vmin, 50px);
  position: absolute;
  left: 50%;
  top: 50%;
  transform: translate(calc(var(--seat-x) * var(--seat-orbit) - 50%), calc(var(--seat-y) * var(--seat-orbit) - 50%));
  z-index: 0;

  &:hover {
    z-index: 1;
  }
}

.table-player-avatar {
  width: 12.5vh;
  height: 12.5vh;
  border-radius: 5px;
  background-color: #0e131a;
  padding: 0;
  border: 1.5px solid rgba(106, 167, 255, 0.55);
  position: relative;
  overflow: hidden;
  box-sizing: content-box;
  z-index: 0;

  .avatar {
    width: 100%;
    height: 100%;
    transform: var(--seat-transform);
    background-image: var(--seat-background);
    background-size: 100% 100%;
  }

  p {
    z-index: 2;
    width: 100%;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: end;
    font-size: 12px;
    background-color: #242d39;
    position: absolute;
    bottom: var(--seat-bottom);
    top: var(--seat-top);
  }
}

.table-seat-token {
  --token-size: var(--seat-token-size);
  position: absolute;
  left: 0;
  top: 0;
  transform: translate(-50%, -50%);
  z-index: 2;
}
</style>
