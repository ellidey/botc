<script setup>
import { onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { storeToRefs } from 'pinia'
import { useThemeStore } from '@/stores/theme'

const emit = defineEmits(['close'])
const themeStore = useThemeStore()
const { themes, activeThemeId } = storeToRefs(themeStore)

const activeTab = ref('general')

const settings = reactive({
  chatTimestamps: true,
  chatSound: false,
  chatCompact: false,
})

function closeModal() {
  emit('close')
}

function selectTheme(themeId) {
  themeStore.setTheme(themeId)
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
  <div class="settings-modal-backdrop" @click.self="closeModal">
    <section class="settings-modal" role="dialog" aria-modal="true" aria-label="Настройки">
      <header class="settings-modal-header">
        <h3>Настройки</h3>
        <div class="settings-tabs" role="tablist" aria-label="Вкладки настроек">
          <button
            class="settings-tab"
            type="button"
            role="tab"
            :class="{ 'is-active': activeTab === 'general' }"
            :aria-selected="activeTab === 'general'"
            @click="activeTab = 'general'"
          >
            Общие
          </button>
          <button
            class="settings-tab"
            type="button"
            role="tab"
            :class="{ 'is-active': activeTab === 'chat' }"
            :aria-selected="activeTab === 'chat'"
            @click="activeTab = 'chat'"
          >
            Чат
          </button>
          <button
            class="settings-tab"
            type="button"
            role="tab"
            :class="{ 'is-active': activeTab === 'hotkeys' }"
            :aria-selected="activeTab === 'hotkeys'"
            @click="activeTab = 'hotkeys'"
          >
            Горячие клавиши
          </button>
        </div>

        <button type="button" class="settings-modal-close" aria-label="Закрыть настройки" @click="closeModal">
          <i class="ri-close-line" aria-hidden="true"></i>
        </button>
      </header>

      <div class="settings-modal-body">
        <section v-if="activeTab === 'general'" class="settings-pane">
          <div class="settings-theme-block">
            <p class="settings-theme-title">Тема интерфейса</p>
            <ul class="settings-theme-list" role="radiogroup" aria-label="Выбор темы интерфейса">
              <li v-for="theme in themes" :key="theme.id">
                <button
                  class="settings-theme-option"
                  type="button"
                  role="radio"
                  :class="{ 'is-active': activeThemeId === theme.id }"
                  :aria-checked="activeThemeId === theme.id"
                  @click="selectTheme(theme.id)"
                >
                  <span class="theme-palette" aria-hidden="true">
                    <span
                      v-for="(color, index) in theme.preview"
                      :key="`${theme.id}-${index}`"
                      class="theme-swatch"
                      :style="{ backgroundColor: color }"
                    ></span>
                  </span>

                  <span class="theme-meta">
                    <strong>{{ theme.name }}</strong>
                  </span>

                  <i v-if="activeThemeId === theme.id" class="ri-check-line" aria-hidden="true"></i>
                </button>
              </li>
            </ul>
          </div>
        </section>

        <section v-else-if="activeTab === 'chat'" class="settings-pane">
          <label class="settings-check">
            <input v-model="settings.chatTimestamps" type="checkbox" />
            <span>Показывать время сообщений</span>
          </label>

          <label class="settings-check">
            <input v-model="settings.chatSound" type="checkbox" />
            <span>Звуковые уведомления</span>
          </label>

          <label class="settings-check">
            <input v-model="settings.chatCompact" type="checkbox" />
            <span>Компактный режим сообщений</span>
          </label>
        </section>

        <section v-else class="settings-pane">
          <ul class="hotkeys-list">
            <li>
              <span>Открыть меню</span>
              <kbd>M</kbd>
            </li>
            <li>
              <span>Открыть чат</span>
              <kbd>C</kbd>
            </li>
            <li>
              <span>Открыть голос</span>
              <kbd>V</kbd>
            </li>
            <li>
              <span>Открыть блефы</span>
              <kbd>B</kbd>
            </li>
            <li>
              <span>Закрыть активное окно</span>
              <kbd>Esc</kbd>
            </li>
          </ul>
        </section>
      </div>
    </section>
  </div>
</template>

<style scoped lang="scss" src="@/assets/scss/components/settings-modal.scss"></style>
