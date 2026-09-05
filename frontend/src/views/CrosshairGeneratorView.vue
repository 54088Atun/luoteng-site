<template>
  <div class="app-container">
    <!-- 顶部导航 -->
    <header class="app-header">
      <div class="logo">
        <span class="logo-icon">🎯</span>
        <h1>无畏契约准星生成器 <span class="pro-badge">PRO</span></h1>
      </div>
      <nav class="nav-tabs">
        <button
          v-for="tab in tabs"
          :key="tab.id"
          :class="['nav-tab', { active: currentTab === tab.id }]"
          @click="currentTab = tab.id"
        >
          <span class="tab-icon">{{ tab.icon }}</span>
          {{ tab.name }}
        </button>
      </nav>
    </header>

    <main class="main-content">
      <!-- ========== 步骤1: DPI设置 ========== -->
      <section v-show="currentTab === 'dpi'" class="tab-panel">
        <div class="panel-card">
          <h2 class="panel-title">🖱️ 鼠标 DPI 与灵敏度设置</h2>
          <p class="panel-desc">输入你的鼠标DPI和游戏内灵敏度，系统将计算eDPI并为后续准星推荐提供依据</p>

          <div class="form-grid">
            <div class="form-group">
              <label>鼠标 DPI</label>
              <input type="number" v-model.number="dpi" min="100" max="25600" placeholder="例如: 800" />
              <div class="input-hint">常见范围: 400 / 800 / 1600</div>
            </div>
            <div class="form-group">
              <label>游戏内灵敏度</label>
              <input type="number" v-model.number="sensitivity" min="0.1" max="10" step="0.1" placeholder="例如: 0.45" />
              <div class="input-hint">Valorant 设置 → 常规 → 灵敏度</div>
            </div>
          </div>

          <div class="edpi-display" v-if="dpi > 0 && sensitivity > 0">
            <div class="edpi-value">
              <span class="edpi-label">你的 eDPI</span>
              <span class="edpi-number">{{ edpi }}</span>
            </div>
            <div class="edpi-rating" :class="edpiRating.class">
              <span class="rating-icon">{{ edpiRating.icon }}</span>
              <span class="rating-text">{{ edpiRating.text }}</span>
            </div>
          </div>

          <div class="edpi-reference">
            <h3>📊 eDPI 参考范围</h3>
            <div class="ref-grid">
              <div class="ref-item low"><span>低灵敏度</span><span>200 - 350</span></div>
              <div class="ref-item mid"><span>中灵敏度</span><span>350 - 600</span></div>
              <div class="ref-item high"><span>高灵敏度</span><span>600 - 1000+</span></div>
            </div>
          </div>

          <button class="btn-primary btn-large" @click="goToTab('reaction')" :disabled="dpi <= 0 || sensitivity <= 0">
            下一步：进行反应测试 →
          </button>
        </div>
      </section>

      <!-- ========== 步骤2: 反应测试 ========== -->
      <section v-show="currentTab === 'reaction'" class="tab-panel">
        <div class="panel-card">
          <h2 class="panel-title">⚡ 反应速度测试</h2>
          <p class="panel-desc">等待背景颜色变为绿色后立即点击，测试你的反应速度。共5轮，取平均值。</p>

          <div class="reaction-test-area"
               :class="reactionState"
               @click="handleReactionClick">
            <div class="reaction-content">
              <template v-if="reactionPhase === 'idle'">
                <div class="reaction-icon">👆</div>
                <div class="reaction-text">点击开始测试</div>
              </template>
              <template v-else-if="reactionPhase === 'waiting'">
                <div class="reaction-icon">⏳</div>
                <div class="reaction-text">等待绿色出现...</div>
                <div class="reaction-subtext">不要提前点击！</div>
              </template>
              <template v-else-if="reactionPhase === 'ready'">
                <div class="reaction-icon">🟢</div>
                <div class="reaction-text big">点击！</div>
              </template>
              <template v-else-if="reactionPhase === 'result'">
                <div class="reaction-icon">✅</div>
                <div class="reaction-time">{{ lastReactionTime }} ms</div>
                <div class="reaction-subtext">第 {{ reactionRound }} / 5 轮</div>
              </template>
              <template v-else-if="reactionPhase === 'tooEarly'">
                <div class="reaction-icon">❌</div>
                <div class="reaction-text">太早了！</div>
                <div class="reaction-subtext">点击重试本轮</div>
              </template>
              <template v-else-if="reactionPhase === 'complete'">
                <div class="reaction-icon">🏆</div>
                <div class="reaction-time">{{ avgReactionTime }} ms</div>
                <div class="reaction-subtext">平均反应时间</div>
                <div class="reaction-rating" :class="reactionRating.class">
                  {{ reactionRating.text }}
                </div>
              </template>
            </div>
          </div>

          <div class="reaction-rounds" v-if="reactionTimes.length > 0">
            <span v-for="(t, i) in reactionTimes" :key="i" class="round-chip">
              第{{ i + 1 }}轮: {{ t }}ms
            </span>
          </div>

          <div class="button-row">
            <button class="btn-secondary" @click="resetReactionTest" v-if="reactionPhase !== 'idle'">
              🔄 重新测试
            </button>
            <button class="btn-primary" @click="goToTab('aim')" :disabled="reactionPhase !== 'complete'">
              下一步：瞄准测试 →
            </button>
          </div>
        </div>
      </section>

      <!-- ========== 步骤3: 瞄准测试 ========== -->
      <section v-show="currentTab === 'aim'" class="tab-panel">
        <div class="panel-card">
          <h2 class="panel-title">🎯 Aimlabs 瞄准测试</h2>
          <p class="panel-desc">移动鼠标准星碰到目标即触发得分，无需点击。30秒内尽可能多命中目标。</p>

          <div class="aim-test-header">
            <div class="aim-stat">
              <span class="stat-label">⏱️ 剩余时间</span>
              <span class="stat-value" :class="{ warning: aimTimeLeft <= 5 }">{{ aimTimeLeft }}s</span>
            </div>
            <div class="aim-stat">
              <span class="stat-label">🎯 命中数</span>
              <span class="stat-value">{{ aimHits }}</span>
            </div>
            <div class="aim-stat">
              <span class="stat-label">⚡ 命中率</span>
              <span class="stat-value">{{ aimAccuracy }}%</span>
            </div>
          </div>

          <div class="aim-test-area"
               ref="aimAreaRef"
               :class="{ 'aim-active': aimPhase === 'playing' }"
               @mousemove="handleAimMouseMove"
               @mouseenter="aimMouseInArea = true"
               @mouseleave="aimMouseInArea = false">
            <!-- 自定义准星光标 -->
            <div v-if="aimPhase === 'playing' && aimMouseInArea"
                 class="custom-crosshair"
                 :style="{ left: aimMouseX + 'px', top: aimMouseY + 'px' }">
              <div class="ch-dot"></div>
              <div class="ch-line ch-top"></div>
              <div class="ch-line ch-bottom"></div>
              <div class="ch-line ch-left"></div>
              <div class="ch-line ch-right"></div>
            </div>

            <div v-if="aimPhase === 'idle'" class="aim-overlay">
              <div class="aim-icon">🎯</div>
              <div class="aim-text">点击开始瞄准测试</div>
              <div class="aim-subtext">30秒 · 鼠标碰到目标即得分</div>
              <button class="btn-primary" @click.stop="startAimTest">开始测试</button>
            </div>

            <div v-if="aimPhase === 'countdown'" class="aim-overlay">
              <div class="aim-countdown">{{ aimCountdownNum }}</div>
              <div class="aim-subtext">准备...</div>
            </div>

            <!-- 目标 -->
            <div v-if="aimPhase === 'playing' && aimTarget"
                 class="aim-target"
                 :style="{ left: aimTarget.x + 'px', top: aimTarget.y + 'px' }">
              <div class="target-ring outer"></div>
              <div class="target-ring mid"></div>
              <div class="target-ring inner"></div>
              <div class="target-center"></div>
            </div>

            <!-- 命中特效 -->
            <div v-for="hit in aimHitEffects" :key="hit.id"
                 class="hit-effect"
                 :style="{ left: hit.x + 'px', top: hit.y + 'px' }">
              +1
            </div>

            <div v-if="aimPhase === 'complete'" class="aim-overlay">
              <div class="aim-icon">🏆</div>
              <div class="aim-result-score">{{ aimHits }}</div>
              <div class="aim-subtext">30秒内命中目标数</div>
              <div class="aim-result-detail">
                <span>命中率: {{ aimAccuracy }}%</span>
                <span>平均反应: {{ aimAvgReaction }}ms</span>
              </div>
              <div class="aim-rating" :class="aimRating.class">{{ aimRating.text }}</div>
              <button class="btn-primary" @click.stop="resetAimTest">🔄 再测一次</button>
            </div>
          </div>

          <div class="button-row">
            <button class="btn-secondary" @click="resetAimTest" v-if="aimPhase !== 'idle'">
              重置测试
            </button>
            <button class="btn-primary" @click="goToTab('generator')" :disabled="aimPhase !== 'complete'">
              生成我的专属准星 →
            </button>
          </div>
        </div>
      </section>

      <!-- ========== 步骤4: 准星生成器 ========== -->
      <section v-show="currentTab === 'generator'" class="tab-panel">
        <div class="generator-layout">
          <!-- 左侧：控制面板 -->
          <div class="control-panel">
            <div class="panel-card">
              <h2 class="panel-title">⚙️ 准星参数设置</h2>

              <!-- 智能推荐 -->
              <div class="smart-recommend">
                <button class="btn-smart" @click="applySmartRecommendation" :disabled="!canRecommend">
                  🧠 智能推荐（基于测试结果）
                </button>
                <div v-if="!canRecommend" class="recommend-hint">
                  完成DPI设置、反应测试和瞄准测试后可使用智能推荐
                </div>
              </div>

              <!-- 枪械选择 -->
              <div class="form-group">
                <label>🔫 选择枪械</label>
                <select v-model="selectedWeapon">
                  <option v-for="w in weapons" :key="w.id" :value="w.id">{{ w.name }}</option>
                </select>
              </div>

              <!-- 准星类型 -->
              <div class="form-group">
                <label>🎨 准星类型</label>
                <div class="crosshair-types">
                  <button v-for="ct in crosshairTypes" :key="ct.id"
                          :class="['type-btn', { active: crosshairConfig.type === ct.id }]"
                          @click="setCrosshairType(ct.id)">
                    <span class="type-icon">{{ ct.icon }}</span>
                    <span class="type-name">{{ ct.name }}</span>
                  </button>
                </div>
              </div>

              <!-- 颜色设置 -->
              <div class="form-group">
                <label>🎨 准星颜色</label>
                <div class="color-picker-row">
                  <input type="color" v-model="crosshairConfig.color" class="color-input" />
                  <input type="text" v-model="crosshairConfig.color" class="color-text" />
                </div>
                <div class="preset-colors">
                  <button v-for="c in presetColors" :key="c"
                          class="preset-color"
                          :style="{ background: c }"
                          @click="crosshairConfig.color = c"
                          :title="c"></button>
                </div>
              </div>

              <!-- 基础参数 -->
              <div class="params-section">
                <h3>📐 基础参数</h3>

                <div class="slider-group">
                  <div class="slider-label">
                    <span>准星大小</span>
                    <span class="slider-value">{{ crosshairConfig.size }}</span>
                  </div>
                  <input type="range" v-model.number="crosshairConfig.size" min="1" max="20" />
                </div>

                <div class="slider-group">
                  <div class="slider-label">
                    <span>线条粗细</span>
                    <span class="slider-value">{{ crosshairConfig.thickness }}</span>
                  </div>
                  <input type="range" v-model.number="crosshairConfig.thickness" min="1" max="10" />
                </div>

                <div class="slider-group">
                  <div class="slider-label">
                    <span>中心点大小</span>
                    <span class="slider-value">{{ crosshairConfig.centerDotSize }}</span>
                  </div>
                  <input type="range" v-model.number="crosshairConfig.centerDotSize" min="0" max="8" />
                </div>

                <div class="slider-group">
                  <div class="slider-label">
                    <span>内十字线长度</span>
                    <span class="slider-value">{{ crosshairConfig.innerLength }}</span>
                  </div>
                  <input type="range" v-model.number="crosshairConfig.innerLength" min="0" max="20" />
                </div>

                <div class="slider-group">
                  <div class="slider-label">
                    <span>内十字线间距</span>
                    <span class="slider-value">{{ crosshairConfig.innerOffset }}</span>
                  </div>
                  <input type="range" v-model.number="crosshairConfig.innerOffset" min="0" max="15" />
                </div>

                <div class="slider-group">
                  <div class="slider-label">
                    <span>外十字线长度</span>
                    <span class="slider-value">{{ crosshairConfig.outerLength }}</span>
                  </div>
                  <input type="range" v-model.number="crosshairConfig.outerLength" min="0" max="25" />
                </div>

                <div class="slider-group">
                  <div class="slider-label">
                    <span>外十字线间距</span>
                    <span class="slider-value">{{ crosshairConfig.outerOffset }}</span>
                  </div>
                  <input type="range" v-model.number="crosshairConfig.outerOffset" min="0" max="20" />
                </div>
              </div>

              <!-- 开关选项 -->
              <div class="params-section">
                <h3>🔘 开关选项</h3>
                <div class="toggle-list">
                  <label class="toggle-item">
                    <input type="checkbox" v-model="crosshairConfig.showCenterDot" />
                    <span>显示中心点</span>
                  </label>
                  <label class="toggle-item">
                    <input type="checkbox" v-model="crosshairConfig.showInnerLines" />
                    <span>显示内十字线</span>
                  </label>
                  <label class="toggle-item">
                    <input type="checkbox" v-model="crosshairConfig.showOuterLines" />
                    <span>显示外十字线</span>
                  </label>
                  <label class="toggle-item">
                    <input type="checkbox" v-model="crosshairConfig.showOutline" />
                    <span>显示轮廓线</span>
                  </label>
                  <label class="toggle-item">
                    <input type="checkbox" v-model="crosshairConfig.firingError" />
                    <span>射击误差扩散</span>
                  </label>
                  <label class="toggle-item">
                    <input type="checkbox" v-model="crosshairConfig.movementError" />
                    <span>移动误差扩散</span>
                  </label>
                </div>
              </div>

              <!-- 轮廓线参数 -->
              <div class="params-section" v-if="crosshairConfig.showOutline">
                <h3>🔲 轮廓线设置</h3>
                <div class="slider-group">
                  <div class="slider-label">
                    <span>轮廓线粗细</span>
                    <span class="slider-value">{{ crosshairConfig.outlineThickness }}</span>
                  </div>
                  <input type="range" v-model.number="crosshairConfig.outlineThickness" min="0" max="5" />
                </div>
                <div class="slider-group">
                  <div class="slider-label">
                    <span>轮廓线透明度</span>
                    <span class="slider-value">{{ crosshairConfig.outlineOpacity }}</span>
                  </div>
                  <input type="range" v-model.number="crosshairConfig.outlineOpacity" min="0" max="100" />
                </div>
              </div>
            </div>
          </div>

          <!-- 右侧：预览和代码 -->
          <div class="preview-panel">
            <!-- 准星预览 -->
            <div class="panel-card">
              <h2 class="panel-title">👁️ 准星预览</h2>
              <div class="preview-area">
                <div class="preview-bg">
                  <div class="preview-crosshair" ref="previewCrosshairRef">
                    <!-- 中心点 -->
                    <div v-if="crosshairConfig.showCenterDot"
                         class="pc-dot"
                         :style="dotStyle"></div>
                    <!-- 内十字线 -->
                    <template v-if="crosshairConfig.showInnerLines">
                      <div class="pc-line pc-inner-top" :style="innerLineStyle('top')"></div>
                      <div class="pc-line pc-inner-bottom" :style="innerLineStyle('bottom')"></div>
                      <div class="pc-line pc-inner-left" :style="innerLineStyle('left')"></div>
                      <div class="pc-line pc-inner-right" :style="innerLineStyle('right')"></div>
                    </template>
                    <!-- 外十字线 -->
                    <template v-if="crosshairConfig.showOuterLines">
                      <div class="pc-line pc-outer-top" :style="outerLineStyle('top')"></div>
                      <div class="pc-line pc-outer-bottom" :style="outerLineStyle('bottom')"></div>
                      <div class="pc-line pc-outer-left" :style="outerLineStyle('left')"></div>
                      <div class="pc-line pc-outer-right" :style="outerLineStyle('right')"></div>
                    </template>
                    <!-- 创意准星叠加层 -->
                    <div v-if="crosshairConfig.type !== 'default'" class="creative-overlay" :class="'creative-' + crosshairConfig.type">
                      <span class="creative-icon">{{ getCreativeIcon() }}</span>
                    </div>
                  </div>
                </div>
                <div class="preview-controls">
                  <button @click="previewBg = 'dark'" :class="{ active: previewBg === 'dark' }">深色背景</button>
                  <button @click="previewBg = 'light'" :class="{ active: previewBg === 'light' }">浅色背景</button>
                  <button @click="previewBg = 'game'" :class="{ active: previewBg === 'game' }">游戏场景</button>
                </div>
              </div>
            </div>

            <!-- 测试结果摘要 -->
            <div class="panel-card" v-if="hasTestResults">
              <h2 class="panel-title">📊 你的测试数据</h2>
              <div class="test-summary">
                <div class="summary-item">
                  <span class="sum-label">eDPI</span>
                  <span class="sum-value">{{ edpi }}</span>
                </div>
                <div class="summary-item">
                  <span class="sum-label">反应时间</span>
                  <span class="sum-value">{{ avgReactionTime }}ms</span>
                </div>
                <div class="summary-item">
                  <span class="sum-label">瞄准命中</span>
                  <span class="sum-value">{{ aimHits }}次</span>
                </div>
                <div class="summary-item">
                  <span class="sum-label">命中率</span>
                  <span class="sum-value">{{ aimAccuracy }}%</span>
                </div>
              </div>
            </div>

            <!-- 准星代码 -->
            <div class="panel-card">
              <h2 class="panel-title">📋 准星代码</h2>
              <div class="code-display">
                <code>{{ crosshairCode }}</code>
              </div>
              <div class="code-actions">
                <button class="btn-copy" @click="copyCode" :class="{ copied: codeCopied }">
                  {{ codeCopied ? '✅ 已复制!' : '📋 复制代码' }}
                </button>
              </div>
              <div class="code-instructions">
                <h4>📖 使用方法：</h4>
                <ol>
                  <li>打开无畏契约 → 设置 → 准星</li>
                  <li>点击「导入准星代码」</li>
                  <li>粘贴上方代码并确认</li>
                  <li>选择对应枪械配置文件应用</li>
                </ol>
              </div>
            </div>

            <!-- 枪械配置管理 -->
            <div class="panel-card">
              <h2 class="panel-title">🔫 枪械准星配置</h2>
              <p class="panel-desc">为不同枪械保存独立的准星配置</p>
              <div class="weapon-config-list">
                <div v-for="w in weapons" :key="w.id"
                     :class="['weapon-config-item', { active: selectedWeapon === w.id }]"
                     @click="selectWeapon(w.id)">
                  <span class="weapon-name">{{ w.name }}</span>
                  <span class="weapon-category">{{ w.category }}</span>
                  <span v-if="weaponConfigs[w.id]" class="weapon-saved">✓ 已配置</span>
                  <span v-else class="weapon-unsaved">未配置</span>
                </div>
              </div>
              <button class="btn-secondary btn-full" @click="saveCurrentWeaponConfig">
                💾 保存当前枪械配置
              </button>
            </div>
          </div>
        </div>
      </section>
    </main>

    <!-- 底部 -->
    <footer class="app-footer">
      <p>🎯 无畏契约准星生成器 Pro | 基于你的个人习惯定制专属准星</p>
      <p class="footer-beian">
        <a href="https://beian.mps.gov.cn/#/query/webSearch?code=52012102005239" rel="noreferrer" target="_blank">
          <img src="/images/beian.png" alt="公安备案图标" width="16" height="16" loading="lazy" />
          贵公网安备52012102005239号
        </a>
      </p>
      <router-link to="/extras" class="back-to-site">← 返回小小众小页面</router-link>
    </footer>
  </div>
</template>

<script setup>
import { ref, computed, reactive, onMounted, onUnmounted, watch } from 'vue'

// ========== 导航 ==========
const tabs = [
  { id: 'dpi', name: 'DPI设置', icon: '🖱️' },
  { id: 'reaction', name: '反应测试', icon: '⚡' },
  { id: 'aim', name: '瞄准测试', icon: '🎯' },
  { id: 'generator', name: '准星生成', icon: '⚙️' }
]
const currentTab = ref('dpi')
const goToTab = (id) => { currentTab.value = id }

// ========== DPI 设置 ==========
const dpi = ref(800)
const sensitivity = ref(0.45)
const edpi = computed(() => Math.round(dpi.value * sensitivity.value * 10) / 10)

const edpiRating = computed(() => {
  const e = edpi.value
  if (e < 350) return { class: 'low', icon: '🎯', text: '低灵敏度 - 精准定位型，适合长枪位' }
  if (e < 600) return { class: 'mid', icon: '⚖️', text: '中灵敏度 - 平衡型，适应性最强' }
  return { class: 'high', icon: '⚡', text: '高灵敏度 - 快速转身型，适合近距离' }
})

// ========== 反应测试 ==========
const reactionPhase = ref('idle') // idle, waiting, ready, result, tooEarly, complete
const reactionTimes = ref([])
const reactionRound = ref(0)
const lastReactionTime = ref(0)
const avgReactionTime = ref(0)
let reactionTimer = null
let reactionStartTime = 0

const reactionState = computed(() => {
  return {
    idle: reactionPhase.value === 'idle',
    waiting: reactionPhase.value === 'waiting',
    ready: reactionPhase.value === 'ready',
    result: reactionPhase.value === 'result',
    tooEarly: reactionPhase.value === 'tooEarly',
    complete: reactionPhase.value === 'complete'
  }
})

const reactionRating = computed(() => {
  const t = avgReactionTime.value
  if (t < 200) return { class: 'excellent', text: '🏆 神级反应！职业选手水平' }
  if (t < 250) return { class: 'great', text: '⭐ 优秀反应，高于平均水平' }
  if (t < 300) return { class: 'good', text: '👍 良好反应，普通玩家水平' }
  if (t < 350) return { class: 'normal', text: '😊 一般反应，可通过练习提升' }
  return { class: 'slow', text: '💪 偏慢反应，建议多练习瞄准' }
})

const startReactionRound = () => {
  reactionPhase.value = 'waiting'
  const delay = 1500 + Math.random() * 3000
  reactionTimer = setTimeout(() => {
    reactionPhase.value = 'ready'
    reactionStartTime = performance.now()
  }, delay)
}

const handleReactionClick = () => {
  if (reactionPhase.value === 'idle') {
    reactionRound.value = 1
    startReactionRound()
  } else if (reactionPhase.value === 'waiting') {
    clearTimeout(reactionTimer)
    reactionPhase.value = 'tooEarly'
  } else if (reactionPhase.value === 'ready') {
    const time = Math.round(performance.now() - reactionStartTime)
    lastReactionTime.value = time
    reactionTimes.value.push(time)
    reactionPhase.value = 'result'

    if (reactionRound.value >= 5) {
      avgReactionTime.value = Math.round(reactionTimes.value.reduce((a, b) => a + b, 0) / reactionTimes.value.length)
      setTimeout(() => { reactionPhase.value = 'complete' }, 1000)
    } else {
      setTimeout(() => {
        reactionRound.value++
        startReactionRound()
      }, 1200)
    }
  } else if (reactionPhase.value === 'tooEarly') {
    startReactionRound()
  } else if (reactionPhase.value === 'complete') {
    resetReactionTest()
  }
}

const resetReactionTest = () => {
  clearTimeout(reactionTimer)
  reactionPhase.value = 'idle'
  reactionTimes.value = []
  reactionRound.value = 0
  lastReactionTime.value = 0
  avgReactionTime.value = 0
}

// ========== 瞄准测试 ==========
const aimPhase = ref('idle') // idle, countdown, playing, complete
const aimTimeLeft = ref(30)
const aimHits = ref(0)
const aimTotalTargets = ref(0)
const aimTarget = ref(null)
const aimMouseX = ref(0)
const aimMouseY = ref(0)
const aimMouseInArea = ref(false)
const aimHitEffects = ref([])
const aimCountdownNum = ref(3)
const aimAreaRef = ref(null)
let aimTimer = null
let aimTargetTimer = null
let aimHitEffectId = 0
let aimTargetSpawnTime = 0
const aimReactionTimes = ref([])

const aimAccuracy = computed(() => {
  if (aimTotalTargets.value === 0) return 0
  return Math.round((aimHits.value / aimTotalTargets.value) * 100)
})

const aimAvgReaction = computed(() => {
  if (aimReactionTimes.value.length === 0) return 0
  return Math.round(aimReactionTimes.value.reduce((a, b) => a + b, 0) / aimReactionTimes.value.length)
})

const aimRating = computed(() => {
  const hits = aimHits.value
  if (hits >= 50) return { class: 'excellent', text: '🏆 神级瞄准！职业水平' }
  if (hits >= 40) return { class: 'great', text: '⭐ 优秀瞄准' }
  if (hits >= 30) return { class: 'good', text: '👍 良好瞄准' }
  if (hits >= 20) return { class: 'normal', text: '😊 一般水平' }
  return { class: 'slow', text: '💪 继续练习' }
})

const startAimTest = () => {
  aimPhase.value = 'countdown'
  aimCountdownNum.value = 3
  const countdownInterval = setInterval(() => {
    aimCountdownNum.value--
    if (aimCountdownNum.value <= 0) {
      clearInterval(countdownInterval)
      beginAimPlaying()
    }
  }, 1000)
}

const beginAimPlaying = () => {
  aimPhase.value = 'playing'
  aimTimeLeft.value = 30
  aimHits.value = 0
  aimTotalTargets.value = 0
  aimReactionTimes.value = []
  aimHitEffects.value = []
  spawnAimTarget()

  aimTimer = setInterval(() => {
    aimTimeLeft.value--
    if (aimTimeLeft.value <= 0) {
      endAimTest()
    }
  }, 1000)
}

const spawnAimTarget = () => {
  if (!aimAreaRef.value) return
  const rect = aimAreaRef.value.getBoundingClientRect()
  const targetSize = 50
  const padding = 30
  const x = padding + Math.random() * (rect.width - targetSize - padding * 2)
  const y = padding + Math.random() * (rect.height - targetSize - padding * 2)
  aimTarget.value = { x, y }
  aimTotalTargets.value++
  aimTargetSpawnTime = performance.now()
}

const handleAimMouseMove = (e) => {
  if (aimPhase.value !== 'playing') return
  const rect = aimAreaRef.value.getBoundingClientRect()
  aimMouseX.value = e.clientX - rect.left
  aimMouseY.value = e.clientY - rect.top

  // 碰撞检测：鼠标碰到目标
  if (aimTarget.value) {
    const tx = aimTarget.value.x + 25
    const ty = aimTarget.value.y + 25
    const distance = Math.sqrt(Math.pow(aimMouseX.value - tx, 2) + Math.pow(aimMouseY.value - ty, 2))
    if (distance < 30) {
      registerAimHit()
    }
  }
}

const registerAimHit = () => {
  aimHits.value++
  const reaction = Math.round(performance.now() - aimTargetSpawnTime)
  aimReactionTimes.value.push(reaction)

  // 添加命中特效
  const effectId = ++aimHitEffectId
  aimHitEffects.value.push({
    id: effectId,
    x: aimTarget.value.x + 15,
    y: aimTarget.value.y + 10
  })
  setTimeout(() => {
    aimHitEffects.value = aimHitEffects.value.filter(e => e.id !== effectId)
  }, 500)

  // 立即生成新目标
  spawnAimTarget()
}

const endAimTest = () => {
  clearInterval(aimTimer)
  aimTarget.value = null
  aimPhase.value = 'complete'
}

const resetAimTest = () => {
  clearInterval(aimTimer)
  aimPhase.value = 'idle'
  aimTimeLeft.value = 30
  aimHits.value = 0
  aimTotalTargets.value = 0
  aimTarget.value = null
  aimHitEffects.value = []
  aimReactionTimes.value = []
}

// ========== 准星配置 ==========
const weapons = [
  { id: 'vandal', name: 'Vandal 狂徒', category: '步枪' },
  { id: 'phantom', name: 'Phantom 幻影', category: '步枪' },
  { id: 'bulldog', name: 'Bulldog 斗牛犬', category: '步枪' },
  { id: 'guardian', name: 'Guardian 守卫', category: '步枪' },
  { id: 'operator', name: 'Operator 间谍', category: '狙击' },
  { id: 'marshal', name: 'Marshal 警长', category: '狙击' },
  { id: 'sheriff', name: 'Sheriff 警长', category: '手枪' },
  { id: 'ghost', name: 'Ghost 鬼魅', category: '手枪' },
  { id: 'classic', name: 'Classic 经典', category: '手枪' },
  { id: 'frenzy', name: 'Frenzy 狂怒', category: '手枪' },
  { id: 'shorty', name: 'Shorty 短管', category: '霰弹' },
  { id: 'judge', name: 'Judge 判官', category: '霰弹' },
  { id: 'spectre', name: 'Spectre 幽灵', category: '冲锋枪' },
  { id: 'stinger', name: 'Stinger 蜂刺', category: '冲锋枪' },
  { id: 'odin', name: 'Odin 奥丁', category: '机枪' },
  { id: 'ares', name: 'Ares 战神', category: '机枪' },
  { id: 'knife', name: '近战武器', category: '近战' }
]

const crosshairTypes = [
  { id: 'default', name: '默认十字', icon: '✚' },
  { id: 'cat', name: '小猫', icon: '🐱' },
  { id: 'heart', name: '爱心', icon: '❤️' },
  { id: 'star', name: '星形', icon: '⭐' },
  { id: 'target', name: '靶心', icon: '🎯' },
  { id: 'triangle', name: '三角', icon: '🔺' },
  { id: 'diamond', name: '钻石', icon: '💎' },
  { id: 'moon', name: '月牙', icon: '🌙' }
]

const presetColors = [
  '#00FF00', '#FF0000', '#00FFFF', '#FFFFFF',
  '#FFFF00', '#FF00FF', '#0000FF', '#FFA500',
  '#00FF7F', '#FF69B4', '#8A2BE2', '#FF4500'
]

const selectedWeapon = ref('vandal')
const previewBg = ref('dark')
const codeCopied = ref(false)

const crosshairConfig = reactive({
  type: 'default',
  color: '#00FF00',
  size: 6,
  thickness: 2,
  centerDotSize: 2,
  innerLength: 6,
  innerOffset: 3,
  outerLength: 8,
  outerOffset: 8,
  showCenterDot: true,
  showInnerLines: true,
  showOuterLines: false,
  showOutline: true,
  firingError: false,
  movementError: false,
  outlineThickness: 1,
  outlineOpacity: 100
})

const weaponConfigs = reactive({})

const setCrosshairType = (type) => {
  crosshairConfig.type = type
  // 创意准星自动调整一些参数
  if (type !== 'default') {
    crosshairConfig.showCenterDot = false
    crosshairConfig.showInnerLines = false
    crosshairConfig.showOuterLines = false
  } else {
    crosshairConfig.showCenterDot = true
    crosshairConfig.showInnerLines = true
  }
}

const getCreativeIcon = () => {
  const ct = crosshairTypes.find(t => t.id === crosshairConfig.type)
  return ct ? ct.icon : ''
}

// 预览样式计算
const dotStyle = computed(() => ({
  width: crosshairConfig.centerDotSize + 'px',
  height: crosshairConfig.centerDotSize + 'px',
  background: crosshairConfig.color,
  boxShadow: crosshairConfig.showOutline ? `0 0 0 ${crosshairConfig.outlineThickness}px rgba(0,0,0,${crosshairConfig.outlineOpacity / 100})` : 'none'
}))

const innerLineStyle = (pos) => {
  const base = {
    background: crosshairConfig.color,
    boxShadow: crosshairConfig.showOutline ? `0 0 0 ${crosshairConfig.outlineThickness}px rgba(0,0,0,${crosshairConfig.outlineOpacity / 100})` : 'none'
  }
  const len = crosshairConfig.innerLength
  const thick = crosshairConfig.thickness
  const offset = crosshairConfig.innerOffset
  if (pos === 'top' || pos === 'bottom') {
    return { ...base, width: thick + 'px', height: len + 'px', [pos]: (offset + (crosshairConfig.showCenterDot ? crosshairConfig.centerDotSize / 2 : 0)) + 'px' }
  }
  return { ...base, width: len + 'px', height: thick + 'px', [pos]: (offset + (crosshairConfig.showCenterDot ? crosshairConfig.centerDotSize / 2 : 0)) + 'px' }
}

const outerLineStyle = (pos) => {
  const base = {
    background: crosshairConfig.color,
    boxShadow: crosshairConfig.showOutline ? `0 0 0 ${crosshairConfig.outlineThickness}px rgba(0,0,0,${crosshairConfig.outlineOpacity / 100})` : 'none'
  }
  const len = crosshairConfig.outerLength
  const thick = crosshairConfig.thickness
  const offset = crosshairConfig.outerOffset
  if (pos === 'top' || pos === 'bottom') {
    return { ...base, width: thick + 'px', height: len + 'px', [pos]: offset + 'px' }
  }
  return { ...base, width: len + 'px', height: thick + 'px', [pos]: offset + 'px' }
}

// ========== 准星代码生成 ==========
const crosshairCode = computed(() => {
  const c = crosshairConfig
  // Valorant 准星代码格式
  const colorHex = c.color.replace('#', '')
  const r = parseInt(colorHex.substr(0, 2), 16)
  const g = parseInt(colorHex.substr(2, 2), 16)
  const b = parseInt(colorHex.substr(4, 2), 16)

  const parts = [
    '0',
    'P',
    'c', '5', // 自定义颜色
    'h', '0',
    `0;${r};${g};${b}`, // 颜色RGB
    '0l', String(c.innerLength),
    '0o', String(c.innerOffset),
    '0a', '1',
    '0f', c.firingError ? '1' : '0',
    '0t', String(c.thickness),
    '0m', c.movementError ? '1' : '0',
    '1b', c.showCenterDot ? '1' : '0',
    '1t', String(c.centerDotSize),
    '1l', String(c.outerLength),
    '1o', String(c.outerOffset),
    '1a', '1',
    '1f', '0',
    '1m', '0',
    '1s', String(c.size),
    '2t', c.showOutline ? '1' : '0',
    '2l', String(c.outlineThickness),
    '2o', String(c.outlineOpacity),
    '3t', '0',
    '3l', '0',
    '3o', '0',
    '3a', '0',
    '4t', '0',
    '4l', '0',
    '4o', '0',
    '4a', '0'
  ]
  return parts.join(';')
})

const copyCode = async () => {
  try {
    await navigator.clipboard.writeText(crosshairCode.value)
    codeCopied.value = true
    setTimeout(() => { codeCopied.value = false }, 2000)
  } catch (e) {
    // fallback
    const textarea = document.createElement('textarea')
    textarea.value = crosshairCode.value
    document.body.appendChild(textarea)
    textarea.select()
    document.execCommand('copy')
    document.body.removeChild(textarea)
    codeCopied.value = true
    setTimeout(() => { codeCopied.value = false }, 2000)
  }
}

// ========== 智能推荐 ==========
const canRecommend = computed(() => {
  return dpi.value > 0 && sensitivity.value > 0 && avgReactionTime.value > 0 && aimHits.value > 0
})

const hasTestResults = computed(() => {
  return dpi.value > 0 && sensitivity.value > 0
})

const applySmartRecommendation = () => {
  const e = edpi.value
  const reaction = avgReactionTime.value
  const hits = aimHits.value
  const accuracy = aimAccuracy.value

  // 基于eDPI调整
  if (e < 350) {
    crosshairConfig.size = 5
    crosshairConfig.thickness = 1.5
    crosshairConfig.innerLength = 5
    crosshairConfig.innerOffset = 4
  } else if (e < 600) {
    crosshairConfig.size = 6
    crosshairConfig.thickness = 2
    crosshairConfig.innerLength = 6
    crosshairConfig.innerOffset = 3
  } else {
    crosshairConfig.size = 7
    crosshairConfig.thickness = 2.5
    crosshairConfig.innerLength = 7
    crosshairConfig.innerOffset = 2
  }

  // 基于反应速度
  if (reaction < 220) {
    crosshairConfig.centerDotSize = 1
    crosshairConfig.showCenterDot = true
    crosshairConfig.innerLength = Math.max(4, crosshairConfig.innerLength - 1)
  } else if (reaction > 300) {
    crosshairConfig.centerDotSize = 3
    crosshairConfig.showCenterDot = true
    crosshairConfig.innerLength = Math.min(10, crosshairConfig.innerLength + 1)
  } else {
    crosshairConfig.centerDotSize = 2
  }

  // 基于瞄准表现
  if (hits >= 40 && accuracy >= 80) {
    crosshairConfig.showOuterLines = false
    crosshairConfig.showOutline = true
    crosshairConfig.outlineThickness = 1
  } else if (hits < 25 || accuracy < 60) {
    crosshairConfig.showOuterLines = true
    crosshairConfig.outerLength = 6
    crosshairConfig.outerOffset = 10
    crosshairConfig.showOutline = true
    crosshairConfig.outlineThickness = 2
  }

  // 枪械特定调整
  if (selectedWeapon.value === 'operator') {
    crosshairConfig.showCenterDot = true
    crosshairConfig.centerDotSize = 3
    crosshairConfig.showInnerLines = true
    crosshairConfig.innerLength = 8
  } else if (selectedWeapon.value === 'sheriff') {
    crosshairConfig.showCenterDot = true
    crosshairConfig.centerDotSize = 2
    crosshairConfig.innerLength = 5
  } else if (['spectre', 'stinger'].includes(selectedWeapon.value)) {
    crosshairConfig.firingError = true
    crosshairConfig.showOuterLines = true
  }

  // 颜色推荐
  if (e > 600) {
    crosshairConfig.color = '#00FFFF' // 青色 - 高灵敏度更醒目
  } else if (reaction < 220) {
    crosshairConfig.color = '#00FF00' // 绿色 - 经典精准
  } else {
    crosshairConfig.color = '#FFFF00' // 黄色 - 平衡通用
  }
}

// ========== 枪械配置管理 ==========
const selectWeapon = (weaponId) => {
  // 保存当前配置
  if (selectedWeapon.value !== weaponId) {
    weaponConfigs[selectedWeapon.value] = { ...crosshairConfig }
  }
  selectedWeapon.value = weaponId
  // 加载已保存的配置
  if (weaponConfigs[weaponId]) {
    Object.assign(crosshairConfig, weaponConfigs[weaponId])
  }
}

const saveCurrentWeaponConfig = () => {
  weaponConfigs[selectedWeapon.value] = { ...crosshairConfig }
}

// ========== 生命周期 ==========
onUnmounted(() => {
  clearTimeout(reactionTimer)
  clearInterval(aimTimer)
})
</script>

<style scoped>
/* ========== 全局样式 ========== */
.app-container {
  /* 与网站主题挂钩：主强调色 / 次级强调色 / 辉光 全部跟随 data-accent；
     工具保留深色沉浸画布，明暗切换时按钮与高亮随主题强调色联动 */
  --xh-accent: var(--accent);
  --xh-accent-2: var(--accent2);
  --xh-glow: var(--accent-glow);
  min-height: 100vh;
  background: linear-gradient(135deg, #0f0f1a 0%, #1a1a2e 50%, #16213e 100%);
  color: #e0e0e0;
  font-family: 'Segoe UI', 'Microsoft YaHei', sans-serif;
}

.app-header {
  background: rgba(15, 15, 26, 0.95);
  backdrop-filter: blur(10px);
  border-bottom: 1px solid color-mix(in srgb, var(--accent) 30%, transparent);
  padding: 15px 30px;
  position: sticky;
  top: 0;
  z-index: 100;
}

.logo {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-bottom: 15px;
}

.logo-icon {
  font-size: 32px;
}

.logo h1 {
  margin: 0;
  font-size: 24px;
  font-weight: 700;
  background: linear-gradient(90deg, var(--xh-accent), var(--xh-accent-2));
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
}

.pro-badge {
  background: linear-gradient(135deg, var(--xh-accent), var(--xh-accent-2));
  color: white;
  padding: 2px 10px;
  border-radius: 10px;
  font-size: 12px;
  font-weight: 600;
  -webkit-text-fill-color: white;
}

.nav-tabs {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
}

.nav-tab {
  background: rgba(255, 255, 255, 0.05);
  border: 1px solid rgba(255, 255, 255, 0.1);
  color: #aaa;
  padding: 10px 20px;
  border-radius: 8px;
  cursor: pointer;
  transition: all 0.3s;
  font-size: 14px;
  display: flex;
  align-items: center;
  gap: 8px;
}

.nav-tab:hover {
  background: color-mix(in srgb, var(--accent) 10%, transparent);
  border-color: color-mix(in srgb, var(--accent) 30%, transparent);
}

.nav-tab.active {
  background: linear-gradient(135deg, color-mix(in srgb, var(--accent) 20%, transparent), color-mix(in srgb, var(--accent2) 20%, transparent));
  border-color: var(--xh-accent);
  color: var(--xh-accent);
  font-weight: 600;
}

.tab-icon {
  font-size: 16px;
}

.main-content {
  max-width: 1400px;
  margin: 0 auto;
  padding: 30px 20px;
}

.panel-card {
  background: rgba(255, 255, 255, 0.03);
  border: 1px solid rgba(255, 255, 255, 0.08);
  border-radius: 16px;
  padding: 25px;
  margin-bottom: 20px;
}

.panel-title {
  margin: 0 0 8px 0;
  font-size: 20px;
  color: #fff;
}

.panel-desc {
  color: #888;
  font-size: 14px;
  margin: 0 0 20px 0;
}

/* ========== 表单样式 ========== */
.form-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 20px;
  margin-bottom: 25px;
}

.form-group {
  margin-bottom: 18px;
}

.form-group label {
  display: block;
  margin-bottom: 8px;
  color: #ccc;
  font-weight: 500;
  font-size: 14px;
}

.form-group input[type="number"],
.form-group input[type="text"],
.form-group select {
  width: 100%;
  padding: 12px 15px;
  background: rgba(0, 0, 0, 0.3);
  border: 1px solid rgba(255, 255, 255, 0.1);
  border-radius: 8px;
  color: #fff;
  font-size: 15px;
  transition: border-color 0.3s;
  box-sizing: border-box;
}

.form-group input:focus,
.form-group select:focus {
  outline: none;
  border-color: var(--xh-accent);
}

.input-hint {
  font-size: 12px;
  color: #666;
  margin-top: 5px;
}

/* ========== eDPI 显示 ========== */
.edpi-display {
  display: flex;
  align-items: center;
  justify-content: space-between;
  background: linear-gradient(135deg, color-mix(in srgb, var(--accent) 10%, transparent), color-mix(in srgb, var(--accent2) 10%, transparent));
  border: 1px solid color-mix(in srgb, var(--accent) 20%, transparent);
  border-radius: 12px;
  padding: 20px;
  margin-bottom: 25px;
}

.edpi-value {
  display: flex;
  flex-direction: column;
}

.edpi-label {
  font-size: 14px;
  color: #aaa;
}

.edpi-number {
  font-size: 36px;
  font-weight: 700;
  color: var(--xh-accent);
}

.edpi-rating {
  text-align: right;
  max-width: 300px;
}

.edpi-rating .rating-icon {
  font-size: 24px;
  display: block;
  margin-bottom: 5px;
}

.edpi-rating .rating-text {
  font-size: 14px;
  color: #ccc;
}

.edpi-reference {
  margin-bottom: 25px;
}

.edpi-reference h3 {
  font-size: 16px;
  color: #ddd;
  margin-bottom: 12px;
}

.ref-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 10px;
}

.ref-item {
  padding: 12px;
  border-radius: 8px;
  text-align: center;
  font-size: 13px;
}

.ref-item span:first-child {
  display: block;
  font-weight: 600;
  margin-bottom: 4px;
}

.ref-item.low {
  background: rgba(0, 255, 100, 0.1);
  border: 1px solid rgba(0, 255, 100, 0.2);
  color: #00ff64;
}

.ref-item.mid {
  background: rgba(255, 200, 0, 0.1);
  border: 1px solid rgba(255, 200, 0, 0.2);
  color: #ffc800;
}

.ref-item.high {
  background: color-mix(in srgb, var(--accent) 10%, transparent);
  border: 1px solid color-mix(in srgb, var(--accent) 20%, transparent);
  color: var(--xh-accent);
}

/* ========== 按钮样式 ========== */
.btn-primary {
  background: linear-gradient(135deg, var(--xh-accent), var(--xh-accent-2));
  color: white;
  border: none;
  padding: 12px 28px;
  border-radius: 8px;
  font-size: 15px;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.3s;
}

.btn-primary:hover:not(:disabled) {
  transform: translateY(-2px);
  box-shadow: 0 5px 20px color-mix(in srgb, var(--accent) 40%, transparent);
}

.btn-primary:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.btn-large {
  width: 100%;
  padding: 15px;
  font-size: 16px;
}

.btn-secondary {
  background: rgba(255, 255, 255, 0.1);
  color: #ccc;
  border: 1px solid rgba(255, 255, 255, 0.2);
  padding: 12px 24px;
  border-radius: 8px;
  font-size: 14px;
  cursor: pointer;
  transition: all 0.3s;
}

.btn-secondary:hover {
  background: rgba(255, 255, 255, 0.15);
}

.btn-full {
  width: 100%;
  margin-top: 15px;
}

.button-row {
  display: flex;
  gap: 12px;
  justify-content: center;
  margin-top: 20px;
}

/* ========== 反应测试 ========== */
.reaction-test-area {
  height: 350px;
  border-radius: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: background 0.1s;
  margin-bottom: 20px;
  user-select: none;
}

.reaction-test-area.idle {
  background: linear-gradient(135deg, #2a2a4a, #1a1a3a);
  border: 2px dashed rgba(255, 255, 255, 0.2);
}

.reaction-test-area.waiting {
  background: linear-gradient(135deg, #4a2a2a, #3a1a1a);
}

.reaction-test-area.ready {
  background: linear-gradient(135deg, #2a4a2a, #1a3a1a) !important;
  animation: pulse-green 0.3s ease-in-out infinite;
}

@keyframes pulse-green {
  0%, 100% { box-shadow: inset 0 0 50px rgba(0, 255, 0, 0.3); }
  50% { box-shadow: inset 0 0 80px rgba(0, 255, 0, 0.5); }
}

.reaction-test-area.result {
  background: linear-gradient(135deg, #2a3a4a, #1a2a3a);
}

.reaction-test-area.tooEarly {
  background: linear-gradient(135deg, #4a3a2a, #3a2a1a);
}

.reaction-test-area.complete {
  background: linear-gradient(135deg, #3a2a4a, #2a1a3a);
}

.reaction-content {
  text-align: center;
}

.reaction-icon {
  font-size: 48px;
  margin-bottom: 15px;
}

.reaction-text {
  font-size: 24px;
  font-weight: 600;
  color: #fff;
}

.reaction-text.big {
  font-size: 48px;
  color: #00ff00;
}

.reaction-subtext {
  font-size: 14px;
  color: #aaa;
  margin-top: 8px;
}

.reaction-time {
  font-size: 42px;
  font-weight: 700;
  color: var(--xh-accent);
}

.reaction-rating {
  margin-top: 15px;
  padding: 10px 20px;
  border-radius: 8px;
  font-size: 16px;
  font-weight: 600;
  display: inline-block;
}

.reaction-rating.excellent {
  background: rgba(255, 215, 0, 0.2);
  color: #ffd700;
}

.reaction-rating.great {
  background: rgba(0, 255, 100, 0.2);
  color: #00ff64;
}

.reaction-rating.good {
  background: rgba(0, 200, 255, 0.2);
  color: #00c8ff;
}

.reaction-rating.normal {
  background: rgba(255, 200, 0, 0.2);
  color: #ffc800;
}

.reaction-rating.slow {
  background: color-mix(in srgb, var(--accent) 20%, transparent);
  color: var(--xh-accent);
}

.reaction-rounds {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  justify-content: center;
  margin-bottom: 15px;
}

.round-chip {
  background: rgba(255, 255, 255, 0.08);
  padding: 6px 12px;
  border-radius: 15px;
  font-size: 13px;
  color: #ccc;
}

/* ========== 瞄准测试 ========== */
.aim-test-header {
  display: flex;
  justify-content: space-around;
  margin-bottom: 20px;
  padding: 15px;
  background: rgba(0, 0, 0, 0.2);
  border-radius: 10px;
}

.aim-stat {
  text-align: center;
}

.stat-label {
  display: block;
  font-size: 13px;
  color: #888;
  margin-bottom: 5px;
}

.stat-value {
  font-size: 28px;
  font-weight: 700;
  color: #fff;
}

.stat-value.warning {
  color: var(--xh-accent);
  animation: blink 0.5s ease-in-out infinite;
}

@keyframes blink {
  0%, 100% { opacity: 1; }
  50% { opacity: 0.5; }
}

.aim-test-area {
  height: 400px;
  background: linear-gradient(135deg, #1a1a2e, #0f0f1a);
  border: 2px solid rgba(255, 255, 255, 0.1);
  border-radius: 12px;
  position: relative;
  overflow: hidden;
  margin-bottom: 20px;
}

.aim-test-area.aim-active {
  cursor: none;
  border-color: color-mix(in srgb, var(--accent) 30%, transparent);
}

.aim-overlay {
  position: absolute;
  top: 0;
  left: 0;
  right: 0;
  bottom: 0;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  background: rgba(0, 0, 0, 0.7);
  z-index: 10;
}

.aim-icon {
  font-size: 56px;
  margin-bottom: 15px;
}

.aim-text {
  font-size: 22px;
  color: #fff;
  margin-bottom: 10px;
}

.aim-subtext {
  font-size: 14px;
  color: #888;
  margin-bottom: 20px;
}

.aim-countdown {
  font-size: 80px;
  font-weight: 700;
  color: var(--xh-accent);
  animation: countdown-pop 1s ease-out;
}

@keyframes countdown-pop {
  0% { transform: scale(1.5); opacity: 0; }
  50% { transform: scale(1); opacity: 1; }
  100% { transform: scale(0.8); opacity: 0.5; }
}

.aim-result-score {
  font-size: 56px;
  font-weight: 700;
  color: var(--xh-accent);
}

.aim-result-detail {
  display: flex;
  gap: 20px;
  margin: 15px 0;
  font-size: 14px;
  color: #ccc;
}

.aim-rating {
  padding: 10px 25px;
  border-radius: 8px;
  font-size: 16px;
  font-weight: 600;
  margin-bottom: 20px;
}

.aim-rating.excellent {
  background: rgba(255, 215, 0, 0.2);
  color: #ffd700;
}

.aim-rating.great {
  background: rgba(0, 255, 100, 0.2);
  color: #00ff64;
}

.aim-rating.good {
  background: rgba(0, 200, 255, 0.2);
  color: #00c8ff;
}

.aim-rating.normal {
  background: rgba(255, 200, 0, 0.2);
  color: #ffc800;
}

.aim-rating.slow {
  background: color-mix(in srgb, var(--accent) 20%, transparent);
  color: var(--xh-accent);
}

/* 自定义准星 */
.custom-crosshair {
  position: absolute;
  pointer-events: none;
  z-index: 100;
  transform: translate(-50%, -50%);
}

.ch-dot {
  position: absolute;
  width: 4px;
  height: 4px;
  background: #00ff00;
  border-radius: 50%;
  top: 50%;
  left: 50%;
  transform: translate(-50%, -50%);
}

.ch-line {
  position: absolute;
  background: #00ff00;
}

.ch-top {
  width: 2px;
  height: 8px;
  top: -12px;
  left: 50%;
  transform: translateX(-50%);
}

.ch-bottom {
  width: 2px;
  height: 8px;
  bottom: -12px;
  left: 50%;
  transform: translateX(-50%);
}

.ch-left {
  width: 8px;
  height: 2px;
  left: -12px;
  top: 50%;
  transform: translateY(-50%);
}

.ch-right {
  width: 8px;
  height: 2px;
  right: -12px;
  top: 50%;
  transform: translateY(-50%);
}

/* 目标 */
.aim-target {
  position: absolute;
  width: 50px;
  height: 50px;
  pointer-events: none;
}

.target-ring {
  position: absolute;
  border-radius: 50%;
  border: 2px solid;
}

.target-ring.outer {
  width: 50px;
  height: 50px;
  border-color: var(--xh-accent);
  animation: target-pulse 1s ease-in-out infinite;
}

.target-ring.mid {
  width: 32px;
  height: 32px;
  top: 9px;
  left: 9px;
  border-color: var(--xh-accent-2);
}

.target-ring.inner {
  width: 16px;
  height: 16px;
  top: 17px;
  left: 17px;
  border-color: #ffd700;
}

.target-center {
  position: absolute;
  width: 6px;
  height: 6px;
  background: #fff;
  border-radius: 50%;
  top: 22px;
  left: 22px;
}

@keyframes target-pulse {
  0%, 100% { transform: scale(1); opacity: 1; }
  50% { transform: scale(1.1); opacity: 0.8; }
}

/* 命中特效 */
.hit-effect {
  position: absolute;
  color: #00ff00;
  font-size: 20px;
  font-weight: 700;
  pointer-events: none;
  animation: hit-float 0.5s ease-out forwards;
  z-index: 50;
}

@keyframes hit-float {
  0% { transform: translateY(0); opacity: 1; }
  100% { transform: translateY(-30px); opacity: 0; }
}

/* ========== 准星生成器布局 ========== */
.generator-layout {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 20px;
}

.control-panel,
.preview-panel {
  display: flex;
  flex-direction: column;
}

/* 智能推荐 */
.smart-recommend {
  margin-bottom: 20px;
}

.btn-smart {
  width: 100%;
  background: linear-gradient(135deg, #667eea, #764ba2);
  color: white;
  border: none;
  padding: 14px;
  border-radius: 10px;
  font-size: 15px;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.3s;
}

.btn-smart:hover:not(:disabled) {
  transform: translateY(-2px);
  box-shadow: 0 5px 20px rgba(102, 126, 234, 0.4);
}

.btn-smart:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.recommend-hint {
  font-size: 12px;
  color: #888;
  margin-top: 8px;
  text-align: center;
}

/* 准星类型选择 */
.crosshair-types {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 8px;
}

.type-btn {
  background: rgba(255, 255, 255, 0.05);
  border: 1px solid rgba(255, 255, 255, 0.1);
  border-radius: 8px;
  padding: 10px 5px;
  cursor: pointer;
  transition: all 0.3s;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 5px;
  color: #ccc;
}

.type-btn:hover {
  background: color-mix(in srgb, var(--accent) 10%, transparent);
  border-color: color-mix(in srgb, var(--accent) 30%, transparent);
}

.type-btn.active {
  background: color-mix(in srgb, var(--accent) 15%, transparent);
  border-color: var(--xh-accent);
  color: var(--xh-accent);
}

.type-icon {
  font-size: 20px;
}

.type-name {
  font-size: 11px;
}

/* 颜色选择 */
.color-picker-row {
  display: flex;
  gap: 10px;
  margin-bottom: 10px;
}

.color-input {
  width: 50px;
  height: 40px;
  border: none;
  border-radius: 8px;
  cursor: pointer;
  background: none;
}

.color-text {
  flex: 1;
  padding: 10px 15px;
  background: rgba(0, 0, 0, 0.3);
  border: 1px solid rgba(255, 255, 255, 0.1);
  border-radius: 8px;
  color: #fff;
  font-size: 14px;
}

.preset-colors {
  display: flex;
  gap: 6px;
  flex-wrap: wrap;
}

.preset-color {
  width: 28px;
  height: 28px;
  border-radius: 50%;
  border: 2px solid rgba(255, 255, 255, 0.2);
  cursor: pointer;
  transition: transform 0.2s;
}

.preset-color:hover {
  transform: scale(1.2);
}

/* 参数滑块 */
.params-section {
  margin-top: 20px;
  padding-top: 15px;
  border-top: 1px solid rgba(255, 255, 255, 0.08);
}

.params-section h3 {
  font-size: 15px;
  color: #ddd;
  margin: 0 0 15px 0;
}

.slider-group {
  margin-bottom: 15px;
}

.slider-label {
  display: flex;
  justify-content: space-between;
  margin-bottom: 6px;
  font-size: 13px;
  color: #bbb;
}

.slider-value {
  color: var(--xh-accent);
  font-weight: 600;
}

.slider-group input[type="range"] {
  width: 100%;
  height: 6px;
  -webkit-appearance: none;
  background: rgba(255, 255, 255, 0.1);
  border-radius: 3px;
  outline: none;
}

.slider-group input[type="range"]::-webkit-slider-thumb {
  -webkit-appearance: none;
  width: 18px;
  height: 18px;
  background: linear-gradient(135deg, var(--xh-accent), var(--xh-accent-2));
  border-radius: 50%;
  cursor: pointer;
  transition: transform 0.2s;
}

.slider-group input[type="range"]::-webkit-slider-thumb:hover {
  transform: scale(1.2);
}

/* 开关列表 */
.toggle-list {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 10px;
}

.toggle-item {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 10px;
  background: rgba(255, 255, 255, 0.03);
  border-radius: 8px;
  cursor: pointer;
  font-size: 13px;
  color: #ccc;
  transition: background 0.2s;
}

.toggle-item:hover {
  background: rgba(255, 255, 255, 0.06);
}

.toggle-item input[type="checkbox"] {
  width: 16px;
  height: 16px;
  accent-color: var(--xh-accent);
  cursor: pointer;
}

/* ========== 预览区域 ========== */
.preview-area {
  margin-bottom: 10px;
}

.preview-bg {
  height: 250px;
  border-radius: 10px;
  display: flex;
  align-items: center;
  justify-content: center;
  position: relative;
  overflow: hidden;
  transition: background 0.3s;
}

.preview-bg {
  background: linear-gradient(135deg, #1a1a2e, #0f0f1a);
}

.preview-bg:has(.preview-crosshair) {
  background: linear-gradient(135deg, #2a2a4a, #1a1a3a);
}

.preview-crosshair {
  position: relative;
  width: 100px;
  height: 100px;
}

.pc-dot {
  position: absolute;
  top: 50%;
  left: 50%;
  transform: translate(-50%, -50%);
  border-radius: 50%;
}

.pc-line {
  position: absolute;
}

.pc-inner-top {
  left: 50%;
  transform: translateX(-50%);
}

.pc-inner-bottom {
  left: 50%;
  transform: translateX(-50%);
}

.pc-inner-left {
  top: 50%;
  transform: translateY(-50%);
}

.pc-inner-right {
  top: 50%;
  transform: translateY(-50%);
}

.pc-outer-top {
  left: 50%;
  transform: translateX(-50%);
}

.pc-outer-bottom {
  left: 50%;
  transform: translateX(-50%);
}

.pc-outer-left {
  top: 50%;
  transform: translateY(-50%);
}

.pc-outer-right {
  top: 50%;
  transform: translateY(-50%);
}

.creative-overlay {
  position: absolute;
  top: 50%;
  left: 50%;
  transform: translate(-50%, -50%);
  font-size: 32px;
  filter: drop-shadow(0 0 5px currentColor);
}

.preview-controls {
  display: flex;
  gap: 8px;
  margin-top: 12px;
  justify-content: center;
}

.preview-controls button {
  padding: 6px 14px;
  background: rgba(255, 255, 255, 0.08);
  border: 1px solid rgba(255, 255, 255, 0.1);
  border-radius: 6px;
  color: #aaa;
  font-size: 12px;
  cursor: pointer;
  transition: all 0.2s;
}

.preview-controls button:hover {
  background: rgba(255, 255, 255, 0.12);
}

.preview-controls button.active {
  background: color-mix(in srgb, var(--accent) 15%, transparent);
  border-color: var(--xh-accent);
  color: var(--xh-accent);
}

/* 测试摘要 */
.test-summary {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 10px;
}

.summary-item {
  text-align: center;
  padding: 12px;
  background: rgba(0, 0, 0, 0.2);
  border-radius: 8px;
}

.sum-label {
  display: block;
  font-size: 12px;
  color: #888;
  margin-bottom: 5px;
}

.sum-value {
  font-size: 18px;
  font-weight: 600;
  color: var(--xh-accent);
}

/* 代码显示 */
.code-display {
  background: rgba(0, 0, 0, 0.4);
  border: 1px solid rgba(255, 255, 255, 0.1);
  border-radius: 8px;
  padding: 15px;
  margin-bottom: 15px;
  overflow-x: auto;
}

.code-display code {
  color: #00ff64;
  font-family: 'Consolas', 'Monaco', monospace;
  font-size: 13px;
  word-break: break-all;
}

.code-actions {
  margin-bottom: 15px;
}

.btn-copy {
  width: 100%;
  padding: 12px;
  background: linear-gradient(135deg, #00b894, #00cec9);
  color: white;
  border: none;
  border-radius: 8px;
  font-size: 14px;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.3s;
}

.btn-copy:hover {
  transform: translateY(-2px);
  box-shadow: 0 5px 15px rgba(0, 184, 148, 0.3);
}

.btn-copy.copied {
  background: linear-gradient(135deg, #00b894, #00cec9);
}

.code-instructions {
  background: rgba(255, 255, 255, 0.03);
  border-radius: 8px;
  padding: 15px;
}

.code-instructions h4 {
  margin: 0 0 10px 0;
  font-size: 14px;
  color: #ddd;
}

.code-instructions ol {
  margin: 0;
  padding-left: 20px;
  font-size: 13px;
  color: #999;
  line-height: 1.8;
}

/* 枪械配置列表 */
.weapon-config-list {
  max-height: 300px;
  overflow-y: auto;
  margin-bottom: 15px;
}

.weapon-config-item {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 10px 12px;
  background: rgba(255, 255, 255, 0.03);
  border-radius: 8px;
  margin-bottom: 6px;
  cursor: pointer;
  transition: all 0.2s;
  border: 1px solid transparent;
}

.weapon-config-item:hover {
  background: rgba(255, 255, 255, 0.06);
}

.weapon-config-item.active {
  background: color-mix(in srgb, var(--accent) 10%, transparent);
  border-color: color-mix(in srgb, var(--accent) 30%, transparent);
}

.weapon-name {
  flex: 1;
  font-size: 13px;
  color: #ddd;
  font-weight: 500;
}

.weapon-category {
  font-size: 11px;
  color: #888;
  background: rgba(255, 255, 255, 0.08);
  padding: 2px 8px;
  border-radius: 10px;
}

.weapon-saved {
  font-size: 11px;
  color: #00ff64;
}

.weapon-unsaved {
  font-size: 11px;
  color: #666;
}

/* ========== 底部 ========== */
.app-footer {
  text-align: center;
  padding: 20px;
  color: #666;
  font-size: 13px;
  border-top: 1px solid rgba(255, 255, 255, 0.05);
}

/* 公安备案：图标与文字同行居中，固定小尺寸，避免块级图片错位 */
.app-footer .footer-beian {
  margin-top: 8px;
}

.app-footer .footer-beian a {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 5px;
  color: #999;
  text-decoration: none;
  transition: opacity 0.2s;
}

.app-footer .footer-beian a:hover {
  opacity: 0.8;
}

.app-footer .footer-beian img {
  display: inline-block;
  width: 16px;
  height: 16px;
  flex: none;
  vertical-align: middle;
  border: 0;
}

.app-footer .back-to-site {
  display: inline-block;
  margin-top: 8px;
  color: var(--xh-accent-2);
  text-decoration: none;
  font-weight: 600;
  transition: opacity 0.2s;
}

.app-footer .back-to-site:hover {
  opacity: 0.8;
}

/* ========== 响应式 ========== */
@media (max-width: 900px) {
  .generator-layout {
    grid-template-columns: 1fr;
  }

  .form-grid {
    grid-template-columns: 1fr;
  }

  .crosshair-types {
    grid-template-columns: repeat(3, 1fr);
  }

  .toggle-list {
    grid-template-columns: 1fr;
  }

  .test-summary {
    grid-template-columns: repeat(2, 1fr);
  }
}
</style>
