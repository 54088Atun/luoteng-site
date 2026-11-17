<?php
/**
 * api/admin/agent_console.php —— Agent 控制台（W8）
 *
 * GET ?days=7                 概览：运行量 / 成功率 / 平均步数 / 平均成本 / Top 工具 / 每日趋势 / 最近运行
 * GET ?action=run&id=123      单次运行回放：运行记录 + 每一步（工具 / 参数 / 结果 / 耗时）
 *
 * 读接口：require_backend()（观察者可查看），不做 CSRF；不返回任何密钥或用户隐私字段。
 * 数据来源：agent_runs / agent_steps（sql/2026_11_15_agent_runs.sql）。
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../agent/budget_lib.php';

require_backend();
$pdo = db();

$days = (int)($_GET['days'] ?? 7);
$days = min(90, max(1, $days));

/** ENUM 状态 → 中文 */
function agent_console_status_label(string $s): string
{
    $map = ['ok' => '成功', 'limited' => '降级', 'error' => '失败'];
    return $map[$s] ?? $s;
}

/* ------------------------------------------------------------------ */
/* 单次回放                                                            */
/* ------------------------------------------------------------------ */
if (($_GET['action'] ?? '') === 'run') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        json_error('缺少运行 id');
    }

    $stmt = $pdo->prepare(
        'SELECT r.id, r.user_id, r.agent, r.goal, r.plan_json, r.step_count, r.tool_calls,
                r.status, r.fallback_reason, r.plan_cache_hit, r.cost_yuan, r.duration_ms, r.created_at,
                COALESCE(u.nickname, u.username, "") AS user_name
         FROM agent_runs r
         LEFT JOIN users u ON u.id = r.user_id
         WHERE r.id = ? LIMIT 1'
    );
    $stmt->execute([$id]);
    $run = $stmt->fetch();
    if (!$run) {
        json_error('运行记录不存在', null, 404);
    }

    $plan = json_decode((string)($run['plan_json'] ?? 'null'), true);
    $stmt = $pdo->prepare(
        'SELECT step_no, tool, args_json, ok, summary, duration_ms, created_at
         FROM agent_steps WHERE run_id = ? ORDER BY step_no, id'
    );
    $stmt->execute([$id]);
    $steps = [];
    foreach ($stmt->fetchAll() as $s) {
        $args = json_decode((string)($s['args_json'] ?? 'null'), true);
        $steps[] = [
            'step_no'     => (int)$s['step_no'],
            'tool'        => (string)$s['tool'],
            'args'        => is_array($args) ? $args : [],
            'ok'          => (int)$s['ok'] === 1,
            'summary'     => (string)$s['summary'],
            'duration_ms' => (int)$s['duration_ms'],
            'created_at'  => (string)$s['created_at'],
        ];
    }

    json_success([
        'run' => [
            'id'           => (int)$run['id'],
            'user_id'      => $run['user_id'] === null ? null : (int)$run['user_id'],
            'user_name'    => (string)$run['user_name'],
            'agent'        => (string)$run['agent'],
            'goal'         => (string)$run['goal'],
            'plan'         => is_array($plan) ? $plan : [],
            'step_count'   => (int)$run['step_count'],
            'tool_calls'   => (int)$run['tool_calls'],
            'status'       => (string)$run['status'],
            'status_label' => agent_console_status_label((string)$run['status']),
            'fallback_reason' => (string)($run['fallback_reason'] ?? ''),
            'plan_cache_hit'  => (int)($run['plan_cache_hit'] ?? 0) === 1,
            'cost_yuan'    => (float)$run['cost_yuan'],
            'duration_ms'  => (int)$run['duration_ms'],
            'created_at'   => (string)$run['created_at'],
        ],
        'steps' => $steps,
    ]);
}

/* ------------------------------------------------------------------ */
/* 概览                                                                */
/* ------------------------------------------------------------------ */

$stmt = $pdo->prepare(
    'SELECT COUNT(*) runs,
            COALESCE(SUM(status = \'ok\'), 0) ok,
            COALESCE(SUM(status = \'limited\'), 0) limited,
            COALESCE(SUM(status = \'error\'), 0) err,
            COALESCE(AVG(step_count), 0) avg_steps,
            COALESCE(AVG(cost_yuan), 0) avg_cost,
            COALESCE(SUM(cost_yuan), 0) total_cost,
            COALESCE(SUM(plan_cache_hit), 0) plan_cache_hits,
            COALESCE(SUM(tool_calls), 0) tool_calls
     FROM agent_runs
     WHERE created_at >= DATE_SUB(NOW(), INTERVAL ' . $days . ' DAY)'
);
$stmt->execute();
$t = $stmt->fetch() ?: [];

$runs = (int)($t['runs'] ?? 0);
$ok   = (int)($t['ok'] ?? 0);

$stmt = $pdo->prepare(
    'SELECT COUNT(*) runs, COALESCE(SUM(cost_yuan), 0) cost
     FROM agent_runs WHERE created_at >= CURDATE()'
);
$stmt->execute();
$today = $stmt->fetch() ?: ['runs' => 0, 'cost' => 0];

$stmt = $pdo->prepare(
    'SELECT agent, COUNT(*) c FROM agent_runs
     WHERE created_at >= DATE_SUB(NOW(), INTERVAL ' . $days . ' DAY)
     GROUP BY agent'
);
$stmt->execute();
$byAgent = [];
foreach ($stmt->fetchAll() as $r) {
    $byAgent[(string)$r['agent']] = (int)$r['c'];
}

$stmt = $pdo->prepare(
    'SELECT s.tool,
            COUNT(*) calls,
            COALESCE(SUM(s.ok = 1), 0) ok,
            ROUND(AVG(s.duration_ms)) avg_ms
     FROM agent_steps s
     JOIN agent_runs r ON r.id = s.run_id
     WHERE r.created_at >= DATE_SUB(NOW(), INTERVAL ' . $days . ' DAY)
     GROUP BY s.tool
     ORDER BY calls DESC, s.tool
     LIMIT 8'
);
$stmt->execute();
$topTools = [];
foreach ($stmt->fetchAll() as $r) {
    $calls = (int)$r['calls'];
    $toolOk = (int)$r['ok'];
    $topTools[] = [
        'tool'         => (string)$r['tool'],
        'calls'        => $calls,
        'ok'           => $toolOk,
        'fail'         => $calls - $toolOk,
        'success_rate' => $calls > 0 ? round($toolOk / $calls * 100, 1) : 0.0,
        'avg_ms'       => (int)($r['avg_ms'] ?? 0),
    ];
}

$trendDays = min($days, 14);
$stmt = $pdo->prepare(
    'SELECT DATE(created_at) d, COUNT(*) runs, COALESCE(SUM(cost_yuan), 0) cost
     FROM agent_runs
     WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL ' . ($trendDays - 1) . ' DAY)
     GROUP BY DATE(created_at) ORDER BY d'
);
$stmt->execute();
$trend = [];
foreach ($stmt->fetchAll() as $r) {
    $trend[] = [
        'date' => (string)$r['d'],
        'runs' => (int)$r['runs'],
        'cost' => round((float)$r['cost'], 4),
    ];
}

$stmt = $pdo->prepare(
    "SELECT ip_hash, COUNT(*) runs, COALESCE(SUM(cost_yuan), 0) cost
     FROM agent_runs
     WHERE agent = 'front' AND ip_hash <> '' AND created_at >= CURDATE()
     GROUP BY ip_hash
     ORDER BY runs DESC, cost DESC, ip_hash
     LIMIT 20"
);
$stmt->execute();
$ipDaily = [];
foreach ($stmt->fetchAll() as $r) {
    $ipDaily[] = [
        'ip_hash'     => substr((string)$r['ip_hash'], 0, 14),
        'runs'        => (int)$r['runs'],
        'cost'        => round((float)$r['cost'], 4),
        'run_limit'   => AGENT_IP_DAILY_RUNS,
        'cost_limit'  => AGENT_IP_DAILY_COST_YUAN,
    ];
}

$stmt = $pdo->prepare(
    "SELECT fallback_reason, COUNT(*) runs
     FROM agent_runs
     WHERE created_at >= DATE_SUB(NOW(), INTERVAL ' . $days . ' DAY) AND fallback_reason <> ''
     GROUP BY fallback_reason
     ORDER BY runs DESC, fallback_reason"
);
$stmt->execute();
$reasonLabels = [
    'no_keys'        => '未配置密钥',
    'plan_parse_fail' => '规划解析失败',
    'timeout'        => '耗时到上限',
    'cost_cap'       => '成本到上限',
    'answer_fail'    => '回答生成失败',
];
$fallbackReasons = [];
foreach ($stmt->fetchAll() as $r) {
    $reason = (string)$r['fallback_reason'];
    $fallbackReasons[] = [
        'reason' => $reason,
        'label'  => $reasonLabels[$reason] ?? $reason,
        'runs'   => (int)$r['runs'],
    ];
}

$stmt = $pdo->prepare(
    'SELECT r.id, r.user_id, r.agent, r.goal, r.status, r.step_count, r.tool_calls,
            r.cost_yuan, r.duration_ms, r.created_at,
            COALESCE(u.nickname, u.username, "") AS user_name
     FROM agent_runs r
     LEFT JOIN users u ON u.id = r.user_id
     ORDER BY r.id DESC LIMIT 20'
);
$stmt->execute();
$recent = [];
foreach ($stmt->fetchAll() as $r) {
    $recent[] = [
        'id'           => (int)$r['id'],
        'user_id'      => $r['user_id'] === null ? null : (int)$r['user_id'],
        'user_name'    => (string)$r['user_name'],
        'agent'        => (string)$r['agent'],
        'goal'         => (string)$r['goal'],
        'status'       => (string)$r['status'],
        'status_label' => agent_console_status_label((string)$r['status']),
        'step_count'   => (int)$r['step_count'],
        'tool_calls'   => (int)$r['tool_calls'],
        'cost_yuan'    => (float)$r['cost_yuan'],
        'duration_ms'  => (int)$r['duration_ms'],
        'created_at'   => (string)$r['created_at'],
    ];
}

json_success([
    'window' => ['days' => $days, 'trend_days' => $trendDays],
    'totals' => [
        'runs'         => $runs,
        'ok'           => $ok,
        'limited'      => (int)($t['limited'] ?? 0),
        'error'        => (int)($t['err'] ?? 0),
        'success_rate' => $runs > 0 ? round($ok / $runs * 100, 1) : 0.0,
        'avg_steps'    => round((float)($t['avg_steps'] ?? 0), 2),
        'avg_cost'     => round((float)($t['avg_cost'] ?? 0), 4),
        'total_cost'   => round((float)($t['total_cost'] ?? 0), 4),
        'plan_cache_hits' => (int)($t['plan_cache_hits'] ?? 0),
        'tool_calls'   => (int)($t['tool_calls'] ?? 0),
        'front'        => $byAgent['front'] ?? 0,
        'admin'        => $byAgent['admin'] ?? 0,
    ],
    'today'     => ['runs' => (int)$today['runs'], 'cost' => round((float)$today['cost'], 4)],
    'top_tools' => $topTools,
    'trend'     => $trend,
    'ip_daily'  => $ipDaily,
    'fallback_reasons' => $fallbackReasons,
    'recent'    => $recent,
]);
