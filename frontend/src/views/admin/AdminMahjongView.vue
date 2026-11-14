<template>
  <div class="admin-mahjong">
    <h1 class="page-title">麻将管理</h1>

    <div class="overview-row">
      <div class="overview-card">
        <div class="overview-num">{{ overview.rooms_total }}</div>
        <div class="overview-label">房间总数</div>
      </div>
      <div class="overview-card">
        <div class="overview-num">{{ overview.rooms_active }}</div>
        <div class="overview-label">活跃房间</div>
      </div>
      <div class="overview-card">
        <div class="overview-num">{{ overview.games_total }}</div>
        <div class="overview-label">对局总数</div>
      </div>
      <div class="overview-card">
        <div class="overview-num">{{ overview.users_total }}</div>
        <div class="overview-label">玩家总数</div>
      </div>
      <div class="overview-card">
        <div class="overview-num">{{ overview.beans_avg }}</div>
        <div class="overview-label">平均豆子</div>
      </div>
    </div>

    <div class="card">
      <el-tabs v-model="activeTab" type="border-card" @tab-change="onTabChange">
        <el-tab-pane label="房间列表" name="rooms">
          <div class="toolbar">
            <el-select v-model="roomQuery.status" placeholder="全部状态" class="filter-select" clearable>
              <el-option label="全部状态" value="" />
              <el-option label="等待中" value="waiting" />
              <el-option label="游戏中" value="playing" />
              <el-option label="已结束" value="finished" />
            </el-select>
            <el-select v-model="roomQuery.type" placeholder="全部类型" class="filter-select" clearable>
              <el-option label="全部类型" value="" />
              <el-option label="血流成河" value="blood" />
              <el-option label="血战到底" value="fight" />
              <el-option label="经典麻将" value="classic" />
            </el-select>
            <el-button type="primary" @click="searchRooms">搜索</el-button>
          </div>

          <el-table v-loading="loading" :data="rooms" stripe style="width: 100%" class="desk-table">
            <el-table-column prop="id" label="ID" width="80" />
            <el-table-column prop="room_code" label="房间号" width="120" />
            <el-table-column prop="game_type" label="类型" width="120">
              <template #default="{ row }">
                <el-tag size="small">{{ typeName(row.game_type) }}</el-tag>
              </template>
            </el-table-column>
            <el-table-column prop="status" label="状态" width="100">
              <template #default="{ row }">
                <el-tag size="small" :type="statusTagType(row.status)">{{ statusName(row.status) }}</el-tag>
              </template>
            </el-table-column>
            <el-table-column prop="owner_name" label="房主" width="140" />
            <el-table-column prop="created_at" label="创建时间" width="170" />
            <el-table-column label="操作" width="180" fixed="right">
              <template #default="{ row }">
                <el-button link type="primary" size="small" @click="showPlayers(row)">玩家</el-button>
                <el-button
                  v-if="!auth.isObserver && row.status !== 'finished'"
                  link
                  type="danger"
                  size="small"
                  @click="confirmCloseRoom(row)"
                >
                  关闭
                </el-button>
              </template>
            </el-table-column>
          </el-table>

          <!-- 移动端房间卡片（窄屏替换表格） -->
          <div v-loading="loading" class="mob-cards" :class="{ 'is-loading': loading }">
            <template v-if="rooms.length">
            <article v-for="row in rooms" :key="row.id" class="mob-card">
              <div class="mob-head">
                <div class="mob-avatar mob-tile">🀄</div>
                <div class="mob-main">
                  <p class="mob-name mob-name--single">房间 {{ row.room_code || row.id }}</p>
                  <div class="mob-tags">
                    <el-tag size="small">{{ typeName(row.game_type) }}</el-tag>
                    <el-tag size="small" :type="statusTagType(row.status)">{{ statusName(row.status) }}</el-tag>
                  </div>
                </div>
              </div>
              <div class="mob-fields">
                <div class="mob-field"><label>ID</label><span>{{ row.id }}</span></div>
                <div class="mob-field"><label>房主</label><span>{{ row.owner_name || '—' }}</span></div>
                <div class="mob-field"><label>创建时间</label><span>{{ row.created_at }}</span></div>
              </div>
              <div class="mob-actions mob-actions--2">
                <button type="button" class="mob-action mob-action--primary" @click="showPlayers(row)">玩家</button>
                <button
                  v-if="!auth.isObserver && row.status !== 'finished'"
                  type="button"
                  class="mob-action mob-action--danger"
                  @click="confirmCloseRoom(row)"
                >关闭</button>
              </div>
            </article>
            </template>
            <div v-else class="mob-empty">暂无房间</div>
          </div>

          <div class="pagination-row">
            <el-pagination
              v-model:current-page="roomQuery.page"
              :page-size="20"
              :total="roomTotal"
              :pager-count="7"
              layout="prev, pager, next, jumper"
              background
              @current-change="loadRooms"
            />
            <span class="page-info">共 {{ Math.ceil(roomTotal / 20) }} 页</span>
          </div>
        </el-tab-pane>

        <el-tab-pane label="对局记录" name="games">
          <el-table v-loading="loading" :data="games" stripe style="width: 100%" class="desk-table">
            <el-table-column prop="id" label="ID" width="80" />
            <el-table-column prop="room_id" label="房间ID" width="100" />
            <el-table-column prop="winner_uid" label="赢家UID" width="120" />
            <el-table-column prop="score_change" label="分数变化" width="120" />
            <el-table-column prop="created_at" label="创建时间" width="170" />
          </el-table>

          <!-- 移动端对局卡片（窄屏替换表格） -->
          <div v-loading="loading" class="mob-cards" :class="{ 'is-loading': loading }">
            <template v-if="games.length">
            <article v-for="row in games" :key="row.id" class="mob-card">
              <div class="mob-head">
                <div class="mob-avatar mob-tile">🎴</div>
                <div class="mob-main">
                  <p class="mob-name mob-name--single">对局 #{{ row.id }}</p>
                  <p class="mob-sub">赢家 UID：{{ row.winner_uid || '—' }}</p>
                </div>
              </div>
              <div class="mob-fields">
                <div class="mob-field"><label>房间ID</label><span>{{ row.room_id }}</span></div>
                <div class="mob-field"><label>分数变化</label><span>{{ row.score_change }}</span></div>
                <div class="mob-field"><label>创建时间</label><span>{{ row.created_at }}</span></div>
              </div>
            </article>
            </template>
            <div v-else class="mob-empty">暂无对局</div>
          </div>

          <div class="pagination-row">
            <el-pagination
              v-model:current-page="gameQuery.page"
              :page-size="20"
              :total="gameTotal"
              :pager-count="7"
              layout="prev, pager, next, jumper"
              background
              @current-change="loadGames"
            />
            <span class="page-info">共 {{ Math.ceil(gameTotal / 20) }} 页</span>
          </div>
        </el-tab-pane>

        <el-tab-pane label="玩家豆子" name="users">
          <el-table v-loading="loading" :data="users" stripe style="width: 100%" class="desk-table">
            <el-table-column prop="uid" label="UID" width="90" />
            <el-table-column prop="nickname" label="昵称" width="140" />
            <el-table-column prop="username" label="用户名" width="140" />
            <el-table-column prop="beans" label="豆子" width="120" />
            <el-table-column prop="last_reset_time" label="最后重置" width="170" />
            <el-table-column label="操作" width="160" fixed="right">
              <template #default="{ row }">
                <el-button
                  v-if="!auth.isObserver"
                  link
                  type="primary"
                  size="small"
                  @click="openResetBeans(row)"
                >
                  重置豆子
                </el-button>
              </template>
            </el-table-column>
          </el-table>

          <!-- 移动端玩家卡片（窄屏替换表格） -->
          <div v-loading="loading" class="mob-cards" :class="{ 'is-loading': loading }">
            <template v-if="users.length">
            <article v-for="row in users" :key="row.uid" class="mob-card">
              <div class="mob-head">
                <div class="mob-avatar">{{ (row.nickname || row.username || '?').charAt(0).toUpperCase() }}</div>
                <div class="mob-main">
                  <p class="mob-name mob-name--single">{{ row.nickname || row.username || '未知玩家' }}</p>
                  <p v-if="row.username && row.username !== row.nickname" class="mob-sub">@{{ row.username }}</p>
                </div>
              </div>
              <div class="mob-fields">
                <div class="mob-field"><label>UID</label><span>{{ row.uid }}</span></div>
                <div class="mob-field"><label>豆子</label><span>{{ row.beans }}</span></div>
                <div class="mob-field"><label>最后重置</label><span>{{ row.last_reset_time || '—' }}</span></div>
              </div>
              <div v-if="!auth.isObserver" class="mob-actions mob-actions--1">
                <button type="button" class="mob-action mob-action--primary" @click="openResetBeans(row)">重置豆子</button>
              </div>
            </article>
            </template>
            <div v-else class="mob-empty">暂无玩家</div>
          </div>

          <div class="pagination-row">
            <el-pagination
              v-model:current-page="userQuery.page"
              :page-size="30"
              :total="userTotal"
              :pager-count="7"
              layout="prev, pager, next, jumper"
              background
              @current-change="loadUsers"
            />
            <span class="page-info">共 {{ Math.ceil(userTotal / 30) }} 页</span>
          </div>
        </el-tab-pane>
      </el-tabs>
    </div>

    <el-dialog v-model="playersVisible" title="房间玩家" width="600px" destroy-on-close>
      <el-table :data="players" stripe style="width: 100%">
        <el-table-column prop="position" label="位置" width="80" />
        <el-table-column prop="uid" label="UID" width="100" />
        <el-table-column prop="nickname" label="昵称" />
        <el-table-column prop="ready" label="准备" width="80">
          <template #default="{ row }">
            <el-tag v-if="row.ready" type="success" size="small">已准备</el-tag>
            <el-tag v-else type="info" size="small">未准备</el-tag>
          </template>
        </el-table-column>
      </el-table>
      <template #footer>
        <el-button @click="playersVisible = false">关闭</el-button>
      </template>
    </el-dialog>

    <el-dialog v-model="resetVisible" title="重置豆子" width="400px" :close-on-click-modal="false" destroy-on-close>
      <el-form ref="resetFormRef" :model="resetForm" :rules="resetRules" label-width="80px">
        <el-form-item label="用户">
          <span>{{ resetForm.nickname }} (UID: {{ resetForm.uid }})</span>
        </el-form-item>
        <el-form-item label="豆子数" prop="beans">
          <el-input-number v-model="resetForm.beans" :min="0" :step="100" step-strictly />
        </el-form-item>
      </el-form>
      <template #footer>
        <span class="dialog-footer">
          <el-button @click="resetVisible = false">取消</el-button>
          <el-button type="primary" :loading="saving" @click="handleResetBeans">保存</el-button>
        </span>
      </template>
    </el-dialog>
  </div>
</template>

<script setup lang="ts">
import { reactive, ref, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import type { FormInstance, FormRules } from 'element-plus'
import { useAdminApi } from '@/api/admin'
import { useAuthStore } from '@/stores/auth'

interface MahjongOverview {
  rooms_total: number
  rooms_active: number
  games_total: number
  users_total: number
  beans_avg: number
}

interface MahjongRoomRow {
  id: number
  room_code?: string
  game_type?: string
  status?: string
  owner_name?: string
  created_at?: string
}

interface MahjongGameRow {
  id: number
  room_id?: number
  winner_uid?: number | null
  score_change?: number
  created_at?: string
}

interface MahjongUserRow {
  uid: number
  nickname?: string
  username?: string
  beans?: number
  last_reset_time?: string
}

interface MahjongPlayerRow {
  position?: string | number
  uid?: number
  nickname?: string
  ready?: boolean
}

const adminApi = useAdminApi()
const auth = useAuthStore()

const loading = ref(false)
const saving = ref(false)
const activeTab = ref('rooms')

const overview = reactive<MahjongOverview>({
  rooms_total: 0,
  rooms_active: 0,
  games_total: 0,
  users_total: 0,
  beans_avg: 0
})

const rooms = ref<MahjongRoomRow[]>([])
const roomTotal = ref(0)
const roomQuery = reactive({ page: 1, status: '', type: '' })

const games = ref<MahjongGameRow[]>([])
const gameTotal = ref(0)
const gameQuery = reactive({ page: 1 })

const users = ref<MahjongUserRow[]>([])
const userTotal = ref(0)
const userQuery = reactive({ page: 1 })

const players = ref<MahjongPlayerRow[]>([])
const playersVisible = ref(false)
const currentRoom = ref<MahjongRoomRow | null>(null)

const resetVisible = ref(false)
const resetFormRef = ref<FormInstance | null>(null)
const resetForm = reactive({ uid: 0, nickname: '', beans: 500 })
const resetRules: FormRules = {
  beans: [{ required: true, message: '请输入豆子数', trigger: 'change' }]
}

const typeMap: Record<string, string> = {
  blood: '血流成河',
  fight: '血战到底',
  classic: '经典麻将'
}

const statusMap: Record<string, string> = {
  waiting: '等待中',
  playing: '游戏中',
  finished: '已结束'
}

/** 统一取接口错误文案（后端 msg 缺失时回退到 Error.message，再回退到兜底文案） */
function errMessage(err: unknown, fallback: string): string {
  return err instanceof Error && err.message ? err.message : fallback
}

function typeName(type?: string): string {
  return typeMap[type || ''] || type || ''
}

function statusName(status?: string): string {
  return statusMap[status || ''] || status || ''
}

function statusTagType(status?: string): string {
  if (status === 'waiting') return 'warning'
  if (status === 'playing') return 'success'
  return 'info'
}

async function loadOverview(): Promise<void> {
  try {
    const res = await adminApi.getMahjongOverview()
    if (res.ok) {
      Object.assign(overview, res.overview)
    }
  } catch {
    // 概览失败不阻断主流程
  }
}

async function loadRooms(): Promise<void> {
  loading.value = true
  try {
    const res = await adminApi.getMahjongRooms({
      page: roomQuery.page,
      status: roomQuery.status,
      type: roomQuery.type
    })
    if (res.ok) {
      rooms.value = res.rooms || []
      roomTotal.value = res.total || 0
    } else {
      ElMessage.error(res.msg || '获取房间列表失败')
    }
  } catch (err) {
    ElMessage.error(errMessage(err, '获取房间列表失败'))
  } finally {
    loading.value = false
  }
}

async function loadGames(): Promise<void> {
  loading.value = true
  try {
    const res = await adminApi.getMahjongGames({ page: gameQuery.page })
    if (res.ok) {
      games.value = res.games || []
      gameTotal.value = res.total || 0
    } else {
      ElMessage.error(res.msg || '获取对局记录失败')
    }
  } catch (err) {
    ElMessage.error(errMessage(err, '获取对局记录失败'))
  } finally {
    loading.value = false
  }
}

async function loadUsers(): Promise<void> {
  loading.value = true
  try {
    const res = await adminApi.getMahjongUsers({ page: userQuery.page })
    if (res.ok) {
      users.value = res.users || []
      userTotal.value = res.total || 0
    } else {
      ElMessage.error(res.msg || '获取玩家列表失败')
    }
  } catch (err) {
    ElMessage.error(errMessage(err, '获取玩家列表失败'))
  } finally {
    loading.value = false
  }
}

function searchRooms(): void {
  roomQuery.page = 1
  loadRooms()
}

function onTabChange(tab: string | number): void {
  if (tab === 'rooms') loadRooms()
  if (tab === 'games') loadGames()
  if (tab === 'users') loadUsers()
}

async function showPlayers(row: MahjongRoomRow): Promise<void> {
  currentRoom.value = row
  try {
    const res = await adminApi.getMahjongPlayers(row.id)
    if (res.ok) {
      players.value = res.players || []
      playersVisible.value = true
    } else {
      ElMessage.error(res.msg || '获取玩家失败')
    }
  } catch (err) {
    ElMessage.error(errMessage(err, '获取玩家失败'))
  }
}

function confirmCloseRoom(row: MahjongRoomRow): void {
  ElMessageBox.confirm(
    `确定强制关闭房间 ${row.room_code || row.id} 吗？`,
    '关闭房间',
    { confirmButtonText: '关闭', cancelButtonText: '取消', type: 'warning' }
  )
    .then(async () => {
      const res = await adminApi.closeMahjongRoom(row.id)
      if (res.ok) {
        ElMessage.success('房间已关闭')
        loadRooms()
      } else {
        ElMessage.error(res.msg || '关闭失败')
      }
    })
    .catch(() => {})
}

function openResetBeans(row: MahjongUserRow): void {
  resetForm.uid = row.uid
  resetForm.nickname = row.nickname || row.username || ''
  resetForm.beans = row.beans || 500
  resetVisible.value = true
}

async function handleResetBeans(): Promise<void> {
  if (!resetFormRef.value) return
  const valid = await resetFormRef.value.validate().catch(() => false)
  if (!valid) return

  saving.value = true
  try {
    const res = await adminApi.resetMahjongBeans(resetForm.uid, resetForm.beans)
    if (res.ok) {
      ElMessage.success(res.msg || '豆子已重置')
      resetVisible.value = false
      loadUsers()
    } else {
      ElMessage.error(res.msg || '重置失败')
    }
  } catch (err) {
    ElMessage.error(errMessage(err, '重置失败'))
  } finally {
    saving.value = false
  }
}

onMounted(() => {
  loadOverview()
  loadRooms()
})
</script>

<style scoped>
.admin-mahjong {
  padding: 24px;
  color: var(--text);
}

.page-title {
  font-size: 24px;
  font-weight: 600;
  color: var(--text);
  margin: 0 0 20px;
}

.overview-row {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
  gap: 16px;
  margin-bottom: 24px;
}

.overview-card {
  background-color: var(--surface);
  border: 1px solid var(--border);
  border-radius: 8px;
  padding: 20px;
  text-align: center;
}

.overview-num {
  font-size: 1.8rem;
  font-weight: 700;
  color: var(--accent);
}

.overview-label {
  font-size: 0.85rem;
  color: var(--text-dim);
  margin-top: 4px;
}

.card {
  background-color: var(--surface);
  border: 1px solid var(--border);
  border-radius: 8px;
  padding: 20px;
}

.toolbar {
  display: flex;
  gap: 12px;
  margin-bottom: 16px;
  align-items: center;
  flex-wrap: wrap;
}

.filter-select {
  width: 140px;
}

.pagination-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: 16px;
  flex-wrap: wrap;
  gap: 12px;
}

.page-info {
  color: var(--text-dim);
  font-size: 14px;
}

:deep(.el-tabs--border-card) {
  background-color: transparent;
  border: none;
  box-shadow: none;
}

:deep(.el-tabs__header) {
  background-color: var(--bg);
  border-bottom: 1px solid var(--border);
}

:deep(.el-tabs__item) {
  color: var(--text-dim);
}

:deep(.el-tabs__item.is-active) {
  color: var(--accent);
  background-color: var(--surface);
  border-right-color: var(--border);
  border-left-color: var(--border);
}

:deep(.el-tabs__content) {
  background-color: var(--surface);
}

:deep(.el-table) {
  background-color: transparent;
  --el-table-row-hover-bg-color: var(--surface-hover);
  --el-table-header-bg-color: var(--surface);
  --el-table-tr-bg-color: var(--surface);
  --el-table-border-color: var(--border);
  color: var(--text);
}

:deep(.el-table th.el-table__cell) {
  background-color: var(--surface);
  color: var(--text);
  font-weight: 600;
}

:deep(.el-table td.el-table__cell) {
  background-color: var(--surface);
  color: var(--text);
  border-bottom-color: var(--border);
}

:deep(.el-table--striped .el-table__body tr.el-table__row--striped td.el-table__cell) {
  background-color: var(--bg);
}

:deep(.el-pagination.is-background .btn-prev),
:deep(.el-pagination.is-background .btn-next),
:deep(.el-pagination.is-background .el-pager li) {
  background-color: var(--surface);
  color: var(--text-dim);
  border: 1px solid var(--border);
}

:deep(.el-pagination.is-background .el-pager li.is-active) {
  background-color: var(--accent);
  color: var(--bg);
  border-color: var(--accent);
}

:deep(.el-input__wrapper),
:deep(.el-select .el-input__wrapper) {
  background-color: var(--bg);
  box-shadow: 0 0 0 1px var(--border) inset;
}

:deep(.el-input__inner) {
  color: var(--text);
}

:deep(.el-input__inner::placeholder) {
  color: var(--text-dim);
}

:deep(.el-dialog) {
  background-color: var(--surface);
  border: 1px solid var(--border);
}

:deep(.el-dialog__title) {
  color: var(--text);
}

:deep(.el-form-item__label) {
  color: var(--text);
}

:deep(.el-button--primary) {
  --el-button-bg-color: var(--accent);
  --el-button-border-color: var(--accent);
  --el-button-text-color: var(--bg);
  --el-button-hover-bg-color: var(--accent2);
  --el-button-hover-border-color: var(--accent2);
}

/* ===== 移动端：概览紧凑三列，卡片容器透明，表格由 mob-cards 呈现 ===== */
@media (max-width: 768px) {
  .admin-mahjong {
    padding: 0;
  }

  .page-title {
    margin-bottom: 12px;
  }

  .overview-row {
    grid-template-columns: repeat(3, 1fr);
    gap: 8px;
    margin-bottom: 12px;
  }

  .overview-card {
    padding: 10px 6px;
    border-radius: 10px;
  }

  .overview-num {
    font-size: 1.15rem;
  }

  .overview-label {
    font-size: 0.7rem;
    margin-top: 2px;
  }

  .card {
    background: transparent;
    border: none;
    padding: 0;
  }

  .toolbar {
    flex-direction: column;
    align-items: stretch;
    gap: 8px;
    margin-bottom: 12px;
  }

  .filter-select {
    width: 100%;
  }

  .toolbar > .el-button {
    width: 100%;
    margin-left: 0;
    height: 40px;
  }

  /* border-card：窄屏 content 去内边距、背景透明，让卡片列表直接铺在页面 */
  :deep(.el-tabs--border-card > .el-tabs__content) {
    padding: 0;
    background: transparent;
  }

  /* 房间/对局方形麻将牌徽标（覆盖全局圆形头像），玩家卡仍保持圆形 */
  .mob-tile {
    border-radius: 8px;
    font-size: 20px;
  }

  /* 单按钮操作行（全局仅定义 --2/--3） */
  .mob-actions--1 {
    grid-template-columns: 1fr;
  }

  .pagination-row {
    justify-content: center;
    margin-top: 14px;
  }

  .page-info {
    font-size: 12px;
  }
}
</style>
