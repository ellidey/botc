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
  callIds: { type: Array, default: () => [] },
  joinLocked: Boolean,
  mayJoinCalls: Boolean,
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
            <li v-for="id in callIds" :key="id">
              <component
                :is="mayJoinCalls ? 'button' : 'div'"
                class="voice-call-card"
                :type="mayJoinCalls ? 'button' : undefined"
                :disabled="mayJoinCalls && (disabled || selectedRoomId === id)"
                :title="mayJoinCalls && selectedRoomId !== id ? 'Присоединиться к звонку' : undefined"
                @click="mayJoinCalls && !disabled && selectedRoomId !== id && $emit('move-room', id)"
              >
                <i class="ri-phone-line" role="img" aria-label="Личный звонок"></i>
                <template v-for="(user, index) in roomUsersById[id]" :key="user.id">
                  <span v-if="index" aria-hidden="true">·</span>
                  <span
                    class="voice-call-name"
                    :title="user.name"
                    :style="{ color: user.color || undefined }"
                  >{{ user.name }}</span>
                </template>
              </component>
            </li>
            <li v-for="room in props.rooms" :key="room.id">
              <button
                class="room-item"
                :class="{ active: props.selectedRoomId === room.id }"
                type="button"
                :disabled="props.disabled || props.joinLocked"
                :title="props.joinLocked ? 'Ночью в каналы может входить только рассказчик' : undefined"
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
          <span>{{ props.selectedRoomId.startsWith('call-') ? 'Завершить звонок' : 'Выйти из канала' }}</span>
        </button>
      </div>
    </CollapsePanel>
  </section>
</template>

<style scoped lang="scss" src="@/assets/scss/components/voice-spoiler.scss"></style>






