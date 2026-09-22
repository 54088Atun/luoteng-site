<?php
/**
 * api/visit_log_lib.php —— 访问日志库（页面浏览埋点）
 *
 * 设计要点：
 *  - 平滑降级：visit_logs 表尚未迁移时，所有函数静默跳过，绝不抛异常、绝不影响主流程
 *  - 所有数据库操作内部 try/catch，异常仅写 error_log
 *  - 写入字段一律按列长截断，避免超长导致 SQL 报错
 *  - 同页短时间去重：同一访客在 N 秒内重复访问同一页面只记一条，
 *    既抑制 F5 连刷与前端重复触发造成的表膨胀，也让「访问次数」更接近真实人次
 *
 * 依赖：api/config.php（db()）
 */
require_once __DIR__ . '/config.php';

/** 同页去重窗口（秒）。0 = 关闭去重 */
const VISIT_LOG_DEDUP_SECONDS = 30;

/** 允许的访客类型（供后台筛选，与 SQL 条件一致） */
const VISIT_LOG_VISITOR_TYPES = ['user', 'guest'];

/**
 * visit_logs 表是否已创建（迁移执行前为 false，用于平滑降级）。
 * 与 mail_logs_ready() 同款 static 缓存写法，单次请求只探测一次。
 */
function visit_logs_ready(): bool {
    static $ready = null;
    if ($ready !== null) return $ready;
    try {
        $stmt = db()->query("SHOW TABLES LIKE 'visit_logs'");
        $ready = ($stmt->fetch() !== false);
    } catch (Throwable $e) {
        $ready = false;
    }
    return $ready;
}

/** 按码点安全截断（mbstring 缺失时回退字节截断，CLI 容错） */
function visit_log_cut(string $s, int $max): string {
    if ($max <= 0) return '';
    $s = trim($s);
    if (function_exists('mb_substr')) {
        return mb_substr($s, 0, $max, 'UTF-8');
    }
    return substr($s, 0, $max);
}

/**
 * 规范化访客标识：仅接受 32 位十六进制，非法返回 null。
 * 与 mail_log_record 对 selector 的处理同款，避免脏值占位。
 */
function visit_log_normalize_key($key): ?string {
    return (is_string($key) && preg_match('/^[0-9a-f]{32}$/i', $key))
        ? strtolower($key)
        : null;
}

/**
 * 取客户端 IP。
 * 统一走 lib/client_ip.php 的 client_ip()：未启用 CDN 时等价于 REMOTE_ADDR，
 * 启用后按 CDN 透传头（ali-cdn-real-ip）还原真实客户端 IP。
 * 之所以不在此处直读 REMOTE_ADDR：接入 CDN 后源站看到的全是回源节点 IP，
 * 访客统计会退化成「一个 IP 访问全站」，与 config.php 限流、admin_log 口径也会不一致。
 */
function visit_log_client_ip(): string {
    $ip = client_ip();
    return visit_log_cut((string)$ip, 45);
}

/**
 * 落一条访问记录（含同页短时间去重）。
 *
 * @param array $data 支持字段：user_id, visitor_key, ip, user_agent, page_name, page_url, referer
 * @return int|null 自增 ID；被去重跳过 / 表未就绪 / 写入失败返回 null
 */
function visit_log_record(array $data): ?int {
    if (!visit_logs_ready()) return null;

    $userId     = max(0, (int)($data['user_id'] ?? 0));
    $visitorKey = visit_log_normalize_key($data['visitor_key'] ?? null);
    $ip         = visit_log_cut((string)($data['ip'] ?? ''), 45);
    $pageUrl    = visit_log_cut((string)($data['page_url'] ?? ''), 255);

    // 页面路径为空则无审计价值，直接丢弃（前端参数异常时的兜底）
    if ($pageUrl === '') return null;

    try {
        $pdo = db();

        // ---------- 同页短时间去重 ----------
        // 身份优先级：登录用户 > 匿名访客标识 > IP 兜底。
        // 登录后同一浏览器换账号不会互相压制，陌生人无标识时退化到 IP。
        if (VISIT_LOG_DEDUP_SECONDS > 0) {
            if ($userId > 0) {
                $idCond = 'user_id = ?';
                $idParams = [$userId];
            } elseif ($visitorKey !== null) {
                $idCond = 'visitor_key = ?';
                $idParams = [$visitorKey];
            } else {
                $idCond = 'ip = ?';
                $idParams = [$ip];
            }

            $stmt = $pdo->prepare(
                "SELECT id FROM visit_logs
                 WHERE page_url = ?
                   AND visited_at >= DATE_SUB(NOW(), INTERVAL ? SECOND)
                   AND {$idCond}
                 LIMIT 1"
            );
            $stmt->execute(array_merge([$pageUrl, VISIT_LOG_DEDUP_SECONDS], $idParams));
            if ($stmt->fetch() !== false) {
                return null; // 窗口内已记过同一页面
            }
        }

        // ---------- 写入 ----------
        $stmt = $pdo->prepare(
            'INSERT INTO visit_logs
                (user_id, visitor_key, ip, user_agent, page_name, page_url, referer)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId,
            $visitorKey,
            $ip,
            visit_log_cut((string)($data['user_agent'] ?? ''), 255),
            visit_log_cut((string)($data['page_name'] ?? ''), 100),
            $pageUrl,
            visit_log_cut((string)($data['referer'] ?? ''), 255),
        ]);
        return (int)$pdo->lastInsertId();
    } catch (Throwable $e) {
        error_log('[VISIT_LOG] 记录失败: ' . $e->getMessage());
        return null;
    }
}

/**
 * 清理历史访问记录。
 *
 * @param int $keepDays 保留天数
 * @return int 删除行数；表未就绪或失败返回 0
 */
function visit_log_purge(int $keepDays): int {
    if (!visit_logs_ready()) return 0;
    $keepDays = max(1, $keepDays);
    try {
        $stmt = db()->prepare(
            'DELETE FROM visit_logs WHERE visited_at < DATE_SUB(NOW(), INTERVAL ? DAY)'
        );
        $stmt->execute([$keepDays]);
        return $stmt->rowCount();
    } catch (Throwable $e) {
        error_log('[VISIT_LOG] 清理失败: ' . $e->getMessage());
        return 0;
    }
}

/**
 * 清空全部访问记录（含今天）。
 *
 * 与 visit_log_purge 的区别：按天数清理下限为 1 天，当天的记录删不掉；
 * 本函数用于「彻底清空」场景，由前端二次输入确认后才调用。
 *
 * @return int 删除行数；表未就绪或失败返回 0
 */
function visit_log_purge_all(): int {
    if (!visit_logs_ready()) return 0;
    try {
        return db()->exec('DELETE FROM visit_logs');
    } catch (Throwable $e) {
        error_log('[VISIT_LOG] 清空失败: ' . $e->getMessage());
        return 0;
    }
}

/**
 * 访客类型标签（后台筛选下拉与列表展示共用，避免两端各写一套）。
 *
 * @param int $userId 0 = 陌生人
 */
function visit_log_visitor_label(int $userId): string {
    return $userId > 0 ? '登录用户' : '陌生人';
}

/**
 * 把 UA 压成「浏览器 · 系统」的可读标签。
 *
 * 后台列表直接展示整条 UA 会撑爆行宽且难以扫读，这里只保留两个最有判断价值的维度。
 * 识别不了时回退为「未知设备」，绝不回显整条 UA 作为标签。
 */
function visit_log_ua_label(string $ua): string {
    if ($ua === '') return '未知设备';

    // 顺序有讲究：Edge/OPR 的 UA 里同样含 Chrome，必须先判
    $browser = '未知浏览器';
    if (stripos($ua, 'Edg/') !== false || stripos($ua, 'EdgA/') !== false) {
        $browser = 'Edge';
    } elseif (stripos($ua, 'OPR/') !== false || stripos($ua, 'Opera') !== false) {
        $browser = 'Opera';
    } elseif (stripos($ua, 'Firefox/') !== false || stripos($ua, 'FxiOS') !== false) {
        $browser = 'Firefox';
    } elseif (stripos($ua, 'CriOS') !== false) {
        $browser = 'Chrome';
    } elseif (stripos($ua, 'Chrome/') !== false) {
        $browser = 'Chrome';
    } elseif (stripos($ua, 'Safari/') !== false) {
        $browser = 'Safari';
    } elseif (stripos($ua, 'bot') !== false || stripos($ua, 'spider') !== false || stripos($ua, 'crawler') !== false) {
        $browser = '爬虫';
    }

    $os = '未知系统';
    if (stripos($ua, 'iPhone') !== false || stripos($ua, 'iPod') !== false) {
        $os = 'iOS';
    } elseif (stripos($ua, 'iPad') !== false) {
        $os = 'iPadOS';
    } elseif (stripos($ua, 'Android') !== false) {
        $os = 'Android';
    } elseif (stripos($ua, 'Windows') !== false) {
        $os = 'Windows';
    } elseif (stripos($ua, 'Macintosh') !== false || stripos($ua, 'Mac OS X') !== false) {
        $os = 'macOS';
    } elseif (stripos($ua, 'Linux') !== false) {
        $os = 'Linux';
    }

    return $browser . ' · ' . $os;
}

/**
 * 来源页压缩为可读短标签。
 *
 * @param string $referer 完整来源 URL 或路径
 * @param string $selfHost 本站 host（用于把站内来源标为「站内」）
 */
function visit_log_referer_label(string $referer, string $selfHost = ''): string {
    $referer = trim($referer);
    if ($referer === '') return '直接访问';

    $host = parse_url($referer, PHP_URL_HOST);
    // 站内跳转（同域）：只显示路径，避免同一站点被当成外部来源
    if ($host === null || ($selfHost !== '' && strcasecmp((string)$host, $selfHost) === 0)) {
        $path = parse_url($referer, PHP_URL_PATH);
        return $path ? ('站内 ' . $path) : '站内';
    }
    return '外部 ' . $host;
}
