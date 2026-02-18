<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue'

const props = defineProps({
  open: {
    type: Boolean,
    default: false,
  },
  tabs: {
    type: Array,
    default: () => [],
  },
  activeTab: {
    type: String,
    default: '',
  },
  messages: {
    type: Array,
    default: () => [],
  },
  draft: {
    type: String,
    default: '',
  },
  inputPlaceholder: {
    type: String,
    default: '',
  },
  showInput: {
    type: Boolean,
    default: true,
  },
})

const emit = defineEmits(['toggle', 'select-tab', 'update:draft', 'send-message'])

const chatListElement = ref(null)
const chatTabsElement = ref(null)
const canSendMessage = computed(() => props.draft.trim().length > 0)

function scrollChatToBottom() {
  const element = chatListElement.value
  if (!element) return
  element.scrollTop = element.scrollHeight
}

function scrollChatTabs(direction) {
  const element = chatTabsElement.value
  if (!element) return

  const step = 140
  element.scrollBy({
    left: direction * step,
    behavior: 'smooth',
  })
}

function handleChatTabsWheel(event) {
  const element = chatTabsElement.value
  if (!element) return

  const delta = Math.abs(event.deltaX) > Math.abs(event.deltaY) ? event.deltaX : event.deltaY
  if (!delta) return

  element.scrollBy({
    left: delta,
    behavior: 'smooth',
  })
}

function handleDraftInput(event) {
  emit('update:draft', event.target.value)
}

watch(
  () => props.activeTab,
  () => {
    nextTick(() => {
      scrollChatToBottom()
    })
  },
)

watch(
  () => props.messages.length,
  () => {
    nextTick(() => {
      scrollChatToBottom()
    })
  },
)

onMounted(() => {
  nextTick(() => {
    scrollChatToBottom()
  })
})
</script>

<template>
  <section class="side-spoiler chat-spoiler" :class="{ 'is-open': open }">
    <button class="spoiler-head spoiler-head-button" type="button" @click="$emit('toggle')">
      <h2 class="spoiler-title">
        <i class="ri-chat-1-line" aria-hidden="true"></i>
        Чат
      </h2>
    </button>

    <div class="spoiler-body">
      <div class="chat-window">
        <div class="chat-tabs-wrap">
          <button
            class="chat-tabs-scroll"
            type="button"
            aria-label="Прокрутить вкладки влево"
            @click="scrollChatTabs(-1)"
          >
            <i class="ri-arrow-left-s-line" aria-hidden="true"></i>
          </button>

          <div
            ref="chatTabsElement"
            class="chat-tabs"
            role="tablist"
            aria-label="Вкладки чата"
            @wheel.prevent="handleChatTabsWheel"
          >
            <button
              v-for="tab in tabs"
              :key="tab.id"
              class="chat-tab"
              type="button"
              :class="{ active: activeTab === tab.id }"
              @click="$emit('select-tab', tab.id)"
            >
              {{ tab.label }}
            </button>
          </div>

          <button
            class="chat-tabs-scroll"
            type="button"
            aria-label="Прокрутить вкладки вправо"
            @click="scrollChatTabs(1)"
          >
            <i class="ri-arrow-right-s-line" aria-hidden="true"></i>
          </button>
        </div>

        <div ref="chatListElement" class="chat-list">
          <p v-for="message in messages" :key="message.id" class="chat-message" :class="`is-${message.tone}`">
            <span class="chat-meta">
              <span class="chat-author">{{ message.author }}</span>
              <time class="chat-time">{{ message.time }}</time>
            </span>
            <span class="chat-text">{{ message.text }}</span>
          </p>
        </div>

        <form v-if="showInput" class="chat-input-wrap" @submit.prevent="$emit('send-message')">
          <input
            class="chat-input"
            type="text"
            :value="draft"
            :placeholder="inputPlaceholder"
            @input="handleDraftInput"
          />
          <button class="chat-send-button" type="submit" :disabled="!canSendMessage">
            <i class="ri-send-plane-2-line" aria-hidden="true"></i>
            Отправить
          </button>
        </form>
      </div>
    </div>
  </section>
</template>

<style scoped lang="scss">
.side-spoiler {
  position: relative;
  width: 100%;
  min-height: 50px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-m);
  background: rgba(17, 22, 29, 0.96);
  box-shadow: var(--shadow-soft);
  overflow: hidden;
  z-index: 70;
  display: flex;
  flex-direction: column;
}

.chat-spoiler {
  flex: 0 0 auto;
  height: var(--chat-spoiler-height, 400px);
  max-height: var(--chat-spoiler-height, 400px);
  min-height: 50px;
}

.spoiler-head {
  min-height: 50px;
  padding: 9px 8px;
  border-bottom: 1px solid var(--color-border);
  display: flex;
  align-items: center;
  justify-content: flex-start;
  gap: 8px;
}

.spoiler-head-button {
  width: 100%;
  border: 0;
  background: transparent;
  color: var(--color-text);
  text-align: left;
  cursor: pointer;
  transition: background-color 0.22s ease;

  &:hover {
    background: rgba(255, 255, 255, 0.02);
  }

  &:focus-visible {
    outline: 1px solid rgba(106, 167, 255, 0.7);
    outline-offset: -1px;
  }
}

.spoiler-title {
  margin: 0;
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-size: 14px;
  font-weight: 600;
  white-space: nowrap;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  transition: opacity 0.26s ease, transform 0.32s ease;

  i {
    color: var(--color-accent);
  }
}

.spoiler-body {
  flex: 1;
  min-height: 0;
  overflow: hidden;
  padding: 8px;
  opacity: 1;
  transform: translateX(0);
  max-height: calc(var(--chat-spoiler-height, 400px) - 50px);
  transition:
    max-height 0.34s cubic-bezier(0.22, 1, 0.36, 1),
    opacity 0.26s ease,
    transform 0.34s cubic-bezier(0.22, 1, 0.36, 1),
    padding 0.26s ease;
}

.chat-spoiler:not(.is-open) .spoiler-body {
  max-height: 0;
  padding-top: 0;
  padding-bottom: 0;
  opacity: 0;
  transform: translateY(-6px);
  pointer-events: none;
  overflow: hidden;
}

.chat-spoiler:not(.is-open) .spoiler-head {
  border-bottom-color: transparent;
}

.chat-spoiler:not(.is-open) {
  height: 50px;
  max-height: 50px;
}

.chat-window {
  height: 100%;
  min-height: 0;
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.chat-tabs-wrap {
  flex: 0 0 auto;
  display: grid;
  grid-template-columns: 30px 1fr 30px;
  align-items: center;
  gap: 6px;
}

.chat-tabs-scroll {
  margin-bottom: 2px;
  width: 30px;
  height: 30px;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: rgba(255, 255, 255, 0.02);
  color: var(--color-text-muted);
  display: inline-flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: border-color 0.2s ease, color 0.2s ease, background-color 0.2s ease;

  &:hover {
    color: var(--color-text);
    border-color: rgba(106, 167, 255, 0.52);
    background: rgba(106, 167, 255, 0.08);
  }
}

.chat-tabs {
  flex: 0 0 auto;
  display: flex;
  gap: 6px;
  overflow-x: auto;
  overflow-y: hidden;
  scroll-behavior: smooth;
  padding-bottom: 2px;
  scrollbar-width: none;
}

.chat-tabs::-webkit-scrollbar {
  width: 0;
  height: 0;
}

.chat-tab {
  flex: 0 0 auto;
  min-height: 30px;
  padding: 0 10px;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: rgba(255, 255, 255, 0.02);
  color: var(--color-text-muted);
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
  transition: border-color 0.2s ease, color 0.2s ease, background-color 0.2s ease;

  &:hover {
    color: var(--color-text);
    border-color: rgba(106, 167, 255, 0.52);
    background: rgba(106, 167, 255, 0.08);
  }

  &.active {
    color: var(--color-text);
    border-color: rgba(106, 167, 255, 0.78);
    background: rgba(106, 167, 255, 0.16);
  }
}

.chat-list {
  flex: 1 1 auto;
  min-height: 0;
  overflow: auto;
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding-right: 2px;
  scrollbar-width: thin;
  scrollbar-color: rgba(106, 167, 255, 0.52) rgba(255, 255, 255, 0.03);
}

.chat-list::-webkit-scrollbar {
  width: 10px;
  height: 10px;
}

.chat-list::-webkit-scrollbar-track {
  background: rgba(255, 255, 255, 0.03);
  border-radius: 999px;
}

.chat-list::-webkit-scrollbar-thumb {
  background: rgba(106, 167, 255, 0.52);
  border-radius: 999px;
  border: 2px solid transparent;
  background-clip: content-box;
}

.chat-list::-webkit-scrollbar-thumb:hover {
  background: rgba(106, 167, 255, 0.72);
  background-clip: content-box;
}

.chat-message {
  margin: 0;
  border: 1px solid var(--color-border);
  border-radius: 8px;
  background: rgba(255, 255, 255, 0.02);
  padding: 8px 9px;
  display: grid;
  gap: 4px;
  max-width: 100%;
}

.chat-message.is-me {
  margin-left: 20px;
  border-color: rgba(106, 167, 255, 0.72);
  background: rgba(106, 167, 255, 0.14);
}

.chat-message.is-seat-one {
  border-color: rgba(99, 157, 255, 0.56);
  background: rgba(99, 157, 255, 0.09);
}

.chat-message.is-seat-three {
  border-color: rgba(83, 205, 255, 0.56);
  background: rgba(83, 205, 255, 0.09);
}

.chat-message.is-storyteller {
  border-color: rgba(255, 182, 92, 0.64);
  background: rgba(255, 182, 92, 0.12);
}

.chat-message.is-event {
  border-style: dashed;
  border-color: rgba(176, 191, 214, 0.45);
  background: rgba(255, 255, 255, 0.01);
}

.chat-meta {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.chat-author {
  font-size: 12px;
  font-weight: 600;
  color: var(--color-accent);
}

.chat-time {
  font-size: 11px;
  color: rgba(206, 216, 228, 0.64);
}

.chat-message.is-seat-one .chat-author {
  color: rgba(147, 193, 255, 0.96);
}

.chat-message.is-seat-three .chat-author {
  color: rgba(132, 225, 255, 0.98);
}

.chat-message.is-storyteller .chat-author {
  color: rgba(255, 205, 142, 0.96);
}

.chat-message.is-event .chat-author {
  color: rgba(212, 220, 233, 0.88);
}

.chat-text {
  font-size: 12px;
  line-height: 1.35;
  color: #d6e0ed;
}

.chat-input-wrap {
  flex: 0 0 auto;
  display: grid;
  grid-template-columns: 1fr auto;
  gap: 8px;
}

.chat-input {
  width: 100%;
  min-height: 34px;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: rgba(255, 255, 255, 0.02);
  color: var(--color-text);
  padding: 7px 10px;
  font-size: 12px;

  &:focus-visible {
    outline: 1px solid rgba(106, 167, 255, 0.7);
    border-color: rgba(106, 167, 255, 0.7);
  }
}

.chat-send-button {
  min-width: 104px;
  min-height: 34px;
  border: 1px solid rgba(106, 167, 255, 0.58);
  border-radius: 6px;
  background: rgba(106, 167, 255, 0.14);
  color: var(--color-text);
  padding: 0 10px;
  font-size: 12px;
  font-weight: 600;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  cursor: pointer;
  transition: border-color 0.2s ease, background-color 0.2s ease, color 0.2s ease;

  &:hover:not(:disabled) {
    border-color: rgba(106, 167, 255, 0.82);
    background: rgba(106, 167, 255, 0.24);
  }

  &:disabled {
    cursor: not-allowed;
    opacity: 0.5;
  }
}
</style>
