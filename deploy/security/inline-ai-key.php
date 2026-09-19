<?php
declare(strict_types=1);

/**
 * 把 api/ai-keys.local.php 的密钥从「外部 .key 文件」改为「内联」
 *
 * 解决什么问题：
 *   api/deepseek.key 是纯文本文件，落在 web 目录内。而 location /api/ 的 try_files
 *   会把该目录下的非 .php 文件当静态文件原样输出 —— 即 Nginx 拦截规则一旦漂移
 *   （面板重存、照旧模板重建站点、规则被误删），密钥就重新变成可公网下载。
 *   2026-09-19 测试站已实际发生过一次（HTTP 200 + 35 字节明文）。
 *
 *   内联后密钥只存在于 .php 文件里，由 PHP-FPM 执行，源码永远不会被 Nginx 输出。
 *   这消除了整类风险，也顺带解决「密钥文件属主不是 www 导致 PHP 读不到」的问题。
 *
 * 副作用（有意为之）：
 *   若配置里存在 sslVerify 键，改写时会移除并在输出中告警 —— 不设置即为严格证书校验。
 *
 * 用法（默认只预检，不写盘）：
 *   php deploy/security/inline-ai-key.php /www/wwwroot/luoteng.top/api/ai-keys.local.php
 *   php deploy/security/inline-ai-key.php /www/wwwroot/luoteng.top/api/ai-keys.local.php --apply
 *
 * 安全设计：
 *   - 默认预检模式：只打印指纹与将发生的变更，不碰文件
 *   - --apply 时先备份到 /root/ai-keys-backup-<时间戳>/（目录 0700、文件 0600）
 *   - 写入后回读校验：解析失败或密钥指纹不一致则自动还原
 *   - 全程不输出密钥明文，只输出 sha256 前 12 位指纹
 */

if (php_sapi_name() !== 'cli') {
    fwrite(STDERR, "本脚本仅限 CLI 运行\n");
    exit(1);
}

$target = $argv[1] ?? '';
$apply  = in_array('--apply', $argv, true);

if ($target === '' || !is_file($target)) {
    fwrite(STDERR, "用法：php inline-ai-key.php <ai-keys.local.php 路径> [--apply]\n");
    fwrite(STDERR, "说明：不加 --apply 只做预检与指纹输出，不修改文件\n");
    exit(1);
}

// ---------- 1. 读取现有配置 ----------
$cfg = require $target;
if (!is_array($cfg) || !isset($cfg['deepseek']['apiKey'])) {
    fwrite(STDERR, "错误：{$target} 结构异常，缺少 deepseek.apiKey\n");
    exit(1);
}

$key = $cfg['deepseek']['apiKey'];
if (!is_string($key) || strlen($key) < 20) {
    fwrite(STDERR, "错误：密钥读取失败或过短（长度 " . (is_string($key) ? strlen($key) : 'n/a') . "），已放弃改写\n");
    exit(1);
}

$fp = substr(hash('sha256', $key), 0, 12);

echo "目标文件：{$target}\n";
echo "密钥指纹：{$fp}（sha256 前 12 位，用于改写前后比对）\n";
echo "密钥长度：" . strlen($key) . " 字节\n";
echo "endpoint：" . (string) ($cfg['deepseek']['endpoint'] ?? '(未设置)') . "\n";
echo "model   ：" . (string) ($cfg['deepseek']['model'] ?? '(未设置)') . "\n";

$dropped = [];
if (isset($cfg['sslVerify'])) {
    $dropped[] = 'sslVerify（顶层）';
}
if (isset($cfg['deepseek']['sslVerify'])) {
    $dropped[] = 'deepseek.sslVerify';
}
foreach ($dropped as $d) {
    echo "⚠️  检测到 {$d}，改写时会移除（不设置即为严格证书校验）\n";
}

// ---------- 2. 组装新配置（密钥内联） ----------
$new = [
    'default' => $cfg['default'] ?? 'deepseek',
    'timeout' => $cfg['timeout'] ?? 10,
    'deepseek' => [
        'apiKey'   => $key,
        'endpoint' => $cfg['deepseek']['endpoint'] ?? 'https://api.deepseek.com/chat/completions',
        'model'    => $cfg['deepseek']['model'] ?? 'deepseek-chat',
    ],
];

$body = "<?php\n"
      . "// AI 密钥配置（密钥内联；本文件不入库，且为 .php，Nginx 不会输出其源码）\n"
      . "// 请勿添加 sslVerify 键：不设置即为严格证书校验（VERIFYPEER=true / VERIFYHOST=2）。\n"
      . "return " . var_export($new, true) . ";\n";

if (!$apply) {
    echo "\n（预检模式，未写盘。确认以上信息无误后，加 --apply 执行）\n";
    exit(0);
}

// ---------- 3. 备份 ----------
$baseDir   = rtrim((string) (getenv('AI_KEYS_BACKUP_DIR') ?: '/root'), '/\\');
$backupDir = $baseDir . '/ai-keys-backup-' . date('Ymd-His');
if (!is_dir($backupDir) && !@mkdir($backupDir, 0700, true)) {
    fwrite(STDERR, "错误：无法创建备份目录 {$backupDir}\n");
    exit(1);
}
$backup = $backupDir . '/' . md5($target) . '-' . basename($target);
if (!@copy($target, $backup)) {
    fwrite(STDERR, "错误：备份失败，已中止（未修改任何文件）\n");
    exit(1);
}
@chmod($backup, 0600);
echo "\n已备份：{$backup}\n";

// ---------- 4. 写盘 ----------
if (@file_put_contents($target, $body) === false) {
    fwrite(STDERR, "错误：写入失败，正在还原\n");
    @copy($backup, $target);
    exit(1);
}
@chmod($target, 0640);

// ---------- 5. 回读校验 ----------
try {
    $check = require $target;
} catch (\Throwable $e) {
    fwrite(STDERR, "错误：新文件解析失败（" . $e->getMessage() . "），正在还原\n");
    @copy($backup, $target);
    exit(1);
}

$newKey = $check['deepseek']['apiKey'] ?? '';
if (!is_string($newKey) || !hash_equals(hash('sha256', $key), hash('sha256', $newKey))) {
    fwrite(STDERR, "错误：回读比对不一致，正在还原\n");
    @copy($backup, $target);
    exit(1);
}

echo "✅ 已内联写入，回读校验通过（指纹 {$fp} 未变）\n";
echo "\n后续步骤（务必按序）：\n";
echo "  1) 确认 AI 可用：打开站点客服发一句话，能正常回复即可\n";
echo "  2) 确认无误后删除旧密钥文件：rm -f " . rtrim(dirname($target), '/') . "/deepseek.key\n";
echo "  3) 再次确认 AI 可用（此时密钥只存在于 .php 内）\n";
echo "  4) 若第 1 步失败，用备份还原：cp -p {$backup} {$target}\n";
