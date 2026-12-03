<script setup>
import { ref, onMounted, onBeforeUnmount } from 'vue'
import { basicSetup, EditorView } from 'codemirror'
import { json, jsonParseLinter } from '@codemirror/lang-json'
import { HighlightStyle, syntaxHighlighting } from '@codemirror/language'
import { tags } from '@lezer/highlight'
import { linter } from '@codemirror/lint'

const model = defineModel()
const props = defineProps({ label: String })
const host = ref(null)
let editor
onMounted(() => {
  editor = new EditorView({
    parent: host.value,
    doc: model.value || '',
    extensions: [
      basicSetup, json(), linter(jsonParseLinter()), EditorView.lineWrapping,
      syntaxHighlighting(HighlightStyle.define([
        { tag: tags.propertyName, color: 'var(--color-accent)' },
        { tag: tags.string, color: 'var(--color-success)' },
        { tag: [tags.number, tags.bool, tags.null], color: 'var(--color-text)', fontWeight: '650' },
        { tag: tags.punctuation, color: 'var(--color-text-muted)' },
      ])),
      EditorView.contentAttributes.of({ 'aria-label': props.label }),
      EditorView.updateListener.of(update => {
        if (update.docChanged) model.value = update.state.doc.toString()
      }),
    ],
  })
})
onBeforeUnmount(() => editor?.destroy())
</script>

<template><div ref="host" class="admin-code"></div></template>
