<?php
/**
 * api/agent/agent_run.php —— 前台「小筒」Agent 运行时（W8）
 *
 * POST JSON: { "goal": "帮我找 8 张国风背景图，要能商用，16:9",
 *              "history": [{"role":"user","content":"..."},{"role":"assistant","content":"..."}],
 *              "conversation_id": 123 }
 * history 可选：只取最近 2 轮、每条截断 150 字，仅用于规划阶段理解追问，
 * 不进入回答的事实来源（见 context_lib.php）。
 * conversation_id 可选：仅登录用户生效；传入则续写自己的会话，不传则新建。
 * 响应：SSE（text/event-stream）
 *
 * ---- 帧序列（W8 扩展，向后兼容） ----
 *   meta        {"stream":true,"agent":"front","used":int,"limit":int}
 *   thinking    {"phase":"analyze"|"tool"|"answer","text":string}
 *   plan        {"steps":[{"id":1,"tool":"search_assets","label":"检索素材"},...]}
 *   tool_call   {"name":string,"label":string,"ok":bool,"ms":int}
 *   observation {"step_id":int,"tool":string,"ok":bool,"summary":string,"refs":[...]}
 *   ui          {"blocks":[{"type":"asset_cards","title":string,"items":[...]}]}
 *   artifact    {"type":string,"id":int,"title":string}   —— v1 只读工具不产出，预留
 *   delta       {"text":string}
 *   error       {"code":string,"msg":string,...}
 *   done        {"ok":bool,"fallback":bool,"fallback_reason":string,"plan_cache_hit":bool,
 *                "run_id":int,"conversation_id":int,"cost":float,"steps":int,"tool_calls":int,
 *                "sources":[...],"ui":{...},"ai_generated":bool}
 *
 * ---- 四道刹车（阈值见 budget_lib.php） ----
 *   步数 ≤ 4、免费 20 次/日、单步 ≤ 30s / 整轮 ≤ 90s、单轮成本 ≤ ¥0.05。
 *   超限时不静默失败：额度超限发 error+done(quota_exceeded)，时间/成本超限
 *   降级为「只给已取到的工具结果」，done.fallback=true。
 *
 * ---- 安全 ----
 *   1. 只读工具白名单（search_assets / get_asset / check_license / search_kb），
 *      模型即使被诱导也调不到写操作。
 *   2. 工具返回内容经 ai_guard_wrap() 作为独立消息回灌，结构性隔离提示注入。
 *   3. 已登录请求校验 CSRF；匿名请求与客服端点同口径（无状态可写、仅消耗额度）。
 *   4. 上游原始报错只写错误码，不回显给访客（OWASP LLM07）。
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../ai_usage_lib.php';
require_once __DIR__ . '/../ai_guard_lib.php';
require_once __DIR__ . '/../ai_agent_lib.php';   // ai_agent_load_keys / ai_agent_upstream_round
require_once __DIR__ . '/../ai_cache_lib.php';   // 规划结果短缓存（Q5）
require_once __DIR__ . '/../sse_stream_lib.php';
require_once __DIR__ . '/budget_lib.php';
require_once __DIR__ . '/tool_registry.php';
require_once __DIR__ . '/context_lib.php';
require_once __DIR__ . '/conversation_lib.php';

sse_boot();

/** 本端点每分钟最多几次（防刷；与每日额度是两层） */
const AGENT_RATE_PER_MIN = 8;

/** 单轮答案生成的上游超时秒数（须小于 AGENT_STEP_MAX_SECONDS 余量） */
const AGENT_ANSWER_TIMEOUT = 25;

/** 规划阶段的系统提示词 */
function agent_planner_prompt(): string
{
    return <<<TXT
你是素材站「小筒」的规划器。把用户目标拆成最多 4 步只读工具调用。

可用工具：
- search_assets(q, kind, license, commercial, ratio, limit)：检索素材。kind=photo/illustration/icon/texture/model/audio/video/other；commercial=1 表示只看可商用；ratio=16:9/4:3/1:1 等；limit 最多 12。
- get_asset(id)：按 id 取素材详情与许可卡。
- check_license(asset_id 或 license_code)：查许可条款事实（能否商用、是否需署名）。
- search_kb(q, topic)：检索知识库（topic=knowledge/tutorial/case/faq）。

规则：
1. 只输出 JSON：{"steps":[{"tool":"search_assets","args":{...},"label":"不超过 12 字的动作说明"}]}
2. 步骤按执行顺序排列，最多 4 步；能一步完成就不要拆成多步。
3. 用户要「可商用」时给 commercial=1；明确许可代码时给 license；提到比例时给 ratio；提到数量时给 limit。
4. q 只放用户点名的主题词（如「山脉」「图标」「城市」）。「可商用」「16:9」「8 张」「背景图」「配图」这类修饰词和用途词不要写进 q；没有主题词时 q 留空或不传。
5. 用户问某张图/某个 id，先 get_asset 再 check_license。
6. 用户问许可/规则/做法但没给素材时，用 search_kb；q 只放核心名词（如「许可」「署名」「图标」「采集」），不要放整句或「有什么区别」这类问法。
7. 不得输出额外解释，不得建议调用列表外的工具。
8. 若提供了「历史对话」，它只用于理解指代与追问（例如「换成 4:3」「再来几张」）；
   当前目标里的条件优先于历史，历史中出现过的素材编号/许可结论不得当作事实。
9. 主动选择能直接回答问题的工具，不要因为问题带有「说明」「类型」等词就只查知识库。用户问「有哪些素材 / 素材类型 / 分类 / 格式」时，至少规划一次 search_assets，q 留空；可再用不同角度的互补检索完善答案，不要把「素材类型说明」当成唯一检索词。
10. 宽泛问题可用最多 4 步分别查素材事实、许可事实与知识说明，但每一步都要提供新信息，避免重复同义查询。
TXT;
}

/** 答案生成的系统提示词 */
function agent_answer_prompt(): string
{
    return <<<TXT
你是素材站「小筒」。只能依据下面提供的工具检索结果回答，不要编造素材、数值或许可结论；同时要充分利用已有结果主动归纳，不能把一次检索无结果当作无法回答。

要求：
1. 只输出 JSON：{"answer":"给用户看的正文"}
2. 正文先直接回答，再按问题复杂度自然组织，通常 80–320 字；简单问题不必机械凑固定条数，复杂问题可列 2–6 个有信息量的要点。
3. 许可只陈述条款事实（可商用/需署名/署名文本/能否下载），不给法律意见；商业风险场景提示「建议咨询专业人士」。
4. 先综合所有工具结果，给出当前能够确认的最大程度答案。某次检索「没有命中 / 没有覆盖」只代表这条路径没有结果，不得据此结束回答，也不得推断整个素材库没有；其他结果里有可回答的内容时必须先回答。
5. 信息不全时先给已确认的部分，再指出具体缺口和一种最有助于补全答案的查证方向，可采用「已确认……；尚未确认……」的结构。不要只说不知道或无法回答，也不要把建议下一步当成正文主体。
6. 可以对工具结果计数、去重、归纳、比较和做直接计算；派生事实必须能由结果直接推出，检索样本不得冒充全站总量。工具未提供的具体数值、分类与许可结论仍不得编造。
7. 工具结果已经给出「素材 #编号 + 标题」时，按同一条素材回答；不要声称编号不一致、找不到记录或把标题当成另一条素材。
8. 若提供了「候选来源清单」，正文引用某条素材/公告时在句末用【1】【2】标注它在该清单中的编号；
   编号只能取自清单，不得编造，也不要给清单外的内容编号。
9. 不要输出 Markdown 表格，不要输出链接以外的 HTML。
TXT;
}

/* ================================================================== */
/* 0. 请求校验与额度                                                   */
/* ================================================================== */

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    sse_fail('method_not_allowed', '请用 POST 调用');
    exit;
}

// 已登录才校验 CSRF：匿名请求与 chatbot_stream 同口径（无用户态可被跨站改写）
if (!empty($_SESSION['user_id']) && !sse_verify_csrf()) {
    exit;
}

if (!sse_ratelimit_guard('agent_run', AGENT_RATE_PER_MIN, 60, '助手请求')) {
    exit;
}

$body = get_post();
$goal = trim((string)($body['goal'] ?? ''));
$history = agent_history_sanitize($body['history'] ?? null);
if (mb_strlen($goal, 'UTF-8') < 2) {
    sse_fail('bad_request', '请说说你想找什么');
    exit;
}
if (mb_strlen($goal, 'UTF-8') > 300) {
    $goal = mb_substr($goal, 0, 300, 'UTF-8');
}

$pdo = db();
$identity = agent_identity();
$startedAt = microtime(true);
$startedMs = ai_usage_now_ms();

// 会话历史仅登录用户可用：越权或已删除的 id 一律当作新会话，不向调用方泄露存在性
$conversationId = (int)($body['conversation_id'] ?? 0);
if ($conversationId > 0
    && (empty($identity['user_id']) || !agent_conversation_owned($pdo, (int)$identity['user_id'], $conversationId))) {
    $conversationId = 0;
}

try {
    $budget = agent_budget_check($pdo, $identity);
} catch (Throwable $e) {
    // agent_runs 未迁移或数据库抖动：不要让 PDO 异常逃逸成半截 JSON 流
    error_log('[AGENT_BUDGET] ' . $e->getMessage());
    sse_fail('server_error', '助手暂时不可用，请稍后再试');
    exit;
}
if (!$budget['ok']) {
    $ipLimited = in_array($budget['reason'], ['ip_runs', 'ip_cost'], true);
    sse_fail('quota_exceeded', $ipLimited ? '今天当前网络的助手用量已到上限，明天再来' : '今天的免费助手次数用完啦，明天再来或升级订阅', [
        'used'          => $budget['used'],
        'limit'         => $budget['limit'],
        'retry_after'   => $budget['retry_after'],
        'reason'        => $budget['reason'],
        'ip_used'       => $budget['ip_used'],
        'ip_limit'      => $budget['ip_limit'],
        'ip_cost'       => $budget['ip_cost'],
        'ip_cost_limit' => $budget['ip_cost_limit'],
        'upgrade'       => !$ipLimited,
    ]);
    exit;
}

sse_send('meta', [
    'stream'  => true,
    'agent'   => 'front',
    'used'    => $budget['used'],
    'limit'   => $budget['limit'],
]);

$runId    = 0;
$cost     = 0.0;
$stepNo   = 0;
$toolCalls = 0;
$status   = 'ok';
$refs     = [];
$blocks   = [];
$summaries = [];
$plan     = [];
$answerText = '';
$fallback = false;
$stopped = false;
/** 降级归因（Q6）：no_keys / plan_parse_fail / timeout / cost_cap / answer_fail */
$fallbackReason = '';
/** 本轮规划是否命中缓存（Q5） */
$planCacheHit = false;

try {
    /* -------------------------------------------------------------- */
    /* 1. 规划（LLM JSON，失败回退关键词规则）                          */
    /* -------------------------------------------------------------- */
    sse_send('thinking', ['phase' => 'analyze', 'text' => '正在拆解目标…']);

    $keys = ai_agent_load_keys();
    $planningGoal = agent_goal_with_history($goal, $history);
    if ($keys === null) {
        $plan = agent_plan_fallback($planningGoal, $pdo);
        $fallback = true;
        $fallbackReason = 'no_keys';
        sse_send('thinking', ['phase' => 'analyze', 'text' => 'AI 暂未配置，按关键词规则检索']);
    } else {
        $planCacheKey = agent_plan_cache_key($planningGoal, $history);
        $cachedPlan = $planCacheKey !== null ? ai_cache_get($planCacheKey) : null;
        if ($cachedPlan !== null) {
            $cachedSteps = agent_json_decode($cachedPlan);
            $plan = agent_plan_normalize($cachedSteps['steps'] ?? null) ?? [];
            $planCacheHit = $plan !== [];
        }
        if (!$planCacheHit) {
            $planRes = agent_plan_llm($planningGoal, $keys, $history);
            $cost += $planRes['cost'];
            if ($planRes['plan'] === null) {
                $plan = agent_plan_fallback($planningGoal, $pdo);
                $fallback = true;
                $fallbackReason = 'plan_parse_fail';
            } else {
                $plan = $planRes['plan'];
                // 只缓存通过工具白名单校验的成功规划
                if ($planCacheKey !== null) {
                    ai_cache_set($planCacheKey, json_encode(['steps' => $plan], JSON_UNESCAPED_UNICODE));
                }
            }
        }
    }

    if ($plan === []) {
        $plan = [['tool' => 'search_kb', 'args' => ['q' => $goal], 'label' => '检索知识库']];
    }
    $plan = array_slice($plan, 0, AGENT_MAX_STEPS);

    sse_send('plan', ['steps' => array_map(static function (array $s, int $i): array {
        return ['id' => $i + 1, 'tool' => $s['tool'], 'label' => $s['label']];
    }, $plan, array_keys($plan))]);

    // 运行记录：即使后面失败/降级也要留痕
    try {
        $runId = agent_trace_start($pdo, $identity, 'front', $goal, $plan, $planCacheHit);
    } catch (Throwable $e) {
        error_log('[AGENT_TRACE] start 失败：' . $e->getMessage());
    }

    /* -------------------------------------------------------------- */
    /* 2. 逐步执行（步数 / 超时 / 成本三道刹车在循环内生效）             */
    /* -------------------------------------------------------------- */
    foreach ($plan as $i => $step) {
        if (agent_client_disconnected()) {
            $status = 'limited';
            $fallback = true;
            $stopped = true;
            break;
        }
        if (agent_time_exceeded($startedAt)) {
            $status = 'limited';
            $fallback = true;
            if ($fallbackReason === '') $fallbackReason = 'timeout';
            sse_send('thinking', ['phase' => 'tool', 'text' => '本次耗时到上限，先用已有结果回答']);
            break;
        }
        if (agent_cost_exceeded($cost)) {
            $status = 'limited';
            $fallback = true;
            if ($fallbackReason === '') $fallbackReason = 'cost_cap';
            sse_send('thinking', ['phase' => 'tool', 'text' => '本次成本到上限，先用已有结果回答']);
            break;
        }

        $stepNo++;
        $tool = (string)$step['tool'];
        $args = is_array($step['args'] ?? null) ? $step['args'] : [];
        $label = (string)($step['label'] ?? agent_tool_label($tool));

        sse_send('thinking', ['phase' => 'tool', 'text' => '正在' . $label . '…']);

        $t0 = ai_usage_now_ms();
        $result = agent_tool_dispatch($tool, $args, $pdo);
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
            'summary' => mb_substr((string)$result['summary'], 0, 200, 'UTF-8'),
            'refs'    => $result['refs'],
        ]);

        if (!empty($result['ui']['blocks'])) {
            sse_send('ui', ['blocks' => $result['ui']['blocks']]);
            foreach ($result['ui']['blocks'] as $b) {
                $blocks[] = $b;
            }
        }
        // 同一个素材常被 get_asset 与 check_license 各引用一次，按 kind+id+href 去重
        foreach ($result['refs'] as $r) {
            $key = (string)($r['kind'] ?? '') . ':' . (string)($r['id'] ?? 0) . ':' . (string)($r['href'] ?? '');
            $refs[$key] = $r;
        }
        if ($result['ok']) {
            $summaries[] = '【' . $label . '】' . (string)$result['summary'];
        } else {
            $summaries[] = '【' . $label . '】' . (string)$result['summary'] . '（未取到结果）';
        }

        if ($runId > 0) {
            try {
                agent_trace_step($pdo, $runId, $i + 1, $tool, $args, (bool)$result['ok'], (string)$result['summary'], $ms);
            } catch (Throwable $e) {
                error_log('[AGENT_TRACE] step 失败：' . $e->getMessage());
            }
        }
    }

    /* -------------------------------------------------------------- */
    /* 3. 生成回答（停止后直接收尾，成本/时间不足时降级为工具结果摘要）    */
    /* -------------------------------------------------------------- */
    if (!$stopped && agent_client_disconnected()) {
        $status = 'limited';
        $fallback = true;
        $stopped = true;
    }

    // 来源列表按首次出现顺序去重后编号，回答与历史会话共用同一顺序
    $sourceList = array_values($refs);

    if (!$stopped) {
        sse_send('thinking', ['phase' => 'answer', 'text' => '正在整理结果…']);

        $answerText = '';
        $answerTried = false;
        if ($keys !== null && !agent_cost_exceeded($cost) && !agent_time_exceeded($startedAt) && !agent_client_disconnected() && $summaries !== []) {
            $answerTried = true;
            $ans = agent_answer_llm($goal, $summaries, $keys, $sourceList);
            $cost += $ans['cost'];
            $answerText = $ans['text'];
        }
        if ($answerText === '') {
            $fallback = true;
            if ($answerTried) {
                $fallbackReason = 'answer_fail';
            } elseif ($fallbackReason === '') {
                if (agent_time_exceeded($startedAt)) {
                    $fallbackReason = 'timeout';
                } elseif (agent_cost_exceeded($cost)) {
                    $fallbackReason = 'cost_cap';
                }
            }
            $answerText = $summaries !== []
                ? ("本次结果如下：\n" . implode("\n", $summaries) . "\n\n如需更完整的建议，请稍后再试。")
                : '暂时没有查到相关内容，可以换个关键词试试。';
        }

        // 分片推 delta，前端按序累加即可获得流式观感
        $chunks = preg_split('//u', $answerText, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $buf = '';
        foreach ($chunks as $ch) {
            if (agent_client_disconnected()) {
                $status = 'limited';
                $fallback = true;
                $stopped = true;
                break;
            }
            $buf .= $ch;
            if (mb_strlen($buf, 'UTF-8') >= 60) {
                sse_send('delta', ['text' => $buf]);
                $buf = '';
            }
        }
        if (!$stopped && $buf !== '') {
            sse_send('delta', ['text' => $buf]);
        }
    }

    /* -------------------------------------------------------------- */
    /* 4. 收尾                                                         */
    /* -------------------------------------------------------------- */
    $durationMs = (int)round(ai_usage_now_ms() - $startedMs);

    try {
        agent_trace_finish($pdo, $runId, $stepNo, $toolCalls, $status, $cost, $durationMs, $fallbackReason);
    } catch (Throwable $e) {
        error_log('[AGENT_TRACE] finish 失败：' . $e->getMessage());
    }

    // 登录用户才保存会话历史；匿名与「中途停止」不落库，避免误导性的半轮记录
    if (!$stopped && $answerText !== '' && !empty($identity['user_id'])) {
        try {
            if ($conversationId <= 0) {
                $conversationId = agent_conversation_create($pdo, (int)$identity['user_id'], $goal);
            }
            agent_conversation_append_turn(
                $pdo,
                $conversationId,
                $goal,
                $answerText,
                $runId,
                $sourceList
            );
        } catch (Throwable $e) {
            error_log('[AGENT_CONVERSATION] ' . $e->getMessage());
        }
    }

    sse_send('done', [
        'ok'              => true,
        'fallback'        => $fallback,
        'fallback_reason' => $fallbackReason,
        'plan_cache_hit'  => $planCacheHit,
        'run_id'          => $runId,
        'conversation_id' => $conversationId,
        'cost'            => round($cost, 4),
        'steps'           => $stepNo,
        'tool_calls'      => $toolCalls,
        'sources'         => $sourceList,
        'ui'              => ['blocks' => $blocks],
        'ai_generated'    => !$fallback,
    ]);
    sse_mark_closed();
} catch (Throwable $e) {
    error_log('[AGENT_RUN] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if ($runId > 0) {
        try {
            agent_trace_finish($pdo, $runId, $stepNo, $toolCalls, 'error', $cost, (int)round(ai_usage_now_ms() - $startedMs));
        } catch (Throwable $e2) {
            error_log('[AGENT_TRACE] error finish 失败：' . $e2->getMessage());
        }
    }
    sse_fail('server_error', '助手暂时不可用，请稍后再试');
}

/* ================================================================== */
/* 规划与回答（纯函数，放在入口之后，避免影响前置校验的可读性）          */
/* ================================================================== */

/** ignore_user_abort(true) 不会自动终止业务代码，必须主动读取连接状态。 */
function agent_client_disconnected(): bool
{
    return connection_aborted() !== 0;
}

/**
 * LLM 规划：返回 plan=null 表示不可用/不可解析，由调用方回退规则。
 *
 * @return array{plan:?array,cost:float}
 */
function agent_plan_llm(string $goal, array $keys, array $history = []): array
{
    $messages = [['role' => 'system', 'content' => agent_planner_prompt()]];
    foreach ($history as $item) {
        $messages[] = [
            'role'    => (string)$item['role'],
            'content' => ai_guard_wrap((string)$item['content'], '历史对话（仅用于理解追问）'),
        ];
    }
    $messages[] = ['role' => 'user', 'content' => ai_guard_wrap($goal, '用户目标')];

    try {
        $res = ai_agent_upstream_round($messages, [], true, $keys, AGENT_STEP_MAX_SECONDS - 5);
    } catch (Throwable $e) {
        ai_usage_record([
            'scene'        => 'agent_step',
            'provider'     => 'deepseek',
            'model'        => '',
            'prompt_chars' => strlen($goal),
            'reply_chars'  => 0,
            'latency_ms'   => 0,
            'ok'           => false,
            'err_code'     => ai_usage_err_code($e->getMessage()),
        ]);
        return ['plan' => null, 'cost' => 0.0];
    }

    [$pt, $rt] = ai_usage_extract_tokens($res['usage'] !== null ? ['usage' => $res['usage']] : null);

    $cost = agent_cost_estimate(
        $pt,
        $rt,
        mb_strlen($goal, 'UTF-8') + 400,
        mb_strlen($res['text'], 'UTF-8')
    );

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

    $data = agent_json_decode($res['text']);
    return ['plan' => agent_plan_normalize($data['steps'] ?? null), 'cost' => $cost];
}

/**
 * 校验并收敛规划步骤：只保留工具白名单内的步骤，最多 AGENT_MAX_STEPS 步。
 * 模型输出与缓存回放共用同一套校验，避免缓存绕过白名单。
 *
 * @param mixed $steps
 * @return array<int,array{tool:string,args:array,label:string}>|null
 */
function agent_plan_normalize($steps): ?array
{
    if (!is_array($steps)) {
        return null;
    }

    $allowed = ['search_assets', 'get_asset', 'check_license', 'search_kb'];
    $plan = [];
    foreach ($steps as $s) {
        if (!is_array($s)) continue;
        $tool = isset($s['tool']) && is_string($s['tool']) ? $s['tool'] : '';
        if (!in_array($tool, $allowed, true)) continue;
        $args = (isset($s['args']) && is_array($s['args'])) ? $s['args'] : [];
        $label = isset($s['label']) && is_string($s['label']) ? mb_substr($s['label'], 0, 20, 'UTF-8') : agent_tool_label($tool);
        $plan[] = ['tool' => $tool, 'args' => $args, 'label' => $label];
        if (count($plan) >= AGENT_MAX_STEPS) break;
    }

    return $plan !== [] ? $plan : null;
}

/**
 * 规划缓存键：同一目标 + 同一历史上下文复用同一份计划。
 * 归一化掉空白与大小写差异，避免同一问题两种写法各存一份。
 */
function agent_plan_cache_key(string $goal, array $history): ?string
{
    $ctx = $goal;
    foreach ($history as $item) {
        $ctx .= "\n" . (string)($item['role'] ?? '') . ':' . (string)($item['content'] ?? '');
    }
    $norm = preg_replace('/\s+/u', '', $ctx) ?? $ctx;
    $norm = mb_strtolower($norm, 'UTF-8');

    return ai_cache_make_key('agent_plan', 'deepseek', 0.0, $norm);
}

/**
 * 规则回退规划：不依赖模型，保证「AI 不可用也能给出检索结果」。
 * 只覆盖最常见的三类目标：找素材、查许可、查知识。
 */
function agent_plan_fallback(string $goal, ?PDO $pdo = null): array
{
    $g = mb_strtolower($goal, 'UTF-8');

    // 1) 问许可（「能商用吗」「怎么署名」「印在包装上」）
    $licenseAsk = preg_match('/许可|授权|商用|版权|署名|cc0|cc by|能不能用|能印|包装|商标/u', $g) === 1;
    $assetId = 0;
    if (preg_match('/(?:素材|作品|图片|图)?\s*[#＃]?(\d{2,})/u', $g, $m)) {
        $assetId = (int)$m[1];
    }
    if ($licenseAsk) {
        $plan = [];
        if ($assetId > 0) {
            $plan[] = ['tool' => 'get_asset', 'args' => ['id' => $assetId], 'label' => '读取素材详情'];
            $plan[] = ['tool' => 'check_license', 'args' => ['asset_id' => $assetId], 'label' => '核对许可'];
        }
        if (preg_match('/\b(cc0|pd|apache-2|by-sa|by-nc|by-nd|by)\b/u', $g, $m)) {
            $plan[] = ['tool' => 'check_license', 'args' => ['license_code' => $m[1]], 'label' => '核对许可'];
        }
        $plan[] = ['tool' => 'search_kb', 'args' => ['q' => '许可 商用 署名'], 'label' => '检索许可说明'];
        return array_slice($plan, 0, AGENT_MAX_STEPS);
    }

    // 2) 找素材（找图 / 背景 / 图标 / 素材）
    if (preg_match('/找|搜|素材|图|背景|插画|图标|icon|纹理|壁纸|海报|配图/u', $g) === 1) {
        $kw = agent_goal_keywords($goal);
        $args = $kw !== '' ? ['q' => $kw] : [];
        if (preg_match('/可商用|商用|能商用/u', $g)) {
            $args['commercial'] = 1;
        }
        if (preg_match('/cc0|公共领域/u', $g)) {
            $args['license'] = 'cc0';
        }
        foreach (agent_tool_ratios() as $key => $_) {
            if (str_contains($g, $key)) {
                $args['ratio'] = $key;
                break;
            }
        }
        if (preg_match('/(\d{1,2})\s*张/u', $g, $m)) {
            $args['limit'] = min(AGENT_TOOL_MAX_ITEMS, max(1, (int)$m[1]));
        }
        if (preg_match('/图标|icon/u', $g)) {
            $args['kind'] = 'icon';
        } elseif (preg_match('/插画/u', $g)) {
            $args['kind'] = 'illustration';
        }

        $plan = [['tool' => 'search_assets', 'args' => $args, 'label' => '检索素材']];

        // 素材库靠关键词常会空；补一次知识库，让回答有「怎么找」的落地建议
        if (preg_match('/怎么|如何|要求|规范/u', $g)) {
            $plan[] = ['tool' => 'search_kb', 'args' => ['q' => agent_goal_keywords($goal)], 'label' => '检索知识库'];
        }
        return $plan;
    }

    // 3) 其他一律查知识库
    return [['tool' => 'search_kb', 'args' => ['q' => agent_goal_keywords($goal)], 'label' => '检索知识库']];
}

/**
 * LLM 回答：只依据工具摘要，返回纯文本（解析失败时原样使用）。
 *
 * @return array{text:string,cost:float}
 */
function agent_answer_llm(string $goal, array $summaries, array $keys, array $sources = []): array
{
    $facts = implode("\n", $summaries);
    $messages = [
        ['role' => 'system', 'content' => agent_answer_prompt()],
        ['role' => 'user', 'content' => ai_guard_wrap($goal, '用户目标')],
        ['role' => 'user', 'content' => ai_guard_wrap($facts, '工具检索结果')],
    ];
    $numbered = agent_sources_numbered($sources);
    if ($numbered !== '') {
        $messages[] = ['role' => 'user', 'content' => ai_guard_wrap($numbered, '候选来源清单（引用编号以此为准）')];
    }

    try {
        $res = ai_agent_upstream_round($messages, [], true, $keys, AGENT_ANSWER_TIMEOUT);
    } catch (Throwable $e) {
        ai_usage_record([
            'scene'        => 'agent_step',
            'provider'     => 'deepseek',
            'model'        => '',
            'prompt_chars' => mb_strlen($facts, 'UTF-8'),
            'reply_chars'  => 0,
            'latency_ms'   => 0,
            'ok'           => false,
            'err_code'     => ai_usage_err_code($e->getMessage()),
        ]);
        return ['text' => '', 'cost' => 0.0];
    }

    [$pt, $rt] = ai_usage_extract_tokens($res['usage'] !== null ? ['usage' => $res['usage']] : null);
    $cost = agent_cost_estimate($pt, $rt, mb_strlen($facts, 'UTF-8') + 600, mb_strlen($res['text'], 'UTF-8'));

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
    $data = agent_json_decode($text);
    if (is_array($data) && isset($data['answer']) && is_string($data['answer'])) {
        $text = trim($data['answer']);
    }
    // 越界引用编号会让前端点到空处，返回前按 sources 实际条数清掉
    $text = agent_answer_cite_cleanup($text, count($sources));
    if ($text !== '' && !str_contains($text, '由 AI 生成')) {
        $text .= "\n\n（以上内容由 AI 生成，许可条款以官方原文为准）";
    }
    return ['text' => $text, 'cost' => $cost];
}

/**
 * 解析模型返回的 JSON：容忍 ```json 围栏与前后多余字符。
 */
function agent_json_decode(string $text): ?array
{
    $t = trim($text);
    if (str_starts_with($t, '```')) {
        $t = preg_replace('/^```[a-zA-Z]*\s*/', '', $t) ?? $t;
        $t = preg_replace('/\s*```$/', '', $t) ?? $t;
    }
    $data = json_decode($t, true);
    if (is_array($data)) {
        return $data;
    }
    // 兜底：截取第一个 { 到最后一个 }
    $start = strpos($t, '{');
    $end   = strrpos($t, '}');
    if ($start !== false && $end !== false && $end > $start) {
        $data = json_decode(substr($t, $start, $end - $start + 1), true);
        if (is_array($data)) {
            return $data;
        }
    }
    return null;
}
