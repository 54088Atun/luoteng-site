<?php
/**
 * 访问日志埋点接口（前台调用，登录与未登录均可）
 *
 * POST JSON / 表单：
 *   page_url    页面路径（必填，须以 / 开头，如 /works）
 *   page_name   页面名称（可选，用于列表展示）
 *   referer     来源（可选，站内路径或站外完整 URL）
 *   visitor_key 匿名访客本地标识（可选，32 位十六进制）
 *
 * 用户身份不由前端传入，一律取服务端 session：
 *   已登录 → user_id 为真实用户；未登录 → user_id = 0（陌生人）。
 * 因此前端无法伪造他人身份来污染他人访问轨迹。
 *
 * 安全取舍（为何不做 CSRF 校验）：
 *   本接口为纯追加型埋点，不读取也不修改任何用户数据，且必须允许未登录访客写入
 *   —— 来访者此时通常还没有会话令牌，强制 CSRF 会让陌生人记录整体失效。
 *   风险面用「IP 限流 + 同页 30 秒去重 + 全部字段长度上限 + page_url 路径白名单」
 *   收口，写入能力被限制为「给自己名下的 ip/访客标识追加一条浏览记录」。
 *
 * 平滑降级：visit_logs 表未迁移时直接返回 ok，不报错、不影响前台。
 */
require __DIR__ . '/config.php';
require_once __DIR__ . '/visit_log_lib.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'msg' => '不支持的请求方法'], 405);
}

// IP 限流：单 IP 每分钟 60 次。
// 人类正常浏览（含前后台切换）远低于此值；去重已在库层拦掉重复页面，
// 这里主要防脚本批量灌数据。
ratelimit('visit_log', 60, 60);

$data = get_post();

$pageUrl  = trim((string)($data['page_url'] ?? ''));
$pageName = trim((string)($data['page_name'] ?? ''));
$referer  = trim((string)($data['referer'] ?? ''));
$visitorKey = $data['visitor_key'] ?? null;

// page_url 只接受站内路径：必须 / 开头，且排除 // 开头的协议相对地址，
// 否则前端被注入时可写入任意外部链接，污染后台列表与统计口径。
if ($pageUrl === '' || $pageUrl[0] !== '/' || str_starts_with($pageUrl, '//')) {
    json_out(['ok' => false, 'msg' => '页面路径无效'], 400);
}

// 表未迁移：静默成功，避免前台因埋点失败而报错或重试
if (!visit_logs_ready()) {
    json_out(['ok' => true, 'recorded' => false, 'migrated' => false]);
}

$id = visit_log_record([
    // 身份以服务端 session 为准，忽略前端任何 user_id 传参
    'user_id'     => (int)($_SESSION['user_id'] ?? 0),
    'visitor_key' => $visitorKey,
    'ip'          => visit_log_client_ip(),
    'user_agent'  => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
    'page_name'   => $pageName,
    'page_url'    => $pageUrl,
    'referer'     => $referer,
]);

json_out([
    'ok'       => true,
    // recorded=false 表示被去重窗口跳过，属正常情况，前端无需特殊处理
    'recorded' => $id !== null,
]);
