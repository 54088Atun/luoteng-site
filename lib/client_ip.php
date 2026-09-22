<?php
/**
 * ============================================================================
 * 客户端真实 IP 归一化（CDN 回源场景）
 *
 * 背景
 *   接入阿里云 CDN 后，源站 nginx 的 $remote_addr 会变成 CDN 边缘节点 IP，
 *   于是 PHP 的 $_SERVER['REMOTE_ADDR'] 也一并失真。站内依赖客户端 IP 的地方
 *   会全部失真：
 *     - config.php  ratelimit_file() / check_login_lock() / record_login_fail()
 *                   / clear_login_fail()
 *     - api/open/leaderboard.php   开放接口限流（所有访客共用边缘 IP，互相误伤）
 *     - api/visit_log.php          访客统计（visit_log_client_ip()）
 *     - api/email_token_lib.php    邮件令牌 IP 绑定
 *     - api/log_error.php          前端错误日志落库的 ip 字段
 *
 * 为什么不在 nginx 用 ngx_http_realip_module
 *   阿里云 CDN 的回源 IP 是动态分配的，**不提供可长期固定的回源 IP 段**
 *   （DescribeL2VipsByDomain 需日峰值带宽 ≥ 1Gbps 且走工单；人工申请通道已停止）。
 *   官方明确不建议源站做回源 IP 白名单，推荐直接读取加速产品透传的
 *   请求头（ESA 为 `ali-real-client-ip`，经典 CDN/DCDN 为 `ali-cdn-real-ip`）。
 *   而 realip 模块在没有任何 set_real_ip_from 时不会激活，要用它就必须
 *   放开可信来源 —— 一旦放开成 0.0.0.0/0，任何直连客户端都能用
 *   X-Forwarded-For 伪造 IP。这是本项目的安全红线，故弃用 realip 模块，
 *   改在 PHP 侧按头归一化：不改 nginx，也不广放开信任来源。
 *
 * 工作模式（config/cdn_local.php 或环境变量配置，默认 off）
 *   off     —— 不信任任何回源头，直接返回 REMOTE_ADDR。
 *              【默认值】行为与接入 CDN 前完全一致，零变更。
 *   secret  —— 【推荐】仅当回源请求带上约定的密钥头（名称 + 值都匹配）时，
 *              才采信 CDN 透传头。源站即使被直连，伪造者也不知道密钥，
 *              伪造头不会生效。
 *              配置位置：ESA 控制台 → 规则 → 转换规则 → 修改请求头
 *              （方向选「ESA 到源站」，类型「静态」），添加一个请求头
 *              （如 X-LT-Origin-Token = 随机串）。
 *   trust   —— 只要请求里出现 CDN 透传头就采信（无密钥的过渡模式）。
 *              仅在「源站已用安全组/防火墙限制为只允许 CDN 回源」时使用，
 *              否则直连即可伪造。
 *
 * 诊断
 *   php scripts/client_ip_selftest.php      —— 全模式自测
 *   php scripts/health_check.php            —— 含启用状态检查
 * ============================================================================
 */

/**
 * 支持的 CDN 透传头（按优先级）。键为 $_SERVER 键名，值为展示用头名。
 *
 * 阿里云两代加速产品的头名不同，必须都认，否则换产品即静默失真：
 *   - ESA（边缘安全加速）：`ali-real-client-ip`
 *       由「规则 > 转换规则 > 托管转换 > 添加真实客户端IP标头」自动注入。
 *   - 经典 CDN / DCDN（全站加速）：`ali-cdn-real-ip`、`ali-cdn-client-ip`
 *       由源站侧配置或产品默认透传。
 * 同一时刻通常只有一个存在，优先级仅决定两者同时出现时采信谁。
 */
if (!defined('CLIENT_IP_CDN_HEADERS')) {
    define('CLIENT_IP_CDN_HEADERS', [
        'HTTP_ALI_REAL_CLIENT_IP' => 'ali-real-client-ip',
        'HTTP_ALI_CDN_REAL_IP' => 'ali-cdn-real-ip',
        'HTTP_ALI_CDN_CLIENT_IP' => 'ali-cdn-client-ip',
    ]);
}

/** 兜底头（默认不启用，见 config 的 allow_xff_fallback） */
if (!defined('CLIENT_IP_FALLBACK_HEADERS')) {
    define('CLIENT_IP_FALLBACK_HEADERS', [
        'HTTP_X_REAL_IP' => 'X-Real-IP',
        'HTTP_X_FORWARDED_FOR' => 'X-Forwarded-For',
    ]);
}

/**
 * 读取生效配置（本地配置文件 → 环境变量覆盖）。
 *
 * 返回值：
 *   mode                 off | secret | trust
 *   secret_header        secret 模式下的密钥头名。写 HTTP 头名（X-Origin-Token）
 *                        或 $_SERVER 键名（HTTP_X_ORIGIN_TOKEN）都接受，
 *                        内部统一归一化为键名。需与 ESA「修改请求头」里配的名称一致。
 *   secret_value         secret 模式下的密钥值
 *   allow_xff_fallback   是否允许在 CDN 头缺失时回退到 X-Real-IP / X-Forwarded-For
 *
 * 本地配置示例（config/cdn_local.php，该文件已被 .gitignore 忽略）：
 *   <?php return [
 *       'mode'          => 'secret',
 *       'secret_header' => 'X-Origin-Token',   // 与 CDN 控制台自定义回源头同名
 *       'secret_value'  => '把随机串换成你自己的',
 *   ];
 */
function client_ip_config(): array {
    if (!empty($GLOBALS['_client_ip_cfg_loaded'])) {
        return $GLOBALS['_client_ip_cfg'];
    }

    $defaults = [
        'mode'               => 'off',
        'secret_header'      => '',
        'secret_value'       => '',
        'allow_xff_fallback' => false,
    ];

    $cfg = $defaults;

    $localFile = __DIR__ . '/../config/cdn_local.php';
    if (is_file($localFile)) {
        $local = @include $localFile;
        if (is_array($local)) {
            $cfg = array_merge($cfg, $local);
        }
    }

    // 环境变量覆盖（便于 CLI 自测与容器化部署）
    // 语义：变量「被设置」即覆盖文件配置 —— 显式空串（LUOTENG_CDN_SECRET_VALUE=）
    //       也算覆盖，可用于清空文件里的密钥；只有未设置（getenv 返回 false）
    //       才沿用 config/cdn_local.php 或默认值。这样 env 才是真正的覆盖层，
    //       自测脚本才能与生产配置文件解耦。
    $envMode = getenv('LUOTENG_CDN_TRUST_MODE');
    if (is_string($envMode)) {
        $cfg['mode'] = strtolower(trim($envMode));
    }
    $envHeader = getenv('LUOTENG_CDN_SECRET_HEADER');
    if (is_string($envHeader)) {
        $cfg['secret_header'] = client_ip_normalize_header_key($envHeader);
    }
    $envValue = getenv('LUOTENG_CDN_SECRET_VALUE');
    if (is_string($envValue)) {
        $cfg['secret_value'] = $envValue;
    }
    $envXff = getenv('LUOTENG_CDN_ALLOW_XFF');
    if (is_string($envXff)) {
        $cfg['allow_xff_fallback'] = in_array(strtolower(trim($envXff)), ['1', 'true', 'on', 'yes'], true);
    }

    $cfg['mode'] = in_array($cfg['mode'], ['off', 'secret', 'trust'], true) ? $cfg['mode'] : 'off';
    // 密钥头名统一归一化为 $_SERVER 键名。
    // config/cdn_local.php 里写 'X-LT-Origin-Token'（与 CDN 控制台同名，便于运维核对）
    // 或写 'HTTP_X_LT_ORIGIN_TOKEN' 都接受；若不归一化，文件里写头名时
    // isset($_SERVER['X-LT-Origin-Token']) 永远落空 → secret 模式静默失效，
    // 客户端 IP 退化成 CDN 边缘节点 IP（限流、访客统计、错误日志 ip 全部失真）。
    $cfg['secret_header'] = client_ip_normalize_header_key((string)$cfg['secret_header']);
    $cfg['secret_value'] = (string)$cfg['secret_value'];
    $cfg['allow_xff_fallback'] = (bool)$cfg['allow_xff_fallback'];

    // secret 模式但密钥没配全 → 降级为 off，避免「以为开了其实没开」的静默失效
    if ($cfg['mode'] === 'secret' && ($cfg['secret_header'] === '' || $cfg['secret_value'] === '')) {
        $cfg['mode'] = 'off';
        $cfg['_degraded'] = true;
    }

    $GLOBALS['_client_ip_cfg'] = $cfg;
    $GLOBALS['_client_ip_cfg_loaded'] = true;

    return $cfg;
}

/** 清空配置缓存（自测脚本切换模式时用） */
function client_ip_reset_config(): void {
    $GLOBALS['_client_ip_cfg'] = null;
    $GLOBALS['_client_ip_cfg_loaded'] = false;
}

/** 头名（X-Origin-Token）→ $_SERVER 键名（HTTP_X_ORIGIN_TOKEN） */
function client_ip_normalize_header_key(string $header): string {
    $header = trim($header);
    if ($header === '') return '';
    if (stripos($header, 'HTTP_') === 0) return strtoupper($header);
    return 'HTTP_' . strtoupper(str_replace('-', '_', $header));
}

/**
 * 归一化单个 IP 字面量。
 * 接受："1.2.3.4"、"1.2.3.4:8080"、"[2408::1]:8080"、"2408::1"、"1.2.3.4, 5.6.7.8"
 * 返回合法 IP 字符串，非法返回 null。
 */
function client_ip_normalize($raw): ?string {
    if (!is_string($raw)) return null;
    $s = trim($raw);
    if ($s === '') return null;

    // XFF 链取最左（最靠近客户端）的一个
    if (strpos($s, ',') !== false) {
        $parts = explode(',', $s);
        $s = trim($parts[0]);
    }
    if ($s === '') return null;

    // 去端口
    if (preg_match('/^\[(.+)\]:\d+$/', $s, $m)) {
        $s = $m[1];
    } elseif (preg_match('/^(\d{1,3}(?:\.\d{1,3}){3}):\d+$/', $s, $m)) {
        $s = $m[1];
    }

    // 去 IPv6 zone id（fe80::1%eth0）
    $pct = strpos($s, '%');
    if ($pct !== false) {
        $s = substr($s, 0, $pct);
    }

    // 去掉 IPv4-mapped 前缀，避免 ::ffff:1.2.3.4 与 1.2.3.4 被当成两个 IP
    if (stripos($s, '::ffff:') === 0 && filter_var(substr($s, 7), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
        $s = substr($s, 7);
    }

    return filter_var($s, FILTER_VALIDATE_IP) !== false ? $s : null;
}

/**
 * 回源请求是否可被信任（是否允许采信 CDN 透传头）。
 */
function client_ip_is_trusted_cdn(array $server): bool {
    $cfg = client_ip_config();

    if ($cfg['mode'] === 'off') return false;

    if ($cfg['mode'] === 'trust') return true;

    // secret 模式：密钥头必须存在且值完全一致
    $key = $cfg['secret_header'];
    if ($key === '' || !isset($server[$key])) return false;
    $given = (string)$server[$key];
    if ($given === '') return false;
    return hash_equals($cfg['secret_value'], $given);
}

/**
 * 取客户端真实 IP（供全站统一调用）。
 *
 * @param array|null $server 便于测试注入；默认 $_SERVER
 * @return string 合法 IP；无法判定时回退 REMOTE_ADDR，再回退 127.0.0.1
 */
function client_ip(?array $server = null): string {
    return client_ip_resolve($server)['ip'];
}

/**
 * 解析明细（含来源），供诊断脚本与健康检查使用。
 *
 * @return array{ip:string, source:string, mode:string, trusted:bool}
 */
function client_ip_resolve(?array $server = null): array {
    $server = $server ?? $_SERVER;
    $cfg = client_ip_config();

    $remote = client_ip_normalize($server['REMOTE_ADDR'] ?? null) ?? '127.0.0.1';

    $trusted = client_ip_is_trusted_cdn($server);
    $result  = ['ip' => $remote, 'source' => 'remote_addr', 'mode' => $cfg['mode'], 'trusted' => $trusted];

    if (!$trusted) return $result;

    foreach (CLIENT_IP_CDN_HEADERS as $key => $label) {
        $ip = client_ip_normalize($server[$key] ?? null);
        if ($ip !== null) {
            return ['ip' => $ip, 'source' => $label, 'mode' => $cfg['mode'], 'trusted' => true];
        }
    }

    if ($cfg['allow_xff_fallback']) {
        foreach (CLIENT_IP_FALLBACK_HEADERS as $key => $label) {
            $ip = client_ip_normalize($server[$key] ?? null);
            if ($ip !== null) {
                return ['ip' => $ip, 'source' => $label, 'mode' => $cfg['mode'], 'trusted' => true];
            }
        }
    }

    // 已信任回源但头缺失/非法 —— 保持回退值，不返回异常值
    return $result;
}
