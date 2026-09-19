<?php
declare(strict_types=1);

/**
 * 轮换 ai-keys.local.php 中的 DeepSeek API Key
 *
 * 用途：为某个站点换上一把新密钥（例如「测试站与生产站共用同一把密钥」需要拆开时）。
 *
 * 设计要点（为什么不用手改文件）：
 *   1. 密钥是长随机串，手改容易漏字符或多带空格/换行；本脚本会 trim 并校验长度与字符集。
 *   2. 手改会留下 shell 历史与编辑器 swap 文件；本脚本用隐藏输入，密钥不进入 shell history、
 *      不落在任何临时文件、不出现在进程参数（ps）里。
 *   3. 轮换最怕「以为换了其实没换」；本脚本比对新旧密钥指纹，相同则直接报错退出。
 *
 * 用法：
 *   # 交互式（推荐）：运行后粘贴新密钥，输入不回显
 *   php deploy/security/rotate-ai-key.php /www/wwwroot/luoteng.top.test/api/ai-keys.local.php
 *
 *   # 非交互：从文件读取（读取后请立即删除该文件）
 *   php deploy/security/rotate-ai-key.php <目标文件> --from-file=/tmp/new.key
 *
 * 写盘前的密钥有效性预检（默认执行，可 --skip-preflight 关闭）：
 *   轮换最大的隐患不是「写错文件」，而是「换上一把无效密钥」——此时接口不会报错，
 *   而是静默降级到 FAQ 兜底（configured 仍为 true），表现为客服「还能答但答得不准」，
 *   很难察觉。因此脚本在写盘前用 GET /models 做一次纯认证检查（零 token 消耗），
 *   被服务商拒绝（401/403）即中止，不会动到现有配置。
 *   该检查需要 curl 扩展：若用系统自带 PHP（可能无 curl）请改用站点同款解释器，
 *   宝塔通常为 /www/server/php/82/bin/php。
 *
 * 安全设计：
 *   - 默认只做校验与预览；必须加 --apply 才写盘
 *   - 写盘前备份到 /root/ai-keys-backup-<时间戳>/（目录 0700、文件 0600）
 *   - 写盘后回读比对指纹，不一致自动还原
 *   - 全程只输出 sha256 前 12 位指纹，绝不输出密钥明文
 */

if (php_sapi_name() !== 'cli') {
    fwrite(STDERR, "本脚本仅限 CLI 运行\n");
    exit(1);
}

// ---------- 参数 ----------
$target  = '';
$fromFile = '';
$apply   = false;
$expectedPrefix = '';
$preflight = true;

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apply') {
        $apply = true;
    } elseif ($arg === '--skip-preflight') {
        $preflight = false;
    } elseif (str_starts_with($arg, '--from-file=')) {
        $fromFile = substr($arg, strlen('--from-file='));
    } elseif (str_starts_with($arg, '--expect-prefix=')) {
        $expectedPrefix = substr($arg, strlen('--expect-prefix='));
    } elseif ($arg === '-h' || $arg === '--help') {
        echo "用法：php rotate-ai-key.php <ai-keys.local.php 路径> [--from-file=<文件>] [--apply]\n";
        echo "  --from-file=<文件>   从文件读取新密钥（默认交互式隐藏输入）\n";
        echo "  --expect-prefix=<p>  新密钥必须以该前缀开头（可选，用于防呆）\n";
        echo "  --skip-preflight     跳过写盘前的密钥有效性预检（默认执行预检）\n";
        echo "  --apply              实际写盘（不加则只预览）\n";
        exit(0);
    } elseif ($arg[0] !== '-') {
        $target = $arg;
    } else {
        fwrite(STDERR, "未知参数：$arg\n");
        exit(2);
    }
}

if ($target === '' || !is_file($target)) {
    fwrite(STDERR, "错误：请提供存在的 ai-keys.local.php 路径\n");
    exit(1);
}

// ---------- 1. 读取现有配置 ----------
$cfg = require $target;
if (!is_array($cfg) || !isset($cfg['deepseek']['apiKey'])) {
    fwrite(STDERR, "错误：{$target} 结构异常，缺少 deepseek.apiKey\n");
    exit(1);
}
$oldKey = (string) $cfg['deepseek']['apiKey'];
if (strlen($oldKey) < 20) {
    fwrite(STDERR, "错误：现有密钥读取失败或过短（长度 " . strlen($oldKey) . "）\n");
    exit(1);
}
$oldFp = substr(hash('sha256', $oldKey), 0, 12);

echo "目标文件：" . $target . "\n";
echo "当前密钥指纹：" . $oldFp . "（长度 " . strlen($oldKey) . "）\n";
echo "当前 endpoint：" . (string) ($cfg['deepseek']['endpoint'] ?? '(未设置)') . "\n";
echo "\n";

// ---------- 2. 获取新密钥 ----------
if ($fromFile !== '') {
    if (!is_file($fromFile)) {
        fwrite(STDERR, "错误：找不到密钥文件 {$fromFile}\n");
        exit(1);
    }
    $newKey = trim((string) file_get_contents($fromFile));
    echo "已从文件读取新密钥：{$fromFile}\n";
} else {
    if (!function_exists('shell_exec')) {
        fwrite(STDERR, "错误：无法隐藏输入（shell_exec 不可用），请改用 --from-file\n");
        exit(1);
    }
    echo "请粘贴新的 API Key，然后回车（输入不会回显，也不会进入 shell 历史）：\n> ";
    shell_exec('stty -echo 2>/dev/null');
    $newKey = trim((string) fgets(STDIN));
    shell_exec('stty echo 2>/dev/null');
    echo "\n";
}

// ---------- 3. 校验新密钥 ----------
if ($newKey === '') {
    fwrite(STDERR, "错误：新密钥为空，已中止\n");
    exit(1);
}
if (strlen($newKey) < 20) {
    fwrite(STDERR, "错误：新密钥过短（" . strlen($newKey) . " 字节），疑似粘贴不完整，已中止\n");
    exit(1);
}
// DeepSeek key 形如 sk-<base64url>，只允许可见 ASCII，避免粘进换行/引号/中文标点
if (!preg_match('/^[A-Za-z0-9_\-\.]+$/', $newKey)) {
    fwrite(STDERR, "错误：新密钥含非预期字符（可能粘入了空格、引号或换行），已中止\n");
    exit(1);
}
if ($expectedPrefix !== '' && !str_starts_with($newKey, $expectedPrefix)) {
    fwrite(STDERR, "错误：新密钥未以 '{$expectedPrefix}' 开头，已中止\n");
    exit(1);
}

$newFp = substr(hash('sha256', $newKey), 0, 12);
echo "新密钥指纹：" . $newFp . "（长度 " . strlen($newKey) . "）\n";

// 关键防呆：新旧相同说明根本没换（最常见是复用了同一把），必须拦住
if (hash_equals(hash('sha256', $oldKey), hash('sha256', $newKey))) {
    fwrite(STDERR, "\n错误：新密钥与当前密钥完全相同，无需轮换（或粘贴了旧密钥），已中止\n");
    exit(1);
}
echo "✓ 新旧密钥不同，可以轮换\n";

// ---------- 4. 组装新配置 ----------
$new = [
    'default' => $cfg['default'] ?? 'deepseek',
    'timeout' => $cfg['timeout'] ?? 10,
    'deepseek' => [
        'apiKey'   => $newKey,
        'endpoint' => $cfg['deepseek']['endpoint'] ?? 'https://api.deepseek.com/chat/completions',
        'model'    => $cfg['deepseek']['model'] ?? 'deepseek-chat',
    ],
];

$dropped = [];
if (isset($cfg['sslVerify'])) { $dropped[] = 'sslVerify（顶层）'; }
if (isset($cfg['deepseek']['sslVerify'])) { $dropped[] = 'deepseek.sslVerify'; }
foreach ($dropped as $d) {
    echo "⚠️  检测到 {$d}，改写时会移除（不设置即为严格证书校验）\n";
}

if (!$apply) {
    echo "\n（预览模式，未写盘。确认无误后加 --apply 执行）\n";
    echo "注意：--apply 时会先向服务商预检密钥有效性，再写盘；\n";
    echo "      写盘后仍需验证 AI 可用，最后才在服务商控制台作废旧密钥。\n";
    exit(0);
}

// ---------- 4.5 预检：写盘前向服务商验证新密钥 ----------
// 为什么必须做这一步：换上一把无效密钥后，chatbot / ai-proxy 不会把错误暴露给访客，
// 而是静默降级到 FAQ 兜底（configured 仍为 true），表现为「客服还能回答但答得不准」，
// 很难第一时间察觉。此处在写盘前拦住，避免线上 AI 悄悄失效。
// 采用 GET /models：纯认证检查，不消耗任何 token（已实测：有效=200，无效=401）。
if ($preflight) {
    echo "\n预检：向服务商校验新密钥（GET /models，不消耗 token）…\n";
    $endpoint = $new['deepseek']['endpoint'];

    if (!function_exists('curl_init')) {
        echo "  ⚠️  当前 PHP 无 curl 扩展，无法预检。\n";
        echo "     建议改用与站点一致的解释器重跑（宝塔通常为 /www/server/php/82/bin/php），\n";
        echo "     或轮换后立即手工验证 AI 是否可用。\n";
    } else {
        $probeUrl = (string) preg_replace('#/chat/completions/?$#', '/models', $endpoint);
        if ($probeUrl === $endpoint) {
            echo "  ⚠️  endpoint 非标准 chat/completions，无法推导校验地址，跳过预检\n";
        } else {
            $ch = curl_init($probeUrl);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 20,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $newKey],
            ]);
            curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err  = curl_error($ch);
            curl_close($ch);

            if ($code === 200) {
                echo "  ✓ 新密钥有效（HTTP 200）\n";
            } elseif ($code === 401 || $code === 403) {
                fwrite(STDERR, "  ✗ 新密钥被服务商拒绝（HTTP {$code}），已中止，未修改任何文件\n");
                fwrite(STDERR, "    常见原因：密钥复制不完整、已被停用或删除、不属于当前账号。\n");
                exit(1);
            } else {
                fwrite(STDERR, "  ✗ 预检未通过（HTTP {$code}" . ($err !== '' ? "，{$err}" : '') . "）\n");
                fwrite(STDERR, "    这通常说明网络或服务商侧异常，无法据此判定密钥无效。\n");
                fwrite(STDERR, "    确认网络正常后可加 --skip-preflight 跳过预检。\n");
                exit(1);
            }
        }
    }
}

// ---------- 5. 备份 ----------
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
echo "\n已备份旧配置：" . $backup . "\n";

// ---------- 6. 写盘 ----------
$body = "<?php\n"
      . "// AI 密钥配置（密钥内联；本文件不入库，且为 .php，Nginx 不会输出其源码）\n"
      . "// 请勿添加 sslVerify 键：不设置即为严格证书校验（VERIFYPEER=true / VERIFYHOST=2）。\n"
      . "return " . var_export($new, true) . ";\n";

if (@file_put_contents($target, $body) === false) {
    fwrite(STDERR, "错误：写入失败，正在还原\n");
    @copy($backup, $target);
    exit(1);
}
@chmod($target, 0640);

// ---------- 7. 回读校验 ----------
try {
    $check = require $target;
} catch (\Throwable $e) {
    fwrite(STDERR, "错误：新文件解析失败（" . $e->getMessage() . "），正在还原\n");
    @copy($backup, $target);
    exit(1);
}
$readKey = (string) ($check['deepseek']['apiKey'] ?? '');
if (!hash_equals(hash('sha256', $newKey), hash('sha256', $readKey))) {
    fwrite(STDERR, "错误：回读指纹不一致，正在还原\n");
    @copy($backup, $target);
    exit(1);
}

echo "✅ 已轮换，回读校验通过（新指纹 {$newFp}）\n";
echo "\n后续步骤（务必按序）：\n";
echo "  1) 立即验证 AI 可用（下面这条命令会真实调用一次，消耗极少量额度）：\n";
echo "     curl -s -X POST -H 'Content-Type: application/json' \\\n";
echo "       -d '{\"message\":\"密钥轮换后连通性自检\"}' https://<本站域名>/api/chatbot.php\n";
echo "     期望看到 \"configured\":true 且回复为模型生成文本。\n";
echo "  2) 验证通过后，去服务商控制台作废【旧】密钥（指纹 {$oldFp}）。\n";
echo "  3) 若第 1 步失败，用备份还原：\n";
echo "     cp -p {$backup} {$target}\n";
echo "  4) 若用了 --from-file，请删除该文件：rm -f <密钥文件>\n";
if ($fromFile !== '') {
    echo "\n⚠️  提醒：本次使用了 --from-file={$fromFile}，请立即删除该文件。\n";
}
