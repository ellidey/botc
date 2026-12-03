<script setup>
import { computed, onMounted, onBeforeUnmount, ref, watch } from 'vue'
import { Chart, LineController, PointElement, LineElement, LinearScale, CategoryScale, Tooltip, Legend } from 'chart.js'
import { profileChartStyle } from '@/lib/profileChartStyle'
import { useThemeStore } from '@/stores/theme'

Chart.register(LineController, PointElement, LineElement, LinearScale, CategoryScale, Tooltip, Legend)
const props = defineProps({ games: { type: Object, required: true } })
const theme = useThemeStore()
const canvas = ref(null)
const mode = ref('games')
const colors = ['#568df2', '#b57aea']
let chart

const periods = { day: 'День', week: 'Неделя', month: 'Месяц', year: 'Год' }
const period = ref('month')
const anchor = ref(new Date())
const sum = key => props.games.hourly.reduce((n, row) => n + Number(row[key]), 0)

const start = computed(() => {
  const date = new Date(anchor.value)
  date.setHours(0, 0, 0, 0)
  if (period.value === 'week') date.setDate(date.getDate() - (date.getDay() + 6) % 7)
  if (period.value === 'month') date.setDate(1)
  if (period.value === 'year') date.setMonth(0, 1)
  return date
})

function adjacent(direction) {
  const date = new Date(start.value)
  if (period.value === 'year') date.setFullYear(date.getFullYear() + direction)
  else if (period.value === 'month') date.setMonth(date.getMonth() + direction)
  else date.setDate(date.getDate() + direction * (period.value === 'week' ? 7 : 1))
  return date
}

const end = computed(() => adjacent(1))
const periodLabel = computed(() => {
  const options = { year: 'numeric' }
  if (period.value !== 'year') options.month = 'long'
  if (['day', 'week'].includes(period.value)) options.day = 'numeric'
  const format = new Intl.DateTimeFormat('ru', options)
  return format.formatRange(start.value, new Date(end.value.getTime() - 1))
})

const visibleRows = computed(() => {
  const rows = []
  const cursor = new Date(start.value)
  const format = new Intl.DateTimeFormat('ru', period.value === 'day' ? { hour: '2-digit', minute: '2-digit' }
    : period.value === 'year' ? { month: 'short' } : { day: 'numeric', month: 'short' })
  while (cursor < end.value) {
    rows.push({ start: cursor.getTime(), label: format.format(cursor), played: 0, hosted: 0, wins: 0 })
    if (period.value === 'day') cursor.setTime(cursor.getTime() + 3600000)
    else if (period.value === 'year') cursor.setMonth(cursor.getMonth() + 1)
    else cursor.setDate(cursor.getDate() + 1)
  }
  for (const result of props.games.hourly) {
    const time = Date.parse(result.hour.replace(' ', 'T') + ':00Z')
    if (time < start.value || time >= end.value) continue
    const bucket = rows.findLast(row => row.start <= time)
    if (!bucket) continue
    for (const key of ['played', 'hosted', 'wins']) bucket[key] += Number(result[key])
  }
  return rows
})
const sides = computed(() => [
  { label: 'Добро', wins: sum('good'), played: sum('played_good') },
  { label: 'Зло', wins: sum('evil'), played: sum('played_evil') },
])
const hostGood = computed(() => sum('host_good'))
const hostEvil = computed(() => sum('host_evil'))
function percent(n, total) {
  return total ? Math.round(100 * n / total) + '%' : '—'
}
function draw() {
  chart?.destroy()
  const rows = visibleRows.value
  const rate = mode.value === 'rate'
  const series = rate
    ? [['Доля побед, %', rows.map(row => row.played ? 100 * row.wins / row.played : null)]]
    : [['Сыграно', rows.map(row => Number(row.played || 0))], ['Проведено', rows.map(row => Number(row.hosted || 0))]]
  const { ink, grid, tooltip } = profileChartStyle(canvas.value)
  chart = new Chart(canvas.value, {
    type: 'line',
    data: {
      labels: rows.map(row => row.label),
      datasets: series.map(([label, data], index) => ({
        label, data, borderColor: colors[index], backgroundColor: colors[index], tension: .25, pointRadius: 3, pointHoverRadius: 6, pointHitRadius: 12,
      })),
    },
    options: {
      responsive: true, maintainAspectRatio: false,
      interaction: { intersect: false, mode: 'index' },
      plugins: { tooltip: {
        ...tooltip,
        callbacks: { label: item => item.dataset.label + ' · ' + (rate ? Number(item.parsed.y).toLocaleString('ru', { maximumFractionDigits: 1 }) + '%' : item.formattedValue) },
      }, legend: { labels: { color: ink, usePointStyle: true } } },
      scales: {
        x: { grid: { display: false }, ticks: { color: ink, maxTicksLimit: 12 } },
        y: { grid: { color: grid }, border: { display: false }, beginAtZero: true, suggestedMax: rate ? 100 : 1, ticks: { precision: 0, color: ink } },
      },
    },
  })
}
onMounted(draw)
watch([mode, visibleRows, () => theme.activeTheme], draw, { flush: 'post' })
onBeforeUnmount(() => chart?.destroy())
</script>

<template>
  <dl class="metric-grid game-totals">
    <div><dt><i class="ri-gamepad-line" aria-hidden="true"></i>Сыграно партий</dt><dd>{{ games.played }}</dd></div>
    <div><dt><i class="ri-trophy-line" aria-hidden="true"></i>Победы</dt><dd>{{ games.wins }}</dd></div>
    <div><dt><i class="ri-pie-chart-line" aria-hidden="true"></i>Доля побед</dt><dd>{{ percent(games.wins, games.played) }}</dd></div>
    <div><dt><i class="ri-mic-line" aria-hidden="true"></i>Проведено партий</dt><dd>{{ sum('hosted') }}</dd></div>
  </dl>
  <section class="trend">
    <header>
      <h2>Динамика партий</h2>
      <div class="actions collection-tabs">
        <button :aria-pressed="mode === 'games'" @click="mode = 'games'">Количество</button>
        <button :aria-pressed="mode === 'rate'" @click="mode = 'rate'">Доля побед</button>
      </div>
    </header>
    <div class="period-controls">
      <div class="collection-tabs period-options" role="group" aria-label="Период графика">
        <button v-for="(label, key) in periods" :key="key" :aria-pressed="period === key" @click="period = key">
          {{ label }}
        </button>
      </div>
      <div class="collection-tabs period-navigation">
        <button aria-label="Предыдущий период" @click="anchor = adjacent(-1)">
          <i class="ri-arrow-left-s-line" aria-hidden="true"></i>
        </button>
        <span>{{ periodLabel }}</span>
        <button aria-label="Следующий период" :disabled="end > new Date()" @click="anchor = adjacent(1)">
          <i class="ri-arrow-right-s-line" aria-hidden="true"></i>
        </button>
      </div>
    </div>
    <div class="plot"><canvas ref="canvas" :aria-label="periodLabel" role="img"></canvas></div>
  </section>
  <div class="balance-grid">
    <section>
      <h3>Победы игрока по сторонам</h3>
      <div v-for="side in sides" :key="side.label" class="side-rate">
        <span>{{ side.label }}</span>
        <strong :title="`Побед: ${side.wins} из ${side.played}`">{{ percent(side.wins, side.played) }}</strong>
        <div class="balance"><span :style="{ width: side.played ? percent(side.wins, side.played) : '0%' }"></span></div>
      </div>
    </section>
    <section>
      <h3>Исход партий рассказчика</h3>
      <div v-for="(wins, label) in { Добро: hostGood, Зло: hostEvil }" :key="label" class="side-rate">
        <span>{{ label }}</span>
        <strong :title="`Побед: ${wins} из ${hostGood + hostEvil}`">{{ percent(wins, hostGood + hostEvil) }}</strong>
        <div class="balance"><span :style="{ width: wins ? percent(wins, hostGood + hostEvil) : '0%' }"></span></div>
      </div>
    </section>
  </div>
</template>

<style scoped>
.game-totals, .balance-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 170px), 1fr));
  gap: 12px;
  margin: 0;
}
.game-totals div, .trend, .balance-grid section {
  border-radius: 18px;
  background: var(--tile);
  padding: clamp(16px, 2vw, 26px);
}
.game-totals dd {
  margin: 8px 0 0;
  font-size: 2rem;
  font-weight: 650;
}
.trend header, .legend {
  display: flex;
  justify-content: space-between;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
}
.collection-tabs {
  display: inline-flex;
  gap: 3px;
  padding: 3px;
  background: var(--tile);
  border-radius: 12px;
}
.collection-tabs button {
  background: transparent;
  border: 0;
  padding: 7px 12px;
  border-radius: 9px;
  color: inherit;
  font: inherit;
  cursor: pointer;
}
.collection-tabs [aria-pressed='true'] {
  background: var(--color-surface);
  color: var(--color-accent);
}
.plot { height: 245px; margin-top: 20px; }
.balance-grid section {
  background: linear-gradient(110deg, rgba(86, 141, 242, .1), var(--tile) 50%, rgba(218, 105, 121, .09));
  box-shadow: inset 0 0 0 1px rgba(var(--color-text-rgb), .06);
}
.legend span {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-variant-numeric: tabular-nums;
}
.legend span::before {
  content: '';
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: #568df2;
}
.legend span:last-child::before {
  background: #da6979;
}
.balance-grid h3 { margin: 0; }
.balance { display: flex; height: 8px; border-radius: 4px; background: var(--tile); overflow: hidden; margin: 18px 0 12px; }
.balance span { background: #568df2; }
.balance i { background: #da6979; flex: 1; }
.legend { font-size: .9rem; }

.game-totals div {
  background: linear-gradient(140deg, rgba(var(--color-accent-rgb), .13), var(--tile) 80%);
}
.game-totals dt {
  display: flex;
  align-items: center;
  gap: 8px;
}
.game-totals dt i {
  color: var(--color-accent);
  font-size: 1.2rem;
}
.game-totals dd {
  font-variant-numeric: tabular-nums;
  letter-spacing: -.04em;
  font-size: clamp(2rem, 3vw, 2.8rem);
}
.trend {
  background: linear-gradient(180deg, rgba(var(--color-accent-rgb), .07), transparent 70%);
  box-shadow: inset 0 0 0 1px var(--tile);
}
.period-controls {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px 20px;
  margin-top: 16px;
}
.period-options {
  flex-wrap: wrap;
}
.period-navigation {
  display: grid;
  grid-template-columns: 2rem minmax(0, 1fr) 2rem;
  align-items: center;
  width: min(100%, 22rem);
  box-sizing: border-box;
  min-height: 3rem;
  text-align: center;
  font-variant-numeric: tabular-nums;
}
.period-navigation button {
  display: grid;
  place-items: center;
  height: 2rem;
  padding: 0;
  font-size: 1.25rem;
  transition: background-color 150ms ease, color 150ms ease;
}
.period-navigation button:hover:not(:disabled),
.period-navigation button:focus-visible {
  background: rgba(var(--color-accent-rgb), .14);
  color: var(--color-accent);
}
.period-navigation button:disabled {
  opacity: .35;
  cursor: default;
}
.side-rate {
  margin-top: 12px;
  display: grid;
  grid-template-columns: 1fr auto;
  gap: 6px;
}
.side-rate .balance {
  grid-column: 1 / -1;
  margin: 0;
}
.side-rate:last-child .balance span { background: #da6979; }
</style>
