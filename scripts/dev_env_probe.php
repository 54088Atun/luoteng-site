<?php
/**
 * 本地开发环境探针（只读）
 * ---------------------------------------------------------------------------
 * 输出 JSON，供 scripts/dev-check.ps1 渲染成体检报告，也可单独运行：
 *   php scripts/dev_env_probe.php
 *
 * 覆盖：PHP 版本与必需扩展、本地测试库连通性、关键配置文件/依赖是否就位。
 * 不修改任何文件，不写入数据库。
 */
declare(strict_types=1);

error_reporting(E_ALL & ~E_DEPRECATED & ~E_WARNING);
ini_set('display_errors', '0');

$root = dirname(__DIR__);

$result = [
    'php_version' => PHP_VERSION,
    'php_binary'  => PHP_BINARY,
    'php_sapi'    => PHP_SAPI,
    'php_ini'     => php_ini_loaded_file() ?: null,
    'extensions'  => [],
    'missing'     => [],
    'db'          => [
        'configured' => false,
        'ok'         => false,
        'target'     => null,
        'server'     => null,
        'tables'     => null,
        'error'      => null,
    ],
    'files'       => [],
];

// --- 必需扩展 -------------------------------------------------------------
// 与线上 PHP 8.2 对齐：缺任何一个都会让对应功能在本地静默失效
$required = ['curl', 'fileinfo', 'gd', 'json', 'mbstring', 'mysqli', 'openssl', 'pdo_mysql', 'session'];
$loaded   = array_map('strtolower', get_loaded_extensions());
foreach ($required as $ext) {
    $ok = in_array($ext, $loaded, true);
    $result['extensions'][$ext] = $ok;
    if (!$ok) {
        $result['missing'][] = $ext;
    }
}

// --- 关键文件/依赖 --------------------------------------------------------
$files = [
    'config/db_config.php'      => '本地测试库配置（不入库）',
    'config/site_config.php'    => '站点配置（不入库）',
    'api/ai-keys.local.php'     => 'DeepSeek 等密钥覆盖（不入库）',
    'api/deepseek.key'          => '密钥文件（不入库）',
    'api/mail_config.local.php' => '本地邮件配置（不入库）',
    'vendor/autoload.php'       => 'Composer 依赖',
    'frontend/node_modules'     => '前端依赖',
    'frontend/dist'             => '前端构建产物',
];
foreach ($files as $rel => $desc) {
    $result['files'][$rel] = ['exists' => file_exists($root . '/' . $rel), 'desc' => $desc];
}

// --- 本地测试库连通性 -----------------------------------------------------
$cfgFile = $root . '/config/db_config.php';
if (is_file($cfgFile)) {
    require_once $cfgFile;
    if (defined('DB_HOST') && defined('DB_NAME') && defined('DB_USER')) {
        $result['db']['configured'] = true;
        // 只暴露主机/库名，不回显口令
        $result['db']['target'] = sprintf(
            '%s/%s@%s',
            DB_USER,
            DB_NAME,
            DB_HOST
        );
        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_NAME,
            defined('DB_CHARSET') ? DB_CHARSET : 'utf8mb4'
        );
        try {
            $pdo = new PDO($dsn, DB_USER, defined('DB_PASS') ? DB_PASS : '', [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT            => 3,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $result['db']['server'] = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
            $stmt = $pdo->prepare(
                'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ?'
            );
            $stmt->execute([DB_NAME]);
            $result['db']['tables'] = (int) $stmt->fetchColumn();
            $result['db']['ok']     = true;
        } catch (Throwable $e) {
            $result['db']['error'] = $e->getMessage();
        }
    }
} else {
    $result['db']['error'] = '缺少 config/db_config.php';
}

echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), "\n";
