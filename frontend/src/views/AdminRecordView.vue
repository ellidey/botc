<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import api from '@/lib/api'
import AdminImage from '@/components/admin/AdminImage.vue'
import AdminJson from '@/components/admin/AdminJson.vue'
import AdminColor from '@/components/admin/AdminColor.vue'
import AdminUserAccess from '@/components/admin/AdminUserAccess.vue'
import ChoiceMenu from '@/components/ChoiceMenu.vue'
import AdminRelation from '@/components/admin/AdminRelation.vue'
import { names, options, relations } from '@/components/admin/fields'

const route = useRoute()
const router = useRouter()
const section = route.params.resource
const id = route.params.record === 'new' ? null : route.params.record
const url = '/admin/resources/' + section
const data = ref(null)
const resource = computed(() => data.value?.resources[section])
const form = ref({})
const ready = ref(false)
const busy = ref(false)
const error = ref('')
const fields = computed(() => Object.entries(resource.value?.fields || {}).map(([key, rule]) => ({
  key, label: names[key], choices: rule.match(/(?:^|\|)in:([^|]+)/)?.[1].split(','),
  json: rule.includes('|array'), boolean: rule.includes('|boolean'),
  type: key === 'password' ? 'password' : key === 'email' ? 'email' : /\|(integer|numeric)/.test(rule) ? 'number' : 'text',
  long: ['description', 'body', 'text', 'change_note', 'first_night_reminder', 'other_night_reminder'].includes(key),
  required: rule.startsWith('required') && !(key === 'password' && id),
})))

onMounted(async () => {
  try {
    data.value = (await api.get('/admin/overview')).data
    if (!resource.value) throw new Error('Раздел не найден.')
    const values = id ? (await api.get(url + '/' + id)).data : {}
    for (const field of fields.value) {
      const value = values[field.key]
      form.value[field.key] = field.json && value != null ? JSON.stringify(value, null, 2)
        : value ?? (field.boolean ? false : field.choices?.[0] ?? '')
    }
    ready.value = true
  } catch (e) { error.value = e.response?.data?.message || e.message }
})

async function save() {
  if (busy.value) return
  busy.value = true
  error.value = ''
  try {
    const payload = {}
    const uploads = new FormData()
    for (const field of fields.value) {
      const value = form.value[field.key]
      if (id && field.key === 'password' && !value) continue
      if (value instanceof File) {
        uploads.append('artwork[' + field.key + ']', value)
        continue
      }
      if (field.json && value) {
        try { payload[field.key] = JSON.parse(value) }
        catch { throw new Error('Проверьте JSON в поле «' + field.label + '».') }
      } else payload[field.key] = value === '' ? null : value
    }
    const path = id ? url + '/' + id : url
    if ([...uploads.keys()].length) {
      uploads.append('attributes_json', JSON.stringify(payload))
      if (id) uploads.append('_method', 'PUT')
      await api.post(path, uploads)
    } else {
      await api.request({ method: id ? 'put' : 'post', url: path, data: payload })
    }
    await router.replace({ name: 'admin', query: { section } })
  } catch (e) {
    error.value = Object.values(e.response?.data?.errors || {}).flat().join(' ') || e.response?.data?.message || e.message
  } finally { busy.value = false }
}
</script>

<template>
  <main class="admin-page admin-editor">
    <RouterLink class="admin-back" :to="{ name: 'admin', query: { section } }">← {{ resource?.title || 'Управление' }}</RouterLink>
    <h1>{{ id ? 'Редактирование записи #' + id : 'Новая запись' }}</h1>
    <p v-if="error" role="alert">{{ error }}</p>
    <p v-if="!ready && !error">Загрузка…</p>
    <AdminUserAccess v-if="ready && section === 'users' && id" :id="id" />
    <form v-if="ready" class="admin-card editor-form" @submit.prevent="save">
      <fieldset :disabled="busy">
          <div class="admin-field" :class="{ wide: field.long || field.json, 'boolean-field': field.boolean }" v-for="field in fields" :key="field.key">
            <label :for="'field-' + field.key">{{ field.label }}{{ field.json ? ' (JSON)' : '' }}</label>
            <AdminRelation v-if="relations[field.key]" v-model="form[field.key]" :resource="relations[field.key]"
              :input-id="'field-' + field.key" :label="field.label" :label-field="data.resources[relations[field.key]].label" :required="field.required" />
            <ChoiceMenu v-else-if="field.choices" :label="field.label" :value="form[field.key]"
              :options="field.choices.map(value => ({ value, label: options[value] || value }))" @choose="form[field.key] = $event" />
            <AdminImage v-else-if="['image', 'image_good', 'image_evil', 'avatar', 'cover_image'].includes(field.key)"
              v-model="form[field.key]" :label="field.label" />
            <AdminColor v-else-if="field.key === 'color'" v-model="form[field.key]" />
            <AdminJson v-else-if="field.json" v-model="form[field.key]" :label="field.label" />
            <input :id="'field-' + field.key" v-else-if="field.boolean" v-model="form[field.key]" type="checkbox">
            <textarea :id="'field-' + field.key" v-else-if="field.long" v-model="form[field.key]" :required="field.required" rows="4"></textarea>
            <input :id="'field-' + field.key" v-else v-model="form[field.key]" :type="field.type" :required="field.required" step="any"
              :placeholder="field.key === 'password' && id ? 'Оставьте пустым, чтобы сохранить пароль' : ''">
          </div>
      </fieldset>
      <footer><button class="primary" :disabled="busy">{{ busy ? 'Сохранение…' : 'Сохранить' }}</button></footer>
    </form>
  </main>
</template>

<style lang="scss" src="@/assets/scss/pages/admin.scss"></style>
