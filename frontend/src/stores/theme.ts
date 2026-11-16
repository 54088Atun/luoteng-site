import { ref, watch, computed } from 'vue'
import { defineStore } from 'pinia'

/**
 * 主题 / 强调色状态（P1-13 已 TS 化）
 *
 * 三个维度：
 *   - `mode`    用户选择（light / dark / system）
 *   - `resolved`实际生效（system 会被解析为 light / dark，写入 <html data-theme>）
 *   - `accent`  强调色（gold / teal / rose，写入 <html data-accent>）
 *
 * 说明：`data-theme` / `data-accent` 的首帧取值由 index.html 的内联预热脚本完成，
 * 本 store 只负责后续切换与持久化，两者必须使用同一组 key（见下方常量）。
 */
export type ThemeMode = 'light' | 'dark' | 'system'
export type AccentKey = 'aurora' | 'nova' | 'jade'
/** 实际生效的主题（system 解析后只会是 light / dark） */
export type ResolvedTheme = 'light' | 'dark'

const STORAGE_KEY = 'luto-theme'
const ACCENT_KEY = 'luto-accent'
const VALID_THEMES: readonly ThemeMode[] = ['light', 'dark', 'system']
const VALID_ACCENTS: readonly AccentKey[] = ['aurora', 'nova', 'jade']
/** 循环切换顺序（cycle() 用） */
const THEME_CYCLE: readonly ThemeMode[] = ['light', 'dark', 'system']

function isThemeMode(v: unknown): v is ThemeMode {
  return VALID_THEMES.includes(v as ThemeMode)
}
function isAccentKey(v: unknown): v is AccentKey {
  return VALID_ACCENTS.includes(v as AccentKey)
}

function resolveTheme(value: ThemeMode): ResolvedTheme {
  if (value === 'system') {
    return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'
  }
  return value
}

// 站点默认暗色主题：未设置过偏好的访客直接进入深色，仍可在顶栏切换为浅色/跟随系统
const DEFAULT_THEME: ThemeMode = 'dark'
const DEFAULT_ACCENT: AccentKey = 'aurora'

/* 明暗切换时给全站挂一个短暂生效的过渡类（见 aurora.css）：
   直接切 data-theme 会让所有颜色瞬变，硬得像断电。 */
let switchTimer: number | undefined
function withThemeTransition(fn: () => void): void {
  const root = document.documentElement
  root.classList.add('theme-switching')
  fn()
  window.clearTimeout(switchTimer)
  switchTimer = window.setTimeout(() => root.classList.remove('theme-switching'), 340)
}

export const useThemeStore = defineStore('theme', () => {
  const stored = localStorage.getItem(STORAGE_KEY)
  const mode = ref<ThemeMode>(isThemeMode(stored) ? stored : DEFAULT_THEME)
  const resolved = ref<ResolvedTheme>(resolveTheme(mode.value))

  const storedAccent = localStorage.getItem(ACCENT_KEY)
  const accent = ref<AccentKey>(isAccentKey(storedAccent) ? storedAccent : DEFAULT_ACCENT)

  const isDark = computed(() => resolved.value === 'dark')

  function apply(themeValue: ThemeMode): void {
    resolved.value = resolveTheme(themeValue)
    document.documentElement.setAttribute('data-theme', resolved.value)
    applyAccentAttr()
  }

  function applyAccentAttr(): void {
    document.documentElement.setAttribute('data-accent', accent.value)
  }

  function setTheme(value: ThemeMode): void {
    if (!isThemeMode(value)) return
    mode.value = value
    localStorage.setItem(STORAGE_KEY, value)
    withThemeTransition(() => apply(value))
  }

  function setAccent(value: AccentKey): void {
    if (!isAccentKey(value)) return
    accent.value = value
    localStorage.setItem(ACCENT_KEY, value)
    applyAccentAttr()
  }

  function cycleAccent(): void {
    const order = VALID_ACCENTS
    const next = order[(order.indexOf(accent.value) + 1) % order.length]
    setAccent(next)
  }

  function toggle(): void {
    setTheme(isDark.value ? 'light' : 'dark')
  }

  function cycle(): void {
    const next = THEME_CYCLE[(THEME_CYCLE.indexOf(mode.value) + 1) % THEME_CYCLE.length]
    setTheme(next)
  }

  // 监听系统主题变化
  let mediaQuery: MediaQueryList | null = null
  function listenSystem(): void {
    if (mediaQuery) return
    mediaQuery = window.matchMedia('(prefers-color-scheme: dark)')
    mediaQuery.addEventListener('change', () => {
      if (mode.value === 'system') apply('system')
    })
  }

  // 初始化
  function init(): void {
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
