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
  const opts = { ...defaultOptions, ...options, once: true }
  let observer = null

  onMounted(() => {
    const container = containerRef.value
    if (!container) return

    const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches
    const items = Array.from(container.querySelectorAll(opts.selector || '[data-reveal]'))

    if (reduceMotion) {
      items.forEach((el) => el.classList.add(opts.visibleClass))
      return
    }

    items.forEach((el) => el.classList.add(opts.revealClass))

    observer = new IntersectionObserver(
      (entries) => {
        entries.forEach((entry) => {
          if (entry.isIntersecting) {
            entry.target.classList.add(opts.visibleClass)
            if (opts.once && observer) observer.unobserve(entry.target)
          }
        })
      },
      { threshold: opts.threshold, rootMargin: opts.rootMargin }
    )

    items.forEach((el) => observer.observe(el))
  })

  onUnmounted(() => {
    if (observer) observer.disconnect()
  })
}
