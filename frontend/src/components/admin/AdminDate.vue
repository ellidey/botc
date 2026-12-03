<script setup>
import { onMounted, onBeforeUnmount, ref, watch } from 'vue'
import flatpickr from 'flatpickr'
import { Russian } from 'flatpickr/dist/l10n/ru'
import 'flatpickr/dist/flatpickr.css'

const model = defineModel()
const props = defineProps({ min: String, max: String, label: String })
const input = ref(null)
let calendar
onMounted(() => {
  calendar = flatpickr(input.value, {
    locale: Russian,
    defaultDate: model.value || undefined,
    minDate: props.min || undefined,
    maxDate: props.max || undefined,
    dateFormat: 'Y-m-d',
    altInput: true,
    altFormat: 'd.m.Y',
    monthSelectorType: 'static',
    disableMobile: true,
    onChange: (_, date) => { model.value = date },
  })
  calendar.altInput.setAttribute('aria-label', props.label)
  calendar.calendarContainer.classList.add('admin-calendar')
})
watch(model, value => calendar?.setDate(value || '', false))
watch(() => props.min, value => calendar?.set('minDate', value || undefined))
watch(() => props.max, value => calendar?.set('maxDate', value || undefined))
onBeforeUnmount(() => calendar?.destroy())
</script>

<template>
  <div class="admin-date">
    <input ref="input" placeholder="Выбрать дату">
    <button v-if="model" type="button" :aria-label="'Очистить: ' + label" @click="model = ''">×</button>
  </div>
</template>
