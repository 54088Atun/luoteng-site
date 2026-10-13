<?php
require_once __DIR__ . '/config/db_config.php';
require_once __DIR__ . '/lib/image_utils.php';
require_once __DIR__ . '/lib/client_ip.php';

// ===== 时区统一（务必早于任何时间计算）=====
// 服务器 php.ini 未设置 date.timezone 时，PHP 默认回退 UTC，
// 而 MySQL 使用系统时区（东八区），两者相差 8 小时。
// 这会让 email_token_lib 的令牌过期判断（strtotime(expires_at) < time()）失效：
// 由 MySQL NOW() 生成的 1 小时有效期，被 PHP 按 UTC 解析后实际变成约 9 小时。
// 此处显式对齐到站点所在的东八区，与 MySQL 保持一致。
// 诊断脚本：php scripts/diag_timezone.php
if (!ini_get('date.timezone')) {
    ini_set('date.timezone', 'Asia/Shanghai');
}
date_default_timezone_set('Asia/Shanghai');

error_reporting(0);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');

// === CORS 动态 Origin + Credentials（阶段 B） ===
// 生产/测试域名 + 本地 Vite 开发服务器
$allowed_origins = [
    'https://luoteng.top',
    'https://www.luoteng.top',
    'https://test.luoteng.top',
    'http://localhost:5173',
    'http://127.0.0.1:5173',
];
$request_origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($request_origin && in_array($request_origin, $allowed_origins, true)) {
    header("Access-Control-Allow-Origin: {$request_origin}");
    header('Access-Control-Allow-Credentials: true');
} else {
    // 未知来源降级为公开读取（不可携带 Cookie）
    header('Access-Control-Allow-Origin: *');
}
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token, X-Requested-With, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// === Session Cookie 安全加固（CSRF 浏览器级防御） ===
// SameSite=Lax：阻止跨站 POST/表单提交携带 Cookie，覆盖前台所有写接口
// HttpOnly：防止 JS 读取 PHPSESSID，缓解 XSS 窃取会话
// Secure：按实际传输协议自适应 —— HTTPS 连接标 Secure 仅走加密通道；
// HTTP 明文访问时降级为非 Secure，否则浏览器不会回传 Cookie，
// 会出现「登录成功但页面仍显示未登录」（http 未强制跳 https 时必现）。
$is_https = (
    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['REQUEST_SCHEME'] ?? '') === 'https')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
    || (($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '') === 'on')
);

// === Redis 初始化（必须早于 session_start，顺序不可调换） ===
// PHP 要求 session.save_handler 在会话启动**之前**设置：会话已 active 后再
// ini_set 会被静默忽略。本段原先位于 session_start() 之后，导致
// RedisCache::initSession() 完全失效，session 始终落在文件里
// （实测 save_handler 恒为 files、Redis 中无 PHPREDIS_SESSION 键）。
// 上移到此处后 session 才真正由 Redis 托管，登录态不再受单机文件限制。
//
// 两处兜底：
//   - 无 redis_config.php 时（如本地开发）本段为空操作，行为与以前一致；
//   - Redis 不可用时 initSession() 直接返回，save_handler 保持 files 自动降级，
//     不会因为 Redis 故障导致无法登录。
$redisConfigFile = __DIR__ . '/redis_config.php';
if (file_exists($redisConfigFile)) {
    require_once $redisConfigFile;
    if (function_exists('redis_init')) {
        redis_init();
    }
}

session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'domain'   => '',
    'secure'   => $is_https,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

// === 全局错误处理（生产环境兜底） ===
// 仅 Web 环境启用；CLI（Workerman 等）保留各自 handler，避免冲突
if (php_sapi_name() !== 'cli') {
    // 未捕获异常：记录日志并统一返回 JSON
    set_exception_handler(function (Throwable $e) {
        error_log('[FATAL] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['ok' => false, 'msg' => '服务器内部错误'], JSON_UNESCAPED_UNICODE);
        exit;
    });

    // 致命错误（E_ERROR/E_PARSE 等无法在错误发生时回调）：
    // 通过 shutdown 函数检查 error_get_last() 兜底
    register_shutdown_function(function () {
        $e = error_get_last();
        if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
            error_log('[FATAL] ' . $e['message'] . ' @ ' . $e['file'] . ':' . $e['line']);
            if (!headers_sent()) {
                http_response_code(500);
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode(['ok' => false, 'msg' => '服务器内部错误'], JSON_UNESCAPED_UNICODE);
        }
    });
}

// === 会话空闲超时（30 分钟无操作自动失效） ===
// 记录上次活跃时间，超时则销毁会话并清除登录态
if (isset($_SESSION['user_id'])) {
    $now = time();
    $last = $_SESSION['last_activity'] ?? $now;

    if ($now - $last > 1800) {
        // 超时：销毁会话，前端检查到未登录会跳转
        session_unset();
        session_destroy();
        // 重建空会话，避免后续代码访问失效的 $_SESSION
        session_start();
        $_SESSION = [];
    } else {
        $_SESSION['last_activity'] = $now;
    }
}

function db(): PDO {
    static $pdo = null;
    static $lastUsed = 0;

    if ($pdo === null) {
        $pdo = db_connect();
        $lastUsed = time();
        return $pdo;
    }

    // 长驻进程（Workerman WS worker 等）里 static $pdo 会被长期复用，
    // 而 MySQL 会按 wait_timeout 回收空闲连接（表现为 2006 "MySQL server has gone away"），
    // 之后所有查询持续失败，例如麻将 join_room 直接 500、连接永远"未在任何房间"。
    // 故空闲较久时先探活，失败即重连；HTTP（每请求新进程）几乎不触发该分支。
    $now = time();
    if ($now - $lastUsed >= 30) {
        try {
            $pdo->query('SELECT 1');
        } catch (\PDOException $e) {
            $pdo = db_connect();
        }
    }
    $lastUsed = $now;

    return $pdo;
}

/**
 * 建立一个新的数据库连接（供 db() 首次连接与探活失败后重连使用）
 */
function db_connect(): PDO {
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
    return new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
}

/**
 * 分页查询封装
 * @param string $sql   SQL 查询语句（不含 LIMIT），如 'SELECT * FROM table WHERE status=?'
 * @param array  $params 绑定参数数组
 * @param int    $page   页码（1-based）
 * @param int    $per_page 每页条数，默认 20
 * @return array ['rows'=>[...], 'total'=>int, 'page'=>int, 'per_page'=>int, 'total_pages'=>int]
 */
function db_paginate($sql, $params = [], $page = 1, $per_page = 20) {
    $pdo = db();
    $page = max(1, intval($page));
    $per_page = max(1, intval($per_page));

    // 总数
    $count_sql = 'SELECT COUNT(*) FROM (' . $sql . ') AS _count_sub';
    $stmt = $pdo->prepare($count_sql);
    $stmt->execute($params);
    $total = (int)$stmt->fetchColumn();

    // 分页查询
    $offset = ($page - 1) * $per_page;
    $stmt = $pdo->prepare($sql . ' LIMIT ' . $per_page . ' OFFSET ' . $offset);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $total_pages = max(1, ceil($total / $per_page));
    return [
        // 旧格式兼容
        'rows'        => $rows,
        'total'       => $total,
        'page'        => $page,
        'per_page'    => $per_page,
        'total_pages' => $total_pages,
        // 新格式（阶段 B 统一）
        'list'        => $rows,
        'pageSize'    => $per_page,
        'totalPages'  => $total_pages,
    ];
}

function json_out(array $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * 统一 API 响应格式（阶段 B）：{ success: bool, data: any, message: string }
 */
function json_response(bool $success, $data = null, string $message = '', int $code = 200): void {
    json_out(['success' => $success, 'data' => $data, 'message' => $message], $code);
}

function json_success($data = null, string $message = '操作成功', int $code = 200): void {
    json_response(true, $data, $message, $code);
}

function json_error(string $message = '操作失败', $data = null, int $code = 400): void {
    json_response(false, $data, $message, $code);
}

function get_post(): array {
    $raw = file_get_contents('php://input');
    $decoded = json_decode($raw, true);
    return match(true) {
        is_array($decoded) => $decoded,
        default            => $_POST,
    };
}

function h(?string $s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function safe_error(string $logMsg, string $userMsg = '服务器内部错误'): void {
    error_log($logMsg);
    json_out(data: ['ok' => false, 'msg' => $userMsg], code: 500);
}

/** 限流文件路径（按 动作 + 作用域 + 客户端 IP） */
function ratelimit_file(string $action, string $scope = ''): string {
    // client_ip()：接入 CDN 后取 CDN 透传的真实客户端 IP，未启用时等价于 REMOTE_ADDR
    // （见 lib/client_ip.php）。不直读 REMOTE_ADDR，否则所有人共用回源 IP 互相误伤。
    $ip  = client_ip();
    $key = 'rl_' . $action . ($scope !== '' ? '_' . $scope : '') . '_'
         . str_replace([':', '.'], '_', $ip);
    return sys_get_temp_dir() . '/rl_' . md5($key) . '.txt';
}

/**
 * 只读检查限流：返回剩余等待秒数（0 = 未超限，可继续）。
 *
 * 与 ratelimit() 的区别：**不写文件**，因此「检查」本身不消耗配额。
 * 用于「先校验输入、通过后再计数」的场景（见 forgot_password.php）。
 *
 * 边界语义：`count < $max` 才放行，即窗口内**恰好允许 $max 次**。
 * 必须与旧实现（增量后 `count > $max` 才拦）保持一致，否则等于把全站
 * 每个接口的额度都放宽一次 —— 这正是本函数首版写成 `<=` 时引入的回归。
 */
function ratelimit_peek(string $action, int $max = 10, int $window = 60, string $scope = ''): int {
    $file = ratelimit_file($action, $scope);
    $now  = time();
    $data = @json_decode(@file_get_contents($file), true);
    if (!is_array($data) || !isset($data['ts'], $data['count'])) return 0;

    $elapsed = $now - (int)$data['ts'];
    // ts 落在未来（服务器时钟被 NTP 回拨、或容器迁移后时间跳变）时，
    // `$window - $elapsed` 会算出一个远超窗口的等待秒数。曾实测到
    // 「约 481 分钟后再试」——等于把用户/IP 无故锁死数小时。
    // 这种状态一律视为「窗口不可信」直接放行，随后 ratelimit_hit() 会把
    // 窗口重置到当前时间，状态自愈。
    if ($elapsed < 0) return 0;
    if ($elapsed > $window) return 0;         // 窗口已滚动，视为放行
    if ((int)$data['count'] < $max) return 0; // 未达上限
    return max(1, $window - $elapsed);        // 剩余等待秒数
}

/** 记录一次调用（消耗一个配额） */
function ratelimit_hit(string $action, int $window = 60, string $scope = ''): void {
    $file = ratelimit_file($action, $scope);
    $now  = time();
    $data = @json_decode(@file_get_contents($file), true) ?: ['ts' => $now, 'count' => 0];

    // 窗口过期、或 ts 落在未来（时钟回拨，见 ratelimit_peek 注释）时重置窗口。
    // 后者必须一并处理，否则未来时间戳会让 `> $window` 恒为 false，
    // count 只增不减，配额永远回不到正常值。
    $bad = ($now - (int)($data['ts'] ?? 0) > $window) || ($now < (int)($data['ts'] ?? 0));
    if ($bad) {
        $data = ['ts' => $now, 'count' => 1];
    } else {
        $data['count'] = (int)($data['count'] ?? 0) + 1;
    }
    @file_put_contents($file, json_encode($data), LOCK_EX);
}

/** 剩余秒数 → 中文等待提示（如「约 25 分钟」「45 秒」） */
function ratelimit_wait_text(int $seconds): string {
    if ($seconds >= 120) return '约 ' . (int)ceil($seconds / 60) . ' 分钟';
    if ($seconds >= 60)  return '约 1 分钟';
    return max(1, $seconds) . ' 秒';
}

/**
 * 限流：检查 + 记数 + 超限返回 429。
 *
 * 超限响应同时携带：
 *   code        = 'rate_limited'（供前端区分「限流」与「验证码错误」）
 *   retry_after = 剩余秒数（供前端显示倒计时）
 * 并设置标准的 Retry-After 头。
 *
 * 注意：本函数会**立即记数**，因此调用它就意味着消耗一次配额。
 * 若希望「校验通过后才计数」，请改用 ratelimit_peek() + ratelimit_hit()。
 */
function ratelimit(string $action, int $max = 10, int $window = 60, string $scope = ''): void {
    $wait = ratelimit_peek($action, $max, $window, $scope);
    if ($wait > 0) {
        if (!headers_sent()) {
            header('Retry-After: ' . $wait);
        }
        json_out([
            'ok'          => false,
            'code'        => 'rate_limited',
            'msg'         => '操作过于频繁，请稍后再试（' . ratelimit_wait_text($wait) . '后可重试）',
            'retry_after' => $wait,
        ], 429);
    }
    ratelimit_hit($action, $window, $scope);
}

/**
 * 检查当前 IP 是否因登录失败过多被锁定
 * 规则：5 分钟内失败 5 次，锁定 15 分钟
 */
function check_login_lock(): void {
    $ip   = client_ip();
    $key  = 'login_fail_' . str_replace([':', '.'], '_', $ip);
    $file = sys_get_temp_dir() . '/rl_' . md5($key) . '.txt';
    $now  = time();

    if (!file_exists($file)) {
        return;
    }

    $data = @json_decode(@file_get_contents($file), true);
    if (!$data) {
        return;
    }

    // 仍在锁定期内
    if (!empty($data['locked_until']) && $data['locked_until'] > $now) {
        $remain = ceil(($data['locked_until'] - $now) / 60);
        json_out(data: ['ok' => false, 'msg' => "登录尝试次数过多，请 {$remain} 分钟后再试"], code: 429);
    }

    // 观察窗口已过期，清理旧记录
    if (!empty($data['window_start']) && ($now - $data['window_start']) > 300) {
        @unlink($file);
    }
}

/**
 * 记录一次登录失败，达到阈值则锁定 IP
 */
function record_login_fail(): void {
    $ip   = client_ip();
    $key  = 'login_fail_' . str_replace([':', '.'], '_', $ip);
    $file = sys_get_temp_dir() . '/rl_' . md5($key) . '.txt';
    $now  = time();

    $data = @json_decode(@file_get_contents($file), true) ?: [
        'window_start' => $now,
        'count'        => 0,
        'locked_until' => 0,
    ];

    // 观察窗口（5 分钟）过期则重置
    if (($now - $data['window_start']) > 300) {
        $data = ['window_start' => $now, 'count' => 0, 'locked_until' => 0];
    }

    $data['count']++;

    // 5 分钟内失败 5 次，锁定 15 分钟
    if ($data['count'] >= 5) {
        $data['locked_until'] = $now + 900;
    }

    @file_put_contents($file, json_encode($data), LOCK_EX);
}

/**
 * 登录成功后清理当前 IP 的失败记录
 */
function clear_login_fail(): void {
    $ip   = client_ip();
    $key  = 'login_fail_' . str_replace([':', '.'], '_', $ip);
    $file = sys_get_temp_dir() . '/rl_' . md5($key) . '.txt';
    @unlink($file);
}

// Redis 查询缓存辅助（Redis 不可用时静默降级）
function cache_get(string $key): ?array {
    if (!class_exists('RedisCache')) return null;
    $redis = RedisCache::instance();
    return $redis->isAvailable() ? $redis->get($key) : null;
}

function cache_set(string $key, array $data, int $ttl = 300): void {
    if (!class_exists('RedisCache')) return;
    $redis = RedisCache::instance();
    if ($redis->isAvailable()) {
        $redis->set($key, $data, $ttl);
    }
}

function cache_delete(string $key): void {
    if (!class_exists('RedisCache')) return;
    $redis = RedisCache::instance();
    if ($redis->isAvailable()) {
        $redis->delete($key);
    }
}

function cache_delete_prefix(string $prefix): void {
    // 内容变更时同步失效 AI 客服的「站点内容摘要」缓存。
    // 语义一致：cache_delete_prefix 是本项目「内容已变更」的统一信号，
    // 摘要正是作品内容派生出的缓存，因此挂在这里可覆盖全部 16 个调用点
    // （后台作品增删改 / 分类标签变更 / 投稿审核落库 / 评论增删）。
    //
    // 必须放在 Redis 判断之前：无 Redis 环境下摘要用的是文件缓存，
    // 同样需要失效（早前的 return 会让摘要一直陈旧到 TTL 到期）。
    // 摘要路径规则只在 site_digest_flush() 内定义一处，此处懒加载避免重复实现。
    if (str_starts_with($prefix, 'artworks:')) {
        if (!function_exists('site_digest_flush')) {
            // 懒加载：避免基础配置层在加载期就依赖业务库（首次后不再 stat）
            $digestLib = __DIR__ . '/api/site_digest_lib.php';
            if (is_file($digestLib)) {
                require_once $digestLib;
            }
        }
        if (function_exists('site_digest_flush')) {
            site_digest_flush();
        }
    }

    if (!class_exists('RedisCache')) return;
    $redis = RedisCache::instance();
    if ($redis->isAvailable()) {
        $redis->deleteByPrefix($prefix);
    }
}

/**
 * 记录管理员操作日志
 * 失败静默不报错，不影响业务流程
 */
function admin_log(string $action, string $detail = ''): void {
    try {
        $pdo = db();
        $adminId   = $_SESSION['user_id'] ?? 0;
        $adminName = $_SESSION['username'] ?? 'unknown';
        $ip        = client_ip();
        $stmt = $pdo->prepare(
            'INSERT INTO admin_logs (admin_id, admin_name, action, detail, ip) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$adminId, $adminName, $action, $detail, $ip]);
    } catch (\Exception $e) {
        // 静默失败，不报错
    }
}

/**
 * 清理指定天数之前的管理员操作日志。
 *
 * 保留策略：日志默认永久保留，只在后台手动触发清理时才会删除。
 * 这里不对 keepDays 做下限夹取以外的处理 —— 传 1 表示「只保留今天」。
 *
 * @param int $keepDays 保留天数（自动夹取到 1-3650）
 * @return int 删除行数；失败返回 0
 */
function admin_logs_purge(int $keepDays): int {
    $keepDays = max(1, min(3650, $keepDays));
    try {
        $stmt = db()->prepare(
            'DELETE FROM admin_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)'
        );
        $stmt->execute([$keepDays]);
        return $stmt->rowCount();
    } catch (Throwable $e) {
        error_log('[ADMIN_LOGS] 清理失败: ' . $e->getMessage());
        return 0;
    }
}

/**
 * 清空全部管理员操作日志（含今天）。
 *
 * 与 admin_logs_purge 的区别：按天数清理存在下限 1 天，当天的记录永远删不掉；
 * 本函数用于「彻底清空」场景，由前端做二次输入确认后才调用。
 *
 * 注意：调用方应在删除**之后**再写一条 admin_log，否则这条审计记录会被自己删掉。
 *
 * @return int 删除行数；失败返回 0
 */
function admin_logs_purge_all(): int {
    try {
        return db()->exec('DELETE FROM admin_logs');
    } catch (Throwable $e) {
        error_log('[ADMIN_LOGS] 清空失败: ' . $e->getMessage());
        return 0;
    }
}

/**
 * 生成 CSRF Token 并存入 Session
 */
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * 校验 CSRF Token（纯判定，返回 bool，不输出不退出）
 *
 * 优先从 X-CSRF-Token Header 获取，其次从 POST body / multipart 获取。
 *
 * 拆出纯判定版本的原因同 admin_gate()：SSE 流式端点已发出 text/event-stream
 * 头之后不能再 json_out()，否则 JSON 会混进事件流。流式端点用 csrf_ok()
 * 拿结论后自行转成 error/done 帧。
 */
function csrf_ok(): bool {
    $token = '';

    // 1. Header（主要通道，AJAX fetch 附加）
    if (!empty($_SERVER['HTTP_X_CSRF_TOKEN'])) {
        $token = (string)$_SERVER['HTTP_X_CSRF_TOKEN'];
    }
    // 2. multipart/form-data（文件上传等场景）
    elseif (!empty($_POST['csrf_token'])) {
        $token = (string)$_POST['csrf_token'];
    }

    $expected = (string)($_SESSION['csrf_token'] ?? '');

    // hash_equals：定时安全比较，避免逐字符比较泄漏令牌
    return !($token === '' || $expected === '' || !hash_equals($expected, $token));
}

/**
 * 校验 CSRF Token（失败即 403 + JSON 输出并退出）
 * 优先从 X-CSRF-Token Header 获取，其次从 POST body / multipart 获取
 *
 * 失败时额外返回 code=csrf，供前端识别并自动刷新令牌后重试一次。
 *
 * 为什么需要这个标记：会话在多条路径上会被清空（退出登录、空闲超时、
 * user_id 失效）。客户端缓存的令牌随之作废，但若只返回一个笼统的 403，
 * 前端无法判断该刷新令牌，用户便会陷入「怎么点都失败」的死局 ——
 * 且因为失败信息与验证码错误混在一起，现象会被误读成「验证码有问题」。
 */
function verify_csrf(): void {
    if (!csrf_ok()) {
        json_out(['ok' => false, 'code' => 'csrf', 'msg' => '登录状态已更新，请重试'], 403);
    }
}

/**
 * 清空当前会话、更换会话 ID，返回**新会话**的 CSRF Token。
 *
 * 用于「会话中的 user_id 已失效 / 主动退出」等场景。
 *
 * 关键点：必须在清空**之后**再取令牌。旧写法（先取令牌再 session_destroy）
 * 会把属于「已销毁会话」的令牌下发给客户端，客户端拿它做的每一次写操作
 * 都会 403 —— 这正是「忘记密码怎么点都没反应」的直接成因。
 *
 * 实现上不调用 session_destroy() 再 session_start()（同一请求内重复启动
 * 会话存在行为差异），改用「清数据 + 换 ID」达到等价效果：
 * 旧会话文件被删除，新 ID 下无任何数据。
 */
function session_fresh_start(): string {
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION = [];
        if (!headers_sent()) {
            session_regenerate_id(true);
        }
    }
    return csrf_token();
}

/**
 * 敏感词词表（唯一来源）
 *
 * 抽成独立函数的原因：除「是否命中」外，投稿图片预筛（P2-2）还需要把
 * **具体命中了哪些词**展示给审核员，避免审核员只看到一个「可疑」标记而无从判断。
 * 词表本身保持单一来源，政治/色情/广告/辱骂四类共用同一份。
 */
function sensitive_word_list(): array {
    static $raw = null;
    if ($raw === null) {
        $raw = [
            // ========== 政治类 ==========
            '法轮功', '法轮大法', '李洪志', '六四事件', '天安门事件', '达赖喇嘛',
            '藏独', '疆独', '台独', '港独', '东突', '反共', '反华',
            '颠覆国家政权', '煽动颠覆', '分裂国家',
            // ========== 色情类 ==========
            '裸聊', '成人网站', '色情', '淫秽', '情色', '黄片', 'AV女优',
            '一夜情', '约炮', '援交', '卖淫', '嫖娼', '招嫖', '性交',
            '口交', '肛交', '做爱', '自慰', '手淫', '性虐', 'SM调教',
            '强奸', '迷奸', '轮奸', '偷拍裙底', '偷拍视频',
            // ========== 广告/垃圾信息类 ==========
            '代开发票', '办证', '刻章', '高利贷', '快速贷款', '无抵押贷款',
            '六合彩', '时时彩', '赌博网站', '澳门赌场', '真人视讯',
            '加微信', '加扣扣', '免费观看', '点击链接',
            // ========== 辱骂/攻击类 ==========
            '操你妈', '去你妈的', 'cnm', '草泥马', '傻逼', '傻叉', '脑残',
            '婊子', '贱人', '畜生', '人渣', '狗日的', '王八蛋',
            '龟孙子', '娘炮', '妈的', '他妈的',
            // ========== 赌博/毒品补充（投稿与内容安全审核共用） ==========
            '百家乐', '赌球', '网赌', '下注平台', '博彩app', '真人娱乐场', '拉人下注',
            '冰毒', '海洛因', '摇头丸', '可卡因', '大麻', '罂粟', '鸦片', '吗啡',
            '迷药', '催情水', '听话水', '神仙水', '迷奸水',
        ];
    }
    return $raw;
}

/**
 * 词表编译后的匹配正则（一次性构建并缓存）。
 * 用单个 OR 正则而非逐词遍历：调用方（图片元数据/OCR 文本）可能一次判多段文本。
 */
function sensitive_word_pattern(): string {
    static $pattern = null;
    if ($pattern === null) {
        $escaped = array_map(function ($w) {
            return preg_quote($w, '/');
        }, sensitive_word_list());
        $pattern = '/' . implode('|', $escaped) . '/i';
    }
    return $pattern;
}

/**
 * 返回文本中命中的敏感词（去重，保持出现顺序）。
 *
 * @return string[] 空数组表示未命中
 */
function sensitive_word_hits(string $text): array {
    if ($text === '') return [];
    $m = [];
    if (!preg_match_all(sensitive_word_pattern(), $text, $m)) return [];
    return array_values(array_unique($m[0]));
}

/**
 * 敏感词检测
 * 检查输入文本是否包含敏感词（政治/色情/广告/辱骂类），返回 true 表示命中
 */
function sensitive_words(string $text): bool {
    return sensitive_word_hits($text) !== [];
}
