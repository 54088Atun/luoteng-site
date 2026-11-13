<template>
  <div class="image-input">
    <el-input
      :model-value="modelValue"
      placeholder="/images/logo2D.png 或 https://..."
      clearable
      :disabled="disabled"
      @update:model-value="$emit('update:modelValue', $event)"
    />
    <el-upload
      action="#"
      :auto-upload="false"
      :show-file-list="false"
      :disabled="disabled || uploading"
      accept="image/*"
      @change="handleChange"
    >
      <el-button :loading="uploading" :disabled="disabled" size="small">
        上传
      </el-button>
    </el-upload>
    <img v-if="previewUrl" :src="previewUrl" alt="预览" class="image-preview" decoding="async" />
  </div>
</template>

<script setup lang="ts">
import { ref, computed } from 'vue'
import { ElMessage } from 'element-plus'
import type { UploadFile } from 'element-plus'
import { useAdminApi } from '@/api/admin'

const props = defineProps<{
  modelValue?: string
  disabled?: boolean
}>()

const emit = defineEmits<{
  'update:modelValue': [value: string]
}>()

const { uploadFile } = useAdminApi()
const uploading = ref(false)

const previewUrl = computed(() => {
  const val = props.modelValue || ''
  return val.startsWith('/') || val.startsWith('http') ? val : ''
})

async function handleChange(file: UploadFile) {
  const raw = file.raw
  if (!raw) return
  if (!raw.type.startsWith('image/')) {
    ElMessage.warning('请选择图片文件')
    return
  }

  uploading.value = true
  try {
    const formData = new FormData()
    formData.append('file', raw)
    const res = await uploadFile(formData)
    // /admin/upload.php 返回的是打平结构 { ok, success, msg, url, path, ... }，没有 data 层；
    // useApi.normalizeResponse 发现 success 存在却没有 data，会把 data 置为 null，故只能读顶层 url。
    // （全仓其余 4 处 uploadFile 调用同样读顶层 res.url，只有本文件与 AdminMediaView 读错了层级）
    if (res.ok && res.url) {
      emit('update:modelValue', res.url)
      ElMessage.success('上传成功')
    } else {
      ElMessage.error(res.message || '上传失败')
    }
  } catch (err) {
    ElMessage.error((err as { message?: string } | null)?.message || '上传失败')
  } finally {
    uploading.value = false
  }
}
</script>

<style scoped>
.image-input {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
}

.image-input .el-input {
  flex: 1;
  min-width: 180px;
}

.image-preview {
  width: 40px;
  height: 40px;
  object-fit: cover;
  border-radius: 6px;
  border: 1px solid var(--border);
  background: var(--bg);
}

/* ===== 移动端：窄屏下输入优先占满整行，按钮独立成行触控放大 ===== */
@media (max-width: 768px) {
  .image-input {
    gap: 8px;
  }

  .image-input .el-input {
    flex: 1 1 100%;
    min-width: 0;
  }

  .image-input .el-button {
    height: 36px;
  }

  .image-preview {
    width: 36px;
    height: 36px;
  }
}
</style>
