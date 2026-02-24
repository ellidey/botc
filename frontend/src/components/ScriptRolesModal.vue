<script setup>
import { computed, onBeforeUnmount, onMounted } from 'vue'
import Token from '@/components/Token.vue'

const props = defineProps({
  scriptName: {
    type: String,
    default: 'Сценарий',
  },
  scriptColor: {
    type: String,
    default: '',
  },
  roles: {
    type: Array,
    default: () => [],
  },
})

const emit = defineEmits(['close'])

const roleGroups = [
  { team: 'townsfolk', title: 'Горожане' },
  { team: 'outsider', title: 'Изгои' },
  { team: 'minion', title: 'Приспешники' },
  { team: 'demon', title: 'Демоны' },
]

const groupedRoles = computed(() =>
  roleGroups
    .map((group) => ({
      ...group,
      roles: props.roles.filter((role) => String(role?.team ?? '') === group.team),
    }))
    .filter((group) => group.roles.length > 0),
)

const scriptNameStyle = computed(() => {
  const color = String(props.scriptColor ?? '').trim()
  if (!color) {
    return undefined
  }

  return {
    '--script-title-gradient': `linear-gradient(92deg, var(--color-text) 0%, ${color} 100%)`,
  }
})

function closeModal() {
  emit('close')
}

function handleEscape(event) {
  if (event.key === 'Escape') {
    closeModal()
  }
}

onMounted(() => {
  window.addEventListener('keydown', handleEscape)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleEscape)
})
</script>

<template>
  <div class="script-roles-modal-backdrop" @click.self="closeModal">
    <section class="script-roles-modal" role="dialog" aria-modal="true" :aria-label="`Роли сценария ${scriptName}`">
      <header class="script-roles-modal-header">
        <h3>
          Роли сценария:
          <span class="script-roles-modal-script-name" :style="scriptNameStyle">{{ scriptName }}</span>
        </h3>
        <button type="button" class="script-roles-modal-close" aria-label="Закрыть список ролей" @click="closeModal">
          <i class="ri-close-line" aria-hidden="true"></i>
        </button>
      </header>

      <div class="script-roles-modal-body">
        <p v-if="groupedRoles.length === 0" class="script-roles-empty">Для этого сценария роли пока не загружены.</p>

        <section
          v-for="group in groupedRoles"
          :key="group.team"
          class="script-role-group"
          :class="`is-${group.team}`"
          :aria-label="group.title"
        >
          <h4>{{ group.title }}</h4>

          <ul class="script-role-list">
            <li v-for="role in group.roles" :key="role.id" class="script-role-item">
              <div class="script-role-token">
                <Token
                  :team="role.team"
                  :aria-label="role.name"
                  :image-src="role.image"
                  :arc-label="role.name"
                />
              </div>

              <div class="script-role-meta">
                <strong>{{ role.name }}</strong>
                <p>{{ role.ability || 'Описание отсутствует.' }}</p>
              </div>
            </li>
          </ul>
        </section>
      </div>
    </section>
  </div>
</template>

<style scoped lang="scss" src="@/assets/scss/components/script-roles-modal.scss"></style>
