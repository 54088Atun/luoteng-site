<template>
  <div v-if="visibleByPerm" class="ai-writer-bar">
    <span class="ai-label">
      <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2">
        <path d="M12 2 14.5 9.5 22 12l-7.5 2.5L12 22l-2.5-7.5L2 12l7.5-2.5L12 2z" />
      </svg>
      AI 文案
    </span>
    <el-button-group>
      <el-button
        size="small"
        :loading="loadingAction === 'polish'"
        :disabled="!canRun"
        @click="run('polish')"
      >润色</el-button>
      <el-button
        size="small"
        :loading="loadingAction === 'expand'"
        :disabled="!canRun"
        @click="run('expand')"
      >扩写</el-button>
      <el-button
        size="small"
        :loading="loadingAction === 'simplify'"
        :disabled="!canRun"
        @click="run('simplify')"
      >精简</el-button>
      <el-divider direction="vertical" />
      <el-button
        size="small"
        :loading="loadingAction === 'translate_en'"
        :disabled="!canRun"
        @click="run('translate_en')"
      >译英</el-button>
      <el-button
        size="small"
        :loading="loadingAction === 'translate_ja'"
        :disabled="!canRun"
        @click="run('translate_ja')"
      >译日</el-button>
    </el-button-group>

    <transition name="ai-fade">
      <div v-if="suggestion || loadingAction" class="ai-suggestion">
        <div class="ai-suggestion-head">
          <span>
            AI 建议（{{ actionLabel }}）
            <em v-if="loadingAction" class="ai-streaming">生成中…</em>
          </span>
          <div class="ai-suggestion-actions">
            <el-button size="small" type="primary" :disabled="!!loadingAction" @click="apply">采纳</el-button>
            <el-button size="small" :disabled="!!loadingAction" @click="regenerate">重新生成</el-button>
            <el-button size="small" text @click="discard">{{ loadingAction ? '停止' : '放弃' }}</el-button>
          </div>
        </div>
        <p class="ai-suggestion-text">{{ suggestion }}</p>
      </div>
    </transition>
  </div>
</template>

<script setup lang="ts">
import { ref, computed } from 'vue'
import { ElMessage } from 'element-plus'
// P0-17：/admin/ai_writer.php 已改为 SSE 流式端点，useApi().post() 会把整条流
// 当 JSON 解析而失败，因此改走通用流式客户端 streamAiRequest。
import { streamAiRequest } from '@/composables/useAi'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()

const props = defineProps<{
  modelValue?: string
  context?: string
  disabled?: boolean
  /** A-09：所属模块 key（announcements / artworks / ...），无权限时整条隐藏 */
  perm?: string
  /** P0-5：该字段是否已采纳过 AI 建议（由父组件持有，用于随记录落库做合规追溯） */
  aiAssisted?: boolean
}>()

// update:aiAssisted 在「采纳」时置 true；父组件据此在做保存时提交 ai_assisted 字段。
// 采用 v-model:ai-assisted 绑定而非纯事件，是为了让「谁用了 AI」这件事在模板上显式可见，
// 避免新增字段时忘记接线（这是本项最容易被漏掉的一环）。
const emit = defineEmits<{
  'update:modelValue': [value: string]
  'update:aiAssisted': [value: boolean]
}>()

// 观察者/受限管理员不显示 AI 操作条（仅前端提示，后端另有门禁）
const visibleByPerm = computed(() => {
  if (auth.isObserver) return false
  if (!props.perm) return true
  return auth.canManageModule(props.perm)
})

const suggestion = ref('')
const loadingAction = ref('')
const lastAction = ref('')
// 当前流式请求句柄（streamAiRequest 返回的 promise 带 .cancel），供「停止」中断
let activeStream: ReturnType<typeof streamAiRequest> | null = null

const labels: Record<string, string> = { polish: '润色', expand: '扩写', simplify: '精简', translate_en: '译英', translate_ja: '译日' }
const actionLabel = computed(() => labels[lastAction.value] || '')

const canRun = computed(() => (props.modelValue || '').trim().length > 0 && !props.disabled && !loadingAction.value)

async function run(action: string) {
  const text = (props.modelValue || '').trim()
  if (!text) {
    ElMessage.warning('请先输入文案内容')
    return
  }
  loadingAction.value = action
  lastAction.value = action
  suggestion.value = ''
  try {
    // P0-17：端点已流式化，正文靠 onDelta 增量累积；done 帧另带完整 text 作为基准，
    // 两者取其一都能拿到结果，不依赖单一来源。
    const stream = streamAiRequest(
      '/admin/ai_writer.php',
      { action, text, context: props.context },
      {
        // 边生成边显示：先铺增量，用户不必盯着转圈等整段返回
        onDelta: (d: { text?: unknown }) => {
          if (typeof d.text === 'string') suggestion.value += d.text
        }
      }
    )
    activeStream = stream
    const res = await stream
    if (res.cancelled) {
      // 用户主动停止：静默收尾，不当成失败提示
      suggestion.value = ''
      return
    }
    if (res.needLogin) {
      suggestion.value = ''
      ElMessage.error('登录状态已失效，请重新登录后再用 AI 文案')
      return
    }
    const out = (res.done && typeof res.done.text === 'string' ? res.done.text : '') || res.text || ''
    if (res.ok && out.trim()) {
      suggestion.value = out
    } else {
      // 失败时清掉残留的半截增量，避免把不完整文案留给用户「采纳」
      suggestion.value = ''
      ElMessage.error(res.message || 'AI 生成失败')
    }
  } catch (e) {
    suggestion.value = ''
    ElMessage.error((e as { message?: string } | null)?.message || 'AI 服务异常')
  } finally {
    activeStream = null
    loadingAction.value = ''
  }
}

function apply() {
  if (suggestion.value) {
    emit('update:modelValue', suggestion.value)
    // P0-5 合规追溯：采纳即置位，父组件随保存一起提交 ai_assisted
    emit('update:aiAssisted', true)
    ElMessage.success('已采纳 AI 建议')
  }
  discard()
}

function regenerate() {
  if (lastAction.value) run(lastAction.value)
}

function discard() {
  // 生成中点「停止」= 中断在途流；已收尾时 activeStream 为 null，走纯清理
  if (activeStream) activeStream.cancel()
  suggestion.value = ''
}
</script>

<style scoped>
.ai-writer-bar {
  margin: 6px 0 10px;
}

.ai-label {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  font-size: 0.78rem;
  color: var(--accent);
  margin-right: 8px;
}

.ai-suggestion {
  margin-top: 10px;
  padding: 12px;
  border: 1px dashed var(--accent);
  border-radius: 8px;
  background: color-mix(in srgb, var(--accent) 6%, transparent);
}

.ai-suggestion-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 8px;
  font-size: 0.82rem;
  color: var(--accent);
  font-weight: 600;
  flex-wrap: wrap;
  gap: 8px;
}

.ai-suggestion-actions {
  display: flex;
  gap: 4px;
}

.ai-streaming {
  margin-left: 6px;
  font-style: normal;
  font-weight: 400;
  font-size: 0.75rem;
  opacity: 0.75;
  animation: ai-streaming-blink 1.2s ease-in-out infinite;
}

@keyframes ai-streaming-blink {
  0%, 100% { opacity: 0.35; }
  50% { opacity: 0.9; }
}

.ai-suggestion-text {
  margin: 0;
  font-size: 0.88rem;
  line-height: 1.7;
  color: var(--text);
  white-space: pre-wrap;
}

.ai-fade-enter-active,
.ai-fade-leave-active {
  transition: opacity 0.2s, transform 0.2s;
}

.ai-fade-enter-from,
.ai-fade-leave-to {
  opacity: 0;
  transform: translateY(-4px);
}
</style>
