<script setup>
import { computed, ref } from 'vue'
import RoleArtworkEditor from './RoleArtworkEditor.vue'
import ChoiceMenu from './ChoiceMenu.vue'
import Token from './Token.vue'

const props = defineProps({
  roles: Array,
  teams: Object,
  catalog: Array,
  author: String,
  cover: String,
  coverError: String,
  canSave: Boolean,
  importScript: Function,
})
const emit = defineEmits(['update-role', 'export', 'save', 'remove', 'include', 'cover', 'clear-cover'])
const name = defineModel('name')
const description = defineModel('description')
const metadata = defineModel('metadata')
const rules = defineModel('rules')
const tab = ref('meta')
const browsing = ref(false)
const query = ref('')
const dragged = ref('')
const visibleRoles = computed(() => {
  const list = browsing.value ? props.catalog : props.roles
  const term = query.value.trim().toLocaleLowerCase('ru')
  return list.filter(role => (role.name + ' ' + role.code).toLocaleLowerCase('ru').includes(term))
})
const selected = computed(() => new Set(props.roles.map(role => role.code)))
function pick(role) {
  if (!selected.value.has(role.code)) emit('include', role)
  currentId.value = definition(role).id
  browsing.value = false
  query.value = ''
  tab.value = 'role'
}
function browse(value) {
  browsing.value = value
  query.value = ''
}
const dropTarget = ref('')
const dropAfter = ref(false)
const teamChoices = computed(() => Object.entries(props.teams).map(([value, team]) => ({ value, label: team.label })))
function startDrag(event, role) {
  dragged.value = role.id
  event.dataTransfer.effectAllowed = 'move'
  event.dataTransfer.setData('text/plain', role.id)
  event.dataTransfer.setDragImage(event.currentTarget.closest('.night-row'), 24, 20)
}
function endDrag() {
  dragged.value = ''
  dropTarget.value = ''
}
function hoverRow(event, role) {
  if (!dragged.value) return
  const rect = event.currentTarget.getBoundingClientRect()
  dropTarget.value = role.id
  dropAfter.value = event.clientY > rect.top + rect.height / 2
}
function reorder(target) {
  const item = nightRoles.value.find(role => role.id === dragged.value)
  if (item && target.id !== item.id) {
    const list = nightRoles.value.filter(role => role.id !== item.id)
    list.splice(list.indexOf(target) + Number(dropAfter.value), 0, item)
    list.filter(role => role.id === item.id || role[tab.value] > 0).forEach((role, i) => {
      if (role[tab.value] !== i + 1) update(role, { [tab.value]: i + 1 })
    })
  }
  endDrag()
}
const currentId = ref('')
const error = ref('')
const tabs = [
  ['meta', 'Сценарий'], ['role', 'Персонаж'], ['firstNight', 'Первая ночь'],
  ['otherNight', 'Другие ночи'],
]
const editingArtwork = ref(false)
const instructionsOpen = ref(false)
function definition(role) {
  return role.scriptEntry || role.definition
}
const current = computed(() => props.roles.map(definition).find(role => role?.id === currentId.value)
  || definition(props.roles[0] || {}))
const nightRoles = computed(() => props.roles.map(definition).filter(Boolean).sort((a, b) =>
  (Number(a[tab.value]) || Infinity) - (Number(b[tab.value]) || Infinity)))
function update(role, changes) {
  currentId.value = role.id
  emit('update-role', { ...role, ...changes, homebrew: true })
}
function addRole() {
  browse(false)
  const id = 'custom_' + Array.from(crypto.getRandomValues(new Uint32Array(3)), part => part.toString(16)).join('')
  update({ id, name: 'Новый персонаж', team: 'townsfolk', alignment: 'good', edition: 'custom' }, {})
  currentId.value = id
  tab.value = 'role'
}
function changeTeam(team) {
  update(current.value, { team, alignment: ['minion', 'demon'].includes(team) ? 'evil' : 'good' })
}
async function importFile(event) {
  const file = event.target.files[0]
  if (!file) return
  try {
    const data = JSON.parse(await file.text())
    if (!Array.isArray(data) || !data.some(entry => entry?.id !== '_meta')) throw new Error('В файле нет списка персонажей.')
    props.importScript(data)
    error.value = ''
  } catch (reason) {
    error.value = reason instanceof SyntaxError ? 'Не удалось прочитать JSON.' : reason.message
  }
  event.target.value = ''
}
</script>

<template>
  <section class="workshop">
    <header class="mast">
      <div><small>Мастерская сценариев</small><h1>{{ name || 'Новый сценарий' }}</h1></div>
      <div class="tools">
        <label class="file-action"><i class="ri-folder-open-line"></i> Открыть JSON
          <input type="file" accept=".json,application/json" @change="importFile">
        </label>
        <button :disabled="!roles.length" @click="emit('export')"><i class="ri-download-line"></i> Скачать</button>
        <button class="primary" :disabled="!canSave" :title="canSave ? '' : 'Добавь хотя бы одну роль каждой основной команды'" @click="emit('save')">Сохранить</button>
      </div>
    </header>
    <p v-if="error" role="alert">{{ error }}</p>
    <div class="desk">
    <section class="sheet">
    <nav aria-label="Раздел мастерской">
      <button v-for="[key, label] in tabs" :key="key" :aria-pressed="tab === key" @click="tab = key">{{ label }}</button>
    </nav>
    <div class="page-stack">
    <Transition name="workshop-page">
    <div :key="tab" class="paper">
    <template v-if="tab === 'meta'">
      <div class="edition" :style="cover ? { backgroundImage: 'url(' + JSON.stringify(cover) + ')' } : {}">
        <div><small>Издание</small><h2>{{ name || 'Новый сценарий' }}</h2><span>{{ author }}</span></div>
      </div>
      <div class="tools">
        <label class="file-action"><i class="ri-image-edit-line"></i> Обложка<input type="file" accept="image/jpeg,image/png,image/webp" @change="emit('cover', $event)"></label>
        <button v-if="cover" @click="emit('clear-cover')">Убрать обложку</button>
      </div>
      <p v-if="coverError" role="alert">{{ coverError }}</p>
      <label>Название сценария<input v-model="name" maxlength="100" placeholder="Название издания"></label>
      <label>Краткое описание<textarea v-model="description" maxlength="3000"></textarea></label>
      <label>Обзор сценария<textarea :value="metadata.overview" @input="metadata = { ...metadata, overview: $event.target.value }"></textarea></label>
    </template>
    <div v-else-if="!roles.length" class="empty">
      <i class="ri-quill-pen-line"></i><h2>Добавь первого персонажа</h2>
      <button @click="addRole">Создать персонажа</button>
    </div>
    <template v-else-if="tab === 'role'">
      <header class="identity">
        <div><small>{{ teams[current.team]?.label }}</small><h2>{{ current.name }}</h2></div>
        <button aria-label="Удалить из сценария" title="Удалить из сценария" @click="emit('remove', roles.find(role => definition(role).id === current.id)?.code)"><i class="ri-delete-bin-line"></i></button>
      </header>
      <div class="character-overview">
        <figure class="token-proof">
          <figcaption>Предпросмотр жетона</figcaption>
          <Token
            class="studio-preview"
            :image-src="Array.isArray(current.image) ? current.image[0] : current.image"
            :arc-label="current.name"
            :team="current.team"
            aria-label="Редактировать жетон"
            @click="editingArtwork = true"
          />
          <button type="button" class="edit-art" @click="editingArtwork = true">
            <i class="ri-brush-line" aria-hidden="true"></i> Редактировать
          </button>
        </figure>
        <div class="fields">
          <label>Название<input :value="current.name" required maxlength="100" @change="update(current, { name: $event.target.value.trim() || current.name })"></label>
          <div class="select-field">Команда
            <ChoiceMenu label="Команда" :value="current.team" :options="teamChoices" @choose="changeTeam" />
          </div>
          <label class="wide">Способность<textarea :value="current.ability" @input="update(current, { ability: $event.target.value })"></textarea></label>
        </div>
      </div>
      <div class="fields">
        <label v-for="[key, label] in [['reminders', 'Жетоны роли'], ['remindersGlobal', 'Общие жетоны']]" :key="key">
          {{ label }} · по одному на строку
          <textarea :key="current.id" :value="current[key]?.join('\n')" @change="update(current, { [key]: $event.target.value.split('\n').map(s => s.trim()).filter(Boolean) })"></textarea>
        </label>
        <label class="check"><input type="checkbox" :checked="current.setup" @change="update(current, { setup: $event.target.checked })"> Влияет на подготовку</label>
      </div>
      <label v-if="current.id === 'bootlegger'">Правила контрабандиста · по одному на строку
        <textarea :value="rules.join('\n')" @input="rules = $event.target.value.split('\n')"></textarea>
      </label>
      <section class="night-instructions">
        <button class="disclosure" :aria-expanded="instructionsOpen" aria-controls="night-fields" @click="instructionsOpen = !instructionsOpen">
          <i class="ri-moon-line"></i><strong>Инструкции рассказчику</strong><i class="ri-arrow-down-s-line"></i>
        </button>
        <div id="night-fields" class="fold" :class="{ open: instructionsOpen }" :inert="!instructionsOpen">
          <div><div class="fields">
            <label v-for="[key, label] in tabs.slice(2)" :key="key">{{ label }}
              <textarea :value="current[key + 'Reminder']" @input="update(current, { [key + 'Reminder']: $event.target.value })"></textarea>
            </label>
          </div></div>
        </div>
      </section>
      <Teleport to="body">
        <RoleArtworkEditor v-if="editingArtwork" :key="current.id" :role="current"
          @close="editingArtwork = false" @apply="changes => { update(current, changes); editingArtwork = false }" />
      </Teleport>
    </template>
    <template v-else>
      <h2>{{ tab === 'firstNight' ? 'Первая ночь' : 'Другие ночи' }}</h2>
      <p>Перетаскивай строки или укажи порядок пробуждения. Ноль означает, что роль спит.</p>
      <TransitionGroup name="night-order" tag="div" class="night-order">
      <div v-for="role in nightRoles" :key="role.id" class="night-row"
        :class="{ moving: dragged === role.id, before: dropTarget === role.id && !dropAfter, after: dropTarget === role.id && dropAfter }"
        @dragover.prevent="hoverRow($event, role)" @drop.prevent="reorder(role)">
        <strong><span class="drag-handle" draggable="true" title="Перетащить" @dragstart="startDrag($event, role)" @dragend="endDrag"><i class="ri-draggable"></i></span>{{ role.name }}</strong>
        <input type="number" min="0" step="any" :aria-label="'Порядок пробуждения: ' + role.name" :value="role[tab] || 0" @change="update(role, { [tab]: Math.max(0, Number($event.target.value)) })">
        <input :aria-label="'Подсказка: ' + role.name" placeholder="Подсказка рассказчику" :value="role[tab + 'Reminder']" @change="update(role, { [tab + 'Reminder']: $event.target.value })">
      </div>
      </TransitionGroup>
    </template>
    </div>
    </Transition>
    </div>
    </section>
    <aside class="roster">
      <header><h2>{{ browsing ? 'Каталог ролей' : 'Персонажи' }}</h2><small>{{ visibleRoles.length }}</small></header>
      <div class="tools">
        <button @click="addRole"><i class="ri-add-line"></i> Создать</button>
        <button :aria-pressed="browsing" @click="browse(!browsing)"><i :class="browsing ? 'ri-arrow-left-line' : 'ri-book-open-line'"></i> {{ browsing ? 'К составу' : 'Из каталога' }}</button>
      </div>
      <input v-model="query" type="search" aria-label="Поиск персонажа" placeholder="Найти персонажа">
      <div class="roster-list">
        <section v-for="(team, key) in teams" :key="key">
          <template v-if="visibleRoles.some(role => role.team === key)">
            <h3>{{ team.label }}</h3>
            <button v-for="role in visibleRoles.filter(role => role.team === key)" :key="role.code" class="roster-role"
              :aria-pressed="!browsing && current?.id === definition(role).id" @click="pick(role)">
              <img v-if="role.image" :src="role.image" alt="" loading="lazy"><i v-else class="ri-user-line"></i>
              <span>{{ role.name }}</span><i v-if="browsing" :class="selected.has(role.code) ? 'ri-check-line' : 'ri-add-line'"></i>
            </button>
          </template>
        </section>
        <p v-if="!visibleRoles.length">{{ query ? 'Персонажи не найдены.' : 'Создай персонажа или выбери роль из каталога.' }}</p>
      </div>
    </aside>
    </div>
  </section>
</template>

<style scoped lang="scss" src="@/assets/scss/components/script-workshop.scss"></style>
