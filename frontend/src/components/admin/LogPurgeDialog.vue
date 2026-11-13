<template>
  <el-dialog
    :model-value="modelValue"
    :title="title"
    width="460px"
    @update:model-value="emit('update:modelValue', $event)"
    @open="resetState"
  >
    <p class="purge-hint">
      记录默认永久保留，只有手动清理后才会删除。当前共
      <strong>{{ totalLabel }}</strong> 条{{ entity }}。
    </p>

    <!-- ===== 方式一：按保留天数清理 ===== -->
    <section class="purge-block">
      <h4 class="purge-block-title">按天数清理</h4>
      <div class="purge-row">
        <span class="purge-row-label">保留最近</span>
        <el-input-number
          v-model="keepDays"
          :min="1"
          :max="3650"
          :step="30"
          controls-position="right"
        />
        <span class="purge-row-label">天</span>
        <span class="purge-btn-wrap">
          <el-button
            type="primary"
            plain
            :loading="busy"
            :disabled="busyAll"
            @click="emit('purge', keepDays)"
          >
            清理
          </el-button>
        </span>
      </div>
      <p class="purge-note">
        将删除 {{ keepDays }} 天前的记录。当天的记录不受影响（即使设为 1 天也会保留）；
        如需彻底清空，请使用下方「清空全部」。
      </p>
    </section>

    <!-- ===== 方式二：清空全部 ===== -->
    <section class="purge-block purge-block--danger">
      <h4 class="purge-block-title">清空全部</h4>
      <p class="purge-note purge-note--danger">
        删除该模块<strong>所有</strong>{{ entity }}（含今天），操作不可恢复。
        如仍需保留，请先导出 CSV。
      </p>
      <div class="purge-row">
        <el-input
          v-model="confirmText"
          :placeholder="`请在此输入「${CONFIRM_WORD}」二字`"
          class="purge-confirm-input"
          :disabled="busy || busyAll"
        />
        <!-- 按钮 disabled 时不触发鼠标事件，tooltip 必须挂在外层 span 上才生效 -->
        <el-tooltip :disabled="canClearAll" content="请先输入「清空」二字解锁" placement="top">
          <span class="purge-btn-wrap">
            <el-button
              type="danger"
              :loading="busyAll"
              :disabled="!canClearAll || busy"
              @click="handleClearAll"
            >
              清空全部
            </el-button>
          </span>
        </el-tooltip>
      </div>
      <!-- 实时反馈：让「为什么点不动」一眼可见，避免用户以为按钮坏了 -->
      <p class="purge-status" :class="`is-${confirmState}`">{{ confirmHint }}</p>
    </section>

    <template #footer>
      <el-button :disabled="busy || busyAll" @click="emit('update:modelValue', false)">
        关闭
      </el-button>
    </template>
  </el-dialog>
</template>

<script setup lang="ts">
import { ref, computed } from 'vue'

/**
 * 日志清理对话框（访问日志 / 操作日志 / 邮件去向三处共用）。
 *
 * 组件本身不发起请求，只负责收集参数与做二次确认，删除动作由父组件执行，
 * 因为三个模块的接口与刷新逻辑各不相同。
 *
 * 「清空全部」是本项目里唯一的不可恢复操作，故要求手动输入确认词才放行，
 * 避免误点毁掉全部审计数据。
 */
interface Props {
  modelValue?: boolean
  title?: string
  /** 记录类型名，用于拼装文案，如「访问记录」 */
  entity?: string
  /** 当前记录数；null 表示未知，文案降级显示 */
  total?: number | null
  /** 按天数清理进行中 */
  busy?: boolean
  /** 清空全部进行中 */
  busyAll?: boolean
}

const props = withDefaults(defineProps<Props>(), {
  modelValue: false,
  title: '清理日志',
  entity: '记录',
  total: null,
  busy: false,
  busyAll: false
})

const emit = defineEmits<{
  'update:modelValue': [value: boolean]
  purge: [keepDays: number]
  'purge-all': []
}>()

const CONFIRM_WORD = '清空'

const keepDays = ref(90)
const confirmText = ref('')

const totalLabel = computed(() =>
  props.total === null || props.total === undefined ? '未知' : props.total
)

/**
 * 归一化确认输入：去掉首尾空白与零宽字符。
 * 中文输入法容易带上全角空格（U+3000），只用 String.trim() 去不掉，
 * 会让用户明明输入了正确文字却仍解锁失败，这正是「按钮点不动」的成因之一。
 */
function normalizeConfirm(s: unknown): string {
  return String(s ?? '').replace(/^[\s\u3000\u200b]+|[\s\u3000\u200b]+$/g, '')
}

const canClearAll = computed(() => normalizeConfirm(confirmText.value) === CONFIRM_WORD)

/** empty / wrong / ok —— 驱动下方提示文案与配色 */
const confirmState = computed<'empty' | 'wrong' | 'ok'>(() => {
  const v = normalizeConfirm(confirmText.value)
  if (v === '') return 'empty'
  return v === CONFIRM_WORD ? 'ok' : 'wrong'
})

const confirmHint = computed(() => {
  switch (confirmState.value) {
    case 'ok':
      return '已确认，可点击「清空全部」'
    case 'wrong':
      return `输入不匹配，请准确输入「${CONFIRM_WORD}」二字（中间不要有空格）`
    default:
      // 不用「右侧/下方」这类方向词：桌面端按钮在右、移动端折到下一行
      return `需先输入「${CONFIRM_WORD}」二字，才能解锁清空按钮`
  }
})

// 每次打开都回到初始状态：避免上一次残留的确认词让「清空全部」处于可点状态
function resetState(): void {
  keepDays.value = 90
  confirmText.value = ''
}

function handleClearAll(): void {
  if (!canClearAll.value) return
  emit('purge-all')
}
</script>

<style scoped>
.purge-hint {
  margin: 0 0 16px;
  font-size: 0.83rem;
  line-height: 1.6;
  color: var(--text-dim);
}

.purge-hint strong {
  color: var(--text);
}

.purge-block {
  padding: 12px 14px;
  border: 1px solid var(--border);
  border-radius: 10px;
}

.purge-block + .purge-block {
  margin-top: 12px;
}

.purge-block--danger {
  border-color: rgba(192, 57, 43, 0.35);
}

.purge-block-title {
  margin: 0 0 10px;
  font-size: 0.88rem;
  font-weight: 600;
  color: var(--text);
}

.purge-row {
  display: flex;
  align-items: center;
  gap: 8px;
}

.purge-row-label {
  flex: none;
  font-size: 0.83rem;
  color: var(--text-dim);
}

.purge-confirm-input {
  flex: 1 1 auto;
}

/* tooltip 包装层：需 inline-flex 才不影响行内布局 */
.purge-btn-wrap {
  display: inline-flex;
}

/* 确认状态实时提示：让「按钮为何点不动」一眼可见 */
.purge-status {
  margin: 8px 0 0;
  font-size: 0.75rem;
  line-height: 1.5;
}

.purge-status.is-empty {
  color: var(--text-dim);
}

.purge-status.is-wrong {
  color: #e0a458;
}

.purge-status.is-ok {
  color: #27ae60;
}

.purge-note {
  margin: 10px 0 0;
  font-size: 0.75rem;
  line-height: 1.55;
  color: var(--text-dim);
}

.purge-note--danger {
  margin: 0 0 10px;
  color: #d98880;
}

.purge-note--danger strong {
  color: #e07a5f;
}

/* 窄屏：输入与按钮各占整行，避免挤压与误点 */
@media (max-width: 480px) {
  .purge-row {
    flex-wrap: wrap;
  }

  .purge-row :deep(.el-input-number),
  .purge-confirm-input {
    flex: 1 1 100%;
    width: 100%;
  }

  /* 弹窗内输入默认仅 32px，低于项目移动端 40px 触控约定，此处抬齐 */
  .purge-confirm-input :deep(.el-input__wrapper),
  .purge-row :deep(.el-input-number .el-input__wrapper) {
    min-height: 40px;
  }

  /* 清空按钮外层多了 tooltip 包装层，flex 需挂在包装层上 */
  .purge-row .purge-btn-wrap {
    flex: 1 1 100%;
  }

  .purge-row .purge-btn-wrap :deep(.el-button) {
    width: 100%;
    min-height: 40px;
    margin-left: 0;
  }

  /* 关键引导文字：窄屏下 0.75rem 偏小，抬一档保证可读 */
  .purge-status {
    font-size: 0.8rem;
  }
}
</style>
