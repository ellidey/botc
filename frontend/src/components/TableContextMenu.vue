<script setup>
defineProps({
  label: { type: String, required: true },
  left: { type: Number, required: true },
  top: { type: Number, required: true },
  fixed: Boolean,
  shortcuts: { type: Array, default: () => [] },
  items: { type: Array, default: () => [] },
  disabled: Boolean,
  disabledAction: { type: String, default: '' },
})

const emit = defineEmits(['action'])
</script>

<template>
  <div
    class="table-seat-context-menu"
    :class="{ 'is-fixed': fixed }"
    role="menu"
    :aria-label="label"
    :style="{ left: `${left}px`, top: `${top}px` }"
    @click.stop
    @contextmenu.prevent
  >
    <div v-if="shortcuts.length" class="table-seat-context-shortcuts" role="group" aria-label="Связь с участником">
      <button
        v-for="item in shortcuts"
        :key="item.key"
        type="button"
        class="table-seat-context-shortcut"
        role="menuitem"
        :aria-label="item.label"
        :disabled="disabled"
        @click="emit('action', item.key)"
      >
        <i :class="item.icon" aria-hidden="true"></i>
        <span>{{ item.shortcutLabel }}</span>
      </button>
    </div>
    <button
      v-for="item in items"
      :key="item.key"
      type="button"
      class="table-seat-context-button"
      :class="{ 'is-danger': item.danger }"
      role="menuitem"
      :disabled="disabled || item.key === disabledAction"
      @click="emit('action', item.key)"
    >
      <i :class="item.icon" aria-hidden="true"></i>
      <span>{{ item.label }}</span>
    </button>
    <p v-if="$slots.note" class="table-seat-context-note"><slot name="note" /></p>
  </div>
</template>

<style scoped lang="scss" src="@/assets/scss/components/table-context-menu.scss"></style>
