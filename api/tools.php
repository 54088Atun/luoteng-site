<?php
/**
 * P1-6 / P1-9 双形态工具层的 **HTTP 执行面**：公开只读工具执行端点
 *
 * 背景（双形态 = 同一份工具定义，两种暴露方式）：
 *   - 形态 A（站内）：`ai_tools_definitions()` 直接作为 `tools` 字段给上游模型做 function calling；
 *   - 形态 B（站外）：本端点 + `mcp/server.mjs`，让**任何 MCP 客户端**都能查询站点公开数据。
 *   两种形态共用**同一份定义**（`ai_tools_definitions()`）与**同一套实现**（`ai_tools_dispatch()`），
 *   不存在"两套工具、两份行为"的漂移。
 *
 * 安全边界（本端点对外公开，故刻意收窄）：
 *   1. 只允许**只读**工具（白名单来自 `ai_tools_definitions()`，无写工具）；
 *   2. 只回传**已公开的标题级投影**（`ai_tool_ui_blocks()` / `ai_tool_sources()`），
 *      与站内客服同一边界 —— 不回传工具内部原始 payload、不含正文与用户隐私；
 *   3. 轻量 IP 限流（60 次/分），避免被当作免费数据接口刷；
 *   4. 参数由工具内部逐项钳制（`ai_tool_arg_str/int`），模型或外部客户端给的参数一律不可信。
 *
 * 请求：POST {"tool":"search_artworks","args":{...}}
 * 响应：{"ok":bool,"tool":"...","count":int,"blocks":[...],"sources":[...]}
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/ai_tools_lib.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_out(['ok' => false, 'msg' => '仅支持 POST'], 405);
}

$raw = file_get_contents('php://input');
$in  = json_decode((string)$raw, true);
if (!is_array($in)) {
    json_out(['ok' => false, 'msg' => '请求体必须是 JSON'], 400);
}

$tool = (string)($in['tool'] ?? '');
$args = is_array($in['args'] ?? null) ? $in['args'] : [];

// 工具名必须落在**同一份定义**里（这是"双形态单一定义源"的硬约束）
$names = [];
foreach (ai_tools_definitions() as $d) {
    $names[] = (string)($d['function']['name'] ?? '');
}
if (!in_array($tool, $names, true)) {
    json_out(['ok' => false, 'msg' => '未知工具', 'allowed' => $names], 400);
}

if (!tools_rate_ok(60)) {
    json_out(['ok' => false, 'msg' => '请求过于频繁，请稍后再试'], 429);
}

// 未登录上下文：公开工具不需要用户身份
$r = ai_tools_dispatch($tool, $args, ['user_id' => null]);

json_out([
    'ok'      => !empty($r['ok']),
    'tool'    => $tool,
    'count'   => (int)($r['count'] ?? 0),
    'blocks'  => ai_tool_ui_blocks($tool, $r),   // 结构化投影（卡片/列表）
    'sources' => ai_tool_sources($tool, $r),      // 标题级溯源索引
]);

/**
 * 轻量 IP 限流（滑动窗口，文件计数）。
 * 不引入额外依赖：与站点其它限流同为「尽力而为」口径，只用于挡异常刷量。
 */
function tools_rate_ok(int $maxPerMin): bool {
    $dir = sys_get_temp_dir() . '/lt_tools_rl';
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    $ip   = (string)($_SERVER['REMOTE_ADDR'] ?? 'cli');
    $file = $dir . '/' . md5($ip) . '.txt';
    $now  = time();

    $hits = [];
    if (is_file($file)) {
        foreach (explode("\n", (string)@file_get_contents($file)) as $line) {
            $t = (int)trim($line);
            if ($t > 0 && $now - $t < 60) $hits[] = $t;
        }
    }
    if (count($hits) >= $maxPerMin) return false;

    $hits[] = $now;
    @file_put_contents($file, implode("\n", $hits), LOCK_EX);
    return true;
}
