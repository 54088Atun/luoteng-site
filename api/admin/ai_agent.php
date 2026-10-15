<?php
/**
 * AI Agent（P0-3 投稿审核 / P0-4 AI 策展）—— SSE 流式
 * POST /api/admin/ai_agent.php
 * 参数:
 *   { action: 'moderation', id: number }        审核单个投稿
 *   { action: 'curation',   ids: number[] }     为一批待上架作品生成策展方案
 * 响应: text/event-stream，事件名仅限 meta / thinking / tool_call / delta / error / done
 *       （契约见 api/sse_stream_lib.php，与 chatbot_stream.php / ai_writer.php 同构）
 * 需管理员登录，且具备 review 模块权限（见 config.php current_admin_module）。
 *
 * ==================== 为什么单独开一个端点 ====================
 * 审核 / 策展 Agent 的执行过程（多轮工具调用）逻辑全部收敛在 api/ai_agent_lib.php，
 * 本文件只负责「传输层守卫 + 入参校验 + 分发」，与 ai_writer.php 保持完全一致的
 * 守卫顺序，避免出现「一个端点记得关缓冲、另一个忘了」这类只在生产暴露的差异。
 *
 * ==================== 注意：json_error 不可用于前置校验 ====================
 * 本端点响应头已是 text/event-stream，json_error() 会 echo 一段 JSON 再 exit，
 * 那截 JSON 会拼进事件流尾部被前端解析器当坏帧丢弃 —— 症状是「一直转圈」。
 * 因此鉴权 / CSRF / 限流 / 入参错误一律走 sse_* 版本。
 *
 * ==================== 保留的既有能力（不得回归） ====================
 *   - 模块级权限：current_admin_module() 把 ai_agent.php 映射到 review 模块；
 *   - P0-1 限流：每管理员每分钟 6 次（Agent 一轮最多 3 次上游 + N 次工具，成本高于单次文案生成）；
 *   - P0-2 用量记录：库内每轮上游记 scene=agent_step、每次工具记 scene=tool_call；
 *   - 错误语义：失败码经 ai_usage_err_code() 归类，不给管理员看原始报错（OWASP LLM07）；
 *   - LLM06：库内只做只读 SELECT，所有写库动作仅产出建议方案，须由人工在后台采纳后才落库。
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../ai_agent_lib.php'; // 已内含 ai_usage / ai_provider / sse_stream 等依赖

// 越早越好：必须在任何输出之前覆盖 config.php 的 JSON 响应头
sse_boot();

// ---- 鉴权：顺序与 ai_writer.php 一致（先管理员 + 模块权限，再 CSRF）----
// 失败时走 error+done 帧；未登录的 done 帧带 need_login=true（等价于 HTTP 401）
//
// 与 ai_writer.php 的唯一差别：这里显式放行**观察者**（传 true）。
// 因为本端点是只读的（两个 action 都只产出建议，ai_agent_lib.php 内无写语句），
// 而方案要求评审账号能「可投稿 + 后台只读 + 可体验策展 Agent」。采纳等写操作在
// 另一个端点（admin/submissions.php 的 apply_meta），观察者在那里仍被 403 拦住。
if (!sse_require_admin(true)) {
    exit;
}
if (!sse_verify_csrf()) {
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    sse_fail('method_not_allowed', '请求方式不支持', ['status' => 405]);
    exit;
}

// 会话数据已取完（后续只有 admin_log 会读 $_SESSION，读权限在 session_write_close 后仍然有效）：
// 尽早释放 session 锁，否则管理员在另一个标签页的请求会一直排队等这段流跑完。
session_write_close();

// 限流：每管理员每分钟 6 次。位置与 ai_writer.php 一致：鉴权之后、入参校验之前 ——
// 「先限流后校验」保证配额口径不变（否则非法入参不再消耗配额，可用畸形请求绕过计数）。
if (!sse_ratelimit_guard('ai_agent', 6, 60, '操作')) {
    exit;
}

$body   = get_post();
$action = (string)($body['action'] ?? '');

if ($action === 'moderation') {
    $id = (int)($body['id'] ?? 0);
    if ($id <= 0) {
        sse_fail('bad_request', '请选择要审核的投稿', ['status' => 400]);
        exit;
    }
    ai_agent_stream_moderation($id);
    admin_log('ai_agent', json_encode(['action' => 'moderation', 'id' => $id], JSON_UNESCAPED_UNICODE));
    exit;
}

if ($action === 'curation') {
    $raw = $body['ids'] ?? [];
    if (is_string($raw)) {
        $decoded = json_decode($raw, true);
        $raw = is_array($decoded) ? $decoded : explode(',', $raw);
    }
    $ids = [];
    foreach ((array)$raw as $v) {
        $v = (int)$v;
        if ($v > 0) $ids[] = $v;
    }
    $ids = array_values(array_unique($ids));
    if ($ids === []) {
        sse_fail('bad_request', '请选择至少一件待策展作品', ['status' => 400]);
        exit;
    }
    // 单次上限 12 件：控制上下文长度与上游成本，超出部分在前端已分页选择
    if (count($ids) > 12) {
        $ids = array_slice($ids, 0, 12);
    }
    ai_agent_stream_curation($ids);
    admin_log('ai_agent', json_encode(['action' => 'curation', 'ids' => $ids], JSON_UNESCAPED_UNICODE));
    exit;
}

sse_fail('bad_request', '不支持的操作', ['status' => 400]);
