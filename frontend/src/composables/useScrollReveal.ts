import { ref, onMounted, onUnmounted } from 'vue'

interface ScrollRevealOptions {
  threshold?: number
  rootMargin?: string
  revealClass?: string
  visibleClass?: string
  once?: boolean
  /** useScrollRevealGroup 专用：容器内待观察元素的选择器 */
  selector?: string
}

/** 只要求「有 .value 且为元素或 null」，避免对调用方的 Ref 具体元素类型不做过度约束 */
type ElementRefLike = { value: HTMLElement | null }

const defaultOptions = {
  threshold: 0.15,
  rootMargin: '0px 0px -40px 0px',
  revealClass: 'reveal',
  visibleClass: 'reveal-visible',
  once: true
}

export function useScrollReveal(elementRef: ElementRefLike, options: ScrollRevealOptions = {}) {
  const opts = { ...defaultOptions, ...options }
  const isVisible = ref(false)
  let observer: IntersectionObserver | null = null

  onMounted(() => {
    const el = elementRef.value
    if (!el) return

    // 尊重用户减少动画偏好
    const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches
    if (reduceMotion) {
      el.classList.add(opts.visibleClass)
      isVisible.value = true
      return
    }

    el.classList.add(opts.revealClass)

    observer = new IntersectionObserver(
      (entries) => {
        entries.forEach((entry) => {
          if (entry.isIntersecting) {
            el.classList.add(opts.visibleClass)
            isVisible.value = true
            if (opts.once && observer) {
              observer.unobserve(el)
            }
          } else if (!opts.once) {
            el.classList.remove(opts.visibleClass)
            isVisible.value = false
          }
        })
      },
      { threshold: opts.threshold, rootMargin: opts.rootMargin }
    )

    observer.observe(el)
  })

  onUnmounted(() => {
    if (observer) observer.disconnect()
  })

  return { isVisible }
}

export function useScrollRevealGroup(containerRef: ElementRefLike, options: ScrollRevealOptions = {}) {
  const opts = { ...defaultOptions, ...options }
  // once=false 时做双向"渐入渐出"：离开视口淡出、再次进入淡入
  // （注意 options 传入的 once 生效，不再强制 true）
  const once = opts.once !== false
  let observer: IntersectionObserver | null = null
  let mutationObserver: MutationObserver | null = null
  const observed = new WeakSet<Element>()

  onMounted(() => {
    const containerValue = containerRef.value
    if (!containerValue) return
    // 收窄后固化为非空引用：TS 的收窄不会带进下方的函数声明/回调
    const container: HTMLElement = containerValue

    const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches
    const selector = opts.selector || '[data-reveal]'

    function observeItem(el: Element): void {
      if (observed.has(el)) return
      observed.add(el)
      if (reduceMotion) {
        el.classList.add(opts.visibleClass)
      } else {
        el.classList.add(opts.revealClass)
        observer?.observe(el)
      }
    }

    function observeExisting(): void {
      Array.from(container.querySelectorAll(selector)).forEach(observeItem)
    }

    if (!reduceMotion) {
      observer = new IntersectionObserver(
        (entries) => {
          entries.forEach((entry) => {
            if (entry.isIntersecting) {
              entry.target.classList.add(opts.visibleClass)
              if (once) observer?.unobserve(entry.target)
            } else if (!once) {
              // 双向：完全离开视口后淡出回隐藏态，等待再次进入
              entry.target.classList.remove(opts.visibleClass)
            }
          })
        },
        { threshold: opts.threshold, rootMargin: opts.rootMargin }
      )
    }

    // 初始观察已存在的元素
    observeExisting()

    // 监听容器子节点变化，处理异步加载的内容（减少动画偏好下也需要）
    mutationObserver = new MutationObserver(() => {
      observeExisting()
    })
    mutationObserver.observe(container, { childList: true, subtree: true })
  })

  onUnmounted(() => {
    if (observer) observer.disconnect()
    if (mutationObserver) mutationObserver.disconnect()
  })
}
