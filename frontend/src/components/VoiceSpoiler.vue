<script setup>
import CollapsePanel from '@/components/CollapsePanel.vue'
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

defineEmits(['toggle', 'move-room', 'leave-room'])
</script>

<template>
  <section class="side-spoiler voice-spoiler" :class="{ 'is-open': open }">
    <button class="spoiler-head spoiler-head-button" :aria-expanded="open" type="button" @click="$emit('toggle')">
      <h2 class="spoiler-title">
        <i class="ri-voiceprint-line" aria-hidden="true"></i>
        Голос
      </h2>
    </button>

    <CollapsePanel :open="open">
      <div class="spoiler-body">
        <div class="spoiler-scroll">
          <ul class="room-list">
            <li v-for="room in props.rooms" :key="room.id">
              <button
                class="room-item"
                :class="{ active: props.selectedRoomId === room.id, 'room-item--spectators': room.id === 'spectators' }"
                type="button"
                :disabled="props.disabled"
                @click="$emit('move-room', room.id)"
              >
                <span class="room-name">{{ room.name }}</span>
                <span v-if="props.roomUsersById[room.id]?.length" class="room-users">
                  <span
                    v-for="(user, index) in props.roomUsersById[room.id]"
                    :key="user.id"
                    class="room-user-name"
                    :style="user.color ? { color: user.color } : undefined"
                  >{{ user.name }}<span v-if="index < props.roomUsersById[room.id].length - 1">, </span></span>
                </span>
              </button>
            </li>
          </ul>
        </div>

        <button
          v-if="props.selectedRoomId && props.selectedRoomId !== 'table'"
          class="leave-room-button"
          type="button"
          :disabled="props.disabled"
          @click="$emit('leave-room')"
        >
          <i class="ri-door-open-line" aria-hidden="true"></i>
          <span>Выйти из канала</span>
        </button>
      </div>
    </CollapsePanel>
  </section>
</template>

<style scoped lang="scss" src="@/assets/scss/components/voice-spoiler.scss"></style>






