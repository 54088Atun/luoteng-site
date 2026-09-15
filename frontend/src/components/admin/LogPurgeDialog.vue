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
        <el-button
          type="primary"
          plain
          :loading="busy"
          :disabled="busyAll"
          @click="emit('purge', keepDays)"
        >
          清理
        </el-button>
      </div>
      <p class="purge-note">
        将删除 {{ keepDays }} 天前的记录。注意：当天的记录不受影响，即使设为 1 天也会保留。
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
          :placeholder="`输入「${CONFIRM_WORD}」以确认`"
          class="purge-confirm-input"
          :disabled="busy || busyAll"
        />
        <el-button
          type="danger"
          :loading="busyAll"
          :disabled="!canClearAll || busy"
          @click="handleClearAll"
        >
          清空全部
        </el-button>
      </div>
    </section>

    <template #footer>
      <el-button :disabled="busy || busyAll" @click="emit('update:modelValue', false)">
        关闭
      </el-button>
    </template>
  </el-dialog>
</template>

<script setup>
import { ref, computed } from 'vue'

/**
 * 日志清理对话框（访问日志 / 操作日志 / 邮件去向三处共用）。
 *
 * 组件本身不发起请求，只负责收集参数与做二次确认，删除动作由父组件执行 ——
 * 因为三个模块的接口与刷新逻辑各不相同。
 *
 * 「清空全部」是本项目里唯一的不可恢复操作，故要求手动输入确认词才放行，
 * 避免误点毁掉全部审计数据。
 */
const props = defineProps({
  modelValue: { type: Boolean, default: false },
  title: { type: String, default: '清理日志' },
  /** 记录类型名，用于拼装文案，如「访问记录」 */
  entity: { type: String, default: '记录' },
  /** 当前记录数；null 表示未知，文案降级显示 */
  total: { type: Number, default: null },
  /** 按天数清理进行中 */
  busy: { type: Boolean, default: false },
  /** 清空全部进行中 */
  busyAll: { type: Boolean, default: false }
})

const emit = defineEmits(['update:modelValue', 'purge', 'purge-all'])

const CONFIRM_WORD = '清空'

const keepDays = ref(90)
const confirmText = ref('')

const totalLabel = computed(() =>
  props.total === null || props.total === undefined ? '未知' : props.total
)

const canClearAll = computed(() => confirmText.value.trim() === CONFIRM_WORD)

// 每次打开都回到初始状态：避免上一次残留的确认词让「清空全部」处于可点状态
function resetState() {
  keepDays.value = 90
  confirmText.value = ''
}

function handleClearAll() {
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

  .purge-row :deep(.el-button) {
    flex: 1 1 100%;
    margin-left: 0;
  }
}
</style>
