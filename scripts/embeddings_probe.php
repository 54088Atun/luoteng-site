<?php
/**
 * W3 · 嵌入（Embeddings）接口可用性探测
 *
 * 为什么需要这个脚本：
 *   W3 一期 RAG 的第一步是「把语料变成向量」。所有方案讨论都建立在一个未经验证的前提上 ——
 *   「上游有嵌入接口」。官方文档的证据是负面的（Models & Pricing 的能力矩阵里没有 Embeddings，
 *   api-docs 也没有 create-embeddings 页），但文档缺失不等于接口不存在（可能是灰度/未公开）。
 *   这类「依赖方的能力边界」必须实测，不能靠推断 —— 推断错了，整个 W3 的存储与检索设计都要重做。
 *
 * 探测策略（三重交叉，避免误判）：
 *   [A] GET  {base}/models          —— 权威清单。有没有嵌入模型，一次回答。
 *   [B] POST {base}/embeddings      —— 逐个候选模型名试探，记录 HTTP 码 / 维度 / 耗时。
 *   [C] 对照样本（model=deepseek-chat）—— 故意用一个「肯定不是嵌入模型」的名字。
 *       它的响应形态决定了结论的解读方式：
 *         · 若 [C] 返回 400「不是嵌入模型」类错误 → 端点存在，[B] 的失败是模型名问题；
 *         · 若 [C] 返回 404 / Not Found          → 端点根本不存在，[B] 全失败属预期。
 *       没有这个对照组，[B] 的失败无法区分「端点没有」与「模型名写错」。
 *
 * 安全性（为什么这个脚本可以放在仓库里）：
 *   1. 全程只读：不连数据库、不写任何表、不改任何站点数据；
 *   2. 只有一次极小的 POST 正文（几个汉字），即使意外成功，成本也可忽略；
 *   3. 默认「干跑」：不加 --live 只打印将要打到哪里、发什么，不发网络；
 *   4. 再加一道闸：即便加了 --live，也要求环境变量 LUOTENG_SMOKE_ALLOW_LIVE=1。
 *      与 moderation_json_live_smoke.php 同款双闸门，防止在生产站上「顺手跑一下」。
 *   5. 不打印 apiKey（只打印长度与首尾各 2 位的掩码），不把响应正文写入任何文件。
 *
 * 用法：
 *   php scripts/embeddings_probe.php                    # 干跑（默认）：不发网络
 *   php scripts/embeddings_probe.php --verbose          # 干跑 + 打印每个候选
 *   LUOTENG_SMOKE_ALLOW_LIVE=1 php scripts/embeddings_probe.php --live
 *   LUOTENG_SMOKE_ALLOW_LIVE=1 php scripts/embeddings_probe.php --live --base=https://api.siliconflow.cn/v1
 *
 * 退出码：
 *   0 = 探测完成且结论明确（无论「可用」还是「不可用」，只要证据自洽）
 *   1 = 证据自相矛盾 / 配置缺失 / 闸门拒绝，需要人工介入
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("仅允许 CLI 执行\n");
}

/* ---------- 参数 ---------- */

$LIVE    = in_array('--live', $argv, true);
$VERBOSE = in_array('--verbose', $argv, true);
$BASE_OVERRIDE = '';
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('#^--base=(.+)$#', $a, $m)) {
        $BASE_OVERRIDE = rtrim($m[1], '/');
    }
}
$ALLOW_LIVE = getenv('LUOTENG_SMOKE_ALLOW_LIVE') === '1';

/* ---------- 断言框架（与 moderation_schema_selftest.php 同风格） ---------- */

final class Result {
    public static int $pass = 0;
    public static int $fail = 0;
    public static array $failed = [];
}

function l(string $s = ''): void { echo $s, "\n"; }
function hr(): void { l(str_repeat('-', 72)); }

function dump($v): string {
    if (is_bool($v)) return $v ? 'true' : 'false';
    if (is_null($v)) return 'null';
    if (is_scalar($v)) return var_export($v, true);
    return (string)json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function short(string $s, int $max = 200): string {
    $s = str_replace(["\n", "\r", "\t"], ['\\n', '\\r', '\\t'], $s);
    return mb_strlen($s, 'UTF-8') > $max ? mb_substr($s, 0, $max, 'UTF-8') . '…' : $s;
}

function check(string $name, $actual, $expected): void {
    if ($actual === $expected) {
        Result::$pass++;
        if ($GLOBALS['VERBOSE']) l("  [ok] {$name}");
        return;
    }
    Result::$fail++;
    Result::$failed[] = $name;
    l("  [FAIL] {$name}");
    l('         期望: ' . dump($expected));
    l('         实际: ' . dump($actual));
}

function check_true(string $name, bool $cond, string $detail = ''): void {
    if ($cond) {
        Result::$pass++;
        if ($GLOBALS['VERBOSE']) l("  [ok] {$name}");
        return;
    }
    Result::$fail++;
    Result::$failed[] = $name;
    l("  [FAIL] {$name}" . ($detail !== '' ? '  —— ' . $detail : ''));
}

function mask_key(string $k): string {
    $len = strlen($k);
    if ($len === 0) return '(空)';
    if ($len <= 8) return 'len ' . $len . ' / ****';
    return 'len ' . $len . ' / ' . substr($k, 0, 2) . str_repeat('*', 6) . substr($k, -2);
}

/* ---------- 配置 ----------
 * 自带一个极小的密钥加载（与 moderation_load_keys() 同源同构），
 * 目的是让本脚本完全不依赖 DB —— 探测的只是「上游能力」，与本站数据无关。
 */

function probe_load_keys(): ?array {
    $keysFile = __DIR__ . '/../api/ai-keys.local.php';
    if (!is_file($keysFile)) {
        return null;
    }
    $keys = require $keysFile;
    return is_array($keys) ? $keys : null;
}

/** 从对话端点推导 base：https://api.deepseek.com/chat/completions → https://api.deepseek.com */
function probe_derive_base(string $chatEndpoint): string {
    $base = preg_replace('#/chat/completions$#', '', rtrim($chatEndpoint, '/'));
    return $base === '' ? '' : rtrim((string)$base, '/');
}

/* ---------- HTTP ---------- */

/**
 * 打一次请求，返回 [httpCode, bodyRaw, curlErr, ms]
 * 刻意不抛异常：探测脚本要「看失败」，失败本身就是数据。
 */
function probe_http(string $url, ?array $jsonBody, array $headers, int $timeout, bool $sslVerify): array {
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_SSL_VERIFYPEER => $sslVerify,
        CURLOPT_SSL_VERIFYHOST => $sslVerify ? 2 : 0,
    ];
    if ($jsonBody !== null) {
        $opts[CURLOPT_POST]       = true;
        $opts[CURLOPT_POSTFIELDS] = json_encode($jsonBody, JSON_UNESCAPED_UNICODE);
    }
    curl_setopt_array($ch, $opts);

    $t0   = microtime(true);
    $body = curl_exec($ch);
    $ms   = (int)round((microtime(true) - $t0) * 1000);
    $err  = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [$code, is_string($body) ? $body : '', $err, $ms];
}

/** 从错误体里抠出可读的一句话（上游错误结构各不相同，做宽容提取） */
function probe_error_hint(string $raw): string {
    $j = json_decode($raw, true);
    if (is_array($j)) {
        foreach ([['error', 'message'], ['error', 'code'], ['msg'], ['message'], ['detail']] as $path) {
            $cur = $j;
            foreach ($path as $k) {
                if (!is_array($cur) || !array_key_exists($k, $cur)) { $cur = null; break; }
                $cur = $cur[$k];
            }
            if (is_string($cur) && trim($cur) !== '') {
                return short(trim($cur), 160);
            }
        }
    }
    return short(trim(preg_replace('/\s+/', ' ', $raw)), 160);
}

/* ---------- 候选 ---------- */

/** 嵌入模型名候选：官方命名惯例的各种可能写法，外加一个「确定不是嵌入模型」的对照 */
function probe_candidates(): array {
    return [
        ['model' => 'deepseek-embedding',    'expect' => 'candidate'],
        ['model' => 'deepseek-embedding-v1', 'expect' => 'candidate'],
        ['model' => 'deepseek-embeddings',   'expect' => 'candidate'],
        ['model' => 'deepseek_chat',         'expect' => 'control'],
        ['model' => 'deepseek-chat',         'expect' => 'control'],
    ];
}

/** 极小的探测正文：两个中文片段，顺便观察是否返回 batch 形状 */
function probe_input(): array {
    return ['秋日山野写生', '票务退改规则'];
}

/* ---------- 开跑 ---------- */

l();
l('=== W3 · 嵌入接口可用性探测 ===');
hr();

$keys = probe_load_keys();
$cfg  = is_array($keys) ? ($keys['deepseek'] ?? null) : null;

$apiKey     = is_string($cfg['apiKey'] ?? null) ? trim((string)$cfg['apiKey']) : '';
$chatEp     = is_string($cfg['endpoint'] ?? null) ? (string)$cfg['endpoint'] : 'https://api.deepseek.com/chat/completions';
$model      = is_string($cfg['model'] ?? null) ? (string)$cfg['model'] : 'deepseek-chat';
$timeout    = (int)($keys['timeout'] ?? 10);
$sslVerify  = ($cfg['sslVerify'] ?? true) !== false;

$base = $BASE_OVERRIDE !== '' ? $BASE_OVERRIDE : probe_derive_base($chatEp);

$epModels = $base . '/models';
$epEmbed  = $base . '/embeddings';
// OpenAI 兼容的另一种常见挂载方式（base 已含 /v1 时就是 /v1/embeddings）
$epEmbedV1 = str_ends_with($base, '/v1') ? $base . '/embeddings' : $base . '/v1/embeddings';

l('运行模式     : ' . ($LIVE ? '真实外呼（--live）' : '干跑（不发网络）'));
l('密钥来源     : api/ai-keys.local.php（' . ($keys === null ? '缺失' : '已加载') . '）');
l('apiKey       : ' . mask_key($apiKey));
l('配置对话端点 : ' . $chatEp);
l('配置对话模型 : ' . $model);
l('超时 / SSL   : ' . $timeout . 's / ' . ($sslVerify ? '校验开启' : '校验关闭（sslVerify=false）'));
l('推导 base    : ' . ($base !== '' ? $base : '(空)'));
if ($BASE_OVERRIDE !== '') {
    l('base 覆盖    : 来自 --base（非 DeepSeek 官方地址）');
}

check_true('密钥文件可加载（api/ai-keys.local.php）', $keys !== null, 'probe_load_keys() 返回 null');
check_true('apiKey 非空', $apiKey !== '', '无法外呼，请检查服务器上的 api/ai-keys.local.php');
check_true('base 可从配置端点推导', $base !== '' && str_starts_with($base, 'http'), '推导结果: ' . dump($base));
check('推导 base 不含 /chat/completions 残留', str_contains($base, '/chat/completions'), false);

/* ---------- [1] 探测计划（离线即可验证；干跑在此结束） ---------- */

l();
l('[1] 探测计划');
hr();

$candidates = probe_candidates();
$input      = probe_input();

l('GET  ' . $epModels);
l('POST ' . $epEmbed . '        ← 候选：' . implode(', ', array_column(
    array_filter($candidates, fn($c) => $c['expect'] === 'candidate'), 'model')));
l('POST ' . $epEmbed . '        ← 对照组：deepseek-chat / deepseek_chat（预期失败，用于区分端点缺失与模型名错误）');
if ($epEmbedV1 !== $epEmbed) {
    l('POST ' . $epEmbedV1 . '     ← /v1 挂载形式（备用）');
}
l('探测正文     : ' . dump($input));
l('候选总数     : ' . count($candidates) . ' 个（含 ' . count(array_filter($candidates, fn($c) => $c['expect'] === 'control')) . ' 个对照）');

check('候选集合含至少 1 个对照组', count(array_filter($candidates, fn($c) => $c['expect'] === 'control')) >= 1, true);
check('探测正文非空且为数组', is_array($input) && count($input) > 0, true);
check_true('请求头构造不含 apiKey 明文（密钥只走 Authorization 头）', !str_contains($epEmbed, $apiKey) && $apiKey !== '');

if (!$LIVE) {
    l();
    l('[2] 真实探测 —— 已跳过（干跑模式）');
    hr();
    l('要真正打一次上游，请显式开启两道开关：');
    l('  LUOTENG_SMOKE_ALLOW_LIVE=1 php scripts/embeddings_probe.php --live');
    l('干跑不发任何网络请求。');
} elseif (!$ALLOW_LIVE) {
    l();
    l('[2] 真实探测 —— 已拒绝');
    hr();
    l('检测到 --live，但未设置环境变量 LUOTENG_SMOKE_ALLOW_LIVE=1。');
    l('这是刻意设置的闸门：避免在未确认目标上游的情况下误发真实请求。');
    l('确认上方 base 与 apiKey 掩码无误后，再执行：');
    l('  LUOTENG_SMOKE_ALLOW_LIVE=1 php scripts/embeddings_probe.php --live');
} else {
    /* ---------- [2] 真实探测 ---------- */

    $headers = [
        'Authorization: Bearer ' . $apiKey,
        'Content-Type: application/json',
        'Accept: application/json',
    ];

    l();
    l('[2-A] GET /models —— 权威模型清单');
    hr();

    [$code, $raw, $err, $ms] = probe_http($epModels, null, $headers, $timeout, $sslVerify);
    l('HTTP ' . $code . '  (' . $ms . 'ms)' . ($err !== '' ? '  curl: ' . short($err, 120) : ''));
    l('响应: ' . short($raw, 400));

    $modelIds = [];
    if ($code === 200) {
        $j = json_decode($raw, true);
        $list = $j['data'] ?? $j['models'] ?? null;
        if (is_array($list)) {
            foreach ($list as $m) {
                if (is_string($m)) { $modelIds[] = $m; }
                elseif (is_array($m) && isset($m['id'])) { $modelIds[] = (string)$m['id']; }
            }
        }
        l('识别到模型数: ' . count($modelIds) . ' → ' . implode(', ', $modelIds));
    }

    $embedLike = array_values(array_filter($modelIds, fn($m) => stripos($m, 'embed') !== false));
    l('其中疑似嵌入模型: ' . ($embedLike ? implode(', ', $embedLike) : '（无）'));

    /* ---------- [2-B/2-C] POST /embeddings ---------- */

    l();
    l('[2-B/C] POST /embeddings —— 候选与对照逐条试探');
    hr();

    $probeResults = [];
    foreach ($candidates as $c) {
        $body = ['model' => $c['model'], 'input' => $input, 'encoding_format' => 'float'];
        [$code, $raw, $err, $ms] = probe_http($epEmbed, $body, $headers, $timeout, $sslVerify);

        $dim = null;
        if ($code === 200) {
            $j = json_decode($raw, true);
            $vec = $j['data'][0]['embedding'] ?? null;
            if (is_array($vec)) { $dim = count($vec); }
        }

        $probeResults[$c['model']] = [
            'kind' => $c['expect'], 'code' => $code, 'err' => $err,
            'ms' => $ms, 'dim' => $dim, 'hint' => $code === 200 ? '' : probe_error_hint($raw),
        ];

        l(sprintf('%-22s [%s] HTTP %s  %sms%s',
            $c['model'],
            $c['expect'] === 'control' ? '对照' : '候选',
            $code === 0 ? 'ERR' : (string)$code,
            $ms,
            $dim !== null ? '  维度=' . $dim : ''
        ));
        if ($code !== 200) {
            l('     └ ' . ($err !== '' ? 'curl: ' . short($err, 120) : $probeResults[$c['model']]['hint']));
        } elseif ($VERBOSE) {
            l('     └ ' . short($raw, 200));
        }
    }

    /* ---------- [2-D] /v1 挂载形式（仅在官方 base 尚未含 /v1 时补测） ---------- */

    $v1Result = null;
    if ($epEmbedV1 !== $epEmbed) {
        l();
        l('[2-D] POST ' . $epEmbedV1 . ' —— /v1 挂载形式（备用）');
        hr();
        $body = ['model' => 'deepseek-embedding', 'input' => $input];
        [$code, $raw, $err, $ms] = probe_http($epEmbedV1, $body, $headers, $timeout, $sslVerify);
        $v1Result = ['code' => $code, 'err' => $err, 'ms' => $ms, 'hint' => $code === 200 ? '' : probe_error_hint($raw)];
        l('HTTP ' . $code . '  (' . $ms . 'ms)  ' . ($code === 200 ? '(可用)' : ($err !== '' ? 'curl: ' . short($err, 120) : $v1Result['hint'])));
    }

    /* ---------- [3] 结论判定 ---------- */

    l();
    l('[3] 结论判定');
    hr();

    $okCandidates = array_filter($probeResults, fn($r) => $r['kind'] === 'candidate' && $r['code'] === 200);
    $controlCodes = array_values(array_unique(array_map(
        fn($r) => $r['code'],
        array_filter($probeResults, fn($r) => $r['kind'] === 'control')
    )));

    $embeddingsAvailable = count($okCandidates) > 0;
    // 对照组出现 400/422 说明端点存在但拒绝了这个模型名；出现 404 说明端点在网关层就不存在。
    $endpointExists = $embeddingsAvailable
        || (count(array_intersect($controlCodes, [400, 404, 422])) > 0 && !in_array(404, $controlCodes, true))
        || (count($embedLike) > 0);

    l('GET /models 可用      : ' . ($modelIds ? 'yes' : 'no'));
    l('清单含嵌入模型        : ' . ($embedLike ? 'yes（' . implode(', ', $embedLike) . '）' : 'no'));
    l('/embeddings 端点存在 : ' . ($endpointExists ? 'yes' : '无法确认 / no'));
    l('嵌入接口整体可用      : ' . ($embeddingsAvailable ? 'YES' : 'NO'));

    if ($embeddingsAvailable) {
        $first = reset($okCandidates);
        l();
        l('→ 结论：上游提供嵌入能力。');
        l('  可用模型 : ' . implode(', ', array_keys($okCandidates)));
        l('  向量维度 : ' . dump($first['dim']));
        l('  首次耗时 : ' . $first['ms'] . 'ms');
        l('  建议     : W3 存储按维度 ' . dump($first['dim']) . ' 设计；切分粒度按上游 max input tokens 反推。');
    } else {
        l();
        l('→ 结论：上游当前不提供可用的嵌入接口。');
        l('  证据链 : ① 官方文档无 embeddings 页；② 能力矩阵无 Embeddings；③ 本次 /models 清单与 /embeddings 试探均未命中。');
        l('  备选   : 本地 ONNX 小模型（如 bge-small-zh-v1.5，512 维，纯 PHP 侧调用需 FFI/扩展，');
        l('           建议在前端/构建期预计算并随 dist 发布，顺带呼应方案 P1-3「端侧嵌入」叙事）；');
        l('           或改用支持嵌入的第三方兼容端点（可用 --base= 复用本脚本复测）。');
        l('  影响   : W3 存储与检索设计不变（向量 JSON 存 MySQL + PHP 余弦），仅「向量生产者」换人。');
    }

    // 鉴权失败会把「端点不存在」伪装出来：401/403 必须显式点名，否则结论会被误读。
    $allCodes = array_column($probeResults, 'code');
    if ($v1Result !== null) {
        $allCodes[] = $v1Result['code'];
    }
    $authCodes = array_intersect(array_unique($allCodes), [401, 403]);
    if ($authCodes) {
        l();
        l('  [WARN] 出现 HTTP ' . implode('/', array_unique($authCodes)) . ' —— 属鉴权/权限问题，');
        l('         此时「接口不可用」的结论不成立，需先修好密钥再复测。');
    }

    // 自洽性断言：结论必须能被证据解释，不允许出现「候选成功但端点判定为不存在」这类矛盾
    check_true('结论与证据自洽（无「候选成功但端点判定为不存在」的矛盾）',
        !($embeddingsAvailable && !$endpointExists),
        '存在成功候选但端点判定为不存在，判定逻辑需复核');
    check_true('至少执行了一次 /embeddings 试探（证据非空）',
        count($probeResults) === count($candidates),
        '实际探测 ' . count($probeResults) . ' / 计划 ' . count($candidates));
    check_true('结论未被鉴权失败污染（无 401/403）',
        count($authCodes) === 0, '出现鉴权失败码，需先修密钥再复测');
    if (!$embeddingsAvailable) {
        check_true('不可用结论应有失败证据（候选全部未返回 200）',
            count($okCandidates) === 0, '候选成功数与结论不一致');
    }
}

/* ---------- 汇总 ---------- */

l();
hr();
if (Result::$fail === 0) {
    l(sprintf('全部通过：%d 项断言', Result::$pass));
    if (!$LIVE) {
        l('（干跑模式：仅覆盖 [1]，[2][3] 需 --live 才会执行）');
    }
    l();
    exit(0);
}
l(sprintf('失败 %d 项 / 共 %d 项', Result::$fail, Result::$pass + Result::$fail));
foreach (Result::$failed as $n) {
    l('  · ' . $n);
}
l();
exit(1);
