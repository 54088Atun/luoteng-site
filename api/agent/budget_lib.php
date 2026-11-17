<?php
/**
 * api/agent/budget_lib.php - Agent 四道刹车（W8）
 *
 * 阈值集中在这里，接口层只读常量，不在业务代码里散写数字：
 *   1. 步数   ≤ AGENT_MAX_STEPS（4 步），重划 ≤ 1 次（v1 不重划，直接按 4 步封顶）
 *   2. 额度   免费 AGENT_FREE_DAILY_RUNS（20 次/日），按「登录用户」或「匿名会话键」统计
 *   3. 超时   单步 AGENT_STEP_MAX_SECONDS（30s），整轮 AGENT_MAX_SECONDS（90s）
 *   4. 成本   单轮 AGENT_MAX_COST_YUAN（¥0.05），超限降级为只给检索结果
 *
 * 成本是估算值：优先用上游返回的 token 数，缺失时按「字符数 / 4」粗估 token。
 * 定价按 DeepSeek 公开价（输入 ¥1 / 百万 token，输出 ¥2 / 百万 token），
 * 只用于刹车判断与观测，不等同于账单。
 */

require_once __DIR__ . '/../billing_lib.php';

const AGENT_FREE_DAILY_RUNS   = 20;
/** 前台每 IP 每日硬上限：叠加在用户 / IP+UA 额度之外，防止轮换 UA 绕过 */
const AGENT_IP_DAILY_RUNS      = 60;
const AGENT_IP_DAILY_COST_YUAN = 0.3;
/** 后台「筒长」每日上限：运营用途，高于前台，但仍有刹车防止脚本刷 */
const AGENT_ADMIN_DAILY_RUNS  = 100;
const AGENT_MAX_STEPS         = 4;
const AGENT_MAX_SECONDS       = 90;
const AGENT_STEP_MAX_SECONDS  = 30;
const AGENT_MAX_COST_YUAN     = 0.05;
const AGENT_PRICE_INPUT_PER_M  = 1.0;
const AGENT_PRICE_OUTPUT_PER_M = 2.0;

/**
 * 匿名额度的身份键：真实客户端 IP + User-Agent 哈希。
 *
 * 为什么不用 session_id：
 *   不带 Cookie 的客户端（curl / 脚本）每次请求都会拿到新会话，按 session 统计
 *   等于「每次都是第一次」，额度形同虚设。IP+UA 无法靠丢 Cookie 绕过，
 *   代价是同一 NAT 后的多个访客共用额度——免费档 20 次/日可以接受。
 *   取 IP 一律走 client_ip()（CDN 回源后 REMOTE_ADDR 是边缘节点 IP）。
 */
function agent_anon_key(): string
{
    $ip = function_exists('client_ip') ? client_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    return 'a:' . substr(hash('sha256', $ip . '|' . $ua), 0, 40);
}

/** 每 IP 日额度键：只保留截断哈希，不保存原始 IP。 */
function agent_ip_hash(): string
{
    $ip = function_exists('client_ip') ? client_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
    return 'i:' . substr(hash('sha256', $ip), 0, 40);
}

/** 当前调用者身份：登录则按 uid，匿名则按 IP+UA 键；IP 哈希用于第二道日额度 */
function agent_identity(): array
{
    $uid = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
    return [
        'user_id'  => $uid > 0 ? $uid : null,
        'anon_key' => $uid > 0 ? '' : agent_anon_key(),
        'ip_hash'  => agent_ip_hash(),
    ];
}

/** 当日已用次数（按身份 + 端维度） */
function agent_runs_today(PDO $pdo, array $identity, string $agent = 'front'): int
{
    if (!empty($identity['user_id'])) {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM agent_runs WHERE user_id = ? AND agent = ? AND created_at >= CURDATE()'
        );
        $stmt->execute([(int)$identity['user_id'], $agent]);
        return (int)$stmt->fetchColumn();
    }
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM agent_runs WHERE anon_key = ? AND agent = ? AND created_at >= CURDATE()'
    );
    $stmt->execute([(string)($identity['anon_key'] ?? ''), $agent]);
    return (int)$stmt->fetchColumn();
}

/** 前台每 IP 当日累计次数与成本；空哈希不聚合，避免旧数据互相干扰。 */
function agent_ip_usage_today(PDO $pdo, string $ipHash): array
{
    if ($ipHash === '') {
        return ['runs' => 0, 'cost' => 0.0];
    }
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) runs, COALESCE(SUM(cost_yuan), 0) cost
         FROM agent_runs WHERE ip_hash = ? AND agent = 'front' AND created_at >= CURDATE()"
    );
    $stmt->execute([$ipHash]);
    $row = $stmt->fetch() ?: [];
    return ['runs' => (int)($row['runs'] ?? 0), 'cost' => (float)($row['cost'] ?? 0)];
}

/**
 * 额度刹车。登录用户按订阅套餐（plans.limits_json 的 agent_runs_per_day），
 * 匿名仍按 AGENT_FREE_DAILY_RUNS；表未迁移时 billing_agent_daily() 回落免费档。
 * 前台另叠加每 IP 每日 60 次 / ¥0.3，后台筒长不使用此函数。
 *
 * @return array{ok:bool,used:int,limit:int,retry_after:int,reason:string,ip_used:int,ip_limit:int,ip_cost:float,ip_cost_limit:float}
 */
function agent_budget_check(PDO $pdo, array $identity): array
{
    $used  = agent_runs_today($pdo, $identity);
    $limit = AGENT_FREE_DAILY_RUNS;
    if (!empty($identity['user_id'])) {
        try {
            $limit = billing_agent_daily($pdo, (int)$identity['user_id']);
        } catch (Throwable $e) {
            error_log('[AGENT_LIMIT] ' . $e->getMessage());
        }
    }

    $ipUsage = agent_ip_usage_today($pdo, (string)($identity['ip_hash'] ?? ''));
    $reason = '';
    if ($used >= $limit) {
        $reason = 'identity';
    } elseif ($ipUsage['runs'] >= AGENT_IP_DAILY_RUNS) {
        $reason = 'ip_runs';
    } elseif ($ipUsage['cost'] >= AGENT_IP_DAILY_COST_YUAN) {
        $reason = 'ip_cost';
    }

    $next = strtotime('tomorrow 00:00:00') - time();
    return [
        'ok'             => $reason === '',
        'used'           => $used,
        'limit'          => $limit,
        'retry_after'    => max(0, $next),
        'reason'         => $reason,
        'ip_used'        => $ipUsage['runs'],
        'ip_limit'       => AGENT_IP_DAILY_RUNS,
        'ip_cost'        => round($ipUsage['cost'], 4),
        'ip_cost_limit'  => AGENT_IP_DAILY_COST_YUAN,
    ];
}

/**
 * 后台「筒长」额度刹车：按管理员个人统计 agent='admin'，每日 100 次。
 * 观察者不会走到这里（agent_run 只允许 admin/super_admin）。
 *
 * @return array{ok:bool,used:int,limit:int,retry_after:int}
 */
function agent_admin_budget_check(PDO $pdo, array $identity): array
{
    $used = agent_runs_today($pdo, $identity, 'admin');
    $next = strtotime('tomorrow 00:00:00') - time();
    return [
        'ok'          => $used < AGENT_ADMIN_DAILY_RUNS,
        'used'        => $used,
        'limit'       => AGENT_ADMIN_DAILY_RUNS,
        'retry_after' => max(0, $next),
    ];
}

/** 单轮成本估算（元） */
function agent_cost_estimate(?int $promptTokens, ?int $replyTokens, int $promptChars = 0, int $replyChars = 0): float
{
    $pt = $promptTokens !== null ? max(0, $promptTokens) : (int)ceil($promptChars / 4);
    $rt = $replyTokens !== null ? max(0, $replyTokens) : (int)ceil($replyChars / 4);
    $cost = $pt / 1000000 * AGENT_PRICE_INPUT_PER_M + $rt / 1000000 * AGENT_PRICE_OUTPUT_PER_M;
    return round($cost, 6);
}

/** 成本刹车：超过上限就不再调模型，只给已取到的结果 */
function agent_cost_exceeded(float $cost): bool
{
    return $cost >= AGENT_MAX_COST_YUAN;
}

/** 整轮时间刹车 */
function agent_time_exceeded(float $startedAt): bool
{
    return (microtime(true) - $startedAt) >= AGENT_MAX_SECONDS;
}

/** 写运行记录，返回 run_id */
function agent_trace_start(PDO $pdo, array $identity, string $agent, string $goal, array $plan, bool $planCacheHit = false): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO agent_runs (user_id, anon_key, ip_hash, agent, goal, plan_json, plan_cache_hit) VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $identity['user_id'],
        (string)($identity['anon_key'] ?? ''),
        (string)($identity['ip_hash'] ?? ''),
        $agent,
        mb_substr($goal, 0, 500, 'UTF-8'),
        json_encode($plan, JSON_UNESCAPED_UNICODE),
        $planCacheHit ? 1 : 0,
    ]);
    return (int)$pdo->lastInsertId();
}

/** 写单步记录 */
function agent_trace_step(PDO $pdo, int $runId, int $stepNo, string $tool, array $args, bool $ok, string $summary, int $ms): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO agent_steps (run_id, step_no, tool, args_json, ok, summary, duration_ms) VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $runId, $stepNo, $tool,
        json_encode($args, JSON_UNESCAPED_UNICODE),
        $ok ? 1 : 0,
        mb_substr($summary, 0, 255, 'UTF-8'),
        $ms,
    ]);
}

/**
 * 收尾：补齐运行记录的汇总字段。
 *
 * @param string $fallbackReason 降级归因（no_keys/plan_parse_fail/timeout/cost_cap/answer_fail），空串表示未降级
 */
function agent_trace_finish(
    PDO $pdo,
    int $runId,
    int $steps,
    int $toolCalls,
    string $status,
    float $cost,
    int $durationMs,
    string $fallbackReason = ''
): void {
    $stmt = $pdo->prepare(
        'UPDATE agent_runs SET step_count = ?, tool_calls = ?, status = ?, cost_yuan = ?, duration_ms = ?, fallback_reason = ? WHERE id = ?'
    );
    $stmt->execute([$steps, $toolCalls, $status, round($cost, 4), $durationMs, $fallbackReason, $runId]);
}
