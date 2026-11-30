<script setup>
import { computed, ref, watch } from 'vue'
import goodTokenImage from '@/assets/image/good.webp'
import evilTokenImage from '@/assets/image/evil.webp'

const props = defineProps({
  visible: { type: Boolean, default: false },
  seatId: { type: Number, default: null },
  allRoles: { type: Array, default: () => [] },
  tableRoles: { type: Array, default: () => [] },
  activeNpcs: { type: Array, default: () => [] },
  tokens: { type: Array, default: () => [] },
  usedTokens: { type: Array, default: () => [] },
  submitting: { type: Boolean, default: false },
})

const emit = defineEmits(['close', 'save'])
const selected = ref([])
const activeTab = ref('matching')
const customLabelSelected = ref(false)
const customLabel = ref('')

function normalizeToken(value, index = 0) {
  if (typeof value === 'string') {
    const label = value.trim()
    return label ? { id: `legacy:${label}`, label, role_id: null } : null
  }
  if (!value || typeof value !== 'object') return null
  const label = String(value.label ?? '').trim()
  if (!label) return null
  const roleId = String(value.role_id ?? '').trim() || null
  const ownerId = roleId ?? `custom:${label}`
  const id = String(value.id ?? '').trim() || `${ownerId}:${index}`
  return { id, label, role_id: roleId }
}

const currentTokenIds = computed(() => new Set(props.tokens
  .map((token, index) => normalizeToken(token, index)?.id)
  .filter(Boolean)))
const legacyCurrentLabels = computed(() => new Set(props.tokens
  .filter((token) => typeof token === 'string')
  .map((token) => token.trim())
  .filter(Boolean)))

function isTokenUsed(token) {
  return currentTokenIds.value.has(token.id) || legacyCurrentLabels.value.has(token.label)
}

function isTokenOnAnotherSeat(token) {
  if (token.id === 'global:good' || token.id === 'global:evil' || ['добро', 'зло'].includes(token.label.trim().toLocaleLowerCase('ru'))) {
    return false
  }

  return props.usedTokens.some((value, index) => {
    const placedToken = normalizeToken(value, index)
    if (!placedToken || currentTokenIds.value.has(placedToken.id)) return false
    if (placedToken.id === token.id) return true
    return placedToken.id.startsWith('legacy:')
      && placedToken.label === token.label
      && !legacyCurrentLabels.value.has(placedToken.label)
  })
}

function normalizedReminders(role) {
  const values = [
    ...(Array.isArray(role?.reminders) ? role.reminders : []),
    ...(Array.isArray(role?.remindersGlobal) ? role.remindersGlobal : []),
    ...(Array.isArray(role?.reminders_global) ? role.reminders_global : []),
  ]
  return values.map((value) => String(value ?? '').trim()).filter(Boolean)
}

const roleGroups = computed(() => (Array.isArray(props.allRoles) ? props.allRoles : [])
  .map((role) => ({
    id: String(role?.id ?? ''),
    name: String(role?.name ?? '').trim(),
    team: String(role?.team ?? '').trim(),
    image: String(role?.image ?? '').trim(),
    tokens: normalizedReminders(role),
  }))
  .filter((role) => role.name && role.tokens.length))

const matchingRoleGroups = computed(() => {
  const activeRoles = Array.isArray(props.tableRoles) ? props.tableRoles : []
  const activeNpcNames = new Set((Array.isArray(props.activeNpcs) ? props.activeNpcs : [])
    .map((npc) => String(npc?.name ?? '').trim().toLocaleLowerCase('ru'))
    .filter(Boolean))
  const activeNpcIds = new Set((Array.isArray(props.activeNpcs) ? props.activeNpcs : [])
    .map((npc) => String(npc?.id ?? '').trim())
    .filter(Boolean))
  const matchingNpcRoles = roleGroups.value.filter((role) => role.team === 'fabled'
    && (activeNpcNames.has(role.name.toLocaleLowerCase('ru')) || activeNpcIds.has(role.id)))
  const byId = new Map()
  ;[...activeRoles, ...matchingNpcRoles].forEach((role) => {
    if (!role || typeof role !== 'object') return
    const id = String(role.id ?? role.code ?? role.name ?? '').trim()
    const name = String(role.name ?? '').trim()
    const tokens = normalizedReminders(role)
    if (!id || !name || !tokens.length) return
    byId.set(id, {
      id,
      name,
      team: String(role.team ?? '').trim(),
      image: String(role.image ?? '').trim(),
      tokens,
    })
  })
  return [...byId.values()]
})

const visibleRoleGroups = computed(() => activeTab.value === 'matching' ? matchingRoleGroups.value : roleGroups.value)
const customLabelAlreadyUsed = computed(() => {
  const label = customLabel.value.trim()
  return currentTokenIds.value.has(`custom:${label.toLocaleLowerCase('ru')}`) || legacyCurrentLabels.value.has(label)
})
const visibleTokens = computed(() => {
  const tokens = [
    { id: 'global:good', role_id: null, label: 'Добро', team: 'townsfolk', image: goodTokenImage, owner: 'Добро' },
    { id: 'global:evil', role_id: null, label: 'Зло', team: 'demon', image: evilTokenImage, owner: 'Зло' },
    { id: 'custom-label', label: 'Пользовательская метка', team: '', image: '', owner: '' },
    ...visibleRoleGroups.value.flatMap((role) => role.tokens.map((label, index) => ({
      id: `${role.id}:${index}:${label}`,
      role_id: role.id,
      label,
      team: role.team,
      image: role.image,
      owner: role.name,
    }))),
  ]
  const seenIds = new Set()
  return tokens.filter((token) => {
    if (seenIds.has(token.id)) return false
    seenIds.add(token.id)
    return true
  })
})

watch(() => [props.visible, JSON.stringify(props.tokens)], () => {
  selected.value = Array.isArray(props.tokens) ? props.tokens.map(normalizeToken).filter(Boolean) : []
  activeTab.value = 'matching'
  customLabelSelected.value = false
  customLabel.value = ''
}, { immediate: true })

function addToken(token) {
  const normalizedToken = normalizeToken(token)
  if (
    props.submitting
    || !normalizedToken
    || selected.value.some((selectedToken) => selectedToken.id === normalizedToken.id)
    || isTokenUsed(normalizedToken)
  ) return
  emit('save', [...selected.value, normalizedToken])
}

function addCustomToken() {
  const label = customLabel.value.trim().slice(0, 60)
  if (!label) return
  addToken({ id: `custom:${label.toLocaleLowerCase('ru')}`, label, role_id: null })
}
</script>

<template>
  <Teleport to="body">
    <Transition name="reminder-modal">
      <div v-if="visible" class="reminder-modal-backdrop" @click.self="emit('close')">
      <section class="reminder-modal" role="dialog" aria-modal="true" aria-labelledby="reminder-modal-title">
        <header class="reminder-modal-header">
          <div>
            <span class="reminder-modal-eyebrow">Гримуар · место {{ seatId }}</span>
            <h2 id="reminder-modal-title">Добавить жетон</h2>
            <p>Выберите напоминание, которое появится на столе.</p>
          </div>
          <button class="reminder-modal-close" type="button" aria-label="Закрыть" @click="emit('close')"><i class="ri-close-line" /></button>
        </header>

        <nav class="reminder-modal-tabs ui-tabs" role="tablist" aria-label="Каталог напоминаний">
          <button
            type="button"
            class="ui-tab"
            :class="{ 'is-active': activeTab === 'matching' }"
            role="tab"
            :aria-selected="activeTab === 'matching'"
            @click="activeTab = 'matching'"
          >Соответствующие</button>
          <button
            type="button"
            class="ui-tab"
            :class="{ 'is-active': activeTab === 'all' }"
            role="tab"
            :aria-selected="activeTab === 'all'"
            @click="activeTab = 'all'"
          >Другие напоминания</button>
        </nav>

        <Transition name="reminder-catalog" mode="out-in">
          <div :key="activeTab" class="reminder-modal-catalog" role="tabpanel">
          <div class="reminder-modal-token-grid">
            <button
              v-for="token in visibleTokens"
              :key="token.id"
              type="button"
              class="reminder-disc"
              :class="[
                `team-${token.team}`,
                {
                  'is-active': token.label === 'Пользовательская метка' && customLabelSelected,
                  'is-used': token.label !== 'Пользовательская метка' && isTokenUsed(token),
                  'is-on-another-seat': token.label !== 'Пользовательская метка' && isTokenOnAnotherSeat(token),
                },
              ]"
              :style="{
                '--reminder-token-image': 'var(--image-reminder-token)',
                '--reminder-role-image': token.image
                  ? `url('${token.image}')`
                  : token.label === 'Пользовательская метка' ? 'var(--image-other-reminder)' : 'none',
              }"
              :title="isTokenOnAnotherSeat(token) ? `${token.label} · переместится с другого места` : token.owner ? `${token.label} · ${token.owner}` : token.label"
              :disabled="submitting || (token.label !== 'Пользовательская метка' && isTokenUsed(token))"
              :aria-label="token.owner ? `${token.label}, роль ${token.owner}` : token.label"
              @click="token.label === 'Пользовательская метка' ? (customLabelSelected = true) : addToken(token)"
            >
              <span v-if="token.image || token.label === 'Пользовательская метка'" class="reminder-disc-role-icon" aria-hidden="true" />
              <i v-else class="reminder-disc-default-icon ri-price-tag-3-line" aria-hidden="true" />
              <svg class="reminder-disc-label-arc" viewBox="0 0 100 116" aria-hidden="true">
                <path :id="`reminder-label-${token.id.replace(/[^a-zA-Z0-9_-]/g, '-')}`" d="M -4 0 A 1 1 0 0 0 102 0" fill="none" />
                <text :class="{ 'is-long': token.label.length > 12, 'is-very-long': token.label.length > 16 }">
                  <textPath :href="`#reminder-label-${token.id.replace(/[^a-zA-Z0-9_-]/g, '-')}`" startOffset="50%">{{ token.label }}</textPath>
                </text>
              </svg>
            </button>
          </div>
          <form v-if="customLabelSelected" class="reminder-custom-form" @submit.prevent="addCustomToken">
            <label for="reminder-custom-label">Текст пользовательской метки</label>
            <div class="reminder-custom-input-row">
              <input
                id="reminder-custom-label"
                v-model="customLabel"
                maxlength="60"
                placeholder="Введите текст"
                autofocus
              />
              <button type="submit" :disabled="submitting || !customLabel.trim() || customLabelAlreadyUsed">
                Добавить
              </button>
            </div>
            <p v-if="customLabelAlreadyUsed" class="reminder-modal-empty">Такой жетон уже есть на столе.</p>
          </form>
          <p v-if="activeTab === 'all' && visibleRoleGroups.length === 0" class="reminder-modal-empty">
            В выбранном наборе нет дополнительных жетонов напоминаний.
          </p>
          </div>
        </Transition>
      </section>
      </div>
    </Transition>
  </Teleport>
</template>

<style scoped lang="scss" src="@/assets/scss/components/reminder-tokens-modal.scss"></style>
