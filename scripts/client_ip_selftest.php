<?php
/**
 * lib/client_ip.php 自测（纯函数级，不连数据库、不依赖 Web 服务）
 *
 * 覆盖三件事：
 *   1. 三种信任模式（off / secret / trust）的取舍是否符合预期
 *   2. 伪造头在未受信时一律被忽略（安全红线回归）
 *   3. IP 字面量归一化（端口 / IPv6 / zone id / IPv4-mapped / 脏值）
 * 另加第 7 节：读真实 config/cdn_local.php 校验生效配置自洽（secret 不得半配）。
 *
 * 自测通过环境变量覆盖配置，不修改站点任何文件与运行状态。
 *
 * 用法（任意 PHP ≥ 7.4 即可，无需站点同版本）：
 *   php scripts/client_ip_selftest.php --run
 *
 * 为什么只 require lib/client_ip.php 而不 require config.php：
 *   本文件在 CLI 下必须能独立跑通（不依赖 db_config.php、不触发 session/header），
 *   这样在运维机器、CI 上都能验证，而不必先准备好数据库配置。
 */

require_once __DIR__ . '/../lib/client_ip.php';

if (PHP_SAPI !== 'cli') { http_response_code(403); exit("仅允许 CLI 执行\n"); }

if (!in_array('--run', array_slice($argv, 1), true)) {
    echo "用法: php scripts/client_ip_selftest.php --run\n";
    echo "说明: 纯函数自测，仅读写进程内环境变量，不改动站点任何运行状态。\n";
    exit(0);
}

$pass = 0;
$fail = 0;

function line(string $s = ''): void { echo $s, "\n"; }
function hr(): void { line(str_repeat('-', 72)); }

/**
 * 切换被测配置（走环境变量覆盖，优先级高于 config/cdn_local.php）。
 *
 * @param array|null $xff  null = 不设置该变量
 */
function set_mode(string $mode, string $secretHeader = '', string $secretValue = '', ?bool $allowXff = null): void {
    putenv('LUOTENG_CDN_TRUST_MODE=' . $mode);
    // 显式写入（含空串）以真正覆盖 config/cdn_local.php：
    // 生产已预置 secret 密钥，若这里「空值即 putenv 不带等号」会被文件值兜住，
    // 导致「密钥半配」场景无法构造、自测失败。
    putenv('LUOTENG_CDN_SECRET_HEADER=' . $secretHeader);
    putenv('LUOTENG_CDN_SECRET_VALUE=' . $secretValue);
    if ($allowXff === null) putenv('LUOTENG_CDN_ALLOW_XFF');
    else putenv('LUOTENG_CDN_ALLOW_XFF=' . ($allowXff ? '1' : '0'));
    client_ip_reset_config();
}

function check(string $name, $expected, $actual): void {
    global $pass, $fail;
    if ($expected === $actual) {
        $pass++;
        line(sprintf('  [OK ] %s', $name));
    } else {
        $fail++;
        line(sprintf('  [NG ] %s', $name));
        line(sprintf('        期望: %s', var_export($expected, true)));
        line(sprintf('        实际: %s', var_export($actual, true)));
    }
}

/** 模拟一次请求（只提供与 IP 相关的 $_SERVER 子集） */
function req(array $headers = [], string $remote = '203.0.113.10'): array {
    $server = ['REMOTE_ADDR' => $remote];
    foreach ($headers as $k => $v) {
        $server['HTTP_' . strtoupper(str_replace('-', '_', $k))] = $v;
    }
    return $server;
}

hr();
line('lib/client_ip.php 自测');
hr();

// ---------------------------------------------------------------------------
line('1) off 模式：行为必须与接入 CDN 前完全一致');
// ---------------------------------------------------------------------------
set_mode('off');
check('off + 无任何头 → REMOTE_ADDR',
    '203.0.113.10', client_ip(req()));
check('off + 伪造 ali-cdn-real-ip → 仍返回 REMOTE_ADDR（不采信）',
    '203.0.113.10', client_ip(req(['ali-cdn-real-ip' => '203.0.113.7'])));
check('off + 伪造 ali-real-client-ip（ESA 头）→ 仍返回 REMOTE_ADDR（不采信）',
    '203.0.113.10', client_ip(req(['ali-real-client-ip' => '203.0.113.7'])));
check('off + 伪造 X-Forwarded-For → 仍返回 REMOTE_ADDR（不采信）',
    '203.0.113.10', client_ip(req(['x-forwarded-for' => '203.0.113.7'])));
check('off + 无 REMOTE_ADDR（CLI）→ 回退 127.0.0.1',
    '127.0.0.1', client_ip([]));
check('off → source = remote_addr、trusted = false',
    ['ip' => '203.0.113.10', 'source' => 'remote_addr', 'mode' => 'off', 'trusted' => false],
    client_ip_resolve(req(['ali-cdn-real-ip' => '203.0.113.7'])));

// ---------------------------------------------------------------------------
line('2) secret 模式：密钥正确才采信');
// ---------------------------------------------------------------------------
set_mode('secret', 'X-Origin-Token', 'S3CRET');
check('secret + 密钥正确 + 有 CDN 头 → 采信 CDN 头',
    '203.0.113.7',
    client_ip(req(['x-origin-token' => 'S3CRET', 'ali-cdn-real-ip' => '203.0.113.7'])));
check('secret + 有 CDN 头但无密钥头 → 不采信（直连伪造无效）',
    '203.0.113.10',
    client_ip(req(['ali-cdn-real-ip' => '203.0.113.7'])));
check('secret + 密钥值错误 → 不采信',
    '203.0.113.10',
    client_ip(req(['x-origin-token' => 'WRONG', 'ali-cdn-real-ip' => '203.0.113.7'])));
check('secret + 密钥为空串 → 不采信',
    '203.0.113.10',
    client_ip(req(['x-origin-token' => '', 'ali-cdn-real-ip' => '203.0.113.7'])));
check('secret + 密钥正确但 CDN 头缺失 → 回落 REMOTE_ADDR（不返回空）',
    '203.0.113.10',
    client_ip(req(['x-origin-token' => 'S3CRET'])));
check('secret + 密钥正确但 CDN 头是脏值 → 回落 REMOTE_ADDR',
    '203.0.113.10',
    client_ip(req(['x-origin-token' => 'S3CRET', 'ali-cdn-real-ip' => 'not-an-ip'])));
check('secret → source = ali-cdn-real-ip、trusted = true',
    ['ip' => '203.0.113.7', 'source' => 'ali-cdn-real-ip', 'mode' => 'secret', 'trusted' => true],
    client_ip_resolve(req(['x-origin-token' => 'S3CRET', 'ali-cdn-real-ip' => '203.0.113.7'])));

// ESA（边缘安全加速）注入的是 ali-real-client-ip，与经典 CDN 头名不同，必须同样认
check('secret + ESA 头 ali-real-client-ip → 采信',
    '203.0.113.7',
    client_ip(req(['x-origin-token' => 'S3CRET', 'ali-real-client-ip' => '203.0.113.7'])));
check('secret → source = ali-real-client-ip（ESA 头名回显正确）',
    ['ip' => '203.0.113.7', 'source' => 'ali-real-client-ip', 'mode' => 'secret', 'trusted' => true],
    client_ip_resolve(req(['x-origin-token' => 'S3CRET', 'ali-real-client-ip' => '203.0.113.7'])));
check('secret + ESA 头与经典 CDN 头同时存在 → ESA 头优先',
    '203.0.113.7',
    client_ip(req(['x-origin-token' => 'S3CRET', 'ali-real-client-ip' => '203.0.113.7', 'ali-cdn-real-ip' => '198.51.100.9'])));
check('secret + ESA 头为 IPv6 → 原样采信（客户端走 IPv6 节点时的格式）',
    '2408:8207::1',
    client_ip(req(['x-origin-token' => 'S3CRET', 'ali-real-client-ip' => '2408:8207::1'])));
check('secret + 伪造 ESA 头但无密钥头 → 不采信（直连伪造无效）',
    '203.0.113.10',
    client_ip(req(['ali-real-client-ip' => '203.0.113.7'])));

// 密钥只配一半 → 必须降级 off，而不是静默「看起来开了」
set_mode('secret', 'X-Origin-Token', '');
$cfg = client_ip_config();
check('secret + 密钥未配全 → 降级 off', 'off', $cfg['mode']);
check('secret + 密钥未配全 → 标记 _degraded', true, !empty($cfg['_degraded']));

// 配置里写「HTTP 头名」也必须能命中 $_SERVER 键（回归：曾漏归一化导致静默失效）
set_mode('secret', 'X-LT-Origin-Token', 'S3CRET');
check('配置写头名 X-LT-Origin-Token → 归一化为 HTTP_X_LT_ORIGIN_TOKEN',
    'HTTP_X_LT_ORIGIN_TOKEN', client_ip_config()['secret_header']);
check('配置写头名 + 请求带同名字段 → 采信 CDN 头',
    '203.0.113.7',
    client_ip(req(['x-lt-origin-token' => 'S3CRET', 'ali-cdn-real-ip' => '203.0.113.7'])));
check('配置写键名 HTTP_X_LT_ORIGIN_TOKEN → 原样保留（幂等）',
    'HTTP_X_LT_ORIGIN_TOKEN',
    (function () {
        putenv('LUOTENG_CDN_SECRET_HEADER=HTTP_X_LT_ORIGIN_TOKEN');
        client_ip_reset_config();
        return client_ip_config()['secret_header'];
    })());

// ---------------------------------------------------------------------------
line('3) trust 模式：无密钥过渡，仅在源站已限制回源时使用');
// ---------------------------------------------------------------------------
set_mode('trust');
check('trust + 有 CDN 头 → 采信',
    '203.0.113.7', client_ip(req(['ali-cdn-real-ip' => '203.0.113.7'])));
check('trust + 有 ESA 头 → 采信',
    '203.0.113.7', client_ip(req(['ali-real-client-ip' => '203.0.113.7'])));
check('trust + CDN 头脏值 → 回落 REMOTE_ADDR',
    '203.0.113.10', client_ip(req(['ali-cdn-real-ip' => 'evil'])));
check('trust + 默认不采信 XFF（allow_xff_fallback=false）',
    '203.0.113.10', client_ip(req(['x-forwarded-for' => '203.0.113.7'])));
check('trust + CDN 头残缺但 XFF 合法 → 仍走 CDN 头失败后的回落',
    '203.0.113.10',
    client_ip(req(['ali-cdn-real-ip' => 'evil', 'x-forwarded-for' => '203.0.113.7'])));

// ---------------------------------------------------------------------------
line('4) XFF 兜底开关（显式开启才生效）');
// ---------------------------------------------------------------------------
set_mode('trust', '', '', true);
check('trust + allow_xff_fallback → 采信 XFF 最左值',
    '203.0.113.9',
    client_ip(req(['x-forwarded-for' => '203.0.113.9, 10.0.0.1, 172.16.0.1'])));
check('trust + allow_xff_fallback → CDN 头优先于 XFF',
    '203.0.113.7',
    client_ip(req(['ali-cdn-real-ip' => '203.0.113.7', 'x-forwarded-for' => '203.0.113.9'])));
check('trust + allow_xff_fallback → ESA 头优先于 XFF',
    '203.0.113.7',
    client_ip(req(['ali-real-client-ip' => '203.0.113.7', 'x-forwarded-for' => '203.0.113.9'])));
set_mode('trust', '', '', false);
check('trust + 关闭 XFF 兜底 → XFF 被忽略',
    '203.0.113.10',
    client_ip(req(['x-forwarded-for' => '203.0.113.9'])));

// ---------------------------------------------------------------------------
line('5) IP 字面量归一化');
// ---------------------------------------------------------------------------
check('IPv4 带端口 → 去端口',              '203.0.113.7',  client_ip_normalize('203.0.113.7:5678'));
check('IPv6 带方括号与端口 → 去端口',        '2408:8207::1', client_ip_normalize('[2408:8207::1]:443'));
check('IPv6 裸串 → 原样',                  '2408:8207::1', client_ip_normalize('2408:8207::1'));
check('IPv4-mapped IPv6 → 还原为 IPv4',    '203.0.113.7',  client_ip_normalize('::ffff:203.0.113.7'));
check('IPv6 zone id → 去 zone',            'fe80::1',      client_ip_normalize('fe80::1%eth0'));
check('XFF 链 → 取最左',                   '203.0.113.9',  client_ip_normalize('203.0.113.9, 10.0.0.1'));
check('前后空白 → 去空白',                  '203.0.113.7',  client_ip_normalize('  203.0.113.7  '));
check('脏值 → null',                       null,           client_ip_normalize('not-an-ip'));
check('空串 → null',                       null,           client_ip_normalize(''));
check('非字符串 → null',                   null,           client_ip_normalize(null));
check('超范围 IPv4 → null',                null,           client_ip_normalize('999.1.1.1'));
check('注入尝试 → null',                   null,           client_ip_normalize("1.2.3.4'; DROP TABLE x--"));

// ---------------------------------------------------------------------------
line('6) 头名 → $_SERVER 键名');
// ---------------------------------------------------------------------------
check('X-Origin-Token → HTTP_X_ORIGIN_TOKEN',
    'HTTP_X_ORIGIN_TOKEN', client_ip_normalize_header_key('X-Origin-Token'));
check('已是 HTTP_ 前缀 → 原样大写',
    'HTTP_X_FOO_BAR', client_ip_normalize_header_key('HTTP_X_FOO_BAR'));
check('空头名 → 空串', '', client_ip_normalize_header_key('   '));

// ---------------------------------------------------------------------------
line('7) 生效配置自洽性（读取真实 config/cdn_local.php，先清空自测 env）');
// ---------------------------------------------------------------------------
putenv('LUOTENG_CDN_TRUST_MODE');
putenv('LUOTENG_CDN_SECRET_HEADER');
putenv('LUOTENG_CDN_SECRET_VALUE');
putenv('LUOTENG_CDN_ALLOW_XFF');
client_ip_reset_config();

$eff = client_ip_config();
$localCfg = __DIR__ . '/../config/cdn_local.php';
line(sprintf('  配置文件: %s', is_file($localCfg) ? '存在' : '不存在（按默认 off 运行）'));
line(sprintf('  生效模式: %s%s', $eff['mode'], !empty($eff['_degraded']) ? '（密钥半配 → 已降级 off）' : ''));
line(sprintf('  密钥头名: %s%s', $eff['secret_header'] !== '' ? $eff['secret_header'] : '(未配置)',
    $eff['mode'] === 'secret' ? '（已配全，等价密钥校验）' : ''));
line(sprintf('  XFF 兜底: %s', $eff['allow_xff_fallback'] ? '已开启（不推荐）' : '关闭'));

check('生效模式合法（off/secret/trust）', true, in_array($eff['mode'], ['off', 'secret', 'trust'], true));
check('secret 模式必须密钥完整（半配必须已降级，不留静默失效）', true,
    $eff['mode'] !== 'secret' || ($eff['secret_header'] !== '' && $eff['secret_value'] !== ''));
check('密钥头名必须是 $_SERVER 键名（HTTP_ 前缀）', true,
    $eff['secret_header'] === '' || strpos($eff['secret_header'], 'HTTP_') === 0);

// ---------------------------------------------------------------------------
// 清理环境变量，避免影响同进程后续代码
// ---------------------------------------------------------------------------
putenv('LUOTENG_CDN_TRUST_MODE');
putenv('LUOTENG_CDN_SECRET_HEADER');
putenv('LUOTENG_CDN_SECRET_VALUE');
putenv('LUOTENG_CDN_ALLOW_XFF');
client_ip_reset_config();

hr();
line(sprintf('结果：通过 %d 项，失败 %d 项', $pass, $fail));
hr();

exit($fail === 0 ? 0 : 1);
