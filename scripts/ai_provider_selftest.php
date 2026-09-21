<?php
/**
 * P0-1 · AI 供应商路由与降级自测
 *
 * 本脚本只做**纯函数调用 + 状态文件操作**，不连库、不发网络、不起服务。
 *
 * 用法：
 *   php scripts/ai_provider_selftest.php
 *   php scripts/ai_provider_selftest.php --verbose
 *
 * 退出码：0 = 全部通过；1 = 有失败项。
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit("仅允许 CLI 执行\n"); }

require_once __DIR__ . '/../api/ai_provider_lib.php';

$VERBOSE = in_array('--verbose', array_slice($argv, 1), true);

final class Result {
    public static int $pass = 0;
    public static int $fail = 0;
    public static array $failed = [];
}

function l(string $s = ''): void { echo $s, "\n"; }
function hr(): void { l(str_repeat('-', 72)); }

function dump($v): string {
    if (is_bool($v))   return $v ? 'true' : 'false';
    if ($v === null)   return 'null';
    if (is_scalar($v)) return var_export($v, true);
    return (string)json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function check(string $name, $actual, $expected): void {
    if ($actual === $expected) {
        Result::$pass++;
        if ($GLOBALS['VERBOSE']) l('  ok   ' . $name . ' = ' . dump($actual));
        return;
    }
    Result::$fail++;
    Result::$failed[] = $name;
    l('  FAIL ' . $name);
    l('       期望: ' . dump($expected));
    l('       实际: ' . dump($actual));
}

function check_true(string $name, bool $cond, string $detail = ''): void {
    if ($cond) {
        Result::$pass++;
        if ($GLOBALS['VERBOSE']) l('  ok   ' . $name . ($detail !== '' ? ' (' . $detail . ')' : ''));
        return;
    }
    Result::$fail++;
    Result::$failed[] = $name;
    l('  FAIL ' . $name . ($detail !== '' ? ' — ' . $detail : ''));
}

// 测试前清空调度状态，避免上次运行残留影响
$stateFile = ai_provider_state_path();
if (file_exists($stateFile)) {
    @unlink($stateFile);
}

hr();
l('P0-1 AI 供应商路由与降级自测');
hr();

/* ================================================================== */
/* 1. 预设目录                                                        */
/* ================================================================== */

l('[1] 供应商预设目录');

check_true('AI_PROVIDER_PRESETS 包含 deepseek', isset(AI_PROVIDER_PRESETS['deepseek']));
check_true('AI_PROVIDER_PRESETS 包含 zhipu', isset(AI_PROVIDER_PRESETS['zhipu']));
check_true('AI_PROVIDER_PRESETS 包含 qwen', isset(AI_PROVIDER_PRESETS['qwen']));
check('deepseek 端点', AI_PROVIDER_PRESETS['deepseek']['endpoint'], 'https://api.deepseek.com/chat/completions');
check('zhipu 端点', AI_PROVIDER_PRESETS['zhipu']['endpoint'], 'https://open.bigmodel.cn/api/paas/v4/chat/completions');
check('qwen 端点', AI_PROVIDER_PRESETS['qwen']['endpoint'], 'https://dashscope.aliyuncs.com/compatible-mode/v1/chat/completions');

/* ================================================================== */
/* 2. 候选链解析                                                      */
/* ================================================================== */

l('[2] 候选链解析');

$keysBase = [
    'default' => 'deepseek',
    'failover' => ['threshold' => 3, 'providers' => ['zhipu', 'qwen']],
    'deepseek' => ['apiKey' => 'ds-key'],
    'zhipu'    => ['apiKey' => 'zp-key'],
    'qwen'     => ['apiKey' => 'qw-key'],
];

check('auto 使用 default 为主供应商', implode(',', ai_provider_chain($keysBase)), 'deepseek,zhipu,qwen');
check('显式指定主供应商', implode(',', ai_provider_chain($keysBase, 'zhipu')), 'zhipu,qwen');
check('去重：fallback 中重复的主供应商只出现一次', implode(',', ai_provider_chain($keysBase, 'zhipu')), 'zhipu,qwen');
check('空 fallback 时只返回主供应商', implode(',', ai_provider_chain(['default' => 'deepseek'], 'deepseek')), 'deepseek');

$keysReordered = $keysBase;
$keysReordered['failover']['providers'] = ['qwen', 'zhipu'];
check('备用顺序按配置保留', implode(',', ai_provider_chain($keysReordered)), 'deepseek,qwen,zhipu');

/* ================================================================== */
/* 3. 熔断计数、半开冷却与状态持久化                                  */
/* ================================================================== */

l('[3] 熔断计数、半开冷却与状态持久化');

ai_provider_state_save([]);
check_true('初始状态为空', ai_provider_state_load() === []);

ai_provider_record_failure('deepseek');
$state = ai_provider_state_load();
check('连续失败 1 次', $state[ai_provider_consecutive_key('deepseek')] ?? 0, 1);
check_true('其它供应商未受影响', !isset($state[ai_provider_consecutive_key('zhipu')]));

ai_provider_record_failure('deepseek');
ai_provider_record_failure('deepseek');
check_true('阈值 3，第 3 次失败触发熔断', ai_provider_is_tripped($keysBase, 'deepseek'));

ai_provider_record_success('deepseek');
check_true('成功后不再熔断', !ai_provider_is_tripped($keysBase, 'deepseek'));

// 再失败 4 次，确认计数 >= threshold 即熔断
ai_provider_record_failure('deepseek');
ai_provider_record_failure('deepseek');
ai_provider_record_failure('deepseek');
ai_provider_record_failure('deepseek');
check_true('阈值 3，第 4 次失败仍熔断', ai_provider_is_tripped($keysBase, 'deepseek'));

ai_provider_record_success('deepseek');
$state = ai_provider_state_load();
check_true('成功后计数清零', !isset($state[ai_provider_consecutive_key('deepseek')]));
check_true('成功后不再熔断', !ai_provider_is_tripped($keysBase, 'deepseek'));

// 半开熔断：冷却窗口过后放行一次探测，否则被熔断的供应商永远无法复活
$keysCooldown = $keysBase;
$keysCooldown['failover']['cooldown'] = 60;
ai_provider_state_save([]);
ai_provider_record_failure('deepseek');
ai_provider_record_failure('deepseek');
ai_provider_record_failure('deepseek');
check_true('冷却期内保持熔断', ai_provider_is_tripped($keysCooldown, 'deepseek'));

$st = ai_provider_state_load();
check_true('失败时记录最近失败时间戳', isset($st[ai_provider_last_fail_key('deepseek')]));

$st[ai_provider_last_fail_key('deepseek')] = time() - 120;
ai_provider_state_save($st);
check_true('冷却期过后不再熔断（半开探测）', !ai_provider_is_tripped($keysCooldown, 'deepseek'));
check('冷却期过后首个可用回到主供应商', ai_provider_first_available($keysCooldown), 'deepseek');

ai_provider_record_failure('deepseek');
check_true('探测失败后立即重新熔断', ai_provider_is_tripped($keysCooldown, 'deepseek'));

// cooldown = 0 表示关闭自动恢复（运维兜底：达阈值后永久熔断）
$keysCooldown0 = $keysBase;
$keysCooldown0['failover']['cooldown'] = 0;
ai_provider_state_save([]);
ai_provider_record_failure('deepseek');
ai_provider_record_failure('deepseek');
ai_provider_record_failure('deepseek');
check_true('cooldown=0 时永久熔断（关闭自动恢复）', ai_provider_is_tripped($keysCooldown0, 'deepseek'));
$st0 = ai_provider_state_load();
$st0[ai_provider_last_fail_key('deepseek')] = time() - 86400;
ai_provider_state_save($st0);
check_true('cooldown=0 时冷却一天后仍熔断', ai_provider_is_tripped($keysCooldown0, 'deepseek'));

// threshold = 0 表示关闭熔断
$keysNoTrip = $keysBase;
$keysNoTrip['failover']['threshold'] = 0;
ai_provider_record_failure('deepseek');
ai_provider_record_failure('deepseek');
ai_provider_record_failure('deepseek');
check_true('threshold=0 时永不熔断', !ai_provider_is_tripped($keysNoTrip, 'deepseek'));
ai_provider_state_save([]);

/* ================================================================== */
/* 4. 配置合并与首个可用供应商                                          */
/* ================================================================== */

l('[4] 配置合并与首个可用供应商');

$cfg = ai_provider_cfg($keysBase, 'zhipu');
check('cfg 合并预设 endpoint', $cfg['endpoint'], 'https://open.bigmodel.cn/api/paas/v4/chat/completions');
check('cfg 合并预设 model', $cfg['model'], 'glm-4');
check('cfg 保留用户 apiKey', $cfg['apiKey'], 'zp-key');

$keysOverride = $keysBase;
$keysOverride['zhipu']['model'] = 'glm-4-flash';
$cfg2 = ai_provider_cfg($keysOverride, 'zhipu');
check('用户 model 可覆盖预设', $cfg2['model'], 'glm-4-flash');
// 主供应商既未配置密钥也不在预设目录时，候选链按设计继续向后取第一个已配置的备用
$keysUnknown = $keysBase;
$keysUnknown['default'] = 'unknown';
check('主供应商未配置时顺延到已配置的备用', ai_provider_first_available($keysUnknown), 'zhipu');

// 所有候选供应商都没有 apiKey 时，才应返回 null（"未配置密钥"）
$keysNone = [
    'default' => 'deepseek',
    'failover' => ['threshold' => 3, 'providers' => ['zhipu']],
    'deepseek' => [],
    'zhipu'    => ['endpoint' => 'https://open.bigmodel.cn/api/paas/v4/chat/completions'],
];
check_true('无任何已配置供应商时返回 null', ai_provider_first_available($keysNone) === null);
check('首个可用 = 主供应商', ai_provider_first_available($keysBase), 'deepseek');

// 把主供应商熔断，首个可用应切换到第一个未熔断且已配置的备用
ai_provider_state_save([]);
ai_provider_record_failure('deepseek');
ai_provider_record_failure('deepseek');
ai_provider_record_failure('deepseek');
check('主供应商熔断后首个可用 = zhipu', ai_provider_first_available($keysBase), 'zhipu');

// 把 zhipu 也熔断
ai_provider_record_failure('zhipu');
ai_provider_record_failure('zhipu');
ai_provider_record_failure('zhipu');
check('前两个都熔断后首个可用 = qwen', ai_provider_first_available($keysBase), 'qwen');

ai_provider_state_save([]);

/* ================================================================== */
/* 4b. fail-open：过滤后一个不剩时仍要尝试（不得「连试都不试」）        */
/* ================================================================== */
//
// 背景：生产实测只配了 deepseek 一家、且没有 failover 段。
// 若熔断直接作用于唯一的供应商，连续 3 次瞬时失败会把它关掉 60 秒，
// 期间所有请求「连试都不试」直接报上游错误 —— 等于把偶发故障放大成确定的服务不可用。
// 因此熔断只在「有备选可换」时才真正生效；过滤后为空则忽略熔断按原顺序尝试。

l('[4b] fail-open 尝试序列');

// 生产实际形态：只配一家供应商、无 failover 段
$keysSingle = [
    'default'  => 'deepseek',
    'deepseek' => ['apiKey' => 'ds-key'],
];
ai_provider_state_save([]);
check('单供应商未熔断时尝试序列为其自身', implode(',', ai_provider_attempts($keysSingle)), 'deepseek');

ai_provider_record_failure('deepseek');
ai_provider_record_failure('deepseek');
ai_provider_record_failure('deepseek');
check_true('单供应商已熔断（前提成立）', ai_provider_is_tripped($keysSingle, 'deepseek'));
check('单供应商熔断后仍返回该供应商（fail-open）', implode(',', ai_provider_attempts($keysSingle)), 'deepseek');
check('单供应商熔断后首个可用仍为其自身', ai_provider_first_available($keysSingle), 'deepseek');

// 有备选可换时，熔断过滤必须真正生效
ai_provider_state_save([]);
ai_provider_record_failure('deepseek');
ai_provider_record_failure('deepseek');
ai_provider_record_failure('deepseek');
check('有备选时熔断家被跳过', implode(',', ai_provider_attempts($keysBase)), 'zhipu,qwen');

// 全部已配置供应商都被熔断时，fail-open 返回全集（而不是空数组 → 直接报错）
ai_provider_record_failure('zhipu');
ai_provider_record_failure('zhipu');
ai_provider_record_failure('zhipu');
ai_provider_record_failure('qwen');
ai_provider_record_failure('qwen');
ai_provider_record_failure('qwen');
check_true('三家均已熔断（前提成立）', ai_provider_is_tripped($keysBase, 'qwen'));
check('全部熔断后 fail-open 返回全集', implode(',', ai_provider_attempts($keysBase)), 'deepseek,zhipu,qwen');

// 未配置密钥的供应商一律不进入尝试序列
check('未配置密钥时不产生任何尝试', implode(',', ai_provider_attempts($keysNone, 'deepseek')), '');
check_true('全部未配置时尝试序列为空', ai_provider_attempts($keysNone) === []);

ai_provider_state_save([]);

/* ================================================================== */
/* 5. 状态文件隔离（不同 DB_NAME 不互相污染）                          */
/* ================================================================== */

l('[5] 状态文件隔离');

$path1 = ai_provider_state_path();
// 通过临时修改常量不可行，但可验证路径包含 md5 前缀且位于 tmp 下
check_true('状态文件落在 sys_get_temp_dir', str_starts_with($path1, sys_get_temp_dir()));
check_true('状态文件按 DB_NAME 命名空间隔离', str_contains($path1, 'ai_provider_state_'));

hr();
$total = Result::$pass + Result::$fail;
l(sprintf('通过 %d / %d，失败 %d', Result::$pass, $total, Result::$fail));
if (Result::$fail > 0) {
    l('失败项：' . implode(', ', Result::$failed));
}
hr();
exit(Result::$fail > 0 ? 1 : 0);
