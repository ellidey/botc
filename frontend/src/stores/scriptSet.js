import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import scriptSetJson from './scriptSet.json'
import { resolveRoleImage } from '@/lib/roleImages'

const characterTeams = new Set(['townsfolk', 'outsider', 'minion', 'demon'])

export const useScriptSetStore = defineStore('scriptSet', () => {
  const entries = ref(scriptSetJson.map((entry) => ({ ...entry })))

  const meta = computed(() => entries.value.find((entry) => entry.id === '_meta') ?? null)

  const characters = computed(() =>
    entries.value
      .filter((entry) => characterTeams.has(entry.team) && entry.id && entry.name)
      .map((entry) => ({
        id: entry.id,
        name: entry.name,
        team: entry.team,
        image: resolveRoleImage(entry),
        ability: entry.ability ?? '',
      })),
  )

  return {
    entries,
    meta,
    characters,
  }
})
