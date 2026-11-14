<?php
/**
 * api/agent/admin_run.php —— 后台运营 Agent「筒长」运行时（W8）
 *
 * POST JSON: { "goal": "看看近 7 天素材库概况，并列出许可缺失的素材" }
 * 响应：SSE（text/event-stream），帧集合与前台 agent_run 一致：
 *   meta / thinking / plan / tool_call / observation / ui / delta / error / done
 *
 * 与前台 agent_run 的差别：
 *   1. 仅 admin / super_admin（观察者也不放行：AI 调用有成本）；
 *   2. 走后台模块权限 `agent`（config.php 的 ADMIN_MODULES / current_admin_module）；
 *   3. 额度按 agent='admin' 统计，100 次/日；
 *   4. 工具来自 api/agent/admin_tools.php，全部只读（不含采集 / 批量打标）。
 *
 * ---- 四道刹车 ----
 *   步数 ≤4、后台额度 100 次/日、单步 30s / 整轮 90s、单轮成本 ≤¥0.05。
 *   超时/超成本降级为「只给已取到的数据」，done.fallback=true。
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../ai_usage_lib.php';
require_once __DIR__ . '/../ai_guard_lib.php';
require_once __DIR__ . '/../ai_agent_lib.php';
require_once __DIR__ . '/../sse_stream_lib.php';
require_once __DIR__ . '/budget_lib.php';
require_once __DIR__ . '/admin_tools.php';

sse_boot();

const ADMIN_AGENT_RATE_PER_MIN = 4;
const ADMIN_AGENT_ANSWER_TIMEOUT = 25;

function admin_agent_planner_prompt(): string
{
    return <<<TXT
你是素材站后台运营 Agent「筒长」的规划器。把管理员目标拆成最多 4 步只读工具调用。

可用工具：
- asset_stats(days)：素材总量 / 公开量 / 可商用 / 近 N 天新增 / 许可与来源分布 / 待审投稿。
- audit_batch(issue, limit)：只读初筛。issue=missing_author/missing_source/license_risk/all；limit 最多 50。
- weekly_report(days)：运营周报数据底稿（采集 / 投稿 / 导出 / Agent 成本 / 知识库）。
- search_assets_admin(q, status, kind, license, limit)：后台检索素材，可含未公开状态。

规则：
1. 只输出 JSON：{"steps":[{"tool":"asset_stats","args":{...},"label":"不超过 12 字的动作说明"}]}
2. 最多 4 步；能一步完成就不要拆。数据类问题优先 asset_stats / weekly_report。
3. q 只放核心名词，不要把整句问题或「看看/统计/怎么样」写进 q。
4. 只调用上述工具；不要输出采集、批量打标、删除等写操作，也不要建议直接执行。
5. 不得输出额外解释。
TXT;
}

function admin_agent_answer_prompt(): string
{
    return <<<TXT
你是素材站后台运营 Agent「筒长」。只能依据下面提供的工具数据回答，不要编造数字或结论。

要求：
1. 只输出 JSON：{"answer":"给管理员看的正文"}
2. 正文 150–350 字：先给结论，再列 3–6 条关键数据，最后给最多 3 条「建议动作」。
3. 建议动作只能写「建议人工处理/建议补充/建议复核」，并明确说明 Agent 不会自动执行。
4. 许可只陈述条款事实，不给法律结论；数据缺失时直接说「当前数据未覆盖」。
5. 只能使用工具摘要里出现过的数字与分类，不得自行推算、估算或补充未出现的数字（例如「许可不明 N 条」）。
6. 不输出 Markdown 表格，不输出链接以外的 HTML。
TXT;
}

/* ================================================================== */
/* 0. 请求校验与额度                                                   */
/* ================================================================== */

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    sse_fail('method_not_allowed', '请用 POST 调用');
    exit;
}

// 观察者不进入 Agent 运行时（有成本）；模块权限由 current_admin_module 的 agent 映射把关
if (!sse_require_admin(false)) {
    exit;
}
if (!sse_verify_csrf()) {
    exit;
}

$pdo = db();
$identity = agent_identity();
// 会话读写都在上面完成；尽早释放 session 锁，避免另一标签页的后台请求被这段流阻塞
session_write_close();

if (!sse_ratelimit_guard('admin_agent_run', ADMIN_AGENT_RATE_PER_MIN, 60, '筒长请求')) {
    exit;
}

$body = get_post();
$goal = trim((string)($body['goal'] ?? ''));
if (mb_strlen($goal, 'UTF-8') < 2) {
    sse_fail('bad_request', '请说说你想看什么');
    exit;
}
if (mb_strlen($goal, 'UTF-8') > 300) {
    $goal = mb_substr($goal, 0, 300, 'UTF-8');
}

$startedAt = microtime(true);
$startedMs = ai_usage_now_ms();

try {
    $budget = agent_admin_budget_check($pdo, $identity);
} catch (Throwable $e) {
    error_log('[ADMIN_AGENT_BUDGET] ' . $e->getMessage());
    sse_fail('server_error', '筒长暂时不可用，请稍后再试');
    exit;
}
if (!$budget['ok']) {
    sse_fail('quota_exceeded', '今天的筒长运行次数用完啦，明天再来', [
        'used'        => $budget['used'],
        'limit'       => $budget['limit'],
        'retry_after' => $budget['retry_after'],
    ]);
    exit;
}

sse_send('meta', [
    'stream' => true,
    'agent'  => 'admin',
    'used'   => $budget['used'],
    'limit'  => $budget['limit'],
]);

$runId     = 0;
$cost      = 0.0;
$stepNo    = 0;
$toolCalls = 0;
$status    = 'ok';
$refs      = [];
$blocks    = [];
$summaries = [];
$plan      = [];
$answerText = '';
$fallback  = false;

try {
    /* -------------------------------------------------------------- */
    /* 1. 规划                                                         */
    /* -------------------------------------------------------------- */
    sse_send('thinking', ['phase' => 'analyze', 'text' => '正在拆解运营目标…']);

    $keys = ai_agent_load_keys();
    if ($keys === null) {
        $plan = admin_plan_fallback($goal);
        $fallback = true;
        sse_send('thinking', ['phase' => 'analyze', 'text' => 'AI 暂未配置，按关键词规则取数']);
    } else {
        $planRes = admin_plan_llm($goal, $keys);
        $plan = $planRes['plan'] ?? admin_plan_fallback($goal);
        if ($planRes['plan'] === null) $fallback = true;
        $cost += $planRes['cost'];
    }

    if ($plan === []) {
        $plan = [['tool' => 'asset_stats', 'args' => ['days' => 7], 'label' => '读取素材概况']];
    }
    $plan = array_slice($plan, 0, AGENT_MAX_STEPS);

    sse_send('plan', ['steps' => array_map(static function (array $s, int $i): array {
        return ['id' => $i + 1, 'tool' => $s['tool'], 'label' => $s['label']];
    }, $plan, array_keys($plan))]);

    try {
        $runId = agent_trace_start($pdo, $identity, 'admin', $goal, $plan);
    } catch (Throwable $e) {
        error_log('[ADMIN_AGENT_TRACE] start 失败：' . $e->getMessage());
    }

    /* -------------------------------------------------------------- */
    /* 2. 逐步执行                                                     */
    /* -------------------------------------------------------------- */
    foreach ($plan as $i => $step) {
        if (agent_time_exceeded($startedAt)) {
            $status = 'limited';
            sse_send('thinking', ['phase' => 'tool', 'text' => '本次耗时到上限，先用已有数据回答']);
            break;
        }
        if (agent_cost_exceeded($cost)) {
            $status = 'limited';
            sse_send('thinking', ['phase' => 'tool', 'text' => '本次成本到上限，先用已有数据回答']);
            break;
        }

        $stepNo++;
        $tool  = (string)$step['tool'];
        $args  = is_array($step['args'] ?? null) ? $step['args'] : [];
        $label = (string)($step['label'] ?? admin_agent_tool_label($tool));

        sse_send('thinking', ['phase' => 'tool', 'text' => '正在' . $label . '…']);

        $t0 = ai_usage_now_ms();
        $result = admin_agent_tool_dispatch($tool, $args, $pdo);
        $ms = (int)round(ai_usage_now_ms() - $t0);
        $toolCalls++;

        sse_send('tool_call', [
            'name'  => $tool,
            'label' => $label,
            'ok'    => (bool)$result['ok'],
            'ms'    => $ms,
        ]);
        sse_send('observation', [
            'step_id' => $i + 1,
            'tool'    => $tool,
            'ok'      => (bool)$result['ok'],
            'summary' => mb_substr((string)$result['summary'], 0, 240, 'UTF-8'),
            'refs'    => $result['refs'],
        ]);

        if (!empty($result['ui']['blocks'])) {
            sse_send('ui', ['blocks' => $result['ui']['blocks']]);
            foreach ($result['ui']['blocks'] as $b) {
                $blocks[] = $b;
            }
        }
        foreach ($result['refs'] as $r) {
            $key = (string)($r['kind'] ?? '') . ':' . (string)($r['id'] ?? 0) . ':' . (string)($r['href'] ?? '');
            $refs[$key] = $r;
        }
        $summaries[] = '【' . $label . '】' . (string)$result['summary']
            . ($result['ok'] ? '' : '（未取到数据）');

        if ($runId > 0) {
            try {
                agent_trace_step($pdo, $runId, $i + 1, $tool, $args, (bool)$result['ok'], (string)$result['summary'], $ms);
            } catch (Throwable $e) {
                error_log('[ADMIN_AGENT_TRACE] step 失败：' . $e->getMessage());
            }
        }
    }

    /* -------------------------------------------------------------- */
    /* 3. 生成回答                                                     */
    /* -------------------------------------------------------------- */
    sse_send('thinking', ['phase' => 'answer', 'text' => '正在整理运营建议…']);

    if ($keys !== null && !agent_cost_exceeded($cost) && !agent_time_exceeded($startedAt) && $summaries !== []) {
        $ans = admin_answer_llm($goal, $summaries, $keys);
        $cost += $ans['cost'];
        $answerText = $ans['text'];
    }
    if ($answerText === '') {
        $fallback = true;
        $answerText = $summaries !== []
            ? ("本次取到的数据：\n" . implode("\n", $summaries) . "\n\n以上为只读统计，未自动执行任何写操作。")
            : '暂时没有取到数据，请换个说法再试。';
    }

    $chunks = preg_split('//u', $answerText, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $buf = '';
    foreach ($chunks as $ch) {
        $buf .= $ch;
        if (mb_strlen($buf, 'UTF-8') >= 60) {
            sse_send('delta', ['text' => $buf]);
            $buf = '';
        }
    }
    if ($buf !== '') {
        sse_send('delta', ['text' => $buf]);
    }

    $durationMs = (int)round(ai_usage_now_ms() - $startedMs);

    if ($runId > 0) {
        try {
            agent_trace_finish($pdo, $runId, $stepNo, $toolCalls, $status, $cost, $durationMs);
        } catch (Throwable $e) {
            error_log('[ADMIN_AGENT_TRACE] finish 失败：' . $e->getMessage());
        }
    }

    sse_send('done', [
        'ok'           => true,
        'fallback'     => $fallback,
        'run_id'       => $runId,
        'cost'         => round($cost, 4),
        'steps'        => $stepNo,
        'tool_calls'   => $toolCalls,
        'sources'      => array_values($refs),
        'ui'           => ['blocks' => $blocks],
        'ai_generated' => !$fallback,
    ]);
    sse_mark_closed();

    // 审计日志：不含工具返回正文，只记目标与消耗
    try {
        admin_log('agent_run', json_encode([
            'run_id' => $runId,
            'goal'   => mb_substr($goal, 0, 120, 'UTF-8'),
            'steps'  => $stepNo,
            'cost'   => round($cost, 4),
            'status' => $status,
        ], JSON_UNESCAPED_UNICODE));
    } catch (Throwable $e) {
        error_log('[ADMIN_AGENT_LOG] ' . $e->getMessage());
    }
} catch (Throwable $e) {
    error_log('[ADMIN_AGENT_RUN] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if ($runId > 0) {
        try {
            agent_trace_finish($pdo, $runId, $stepNo, $toolCalls, 'error', $cost, (int)round(ai_usage_now_ms() - $startedMs));
        } catch (Throwable $e2) {
            error_log('[ADMIN_AGENT_TRACE] error finish 失败：' . $e2->getMessage());
        }
    }
    sse_fail('server_error', '筒长暂时不可用，请稍后再试');
}

/* ================================================================== */
/* 规划与回答                                                          */
/* ================================================================== */

/**
 * @return array{plan:?array,cost:float}
 */
function admin_plan_llm(string $goal, array $keys): array
{
    $messages = [
        ['role' => 'system', 'content' => admin_agent_planner_prompt()],
        ['role' => 'user', 'content' => ai_guard_wrap($goal, '管理员目标')],
    ];

    try {
        $res = ai_agent_upstream_round($messages, [], true, $keys, AGENT_STEP_MAX_SECONDS - 5);
    } catch (Throwable $e) {
        admin_ai_usage_fail($goal, $e->getMessage());
        return ['plan' => null, 'cost' => 0.0];
    }

    [$pt, $rt] = ai_usage_extract_tokens($res['usage'] !== null ? ['usage' => $res['usage']] : null);
    $cost = agent_cost_estimate($pt, $rt, mb_strlen($goal, 'UTF-8') + 500, mb_strlen($res['text'], 'UTF-8'));

    ai_usage_record([
        'scene'         => 'agent_step',
        'provider'      => $res['provider'],
        'model'         => $res['model'],
        'prompt_chars'  => mb_strlen($goal, 'UTF-8'),
        'reply_chars'   => mb_strlen($res['text'], 'UTF-8'),
        'prompt_tokens' => $pt,
        'reply_tokens'  => $rt,
        'latency_ms'    => $res['latency_ms'],
        'ok'            => true,
        'err_code'      => '',
    ]);

    $data = admin_agent_json_decode($res['text']);
    if (!is_array($data) || !isset($data['steps']) || !is_array($data['steps'])) {
        return ['plan' => null, 'cost' => $cost];
    }

    $allowed = ['asset_stats', 'audit_batch', 'weekly_report', 'search_assets_admin'];
    $plan = [];
    foreach ($data['steps'] as $s) {
        if (!is_array($s)) continue;
        $tool = isset($s['tool']) && is_string($s['tool']) ? $s['tool'] : '';
        if (!in_array($tool, $allowed, true)) continue;
        $args  = (isset($s['args']) && is_array($s['args'])) ? $s['args'] : [];
        $label = isset($s['label']) && is_string($s['label']) ? mb_substr($s['label'], 0, 20, 'UTF-8') : admin_agent_tool_label($tool);
        $plan[] = ['tool' => $tool, 'args' => $args, 'label' => $label];
        if (count($plan) >= AGENT_MAX_STEPS) break;
    }

    return ['plan' => $plan !== [] ? $plan : null, 'cost' => $cost];
}

/** 规则回退规划：不依赖模型 */
function admin_plan_fallback(string $goal): array
{
    $g = mb_strtolower($goal, 'UTF-8');
    $days = 7;
    if (preg_match('/(\d{1,2})\s*天/u', $g, $m)) {
        $days = min(90, max(1, (int)$m[1]));
    }

    if (preg_match('/周报|报告|汇报|总结/u', $g)) {
        return [['tool' => 'weekly_report', 'args' => ['days' => $days], 'label' => '汇总运营周报']];
    }
    if (preg_match('/初筛|侵权|许可缺失|来源缺失|作者缺失|风险|audit/u', $g)) {
        return [['tool' => 'audit_batch', 'args' => ['issue' => 'all', 'limit' => 20], 'label' => '许可初筛']];
    }
    if (preg_match('/概况|统计|多少|总量|分布|情况/u', $g)) {
        return [['tool' => 'asset_stats', 'args' => ['days' => $days], 'label' => '读取素材概况']];
    }

    $kw = admin_goal_keywords($goal);
    $args = $kw !== '' ? ['q' => $kw] : ['status' => 'needs_review'];
    return [['tool' => 'search_assets_admin', 'args' => $args, 'label' => '检索素材']];
}

/** 去掉「帮我/看看/统计」等修饰词，保留核心名词 */
function admin_goal_keywords(string $goal): string
{
    $s = preg_replace('/\d+\s*天/u', ' ', $goal) ?? $goal;
    $s = preg_replace('/(帮我|请|看看|看一下|查一下|查|统计|素材库|素材|的|情况|怎么样)/u', ' ', $s) ?? $s;
    $s = trim(preg_replace('/\s+/u', ' ', $s) ?? $s);
    return mb_substr($s, 0, 40, 'UTF-8');
}

/**
 * @return array{text:string,cost:float}
 */
function admin_answer_llm(string $goal, array $summaries, array $keys): array
{
    $facts = implode("\n", $summaries);
    $messages = [
        ['role' => 'system', 'content' => admin_agent_answer_prompt()],
        ['role' => 'user', 'content' => ai_guard_wrap($goal, '管理员目标')],
        ['role' => 'user', 'content' => ai_guard_wrap($facts, '工具统计结果')],
    ];

    try {
        $res = ai_agent_upstream_round($messages, [], true, $keys, ADMIN_AGENT_ANSWER_TIMEOUT);
    } catch (Throwable $e) {
        admin_ai_usage_fail($facts, $e->getMessage());
        return ['text' => '', 'cost' => 0.0];
    }

    [$pt, $rt] = ai_usage_extract_tokens($res['usage'] !== null ? ['usage' => $res['usage']] : null);
    $cost = agent_cost_estimate($pt, $rt, mb_strlen($facts, 'UTF-8') + 700, mb_strlen($res['text'], 'UTF-8'));

    ai_usage_record([
        'scene'         => 'agent_step',
        'provider'      => $res['provider'],
        'model'         => $res['model'],
        'prompt_chars'  => mb_strlen($facts, 'UTF-8'),
        'reply_chars'   => mb_strlen($res['text'], 'UTF-8'),
        'prompt_tokens' => $pt,
        'reply_tokens'  => $rt,
        'latency_ms'    => $res['latency_ms'],
        'ok'            => true,
        'err_code'      => '',
    ]);

    $text = trim($res['text']);
    $data = admin_agent_json_decode($text);
    if (is_array($data) && isset($data['answer']) && is_string($data['answer'])) {
        $text = trim($data['answer']);
    }
    if ($text !== '' && !str_contains($text, '由 AI 生成')) {
        $text .= "\n\n（以上内容由 AI 生成，仅基于站内只读统计）";
    }
    return ['text' => $text, 'cost' => $cost];
}

/** 失败也记一条 usage，便于控制台看到失败率 */
function admin_ai_usage_fail(string $prompt, string $err): void
{
    ai_usage_record([
        'scene'        => 'agent_step',
        'provider'     => 'deepseek',
        'model'        => '',
        'prompt_chars' => mb_strlen($prompt, 'UTF-8'),
        'reply_chars'  => 0,
        'latency_ms'   => 0,
        'ok'           => false,
        'err_code'     => ai_usage_err_code($err),
    ]);
}

/** 容忍 ```json 围栏与前后多余字符 */
function admin_agent_json_decode(string $text): ?array
{
    $t = trim($text);
    if (str_starts_with($t, '```')) {
        $t = preg_replace('/^```[a-zA-Z]*\s*/', '', $t) ?? $t;
        $t = preg_replace('/\s*```$/', '', $t) ?? $t;
    }
    $data = json_decode($t, true);
    if (is_array($data)) return $data;

    $start = strpos($t, '{');
    $end   = strrpos($t, '}');
    if ($start !== false && $end !== false && $end > $start) {
        $data = json_decode(substr($t, $start, $end - $start + 1), true);
        if (is_array($data)) return $data;
    }
    return null;
}
