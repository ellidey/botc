<script setup>
const props = defineProps({
  open: {
    type: Boolean,
    default: true,
  },
  rooms: {
    type: Array,
    default: () => [],
  },
  selectedRoomId: {
    type: String,
    default: null,
  },
  disabled: {
    type: Boolean,
    default: false,
  },
  roomUsersById: {
    type: Object,
    default: () => ({}),
  },
})

defineEmits(['toggle', 'move-room'])
</script>

<template>
  <section class="side-spoiler voice-spoiler" :class="{ 'is-open': open }">
    <button class="spoiler-head spoiler-head-button" type="button" @click="$emit('toggle')">
      <h2 class="spoiler-title">
        <i class="ri-voiceprint-line" aria-hidden="true"></i>
        Голос
      </h2>
    </button>

    <div class="spoiler-body">
      <div class="spoiler-scroll">
        <ul class="room-list">
          <li v-for="room in props.rooms" :key="room.id">
            <button
              class="room-item"
              :class="{ active: props.selectedRoomId === room.id }"
              type="button"
              :disabled="props.disabled"
              @click="$emit('move-room', room.id)"
            >
              <span class="room-name">{{ room.name }}</span>
              <span class="room-users">{{ props.roomUsersById[room.id] ?? 'Пусто' }}</span>
            </button>
          </li>
        </ul>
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

.voice-spoiler {
  flex: 0 0 auto;
  height: var(--rail-spoiler-height, 360px);
  max-height: var(--rail-spoiler-height, 360px);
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
  max-height: calc(var(--rail-spoiler-height, 360px) - 50px);
  transition:
    max-height 0.34s cubic-bezier(0.22, 1, 0.36, 1),
    opacity 0.26s ease,
    transform 0.34s cubic-bezier(0.22, 1, 0.36, 1),
    padding 0.26s ease;
}

.spoiler-scroll {
  width: 100%;
  height: 100%;
  min-height: 0;
  overflow: auto;
  scrollbar-width: none;
  -ms-overflow-style: none;
}

.spoiler-scroll::-webkit-scrollbar {
  width: 0;
  height: 0;
}

.voice-spoiler:not(.is-open) .spoiler-body {
  max-height: 0;
  padding-top: 0;
  padding-bottom: 0;
  opacity: 0;
  transform: translateY(-6px);
  pointer-events: none;
  overflow: hidden;
}

.voice-spoiler:not(.is-open) .spoiler-head {
  border-bottom-color: transparent;
}

.voice-spoiler:not(.is-open) {
  height: 50px;
  max-height: 50px;
}

.room-list {
  margin: 0;
  padding: 0;
  list-style: none;
  display: grid;
  gap: 8px;
}

.room-item {
  width: 100%;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-s);
  background: var(--color-surface-2);
  color: var(--color-text);
  text-align: left;
  padding: 9px 10px;
  cursor: pointer;
  display: grid;
  gap: 5px;
  transition: border-color 0.2s ease, color 0.2s ease, background-color 0.2s ease;

  &:hover:not(:disabled) {
    border-color: rgba(106, 167, 255, 0.5);
    color: var(--color-accent);
  }

  &:disabled {
    opacity: 0.5;
    cursor: not-allowed;
  }

  &.active {
    border-color: rgba(106, 167, 255, 0.7);
    background: rgba(106, 167, 255, 0.12);
  }
}

.room-name {
  font-size: 13px;
  font-weight: 600;
}

.room-users {
  color: var(--color-text-muted);
  font-size: 12px;
  line-height: 1.4;
}
</style>
