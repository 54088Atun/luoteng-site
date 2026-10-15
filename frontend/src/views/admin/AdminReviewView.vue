<template>
  <div class="admin-review">
    <div class="page-title-row">
      <h1 class="page-title">投稿审核</h1>
    </div>
    <p class="page-hint">AI 自动判定色情/赌博/毒品等违规内容；文本放行但带图作品会转人工复核。</p>

    <!-- 状态统计条 -->
    <div class="stat-bar card">
      <button
        v-for="card in STATUS_CARDS"
        :key="card.status"
        type="button"
        class="stat-chip"
        :class="{ active: query.status === card.status }"
        @click="setStatusFilter(card.status)"
      >
        <span class="stat-num">{{ counts[card.countKey] ?? 0 }}</span>
        <span class="stat-label">{{ card.label }}</span>
      </button>
    </div>

    <div class="toolbar card">
      <el-select v-model="query.type" placeholder="全部类型" class="type-select" clearable>
        <el-option label="全部类型" value="" />
        <el-option label="作品" value="artwork" />
        <el-option label="外链小页面" value="mini" />
      </el-select>
      <el-select v-model="query.status" placeholder="全部状态" class="status-select" clearable @change="handleSearch">
        <el-option label="全部状态" value="" />
        <el-option label="待人工" value="manual" />
        <el-option label="待处理" value="pending" />
        <el-option label="已通过" value="approved" />
        <el-option label="已驳回" value="rejected" />
        <el-option label="回收站" value="draft" />
      </el-select>
      <el-input
        v-model="query.q"
        placeholder="搜索标题/投稿人..."
        clearable
        class="search-input"
        @keyup.enter="handleSearch"
      />
      <el-button type="primary" @click="handleSearch">搜索</el-button>
      <el-button @click="handleReset">重置</el-button>
      <!-- AI 策展入口（W5 · P0-4）：属「只读、只产建议」的 AI 操作，观察者（评审账号）也可体验。
           写操作（通过/驳回/采纳）对观察者一律隐藏，且后端 admin_gate 会对写接口 403。
           需先勾选待审投稿 -->
      <el-button
        type="primary"
        plain
        class="curate-btn"
        :disabled="!selectedIds.length || curationRunning"
        @click="runCurationAgent"
      >
        AI 策展<span v-if="selectedIds.length">（{{ selectedIds.length }}）</span>
      </el-button>
    </div>

    <div class="card">
      <el-table
        ref="reviewTableRef"
        v-loading="loading"
        :data="items"
        stripe
        style="width: 100%"
        class="desk-table"
        @selection-change="onSelectionChange"
      >
        <!-- 策展勾选（W5 · P0-4）：仅「待审」状态行可选；观察者也可勾选以便体验策展 Agent（只读，不写库） -->
        <el-table-column
          type="selection"
          width="46"
          align="center"
          :selectable="curationEligibleRow"
        />
        <el-table-column prop="id" label="ID" width="70" />
        <el-table-column label="类型" width="86" align="center">
          <template #default="{ row }">
            <el-tag :type="row.type === 'mini' ? 'warning' : 'primary'" effect="plain" size="small">
              {{ row.type === 'mini' ? '外链' : '作品' }}
            </el-tag>
          </template>
        </el-table-column>
        <el-table-column prop="title" label="标题" min-width="160" show-overflow-tooltip />
        <el-table-column label="投稿人" min-width="140">
          <template #default="{ row }">
            <div class="cell-user">
              <span class="u-nick">{{ row.nickname || row.username || '—' }}</span>
              <span v-if="row.nickname && row.username && row.nickname !== row.username" class="u-name">
                @{{ row.username }}
              </span>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="状态" width="96" align="center">
          <template #default="{ row }">
            <el-tag :type="statusType(row.status)" size="small">{{ statusLabel(row.status) }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column label="原因/备注" min-width="150">
          <template #default="{ row }">
            <el-tooltip
              :content="row.review_reason || ''"
              placement="top"
              :disabled="!row.review_reason"
            >
              <span class="content-summary">{{ row.review_reason ? summary(row.review_reason) : '—' }}</span>
            </el-tooltip>
          </template>
        </el-table-column>
        <!-- AI 图片预筛（P2-2）：仅作参考标记，不代表放行依据 -->
        <el-table-column label="图片预筛" width="112" align="center">
          <template #default="{ row }">
            <el-tooltip
              :content="itemPrescreen(row)?.summary || ''"
              placement="top"
              :disabled="!itemPrescreen(row)?.summary"
            >
              <el-tag
                v-if="itemPrescreen(row)"
                :type="prescreenType(itemPrescreen(row).verdict)"
                size="small"
                :effect="itemPrescreen(row).verdict === 'suspicious' ? 'dark' : 'light'"
              >
                {{ prescreenLabel(itemPrescreen(row).verdict) }}
              </el-tag>
              <span v-else class="cell-none">—</span>
            </el-tooltip>
          </template>
        </el-table-column>
        <el-table-column prop="created_at" label="提交时间" width="168" />
        <el-table-column label="操作" width="180" fixed="right">
          <template #default="{ row }">
            <el-button v-if="!auth.isObserver" link type="primary" size="small" @click="openReview(row)">审核</el-button>
            <el-button v-else link type="primary" size="small" @click="openReview(row)">查看</el-button>
            <el-button v-if="!auth.isObserver" link type="danger" size="small" @click="confirmDeleteRow(row)">删除</el-button>
          </template>
        </el-table-column>
      </el-table>

      <!-- 移动端卡片列表（窄屏替换表格） -->
      <div v-loading="loading" class="mob-cards" :class="{ 'is-loading': loading }">
        <template v-if="items.length">
          <article v-for="row in items" :key="row.id" class="mob-card">
            <div class="mob-head">
              <div class="mob-avatar">{{ row.type === 'mini' ? '🔗' : '🖼️' }}</div>
              <div class="mob-main">
                <p class="mob-name mob-name--single">{{ row.title }}</p>
                <div class="mob-tags">
                  <span class="mob-tag">{{ row.type === 'mini' ? '外链' : '作品' }}</span>
                  <el-tag :type="statusType(row.status)" size="small">{{ statusLabel(row.status) }}</el-tag>
                  <el-tag
                    v-if="itemPrescreen(row)"
                    :type="prescreenType(itemPrescreen(row).verdict)"
                    :effect="itemPrescreen(row).verdict === 'suspicious' ? 'dark' : 'light'"
                    size="small"
                  >
                    图筛：{{ prescreenLabel(itemPrescreen(row).verdict) }}
                  </el-tag>
                </div>
              </div>
              <!-- 移动端策展选择（W5 · P0-4）：仅待审行可选，与桌面勾选态同步；观察者也可选（只读体验） -->
              <button
                v-if="curationEligibleRow(row)"
                type="button"
                class="mob-pick"
                :class="{ 'is-on': isCurationPicked(row) }"
                :aria-pressed="isCurationPicked(row) ? 'true' : 'false'"
                @click="toggleCurationPick(row)"
              >{{ isCurationPicked(row) ? '已选' : '策展' }}</button>
            </div>
            <div class="mob-fields">
              <div class="mob-field">
                <label>投稿人</label>
                <span>{{ row.nickname || row.username || '—' }}</span>
              </div>
              <div class="mob-field">
                <label>提交时间</label>
                <span>{{ row.created_at }}</span>
              </div>
              <div v-if="row.review_reason" class="mob-field">
                <label>原因/备注</label>
                <span>{{ row.review_reason }}</span>
              </div>
            </div>
            <div v-if="!auth.isObserver" class="mob-actions mob-actions--2">
              <button type="button" class="mob-action mob-action--primary" @click="openReview(row)">审核</button>
              <button type="button" class="mob-action mob-action--danger" @click="confirmDeleteRow(row)">删除</button>
            </div>
            <div v-else class="mob-actions mob-actions--2">
              <button type="button" class="mob-action" @click="openReview(row)">查看</button>
            </div>
          </article>
        </template>
        <div v-else class="mob-empty">暂无投稿</div>
      </div>

      <div class="pagination-row">
        <el-pagination
          v-model:current-page="query.page"
          :page-size="perPage"
          :total="total"
          :pager-count="7"
          layout="prev, pager, next, jumper"
          background
          @current-change="loadData"
        />
        <span class="page-info">共 {{ totalPages }} 页</span>
      </div>
    </div>

    <!-- 审核详情 -->
    <el-dialog
      v-model="dialogVisible"
      title="投稿审核详情"
      width="760px"
      :close-on-click-modal="false"
      destroy-on-close
    >
      <div v-loading="detailLoading" class="detail-body">
        <template v-if="cur">
          <!-- 顶部：标题 + 状态 + 投稿人 -->
          <div class="d-head">
            <div class="d-title-row">
              <h3 class="d-title">{{ cur.title }}</h3>
              <el-tag :type="statusType(cur.status)" size="small">{{ statusLabel(cur.status) }}</el-tag>
            </div>
            <div class="d-meta">
              <el-avatar :size="28" :src="curAvatarSrc" class="d-avatar">
                {{ (cur.nickname || cur.username || '?').trim().charAt(0).toUpperCase() }}
              </el-avatar>
              <span class="d-user">{{ cur.nickname || cur.username || '未知用户' }}</span>
              <span v-if="cur.username" class="d-uname">@{{ cur.username }}</span>
              <span class="d-dot">·</span>
              <span class="d-time">提交 {{ cur.created_at || '—' }}</span>
            </div>
            <div v-if="cur.reviewed_at" class="d-meta d-meta--sub">
              <span class="d-time">处理 {{ cur.reviewed_at }}</span>
            </div>
          </div>

          <!-- 内容区（按类型渲染） -->
          <template v-if="cur.type === 'artwork'">
            <div v-if="payload.title || payload.category" class="d-row">
              <label class="d-label">标题</label>
              <div class="d-value">
                <span>{{ payload.title || '—' }}</span>
                <el-tag v-if="payload.category" effect="plain" size="small" class="d-cat">{{ payload.category }}</el-tag>
              </div>
            </div>
            <div v-if="payload.tags && payload.tags.length" class="d-row">
              <label class="d-label">标签</label>
              <div class="d-value d-tags">
                <el-tag v-for="t in payload.tags" :key="t" size="small" effect="plain" type="info">{{ t }}</el-tag>
              </div>
            </div>
            <div v-if="payload.description" class="d-row">
              <label class="d-label">简介</label>
              <div class="d-value">{{ payload.description }}</div>
            </div>
            <div v-if="payload.content" class="d-row">
              <label class="d-label">正文</label>
              <div class="d-value d-pre">{{ payload.content }}</div>
            </div>
            <div class="d-row">
              <label class="d-label">图片</label>
              <div class="d-value">
                <div v-if="payload.image_urls && payload.image_urls.length" class="img-grid">
                  <img
                    v-for="(u, i) in payload.image_urls"
                    :key="i"
                    :src="u"
                    :alt="`投稿图片 ${i + 1}`"
                    class="img-thumb"
                    loading="lazy"
                    decoding="async"
                    @click="openImage(u)"
                  />
                </div>
                <p v-else class="d-empty">该投稿未附带图片</p>
              </div>
            </div>
            <div v-if="payload.file_url" class="d-row">
              <label class="d-label">附件</label>
              <div class="d-value">
                <a :href="payload.file_url" target="_blank" rel="noopener noreferrer" class="d-link">
                  📦 {{ payload.file_url.split('/').pop() }}
                </a>
                <p class="d-empty">压缩包将通过审核后随作品提供下载</p>
              </div>
            </div>
          </template>

          <template v-else-if="cur.type === 'mini'">
            <div v-if="payload.name || payload.description" class="d-row">
              <label class="d-label">名称</label>
              <div class="d-value">{{ payload.name || '—' }}</div>
            </div>
            <div v-if="payload.description" class="d-row">
              <label class="d-label">简介</label>
              <div class="d-value">{{ payload.description }}</div>
            </div>
            <div v-if="payload.url" class="d-row">
              <label class="d-label">外链</label>
              <div class="d-value">
                <a :href="payload.url" target="_blank" rel="noopener noreferrer" class="d-link">{{ payload.url }}</a>
              </div>
            </div>
            <div v-if="payload.icon" class="d-row">
              <label class="d-label">图标</label>
              <div class="d-value">
                <img v-if="isImageIcon(payload.icon)" :src="payload.icon" :alt="payload.name || '图标'" class="icon-preview-img" decoding="async" />
                <span v-else class="icon-preview-emoji">{{ payload.icon }}</span>
              </div>
            </div>
          </template>

          <!-- AI 图片预筛（P2-2）：与 AI 判定并列展示，仅供审核参考，不代表放行依据 -->
          <section v-if="preScreen" class="ai-panel pre-panel">
            <h4 class="ai-title">AI 图片预筛</h4>
            <div class="ai-line">
              <el-tag :type="prescreenType(preScreen.verdict)" effect="dark" size="small">
                图片预筛：{{ prescreenLabel(preScreen.verdict) }}
              </el-tag>
              <span class="ai-reason">{{ preScreen.summary }}</span>
            </div>
            <ul v-if="preScreen.hits && preScreen.hits.length" class="pre-hits">
              <li v-for="(h, i) in preScreen.hits" :key="i">{{ h.detail }}</li>
            </ul>
            <p v-if="preScreen.notes && preScreen.notes.length" class="pre-notes">{{ preScreen.notes.join('；') }}</p>
            <p v-if="preScreenOcrHint" class="pre-notes">{{ preScreenOcrHint }}</p>
            <p v-if="preScreenWarn" class="pre-notes pre-warn">{{ preScreenWarn }}</p>
          </section>

          <!-- P0-8：投稿图片 → 简介/标签建议（真视觉输入；取不到图时退回 OCR+元数据；仅建议，人工采纳） -->
          <section v-if="cur.type === 'artwork'" class="ai-panel meta-panel">
            <h4 class="ai-title">
              AI 图片理解
              <span class="agent-badge">建议</span>
            </h4>
            <p class="meta-hint">
              AI 直接读取作品图片，结合投稿元数据（标题 / 类别 / 作者标签 / 简介）生成简介与标签；
              图片确实无法辨认时（严重模糊、纯色空白）会如实说明。结果仅为建议，需点「采纳到投稿」才写入。
            </p>
            <!-- 外发告知（2026-10-15）：管理员是「把图片发出去」的操作者，必须知道这一步意味着什么 -->
            <p class="meta-hint meta-hint--warn">
              点击生成时，作品图片会随请求<strong>上传至第三方 AI 服务商</strong>处理（每次最多 3 张、单张不超过 4MB）。
              如不接受此口径，请改用人工看图，不点即可，图片不会自动外发。
            </p>
            <div class="meta-actions">
              <el-button
                size="small"
                type="primary"
                plain
                :loading="metaRunning"
                :disabled="auth.isObserver"
                @click="runImageMeta"
              >生成简介 / 标签</el-button>
              <el-button v-if="metaRunning" size="small" @click="stopImageMeta">停止</el-button>
            </div>

            <div v-if="metaRaw || metaRunning" class="meta-suggestion">
              <AiGeneratedBadge v-if="metaDesc || metaTags.length" variant="block" note="建议" />
              <template v-if="metaDesc || metaTags.length">
                <p v-if="metaDesc" class="meta-desc">{{ metaDesc }}</p>
                <div v-if="metaTags.length" class="d-tags meta-tags">
                  <el-tag v-for="t in metaTags" :key="t" size="small" effect="plain" type="warning">#{{ t }}</el-tag>
                </div>
              </template>
              <p v-else class="meta-raw">{{ metaRaw || '生成中…' }}</p>
              <p v-if="!imageUrlsForMeta.length" class="meta-hint">
                未取得站内作品图片，本次结果仅依据元数据推断，画面相关内容请人工确认。
              </p>
              <div class="meta-actions">
                <el-button
                  size="small"
                  type="primary"
                  :disabled="metaRunning || (!metaDesc && !metaTags.length)"
                  @click="adoptImageMeta"
                >采纳到投稿</el-button>
                <el-button size="small" text :disabled="metaRunning" @click="resetMetaState">放弃</el-button>
              </div>
            </div>
          </section>

          <!-- AI 结论面板 -->
          <section class="ai-panel">
            <h4 class="ai-title">AI 判定结论</h4>
            <p v-if="!aiResult" class="ai-empty">未执行 AI</p>
            <p v-else-if="aiResult.error" class="ai-empty ai-error">AI 暂不可用</p>
            <template v-else>
              <div class="ai-line">
                <el-tag :type="aiVerdictType(aiResult.verdict)" effect="dark" size="small">
                  判定：{{ aiVerdictLabel(aiResult.verdict) }}
                </el-tag>
                <span v-if="aiResult.reason" class="ai-reason">{{ aiResult.reason }}</span>
              </div>
              <div v-if="aiResult.tags && aiResult.tags.length" class="d-tags ai-tags">
                <el-tag v-for="t in aiResult.tags" :key="t" size="small" effect="plain" type="warning">#{{ t }}</el-tag>
              </div>
            </template>
          </section>

          <!-- Agent 审核（W5 · P0-3）：思考/工具时间线 + 建议结论；全程只读，仅供采纳 -->
          <section v-if="agentRunning || agentSteps.length || agentResult" class="ai-panel agent-panel">
            <h4 class="ai-title">
              Agent 审核
              <span class="agent-badge">建议</span>
            </h4>

            <AiThinkingTrace :steps="agentSteps" :active="agentRunning" />

            <div v-if="agentRunning" class="agent-running">
              <span class="agent-running-text">Agent 正在阅读投稿并核对站内数据…</span>
              <el-button size="small" plain @click="stopModerationAgent">停止</el-button>
            </div>

            <template v-if="agentResult">
              <div class="ai-line agent-verdict">
                <el-tag :type="agentVerdictType(agentResult.verdict)" effect="dark" size="small">
                  {{ agentVerdictLabel(agentResult.verdict) }}
                </el-tag>
                <span v-if="agentConfidencePct !== null" class="ai-reason">置信度 {{ agentConfidencePct }}%</span>
              </div>
              <ul v-if="agentResult.reasons && agentResult.reasons.length" class="agent-reasons">
                <li v-for="(r, i) in agentResult.reasons" :key="i">{{ r }}</li>
              </ul>
              <p v-if="agentResult.notes" class="agent-notes">{{ agentResult.notes }}</p>
              <p v-if="agentStats" class="agent-stats">
                共 {{ agentStats.rounds }} 轮 · 调用工具 {{ agentStats.tool_calls }} 次<template v-if="agentStats.model"> · {{ agentStats.model }}</template>
              </p>
              <p class="agent-disclaimer">以上仅为 AI 建议，不会改变投稿状态；是否通过 / 驳回请以人工判定为准。</p>
            </template>
          </section>

          <!-- 底部操作区：按状态细分 -->
          <div v-if="!auth.isObserver" class="review-actions">
            <!-- 回收站草稿（作者已删/被驳回回收）：仅提供彻底删除 -->
            <div v-if="cur.status === 'draft'" class="ra-takedown-hint">
              该投稿在回收站（可能由作者删除或后台驳回产生）。作者可在个人中心恢复并重新编辑提交；管理员可将此记录彻底删除（会通知作者，删除后不可恢复）。
            </div>

            <!-- 已上架：下架回收 -->
            <div v-else-if="cur.status === 'approved'" class="ra-takedown-hint">
              该投稿已上架。如需下线请使用「下架回收」，投稿人会收到站内消息，可在个人中心草稿箱修改后重新提交。
            </div>

            <!-- 待处理/被驳回/人工：填写驳回原因 -->
            <div v-else class="ra-reject">
              <el-input
                v-model="rejectReason"
                type="textarea"
                :rows="2"
                maxlength="300"
                show-word-limit
                placeholder="填写驳回原因（将展示给投稿人）"
              />
              <el-button
                type="danger"
                :loading="acting === 'reject'"
                :disabled="acting !== '' && acting !== 'reject'"
                @click="doReject"
              >驳回</el-button>
            </div>

            <div class="ra-btns">
              <template v-if="cur.status === 'draft'">
                <el-button
                  type="danger"
                  :loading="acting === 'purge'"
                  :disabled="acting !== ''"
                  @click="confirmDeleteCur"
                >彻底删除（通知作者）</el-button>
              </template>
              <template v-else>
                <el-button
                  v-if="cur.status === 'approved'"
                  type="danger"
                  plain
                  :loading="acting === 'takedown'"
                  :disabled="acting !== '' && acting !== 'takedown'"
                  @click="doTakedown"
                >下架回收</el-button>
                <el-button
                  v-else
                  type="primary"
                  :loading="acting === 'approve'"
                  :disabled="acting !== '' && acting !== 'approve'"
                  @click="doApprove"
                >通过并上架</el-button>
                <el-button
                  v-if="cur.status !== 'approved'"
                  :loading="acting === 'manual'"
                  :disabled="acting !== '' && acting !== 'manual'"
                  @click="doManual"
                >转人工复核</el-button>
                <el-button
                  plain
                  :loading="acting === 'reai'"
                  :disabled="acting !== '' && acting !== 'reai'"
                  @click="doRerunAi"
                >重跑 AI</el-button>
              </template>
            </div>
          </div>

          <!-- AI 建议类操作（只读、仅产建议）：刻意放在 !auth.isObserver 之外 ——
               评审专用账号需要「后台只读 + 可体验 Agent」同时成立。对应端点
               api/admin/ai_agent.php 库内无写语句（只读）；写操作按钮仍在上方块内，
               对观察者隐藏，且后端 admin_gate 会对写接口 403。 -->
          <div class="ra-btns ra-btns--ai">
            <el-button
              type="primary"
              plain
              :loading="agentRunning"
              :disabled="acting !== '' || agentRunning"
              @click="runModerationAgent"
            >Agent 审核</el-button>
          </div>
        </template>
      </div>
      <template #footer>
        <span class="dialog-footer">
          <el-button @click="dialogVisible = false">关闭</el-button>
        </span>
      </template>
    </el-dialog>

    <!-- Agent 策展方案（W5 · P0-4）：思考/工具时间线 + 推荐位方案；全程只读，采纳需人工 -->
    <el-dialog
      v-model="curationDialogVisible"
      title="AI 策展方案"
      width="760px"
      :close-on-click-modal="false"
    >
      <div class="curation-panel">
        <AiThinkingTrace :steps="curationSteps" :active="curationRunning" />

        <div v-if="curationRunning" class="agent-running">
          <span class="agent-running-text">Agent 正在阅读选中投稿并编排推荐位…</span>
          <el-button size="small" plain @click="stopCurationAgent">停止</el-button>
        </div>

        <template v-if="curationResult">
          <h4 class="curation-theme">
            {{ curationResult.theme || '本期推荐' }}
            <span class="agent-badge">建议</span>
          </h4>
          <p v-if="curationResult.notes" class="agent-notes">{{ curationResult.notes }}</p>

          <ol v-if="curationPlan.length" class="curation-list">
            <li v-for="item in curationPlan" :key="item.submission_id" class="curation-item">
              <div class="curation-slot">{{ item.slot }}</div>
              <div class="curation-body">
                <div class="curation-top">
                  <span class="curation-title">{{ item.title }}</span>
                  <span v-if="typeof item.score === 'number'" class="curation-score">评分 {{ item.score }}</span>
                </div>
                <p v-if="item.copy" class="curation-copy">{{ item.copy }}</p>
                <div v-if="item.suggested_tags && item.suggested_tags.length" class="curation-tags">
                  <el-tag v-for="(t, i) in item.suggested_tags" :key="i" size="small" effect="plain">{{ t }}</el-tag>
                </div>
              </div>
            </li>
          </ol>
          <p v-else class="agent-notes">未生成可展示的推荐位，请检查模型输出或重新发起。</p>

          <p v-if="curationStats" class="agent-stats">
            共 {{ curationStats.rounds }} 轮 · 调用工具 {{ curationStats.tool_calls }} 次<template v-if="curationStats.model"> · {{ curationStats.model }}</template>
          </p>
          <p class="agent-disclaimer">以上仅为 AI 建议方案，不会改变任何投稿状态；采纳需管理员在列表中人工通过上架。</p>
        </template>
      </div>
      <template #footer>
        <span class="dialog-footer">
          <el-button @click="closeCuration">关闭</el-button>
        </span>
      </template>
    </el-dialog>
  </div>
</template>

<script setup>
import { reactive, ref, computed, nextTick, onBeforeUnmount, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { storeToRefs } from 'pinia'
import { useAdminApi } from '@/api/admin.js'
import { useAuthStore } from '@/stores/auth'
import { useAiSessionStore } from '@/stores/aiSession'
import { streamAiRequest } from '@/composables/useAi.js'
import AiThinkingTrace from '@/components/AiThinkingTrace.vue'
import AiGeneratedBadge from '@/components/AiGeneratedBadge.vue'

const adminApi = useAdminApi()
const auth = useAuthStore()

const STATUS_CARDS = [
  { status: 'manual', label: '待人工', countKey: 'manual' },
  { status: 'pending', label: '审核中', countKey: 'pending' },
  { status: 'approved', label: '已通过', countKey: 'approved' },
  { status: 'rejected', label: '已驳回', countKey: 'rejected' },
  { status: 'draft', label: '回收站', countKey: 'draft' }
]

const STATUS_META = {
  approved: { label: '已通过', type: 'success' },
  rejected: { label: '已驳回', type: 'danger' },
  manual: { label: '待人工', type: 'warning' },
  pending: { label: '待处理', type: 'info' },
  draft: { label: '回收站/已删除', type: 'info' }
}

const AI_META = {
  approve: { label: '通过', type: 'success' },
  reject: { label: '驳回', type: 'danger' },
  manual: { label: '待人工', type: 'warning' }
}

// Agent 审核结论（P0-3）三档：verdict 字面词是 approved/rejected/manual，
// 与既有 aiResult.verdict 的 approve/reject 不同，故单独一份映射以免误用。
const AGENT_META = {
  approved: { label: '建议通过', type: 'success' },
  rejected: { label: '建议驳回', type: 'danger' },
  manual: { label: '建议人工复核', type: 'warning' }
}

// 策展（P0-4）可纳入的作品状态：与后端 ai_agent_run_curation 的
// `status IN ('pending','manual','draft')` 保持一致——已通过/已驳回的投稿不应再被策展。
const CURATION_ELIGIBLE = ['pending', 'manual', 'draft']
// 单次策展上限，与后端 ai_agent.php 的 array_slice(...,0,12) 对齐，避免前端选了后端却截断。
const CURATION_MAX = 12

// 图片预筛（P2-2）三档：可疑 / 正常 / 未检查。
// 「未检查」必须与「正常」分开显示——把「没看过图」显示成「正常」会让审核员放松警惕。
const PRESCREEN_META = {
  suspicious: { label: '可疑', type: 'danger' },
  normal: { label: '正常', type: 'success' },
  unknown: { label: '未检查', type: 'info' }
}

const loading = ref(false)
const detailLoading = ref(false)
const acting = ref('') // 当前进行的写操作：approve/reject/manual/reai
const items = ref([])
const total = ref(0)
const perPage = ref(15)
const counts = reactive({ waiting: 0, pending: 0, manual: 0, approved: 0, rejected: 0 })

const query = reactive({
  page: 1,
  type: '',
  status: 'manual',
  q: ''
})

const dialogVisible = ref(false)
const cur = ref(null)
const curId = ref(null)
const rejectReason = ref('')

// ---- Agent 审核（W5 · P0-3）：思考/工具时间线 + 建议结论；全程只读，绝不写库 ----
const agentRunning = ref(false)
// 供 AiThinkingTrace：{id,kind:'thinking',phase,text} | {id,kind:'tool',name,label,ok,ms}
const agentSteps = ref([])
const agentResult = ref(null) // done.result：{verdict,confidence,reasons[],notes}
const agentStats = ref(null) // done 元信息：{rounds,tool_calls,model}
const activeAgentStream = ref(null)
let agentStepSeq = 0

// ---- Agent 策展（W5 · P0-4）：把选中的「待审」投稿交给 Agent 编排推荐位 ----
// 与审核 Agent 同构：库内只读站内数据、产出建议方案，绝不写库；「采纳」仍由管理员在列表中人工完成。
const selectedIds = ref([]) // 已勾选待策展的投稿 id（仅 CURATION_ELIGIBLE 行）
const curationRunning = ref(false)
const curationSteps = ref([]) // 同 AiThinkingTrace 的 steps 结构
const curationResult = ref(null) // done.result：{theme, plan[], notes}
const curationStats = ref(null) // done 元信息：{rounds,tool_calls,model}
const activeCurationStream = ref(null)
const curationDialogVisible = ref(false)
const reviewTableRef = ref(null) // 桌面表格实例：超上限时用于受控回写勾选
let curationStepSeq = 0

const totalPages = computed(() => Math.ceil(total.value / perPage.value))
const aiResult = computed(() => {
  const r = cur.value?.ai_result
  return r && typeof r === 'object' ? r : null
})
const payload = computed(() => {
  const p = cur.value?.payload
  return p && typeof p === 'object' ? p : {}
})

// 图片预筛（P2-2）：仅作参考标记，绝不作为放行依据
const preScreen = computed(() => normalizePrescreen(aiResult.value?.image_prescreen))
// OCR 尚未回填时的提示（web 请求内不能同步跑 OCR，由 CLI worker 异步补写）
const preScreenOcrHint = computed(() => {
  const ocr = preScreen.value?.ocr
  if (!ocr || typeof ocr !== 'object') return ''
  if (ocr.status === 'pending') return 'OCR 文字识别尚未回填，稍后可重新打开查看。'
  if (ocr.status === 'failed') return 'OCR 文字识别执行失败，请人工看图确认。'
  // 跑过且 0 字：不是故障——图里可能确实没有机器可读的文字（照片 / 图形 / 纯画面）。
  // 留空会让审核员误以为「没跑」或「识别失败」，故显式说明（2026-10-15）。
  if (ocr.status === 'done' && Number(ocr.chars || 0) === 0 && !String(ocr.summary || '').trim()) {
    return '图中未识别到可读文字（可能是照片或图形），请以人工看图为准。'
  }
  return ''
})
// 「未检查」和「正常」都不能让审核员放松警惕
const preScreenWarn = computed(() => {
  const v = preScreen.value?.verdict
  if (!v) return ''
  if (v === 'unknown') return 'AI 未能读到图片内容，等同于未检查，请必须人工看图。'
  if (v === 'normal') return '预筛通过不代表安全，仍需人工看图确认。'
  return ''
})

/* ---- P0-8：投稿图片 → 简介/标签建议（有图直读画面，无图退回 OCR+元数据；仅建议，人工采纳）----
 * P1-15：流式状态机与错误边界改用 aiSession store，本组件不再自带 running/error 散点状态。
 */
const aiSession = useAiSessionStore()
// storeToRefs 才能拿到「持续响应」的引用；直接赋 aiSession.busy 只会快照成布尔值
const { busy: metaRunning } = storeToRefs(aiSession)
const metaRaw = ref('')      // 模型原始两行输出（流式累积）
const metaDesc = ref('')     // 解析出的简介
const metaTags = ref([])     // 解析出的标签

// 图片识别文字：OCR worker 回填的摘要（≤120 字），无则为空
const ocrText = computed(() => {
  const ocr = preScreen.value?.ocr
  if (!ocr || typeof ocr !== 'object') return ''
  return String(ocr.summary || '').trim()
})

// P0-8：交给后端的作品图片地址（最多 3 张）。
// 只挑站内 /uploads/ 相对路径 —— 后端同样只认这一类，且会读本地文件而不是抓远端，避免 SSRF。
const imageUrlsForMeta = computed(() => {
  const urls = payload.value?.image_urls
  if (!Array.isArray(urls)) return []
  return urls
    .filter((u) => typeof u === 'string' && u.startsWith('/uploads/'))
    .slice(0, 3)
})

// 组装「线索」文本交给后端 —— 只用站内已有信息，不额外抓取
function buildImageEvidence() {
  const p = payload.value || {}
  const lines = []
  if (p.title) lines.push('标题：' + p.title)
  if (p.category) lines.push('类别：' + p.category)
  if (Array.isArray(p.tags) && p.tags.length) lines.push('作者标签：' + p.tags.join('、'))
  if (p.description) lines.push('作者简介：' + p.description)
  const n = Array.isArray(p.image_urls) ? p.image_urls.length : 0
  lines.push('图片数量：' + n)
  lines.push('图片识别文字：' + (ocrText.value || '（未识别到文字，或 OCR 尚未回填）'))
  return lines.join('\n')
}

function resetMetaState() {
  metaRaw.value = ''
  metaDesc.value = ''
  metaTags.value = []
}

/** 解析模型输出：容忍「描述：/简介：」与「标签：」两类前缀 */
function parseMetaOutput(text) {
  const t = String(text || '')
  const descM = t.match(/(?:描述|简介)[：:]\s*([^\n]+)/)
  const tagM = t.match(/标签[：:]\s*([^\n]+)/)
  metaDesc.value = descM ? descM[1].trim().slice(0, 120) : ''
  const rawTags = tagM ? tagM[1] : ''
  metaTags.value = rawTags
    .split(/[、,，;；\s]+/)
    .map((s) => s.replace(/^#/, '').trim())
    .filter(Boolean)
    .slice(0, 8)
}

async function runImageMeta() {
  if (!curId.value || metaRunning.value) return
  resetMetaState()

  const res = await aiSession.runStream({
    path: '/admin/ai_writer.php',
    // P0-8：把作品图片一并交给后端（后端只接受站内 /uploads/ 地址并读本地文件，不做远端抓取）
    body: {
      action: 'image_meta',
      text: buildImageEvidence(),
      context: '投稿图片理解',
      image_urls: imageUrlsForMeta.value
    },
    scene: 'image_meta',
    // 边生成边显示：先铺增量，不必盯转圈
    onDelta: (d) => {
      if (typeof d.text === 'string') metaRaw.value += d.text
    }
  })

  if (res.busy) {
    ElMessage.info(res.message || '上一个 AI 请求还在进行中')
    return
  }
  if (res.cancelled) return // 用户停止 / 超时：静默收尾

  const out = (res.done && typeof res.done.text === 'string' ? res.done.text : '') || res.text || ''
  if (res.ok && out.trim()) {
    metaRaw.value = out
    parseMetaOutput(out)
    return
  }
  // 失败时清掉半截增量，避免把不完整结果留给人工「采纳」
  metaRaw.value = ''
  ElMessage.error(aiSession.describeError(res))
}

function stopImageMeta() {
  aiSession.cancel()
}

// 采纳：把建议写入投稿 payload（后端记 admin_log；AI 自身不写库）
async function adoptImageMeta() {
  if (!metaDesc.value && !metaTags.value.length) return
  try {
    const res = await adminApi.applySubmissionMeta(curId.value, {
      description: metaDesc.value,
      tags: metaTags.value
    })
    if (res && res.ok) {
      ElMessage.success('已采纳到投稿')
      resetMetaState()
      await loadDetail(curId.value) // 回读确认，避免只信本地状态
    } else {
      ElMessage.error(res?.msg || res?.message || '采纳失败')
    }
  } catch (e) {
    ElMessage.error('采纳失败')
  }
}

// 头像路径归一（兼容裸文件名 / uploads/avatars/... 相对路径三种存储）
const curAvatarSrc = computed(() => {
  const av = cur.value?.avatar
  if (!av) return ''
  if (av.startsWith('/') || av.startsWith('http')) return av
  return av.includes('/') ? '/' + av : '/uploads/avatars/' + av
})

function summary(s) {
  if (!s) return ''
  return s.length > 30 ? s.slice(0, 30) + '...' : s
}

function statusLabel(s) {
  return STATUS_META[s]?.label ?? s ?? '—'
}
function statusType(s) {
  return STATUS_META[s]?.type ?? 'info'
}
function aiVerdictLabel(v) {
  return AI_META[v]?.label ?? v ?? '未知'
}
function aiVerdictType(v) {
  return AI_META[v]?.type ?? 'info'
}
function agentVerdictLabel(v) {
  return AGENT_META[v]?.label ?? v ?? '未知'
}
function agentVerdictType(v) {
  return AGENT_META[v]?.type ?? 'info'
}

const agentConfidencePct = computed(() => {
  const c = agentResult.value?.confidence
  if (typeof c !== 'number' || !isFinite(c)) return null
  return Math.round(Math.max(0, Math.min(1, c)) * 100)
})

/* ============ 图片预筛（P2-2）辅助 ============ */
function prescreenLabel(v) {
  return PRESCREEN_META[v]?.label ?? v ?? '未知'
}
function prescreenType(v) {
  return PRESCREEN_META[v]?.type ?? 'info'
}
// 兼容 ai_result 为对象（列表已 json_decode）或字符串（兜底解析）两种形态
function normalizePrescreen(raw) {
  let r = raw
  if (typeof r === 'string') {
    try {
      r = JSON.parse(r)
    } catch (e) {
      return null
    }
  }
  return r && typeof r === 'object' ? r : null
}
// 列表 / 移动端卡片取预筛结果
function itemPrescreen(row) {
  return normalizePrescreen(row?.ai_result?.image_prescreen)
}

// 图标 / 图片是否为本地 /uploads 或 http 外链
function isImageIcon(v) {
  if (!v || typeof v !== 'string') return false
  return /^https?:\/\//i.test(v) || v.startsWith('/uploads/')
}

function openImage(url) {
  window.open(url, '_blank', 'noopener,noreferrer')
}

/* ============ 列表 ============ */
async function loadData() {
  loading.value = true
  try {
    const res = await adminApi.getSubmissions({
      type: query.type,
      status: query.status,
      q: query.q,
      page: query.page,
      per_page: perPage.value
    })
    if (res.ok) {
      items.value = res.items || []
      total.value = res.total || 0
      Object.assign(counts, res.counts || {})
    } else {
      ElMessage.error(res.msg || '获取投稿列表失败')
    }
  } catch (err) {
    ElMessage.error(err?.message || '获取投稿列表失败')
  } finally {
    loading.value = false
  }
}

function handleSearch() {
  query.page = 1
  loadData()
}

function handleReset() {
  query.q = ''
  query.type = ''
  query.status = ''
  query.page = 1
  loadData()
}

function setStatusFilter(status) {
  if (query.status === status && query.page === 1) {
    loadData()
    return
  }
  query.status = status
  query.page = 1
  loadData()
}

/* ============ 详情 ============ */
async function loadDetail(id) {
  detailLoading.value = true
  try {
    const res = await adminApi.getSubmission(id)
    if (res.ok) {
      cur.value = res.item
    } else {
      ElMessage.error(res.msg || '获取投稿详情失败')
    }
  } catch (err) {
    ElMessage.error(err?.message || '获取投稿详情失败')
  } finally {
    detailLoading.value = false
  }
}

function openReview(row) {
  // 换一件投稿前先掐断上一条 Agent 流并清空结论，避免事件/结论串台
  activeAgentStream.value?.cancel()
  resetAgentState()
  // P0-8：同理，掐断在途的「AI 图片理解」流并清空建议
  aiSession.cancel()
  resetMetaState()
  curId.value = row.id
  cur.value = null
  rejectReason.value = ''
  dialogVisible.value = true
  loadDetail(row.id)
}

async function refreshAfterAction() {
  const tasks = [loadData()]
  if (curId.value) tasks.push(loadDetail(curId.value))
  await Promise.all(tasks)
}

/* ============ 审核操作 ============ */
async function doApprove() {
  try {
    await ElMessageBox.confirm(
      '通过后作品将出现在画廊 / 卡片出现在小小众页面，确认？',
      '通过并上架',
      { confirmButtonText: '确认上架', cancelButtonText: '再想想', type: 'warning' }
    )
  } catch {
    return
  }
  acting.value = 'approve'
  try {
    const res = await adminApi.reviewSubmission(curId.value, 'approved')
    if (res.ok) {
      ElMessage.success(res.msg || '已通过并上架')
      await refreshAfterAction()
    } else {
      ElMessage.error(res.msg || '操作失败')
    }
  } catch (err) {
    ElMessage.error(err?.message || '操作失败')
  } finally {
    acting.value = ''
  }
}

async function doReject() {
  const reason = rejectReason.value.trim()
  if (!reason) {
    ElMessage.warning('请填写驳回原因，将展示给投稿人')
    return
  }
  acting.value = 'reject'
  try {
    const res = await adminApi.reviewSubmission(curId.value, 'rejected', reason)
    if (res.ok) {
      ElMessage.success(res.msg || '已驳回')
      rejectReason.value = ''
      await refreshAfterAction()
    } else {
      ElMessage.error(res.msg || '驳回失败')
    }
  } catch (err) {
    ElMessage.error(err?.message || '驳回失败')
  } finally {
    acting.value = ''
  }
}

/* 已上架内容 → 下架并回收（投稿人可改后重投） */
async function doTakedown() {
  try {
    await ElMessageBox.confirm(
      '将下架该投稿对应的线上作品/小页面并移入回收站草稿，投稿人可修改后重新提交。确认下架？',
      '下架回收确认',
      { confirmButtonText: '确认下架', cancelButtonText: '取消', type: 'warning' }
    )
  } catch {
    return
  }
  acting.value = 'takedown'
  try {
    const res = await adminApi.reviewSubmission(curId.value, 'takedown', '')
    if (res.ok) {
      ElMessage.success(res.msg || '已下架并回收')
      await refreshAfterAction()
    } else {
      ElMessage.error(res.msg || '操作失败')
    }
  } catch (err) {
    ElMessage.error(err?.message || '操作失败')
  } finally {
    acting.value = ''
  }
}

async function doManual() {
  acting.value = 'manual'
  try {
    const res = await adminApi.reviewSubmission(curId.value, 'manual', '由管理员标记')
    if (res.ok) {
      ElMessage.success(res.msg || '已转人工')
      rejectReason.value = ''
      await refreshAfterAction()
    } else {
      ElMessage.error(res.msg || '操作失败')
    }
  } catch (err) {
    ElMessage.error(err?.message || '操作失败')
  } finally {
    acting.value = ''
  }
}

async function doRerunAi() {
  acting.value = 'reai'
  try {
    const res = await adminApi.rerunAiSubmission(curId.value)
    if (res.ok) {
      ElMessage.success(res.msg || 'AI 复核完成')
      await refreshAfterAction()
    } else {
      ElMessage.error(res.msg || '重跑 AI 失败')
    }
  } catch (err) {
    ElMessage.error(err?.message || '重跑 AI 失败')
  } finally {
    acting.value = ''
  }
}

/* ============ Agent 审核（W5 · P0-3）============ */
// 重置时间线 / 结论 / 元信息。步序号一起归零，保证 v-for :key 不跨次复用。
function resetAgentState() {
  agentSteps.value = []
  agentResult.value = null
  agentStats.value = null
  agentStepSeq = 0
}

// Agent 审核只产出「建议」，绝不调用任何写接口——是否通过/驳回仍由管理员点按钮决定。
async function runModerationAgent() {
  if (!curId.value || agentRunning.value) return
  // 先掐断可能残留的旧流，再清场，避免上一件的 thinking 追加到这一件
  activeAgentStream.value?.cancel()
  resetAgentState()
  agentRunning.value = true

  const stream = streamAiRequest(adminApi.aiAgentPath, adminApi.buildModerationBody(curId.value), {
    onThinking: (d) => {
      if (!d || !d.text) return
      agentSteps.value.push({ id: ++agentStepSeq, kind: 'thinking', phase: d.phase, text: d.text })
    },
    onToolCall: (d) => {
      if (!d) return
      agentSteps.value.push({
        id: ++agentStepSeq,
        kind: 'tool',
        name: d.name,
        label: d.label,
        ok: d.ok,
        ms: d.ms
      })
    },
    onDone: (d) => {
      if (d && d.result && typeof d.result === 'object') agentResult.value = d.result
      if (d) agentStats.value = { rounds: d.rounds, tool_calls: d.tool_calls, model: d.model }
    }
  })
  activeAgentStream.value = stream

  try {
    const res = await stream
    if (res.cancelled) return // 用户停止 / 超时：静默收尾
    if (res.needLogin) {
      ElMessage.warning('登录状态已失效，请重新登录后再试')
      return
    }
    // 只有在既没拿到流、也没落任何结论时才是真失败（否则是模型解析兜底为「转人工」）
    if (!res.ok && !agentResult.value) {
      ElMessage.error(res.message || 'Agent 审核失败，请稍后再试')
    }
  } catch (err) {
    ElMessage.error(err?.message || 'Agent 审核失败')
  } finally {
    agentRunning.value = false
    activeAgentStream.value = null
  }
}

// 供「停止」按钮：中止读流；runModerationAgent 侧会以 cancelled 静默收尾
function stopModerationAgent() {
  activeAgentStream.value?.cancel()
}

/* ============ Agent 策展（W5 · P0-4）============ */
// 仅「待审」状态可被策展：与后端 ai_agent_run_curation 的状态白名单（pending|manual|draft）一致。
function curationEligibleRow(row) {
  return !!row && CURATION_ELIGIBLE.includes(row.status)
}

// 桌面表格勾选回调：只采纳可策展行；超上限时受控回写取消勾选，避免前端选了后端却被截断。
function onSelectionChange(rows) {
  const eligible = (rows || []).filter(curationEligibleRow)
  if (eligible.length > CURATION_MAX) {
    const keep = eligible.slice(0, CURATION_MAX)
    const dropped = eligible.slice(CURATION_MAX)
    ElMessage.warning(`单次最多策展 ${CURATION_MAX} 件，已自动取消多选的 ${dropped.length} 件`)
    nextTick(() => {
      const table = reviewTableRef.value
      if (!table) return
      dropped.forEach((r) => table.toggleRowSelection(r, false))
    })
    selectedIds.value = keep.map((r) => r.id)
    return
  }
  selectedIds.value = eligible.map((r) => r.id)
}

// 移动端卡片：逐条切换选中（窄屏没有表格 selection 列），并与桌面表格勾选态互相同步。
function toggleCurationPick(row) {
  if (!curationEligibleRow(row)) return
  const idx = selectedIds.value.indexOf(row.id)
  if (idx >= 0) {
    selectedIds.value.splice(idx, 1)
    reviewTableRef.value?.toggleRowSelection?.(row, false)
    return
  }
  if (selectedIds.value.length >= CURATION_MAX) {
    ElMessage.warning(`单次最多策展 ${CURATION_MAX} 件`)
    return
  }
  selectedIds.value.push(row.id)
  reviewTableRef.value?.toggleRowSelection?.(row, true)
}

function isCurationPicked(row) {
  return !!row && selectedIds.value.includes(row.id)
}

// 重置策展时间线 / 方案 / 元信息；步序号归零，保证 v-for :key 不跨次复用。
function resetCurationState() {
  curationSteps.value = []
  curationResult.value = null
  curationStats.value = null
  curationStepSeq = 0
}

// 方案按 slot 升序（后端已排序，这里再兜底一次，避免乱序展示）
const curationPlan = computed(() => {
  const plan = curationResult.value?.plan
  if (!Array.isArray(plan)) return []
  return [...plan].sort((a, b) => (a?.slot ?? 0) - (b?.slot ?? 0))
})

// Agent 策展只产出「建议方案」，绝不写库；是否采纳仍由管理员在列表中逐条人工处理。
async function runCurationAgent() {
  if (curationRunning.value) return
  if (!selectedIds.value.length) {
    ElMessage.warning('请先在列表勾选待策展的投稿')
    return
  }
  // 先掐断可能残留的旧流，再清场，避免上一轮 thinking 追加到这一轮
  activeCurationStream.value?.cancel()
  resetCurationState()
  curationDialogVisible.value = true
  curationRunning.value = true

  const stream = streamAiRequest(adminApi.aiAgentPath, adminApi.buildCurationBody(selectedIds.value), {
    onThinking: (d) => {
      if (!d || !d.text) return
      curationSteps.value.push({ id: ++curationStepSeq, kind: 'thinking', phase: d.phase, text: d.text })
    },
    onToolCall: (d) => {
      if (!d) return
      curationSteps.value.push({
        id: ++curationStepSeq,
        kind: 'tool',
        name: d.name,
        label: d.label,
        ok: d.ok,
        ms: d.ms
      })
    },
    onDone: (d) => {
      if (d && d.result && typeof d.result === 'object') curationResult.value = d.result
      if (d) curationStats.value = { rounds: d.rounds, tool_calls: d.tool_calls, model: d.model }
    }
  })
  activeCurationStream.value = stream

  try {
    const res = await stream
    if (res.cancelled) return // 用户停止 / 超时：静默收尾
    if (res.needLogin) {
      ElMessage.warning('登录状态已失效，请重新登录后再试')
      return
    }
    // 只有在既没拿到流、也没落任何方案时才是真失败（否则是模型解析兜底为「解析失败」方案）
    if (!res.ok && !curationResult.value) {
      ElMessage.error(res.message || 'Agent 策展失败，请稍后再试')
    }
  } catch (err) {
    ElMessage.error(err?.message || 'Agent 策展失败')
  } finally {
    curationRunning.value = false
    activeCurationStream.value = null
  }
}

// 供「停止」按钮：中止读流；runCurationAgent 侧以 cancelled 静默收尾
function stopCurationAgent() {
  activeCurationStream.value?.cancel()
}

// 关闭方案弹窗：若仍在流式则掐断，避免后台继续读流；保留勾选以便再次发起
function closeCuration() {
  if (curationRunning.value) activeCurationStream.value?.cancel()
  curationDialogVisible.value = false
}

/* ============ 删除 ============ */
function deleteHint(status) {
  if (status === 'approved') {
    return '该投稿已上架。删除将下架线上作品/小页面并移入回收站草稿，作者会收到站内消息。'
  }
  if (status === 'draft') {
    return '该记录位于回收站。彻底删除将清除投稿与图片/附件文件，并通知作者，操作不可恢复。'
  }
  return '删除将清理该投稿及其待审图片，并通知作者，操作不可恢复。'
}

function confirmDeleteRow(row) {
  ElMessageBox.confirm(deleteHint(row.status), '删除确认', {
    confirmButtonText: '确认删除',
    cancelButtonText: '取消',
    type: 'warning'
  })
    .then(async () => {
      const res = await adminApi.deleteSubmission(row.id)
      if (res.ok) {
        ElMessage.success(res.msg || '删除成功')
        loadData()
      } else {
        ElMessage.error(res.msg || '删除失败')
      }
    })
    .catch(() => {})
}

function confirmDeleteCur() {
  const hint =
    cur.value?.status === 'draft'
      ? '彻底删除该回收站记录？图片与附件文件将被清除，作者会收到站内消息，且不可恢复。'
      : '删除该投稿？作品将被下架回收或记录被清除，作者会收到站内消息。'
  ElMessageBox.confirm(hint, '删除确认', {
    confirmButtonText: '确认删除',
    cancelButtonText: '取消',
    type: 'warning'
  })
    .then(async () => {
      const res = await adminApi.deleteSubmission(curId.value)
      if (res.ok) {
        ElMessage.success(res.msg || '删除成功')
        dialogVisible.value = false
        cur.value = null
        loadData()
      } else {
        ElMessage.error(res.msg || '删除失败')
      }
    })
    .catch(() => {})
}

onMounted(() => {
  loadData()
})

// 组件卸载时中止在途 Agent 流（审核 / 策展），避免读端悬着不释放
onBeforeUnmount(() => {
  activeAgentStream.value?.cancel()
  activeCurationStream.value?.cancel()
})
</script>

<style scoped>
.admin-review {
  padding: 24px;
  color: var(--text);
}

.page-title-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 12px;
}

.page-title {
  font-size: 24px;
  font-weight: 600;
  color: var(--text);
  margin: 0;
}

.page-hint {
  margin: 0 0 16px;
  font-size: 13px;
  color: var(--text-dim);
}

.card {
  background-color: var(--surface);
  border: 1px solid var(--border);
  border-radius: 8px;
  padding: 20px;
}

/* 状态统计条 */
.stat-bar {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 12px;
  margin-bottom: 16px;
  padding: 16px 20px;
}

.stat-chip {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
  padding: 12px 8px;
  border: 1px solid var(--border);
  border-radius: 10px;
  background: var(--bg);
  color: var(--text);
  cursor: pointer;
  font-family: inherit;
  transition: border-color 0.2s, box-shadow 0.2s, background-color 0.2s;
}

.stat-chip:hover {
  border-color: var(--accent);
}

.stat-chip.active {
  border-color: var(--accent);
  background: color-mix(in srgb, var(--accent) 12%, transparent);
  box-shadow: 0 0 0 1px var(--accent) inset;
}

.stat-num {
  font-size: 24px;
  font-weight: 700;
  line-height: 1.2;
  color: var(--text);
}

.stat-chip.active .stat-num {
  color: var(--accent);
}

.stat-label {
  font-size: 12.5px;
  color: var(--text-dim);
}

/* 工具栏 */
.toolbar {
  display: flex;
  gap: 12px;
  margin-bottom: 16px;
  align-items: center;
  flex-wrap: wrap;
}

.search-input {
  width: 320px;
}

.type-select {
  width: 150px;
}

.status-select {
  width: 140px;
}

.content-summary {
  color: var(--text-dim);
  cursor: default;
}

.cell-user .u-nick {
  font-weight: 500;
}

.cell-user .u-name {
  display: block;
  font-size: 12px;
  color: var(--text-dim);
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

/* ===== 审核详情弹窗 ===== */
.detail-body {
  min-height: 120px;
}

.d-head {
  padding-bottom: 14px;
  margin-bottom: 14px;
  border-bottom: 1px solid var(--border);
}

.d-title-row {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
  margin-bottom: 10px;
}

.d-title {
  margin: 0;
  font-size: 18px;
  font-weight: 600;
  color: var(--text);
  word-break: break-word;
}

.d-meta {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
  font-size: 13px;
  color: var(--text-dim);
}

.d-meta--sub {
  margin-top: 4px;
}

.d-avatar {
  flex: none;
  background: var(--bg);
  color: var(--accent);
  font-weight: 600;
}

.d-user {
  color: var(--text);
  font-weight: 500;
}

.d-uname {
  font-size: 12px;
}

.d-dot {
  color: var(--border);
}

.d-row {
  display: flex;
  gap: 12px;
  margin-bottom: 12px;
}

.d-label {
  flex: none;
  width: 52px;
  padding-top: 2px;
  font-size: 13px;
  color: var(--text-dim);
}

.d-value {
  flex: 1;
  min-width: 0;
  font-size: 14px;
  line-height: 1.7;
  color: var(--text);
  word-break: break-word;
}

.d-pre {
  white-space: pre-line;
  max-height: 260px;
  overflow-y: auto;
  padding: 10px 12px;
  background: var(--bg);
  border: 1px solid var(--border);
  border-radius: 8px;
  font-size: 13.5px;
}

.d-cat {
  margin-left: 8px;
  vertical-align: middle;
}

.d-tags {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.d-empty {
  margin: 0;
  font-size: 13px;
  color: var(--text-dim);
}

.img-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(96px, 1fr));
  gap: 8px;
}

.img-thumb {
  width: 100%;
  aspect-ratio: 1 / 1;
  object-fit: cover;
  border-radius: 8px;
  border: 1px solid var(--border);
  cursor: zoom-in;
  background: var(--bg);
  transition: border-color 0.2s, box-shadow 0.2s;
}

.img-thumb:hover {
  border-color: var(--accent);
  box-shadow: 0 0 0 2px color-mix(in srgb, var(--accent) 30%, transparent);
}

.d-link {
  color: var(--accent);
  text-decoration: none;
  word-break: break-all;
}

.d-link:hover {
  text-decoration: underline;
}

.icon-preview-img {
  width: 56px;
  height: 56px;
  object-fit: cover;
  border-radius: 10px;
  border: 1px solid var(--border);
  background: var(--bg);
  display: block;
}

.icon-preview-emoji {
  font-size: 42px;
  line-height: 1;
}

/* AI 面板 */
.ai-panel {
  margin: 18px 0;
  padding: 12px 14px;
  background: var(--bg);
  border: 1px solid var(--border);
  border-radius: 10px;
}

.ai-title {
  margin: 0 0 8px;
  font-size: 13px;
  font-weight: 600;
  color: var(--text-dim);
}

.ai-line {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}

.ai-reason {
  font-size: 13.5px;
  color: var(--text);
}

.ai-tags {
  margin-top: 8px;
}

.ai-empty {
  margin: 0;
  font-size: 13px;
  color: var(--text-dim);
}

.ai-error {
  color: var(--text-dim);
}

/* 图片预筛（P2-2）：仅作参考标记，视觉上弱于 AI 判定结论 */
.cell-none {
  color: var(--text-dim);
  font-size: 13px;
}

.pre-panel {
  border-style: dashed;
}

.pre-hits {
  margin: 8px 0 0;
  padding-left: 18px;
  font-size: 13px;
  color: var(--text);
  line-height: 1.7;
}

.pre-notes {
  margin: 8px 0 0;
  font-size: 12.5px;
  color: var(--text-dim);
  line-height: 1.7;
}

.pre-warn {
  color: var(--el-color-warning, #e6a23c);
}

/* Agent 审核（W5 · P0-3）：视觉上略强于普通 AI 结论，但仍显式声明「仅供建议」 */
.agent-panel {
  border-color: color-mix(in srgb, var(--accent) 40%, var(--border));
}

.agent-badge {
  margin-left: 6px;
  padding: 1px 6px;
  border-radius: 999px;
  font-size: 11px;
  font-weight: 500;
  color: var(--accent);
  background: color-mix(in srgb, var(--accent) 14%, transparent);
  border: 1px solid color-mix(in srgb, var(--accent) 30%, transparent);
}

/* P0-8：AI 图片理解面板 */
.meta-hint {
  margin: 0 0 8px;
  font-size: 12.5px;
  line-height: 1.7;
  color: var(--text-dim);
}

/* 外发告知：与普通说明文案区分开，避免管理员把它当可跳过的小字 */
.meta-hint--warn {
  padding: 6px 10px;
  border-left: 3px solid var(--accent);
  border-radius: 4px;
  background: color-mix(in srgb, var(--accent) 8%, transparent);
}

.meta-hint--warn strong {
  color: var(--text);
}

.meta-actions {
  display: flex;
  gap: 8px;
  align-items: center;
  margin-top: 8px;
}

.meta-suggestion {
  margin-top: 10px;
  padding: 12px;
  border: 1px dashed color-mix(in srgb, var(--accent) 55%, var(--border));
  border-radius: 8px;
  background: color-mix(in srgb, var(--accent) 6%, transparent);
}

.meta-desc {
  margin: 6px 0;
  font-size: 0.88rem;
  line-height: 1.7;
  color: var(--text);
}

.meta-tags {
  margin: 6px 0;
}

.meta-raw {
  margin: 6px 0 0;
  font-size: 0.85rem;
  line-height: 1.6;
  color: var(--text);
  white-space: pre-wrap;
}

.agent-running {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  margin-top: 10px;
}

.agent-running-text {
  font-size: 13px;
  color: var(--text-dim);
}

.agent-verdict {
  margin-top: 12px;
}

.agent-reasons {
  margin: 8px 0 0;
  padding-left: 18px;
  font-size: 13px;
  color: var(--text);
  line-height: 1.7;
}

.agent-notes {
  margin: 8px 0 0;
  font-size: 12.5px;
  color: var(--text-dim);
  line-height: 1.7;
}

.agent-stats {
  margin: 8px 0 0;
  font-size: 12px;
  color: var(--text-dim);
}

.agent-disclaimer {
  margin: 10px 0 0;
  font-size: 12px;
  color: var(--el-color-warning, #e6a23c);
  line-height: 1.6;
}

/* Agent 策展（W5 · P0-4）：工具栏入口 + 方案卡片 + 移动端选择按钮 */
.curate-btn {
  margin-left: 0;
}

.curation-theme {
  margin: 14px 0 0;
  font-size: 15px;
  font-weight: 600;
  color: var(--text);
}

.curation-list {
  margin: 10px 0 0;
  padding: 0;
  list-style: none;
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.curation-item {
  display: flex;
  gap: 10px;
  padding: 10px 12px;
  border: 1px solid var(--border);
  border-radius: 8px;
  background: color-mix(in srgb, var(--accent) 4%, transparent);
}

.curation-slot {
  flex: 0 0 26px;
  height: 26px;
  border-radius: 999px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 12px;
  font-weight: 600;
  color: var(--accent);
  background: color-mix(in srgb, var(--accent) 14%, transparent);
  border: 1px solid color-mix(in srgb, var(--accent) 30%, transparent);
}

.curation-body {
  flex: 1;
  min-width: 0;
}

.curation-top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.curation-title {
  font-size: 13.5px;
  font-weight: 600;
  color: var(--text);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.curation-score {
  flex: 0 0 auto;
  font-size: 12px;
  color: var(--text-dim);
}

.curation-copy {
  margin: 6px 0 0;
  font-size: 12.5px;
  color: var(--text);
  line-height: 1.7;
}

.curation-tags {
  margin-top: 8px;
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.mob-pick {
  flex: 0 0 auto;
  align-self: flex-start;
  padding: 3px 9px;
  font-size: 12px;
  line-height: 1.6;
  border-radius: 999px;
  color: var(--text-dim);
  background: transparent;
  border: 1px solid var(--border);
  cursor: pointer;
}

.mob-pick.is-on {
  color: var(--accent);
  border-color: color-mix(in srgb, var(--accent) 40%, transparent);
  background: color-mix(in srgb, var(--accent) 12%, transparent);
}

/* 人工操作区 */
.review-actions {
  margin-top: 6px;
  padding-top: 14px;
  border-top: 1px solid var(--border);
}

.ra-reject {
  display: flex;
  gap: 10px;
  align-items: flex-end;
  margin-bottom: 12px;
}

.ra-reject .el-textarea {
  flex: 1;
}

.ra-takedown-hint {
  margin-bottom: 12px;
  padding: 8px 12px;
  border-radius: 8px;
  font-size: 13px;
  line-height: 1.7;
  color: #a16207;
  background: rgba(196, 142, 48, 0.1);
  border: 1px solid rgba(196, 142, 48, 0.3);
}

.ra-btns {
  display: flex;
  gap: 10px;
  flex-wrap: wrap;
}

/* AI 建议类操作行（观察者也可用）：与上方写操作区之间留出间距 */
.ra-btns--ai {
  margin-top: 10px;
}

.ra-btns .el-button + .el-button {
  margin-left: 0;
}

/* ===== 暗色主题覆盖 ===== */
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
:deep(.el-textarea__inner),
:deep(.el-select .el-input__wrapper) {
  background-color: var(--bg);
  box-shadow: 0 0 0 1px var(--border) inset;
}

:deep(.el-input__inner),
:deep(.el-textarea__inner) {
  color: var(--text);
}

:deep(.el-input__inner::placeholder),
:deep(.el-textarea__inner::placeholder) {
  color: var(--text-dim);
}

:deep(.el-dialog) {
  background-color: var(--surface);
  border: 1px solid var(--border);
}

:deep(.el-dialog__title) {
  color: var(--text);
}

:deep(.el-tag--success) {
  --el-tag-bg-color: color-mix(in srgb, var(--accent) 15%, transparent);
  --el-tag-border-color: var(--accent);
  --el-tag-text-color: var(--accent);
}

:deep(.el-button--primary) {
  --el-button-bg-color: var(--accent);
  --el-button-border-color: var(--accent);
  --el-button-text-color: var(--bg);
  --el-button-hover-bg-color: var(--accent2);
  --el-button-hover-border-color: var(--accent2);
}

/* ===== 移动端：表格隐去后让卡片列表自然呈现 ===== */
@media (max-width: 768px) {
  .admin-review {
    padding: 0;
  }

  .card {
    background: transparent;
    border: none;
    padding: 0;
  }

  .toolbar {
    gap: 8px;
    margin-bottom: 12px;
  }

  .search-input {
    width: 100%;
    flex: 1 1 100%;
  }

  .type-select {
    width: 0;
    flex: 1 1 auto;
  }

  .status-select {
    width: 0;
    flex: 1 1 auto;
  }

  /* 状态统计条：两列紧凑网格 */
  .stat-bar {
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 8px;
    padding: 10px 0 12px;
    background: transparent;
    border: none;
  }

  .stat-chip {
    padding: 8px 4px;
  }

  .stat-num {
    font-size: 18px;
  }

  .stat-label {
    font-size: 11.5px;
  }

  .pagination-row {
    justify-content: center;
    margin-top: 14px;
  }

  .page-info {
    font-size: 12px;
  }

  /* 卡片类型徽标 */
  .mob-avatar {
    font-size: 18px;
    border-radius: 8px;
  }

  /* 观察者：仅「查看」占满一行 */
  .mob-actions.mob-view-single {
    grid-template-columns: 1fr;
  }

  /* 详情弹窗适配 */
  .ra-reject {
    flex-direction: column;
    align-items: stretch;
  }

  .ra-btns {
    flex-direction: column;
    align-items: stretch;
  }

  .ra-btns .el-button {
    margin-left: 0 !important;
    width: 100%;
  }

  .img-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 6px;
  }

  /* AI 策展按钮独占一行，避免与搜索/重置挤在一起 */
  .curate-btn {
    flex: 1 1 100%;
    margin-left: 0 !important;
    width: 100%;
  }

  .curation-item {
    padding: 8px 10px;
  }
}
</style>
