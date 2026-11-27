import { defineStore } from 'pinia'
import Background from '@/assets/image/background.png'
import NightCloud from '@/assets/image/clouds.webp'
import NightCloudSand from '@/assets/image/sand/clouds.png'
import NightCloudMist from '@/assets/image/mist/clouds.png'
import DarkTokenFront from '@/assets/image/token.png'
import LightTokenFront from '@/assets/image/token-white.png'
import DarkTokenBack from '@/assets/image/token-back.png'
import LightTokenBack from '@/assets/image/token-back-white.png'
import DarkReminderToken from '@/assets/image/remember-token.png'
import LightReminderToken from '@/assets/image/remember-token-white.png'
import DarkOtherReminder from '@/assets/image/other-remember.png'
import LightOtherReminder from '@/assets/image/other-remember-white.png'
import DarkDefaultAvatar from '@/assets/image/avatar.png'
import LightDefaultAvatar from '@/assets/image/avatar-white.png'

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
    preview: ['#17191E', '#24272E', '#2D313A', '#9DBFFF'],
    vars: {
      '--color-bg': '#17191E',
      '--color-surface': '#24272E',
      '--color-surface-2': '#2D313A',
      '--color-border': 'rgba(243, 244, 247, 0.14)',
      '--color-text': '#F3F4F7',
      '--color-text-rgb': '243, 244, 247',
      '--color-text-muted': '#A6ABB6',
      '--color-accent': '#9DBFFF',
      '--color-success': '#86CEAC',
      '--color-danger': '#FF9999',
      '--color-surface-rgb': '36, 39, 46',
      '--color-surface-2-rgb': '45, 49, 58',
      '--color-surface-3-rgb': '59, 64, 74',
      '--color-surface-4-rgb': '71, 77, 89',
      '--color-border-rgb': '71, 77, 89',
      '--color-accent-rgb': '157, 191, 255',
      '--color-danger-rgb': '255, 153, 153',
      '--token-label-fill': '#F5F7FC',
      '--token-label-stroke': 'rgba(7, 10, 14, 0.9)',
      '--app-bg-overlay-top': 'rgba(23, 25, 30, 0.94)',
      '--app-bg-overlay-bottom': 'rgba(23, 25, 30, 0.98)',
      '--app-bg-glow-accent': 'rgba(157, 191, 255, 0.05)',
      '--app-bg-glow-secondary': 'transparent',
      '--script-title-gradient': 'linear-gradient(#F3F4F7, #F3F4F7)',
      '--ui-primary': '#0B61D8',
      '--ui-on-primary': '#FFFFFF',
      '--ui-material': 'rgba(36, 39, 46, 0.9)',
      '--ui-inset': 'rgba(45, 49, 58, 0.75)',
      '--ui-overlay': 'rgba(23, 25, 30, 0.62)',
      '--ui-shadow': '0 12px 40px rgba(0, 0, 0, 0.24), 0 2px 8px rgba(0, 0, 0, 0.12)',
      '--ui-modal-shadow': '0 8px 24px rgba(0, 0, 0, 0.24)',
      '--ui-highlight': 'rgba(255, 255, 255, 0.07)',
      '--background-image': `url("${Background}")`,
      '--seat-image-1': `url("${DarkSlateSeat1}")`,
      '--seat-image-2': `url("${DarkSlateSeat2}")`,
      '--seat-image-3': `url("${DarkSlateSeat3}")`,
      '--seat-image-4': `url("${DarkSlateSeat4}")`,
      '--seat-image-5': `url("${DarkSlateSeat5}")`,
      '--night-cloud': `url("${NightCloud}")`,
      '--image-token-front': `url("${DarkTokenFront}")`,
      '--image-token-back': `url("${DarkTokenBack}")`,
      '--image-reminder-token': `url("${DarkReminderToken}")`,
      '--image-other-reminder': `url("${DarkOtherReminder}")`,
      '--image-default-avatar': `url("${DarkDefaultAvatar}")`,
    },
  },
  {
    id: 'dark-forest',
    name: 'Темный лес',
    mode: 'dark',
    preview: ['#161E1A', '#222E27', '#2C3A31', '#A6D5B9'],
    vars: {
      '--color-bg': '#161E1A',
      '--color-surface': '#222E27',
      '--color-surface-2': '#2C3A31',
      '--color-border': 'rgba(238, 245, 240, 0.14)',
      '--color-text': '#EEF5F0',
      '--color-text-rgb': '238, 245, 240',
      '--color-text-muted': '#A5B8AB',
      '--color-accent': '#A6D5B9',
      '--color-success': '#8FD4AA',
      '--color-danger': '#F5A5A0',
      '--color-surface-rgb': '34, 46, 39',
      '--color-surface-2-rgb': '44, 58, 49',
      '--color-surface-3-rgb': '60, 76, 64',
      '--color-surface-4-rgb': '74, 93, 79',
      '--color-border-rgb': '74, 93, 79',
      '--color-accent-rgb': '166, 213, 185',
      '--color-danger-rgb': '245, 165, 160',
      '--token-label-fill': '#F5F7FC',
      '--token-label-stroke': 'rgba(7, 10, 14, 0.9)',
      '--app-bg-overlay-top': 'rgba(22, 30, 26, 0.94)',
      '--app-bg-overlay-bottom': 'rgba(22, 30, 26, 0.98)',
      '--app-bg-glow-accent': 'rgba(166, 213, 185, 0.05)',
      '--app-bg-glow-secondary': 'transparent',
      '--script-title-gradient': 'linear-gradient(#EEF5F0, #EEF5F0)',
      '--ui-primary': '#286847',
      '--ui-on-primary': '#FFFFFF',
      '--ui-material': 'rgba(34, 46, 39, 0.9)',
      '--ui-inset': 'rgba(44, 58, 49, 0.75)',
      '--ui-overlay': 'rgba(22, 30, 26, 0.62)',
      '--ui-shadow': '0 12px 40px rgba(0, 0, 0, 0.24), 0 2px 8px rgba(0, 0, 0, 0.12)',
      '--ui-modal-shadow': '0 8px 24px rgba(0, 0, 0, 0.24)',
      '--ui-highlight': 'rgba(255, 255, 255, 0.07)',
      '--background-image': `url("${Background}")`,
      '--seat-image-1': `url("${DarkForestSeat1}")`,
      '--seat-image-2': `url("${DarkForestSeat2}")`,
      '--seat-image-3': `url("${DarkForestSeat3}")`,
      '--seat-image-4': `url("${DarkForestSeat4}")`,
      '--seat-image-5': `url("${DarkForestSeat5}")`,
      '--night-cloud': `url("${NightCloud}")`,
      '--image-token-front': `url("${DarkTokenFront}")`,
      '--image-token-back': `url("${DarkTokenBack}")`,
      '--image-reminder-token': `url("${DarkReminderToken}")`,
      '--image-other-reminder': `url("${DarkOtherReminder}")`,
      '--image-default-avatar': `url("${DarkDefaultAvatar}")`,
    },
  },
  {
    id: 'light-sand',
    name: 'Светлый песок',
    mode: 'light',
    preview: ['#F5F2EC', '#FFFDFA', '#F0EBE2', '#795A30'],
    vars: {
      '--color-bg': '#F5F2EC',
      '--color-surface': '#FFFDFA',
      '--color-surface-2': '#F0EBE2',
      '--color-border': 'rgba(48, 44, 38, 0.12)',
      '--color-text': '#302C26',
      '--color-text-rgb': '48, 44, 38',
      '--color-text-muted': '#746C60',
      '--color-accent': '#795A30',
      '--color-success': '#336F51',
      '--color-danger': '#B43A36',
      '--color-surface-rgb': '255, 253, 250',
      '--color-surface-2-rgb': '240, 235, 226',
      '--color-surface-3-rgb': '232, 225, 213',
      '--color-surface-4-rgb': '219, 209, 192',
      '--color-border-rgb': '219, 209, 192',
      '--color-accent-rgb': '121, 90, 48',
      '--color-danger-rgb': '180, 58, 54',
      '--token-label-fill': '#302C26',
      '--token-label-stroke': 'rgba(255, 253, 250, 0.82)',
      '--app-bg-overlay-top': 'rgba(245, 242, 236, 0.94)',
      '--app-bg-overlay-bottom': 'rgba(245, 242, 236, 0.98)',
      '--app-bg-glow-accent': 'rgba(121, 90, 48, 0.05)',
      '--app-bg-glow-secondary': 'transparent',
      '--script-title-gradient': 'linear-gradient(#302C26, #302C26)',
      '--ui-primary': '#795A30',
      '--ui-on-primary': '#FFFFFF',
      '--ui-material': 'rgba(255, 253, 250, 0.88)',
      '--ui-inset': 'rgba(240, 235, 226, 0.75)',
      '--ui-overlay': 'rgba(9, 10, 15, 0.58)',
      '--ui-shadow': '0 12px 40px rgba(34, 40, 54, 0.07), 0 2px 8px rgba(34, 40, 54, 0.03)',
      '--ui-modal-shadow': '0 8px 24px rgba(0, 0, 0, 0.10)',
      '--ui-highlight': 'rgba(255, 255, 255, 0.65)',
      '--background-image': `url("${Background}")`,
      '--seat-image-1': `url("${LightSandSeat1}")`,
      '--seat-image-2': `url("${LightSandSeat2}")`,
      '--seat-image-3': `url("${LightSandSeat3}")`,
      '--seat-image-4': `url("${LightSandSeat4}")`,
      '--seat-image-5': `url("${LightSandSeat5}")`,
      '--night-cloud': `url("${NightCloudSand}")`,
      '--image-token-front': `url("${LightTokenFront}")`,
      '--image-token-back': `url("${LightTokenBack}")`,
      '--image-reminder-token': `url("${LightReminderToken}")`,
      '--image-other-reminder': `url("${LightOtherReminder}")`,
      '--image-default-avatar': `url("${LightDefaultAvatar}")`,
    },
  },
  {
    id: 'light-mist',
    name: 'Светлый туман',
    mode: 'light',
    preview: ['#F0F3F7', '#FFFFFF', '#E9EEF5', '#356298'],
    vars: {
      '--color-bg': '#F0F3F7',
      '--color-surface': '#FFFFFF',
      '--color-surface-2': '#E9EEF5',
      '--color-border': 'rgba(34, 43, 58, 0.12)',
      '--color-text': '#222B3A',
      '--color-text-rgb': '34, 43, 58',
      '--color-text-muted': '#667387',
      '--color-accent': '#356298',
      '--color-success': '#307354',
      '--color-danger': '#B83844',
      '--color-surface-rgb': '255, 255, 255',
      '--color-surface-2-rgb': '233, 238, 245',
      '--color-surface-3-rgb': '221, 229, 240',
      '--color-surface-4-rgb': '205, 216, 232',
      '--color-border-rgb': '205, 216, 232',
      '--color-accent-rgb': '53, 98, 152',
      '--color-danger-rgb': '184, 56, 68',
      '--token-label-fill': '#222B3A',
      '--token-label-stroke': 'rgba(255, 255, 255, 0.84)',
      '--app-bg-overlay-top': 'rgba(240, 243, 247, 0.94)',
      '--app-bg-overlay-bottom': 'rgba(240, 243, 247, 0.98)',
      '--app-bg-glow-accent': 'rgba(53, 98, 152, 0.05)',
      '--app-bg-glow-secondary': 'transparent',
      '--script-title-gradient': 'linear-gradient(#222B3A, #222B3A)',
      '--ui-primary': '#245FA9',
      '--ui-on-primary': '#FFFFFF',
      '--ui-material': 'rgba(255, 255, 255, 0.88)',
      '--ui-inset': 'rgba(233, 238, 245, 0.75)',
      '--ui-overlay': 'rgba(9, 10, 15, 0.58)',
      '--ui-shadow': '0 12px 40px rgba(34, 40, 54, 0.07), 0 2px 8px rgba(34, 40, 54, 0.03)',
      '--ui-modal-shadow': '0 8px 24px rgba(0, 0, 0, 0.10)',
      '--ui-highlight': 'rgba(255, 255, 255, 0.65)',
      '--background-image': `url("${Background}")`,
      '--seat-image-1': `url("${LightMistSeat1}")`,
      '--seat-image-2': `url("${LightMistSeat2}")`,
      '--seat-image-3': `url("${LightMistSeat3}")`,
      '--seat-image-4': `url("${LightMistSeat4}")`,
      '--seat-image-5': `url("${LightMistSeat5}")`,
      '--night-cloud': `url("${NightCloudMist}")`,
      '--image-token-front': `url("${LightTokenFront}")`,
      '--image-token-back': `url("${LightTokenBack}")`,
      '--image-reminder-token': `url("${LightReminderToken}")`,
      '--image-other-reminder': `url("${LightOtherReminder}")`,
      '--image-default-avatar': `url("${LightDefaultAvatar}")`,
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

  root.setAttribute('data-appearance', theme.mode)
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
