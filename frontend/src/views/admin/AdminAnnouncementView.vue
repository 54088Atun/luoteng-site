<template>
  <div v-loading="loading" class="admin-announcements">
    <div class="page-title-row">
      <h1 class="page-title">公告管理</h1>
      <el-button v-if="!auth.isObserver" type="primary" @click="openCreate">新建公告</el-button>
    </div>

    <el-empty v-if="!list.length" description="暂无公告" />

    <el-table v-else :data="list" stripe style="width: 100%" class="desk-table">
      <el-table-column prop="id" label="ID" width="60" />
      <el-table-column prop="title" label="标题" />
      <el-table-column label="内容摘要" min-width="200">
        <template #default="{ row }">
          <el-tooltip :content="row.content" placement="top">
            <span class="content-preview">{{ preview(row.content) }}</span>
          </el-tooltip>
        </template>
      </el-table-column>
      <el-table-column label="状态" width="80">
        <template #default="{ row }">
          <el-tag :type="row.is_active == 1 ? 'success' : 'info'" size="small">
            {{ row.is_active == 1 ? '启用' : '停用' }}
          </el-tag>
        </template>
      </el-table-column>
      <el-table-column label="发布位置" width="120">
        <template #default="{ row }">
          <el-tag :type="publishOf(row) === 'popup' ? 'primary' : publishOf(row) === 'both' ? 'success' : 'warning'" size="small" effect="plain">
            {{ publishLabel(publishOf(row)) }}
          </el-tag>
        </template>
      </el-table-column>
      <el-table-column label="展示次数" width="90" align="center">
        <template #default="{ row }">
          {{ row.view_count || 0 }}
        </template>
      </el-table-column>
      <el-table-column label="关闭次数" width="90" align="center">
        <template #default="{ row }">
          {{ row.close_count || 0 }}
        </template>
      </el-table-column>
      <el-table-column label="关闭率" width="100" align="center">
        <template #default="{ row }">
          <span v-if="(row.view_count || 0) > 0" class="rate-text">
            {{ Math.round(((row.close_count || 0) / row.view_count) * 100) }}%
          </span>
          <span v-else class="text-gray-400">-</span>
        </template>
      </el-table-column>
      <el-table-column prop="created_at" label="创建时间" width="160" />
      <el-table-column label="操作" width="220">
        <template #default="{ row }">
          <span v-if="auth.isObserver" class="text-gray-400 text-xs">仅查看</span>
          <template v-else>
            <el-button size="small" @click="openEdit(row)">编辑</el-button>
            <el-button size="small" :type="row.is_active == 1 ? 'danger' : 'success'" @click="toggle(row)">
              {{ row.is_active == 1 ? '停用' : '启用' }}
            </el-button>
            <el-button size="small" type="danger" @click="remove(row)">删除</el-button>
          </template>
        </template>
      </el-table-column>
    </el-table>

    <!-- 移动端卡片列表（窄屏替换表格） -->
    <div v-if="list.length" class="mob-cards">
      <article v-for="row in list" :key="row.id" class="mob-card">
        <div class="mob-head">
          <div class="mob-avatar mob-avatar--square">📢</div>
          <div class="mob-main">
            <p class="mob-name mob-name--single">{{ row.title }}</p>
            <div class="mob-tags">
              <el-tag :type="row.is_active == 1 ? 'success' : 'info'" size="small">
                {{ row.is_active == 1 ? '启用' : '停用' }}
              </el-tag>
            </div>
          </div>
        </div>

        <p class="mob-content">{{ row.content }}</p>

        <div class="mob-fields">
          <div class="mob-field">
            <label>发布位置</label>
            <span>{{ publishLabel(publishOf(row)) }}</span>
          </div>
          <div class="mob-field">
            <label>展示次数</label>
            <span>{{ row.view_count || 0 }}</span>
          </div>
          <div class="mob-field">
            <label>关闭次数</label>
            <span>{{ row.close_count || 0 }}</span>
          </div>
          <div class="mob-field">
            <label>关闭率</label>
            <span v-if="(row.view_count || 0) > 0">{{ Math.round(((row.close_count || 0) / (row.view_count || 1)) * 100) }}%</span>
            <span v-else>-</span>
          </div>
          <div class="mob-field">
            <label>创建时间</label>
            <span>{{ row.created_at }}</span>
          </div>
        </div>

        <p v-if="auth.isObserver" class="mob-readonly">仅查看</p>
        <div v-else class="mob-actions mob-actions--3">
          <button type="button" class="mob-action mob-action--primary" @click="openEdit(row)">编辑</button>
          <button
            type="button"
            class="mob-action"
            :class="row.is_active == 1 ? 'mob-action--warn' : ''"
            @click="toggle(row)"
          >{{ row.is_active == 1 ? '停用' : '启用' }}</button>
          <button type="button" class="mob-action mob-action--danger" @click="remove(row)">删除</button>
        </div>
      </article>
    </div>

    <el-dialog v-model="dialogVisible" :title="form.id ? '编辑公告' : '新建公告'" width="500px">
      <el-form ref="formRef" :model="form" :rules="rules" label-position="top">
        <el-form-item label="标题" prop="title">
          <el-input v-model="form.title" maxlength="255" placeholder="请输入公告标题" />
          <ai-writer-bar
            v-model="form.title"
            v-model:ai-assisted="form.ai_assisted"
            context="公告标题"
            perm="announcements"
          />
        </el-form-item>
        <el-form-item label="内容" prop="content">
          <el-input v-model="form.content" type="textarea" :rows="5" placeholder="请输入公告内容（支持换行）" />
          <ai-writer-bar
            v-model="form.content"
            v-model:ai-assisted="form.ai_assisted"
            context="网站公告内容，面向所有访客"
            perm="announcements"
          />
        </el-form-item>
        <el-form-item label="发布位置">
          <el-radio-group v-model="form.publish">
            <el-radio value="popup">公告弹窗</el-radio>
            <el-radio value="both">弹窗 + 站内消息</el-radio>
            <el-radio value="message">仅站内消息</el-radio>
          </el-radio-group>
          <div class="publish-hint">站内消息将推送到全部注册用户的「消息」中心（带未读提醒）；已推送过的公告再次开启消息不重复推送。</div>
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="dialogVisible = false">取消</el-button>
        <el-button type="primary" :loading="submitting" @click="submit">保存</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script setup lang="ts">
import { reactive, ref, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import type { FormInstance, FormRules } from 'element-plus'
import { useAuthStore } from '@/stores/auth'
import { useAdminApi } from '@/api/admin'
import AiWriterBar from '@/components/admin/AiWriterBar.vue'

/** 公告行 */
interface AnnouncementRow {
  id: number
  title: string
  content: string
  is_active?: number | string
  send_msg?: number | string
  ai_assisted?: boolean | number
  view_count?: number
  close_count?: number
  created_at?: string | null
}

/** 表单模型：id 为 null 表示新建 */
interface AnnouncementForm {
  id: number | null
  title: string
  content: string
  publish: string
  ai_assisted: boolean
}

const auth = useAuthStore()
const { getAnnouncements, createAnnouncement, updateAnnouncement, toggleAnnouncement, deleteAnnouncement } = useAdminApi()

const loading = ref(false)
const list = ref<AnnouncementRow[]>([])
const dialogVisible = ref(false)
const submitting = ref(false)
const formRef = ref<FormInstance | null>(null)

const form = reactive<AnnouncementForm>({
  id: null,
  title: '',
  content: '',
  publish: 'popup',
  // P0-5：文本是否曾采纳 AI 文案（仅内部追溯，不对外展示）
  ai_assisted: false
})

const rules: FormRules = {
  title: [{ required: true, message: '请输入标题', trigger: 'blur' }],
  content: [{ required: true, message: '请输入内容', trigger: 'blur' }]
}

// 发布位置（is_active + send_msg 组合）
function publishOf(row: AnnouncementRow): string {
  const popup = String(row.is_active) === '1'
  const msg = String(row.send_msg) === '1'
  if (popup && msg) return 'both'
  if (msg) return 'message'
  return 'popup' // send_msg=0 且激活时是纯弹窗；双 0 的关闭稿按弹窗展示
}

const PUBLISH_LABELS: Record<string, string> = { popup: '弹窗', both: '弹窗+消息', message: '仅消息' }

function publishLabel(p: string): string {
  return PUBLISH_LABELS[p] || p
}

function preview(content?: string | null): string {
  if (!content) return ''
  return content.length > 40 ? content.substring(0, 40) + '...' : content
}

async function load() {
  loading.value = true
  try {
    const res = await getAnnouncements()
    if (res.success) {
      list.value = res.data || []
    } else {
      ElMessage.error(res.message || '加载公告失败')
    }
  } catch (err) {
    ElMessage.error((err as { message?: string } | null)?.message || '加载公告失败')
  } finally {
    loading.value = false
  }
}

function openCreate() {
  form.id = null
  form.title = ''
  form.content = ''
  form.publish = 'popup'
  form.ai_assisted = false
  dialogVisible.value = true
}

function openEdit(row: AnnouncementRow) {
  form.id = row.id
  form.title = row.title
  form.content = row.content
  form.publish = publishOf(row)
  // 已有痕迹保持为真，避免把历史 AI 参与记录误显示为「未使用」
  form.ai_assisted = !!row.ai_assisted
  dialogVisible.value = true
}

async function submit() {
  const valid = await formRef.value?.validate().catch(() => false)
  if (!valid) return

  submitting.value = true
  const isActive = form.publish === 'popup' || form.publish === 'both' ? 1 : 0
  const sendMsg = form.publish === 'both' || form.publish === 'message' ? 1 : 0
  const res = form.id
    ? await updateAnnouncement({
        id: form.id,
        title: form.title,
        content: form.content,
        is_active: isActive,
        send_msg: sendMsg,
        ai_assisted: form.ai_assisted
      })
    : await createAnnouncement({
        title: form.title,
        content: form.content,
        is_active: isActive,
        send_msg: sendMsg,
        ai_assisted: form.ai_assisted
      })
  submitting.value = false

  if (res.success) {
    ElMessage.success(form.id ? '公告已更新' : '公告已发布')
    dialogVisible.value = false
    await load()
  } else {
    ElMessage.error(res.message || '操作失败')
  }
}

async function toggle(row: AnnouncementRow) {
  if (auth.isObserver) return
  const action = row.is_active == 1 ? '停用' : '启用'
  try {
    await ElMessageBox.confirm(`确定${action}该公告？`, '提示', { type: 'warning' })
  } catch {
    return
  }
  const res = await toggleAnnouncement({ id: row.id, is_active: row.is_active == 1 ? 0 : 1 })
  if (res.success) {
    ElMessage.success(`公告已${action}`)
    await load()
  } else {
    ElMessage.error(res.message || '操作失败')
  }
}

async function remove(row: AnnouncementRow) {
  if (auth.isObserver) return
  try {
    await ElMessageBox.confirm('确定删除该公告？此操作不可撤销。', '警告', { type: 'error' })
  } catch {
    return
  }
  const res = await deleteAnnouncement(row.id)
  if (res.success) {
    ElMessage.success('公告已删除')
    await load()
  } else {
    ElMessage.error(res.message || '删除失败')
  }
}

onMounted(load)
</script>

<style scoped>
.page-title-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 20px;
}

.page-title {
  font-size: 1.5rem;
  font-weight: 600;
  color: var(--text);
  margin: 0;
}

.content-preview {
  display: inline-block;
  max-width: 280px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  color: var(--text-dim);
}

.publish-hint {
  font-size: 12px;
  color: var(--text-dim);
  line-height: 1.5;
  margin-top: 4px;
  width: 100%;
}

.rate-text {
  color: var(--accent);
  font-weight: 600;
}

.text-gray-400 {
  color: var(--text-dim);
}

.text-xs {
  font-size: 0.75rem;
}

/* ===== 移动端卡片：方形徽标 ===== */
.mob-avatar--square {
  border-radius: 10px;
  font-size: 20px;
  line-height: 1;
}

/* ===== 移动端：本页无 24px 根内边距与卡片容器，弹窗/表单交全局 admin-mobile.css；
    桌面表格由 .desk-table 隐去后 .mob-cards 自然呈现，此处仅整理页面留白 ===== */
@media (max-width: 768px) {
  .admin-announcements {
    padding: 0;
  }

  .admin-announcements .page-title-row {
    margin-bottom: 12px;
  }

  .admin-announcements .el-empty {
    padding: 32px 0;
  }
}
</style>
