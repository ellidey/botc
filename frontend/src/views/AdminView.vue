<script setup>
import { computed, onMounted, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import api from '@/lib/api'
import { formatRoomStatus, parseRoomDayNightStatus } from '@/features/play/roomStatus'
import ChoiceMenu from '@/components/ChoiceMenu.vue'
import AdminRelation from '@/components/admin/AdminRelation.vue'
import AdminDate from '@/components/admin/AdminDate.vue'
import AdminActivityChart from '@/components/admin/AdminActivityChart.vue'
import { names, options, relations } from '@/components/admin/fields'

const groups = [
  { title: 'Пользователи', icon: 'group', tabs: ['users'] },
  { title: 'Сценарии', icon: 'book-open', tabs: ['scripts', 'versions', 'comments'] },
  { title: 'Игровые столы', icon: 'gamepad', tabs: ['rooms', 'messages', 'spectators', 'night'] },
  { title: 'Персонажи', icon: 'sparkling', tabs: ['roles', 'travelers', 'fabled'] },
]
const route = useRoute()
const router = useRouter()
const data = ref(null)
const group = computed(() => groups.find(item => item.tabs.includes(route.query.section)))
const section = computed(() => group.value ? route.query.section : '')
const resource = computed(() => data.value?.resources[section.value])
const list = ref(null)
const page = ref(1)
const size = ref(15)
const search = ref('')
const filters = ref({})
const from = ref('')
const until = ref('')
const sort = ref('id')
const direction = ref('desc')
const error = ref('')
const deleting = ref(null)
const dialog = ref(null)
const busy = ref(false)
const deleteError = ref('')
const loading = ref(false)
const days = ref(30)
const chartDays = computed(() => data.value.days.slice(-days.value))
const metrics = computed(() => {
  const d = data.value
  return [
    ['Пользователи', d.resources.users.total, 'group', 'Заходили за сутки', d.active_users],
    ['Завершённые партии', Object.values(d.outcomes).reduce((a, b) => a + Number(b), 0), 'flag', 'Сейчас идут', d.playing],
    ['Комнаты', d.resources.rooms.total, 'gamepad', 'Участники комнат', d.at_table],
    ['Сценарии', d.resources.scripts.total, 'book-open', 'Авторы', d.authors],
  ]
})
const pages = computed(() => {
  const last = list.value?.last_page || 1
  const numbers = [1, page.value - 2, page.value - 1, page.value, page.value + 1, page.value + 2, last]
  const result = []
  for (const n of [...new Set(numbers)].filter(n => n > 0 && n <= last).sort((a,b) => a-b)) {
    if (result.length && n - result.at(-1) > 1) result.push('…')
    result.push(n)
  }
  return result
})
const filterChoices = key => section.value === 'rooms' && key === 'status'
  ? data.value.room_statuses
  : resource.value.fields[key]?.match(/(?:^|\|)in:([^|]+)/)?.[1].split(',')
const label = key => names[key] || key
const editor = id => ({ name: 'admin-record', params: { resource: section.value, record: id || 'new' } })
function display(key, value) {
  if (value == null || value === '') return '—'
  if (section.value === 'rooms' && key === 'status') return formatRoomStatus(parseRoomDayNightStatus(value))
  if (key.endsWith('_at')) return new Date(value).toLocaleDateString('ru')
  return options[value] || value
}
function select(key) {
  router.push({ name: 'admin', query: key ? { section: key } : {} })
}
function clearFilters() {
  filters.value = {}
  search.value = ''
  from.value = ''
  until.value = ''
}
watch(section, () => {
  clearFilters()
  sort.value = 'id'
  direction.value = 'desc'
  page.value = 1
})
watch([filters, search, from, until, sort, direction, size], () => { page.value = 1 }, { deep: true })
function order(key) {
  direction.value = sort.value === key && direction.value === 'asc' ? 'desc' : 'asc'
  sort.value = key
}
async function overview() {
  try { data.value = (await api.get('/admin/overview')).data }
  catch (e) { error.value = e.response?.data?.message || e.message }
}
const refresh = ref(0)
function refreshList() { refresh.value++ }
onMounted(() => {
  overview()
  window.addEventListener('focus', refreshList)
})
onBeforeUnmount(() => window.removeEventListener('focus', refreshList))
watch([section, search, page, size, filters, sort, direction, from, until, refresh], (_, __, cleanup) => {
  error.value = ''
  list.value = null
  if (!section.value) return
  const controller = new AbortController()
  loading.value = true
  const timer = setTimeout(async () => {
    try {
      const { data: result } = await api.get('/admin/resources/' + section.value, {
        params: { page: page.value, size: size.value, search: search.value, filters: filters.value,
          sort: sort.value, direction: direction.value, from: from.value, until: until.value },
        signal: controller.signal,
      })
      if (page.value > result.last_page) page.value = result.last_page
      else list.value = result
    } catch (e) {
      if (!controller.signal.aborted) error.value = e.response?.data?.message || e.message
    } finally { if (!controller.signal.aborted) loading.value = false }
  }, 140)
  cleanup(() => { clearTimeout(timer); controller.abort() })
}, { deep: true, immediate: true })
function confirmDelete(row) {
  deleting.value = row
  deleteError.value = ''
  dialog.value.showModal()
}
async function remove() {
  busy.value = true
  try {
    await api.delete('/admin/resources/' + section.value + '/' + deleting.value.id)
    dialog.value.close()
    refreshList()
    await overview()
  } catch (e) { deleteError.value = e.response?.data?.message || e.message }
  finally { busy.value = false }
}
</script>

<template>
  <main class="admin-page">
    <header class="admin-heading"><i class="ri-dashboard-3-line"></i><h1>Управление проектом</h1></header>
    <p v-if="error" role="alert">{{ error }}</p>
    <div v-if="data" class="admin-layout">
      <nav aria-label="Разделы управления">
        <button :aria-current="!section" @click="select('')"><i class="ri-dashboard-line"></i>Обзор</button>
        <button v-for="item in groups" :key="item.title" :aria-current="item === group" @click="select(item.tabs[0])">
          <i :class="'ri-' + item.icon + '-line'"></i>{{ item.title }}
        </button>
      </nav>
      <section v-if="!section" class="admin-content">
        <div class="admin-metrics">
          <article v-for="[title, total, icon, caption, count] in metrics" :key="title" class="admin-card metric">
            <i :class="'ri-' + icon + '-line'"></i><small>{{ title }}</small><strong>{{ total }}</strong>
            <p>{{ caption }} <b>{{ count }}</b></p>
          </article>
        </div>
        <header><h2>Динамика проекта</h2><ChoiceMenu label="Период графиков" :value="String(days)"
          :options="[7, 30].map(n => ({ value: String(n), label: 'За ' + n + ' дней' }))" @choose="days = Number($event)" /></header>
        <div class="admin-charts">
          <AdminActivityChart :days="chartDays" />
          <AdminActivityChart :days="chartDays" catalog />
        </div>
        <div class="admin-charts">
          <article class="admin-card summary"><h3>Итоги партий</h3>
            <p>Победы добра <b>{{ data.outcomes.good || 0 }}</b></p>
            <p>Победы зла <b>{{ data.outcomes.evil || 0 }}</b></p>
          </article>
          <article class="admin-card summary"><h3>Сообщество</h3>
            <p>Лайки <b>{{ data.likes }}</b></p><p>В избранном <b>{{ data.favorites }}</b></p>
            <p>Комментарии <b>{{ data.resources.comments.total }}</b></p>
          </article>
          <article class="admin-card summary"><h3>Общение за столом</h3>
            <p v-for="key in ['messages', 'spectators', 'night']" :key="key">{{ data.resources[key].title }} <b>{{ data.resources[key].total }}</b></p>
          </article>
        </div>
      </section>
      <section v-else :key="section" class="admin-content admin-card registry">
        <header><h2>{{ group.title }}</h2>
          <RouterLink :to="editor()" class="admin-link primary" target="_blank" rel="noopener">Добавить <i class="ri-add-line"></i></RouterLink>
        </header>
        <div v-if="group.tabs.length > 1" class="admin-tabs">
          <button v-for="key in group.tabs" :key="key" :aria-current="section === key" @click="select(key)">
            {{ data.resources[key].title }}
          </button>
        </div>
        <div class="admin-tools">
          <input v-model="search" type="search" aria-label="Поиск записей" placeholder="Поиск по тексту или ID">
          <div v-for="key in resource.filters" :key="key" class="admin-filter"><span>{{ label(key) }}</span>
            <ChoiceMenu v-if="filterChoices(key)" :label="label(key)" :value="filters[key] || ''"
              :options="[{ value: '', label: 'Все' }, ...filterChoices(key).map(value => ({ value, label: display(key, value) }))]"
              @choose="filters[key] = $event" />
            <AdminRelation v-else-if="relations[key]" v-model="filters[key]" :resource="relations[key]"
              :label="label(key)" :label-field="data.resources[relations[key]].label" placeholder="Все" />
            <input v-else :aria-label="label(key)" v-model="filters[key]" :type="key.endsWith('_id') ? 'number' : 'text'" :placeholder="key.endsWith('_id') ? 'ID' : 'Значение'">
          </div>
          <label>Создано с<AdminDate v-model="from" :max="until" label="Начало периода" /></label>
          <label>По<AdminDate v-model="until" :min="from" label="Конец периода" /></label>
          <button @click="clearFilters">Сбросить</button>
        </div>
        <div class="admin-table-scroll">
          <table><thead><tr>
            <th v-for="key in resource.columns" :key="key" :aria-sort="sort === key ? (direction === 'asc' ? 'ascending' : 'descending') : undefined">
              <button @click="order(key)">{{ label(key) }} <i :class="sort === key ? (direction === 'asc' ? 'ri-arrow-up-line' : 'ri-arrow-down-line') : 'ri-expand-up-down-line'"></i></button>
            </th><th aria-label="Действия"></th>
          </tr></thead><tbody>
            <tr v-for="row in list?.data" :key="row.id">
              <td v-for="key in resource.columns" :key="key" :title="section === 'scripts' && key === 'creator_id' ? row.creator?.name : String(display(key, row[key]))">
                <RouterLink v-if="section === 'users' && key === 'name'" class="account-name"
                  :to="{ name: 'player-profile', params: { id: row.id } }" target="_blank" rel="noopener">{{ row.name }}</RouterLink>
                <RouterLink v-else-if="section === 'scripts' && key === 'creator_id' && row.creator"
                  class="account-name" :to="{ name: 'player-profile', params: { id: row.creator.id } }" target="_blank" rel="noopener">{{ row.creator.name }}</RouterLink>
                <RouterLink v-else-if="key === resource.label" :to="editor(row.id)" target="_blank" rel="noopener">{{ row[key] }}</RouterLink>
                <span v-else>{{ display(key, row[key]) }}</span>
              </td>
              <td><RouterLink v-if="section === 'users'" class="profile-action" title="Редактировать пользователя" aria-label="Редактировать пользователя"
                :to="editor(row.id)" target="_blank" rel="noopener"><i class="ri-pencil-line"></i></RouterLink>
                <button title="Удалить запись" aria-label="Удалить запись" @click="confirmDelete(row)"><i class="ri-delete-bin-line"></i></button></td>
            </tr>
          </tbody></table>
        </div>
        <p v-if="loading">Загрузка…</p>
        <p v-else-if="!list?.total && !error">Записей нет.</p>
        <footer v-if="list" class="admin-pagination">
          <small>{{ list.from || 0 }}–{{ list.to || 0 }} из {{ list.total }}</small>
          <ChoiceMenu label="Записей на странице" :value="String(size)"
            :options="[15, 30, 60].map(n => ({ value: String(n), label: 'По ' + n }))" @choose="size = Number($event)" />
          <template v-for="(n, i) in pages" :key="i">
            <span v-if="n === '…'">…</span>
            <button v-else :aria-current="page === n ? 'page' : undefined" @click="page = n">{{ n }}</button>
          </template>
        </footer>
      </section>
    </div>
    <dialog ref="dialog" aria-labelledby="admin-delete-title" @cancel="busy && $event.preventDefault()">
      <form @submit.prevent="remove">
        <h2 id="admin-delete-title">Удалить запись?</h2>
        <p v-if="deleting && resource">«{{ deleting[resource.label] }}» и связанные с записью данные могут быть удалены.</p>
        <p v-if="deleteError" role="alert">{{ deleteError }}</p>
        <footer><button type="button" :disabled="busy" @click="dialog.close()">Отмена</button><button class="danger" :disabled="busy">Удалить</button></footer>
      </form>
    </dialog>
  </main>
</template>

<style lang="scss" src="@/assets/scss/pages/admin.scss"></style>
