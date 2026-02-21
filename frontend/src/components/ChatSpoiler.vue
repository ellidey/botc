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

<style scoped lang="scss" src="@/assets/scss/components/chat-spoiler.scss"></style>






