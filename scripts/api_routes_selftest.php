<?php
/**
 * scripts/api_routes_selftest.php —— 前端调用的 /api 接口是否都存在（批 4）
 *
 * 做法：扫描 frontend/src 下的字符串字面量里形如 `/xxx.php` 的路径，
 * 映射到后端 api/ 目录并检查文件是否存在；动态拼接（含 ${}）只校验目录。
 *
 * 只做静态对账：不启动服务、不发请求，几秒内可重复执行。
 *
 * 用法：php scripts/api_routes_selftest.php
 * 退出码：0=全部存在，1=有缺失
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("本脚本仅允许 CLI 执行\n");
}

$root = dirname(__DIR__);
$src = $root . '/frontend/src';
if (!is_dir($src)) {
    fwrite(STDERR, "找不到前端源码目录：{$src}\n");
    exit(1);
}

/** 递归收集前端源码文件 */
function api_scan_files(string $dir): array
{
    $out = [];
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($it as $file) {
        if (!$file->isFile()) continue;
        $path = $file->getPathname();
        if (preg_match('/\.(ts|js|vue)$/', $path) !== 1) continue;
        $out[] = $path;
    }
    sort($out);
    return $out;
}

/**
 * 从源码里提取 /xxx.php 形式的接口路径（保留动态前缀前的部分）。
 *
 * @return array<string,array{file:string,line:int,dynamic:bool}>
 */
function api_extract_routes(string $code, string $file): array
{
    $found = [];
    $lines = preg_split("/\r\n|\n|\r/", $code) ?: [];
    foreach ($lines as $i => $line) {
        // 跳过纯注释行：注释里的示例路径不是真实调用，避免误报
        $trim = ltrim($line);
        if (str_starts_with($trim, '//') || str_starts_with($trim, '*')
            || str_starts_with($trim, '/*') || str_starts_with($trim, '<!--')) {
            continue;
        }
        // 只认引号/反引号包起来的、以 / 开头的 .php 路径
        if (preg_match_all('/[\'"`](\/(?!\/)[^\'"`\s]*?\.php)(?:\?[^\'"`\s]*)?[\'"`]/', $line, $m) === 0) {
            continue;
        }
        foreach ($m[1] as $raw) {
            $dynamic = str_contains($raw, '${');
            if ($dynamic) {
                $raw = substr($raw, 0, (int)strpos($raw, '${'));
            }
            if ($raw === '' || !str_starts_with($raw, '/')) continue;
            $key = $raw . ($dynamic ? '*dir*' : '');
            if (isset($found[$key])) continue;
            $found[$key] = ['file' => $file, 'line' => $i + 1, 'dynamic' => $dynamic];
        }
    }
    return $found;
}

/** 接口路径 → 后端文件（或动态目录） */
function api_resolve_target(string $root, string $route, bool $dynamic): array
{
    $rel = ltrim($route, '/');
    if (str_starts_with($rel, 'api/')) {
        $rel = substr($rel, 4);
    }
    $target = $root . '/api/' . $rel;
    if ($dynamic) {
        $dir = dirname($target);
        return ['path' => $dir, 'ok' => is_dir($dir)];
    }
    return ['path' => $target, 'ok' => is_file($target)];
}

$routes = [];
foreach (api_scan_files($src) as $file) {
    $code = (string)file_get_contents($file);
    foreach (api_extract_routes($code, str_replace($root . '/', '', $file)) as $key => $meta) {
        $routes[$key] = $meta;
    }
}

ksort($routes);
$missing = [];
$checked = 0;
$dynamicCount = 0;
foreach ($routes as $key => $meta) {
    $dynamic = $meta['dynamic'];
    $route = rtrim($key, '*dir*');
    if ($dynamic) {
        $dynamicCount++;
    }
    $resolved = api_resolve_target($root, $route, $dynamic);
    $checked++;
    if (!$resolved['ok']) {
        $missing[] = [
            'route' => $route,
            'target' => str_replace($root . '/', '', $resolved['path']),
            'file' => $meta['file'],
            'line' => $meta['line'],
        ];
    }
}

echo "扫描前端源码：{$src}\n";
echo "发现接口路径 {$checked} 个（其中动态拼接 {$dynamicCount} 个，只校验目录）\n";

foreach ($routes as $key => $meta) {
    $route = rtrim($key, '*dir*');
    $resolved = api_resolve_target($root, $route, $meta['dynamic']);
    $tag = $meta['dynamic'] ? 'DIR ' : 'FILE';
    $status = $resolved['ok'] ? 'OK  ' : 'MISS';
    echo "  [{$status}] {$tag} {$route}  ({$meta['file']}:{$meta['line']})\n";
}

if ($missing === []) {
    echo "\n[PASS] 前端引用的接口路径全部存在\n";
    exit(0);
}

echo "\n[FAIL] 缺失 " . count($missing) . " 个接口：\n";
foreach ($missing as $m) {
    echo "  - {$m['route']} -> {$m['target']}  ({$m['file']}:{$m['line']})\n";
}
exit(1);
