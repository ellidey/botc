<script setup>
import { onMounted, onBeforeUnmount, ref, watch } from 'vue'
import Chart from 'chart.js/auto'
import { profileChartStyle } from '@/lib/profileChartStyle'
import { useThemeStore } from '@/stores/theme'

const props = defineProps({ days: Array, catalog: Boolean })
const canvas = ref(null)
const theme = useThemeStore()
let chart
function draw() {
  chart?.destroy()
  const style = profileChartStyle(canvas.value)
  const series = props.catalog
    ? [['scripts', 'Сценарии', '#ad82df'], ['rooms', 'Комнаты', '#47ab9d']]
    : [['users', 'Регистрации', style.accent], ['games', 'Завершённые партии', '#db9a51']]
  chart = new Chart(canvas.value, {
    type: props.catalog ? 'bar' : 'line',
    data: {
      labels: props.days.map(row => row.day.slice(8) + '.' + row.day.slice(5, 7)),
      datasets: series.map(([key, label, color]) => {
        const fill = canvas.value.getContext('2d').createLinearGradient(0, 0, 0, 230)
        fill.addColorStop(0, `color-mix(in srgb, ${color} 28%, transparent)`)
        fill.addColorStop(1, 'transparent')
        return {
          label,
          data: props.days.map(row => row[key]),
          borderColor: color,
          hoverBackgroundColor: color,
          hoverBorderColor: color,
          backgroundColor: props.catalog ? color : fill,
          borderRadius: 5,
          borderWidth: props.catalog ? 0 : 2.5,
          maxBarThickness: 18,
          fill: !props.catalog,
          tension: .28,
          pointRadius: 0,
          pointHoverRadius: 5,
          pointHitRadius: 12,
        }
      }),
    },
    options: {
      maintainAspectRatio: false,
      layout: { padding: { left: 10, right: 14 } },
      interaction: { intersect: false, mode: 'index' },
      plugins: { tooltip: style.tooltip, legend: { position: 'bottom', align: 'start', labels: { color: style.ink, usePointStyle: true, padding: 18, boxWidth: 9 } } },
      scales: {
        x: { grid: { display: false }, ticks: { color: style.ink, maxTicksLimit: 6 } },
        y: { beginAtZero: true, suggestedMax: 1, ticks: { color: style.ink, precision: 0 }, grid: { color: style.grid } },
      },
    },
  })
}
onMounted(draw)
watch([() => props.days, () => theme.activeTheme], draw, { flush: 'post' })
onBeforeUnmount(() => chart?.destroy())
</script>

<template>
  <article class="admin-card chart-panel">
    <h3>{{ catalog ? 'Сценарии и комнаты' : 'Игроки и партии' }}</h3>
    <div style="height: 230px">
      <canvas ref="canvas" role="img" :aria-label="catalog ? 'Созданные сценарии и комнаты по дням' : 'Регистрации и завершённые партии по дням'"></canvas>
    </div>
  </article>
</template>
