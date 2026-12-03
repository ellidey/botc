<script setup>
import CollapsePanel from '@/components/CollapsePanel.vue'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'

const props = defineProps({
  open: {
    type: Boolean,
    default: false,
  },
  hasUnread: {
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
  showInput: {
    type: Boolean,
    default: true,
  },
  compact: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['toggle', 'select-tab', 'update:draft', 'send-message'])

const chatListElement = ref(null)
const chatTabsElement = ref(null)
const showTabScrollControls = ref(false)
let tabsResizeObserver = null
const canSendMessage = computed(() => props.draft.trim().length > 0)

function shouldShowMessageAuthor(message) {
  const author = String(message?.author ?? '').trim()
  if (!author) {
    return false
  }

  const tone = String(message?.tone ?? '').trim().toLowerCase()
  return !(tone === 'event' && author.toLowerCase() === 'событие')
}

function chatMessageClasses(message) {
  const tone = String(message?.tone ?? '').trim()

  return [
    tone ? `is-${tone}` : '',
    {
      'is-me': Boolean(message?.isOwn),
      'is-storyteller': Boolean(message?.isStoryteller),
    },
  ]
}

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

function updateChatTabsOverflow() {
  const element = chatTabsElement.value
  if (!element) {
    showTabScrollControls.value = false
    return
  }

  showTabScrollControls.value = element.scrollWidth - element.clientWidth > 1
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

watch(
  () => props.tabs,
  () => {
    nextTick(() => {
      updateChatTabsOverflow()
    })
  },
  { deep: true },
)

watch(
  () => props.open,
  () => {
    nextTick(() => {
      updateChatTabsOverflow()
    })
  },
)

onMounted(() => {
  nextTick(() => {
    scrollChatToBottom()
    updateChatTabsOverflow()
  })

  if (typeof window !== 'undefined') {
    window.addEventListener('resize', updateChatTabsOverflow)
  }

  if (typeof ResizeObserver !== 'undefined' && chatTabsElement.value) {
    tabsResizeObserver = new ResizeObserver(() => {
      updateChatTabsOverflow()
    })
    tabsResizeObserver.observe(chatTabsElement.value)
  }
})

onBeforeUnmount(() => {
  if (typeof window !== 'undefined') {
    window.removeEventListener('resize', updateChatTabsOverflow)
  }

  if (tabsResizeObserver) {
    tabsResizeObserver.disconnect()
    tabsResizeObserver = null
  }
})
</script>

<template>
  <section class="side-spoiler chat-spoiler" :class="{ 'is-open': open, 'is-compact': compact }">
    <button class="spoiler-head spoiler-head-button" :aria-expanded="open" type="button" @click="$emit('toggle')">
      <h2 class="spoiler-title" :class="{ 'has-unread': hasUnread }">
        <i class="ri-chat-1-line" aria-hidden="true"></i>
        <span>Чат</span>
        <span v-if="hasUnread" class="chat-spoiler-unread-dot" aria-hidden="true"></span>
      </h2>
    </button>

    <CollapsePanel :open="open">
      <div class="spoiler-body">
        <div class="chat-window">
          <div class="chat-tabs-wrap" :class="{ 'no-scroll': !showTabScrollControls }">
            <button
              v-if="showTabScrollControls"
              class="chat-tabs-scroll"
              type="button"
              aria-label="Прокрутить вкладки влево"
              @click="scrollChatTabs(-1)"
            >
              <i class="ri-arrow-left-s-line" aria-hidden="true"></i>
            </button>

            <div
              ref="chatTabsElement"
              class="chat-tabs ui-tabs"
              role="tablist"
              aria-label="Вкладки чата"
              @wheel.prevent="handleChatTabsWheel"
            >
              <button
                v-for="tab in tabs"
                :key="tab.id"
                class="chat-tab ui-tab"
                type="button"
                role="tab"
                :aria-selected="activeTab === tab.id"
                :class="{ active: activeTab === tab.id, 'is-gold': tab.isGold, 'has-unread': tab.hasUnread }"
                @click="$emit('select-tab', tab.id)"
              >
                <span class="chat-tab-label">{{ tab.label }}</span>
                <span v-if="tab.hasUnread" class="chat-tab-unread-dot" aria-hidden="true"></span>
              </button>
            </div>

            <button
              v-if="showTabScrollControls"
              class="chat-tabs-scroll"
              type="button"
              aria-label="Прокрутить вкладки вправо"
              @click="scrollChatTabs(1)"
            >
              <i class="ri-arrow-right-s-line" aria-hidden="true"></i>
            </button>
          </div>

          <Transition name="tab-content" mode="out-in" @after-enter="scrollChatToBottom">
            <div ref="chatListElement" :key="activeTab" class="chat-list">
              <p v-for="message in messages" :key="message.id" class="chat-message" :class="chatMessageClasses(message)">
                <span class="chat-meta" v-if="shouldShowMessageAuthor(message)">
                  <span class="chat-author" :style="message.authorColor ? { color: message.authorColor } : undefined">{{ message.author }}</span>
                  <time class="chat-time">{{ message.time }}</time>
                </span>
                <time v-else class="chat-time">{{ message.time }}</time>
                <span class="chat-text">{{ message.text }}</span>
              </p>
            </div>
          </Transition>

          <form v-if="showInput" class="chat-input-wrap" @submit.prevent="$emit('send-message')">
            <input
              class="chat-input"
              type="text"
              :value="draft"
              placeholder="Сообщение"
              @input="handleDraftInput"
            />
            <button class="chat-send-button" type="submit" :disabled="!canSendMessage">
              <i class="ri-send-plane-2-line" aria-hidden="true"></i>
              <span>Отправить</span>
            </button>
          </form>
        </div>
      </div>
    </CollapsePanel>
  </section>
</template>

<style scoped lang="scss" src="@/assets/scss/components/chat-spoiler.scss"></style>



