<?php
/**
 * AI 供应商路由与降级（P0-1）
 *
 * 职责边界：
 *   - 只维护「候选链解析 + 连续失败计数/熔断 + 状态持久化」；
 *   - 不直接发 SSE 帧、不新增事件名、不替代 sse_upstream_round()；
 *   - 实际的上游调用仍由各自端点负责，以保持 sse_stream_selftest.php 的精确字面量断言。
 */
if (!function_exists('sse_upstream_round')) {
    require_once __DIR__ . '/sse_stream_lib.php';
}

/** 已知 OpenAI 兼容端点的默认配置（可被 ai-keys.local.php 覆盖） */
const AI_PROVIDER_PRESETS = [
    'deepseek' => [
        'endpoint' => 'https://api.deepseek.com/chat/completions',
        'model'    => 'deepseek-chat',
    ],
    'zhipu' => [
        'endpoint' => 'https://open.bigmodel.cn/api/paas/v4/chat/completions',
        'model'    => 'glm-4',
    ],
    'qwen' => [
        'endpoint' => 'https://dashscope.aliyuncs.com/compatible-mode/v1/chat/completions',
        'model'    => 'qwen-plus',
    ],
];

/**
 * 解析候选链。
 *
 * @param array       $keys      ai-keys.local.php 返回的数组
 * @param string|null $requested 显式指定的 provider；null/auto 时使用 default
 * @return list<string> 候选 provider 名称，主供应商在前、去重
 */
function ai_provider_chain(array $keys, ?string $requested = null): array {
    $primary = $requested ?: ($keys['default'] ?? 'deepseek');
    $primary = strtolower((string)$primary);
    $chain   = [$primary];

    $fallbacks = $keys['failover']['providers'] ?? [];
    foreach ($fallbacks as $p) {
        $p = strtolower((string)$p);
        if ($p === '' || $p === $primary || in_array($p, $chain, true)) {
            continue;
        }
        $chain[] = $p;
    }

    return $chain;
}

/**
 * 熔断状态文件路径。
 * 复用 ai_cache_lib.php 的命名空间思路：用 DB_NAME 的 md5 隔离不同项目/环境。
 */
function ai_provider_state_path(): string {
    $ns = defined('DB_NAME') ? DB_NAME : 'luoteng';
    return sys_get_temp_dir() . '/ai_provider_state_' . md5($ns) . '.json';
}

function ai_provider_state_load(): array {
    $f = ai_provider_state_path();
    if (!file_exists($f)) {
        return [];
    }
    $raw = @file_get_contents($f);
    if ($raw === false) {
        return [];
    }
    $state = json_decode($raw, true);
    return is_array($state) ? $state : [];
}

function ai_provider_state_save(array $state): void {
    $f = ai_provider_state_path();
    @file_put_contents($f, json_encode($state, JSON_UNESCAPED_UNICODE), LOCK_EX);
}

function ai_provider_consecutive_key(string $provider): string {
    return 'consecutive_fail_' . $provider;
}

/** 最近一次失败时间戳的键名，用于半开冷却判定 */
function ai_provider_last_fail_key(string $provider): string {
    return 'last_fail_at_' . $provider;
}

/** 熔断冷却窗口（秒）；<= 0 表示关闭自动恢复（计数达阈值后永久熔断） */
function ai_provider_cooldown(array $keys): int {
    return (int)($keys['failover']['cooldown'] ?? 60);
}

/**
 * 检查某供应商是否已被熔断。
 *
 * 语义（半开熔断 / half-open）：
 *   - 连续失败计数 >= threshold 且距最近一次失败不足 cooldown 秒 → 熔断（跳过该供应商）；
 *   - 冷却窗口过后放行**一次**探测：成功则计数清零复活，失败则重新计时。
 *     若没有这层冷却，被熔断的供应商永远不会再被选中，「主供应商恢复后自动回切」就无法实现。
 *   - cooldown <= 0 → 关闭自动恢复：计数达阈值后永久熔断（运维兜底开关）。
 *
 * @param array  $keys     ai-keys.local.php 返回的数组
 * @param string $provider 供应商名称
 */
function ai_provider_is_tripped(array $keys, string $provider): bool {
    $threshold = (int)($keys['failover']['threshold'] ?? 3);
    if ($threshold <= 0) {
        return false;
    }
    $state = ai_provider_state_load();
    $count = (int)($state[ai_provider_consecutive_key($provider)] ?? 0);
    if ($count < $threshold) {
        return false;
    }
    $cooldown = ai_provider_cooldown($keys);
    if ($cooldown <= 0) {
        return true; // 显式关闭自动恢复：达阈值后永久熔断，直到人工清理状态文件
    }
    $lastFail = (int)($state[ai_provider_last_fail_key($provider)] ?? 0);
    if ($lastFail <= 0) {
        return true; // 老版本状态文件无时间戳：保守视为仍熔断
    }
    return (time() - $lastFail) < $cooldown;
}

/**
 * 记录一次失败，连续失败计数 +1，并刷新最近失败时间（用于半开冷却）。
 */
function ai_provider_record_failure(string $provider): void {
    $state = ai_provider_state_load();
    $key = ai_provider_consecutive_key($provider);
    $state[$key] = (int)($state[$key] ?? 0) + 1;
    $state[ai_provider_last_fail_key($provider)] = time();
    ai_provider_state_save($state);
}

/**
 * 记录一次成功，清空该供应商的连续失败计数与冷却时间戳。
 */
function ai_provider_record_success(string $provider): void {
    $state = ai_provider_state_load();
    $key = ai_provider_consecutive_key($provider);
    $tkey = ai_provider_last_fail_key($provider);
    if (isset($state[$key]) || isset($state[$tkey])) {
        unset($state[$key], $state[$tkey]);
        ai_provider_state_save($state);
    }
}

/**
 * 合并 ai-keys.local.php 中的用户配置与预设默认值。
 *
 * @return array{endpoint:string,apiKey:string,model:string,sslVerify?:bool}
 */
function ai_provider_cfg(array $keys, string $provider): array {
    $cfg = $keys[$provider] ?? [];
    if (isset(AI_PROVIDER_PRESETS[$provider])) {
        $cfg = array_merge(AI_PROVIDER_PRESETS[$provider], $cfg);
    }
    return $cfg;
}

/**
 * 取出候选链中第一个已配置且未被熔断的 provider。
 * 用于那些需要提前向用户报「未配置」错误的端点。
 *
 * @return string|null
 */
function ai_provider_first_available(array $keys, ?string $requested = null): ?string {
    foreach (ai_provider_chain($keys, $requested) as $provider) {
        if (empty($keys[$provider]['apiKey'])) {
            continue;
        }
        if (ai_provider_is_tripped($keys, $provider)) {
            continue;
        }
        return $provider;
    }
    return null;
}
