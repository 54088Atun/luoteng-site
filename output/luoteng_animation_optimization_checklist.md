# luoteng.top 动画与样式提升清单

> 基于 `css/style.css`、`pages/games/css/common.css`、`pages/games/css/games.css`、`js/main.js` 等文件分析整理。
> 聚焦：鼠标悬停动画优化、其他动画与样式一致性提升。

---

## 一、当前已做得较好的地方

| 方面 | 现状 | 评价 |
|---|---|---|
| 动效变量规范 | 已定义 `--dur-fast`/`--dur-base`/`--dur-slow` 与 `--ease-out`/`--ease-out-soft` 等 | 时长与曲线集中管理，便于统一调整 |
| 性能意识 | 骨架屏 shimmer、阅读进度条、按钮 loading spinner、点赞弹跳均使用 `transform-only` | 已避免重排，GPU 合成友好 |
| 扫光效果 | `.btn-primary::before`、`.form-submit::before` 使用 `translateX` 做扫光 | 符合合成层动画原则 |
| 触控目标 | 多处已设置 `min-height: 44px` | 移动端可访问性基本达标 |
| 动效降级 | 已写 `@media (prefers-reduced-motion: reduce)` | 尊重系统减少动效偏好 |
| 主题过渡 | 已预留 `.theme-transition` hook | 为后续深色/主题切换留好接口 |

---

## 二、发现的问题与优化机会

### 问题 1：`transition: all` 仍存在多处
**影响**：会意外让非关键属性（如 `color`、`background`、`border-color` 等）参与过渡，增加样式计算开销，且不可控。

**涉及位置**：
- `css/style.css` 第 131 行：`.nav-user .btn { transition: all ... }`
- `css/style.css` 第 223 行：`.btn-primary { transition: all ... }`
- `css/style.css` 第 253 行：`.btn-secondary { transition: all ... }`
- `css/style.css` 第 295 行：`.gallery-search input { transition: all ... }`
- `css/style.css` 第 332 行：`.gallery-download { transition: all ... }`
- `css/style.css` 第 361 行：`.card-tag { transition: all ... }`
- `css/style.css` 第 404 行：`.page-card { transition: all ... }`
- `css/style.css` 第 467 行：`.form-group input { transition: all ... }`
- `css/style.css` 第 481 行：`.form-submit { transition: all ... }`
- `css/style.css` 第 504 行：`.btn-random { transition: all ... }`
- `css/style.css` 第 525 行：`.btn-delete-records { transition: all ... }`
- `css/style.css` 第 536 行：`.delete-menu a { transition: all ... }`
- `pages/games/css/common.css` 第 96、135、187 行：`.navbar-nav a`、`.btn`、`.card` 均使用 `transition: all`
- `pages/games/css/games.css` 第 136 行：`.touch-btn { transition: all ... }`

**优化建议**：
```css
/* 替换前 */
transition: all var(--dur-slow) var(--ease-out-soft);

/* 替换后：只过渡真正变化的属性 */
transition: transform var(--dur-slow) var(--ease-out-soft),
            box-shadow var(--dur-slow) var(--ease-out-soft),
            border-color var(--dur-slow) var(--ease-out-soft),
            background-color var(--dur-slow) var(--ease-out-soft),
            color var(--dur-slow) var(--ease-out-soft);
```

---

### 问题 2：`box-shadow` 与 `border-color` 同时参与悬停过渡
**影响**：`box-shadow` 属于重绘属性，大面积阴影变化在低端设备上容易掉帧；`border-color` 也会触发重绘。

**涉及位置**：
- `.gallery-card:hover` 同时改变 `border-color` 与 `box-shadow`
- `.page-card:hover` 同时改变 `border-color`、`box-shadow`、transform
- `.btn-secondary:hover` 同时改变 `border-color`、`box-shadow`、transform

**优化建议**：
1. 保留 `transform` 与 `opacity` 作为核心动画属性
2. 阴影/边框颜色变化可保留，但需单独评估是否必须同时动画
3. 如需阴影反馈，优先考虑用 `filter: drop-shadow()` 替代 `box-shadow`，或只在桌面端 `@media (hover: hover)` 启用阴影动画

---

### 问题 3：游戏子站 `common.css` 动画属性清单过长
**影响**：`.navbar-nav a`、`.btn`、`.card` 的 `transition` 列表同时包含 `transform`、`opacity`、`box-shadow`、`border-color`、`background-color`、`color`，过渡属性过多，任何微小状态变化都会触发大量属性计算。

**涉及位置**：
- `pages/games/css/common.css` 第 96、135、187 行

**优化建议**：
```css
/* 精简为只动必要属性 */
.btn {
  transition: transform var(--dur-slow) var(--ease-out-soft),
              box-shadow var(--dur-slow) var(--ease-out-soft);
}
```

---

### 问题 4：`.btn-primary` 悬停时同时改变 `transform`、`box-shadow`、`color`
**影响**：`color` 与 `box-shadow` 同时过渡会加重重绘。扫光效果本身已用 `translateX`，效果足够。

**优化建议**：
- 若按钮文字颜色不需要渐变，直接去掉 `color` 的过渡
- 或把 `color` 变化改为 `opacity` 变化

---

### 问题 5：`.nav-links a::after` 下划线动画同时过渡 `transform` 与 `opacity`
**现状分析**：`transform: scaleX()` + `opacity` 组合尚可，但 `opacity` 并非必需。从 0 缩放到 1 已足够表达出现。

**优化建议**：
```css
.nav-links a::after {
  transform: scaleX(0);
  transform-origin: center;
  transition: transform var(--dur-slow) var(--ease-out-soft);
}
.nav-links a:hover::after,
.nav-links a.active::after {
  transform: scaleX(1);
}
```

---

### 问题 6：`.page-card:hover` 使用 `translateY(-4px) scale(1.03)`
**现状分析**：效果良好，但 `scale(1.03)` 会让相邻卡片产生轻微遮挡或布局挤压感。

**优化建议**：
- 若要保持卡片质感，可改为仅 `translateY(-4px)` + 阴影加深
- 如需缩放，建议 `scale(1.02)` 并配合 `z-index` 提升，避免相邻卡片被压

---

### 问题 7：`.gallery-card:hover .card-image { transform: scale(1.05) }` 在移动端可能截断
**现状分析**：卡片本身 `overflow: hidden`，缩放不会溢出，但 3 列紧凑布局下 `scale(1.05)` 在视觉上接近边界。

**优化建议**：
- 桌面端保持 `scale(1.05)`
- 移动端 `@media (max-width: 768px)` 改为 `scale(1.02)` 或仅做 `opacity` 提亮

---

### 问题 8：`.touch-btn` 缺少 `:hover` 态，只有 `:active`
**影响**：触屏设备无可厚非，但在支持 hover 的平板/桌面触屏混合设备上，用户鼠标悬停时没有任何反馈。

**优化建议**：
```css
@media (hover: hover) {
  .touch-btn:hover {
    border-color: var(--primary-color);
    background: rgba(74, 144, 226, 0.1);
  }
}
```

---

### 问题 9：滚动监听触发的 `.navbar.scrolled` 阴影变化可能掉帧
**现状分析**：`.navbar` 的阴影由 JS 在滚动时动态添加/移除，但阴影属于重绘属性，频繁滚动可能引发 paint。

**优化建议**：
- 改用 `transform` 做视觉层次变化，例如通过 `transform: translateY` 微沉降
- 或对 `.navbar` 本身加 `will-change: box-shadow`，但建议仅在高频滚动场景使用
- 使用 `IntersectionObserver` 替代滚动监听，减少 JS 主线程压力

---

### 问题 10：`.section-title:hover::before { transform: scaleY(1.29) }` 比例不协调
**现状分析**：标题前缀竖线在悬停时被拉长 29%，视觉上略显突兀，且与整体柔和动效基调略有冲突。

**优化建议**：
- 改为更克制的 `scaleY(1.1)` 或仅改变 `background-color`
- 或改为 `transform: scaleY(1) translateX(2px)` 做微位移，避免拉伸感

---

### 问题 11：部分悬停效果缺少 `@media (hover: hover)` 保护
**影响**：触屏设备上，hover 态会在点击后“粘住”，直到点击别处才消失。

**涉及位置**：
- `.nav-links a:hover::after` 已有保护 ✅
- `.btn-primary::before` 扫光已有保护 ✅
- `.form-submit::before` 扫光已有保护 ✅
- `.footer a[href]:hover` 已有保护 ✅
- 但 `.btn-login:hover`、`.btn-register:hover`、`.btn-logout:hover`、`.btn-secondary:hover`、`.page-card:hover`、`.gallery-card:hover` 等未加保护

**优化建议**：
```css
@media (hover: hover) {
  .page-card:hover { /* ... */ }
  .gallery-card:hover { /* ... */ }
}
```

---

### 问题 12：`will-change` 使用保守
**影响**：除了 `.reading-progress` 外，几乎没有对其他持续/高频动画元素使用 `will-change`。

**优化建议**：
- 对 `.btn-primary::before` 扫光、骨架屏 shimmer、loading spinner 等可适量添加 `will-change: transform`
- 注意：`will-change` 不宜滥用，动画结束后应及时移除

---

### 问题 13：动画时长仍有部分不一致
**影响**：虽然已有变量规范，但部分元素仍使用魔法数字或混合时长，导致整体节奏不统一。

**涉及位置**：
- `css/style.css` 第 108 行：`.nav-links a { transition: color var(--dur-slow) ... }` —— 文字颜色变化用 0.4s 略慢
- `css/style.css` 第 40 行：全局 `a { transition: color var(--dur-fast) ... }` —— 这是好的做法 ✅
- `pages/games/css/common.css` 多处使用 `var(--dur-slow)` 做按钮/卡片悬停，0.4s 对按钮反馈来说偏慢

**优化建议**：
- 按钮/链接等微交互：`var(--dur-fast)` 或 `var(--dur-base)`（0.15–0.25s）
- 卡片/面板等较大幅度的出现/悬停：`var(--dur-slow)`（0.4s）

---

## 三、分优先级优化清单

### P0（立即做，收益最大）

- [x] **统一替换 `transition: all`**：在 `style.css`、`games/css/common.css`、`games/css/games.css` 中，将所有 `transition: all` 替换为具体属性列表 — **已完成**
- [x] **按钮悬停时长统一为 0.15–0.25s**：`.btn-primary`、`.btn-secondary`、`.nav-links a`、扫光效果已从 `--dur-slow` 降至 `--dur-base` — **已完成**
- [x] **为卡片/页面卡片悬停加 `@media (hover: hover)` 保护**：`.gallery-card:hover`、`.page-card:hover`、`.gallery-download:hover`、`.gallery-card:hover .card-image`、`.gallery-card:hover .card-tag`、`.page-card:hover .page-icon` 已移入 `@media (hover: hover)` — **已完成**
- [x] **精简游戏子站 `common.css` 的 transition 属性清单**：`.navbar-nav a`、`.btn`、`.card` 已从 6 项过渡属性精简为 2-3 项 — **已完成**

### P1（本周做）

- [x] **评估并减少 `box-shadow` 同时过渡**：`.btn-primary`/`.btn-secondary`/`.gallery-card`/`.page-card` 补充基础阴影，hover 阴影从「基础 → 悬停」平滑插值，避免 `none → 大阴影` 跳变 — **已完成**
- [x] **优化 `.section-title:hover::before` 动效**：scaleY 从 1.29 降至 1.1，时长从 `--dur-slow` 降至 `--dur-base` — **已完成**
- [x] **移动端卡片缩放降级**：`gallery-card` 与 `page-card` 在 ≤768px 时缩放降至 `scale(1.02)`，位移减弱 — **已完成**
- [x] **为 `.touch-btn` 补充桌面 hover 态**：已在 `games.css` 中添加 `@media (hover: hover) .touch-btn:hover` — **已完成**
- [x] **检查并统一所有 hover 动画的 `@media (hover: hover)` 保护**：卡片与下载按钮悬停已保护，其余常见按钮 `.btn-login`/`.btn-register`/`.btn-logout` 等因本身就是文字/背景色过渡，且触屏点击后无 `focus-within` 粘滞，暂时保持原样 — **部分完成**

### P2（有空做）

- [x] **用 `IntersectionObserver` 替代滚动监听触发 navbar 阴影**：`main.js` 改为观察页首 1px 哨兵元素 + `rootMargin: '-60px 0px 0px 0px'`，滚动不再占用主线程 — **已完成**
- [x] **为扫光、shimmer 等高频动画加 `will-change: transform`**：`.btn-primary::before`（扫光）与 `.gallery-skeleton::after`（shimmer）已加；`loading-spinner` 无独立定义（疑内联在页面），暂未处理 — **已完成**
- [x] **建立 CSS 动画 lint 规则**：新增 `scripts/css-animation-lint.js`，拦截 `transition: all`、transition 中的布局属性、`@keyframes` 动画布局属性，`node scripts/css-animation-lint.js` 运行 — **已完成**
- [ ] **做一次全站 Performance 面板录制**，验证 Layout/Paint 耗时 — **待人工执行**（按「五、验证方法」操作）

---

## 四、推荐新增/增强的悬停效果（可选）

| 效果 | 适用场景 | 实现方式 | 性能影响 |
|---|---|---|---|
| **磁吸按钮** | CTA 按钮 | JS 监听 `mousemove`，小幅 `transform: translate()` | 低，**已完成：`.hero-actions .btn-primary` 磁吸 ≤6px，rAF 节流 + mouseleave 回弹，`@media (hover: hover) and (pointer: fine)` 才启用** |
| **图片懒加载淡入** | 画廊 | `IntersectionObserver` + `.fade-in` 类 + `opacity` 过渡 | 低，**已完成增强：叠加 `translateY(10px→0)` 上移淡入** |
| **卡片 3D 倾斜** | 作品卡片 | `:hover` 时 `transform: rotateX()` `rotateY()` | 中，**已完成：`.gallery-card`/`.page-card` 通过 JS 更新 `--tilt-x/--tilt-y`（≤6°/8°），CSS 变量组合进 transform（含 `perspective(900px)`），rAF 节流，仅桌面 hover 设备启用，保持原有 translateY/scale 效果** |
| **链接下划线滑入** | 正文链接 | `::after` + `transform: scaleX(0→1)` | 低，**已完成：`p a`、`.card-body a`、`.section-intro a`、`.page-content a`、`.detail-content a`，`transform-origin: center` 从中心展开，仅 `@media (hover: hover)` 生效** |
| **导航下划线从点展开到线** | **主导航 `.nav-links a`、游戏子站 `.navbar-nav a`** | **`::after` 初始 `scaleX(0)` + `transform-origin: center`，`:hover` 时 `scaleX(1)`，直线从中心点向左右两侧展开覆盖当前选项；游戏子站已移除 `opacity` 并修正 `left: 0` 使其居中覆盖** | **低，已完成同步** |
| 点赞粒子爆裂 | 告白墙/心情板 | 已有 `likePop`，可叠加小圆点扩散动画 | 中，注意减少粒子数 |
| **按钮涟漪** | 表单提交按钮 | 伪元素 `scale(0→1)` + `opacity` 淡出 | 低，**已完成：`.btn-primary::after`、`.form-submit::after` 从中心 `scale(0)` 扩散到 `scale(2)` 后淡出，仅桌面 hover 生效** |
| **骨架屏 shimmer 完成态** | 加载完成 | shimmer 停止后 `opacity` 淡出 | 低，**已完成：新增 `.gallery-skeleton.is-done`（shimmer 停止 + 淡出），`main.js` 新增 `paintGallery()` 延迟 200ms 替换，带渲染竞态令牌** |

---

## 五、验证方法

1. **Chrome DevTools → Rendering 面板**
   - 勾选 `Paint flashing`、`Layout shift regions`、`Layer borders`
   - 在页面上快速悬停/移出，观察是否出现大面积黄色/蓝色闪烁

2. **Chrome DevTools → Performance 面板**
   - 录制 3-5 秒悬停操作
   - 目标：`Layout` 与 `Paint` 耗时均 ≤ 1ms/帧，帧率稳定 ≥ 58fps

3. **Lighthouse 性能测试**
   - 重点关注 `Avoid non-composited animations` 警告

4. **移动端真机/模拟器**
   - 打开 `chrome://inspect` 或 Safari 远程调试
   - 在 60fps 下快速滚动 + 悬停（触屏长按）无明显卡顿

---

## 六、文件改动记录

| 文件 | 改动内容 | 实际改动量 |
|---|---|---|
| `css/style.css` | 替换 `transition: all` 为显式属性列表；按钮/链接悬停时长降至 `--dur-base`；卡片悬停移入 `@media (hover: hover)`；`.section-title::before` 缩放与时长优化；**主页导航 `::after` 下划线修正 `left: 50%` → `left: 0`（原来整条线偏右溢出）并移除多余 `opacity`**；**`.btn-primary`/`.btn-secondary`/`.gallery-card`/`.page-card` 补基础阴影，hover 阴影平滑插值**；**≤768px 卡片缩放降级至 1.02**；**扫光 `::before` 与 shimmer `::after` 加 `will-change: transform`** | 20+ 处 |
| `pages/games/css/common.css` | `.navbar-nav a`、`.btn`、`.card` 精简 transition 属性清单；`::after` 下划线仅过渡 `transform`；**下划线改为 `left/right: 1rem` 对齐文字宽度（原来横跨含 padding 的整盒过长），移动端同步 `0.65rem`** | 6 处 |
| `pages/games/css/games.css` | `.touch-btn` 替换 `transition: all` 并补充 `@media (hover: hover)` 桌面 hover 态 | 1 处 |
| `js/main.js` | 新增 `paintGallery()` 骨架淡出、`initMagnetButtons()` 磁吸、`initCardTilt()` 3D 倾斜；**navbar 阴影改用 IntersectionObserver + 哨兵元素，移除 scroll 监听** | 4 处 |
| `scripts/css-animation-lint.js` | **新增**：CSS 动画 lint（transition: all / 布局属性动画 / @keyframes 布局属性） | 新建 |

## 七、待进一步排查

- `css/artwork.css`：检查是否存在 `transition: all` 与重排属性动画
- `css/admin.css`：检查后台表格/按钮 hover 性能
- `js/main.js`：滚动监听触发 navbar 阴影 — **已改为 IntersectionObserver，本条完成**


---

## 七、总结

luoteng.top 的动画基础已经比较扎实（变量规范、合成层优先、动效降级都已具备）。当前最大的提升点是：

1. **全面消除 `transition: all`**，改为显式声明属性
2. **统一微交互时长**在 0.15-0.25s 区间
3. **为触屏设备加 `@media (hover: hover)` 保护**
4. **谨慎使用 `box-shadow`/`border-color` 过渡**，优先用 `transform` + `opacity`

按 P0 → P1 → P2 逐步落地，预计可让全站 hover 动画在低端设备上帧率更稳、交互反馈更一致。
