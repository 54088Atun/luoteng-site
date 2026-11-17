<?php
require_once __DIR__ . '/../config.php';

// ---- 阿里云 CDN 不接受 PATCH ----
// 线上 PATCH 会被 CDN 直接以 400 拒绝（X-Swift-Error: request parse msg error），
// 请求根本到不了 PHP。前端 useApi 改发 POST + X-HTTP-Method-Override: PATCH，
// 这里在入口处还原真实方法，各接口仍按 PATCH 分支处理，无需逐个改写。
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $methodOverride = strtoupper(trim((string)($_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] ?? '')));
    if (in_array($methodOverride, ['PATCH', 'PUT', 'DELETE'], true)) {
        $_SERVER['REQUEST_METHOD'] = $methodOverride;
    }
}

// ---- 匿名 GET 响应缓存（只在显式调用的只读列表端点生效） ----
// 背景：2C2G 上 20 并发时 P95 约 350–450ms，主因是重复 SQL + JSON 序列化把 CPU 打满。
// 这里做一层进程内文件缓存，只缓存「无 Cookie 的 GET」，TTL 很短（默认 20s），
// 命中直接回放 JSON，不连数据库。带 Cookie（已登录）的请求一律不走缓存，
// 避免把个性化字段或权限差异写进公共缓存。
// 写操作不入缓存；管理端改动最多 20s 后自然过期，不做主动失效。
function api_cache_enable(string $ns, int $ttl = 20): void {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') return;
    if (!empty($_COOKIE)) return;
    if (($_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] ?? '') !== '') return;
    if ($ttl <= 0) return;

    $dir  = rtrim(sys_get_temp_dir(), '/\\') . '/luto-api-cache';
    $key  = sha1($ns . '|' . ($_SERVER['QUERY_STRING'] ?? ''));
    $file = $dir . '/' . $key . '.json';

    if (is_file($file) && (time() - (int)@filemtime($file)) < $ttl) {
        header('Content-Type: application/json; charset=utf-8');
        header('X-Api-Cache: HIT');
        @readfile($file);
        exit;
    }

    header('X-Api-Cache: MISS');
    ob_start();
    register_shutdown_function(static function () use ($dir, $file): void {
        $body = ob_get_contents();
        if (!is_string($body) || $body === '') return;
        if (http_response_code() !== 200) return;
        if (strpos($body, '"success":false') !== false) return;
        if (!is_array(json_decode($body, true))) return;
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        $tmp = $file . '.' . getmypid();
        if (@file_put_contents($tmp, $body) !== false) @rename($tmp, $file);

        // 低概率清理：缓存文件按 query 维度增长，过期文件不会再被命中，
        // 每 100 次写入顺手删掉 1 小时前的旧文件，避免 /tmp 里无限堆积。
        if (random_int(1, 100) === 1) {
            foreach ((array)@glob($dir . '/*.json') as $old) {
                if (time() - (int)@filemtime($old) > 3600) @unlink($old);
            }
        }
    });
}

// ---- A-09 后台可写模块集合（key → 展示名） ----
const ADMIN_MODULES = [
    'users'         => '用户管理',
    'mail'          => '邮件管理',
    'visits'        => '访问日志',
    'artworks'      => '作品管理',
    'categories'    => '分类标签',
    'comments'      => '评论管理',
    'feedback'      => '反馈管理',
    'announcements' => '公告管理',
    'changelog'     => '日志管理',
    'mahjong'       => '麻将管理',
    'maintenance'   => '维护管理',
    'config'        => '站点配置',
    'nav'           => '导航管理',
    'backup'        => '数据备份',
    'media'         => '媒体库',
    'banners'       => '轮播管理',
    'ai'            => 'AI 文案助手',
    'review'        => '投稿审核',
    'export'        => '导出限免',
    'kb'            => '知识库',
    'agent'         => '筒长 Agent',
    'billing'       => '会员与订单',
    'complaints'    => '投诉工单',
    'sources'       => '采集源管理',
    'ingest'        => '采集任务',
    'licenses'      => '许可字典',
];

/**
 * 脚本名 → 模块映射（供 require_admin 自动做模块级写门禁；null = 不限制）。
 * 注意：读操作走 require_backend，不受此处影响。
 */
function current_admin_module(): ?string {
    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $map = [
        'users.php'          => 'users',
        'mail_logs.php'      => 'mail',
        'visit_logs.php'     => 'visits',
        'artworks.php'       => 'artworks',
        'artwork_images.php' => 'artworks',
        'taxonomy.php'       => 'categories',
        'comments.php'       => 'comments',
        'feedback.php'       => 'feedback',
        'announcement.php'   => 'announcements',
        'changelog.php'      => 'changelog',
        'mahjong.php'        => 'mahjong',
        'maintenance.php'    => 'maintenance',
        'site_config.php'    => 'config',
        'nav_config.php'     => 'nav',
        'backup.php'         => 'backup',
        'media.php'          => 'media',
        'banners.php'        => 'banners',
        'ai_writer.php'      => 'ai',
        'ai_agent.php'       => 'review',
        'extra_pages.php'    => 'extras',
        'export_grants.php'  => 'export',
        'kb.php'             => 'kb',
        'admin_run.php'      => 'agent',
        'billing.php'        => 'billing',
        'complaints.php'     => 'complaints',
        'sources.php'        => 'sources',
        'ingest.php'         => 'ingest',
        'licenses.php'       => 'licenses',
    ];
    return $map[$script] ?? null;
}

/**
 * 判断用户 perms（JSON 字符串）是否允许管理某模块。
 * NULL / 空 / 空对象 = 老用户，默认全模块可管（向后兼容）。
 */
function user_can_manage_module(?string $permsJson, string $module): bool {
    if ($permsJson === null || trim($permsJson) === '') return true;
    $perms = json_decode($permsJson, true);
    if (!is_array($perms) || $perms === []) return true;
    return !empty($perms[$module]);
}

/**
 * 解析 perms JSON → 数组（供前端回显），非法返回 null。
 */
function decode_user_perms(?string $permsJson): ?array {
    if ($permsJson === null || trim($permsJson) === '') return null;
    $perms = json_decode($permsJson, true);
    return is_array($perms) ? $perms : null;
}

// A-09：幂等补齐 users.perms 列
function ensure_perms_column(): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;
    try {
        $pdo = db();
        $stmt = $pdo->query("SHOW COLUMNS FROM users LIKE 'perms'");
        if ($stmt->fetch() === false) {
            $pdo->exec('ALTER TABLE users ADD COLUMN perms TEXT NULL AFTER role');
        }
    } catch (\Exception $e) {
        // 静默降级
    }
}

// 基础管理员权限判定（admin 或 super_admin）
//
// 返回值约定：null = 放行；否则返回 ['code'=>int,'msg'=>string,'status'=>int]。
// 之所以拆出「纯判定」版本：SSE 流式端点一旦发出 text/event-stream 头，
// 就不能再 json_out() 并 exit —— 那会把 JSON 混进事件流。流式端点用
// admin_gate() 拿结论，再自己转成 error/done 帧。
// 判定口径必须与历史行为逐条等价：未登录 401 / 非 admin 403 / 模块无权 403。
//
// @param bool $allowObserverReadonly 调用点显式声明「本端点只读」，从而放行观察者。
//   背景（2026-10-15）：评审专用账号用 observer 角色，需要「可投稿 + 后台只读 + 可体验
//   策展 Agent」三者同时成立；而观察者此前一律被拒，前端「Agent 审核」按钮可见却点不动。
//   采用调用点声明而不是按脚本名推断白名单：改名 / 重写 / 软链都不会让它意外放行，
//   放行范围在代码里一眼可见（当前仅 api/admin/ai_agent.php 一处）。
//   放行前提是该端点确实只读——ai_agent_lib.php 内无任何 INSERT/UPDATE/DELETE，
//   两个 action 都只产出建议，采纳走另一个写端点；该不变量由
//   scripts/ai_agent_selftest.php 的断言锁住，一旦出现写语句即失败。
function admin_gate(bool $allowObserverReadonly = false): ?array {
    ensure_perms_column();
    if (!isset($_SESSION['user_id'])) {
        return ['code' => 401, 'msg' => '请先登录', 'status' => 401];
    }
    $pdo = db();
    $stmt = $pdo->prepare('SELECT role, perms FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();

    // 观察者（仅查看）：默认一律拒绝；只有调用点显式声明只读时才放行，其余保持 403 只读语义。
    if ($user && (string)($user['role'] ?? '') === 'observer') {
        if ($allowObserverReadonly) return null;
        return ['code' => 403, 'msg' => '观察者无该操作权限', 'status' => 403];
    }

    if (!$user || !in_array($user['role'], ['admin','super_admin'])) {
        return ['code' => 403, 'msg' => '无权限', 'status' => 403];
    }

    // A-09：模块级写权限门禁（admin 且 perms 非空时校验）
    if ($user['role'] === 'admin') {
        $module = current_admin_module();
        if ($module !== null && !user_can_manage_module($user['perms'], $module)) {
            return ['code' => 403, 'msg' => '无该模块的操作权限', 'status' => 403];
        }
    }

    return null;
}

// 基础管理员权限（admin 或 super_admin）—— JSON 端点用的 json_out 包装
function require_admin(): void {
    $gate = admin_gate();
    if ($gate !== null) {
        json_out(['ok' => false, 'msg' => $gate['msg']], (int)$gate['status']);
    }
}

// 后台访问权限（含观察者，仅查看）
function require_backend(): void {
    if (!isset($_SESSION['user_id'])) { json_out(['ok'=>false,'msg'=>'请先登录'],401); }
    $pdo = db();
    $stmt = $pdo->prepare('SELECT role FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user || !in_array($user['role'], ['super_admin','admin','observer'])) {
        json_out(['ok'=>false,'msg'=>'无权限'],403);
    }
}

// 仅超级管理员
function require_super_admin(): void {
    if (!isset($_SESSION['user_id'])) { json_out(['ok'=>false,'msg'=>'请先登录'],401); }
    $pdo = db();
    $stmt = $pdo->prepare('SELECT role FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user || $user['role'] !== 'super_admin') {
        json_out(['ok'=>false,'msg'=>'仅超级管理员可操作'],403);
    }
}

// ---- 邮箱验证门禁（D1/D2：仅 super_admin / admin 豁免，observer 必须验证） ----

/** 豁免邮箱验证的角色 */
const EMAIL_VERIFY_EXEMPT_ROLES = ['super_admin', 'admin'];

/**
 * users.email_verified 列是否存在。
 * 迁移（sql/add_email_auth.sql）执行前为 false，用于让代码平滑降级，
 * 避免旧库上调用登录/会话接口时因缺列而 500。
 */
function users_has_email_verified(): bool {
    static $has = null;
    if ($has !== null) return $has;
    try {
        $stmt = db()->query("SHOW COLUMNS FROM users LIKE 'email_verified'");
        $has = ($stmt->fetch() !== false);
    } catch (Throwable $e) {
        $has = false;
    }
    return $has;
}

/**
 * email_tokens 表是否已创建（与 email_verified 列同属 M2 迁移产物）。
 * 用于令牌相关接口的就绪判断，避免半迁移状态下抛 500。
 */
function email_tokens_ready(): bool {
    static $ready = null;
    if ($ready !== null) return $ready;
    try {
        $stmt = db()->query("SHOW TABLES LIKE 'email_tokens'");
        $ready = ($stmt->fetch() !== false);
    } catch (Throwable $e) {
        $ready = false;
    }
    return $ready;
}

/** 邮箱验证功能是否整体就绪（列 + 令牌表都在） */
function email_auth_ready(): bool {
    return users_has_email_verified() && email_tokens_ready();
}

/**
 * 归一化「邮箱验证态」，供接口返回给前端（login / check_session / get_profile 共用）。
 *
 * 灰度关键点：M2 迁移尚未执行时 users.email_verified 列不存在。
 * 若此时照常返回 email_verified=0，前端路由守卫会把所有非管理员用户
 * 引导到 /bind-email；而该页依赖的 email_tokens 表同样不存在，重发按钮会报错，
 * 形成全站性的错误引导。
 *
 * 因此这里把「列不存在」一律按豁免处理 —— 前端不做任何引导。
 * 迁移执行完成后无需重新部署代码，字段会自动恢复真实状态。
 *
 * @param string $role       users.role
 * @param mixed  $email      users.email（可能为 NULL 或 ''）
 * @param int    $verifiedDb 库中的 email_verified（列不存在时传 0）
 * @return array{email:?string, email_verified:int, email_verify_exempt:int}
 */
function email_verify_flags_for_client(string $role, $email, int $verifiedDb = 0): array {
    $hasCol       = users_has_email_verified();
    $isExemptRole = in_array($role, EMAIL_VERIFY_EXEMPT_ROLES, true);

    return [
        'email'               => ($email === null || $email === '') ? null : (string)$email,
        // 列不存在 → 视为已通过，避免全站错误引导
        'email_verified'      => (!$hasCol || $isExemptRole || $verifiedDb === 1) ? 1 : 0,
        'email_verify_exempt' => (!$hasCol || $isExemptRole) ? 1 : 0,
    ];
}

/**
 * 取指定用户的邮箱验证状态。
 *
 * @return array{role:string, email:?string, verified:bool, exempt:bool}|null
 */
function email_verify_state(int $userId): ?array {
    if ($userId <= 0) return null;
    $hasCol = users_has_email_verified();
    $sql = $hasCol
        ? 'SELECT role, email, email_verified FROM users WHERE id = ?'
        : 'SELECT role, email FROM users WHERE id = ?';
    $stmt = db()->prepare($sql);
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    if (!$row) return null;

    $role = (string)($row['role'] ?? '');
    return [
        'role'     => $role,
        'email'    => ($row['email'] === null || $row['email'] === '') ? null : (string)$row['email'],
        'verified' => $hasCol && ((int)($row['email_verified'] ?? 0) === 1),
        'exempt'   => in_array($role, EMAIL_VERIFY_EXEMPT_ROLES, true),
    ];
}

/**
 * 当前登录用户是否已完成邮箱验证（含豁免判定）。
 * 用于前端展示与写操作前的软校验。
 */
function current_user_email_verified(): bool {
    if (!isset($_SESSION['user_id'])) return false;
    $state = email_verify_state((int)$_SESSION['user_id']);
    if ($state === null) return false;
    return $state['exempt'] || $state['verified'];
}

/**
 * 写操作门禁：要求邮箱已验证（豁免角色放行）。
 *
 * 响应区分两种待办，便于前端精准引导：
 *  - need_email_bind=true   未绑定邮箱 → 引导到绑定页
 *  - need_email_verify=true 已绑定未验证 → 引导到验证页
 *
 * 注意：本函数不用于浏览类接口，仅用于投稿 / 评论 / 点赞等写操作（D3）。
 */
function require_verified_email(): void {
    if (!isset($_SESSION['user_id'])) {
        json_out(['ok' => false, 'msg' => '请先登录'], 401);
    }
    // 迁移（sql/add_email_auth.sql）未执行时该列不存在 → 门禁整体不生效，
    // 避免上线前把全部写操作误伤（灰度安全开关）
    if (!users_has_email_verified()) {
        return;
    }
    $state = email_verify_state((int)$_SESSION['user_id']);
    if ($state === null) {
        json_out(['ok' => false, 'msg' => '用户不存在'], 404);
    }
    if ($state['exempt'] || $state['verified']) {
        return;
    }
    if ($state['email'] === null) {
        json_out([
            'ok' => false,
            'msg' => '请先绑定邮箱后再操作',
            'need_email_bind' => true,
        ], 403);
    }
    json_out([
        'ok' => false,
        'msg' => '请先完成邮箱验证后再操作',
        'need_email_verify' => true,
    ], 403);
}

// ---- 观察者只读策略工具（A-09） ----

/** 当前会话是否观察者（仅查看角色） */
function is_observer(): bool {
    return ($_SESSION['role'] ?? '') === 'observer';
}

/**
 * 隐私字段掩码：观察者视角下非空值一律替换为 。
 * 用于在读取接口响应层做权威脱敏（手机 / 邮箱 / IP / 联系方式等）。
 */
function mask_privacy($value) {
    if (!is_observer()) return $value;
    return ($value === null || $value === '') ? $value : '****';
}
