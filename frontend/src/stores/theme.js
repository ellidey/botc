import { defineStore } from 'pinia'
import Background from '@/assets/image/background.png'
import NightCloud from '@/assets/image/clouds.webp'
import NightCloudSand from '@/assets/image/sand/clouds.png'
import NightCloudMist from '@/assets/image/mist/clouds.png'

import DarkSlateSeat1 from '@/assets/image/seat-1.png'
import DarkSlateSeat2 from '@/assets/image/seat-2.png'
import DarkSlateSeat3 from '@/assets/image/seat-3.png'
import DarkSlateSeat4 from '@/assets/image/seat-4.png'
import DarkSlateSeat5 from '@/assets/image/seat-5.png'

import DarkForestSeat1 from '@/assets/image/forest/seat-1.png'
import DarkForestSeat2 from '@/assets/image/forest/seat-2.png'
import DarkForestSeat3 from '@/assets/image/forest/seat-3.png'
import DarkForestSeat4 from '@/assets/image/forest/seat-4.png'
import DarkForestSeat5 from '@/assets/image/forest/seat-5.png'

import LightSandSeat1 from '@/assets/image/sand/seat-1.png'
import LightSandSeat2 from '@/assets/image/sand/seat-2.png'
import LightSandSeat3 from '@/assets/image/sand/seat-3.png'
import LightSandSeat4 from '@/assets/image/sand/seat-4.png'
import LightSandSeat5 from '@/assets/image/sand/seat-5.png'

import LightMistSeat1 from '@/assets/image/mist/seat-1.png'
import LightMistSeat2 from '@/assets/image/mist/seat-2.png'
import LightMistSeat3 from '@/assets/image/mist/seat-3.png'
import LightMistSeat4 from '@/assets/image/mist/seat-4.png'
import LightMistSeat5 from '@/assets/image/mist/seat-5.png'

const THEME_STORAGE_KEY = 'botc.theme'
const DEFAULT_THEME_ID = 'dark-slate'

const THEME_PRESETS = [
  {
    id: 'dark-slate',
    name: 'Темный сланец',
    mode: 'dark',
    preview: ['#1F2736', '#283246', '#33405A', '#AFC4EC'],
    vars: {
      '--color-bg': '#1F2736',
        '--color-surface': '#283246',
        '--color-surface-2': '#33405A',
        '--color-border': '#546584',
        '--color-text': '#E4ECF8',
        '--color-text-muted': '#B8C4D9',
        '--color-accent': '#AFC4EC',
        '--color-success': '#98D3C2',
        '--color-danger': '#D99090',
        '--color-surface-rgb': '40, 50, 70',
        '--color-surface-2-rgb': '51, 64, 90',
        '--color-surface-3-rgb': '61, 76, 106',
        '--color-surface-4-rgb': '77, 95, 132',
        '--color-accent-rgb': '175, 196, 236',
        '--color-danger-rgb': '217, 144, 144',
        '--token-label-fill': '#E4ECF8',
        '--token-label-stroke': 'rgba(7, 10, 14, 0.9)',
        '--app-bg-overlay-top': 'rgba(35, 43, 59, 0.84)',
        '--app-bg-overlay-bottom': 'rgba(35, 43, 59, 0.94)',
        '--app-bg-glow-accent': 'rgba(205, 217, 234, 0.14)',
        '--app-bg-glow-secondary': 'rgba(68, 85, 116, 0.28)',
        '--script-title-gradient': 'linear-gradient(92deg, #E4ECF8 0%, #AFC4EC 100%)',
      '--background-image': `url("${Background}")`,
      '--seat-image-1': `url("${DarkSlateSeat1}")`,
      '--seat-image-2': `url("${DarkSlateSeat2}")`,
      '--seat-image-3': `url("${DarkSlateSeat3}")`,
      '--seat-image-4': `url("${DarkSlateSeat4}")`,
      '--seat-image-5': `url("${DarkSlateSeat5}")`,
      '--night-cloud': `url("${NightCloud}")`,
    },
  },
  {
    id: 'dark-forest',
    name: 'Темный лес',
    mode: 'dark',
    preview: ['#1F2E2A', '#283A35', '#324842', '#A8D0BE'],
    vars: {
      '--color-bg': '#1F2E2A',
      '--color-surface': '#283A35',
      '--color-surface-2': '#324842',
      '--color-border': '#4E6C63',
      '--color-text': '#DFECE5',
      '--color-text-muted': '#AFC3BA',
      '--color-accent': '#A8D0BE',
      '--color-success': '#8BC9B1',
      '--color-danger': '#D7A0A0',
      '--color-surface-rgb': '40, 58, 53',
      '--color-surface-2-rgb': '50, 72, 66',
      '--color-surface-3-rgb': '62, 89, 81',
      '--color-surface-4-rgb': '78, 108, 99',
      '--color-accent-rgb': '168, 208, 190',
      '--color-danger-rgb': '215, 160, 160',
      '--token-label-fill': '#DFECE5',
      '--token-label-stroke': 'rgba(7, 10, 14, 0.9)',
      '--app-bg-overlay-top': 'rgba(29, 42, 37, 0.84)',
      '--app-bg-overlay-bottom': 'rgba(22, 32, 28, 0.94)',
      '--app-bg-glow-accent': 'rgba(168, 208, 190, 0.14)',
      '--app-bg-glow-secondary': 'rgba(50, 72, 66, 0.28)',
      '--script-title-gradient': 'linear-gradient(92deg, #DFECE5 0%, #A8D0BE 100%)',
      '--background-image': `url("${Background}")`,
      '--seat-image-1': `url("${DarkForestSeat1}")`,
      '--seat-image-2': `url("${DarkForestSeat2}")`,
      '--seat-image-3': `url("${DarkForestSeat3}")`,
      '--seat-image-4': `url("${DarkForestSeat4}")`,
      '--seat-image-5': `url("${DarkForestSeat5}")`,
      '--night-cloud': `url("${NightCloud}")`,
    },
  },
  {
    id: 'light-sand',
    name: 'Светлый песок',
    mode: 'light',
    preview: ['#F3F0E7', '#FCF9F2', '#EAE3D2', '#556B8E'],
    vars: {
      '--color-bg': '#F3F0E7',
      '--color-surface': '#FCF9F2',
      '--color-surface-2': '#EAE3D2',
      '--color-border': '#B7AD96',
      '--color-text': '#3B4658',
      '--color-text-muted': '#677487',
      '--color-accent': '#556B8E',
      '--color-success': '#3F7A68',
      '--color-danger': '#A14F4F',
      '--color-surface-rgb': '252, 249, 242',
      '--color-surface-2-rgb': '234, 227, 210',
      '--color-surface-3-rgb': '220, 209, 184',
      '--color-surface-4-rgb': '199, 183, 153',
      '--color-accent-rgb': '85, 107, 142',
      '--color-danger-rgb': '161, 79, 79',
      '--token-label-fill': '#F4F8FF',
      '--token-label-stroke': 'rgba(43, 53, 69, 0.94)',
      '--app-bg-overlay-top': 'rgba(238, 234, 225, 0.58)',
      '--app-bg-overlay-bottom': 'rgba(226, 217, 198, 0.74)',
      '--app-bg-glow-accent': 'rgba(85, 107, 142, 0.12)',
      '--app-bg-glow-secondary': 'rgba(199, 183, 153, 0.22)',
      '--script-title-gradient': 'linear-gradient(94deg, #3B4658 0%, #677487 100%)',
      '--background-image': `url("${Background}")`,
      '--seat-image-1': `url("${LightSandSeat1}")`,
      '--seat-image-2': `url("${LightSandSeat2}")`,
      '--seat-image-3': `url("${LightSandSeat3}")`,
      '--seat-image-4': `url("${LightSandSeat4}")`,
      '--seat-image-5': `url("${LightSandSeat5}")`,
      '--night-cloud': `url("${NightCloudSand}")`,
    },
  },
  {
    id: 'light-mist',
    name: 'Светлый туман',
    mode: 'light',
    preview: ['#ECF2F7', '#F7FAFD', '#DDE7F1', '#466791'],
    vars: {
      '--color-bg': '#ECF2F7',
      '--color-surface': '#F7FAFD',
      '--color-surface-2': '#DDE7F1',
      '--color-border': '#A8BACC',
      '--color-text': '#2F4058',
      '--color-text-muted': '#5E7190',
      '--color-accent': '#466791',
      '--color-success': '#467A67',
      '--color-danger': '#A24B4B',
      '--color-surface-rgb': '247, 250, 253',
      '--color-surface-2-rgb': '221, 231, 241',
      '--color-surface-3-rgb': '203, 216, 230',
      '--color-surface-4-rgb': '180, 197, 214',
      '--color-accent-rgb': '70, 103, 145',
      '--color-danger-rgb': '162, 75, 75',
      '--token-label-fill': '#F2F8FF',
      '--token-label-stroke': 'rgba(37, 51, 72, 0.94)',
      '--app-bg-overlay-top': 'rgba(232, 239, 246, 0.58)',
      '--app-bg-overlay-bottom': 'rgba(217, 228, 239, 0.74)',
      '--app-bg-glow-accent': 'rgba(70, 103, 145, 0.12)',
      '--app-bg-glow-secondary': 'rgba(180, 197, 214, 0.22)',
      '--script-title-gradient': 'linear-gradient(94deg, #2F4058 0%, #5E7190 100%)',
      '--background-image': `url("${Background}")`,
      '--seat-image-1': `url("${LightMistSeat1}")`,
      '--seat-image-2': `url("${LightMistSeat2}")`,
      '--seat-image-3': `url("${LightMistSeat3}")`,
      '--seat-image-4': `url("${LightMistSeat4}")`,
      '--seat-image-5': `url("${LightMistSeat5}")`,
      '--night-cloud': `url("${NightCloudMist}")`,
    },
  },
]

function resolveTheme(themeId) {
  return THEME_PRESETS.find((theme) => theme.id === themeId) ?? THEME_PRESETS[0]
}

function applyThemeToDocument(theme) {
  if (typeof document === 'undefined') return
  const root = document.documentElement

  Object.entries(theme.vars).forEach(([name, value]) => {
    root.style.setProperty(name, value)
  })

  root.style.colorScheme = theme.mode
  root.setAttribute('data-theme', theme.id)
}

export const useThemeStore = defineStore('theme', {
  state: () => ({
    themes: THEME_PRESETS,
    activeThemeId: DEFAULT_THEME_ID,
  }),
  getters: {
    activeTheme: (state) => resolveTheme(state.activeThemeId),
  },
  actions: {
    initialize() {
      if (typeof window === 'undefined') {
        return
      }

      const savedThemeId = window.localStorage.getItem(THEME_STORAGE_KEY)
      const theme = resolveTheme(savedThemeId ?? DEFAULT_THEME_ID)
      this.activeThemeId = theme.id
      applyThemeToDocument(theme)
    },
    setTheme(themeId) {
      const theme = resolveTheme(themeId)
      this.activeThemeId = theme.id
      applyThemeToDocument(theme)

      if (typeof window !== 'undefined') {
        window.localStorage.setItem(THEME_STORAGE_KEY, theme.id)
      }
    },
  },
})
