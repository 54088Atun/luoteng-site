<?php
declare(strict_types=1);

/**
 * 密钥审计：找出服务器上所有 DeepSeek 密钥，并判定各自的存活与使用状态
 *
 * 为什么需要这个脚本：
 *   rotate-ai-key.php 只能轮换**站点配置里**的密钥。但真实事故里更常见的是
 *   「孤儿密钥」—— 曾经手工 echo 到某个文件、或留在 shell 历史里，之后虽不再被
 *   任何代码使用，却**从未在服务商侧作废**。它不是配置问题，任何配置检查都发现不了，
 *   却是一个随时可被盗用的有效凭据。
 *   本脚本把「找全 → 判活 → 判在用」这三件事固化，避免每次靠临时命令拼凑。
 *
 * 用法：
 *   php deploy/security/audit-ai-keys.php              # 只本地扫描，不联网
 *   php deploy/security/audit-ai-keys.php --probe      # 额外做 GET /models 存活检查（零 token）
 *   php deploy/security/audit-ai-keys.php --probe --json
 *
 * 退出码：
 *   0  未发现问题（无「仍有效但无人使用」的孤儿密钥）
 *   1  发现孤儿有效密钥（需到服务商控制台作废）
 *   2  参数或环境错误
 *
 * 安全设计：
 *   - 全程只输出 sha256 前 12 位指纹与长度，**绝不输出密钥明文**
 *   - 联网检查只用 GET /models（纯认证，零 token 消耗），不做任何生成调用
 *   - 只读，不修改任何文件
 */

if (php_sapi_name() !== 'cli') {
    fwrite(STDERR, "本脚本仅限 CLI 运行\n");
    exit(2);
}

$probe = in_array('--probe', $argv, true);
$asJson = in_array('--json', $argv, true);

const FP_LEN = 12;

/** 站点配置路径（权威来源：当前生效的密钥） */
function key_audit_site_configs(): array {
    $env = (string)(getenv('AI_KEYS_SITE_PAIR') ?: '');
    if ($env !== '') {
        return array_values(array_filter(array_map('trim', explode(':', $env))));
    }
    return [
        '/www/wwwroot/luoteng.top/api/ai-keys.local.php',
        '/www/wwwroot/luoteng.top.test/api/ai-keys.local.php',
    ];
}

/** 从配置文件中取出 apiKey（不执行文件，避免副作用；兼容单/双引号两种写法） */
function key_audit_read_config(string $file): string {
    $src = @file_get_contents($file);
    if ($src === false) return '';
    if (preg_match("/['\"]apiKey['\"]\s*=>\s*'([^']+)'/", $src, $m)) return trim($m[1]);
    if (preg_match('/["\']apiKey["\']\s*=>\s*"([^"]+)"/', $src, $m)) return trim($m[1]);
    return '';
}

/** 判断字符串是否像 API 密钥（避免把普通文本误当密钥） */
function key_audit_looks_like_key(string $s): bool {
    $s = trim($s);
    return strlen($s) >= 24 && strlen($s) <= 200
        && preg_match('/^[A-Za-z0-9_\-]+$/', $s) === 1
        && preg_match('/^sk-/', $s) === 1;
}

// ---------- 采集 ----------
$found = [];   // fp => ['key'=>, 'sources'=>[], 'in_use'=>bool]

$add = static function (string $key, string $source, bool $inUse = false) use (&$found): void {
    $key = trim($key);
    if (!key_audit_looks_like_key($key)) return;
    $fp = substr(hash('sha256', $key), 0, FP_LEN);
    if (!isset($found[$fp])) {
        $found[$fp] = ['key' => $key, 'sources' => [], 'in_use' => false];
    }
    if (!in_array($source, $found[$fp]['sources'], true)) {
        $found[$fp]['sources'][] = $source;
    }
    if ($inUse) $found[$fp]['in_use'] = true;
};

// 1) 站点配置（权威：标记为「在用」）
$siteConfigs = key_audit_site_configs();
$configKeys = [];
foreach ($siteConfigs as $cfg) {
    if (!is_file($cfg)) continue;
    $k = key_audit_read_config($cfg);
    if ($k !== '') {
        $configKeys[] = ['file' => $cfg, 'key' => $k];
        $add($k, '站点配置: ' . $cfg, true);
    }
}

// 2) shell 历史
foreach (glob('/root/.*history') ?: [] as $h) {
    $lines = @file($h, FILE_IGNORE_NEW_LINES);
    if (!is_array($lines)) continue;
    foreach ($lines as $i => $ln) {
        if (preg_match_all('/sk-[A-Za-z0-9_\-]{20,}/', $ln, $m)) {
            foreach ($m[0] as $t) {
                $add($t, basename($h) . ':' . ($i + 1));
            }
        }
    }
}

// 3) 备份目录（轮换/内联脚本产生的归档，含旧配置与旧 .key）
foreach (['/root/ai-keys-backup-*', '/root/nginx-*'] as $pat) {
    foreach (glob($pat) ?: [] as $dir) {
        foreach ((array)@scandir($dir) as $f) {
            if ($f === '.' || $f === '..') continue;
            $p = $dir . '/' . $f;
            if (!is_file($p)) continue;
            $c = @file_get_contents($p);
            if ($c === false) continue;
            $c = trim($c);
            // 归档的纯密钥文件
            if (key_audit_looks_like_key($c)) {
                $add($c, '归档: ' . $p);
                continue;
            }
            // 归档的配置文件
            $k = key_audit_read_config($p);
            if ($k !== '') $add($k, '归档配置: ' . $p);
        }
    }
}

// 4) web 目录下游离的密钥文件（本该不存在）
$strayFiles = [];
foreach (['/www/wwwroot', '/tmp', '/root'] as $root) {
    if (!is_dir($root)) continue;
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    $n = 0;
    foreach ($it as $f) {
        if (++$n > 20000) break;                       // 规模保护
        if (!$f->isFile()) continue;
        $p = $f->getPathname();
        if (str_contains($p, '/node_modules/') || str_contains($p, '/.git/')) continue;
        if (!preg_match('/\.(key|pem|txt)$/', $p)) continue;
        if ($f->getSize() < 20 || $f->getSize() > 4096) continue;
        $c = trim((string)@file_get_contents($p));
        if (key_audit_looks_like_key($c)) {
            $strayFiles[] = $p;
            $add($c, '游离文件: ' . $p);
        }
    }
}

// ---------- 联网存活检查 ----------
$probeResult = [];
if ($probe && $found !== []) {
    if (!function_exists('curl_init')) {
        fwrite(STDERR, "警告：PHP 无 curl 扩展，跳过存活检查（请用宝塔 PHP，如 /www/server/php/82/bin/php）\n");
        $probe = false;
    }
}
if ($probe) {
    foreach ($found as $fp => $info) {
        $ch = curl_init('https://api.deepseek.com/models');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $info['key']],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_VERIFYHOST     => 2,
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = (string)curl_error($ch);
        curl_close($ch);
        $probeResult[$fp] = $code > 0 ? ('http_' . $code) : ('net_error:' . $err);
    }
}

// ---------- 判定 ----------
$orphanLive = [];
$rows = [];
foreach ($found as $fp => $info) {
    $status = $probe ? ($probeResult[$fp] ?? 'unknown') : 'unchecked';
    $verdict = match (true) {
        $status === 'http_200' && $info['in_use']  => 'in_use',        // 在用且有效：正常
        $status === 'http_200' && !$info['in_use'] => 'orphan_live',   // 无人用却仍有效：必须回收
        $status === 'http_401' || $status === 'http_403' => 'revoked', // 已失效
        $status === 'unchecked'                    => 'unchecked',
        default                                    => 'unknown',
    };
    if ($verdict === 'orphan_live') $orphanLive[] = $fp;
    $rows[] = [
        'fingerprint' => $fp,
        'length'      => strlen($info['key']),
        'in_use'      => $info['in_use'],
        'http'        => $status,
        'verdict'     => $verdict,
        'sources'     => $info['sources'],
    ];
}
usort($rows, static fn($a, $b) => [$b['in_use'], $b['fingerprint']] <=> [$a['in_use'], $a['fingerprint']]);

// ---------- 输出 ----------
if ($asJson) {
    echo json_encode([
        'probed'      => $probe,
        'orphan_live' => $orphanLive,
        'stray_files' => $strayFiles,
        'keys'        => $rows,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), "\n";
} else {
    $labelMap = [
        'in_use'       => '在用且有效',
        'orphan_live'  => '⚠ 无人使用但仍有效 —— 需到控制台作废',
        'revoked'      => '已失效',
        'unchecked'    => '未检查（加 --probe 可判定存活）',
        'unknown'      => '状态未知',
    ];

    echo "密钥审计" . ($probe ? "（含存活检查）" : "（仅本地扫描，未联网）") . "\n\n";
    printf("共发现 %d 把不同的密钥：\n\n", count($rows));
    foreach ($rows as $r) {
        printf("  %-12s  长度 %-3d  %s\n", $r['fingerprint'], $r['length'], $labelMap[$r['verdict']] ?? $r['verdict']);
        foreach (array_slice($r['sources'], 0, 5) as $s) {
            echo "                 来源: {$s}\n";
        }
        if (count($r['sources']) > 5) {
            echo '                 …等 ' . count($r['sources']) . " 处\n";
        }
        echo "\n";
    }

    if ($strayFiles !== []) {
        echo "游离的密钥文件（位于 web 目录或临时目录，建议内联进配置后删除）：\n";
        foreach ($strayFiles as $p) echo "  - {$p}\n";
        echo "\n";
    }

    if ($orphanLive !== []) {
        echo "结论：发现 " . count($orphanLive) . " 把「无人使用但仍有效」的密钥（"
            . implode('、', $orphanLive) . "）。\n";
        echo "      这些凭据不属于任何站点配置，任何配置检查都发现不了，请到 DeepSeek\n";
        echo "      控制台作废它们。作废后再运行本脚本，应显示为「已失效」。\n";
    } elseif ($probe) {
        echo "结论：未发现孤儿有效密钥。\n";
    } else {
        echo "提示：加 --probe 可判定各密钥是否仍然有效（GET /models，零 token 消耗）。\n";
    }
}

exit($orphanLive !== [] ? 1 : 0);
