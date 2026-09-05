import { ref, onMounted, onUnmounted } from 'vue'

const defaultOptions = {
  threshold: 0.15,
  rootMargin: '0px 0px -40px 0px',
  revealClass: 'reveal',
  visibleClass: 'reveal-visible',
  once: true
}

export function useScrollReveal(elementRef, options = {}) {
  const opts = { ...defaultOptions, ...options }
  const isVisible = ref(false)
  let observer = null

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

export function useScrollRevealGroup(containerRef, options = {}) {
  const opts = { ...defaultOptions, ...options }
  // once=false 时做双向"渐入渐出"：离开视口淡出、再次进入淡入
  // （注意 options 传入的 once 生效，不再强制 true）
  const once = opts.once !== false
  let observer = null
  let mutationObserver = null
  const observed = new WeakSet()

  onMounted(() => {
    const container = containerRef.value
    if (!container) return

    const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches
    const selector = opts.selector || '[data-reveal]'

    function observeItem(el) {
      if (observed.has(el)) return
      observed.add(el)
      if (reduceMotion) {
        el.classList.add(opts.visibleClass)
      } else {
        el.classList.add(opts.revealClass)
        if (observer) observer.observe(el)
      }
    }

    function observeExisting() {
      Array.from(container.querySelectorAll(selector)).forEach(observeItem)
    }

    if (!reduceMotion) {
      observer = new IntersectionObserver(
        (entries) => {
          entries.forEach((entry) => {
            if (entry.isIntersecting) {
              entry.target.classList.add(opts.visibleClass)
              if (once) observer.unobserve(entry.target)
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
