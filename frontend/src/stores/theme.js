import { ref, watch, computed } from 'vue'
import { defineStore } from 'pinia'

const STORAGE_KEY = 'luto-theme'
const ACCENT_KEY = 'luto-accent'
const VALID_THEMES = ['light', 'dark', 'system']
const VALID_ACCENTS = ['gold', 'teal', 'rose']

function resolveTheme(value) {
  if (value === 'system' || !VALID_THEMES.includes(value)) {
    return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'
  }
  return value
}

// 站点默认暗色主题：未设置过偏好的访客直接进入深色，仍可在顶栏切换为浅色/跟随系统
const DEFAULT_THEME = 'dark'
const DEFAULT_ACCENT = 'gold'

export const useThemeStore = defineStore('theme', () => {
  const stored = localStorage.getItem(STORAGE_KEY) || DEFAULT_THEME
  const mode = ref(VALID_THEMES.includes(stored) ? stored : DEFAULT_THEME)
  const resolved = ref(resolveTheme(mode.value))

  const storedAccent = localStorage.getItem(ACCENT_KEY) || DEFAULT_ACCENT
  const accent = ref(VALID_ACCENTS.includes(storedAccent) ? storedAccent : DEFAULT_ACCENT)

  const isDark = computed(() => resolved.value === 'dark')

  function apply(themeValue) {
    resolved.value = resolveTheme(themeValue)
    document.documentElement.setAttribute('data-theme', resolved.value)
    applyAccentAttr()
  }

  function applyAccentAttr() {
    document.documentElement.setAttribute('data-accent', accent.value)
  }

  function setTheme(value) {
    if (!VALID_THEMES.includes(value)) return
    mode.value = value
    localStorage.setItem(STORAGE_KEY, value)
    apply(value)
  }

  function setAccent(value) {
    if (!VALID_ACCENTS.includes(value)) return
    accent.value = value
    localStorage.setItem(ACCENT_KEY, value)
    applyAccentAttr()
  }

  function cycleAccent() {
    const order = VALID_ACCENTS
    const next = order[(order.indexOf(accent.value) + 1) % order.length]
    setAccent(next)
  }

  function toggle() {
    setTheme(isDark.value ? 'light' : 'dark')
  }

  function cycle() {
    const order = ['light', 'dark', 'system']
    const next = order[(order.indexOf(mode.value) + 1) % order.length]
    setTheme(next)
  }

  // 监听系统主题变化
  let mediaQuery = null
  function listenSystem() {
    if (mediaQuery) return
    mediaQuery = window.matchMedia('(prefers-color-scheme: dark)')
    mediaQuery.addEventListener('change', () => {
      if (mode.value === 'system') apply('system')
    })
  }

  // 初始化
  function init() {
    apply(mode.value)
    listenSystem()
  }

  watch(mode, (v) => apply(v))

  return {
    mode,
    resolved,
    isDark,
    accent,
    setTheme,
    setAccent,
    cycleAccent,
    toggle,
    cycle,
    init
  }
})
