<?php
/**
 * W8 · Agent 工具与预算刹车自测
 *
 * 覆盖两类容易「静默出错」的地方：
 *   1. 工具白名单与入参校验（非法参数必须 ok=false，而不是抛异常或放行）；
 *   2. 四道刹车的纯函数口径（阈值、成本估算、时间判断）。
 *
 * 依赖数据库（工具要真查 assets / kb_entries / licenses），因此需要在
 * 能连到站点库的环境执行：php scripts/agent_tools_selftest.php
 * 退出码：0 = 全过；1 = 有失败项
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("仅允许 CLI 执行\n");
}

require_once __DIR__ . '/../api/config.php';
require_once __DIR__ . '/../api/sse_stream_lib.php';
require_once __DIR__ . '/../api/agent/budget_lib.php';
require_once __DIR__ . '/../api/agent/tool_registry.php';
require_once __DIR__ . '/../api/agent/admin_tools.php';

$fail = 0;
$pass = 0;

function check(string $label, bool $ok, string $detail = ''): void
{
    global $fail, $pass;
    if ($ok) {
        $pass++;
        echo "[PASS] {$label}\n";
        return;
    }
    $fail++;
    echo "[FAIL] {$label}" . ($detail !== '' ? " -> {$detail}" : '') . "\n";
}

$pdo = db();

/* 1. 工具白名单 */
$names = array_map(static fn(array $d): string => (string)$d['function']['name'], agent_tool_definitions());
check('工具定义恰为 4 个', count($names) === 4, implode(',', $names));
check('工具名与白名单一致', $names === ['search_assets', 'get_asset', 'check_license', 'search_kb'], implode(',', $names));

$bad = agent_tool_dispatch('delete_asset', [], $pdo);
check('白名单外工具被拒绝', $bad['ok'] === false && $bad['error'] === 'tool_not_allowed', json_encode($bad['error']));

/* 2. search_assets 参数与结果口径 */
$badKind = agent_tool_dispatch('search_assets', ['kind' => 'nope'], $pdo);
check('非法 kind 返回 bad_arg', $badKind['ok'] === false && $badKind['error'] === 'bad_arg');

$badRatio = agent_tool_dispatch('search_assets', ['ratio' => '21:9'], $pdo);
check('非法 ratio 返回 bad_arg', $badRatio['ok'] === false && $badRatio['error'] === 'bad_arg');

$res = agent_tool_dispatch('search_assets', [
    'q' => '', 'license' => 'cc0', 'commercial' => 1, 'ratio' => '16:9', 'limit' => 8,
], $pdo);
check('search_assets 可执行', $res['ok'] === true && $res['error'] === '', (string)$res['error']);
check('search_assets 返回结构完整', isset($res['data']['total'], $res['data']['items'], $res['ui']['blocks']), '');

$allCommercial = true;
$allRatio = true;
foreach ((array)$res['data']['items'] as $it) {
    if (empty($it['commercial_ok'])) $allCommercial = false;
    if ($it['width'] === null || $it['height'] === null) {
        $allRatio = false;
        continue;
    }
    $r = $it['width'] / $it['height'];
    if (abs($r - 16 / 9) > (16 / 9) * 0.03) $allRatio = false;
}
$count = count((array)$res['data']['items']);
check('CC0 + 可商用 + 16:9 的结果全部可商用', $allCommercial, '');
check('CC0 + 可商用 + 16:9 的结果比例正确', $allRatio, '');
check('命中数与返回条数不超过 limit', $count <= 8 && (int)$res['data']['total'] >= $count, 'total=' . (string)($res['data']['total'] ?? '?') . ' count=' . $count);
check('ui 块类型为 asset_cards', ($res['ui']['blocks'][0]['type'] ?? '') === 'asset_cards', json_encode($res['ui']['blocks'] ?? []));

/* 3. get_asset（用刚才命中的第一条；没有命中则跳过） */
$firstId = (int)($res['data']['items'][0]['id'] ?? 0);
if ($firstId > 0) {
    $one = agent_tool_dispatch('get_asset', ['id' => $firstId], $pdo);
    check('get_asset 命中', $one['ok'] === true && (int)($one['data']['asset']['id'] ?? 0) === $firstId, (string)$one['error']);
    check('get_asset 带许可字段', isset($one['data']['asset']['license_code'], $one['data']['asset']['commercial_ok'], $one['data']['asset']['attribution_text']), '');
} else {
    echo "[SKIP] get_asset：当前库内没有 CC0 + 16:9 命中项\n";
}

$miss = agent_tool_dispatch('get_asset', ['id' => 999999999], $pdo);
check('get_asset 不存在返回 not_found', $miss['ok'] === false && $miss['error'] === 'not_found', (string)$miss['error']);

/* 4. check_license */
$cc0 = agent_tool_dispatch('check_license', ['license_code' => 'cc0'], $pdo);
check('cc0 可商用、无需署名、可下载', $cc0['ok'] === true
    && $cc0['data']['license']['commercial_ok'] === true
    && $cc0['data']['license']['attribution_required'] === false
    && $cc0['data']['license']['download_ok'] === true, json_encode($cc0['data']['license'] ?? []));

$by = agent_tool_dispatch('check_license', ['license_code' => 'by'], $pdo);
check('by 需署名且不可打包导出', $by['ok'] === true
    && $by['data']['license']['attribution_required'] === true
    && $by['data']['license']['export_ok'] === false
    && $by['data']['license']['attribution_text'] !== '', json_encode($by['data']['license'] ?? []));

$byNc = agent_tool_dispatch('check_license', ['license_code' => 'by-nc'], $pdo);
check('by-nc 不可商用', $byNc['ok'] === true && $byNc['data']['license']['commercial_ok'] === false, '');

$noArg = agent_tool_dispatch('check_license', [], $pdo);
check('check_license 缺参返回 bad_arg', $noArg['ok'] === false && $noArg['error'] === 'bad_arg', (string)$noArg['error']);

$unknownCode = agent_tool_dispatch('check_license', ['license_code' => 'not-a-license'], $pdo);
check('未知许可码返回 unknown_license', $unknownCode['ok'] === false && $unknownCode['error'] === 'unknown_license', (string)$unknownCode['error']);

/* 5. search_kb */
$kb = agent_tool_dispatch('search_kb', ['q' => '许可', 'limit' => 5], $pdo);
check('search_kb 可执行', $kb['ok'] === true, (string)$kb['error']);
check('search_kb ui 类型为 kb_cards', ($kb['ui']['blocks'][0]['type'] ?? '') === 'kb_cards', json_encode($kb['ui']['blocks'] ?? []));

$kbBad = agent_tool_dispatch('search_kb', ['topic' => 'nope'], $pdo);
check('非法 topic 返回 bad_arg', $kbBad['ok'] === false && $kbBad['error'] === 'bad_arg', (string)$kbBad['error']);

/* 6. 四道刹车常量与纯函数 */
check('步数上限 4', AGENT_MAX_STEPS === 4);
check('免费额度 20 次/日', AGENT_FREE_DAILY_RUNS === 20);
check('整轮 90s / 单步 30s', AGENT_MAX_SECONDS === 90 && AGENT_STEP_MAX_SECONDS === 30);
check('单轮成本上限 ¥0.05', abs(AGENT_MAX_COST_YUAN - 0.05) < 1e-9);
check('输入/输出单价 ¥1 / ¥2 每百万', AGENT_PRICE_INPUT_PER_M === 1.0 && AGENT_PRICE_OUTPUT_PER_M === 2.0);

check('成本估算：1M 输入 + 1M 输出 = ¥3', abs(agent_cost_estimate(1000000, 1000000) - 3.0) < 1e-6);
check('成本估算：无 token 时按字符 /4', abs(agent_cost_estimate(null, null, 4000, 4000) - (0.001 + 0.002)) < 1e-6);
check('¥0.05 触发成本刹车', agent_cost_exceeded(0.05) === true && agent_cost_exceeded(0.049) === false);
check('刚启动不触发时间刹车', agent_time_exceeded(microtime(true)) === false);
check('91 秒前启动触发时间刹车', agent_time_exceeded(microtime(true) - 91) === true);

/* 7. SSE 帧白名单（W8 扩展） */
$events = sse_events();
foreach (['meta', 'thinking', 'tool_call', 'delta', 'error', 'done', 'plan', 'observation', 'artifact', 'ui'] as $ev) {
    check('SSE 白名单含 ' . $ev, in_array($ev, $events, true), implode(',', $events));
}

/* 8. 运行轨迹可写（跑一次 start → step → finish 并清理） */
try {
    $ident = ['user_id' => null, 'anon_key' => 'selftest:' . substr(hash('sha256', (string)microtime(true)), 0, 12)];
    $runId = agent_trace_start($pdo, $ident, 'front', '自测：工具与刹车', [['tool' => 'search_kb', 'args' => [], 'label' => '自测']]);
    agent_trace_step($pdo, $runId, 1, 'search_kb', [], true, '自测步骤', 5);
    agent_trace_finish($pdo, $runId, 1, 1, 'ok', 0.0012, 12);
    $row = $pdo->query('SELECT step_count, tool_calls, status FROM agent_runs WHERE id = ' . (int)$runId)->fetch();
    check('agent_runs 轨迹写入成功', is_array($row) && (int)$row['step_count'] === 1 && (int)$row['tool_calls'] === 1 && $row['status'] === 'ok', json_encode($row));
    check('当日额度计数包含该次运行', agent_runs_today($pdo, $ident) === 1);
    // 清理自测数据，避免占用真实额度统计
    $pdo->exec('DELETE FROM agent_steps WHERE run_id = ' . (int)$runId);
    $pdo->exec('DELETE FROM agent_runs WHERE id = ' . (int)$runId);
} catch (Throwable $e) {
    check('agent_runs 轨迹写入成功', false, $e->getMessage());
}

/* 9. 日额度刹车（直接构造 19 / 20 条记录，不消耗真实 AI 调用） */
try {
    $qKey = 'a:selftest-' . substr(hash('sha256', (string)microtime(true)), 0, 12);
    $ident = ['user_id' => null, 'anon_key' => $qKey];
    $ins = $pdo->prepare("INSERT INTO agent_runs (user_id, anon_key, agent, goal, status) VALUES (NULL, ?, 'front', '额度自测', 'ok')");
    for ($i = 0; $i < 19; $i++) {
        $ins->execute([$qKey]);
    }
    $at19 = agent_budget_check($pdo, $ident);
    check('已用 19 次仍可用', $at19['ok'] === true && $at19['used'] === 19 && $at19['limit'] === 20, json_encode($at19));

    $ins->execute([$qKey]);
    $at20 = agent_budget_check($pdo, $ident);
    check('已用 20 次触发额度刹车', $at20['ok'] === false && $at20['used'] === 20, json_encode($at20));
    check('额度刹车带次日重置秒数', $at20['retry_after'] > 0 && $at20['retry_after'] <= 86400, (string)$at20['retry_after']);

    $pdo->exec('DELETE FROM agent_runs WHERE anon_key = ' . $pdo->quote($qKey));
} catch (Throwable $e) {
    check('日额度刹车', false, $e->getMessage());
}

/* 10. 后台「筒长」工具（全部只读） */
$adminNames = array_map(static fn(array $d): string => (string)$d['function']['name'], admin_agent_tool_definitions());
check('后台工具定义恰为 4 个', count($adminNames) === 4, implode(',', $adminNames));
check('后台工具名与白名单一致', $adminNames === ['asset_stats', 'audit_batch', 'weekly_report', 'search_assets_admin'], implode(',', $adminNames));

$adminBad = admin_agent_tool_dispatch('run_ingest', [], $pdo);
check('写工具 run_ingest 被拒绝', $adminBad['ok'] === false && $adminBad['error'] === 'tool_not_allowed', (string)$adminBad['error']);

$stats = admin_agent_tool_dispatch('asset_stats', ['days' => 7], $pdo);
check('asset_stats 可执行', $stats['ok'] === true && isset($stats['data']['total'], $stats['data']['by_status']), (string)$stats['error']);
check('asset_stats ui 为 stat_cards', ($stats['ui']['blocks'][0]['type'] ?? '') === 'stat_cards', json_encode($stats['ui']['blocks'] ?? []));
check('asset_stats 总量等于各状态之和', (int)$stats['data']['total'] === array_sum((array)$stats['data']['by_status']), '');

$auditBad = admin_agent_tool_dispatch('audit_batch', ['issue' => 'nope'], $pdo);
check('audit_batch 非法 issue 返回 bad_arg', $auditBad['ok'] === false && $auditBad['error'] === 'bad_arg', (string)$auditBad['error']);
$audit = admin_agent_tool_dispatch('audit_batch', ['issue' => 'all', 'limit' => 5], $pdo);
check('audit_batch 可执行', $audit['ok'] === true, (string)$audit['error']);
check('audit_batch 条数不超过 limit', count((array)$audit['data']['items']) <= 5, (string)count((array)$audit['data']['items']));
check('audit_batch ui 为 audit_list', ($audit['ui']['blocks'][0]['type'] ?? '') === 'audit_list', '');

$report = admin_agent_tool_dispatch('weekly_report', ['days' => 7], $pdo);
check('weekly_report 可执行', $report['ok'] === true && isset($report['data']['assets_added'], $report['data']['agent']), (string)$report['error']);
check('weekly_report ui 为 report_card', ($report['ui']['blocks'][0]['type'] ?? '') === 'report_card', '');

$adminSearchBad = admin_agent_tool_dispatch('search_assets_admin', ['status' => 'nope'], $pdo);
check('后台检索非法状态返回 bad_arg', $adminSearchBad['ok'] === false && $adminSearchBad['error'] === 'bad_arg', (string)$adminSearchBad['error']);
$adminSearch = admin_agent_tool_dispatch('search_assets_admin', ['status' => 'published', 'limit' => 3], $pdo);
check('后台检索可执行', $adminSearch['ok'] === true, (string)$adminSearch['error']);
$allPublished = true;
foreach ((array)$adminSearch['data']['items'] as $it) {
    if (($it['status'] ?? '') !== 'published') $allPublished = false;
}
check('后台检索状态过滤生效', $allPublished, '');

/* 11. 后台额度刹车（100 次/日） */
check('后台额度上限 100 次/日', AGENT_ADMIN_DAILY_RUNS === 100);
try {
    $aKey = 'a:adminselftest-' . substr(hash('sha256', (string)microtime(true)), 0, 12);
    $ident = ['user_id' => null, 'anon_key' => $aKey];
    $ins = $pdo->prepare("INSERT INTO agent_runs (user_id, anon_key, agent, goal, status) VALUES (NULL, ?, 'admin', '后台额度自测', 'ok')");
    for ($i = 0; $i < 99; $i++) {
        $ins->execute([$aKey]);
    }
    $a99 = agent_admin_budget_check($pdo, $ident);
    check('后台已用 99 次仍可用', $a99['ok'] === true && $a99['used'] === 99 && $a99['limit'] === 100, json_encode($a99));

    $ins->execute([$aKey]);
    $a100 = agent_admin_budget_check($pdo, $ident);
    check('后台已用 100 次触发刹车', $a100['ok'] === false && $a100['used'] === 100, json_encode($a100));

    $pdo->exec('DELETE FROM agent_runs WHERE anon_key = ' . $pdo->quote($aKey));
} catch (Throwable $e) {
    check('后台额度刹车', false, $e->getMessage());
}

echo "\n通过 {$pass} 项，失败 {$fail} 项\n";
exit($fail === 0 ? 0 : 1);
