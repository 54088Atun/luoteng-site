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
      <div v-if="suggestion" class="ai-suggestion">
        <div class="ai-suggestion-head">
          <span>AI 建议（{{ actionLabel }}）</span>
          <div class="ai-suggestion-actions">
            <el-button size="small" type="primary" @click="apply">采纳</el-button>
            <el-button size="small" @click="regenerate">重新生成</el-button>
            <el-button size="small" text @click="discard">放弃</el-button>
          </div>
        </div>
        <p class="ai-suggestion-text">{{ suggestion }}</p>
      </div>
    </transition>
  </div>
</template>

<script setup>
import { ref, computed } from 'vue'
import { ElMessage } from 'element-plus'
import { useApi } from '@/composables/useApi.js'
import { useAuthStore } from '@/stores/auth.js'

const auth = useAuthStore()

const props = defineProps({
  modelValue: { type: String, default: '' },
  context: { type: String, default: '' },
  disabled: { type: Boolean, default: false },
  // A-09：所属模块 key（announcements / artworks / ...），无权限时整条隐藏
  perm: { type: String, default: '' },
  // P0-5：该字段是否已采纳过 AI 建议（由父组件持有，用于随记录落库做合规追溯）
  aiAssisted: { type: Boolean, default: false }
})

// update:aiAssisted 在「采纳」时置 true；父组件据此在做保存时提交 ai_assisted 字段。
// 采用 v-model:ai-assisted 绑定而非纯事件，是为了让「谁用了 AI」这件事在模板上显式可见，
// 避免新增字段时忘记接线（这是本项最容易被漏掉的一环）。
const emit = defineEmits(['update:modelValue', 'update:aiAssisted'])

// 观察者/受限管理员不显示 AI 操作条（仅前端提示，后端另有门禁）
const visibleByPerm = computed(() => {
  if (auth.isObserver) return false
  if (!props.perm) return true
  return auth.canManageModule(props.perm)
})

const { post } = useApi()

const suggestion = ref('')
const loadingAction = ref('')
const lastAction = ref('')

const labels = { polish: '润色', expand: '扩写', simplify: '精简', translate_en: '译英', translate_ja: '译日' }
const actionLabel = computed(() => labels[lastAction.value] || '')

const canRun = computed(() => props.modelValue.trim().length > 0 && !props.disabled && !loadingAction.value)

async function run(action) {
  const text = props.modelValue.trim()
  if (!text) {
    ElMessage.warning('请先输入文案内容')
    return
  }
  loadingAction.value = action
  lastAction.value = action
  suggestion.value = ''
  try {
    const res = await post('/admin/ai_writer.php', {
      action,
      text,
      context: props.context
    })
    if (res.success && res.data?.text) {
      suggestion.value = res.data.text
    } else {
      ElMessage.error(res.message || 'AI 生成失败')
    }
  } catch (e) {
    ElMessage.error(e?.message || 'AI 服务异常')
  } finally {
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
