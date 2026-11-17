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
check('IP 硬上限 60 次 / ¥0.3 每日', defined('AGENT_IP_DAILY_RUNS') && defined('AGENT_IP_DAILY_COST_YUAN')
    && AGENT_IP_DAILY_RUNS === 60 && abs(AGENT_IP_DAILY_COST_YUAN - 0.3) < 1e-9);
check('整轮 90s / 单步 30s', AGENT_MAX_SECONDS === 90 && AGENT_STEP_MAX_SECONDS === 30);
check('单轮成本上限 ¥0.05', abs(AGENT_MAX_COST_YUAN - 0.05) < 1e-9);
check('输入/输出单价 ¥1 / ¥2 每百万', AGENT_PRICE_INPUT_PER_M === 1.0 && AGENT_PRICE_OUTPUT_PER_M === 2.0);

check('成本估算：1M 输入 + 1M 输出 = ¥3', abs(agent_cost_estimate(1000000, 1000000) - 3.0) < 1e-6);
check('成本估算：无 token 时按字符 /4', abs(agent_cost_estimate(null, null, 4000, 4000) - (0.001 + 0.002)) < 1e-6);
check('¥0.05 触发成本刹车', agent_cost_exceeded(0.05) === true && agent_cost_exceeded(0.049) === false);
check('刚启动不触发时间刹车', agent_time_exceeded(microtime(true)) === false);
check('91 秒前启动触发时间刹车', agent_time_exceeded(microtime(true) - 91) === true);

/* 7. 客户端停止：不得继续执行工具或发起付费回答 */
$agentRunCode = (string)file_get_contents(__DIR__ . '/../api/agent/agent_run.php');
check('停止检查读取真实连接状态', str_contains($agentRunCode, 'function agent_client_disconnected()')
    && str_contains($agentRunCode, 'connection_aborted()'));
check('每个工具执行前检查停止并标记 limited', preg_match(
    '/foreach\s*\(\$plan as \$i => \$step\)\s*\{.*?if\s*\(\s*agent_client_disconnected\(\)\s*\)\s*\{\s*\$status\s*=\s*\'limited\';.*?break;/s',
    $agentRunCode
) === 1);
$answerCallPos = strpos($agentRunCode, '$ans = agent_answer_llm(');
$answerStopPos = strpos($agentRunCode, '!agent_client_disconnected()');
check('付费回答前检查客户端停止', $answerCallPos !== false && $answerStopPos !== false && $answerStopPos < $answerCallPos);

/* 8. SSE 帧白名单（W8 扩展） */
$events = sse_events();
foreach (['meta', 'thinking', 'tool_call', 'delta', 'error', 'done', 'plan', 'observation', 'artifact', 'ui'] as $ev) {
    check('SSE 白名单含 ' . $ev, in_array($ev, $events, true), implode(',', $events));
}

/* 8. 运行轨迹可写（跑一次 start → step → finish 并清理） */
try {
    $traceIp = 'i:selftest-' . substr(hash('sha256', (string)microtime(true)), 0, 12);
    $ident = ['user_id' => null, 'anon_key' => 'selftest:' . substr(hash('sha256', (string)microtime(true)), 0, 12), 'ip_hash' => $traceIp];
    $runId = agent_trace_start($pdo, $ident, 'front', '自测：工具与刹车', [['tool' => 'search_kb', 'args' => [], 'label' => '自测']]);
    agent_trace_step($pdo, $runId, 1, 'search_kb', [], true, '自测步骤', 5);
    agent_trace_finish($pdo, $runId, 1, 1, 'ok', 0.0012, 12);
    $row = $pdo->query('SELECT * FROM agent_runs WHERE id = ' . (int)$runId)->fetch();
    check('agent_runs 轨迹写入成功', is_array($row) && (int)$row['step_count'] === 1 && (int)$row['tool_calls'] === 1 && $row['status'] === 'ok', json_encode($row));
    check('轨迹保存脱敏 IP 哈希', is_array($row) && ($row['ip_hash'] ?? '') === $traceIp, json_encode($row));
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

/* 10. 每 IP 每日硬上限：换 UA 不能重置，次数与成本分别刹车 */
$oldRemoteAddr = $_SERVER['REMOTE_ADDR'] ?? null;
$oldUa = $_SERVER['HTTP_USER_AGENT'] ?? null;
$_SERVER['REMOTE_ADDR'] = '203.0.113.60';
$_SERVER['HTTP_USER_AGENT'] = 'agent-selftest-a';
$ipIdentA = agent_identity();
$_SERVER['HTTP_USER_AGENT'] = 'agent-selftest-b';
$ipIdentB = agent_identity();
check('身份包含 IP 哈希且换 UA 不变', !empty($ipIdentA['ip_hash']) && ($ipIdentA['ip_hash'] ?? '') === ($ipIdentB['ip_hash'] ?? ''));
check('换 UA 仍改变原有匿名键', ($ipIdentA['anon_key'] ?? '') !== ($ipIdentB['anon_key'] ?? ''));
check('IP 哈希不包含原始 IP', !str_contains((string)($ipIdentA['ip_hash'] ?? ''), '203.0.113.60'));
if ($oldRemoteAddr === null) unset($_SERVER['REMOTE_ADDR']); else $_SERVER['REMOTE_ADDR'] = $oldRemoteAddr;
if ($oldUa === null) unset($_SERVER['HTTP_USER_AGENT']); else $_SERVER['HTTP_USER_AGENT'] = $oldUa;

$hasIpHash = $pdo->query("SHOW COLUMNS FROM agent_runs LIKE 'ip_hash'")->fetch() !== false;
check('agent_runs 已迁移 ip_hash', $hasIpHash);
check('IP 日用量统计函数存在', function_exists('agent_ip_usage_today'));
$agentConsoleCode = (string)file_get_contents(__DIR__ . '/../api/admin/agent_console.php');
check('后台控制台暴露 IP 日用量聚合', str_contains($agentConsoleCode, "'ip_daily'")
    && str_contains($agentConsoleCode, 'GROUP BY ip_hash') && !str_contains($agentConsoleCode, 'REMOTE_ADDR'));
$adminAgentViewCode = (string)file_get_contents(__DIR__ . '/../frontend/src/views/admin/AdminAgentView.vue');
$frontendAiTypesCode = (string)file_get_contents(__DIR__ . '/../frontend/src/types/ai.ts');
check('后台页面展示 IP 日用量及双硬上限', str_contains($adminAgentViewCode, 'summary?.ip_daily')
    && str_contains($adminAgentViewCode, 'row.run_limit') && str_contains($adminAgentViewCode, 'row.cost_limit')
    && str_contains($frontendAiTypesCode, 'AgentConsoleIpDaily'));
if ($hasIpHash && function_exists('agent_ip_usage_today')) {
    $ipHash = 'i:selftest-' . bin2hex(random_bytes(8));
    try {
        $insIp = $pdo->prepare("INSERT INTO agent_runs (user_id, anon_key, ip_hash, agent, goal, status, cost_yuan) VALUES (NULL, ?, ?, 'front', 'IP 额度自测', 'ok', ?)");
        for ($i = 0; $i < 59; $i++) {
            $insIp->execute(['a:rotated-' . $i, $ipHash, 0]);
        }
        $ipIdent = ['user_id' => null, 'anon_key' => 'a:current-request', 'ip_hash' => $ipHash];
        $at59 = agent_budget_check($pdo, $ipIdent);
        check('IP 已用 59 次仍可用', $at59['ok'] === true && ($at59['ip_used'] ?? 0) === 59, json_encode($at59));

        $insIp->execute(['a:rotated-59', $ipHash, 0]);
        $usage60 = agent_ip_usage_today($pdo, $ipHash);
        $at60 = agent_budget_check($pdo, $ipIdent);
        check('IP 日用量返回次数与成本', ($usage60['runs'] ?? 0) === 60 && abs((float)($usage60['cost'] ?? -1)) < 1e-9, json_encode($usage60));
        check('IP 60 次触发硬上限且不受 UA 影响', $at60['ok'] === false && ($at60['reason'] ?? '') === 'ip_runs' && ($at60['ip_used'] ?? 0) === 60, json_encode($at60));

        $pdo->exec('DELETE FROM agent_runs WHERE ip_hash = ' . $pdo->quote($ipHash));
        $insIp->execute(['a:cost-cap', $ipHash, 0.3]);
        $atCost = agent_budget_check($pdo, $ipIdent);
        check('IP 当日 ¥0.3 触发成本硬上限', $atCost['ok'] === false && ($atCost['reason'] ?? '') === 'ip_cost'
            && abs((float)($atCost['ip_cost'] ?? 0) - 0.3) < 1e-9, json_encode($atCost));
    } catch (Throwable $e) {
        check('每 IP 每日硬上限', false, $e->getMessage());
    } finally {
        $pdo->exec('DELETE FROM agent_runs WHERE ip_hash = ' . $pdo->quote($ipHash));
    }
}

/* 11. 运行轨迹保留 90 天：默认 dry-run，显式 apply 才先删步骤再删运行 */
$purgePath = __DIR__ . '/purge_agent_runs.php';
$purgeCode = is_file($purgePath) ? (string)file_get_contents($purgePath) : '';
check('90 天清理脚本默认 dry-run 且仅 --apply 删除', is_file($purgePath)
    && str_contains($purgeCode, 'INTERVAL 90 DAY') && str_contains($purgeCode, '--dry-run')
    && str_contains($purgeCode, '--apply')
    && strpos($purgeCode, 'DELETE s FROM agent_steps') < strpos($purgeCode, 'DELETE FROM agent_runs'));
if (is_file($purgePath)) {
    require_once $purgePath;
    $oldRunId = 0;
    $recentRunId = 0;
    try {
        $pdo->beginTransaction();
        $marker = 'purge-selftest-' . bin2hex(random_bytes(6));
        $insRun = $pdo->prepare("INSERT INTO agent_runs (anon_key, agent, goal, created_at) VALUES (?, 'front', ?, ?)");
        $insRun->execute(['a:' . $marker, $marker, date('Y-m-d H:i:s', strtotime('-91 days'))]);
        $oldRunId = (int)$pdo->lastInsertId();
        $insRun->execute(['a:' . $marker, $marker, date('Y-m-d H:i:s')]);
        $recentRunId = (int)$pdo->lastInsertId();
        $insStep = $pdo->prepare('INSERT INTO agent_steps (run_id, step_no, tool) VALUES (?, 1, \'search_assets\')');
        $insStep->execute([$oldRunId]);
        $insStep->execute([$recentRunId]);

        $dry = agent_runs_purge($pdo, false);
        $oldStepsBefore = (int)$pdo->query("SELECT COUNT(*) FROM agent_steps WHERE run_id = {$oldRunId}")->fetchColumn();
        check('清理 dry-run 只统计且未删记录', $dry['runs'] >= 1 && $dry['steps'] >= 1
            && $oldStepsBefore === 1 && (int)$pdo->query("SELECT COUNT(*) FROM agent_runs WHERE id = {$oldRunId}")->fetchColumn() === 1);

        agent_runs_purge($pdo, true);
        $oldRunsAfter = (int)$pdo->query("SELECT COUNT(*) FROM agent_runs WHERE id = {$oldRunId}")->fetchColumn();
        $oldStepsAfter = (int)$pdo->query("SELECT COUNT(*) FROM agent_steps WHERE run_id = {$oldRunId}")->fetchColumn();
        $recentRunsAfter = (int)$pdo->query("SELECT COUNT(*) FROM agent_runs WHERE id = {$recentRunId}")->fetchColumn();
        $recentStepsAfter = (int)$pdo->query("SELECT COUNT(*) FROM agent_steps WHERE run_id = {$recentRunId}")->fetchColumn();
        check('清理 apply 删除 90 天前运行及步骤且保留新记录', $oldRunsAfter === 0 && $oldStepsAfter === 0
            && $recentRunsAfter === 1 && $recentStepsAfter === 1);
    } catch (Throwable $e) {
        check('90 天运行轨迹清理', false, $e->getMessage());
    } finally {
        if ($pdo->inTransaction()) $pdo->rollBack();
    }
}

/* 12. 最近两轮仅用于规划：每条 150 字，追问继承主题且当前比例覆盖历史 */
$contextPath = __DIR__ . '/../api/agent/context_lib.php';
$agentRunCode = (string)file_get_contents(__DIR__ . '/../api/agent/agent_run.php');
$useAiCode = (string)file_get_contents(__DIR__ . '/../frontend/src/composables/useAi.ts');
$assistantViewCode = (string)file_get_contents(__DIR__ . '/../frontend/src/views/AssistantView.vue');
check('前后端发送最近两轮规划上下文', is_file($contextPath)
    && str_contains($agentRunCode, 'agent_history_sanitize')
    && str_contains($useAiCode, 'history: history ?? []')
    && str_contains($assistantViewCode, 'slice(-4)') && str_contains($assistantViewCode, 'slice(0, 150)'));
if (is_file($contextPath)) {
    require_once $contextPath;
    $history = agent_history_sanitize([
        ['role' => 'user', 'content' => '第一轮'],
        ['role' => 'assistant', 'content' => str_repeat('长', 180)],
        ['role' => 'system', 'content' => '不允许注入'],
        ['role' => 'user', 'content' => '第二轮'],
        ['role' => 'assistant', 'content' => '第二轮回答'],
        ['role' => 'user', 'content' => '第三轮'],
    ]);
    check('历史只保留最近四条并逐条截断 150 字', count($history) === 4
        && !in_array('system', array_column($history, 'role'), true)
        && mb_strlen($history[0]['content'], 'UTF-8') === 150);
    $followupGoal = agent_goal_with_history('换成 4:3', [
        ['role' => 'user', 'content' => '找 8 张可商用的国风 16:9 图片'],
        ['role' => 'assistant', 'content' => '找到一些结果'],
    ]);
    check('追问继承国风主题且当前 4:3 覆盖历史 16:9', str_contains($followupGoal, '国风')
        && str_contains($followupGoal, '4:3') && !str_contains($followupGoal, '16:9'));
    check('历史不进入回答事实来源', !str_contains($agentRunCode, 'agent_answer_llm($goal, $summaries, $keys, $history)'));
}

/* 13. 规划缓存（Q5）与降级归因（Q6） */
require_once __DIR__ . '/../api/ai_cache_lib.php';
check('规划缓存场景在白名单且 TTL 30 分钟', in_array('agent_plan', ai_cache_scenes(), true)
    && ai_cache_ttl('agent_plan') === 1800);
$planCacheKey = ai_cache_make_key('agent_plan', 'deepseek', 0.0, 'selftest-' . bin2hex(random_bytes(6)));
check('规划结果可写入并按同一目标命中', $planCacheKey !== null
    && ai_cache_set($planCacheKey, json_encode(['steps' => [['tool' => 'search_assets', 'args' => [], 'label' => '检索素材']]], JSON_UNESCAPED_UNICODE))
    && ai_cache_get($planCacheKey) !== null);
if ($planCacheKey !== null) @unlink(ai_cache_path($planCacheKey));
check('agent_run 复用规划缓存并回传命中标记', str_contains($agentRunCode, "ai_cache_make_key('agent_plan'")
    && str_contains($agentRunCode, 'ai_cache_get') && str_contains($agentRunCode, 'ai_cache_set')
    && str_contains($agentRunCode, "'plan_cache_hit'"));

$budgetCode = (string)file_get_contents(__DIR__ . '/../api/agent/budget_lib.php');
$migrateCode = (string)file_get_contents(__DIR__ . '/agent_runs_migrate.php');
check('迁移新增降级原因与规划缓存标记', is_file(__DIR__ . '/../sql/2026_11_17_agent_fallback_reason.sql')
    && str_contains($migrateCode, '2026_11_17_agent_fallback_reason.sql')
    && $pdo->query("SHOW COLUMNS FROM agent_runs LIKE 'fallback_reason'")->fetch() !== false
    && $pdo->query("SHOW COLUMNS FROM agent_runs LIKE 'plan_cache_hit'")->fetch() !== false);
$reasons = ['no_keys', 'plan_parse_fail', 'timeout', 'cost_cap', 'answer_fail'];
$missingReasons = array_values(array_filter($reasons, static fn(string $r): bool => !str_contains($agentRunCode, "'{$r}'")));
check('五种降级原因均可归因', $missingReasons === [], implode(',', $missingReasons));
check('降级原因写入运行记录', str_contains($budgetCode, 'fallback_reason'));

try {
    $identTrace = ['user_id' => null, 'anon_key' => 'a:trace-' . bin2hex(random_bytes(6)), 'ip_hash' => ''];
    $traceId = agent_trace_start($pdo, $identTrace, 'front', '降级归因自测', [], true);
    $row = $pdo->query("SELECT fallback_reason, plan_cache_hit FROM agent_runs WHERE id = {$traceId}")->fetch();
    check('运行记录保存规划缓存命中', (int)($row['plan_cache_hit'] ?? 0) === 1, json_encode($row));
    agent_trace_finish($pdo, $traceId, 1, 1, 'limited', 0.01, 1200, 'cost_cap');
    $row = $pdo->query("SELECT fallback_reason FROM agent_runs WHERE id = {$traceId}")->fetch();
    check('运行记录保存降级原因', ($row['fallback_reason'] ?? '') === 'cost_cap', json_encode($row));
    $pdo->exec("DELETE FROM agent_runs WHERE id = {$traceId}");
} catch (Throwable $e) {
    check('降级归因落库', false, $e->getMessage());
}

$consoleReasonsCode = (string)file_get_contents(__DIR__ . '/../api/admin/agent_console.php');
check('控制台可按降级原因切片', str_contains($consoleReasonsCode, 'fallback_reasons')
    && str_contains($consoleReasonsCode, 'GROUP BY fallback_reason')
    && str_contains($consoleReasonsCode, 'plan_cache_hit'));

/* 14. 正文引用编号（Q7） */
check('引用编号工具函数存在', function_exists('agent_answer_cite_cleanup') && function_exists('agent_sources_numbered'));
check('越界引用编号被清理', agent_answer_cite_cleanup('结论见【1】与【9】。', 2) === '结论见【1】与。');
$numbered = agent_sources_numbered([
    ['kind' => 'artwork', 'id' => 3334, 'title' => '国风山水'],
    ['kind' => 'faq', 'title' => '许可说明', 'href' => '/faq/1'],
]);
check('来源清单按 sources 顺序编号', str_contains($numbered, '【1】') && str_contains($numbered, '国风山水')
    && str_contains($numbered, '【2】') && str_contains($numbered, '许可说明'));
check('回答提示词要求引用编号并传入来源清单', str_contains($agentRunCode, '【1】')
    && str_contains($agentRunCode, 'agent_sources_numbered')
    && str_contains($agentRunCode, 'agent_answer_llm($goal, $summaries, $keys, $sourceList)'));
$sourceListCode = (string)file_get_contents(__DIR__ . '/../frontend/src/components/AiSourceList.vue');
check('前端把【n】渲染为可点来源', str_contains($assistantViewCode, 'textSegments')
    && str_contains($assistantViewCode, 'bubble__cite') && str_contains($sourceListCode, 'idPrefix'));

/* 15. 后台「筒长」工具（全部只读） */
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

/* 12. 筒长运行时：观察者只读放行，但 CSRF 与额度刹车不放松 */
$adminRunCode = (string)file_get_contents(__DIR__ . '/../api/agent/admin_run.php');
check('筒长运行时显式放行观察者（sse_require_admin(true)）',
    str_contains($adminRunCode, 'sse_require_admin(true)'));
check('筒长运行时仍校验 CSRF', str_contains($adminRunCode, 'sse_verify_csrf()'));
check('筒长运行时仍走个人日额度刹车', str_contains($adminRunCode, 'agent_admin_budget_check('));

echo "\n通过 {$pass} 项，失败 {$fail} 项\n";
exit($fail === 0 ? 0 : 1);
