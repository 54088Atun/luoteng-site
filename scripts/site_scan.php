<?php
/**
 * 全站页面可达性扫描脚本（CLI）
 *
 * 用途：阶段八全站回归 —— 逐个检查站点页面 HTTP 状态，输出汇总报告。
 * 可作为日常巡检工具定期执行（例如每月一次）。
 *
 * 用法：
 *   /www/server/php/82/bin/php /www/wwwroot/luoteng.top/scripts/site_scan.php
 *   SITE_URL=https://test.luoteng.top /www/server/php/82/bin/php scripts/site_scan.php   # 扫测试环境
 *
 * 检查范围：
 *   1. sitemap.xml 中全部前台 URL（32 个）
 *   2. 关键接口（登录检查/作品列表/公告）
 *   3. 敏感路径防护（应返回 403，验证 Nginx 纵深防御仍生效）
 *
 * 输出：每行一个 URL + 状态码 + 耗时，最后汇总 OK/失败计数，非 0 退出码表示有失败。
 */

if (php_sapi_name() !== 'cli') {
    fwrite(STDERR, "本脚本仅限 CLI 运行\n");
    exit(1);
}

$siteRoot = getenv('SITE_URL') ?: 'https://luoteng.top';
$siteDir  = dirname(__DIR__);
$timeout  = 15;

// ============ 组装检查清单 ============
$urls = [];

// 1. sitemap.xml 全部 URL
// 单一来源是 frontend/public/sitemap.xml（构建时进 dist，线上实际提供的就是它）；
// 项目根不再保留副本，避免两份漂移
$sitemap = $siteDir . '/frontend/public/sitemap.xml';
if (is_file($sitemap)) {
    $xml = @simplexml_load_file($sitemap);
    if ($xml) {
        foreach ($xml->url as $u) {
            $loc = trim((string)$u->loc);
            if ($loc !== '') {
                $urls[] = $loc;
            }
        }
    } else {
        fwrite(STDERR, "警告：sitemap.xml 解析失败，仅检查内置清单\n");
    }
}

// 2. 内置补充页面（sitemap 未覆盖但重要的前台入口）
$extraPaths = [
    '/admin/login',              // 后台登录页（SPA，应 200）
    '/api/check_session.php',    // 会话检查接口
    '/api/get_artworks.php',     // 作品列表接口
    '/api/announcement.php',     // 公告接口
];
foreach ($extraPaths as $p) {
    $urls[] = $siteRoot . $p;
}

// 3. 敏感路径防护（应全部 403/404，验证纵深防御）
$sensitivePaths = [
    '/.git/config',
    '/.env',
    '/.gitignore',
    '/config/db_config.php',
    '/api/ai-keys.local.php',
    '/api/deepseek.key',   // AI 运行时密钥（纯文本，落在 web 目录内；2026-09-19 曾可被下载）
    '/sql/add_legacy_6digit.sql',
    '/vendor/autoload.php',
    // ACME 校验探针：该路径必须由独立 location 处理并返回 404。
    // 若返回 200，说明请求被 SPA fallback 当成前端路由吃掉，
    // ACME 服务端取不到校验串 → 证书 HTTP-01 自动续期会失败。
    '/.well-known/acme-challenge/luoteng-probe',
];
foreach ($sensitivePaths as $p) {
    $urls[] = $siteRoot . $p;
}

// ============ 执行扫描 ============
$results = [];
$fail    = 0;
$maxLen  = 0;
foreach ($urls as $u) {
    $maxLen = max($maxLen, strlen($u));
}

foreach ($urls as $u) {
    $start = microtime(true);
    $ctx = stream_context_create(['http' => [
        'timeout' => $timeout,
        'ignore_errors' => true,
        'user_agent' => 'Luoteng-SiteScan/1.0',
        'follow_location' => true,
    ], 'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
    $body = @file_get_contents($u, false, $ctx);
    $elapsed = round((microtime(true) - $start) * 1000);

    $statusLine = $http_response_header[0] ?? '';
    $code = 0;
    if (preg_match('/\s(\d{3})\s/', $statusLine, $m)) {
        $code = (int)$m[1];
    }
    $bodyLen = $body === false ? 0 : strlen($body);

    // 判断是否通过：页面/接口期望 200；敏感路径期望 403 或 404
    $isSensitive = in_array($u, array_map(fn($p) => $siteRoot . $p, $sensitivePaths), true);
    $expectedOk = $isSensitive ? in_array($code, [403, 404], true) : ($code === 200);

    if (!$expectedOk) {
        $fail++;
        $results[] = sprintf('❌ %-*s  %s  %dms  %dB', $maxLen, $u, $code, (int)$elapsed, $bodyLen);
    } else {
        $results[] = sprintf('✅ %-*s  %s  %dms  %dB', $maxLen, $u, $code, (int)$elapsed, $bodyLen);
    }
}

// ============ 输出 ============
echo "=== 全站扫描报告：" . date('Y-m-d H:i:s') . " ===\n";
echo "目标站点：$siteRoot\n";
echo "检查页面：", count($urls), " 个（含 ", count($sensitivePaths), " 个敏感路径）\n\n";
foreach ($results as $r) {
    echo $r, "\n";
}
echo "\n";
echo "结果：", (count($urls) - $fail), " / ", count($urls), " 通过";
if ($fail > 0) {
    echo "，❌ ", $fail, " 个失败\n";
    exit(1);
}
echo "，全部通过\n";
exit(0);
