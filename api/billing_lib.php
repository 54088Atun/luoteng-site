<?php
/**
 * api/billing_lib.php —— 会员套餐、订阅、订单与兑换码（W10）
 *
 * 设计约束：
 * 1. 套餐额度只写在 plans.limits_json 一处，导出（export_lib）与助手（budget_lib）
 *    都从这里取；本文件不 include 那两个库，避免循环依赖。
 * 2. 不依赖 config.php / 会话，接收 PDO 入参，便于 scripts/billing_selftest.php 离线断言。
 * 3. 表未迁移时（生产尚未执行 sql/2026_11_14_billing.sql）全部按「免费档」处理，
 *    不抛异常、不白屏；错误只写 error_log。
 * 4. 本轮不接真实支付：下单只落 pending 订单；开通靠后台手动或兑换码；
 *    支付回调接口按幂等写好，密钥（BILLING_NOTIFY_SECRET）未配置时直接 503。
 */

const BILLING_TZ = 'Asia/Shanghai';
/** 管理员不参与订阅，助手额度给一个足够高的封顶值（后台「筒长」另有 100 次/日） */
const BILLING_ADMIN_AGENT_RUNS = 1000;
/** 免费档助手额度：与 budget_lib 的 AGENT_FREE_DAILY_RUNS 保持一致 */
const BILLING_FREE_AGENT_RUNS = 20;

/**
 * 模拟支付开关（演示用）。
 * 默认开启：前台可以把本人 pending 订单用「模拟支付」直接入账，开通订阅，
 * 不接任何支付渠道、不产生真实扣款，订单 pay_channel 记为 mock。
 * 接真实支付前把环境变量 BILLING_MOCK_PAY 设为 0 关闭，避免公开站点被免费开通。
 */
function billing_mock_pay_enabled(): bool
{
    $v = getenv('BILLING_MOCK_PAY');
    if ($v === false || trim($v) === '') return true;
    return !in_array(strtolower(trim($v)), ['0', 'false', 'off', 'no'], true);
}

/** 当前时间（Asia/Shanghai，MySQL DATETIME 格式） */
function billing_now(): string
{
    return (new DateTime('now', new DateTimeZone(BILLING_TZ)))->format('Y-m-d H:i:s');
}

/** 今日 00:00（Asia/Shanghai），用于当日用量统计 */
function billing_today_start(): string
{
    return (new DateTime('today', new DateTimeZone(BILLING_TZ)))->format('Y-m-d H:i:s');
}

/**
 * 套餐兜底定义：表未迁移时仍能给出定价页与免费额度。
 * 数值必须与 api/export_lib.php 的 export_quota() 一致，
 * scripts/billing_selftest.php 有断言锁住这一致性。
 */
function billing_fallback_plans(): array
{
    return [
        [
            'code'        => 'free',
            'name'        => '免费版',
            'tagline'     => '先看看能免费用到什么',
            'price_month' => 0.0,
            'price_year'  => 0.0,
            'is_public'   => 1,
            'sort_order'  => 0,
            'limits'      => [
                'export' => [
                    'packs_per_day'  => 1,
                    'items_per_pack' => 6,
                    'max_bytes'      => 20971520,
                    'min_interval'   => 60,
                    'unlimited'      => false,
                    'variants'       => ['preview', 'thumb'],
                ],
                'agent_runs_per_day' => BILLING_FREE_AGENT_RUNS,
            ],
        ],
        [
            'code'        => 'creator',
            'name'        => '创作者版',
            'tagline'     => '每周都在找素材的人',
            'price_month' => 19.0,
            'price_year'  => 168.0,
            'is_public'   => 1,
            'sort_order'  => 1,
            'limits'      => [
                'export' => [
                    'packs_per_day'  => 20,
                    'items_per_pack' => 50,
                    'max_bytes'      => 209715200,
                    'min_interval'   => 30,
                    'unlimited'      => false,
                    'variants'       => ['preview', 'thumb', 'original'],
                ],
                'agent_runs_per_day' => 200,
            ],
        ],
        [
            'code'        => 'pro',
            'name'        => '专业版',
            'tagline'     => '批量出图与商用授权',
            'price_month' => 49.0,
            'price_year'  => 468.0,
            'is_public'   => 1,
            'sort_order'  => 2,
            'limits'      => [
                'export' => [
                    'packs_per_day'  => 50,
                    'items_per_pack' => 100,
                    'max_bytes'      => 419430400,
                    'min_interval'   => 15,
                    'unlimited'      => false,
                    'variants'       => ['preview', 'thumb', 'original'],
                ],
                'agent_runs_per_day' => 500,
            ],
        ],
        [
            'code'        => 'team',
            'name'        => '团队版',
            'tagline'     => '私有库与合规审计（联系开通）',
            'price_month' => 0.0,
            'price_year'  => 1980.0,
            'is_public'   => 0,
            'sort_order'  => 3,
            'limits'      => [
                'export' => [
                    'packs_per_day'  => 200,
                    'items_per_pack' => 200,
                    'max_bytes'      => 524288000,
                    'min_interval'   => 10,
                    'unlimited'      => false,
                    'variants'       => ['preview', 'thumb', 'original'],
                ],
                'agent_runs_per_day' => 2000,
            ],
        ],
    ];
}

/** 库行 / 兜底数组 → 统一结构 */
function billing_normalize_plan(array $row): array
{
    $limits = $row['limits'] ?? null;
    if (!is_array($limits)) {
        $decoded = json_decode((string)($row['limits_json'] ?? ''), true);
        $limits  = is_array($decoded) ? $decoded : [];
    }
    return [
        'code'        => (string)$row['code'],
        'name'        => (string)$row['name'],
        'tagline'     => (string)($row['tagline'] ?? ''),
        'price_month' => (float)($row['price_month'] ?? 0),
        'price_year'  => (float)($row['price_year'] ?? 0),
        'is_public'   => (int)($row['is_public'] ?? 1),
        'enabled'     => (int)($row['enabled'] ?? 1),
        'sort_order'  => (int)($row['sort_order'] ?? 0),
        'limits'      => $limits,
    ];
}

/**
 * 套餐列表（表缺失时回落兜底定义）。
 * @param bool $publicOnly 只返回前台可见的套餐
 */
function billing_plans(PDO $pdo, bool $publicOnly = false): array
{
    static $cache = [];
    $key = $publicOnly ? 'pub' : 'all';
    if (isset($cache[$key])) return $cache[$key];

    $rows = [];
    try {
        $sql = 'SELECT code, name, tagline, price_month, price_year, limits_json, is_public, enabled, sort_order
                FROM plans';
        if ($publicOnly) $sql .= ' WHERE is_public = 1 AND enabled = 1';
        $sql .= ' ORDER BY sort_order ASC, code ASC';
        $rows = $pdo->query($sql)->fetchAll() ?: [];
    } catch (Throwable $e) {
        error_log('[BILLING_PLANS] ' . $e->getMessage());
    }

    if (!$rows) {
        foreach (billing_fallback_plans() as $plan) {
            if ($publicOnly && (int)$plan['is_public'] !== 1) continue;
            $rows[] = $plan;
        }
    }

    $list = [];
    foreach ($rows as $row) {
        $plan = billing_normalize_plan($row);
        if ($publicOnly && ($plan['is_public'] !== 1 || $plan['enabled'] !== 1)) continue;
        $list[] = $plan;
    }
    $cache[$key] = $list;
    return $list;
}

/** 单个套餐（不存在或表缺失时 null） */
function billing_plan(PDO $pdo, string $code): ?array
{
    foreach (billing_plans($pdo) as $plan) {
        if ($plan['code'] === $code) return $plan;
    }
    return null;
}

/** 套餐额度：['export'=>配额数组, 'agent_runs_per_day'=>int] */
function billing_plan_limits(array $plan): array
{
    $limits = $plan['limits'] ?? [];
    $export = is_array($limits['export'] ?? null) ? $limits['export'] : [];
    $agent  = (int)($limits['agent_runs_per_day'] ?? BILLING_FREE_AGENT_RUNS);
    if ($agent <= 0) $agent = BILLING_FREE_AGENT_RUNS;
    return ['export' => $export, 'agent_runs_per_day' => $agent];
}

/** 在 $base 上顺延 $months 个月（按自然月，保留时分秒） */
function billing_add_months(string $base, int $months): string
{
    $months = max(1, $months);
    $dt = new DateTime($base, new DateTimeZone(BILLING_TZ));
    // 1 月 31 日 + 1 月 → 3 月 3 日（PHP 的 overflow 行为），换成「月末对齐」更符合直觉
    $day = (int)$dt->format('d');
    $dt->setDate((int)$dt->format('Y'), (int)$dt->format('n'), 1);
    $dt->modify('+' . $months . ' month');
    $lastDay = (int)$dt->format('t');
    $dt->setDate((int)$dt->format('Y'), (int)$dt->format('n'), min($day, $lastDay));
    return $dt->format('Y-m-d H:i:s');
}

/** 当前生效订阅（无则 null；表缺失按无订阅处理） */
function billing_active_subscription(PDO $pdo, int $uid): ?array
{
    if ($uid <= 0) return null;
    $now = billing_now();
    try {
        $stmt = $pdo->prepare(
            "SELECT s.*, p.name AS plan_name
             FROM subscriptions s
             LEFT JOIN plans p ON p.code = s.plan_code
             WHERE s.user_id = ? AND s.status = 'active' AND s.expires_at > ?
             LIMIT 1"
        );
        $stmt->execute([$uid, $now]);
        $row = $stmt->fetch();
        return $row ?: null;
    } catch (Throwable $e) {
        error_log('[BILLING_SUB] ' . $e->getMessage());
        return null;
    }
}

/**
 * 用户当前套餐代码：管理员 → admin；生效订阅 → 订阅套餐；否则 free。
 * 限免授权（export_quota_grants）由 export_lib 自己优先判断，这里不掺和。
 */
function billing_plan_code_for_user(PDO $pdo, int $uid): string
{
    if ($uid <= 0) return 'free';
    try {
        $stmt = $pdo->prepare('SELECT role FROM users WHERE id = ?');
        $stmt->execute([$uid]);
        $role = (string)($stmt->fetchColumn() ?: '');
        if (in_array($role, ['admin', 'super_admin'], true)) return 'admin';
    } catch (Throwable $e) {
        error_log('[BILLING_ROLE] ' . $e->getMessage());
    }
    $sub = billing_active_subscription($pdo, $uid);
    return $sub ? (string)$sub['plan_code'] : 'free';
}

/** 用户当日助手额度（匿名走 budget_lib 的免费常量，不经过这里） */
function billing_agent_daily(PDO $pdo, int $uid): int
{
    $code = billing_plan_code_for_user($pdo, $uid);
    if ($code === 'admin') return BILLING_ADMIN_AGENT_RUNS;
    $plan = billing_plan($pdo, $code);
    if (!$plan) return BILLING_FREE_AGENT_RUNS;
    return billing_plan_limits($plan)['agent_runs_per_day'];
}

/** 套餐在该周期下的金额（元） */
function billing_amount(array $plan, string $cycle): float
{
    return $cycle === 'year' ? (float)$plan['price_year'] : (float)$plan['price_month'];
}

/** 订单号：LT + yymmddHHMMSS + 4 位随机（≤ 32 字符且不可预测性够用） */
function billing_order_no(): string
{
    return 'LT' . date('ymdHis') . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
}

/**
 * 建订单。
 * @param string $status pending|paid
 */
function billing_create_order(
    PDO $pdo,
    int $uid,
    string $planCode,
    string $cycle,
    string $source,
    ?float $amount = null,
    string $remark = '',
    string $status = 'pending'
): array {
    $orderNo = billing_order_no();
    $now     = billing_now();
    $stmt    = $pdo->prepare(
        'INSERT INTO orders (order_no, user_id, plan_code, cycle, amount, status, source, paid_at, remark)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $orderNo,
        $uid,
        $planCode,
        $cycle === 'year' ? 'year' : 'month',
        $amount === null ? 0.0 : $amount,
        $status === 'paid' ? 'paid' : 'pending',
        $source,
        $status === 'paid' ? $now : null,
        $remark !== '' ? mb_substr($remark, 0, 255, 'UTF-8') : null,
    ]);
    return ['id' => (int)$pdo->lastInsertId(), 'order_no' => $orderNo];
}

/**
 * 开通 / 顺延订阅（一人一行）。
 * 续费从「max(现在, 原到期时间)」起算；换档也从原到期时间起算，不吞掉剩余时长。
 */
function billing_subscribe(PDO $pdo, int $uid, string $planCode, int $months, string $source, ?int $orderId): array
{
    $now     = billing_now();
    $current = null;
    $stmt    = $pdo->prepare('SELECT * FROM subscriptions WHERE user_id = ? LIMIT 1');
    $stmt->execute([$uid]);
    $current = $stmt->fetch() ?: null;

    $base = ($current && strtotime((string)$current['expires_at']) > strtotime($now))
        ? (string)$current['expires_at']
        : $now;
    $expires = billing_add_months($base, $months);
    $started = $current && $current['plan_code'] === $planCode ? (string)$current['started_at'] : $now;

    $pdo->prepare(
        "INSERT INTO subscriptions (user_id, plan_code, started_at, expires_at, status, source, last_order_id)
         VALUES (?, ?, ?, ?, 'active', ?, ?)
         ON DUPLICATE KEY UPDATE plan_code = VALUES(plan_code), started_at = VALUES(started_at),
             expires_at = VALUES(expires_at), status = 'active', source = VALUES(source),
             last_order_id = VALUES(last_order_id)"
    )->execute([$uid, $planCode, $started, $expires, $source, $orderId]);

    return [
        'plan_code'  => $planCode,
        'started_at' => $started,
        'expires_at' => $expires,
        'status'     => 'active',
    ];
}

/** 退订：置 cancelled，立即失效（不再顺延），订单保留 */
function billing_cancel_subscription(PDO $pdo, int $uid): bool
{
    $stmt = $pdo->prepare("UPDATE subscriptions SET status = 'cancelled', expires_at = ? WHERE user_id = ?");
    $stmt->execute([billing_now(), $uid]);
    return $stmt->rowCount() > 0;
}

/**
 * 支付回调（本轮仅占位）：按 order_no 幂等入账。
 * 调用方需先校验渠道签名；这里只保证「同一订单重复回调只入账一次」。
 *
 * @return array{ok:bool,code:string,msg:string,order_no?:string,already?:bool}
 */
function billing_mark_paid(PDO $pdo, string $orderNo, string $channel, string $payNo): array
{
    $orderNo = trim($orderNo);
    if ($orderNo === '') return ['ok' => false, 'code' => 'bad_order', 'msg' => '缺少订单号'];

    $stmt = $pdo->prepare('SELECT * FROM orders WHERE order_no = ? LIMIT 1');
    $stmt->execute([$orderNo]);
    $order = $stmt->fetch();
    if (!$order) return ['ok' => false, 'code' => 'not_found', 'msg' => '订单不存在'];

    if ($order['status'] === 'paid') {
        return ['ok' => true, 'code' => 'already_paid', 'msg' => '订单已入账（幂等）', 'order_no' => $orderNo, 'already' => true];
    }
    if (in_array($order['status'], ['cancelled', 'refunded'], true)) {
        return ['ok' => false, 'code' => 'bad_status', 'msg' => '订单已关闭，不能入账'];
    }

    $periods = $order['cycle'] === 'year' ? 12 : 1;
    $upd = $pdo->prepare(
        "UPDATE orders SET status = 'paid', pay_channel = ?, pay_no = ?, paid_at = ? WHERE id = ? AND status = 'pending'"
    );
    $upd->execute([substr($channel, 0, 24), substr($payNo, 0, 64), billing_now(), (int)$order['id']]);

    // 并发回调只有一个 UPDATE 命中；未命中说明另一端已入账，按幂等返回
    if ($upd->rowCount() !== 1) {
        $stmt->execute([$orderNo]);
        $fresh = $stmt->fetch();
        if ($fresh && $fresh['status'] === 'paid') {
            return ['ok' => true, 'code' => 'already_paid', 'msg' => '订单已入账（幂等）', 'order_no' => $orderNo, 'already' => true];
        }
        return ['ok' => false, 'code' => 'update_failed', 'msg' => '入账失败'];
    }
    billing_subscribe(
        $pdo,
        (int)$order['user_id'],
        (string)$order['plan_code'],
        $periods,
        'payment',
        (int)$order['id']
    );

    return ['ok' => true, 'code' => 'paid', 'msg' => '已入账', 'order_no' => $orderNo, 'already' => false];
}

/** 生成兑换码：去掉易混字符（0/O/1/I）的 12 位大写字母数字 */
function billing_code_generate(int $len = 12): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $max      = strlen($alphabet) - 1;
    $out      = '';
    for ($i = 0; $i < $len; $i++) {
        $out .= $alphabet[random_int(0, $max)];
    }
    return $out;
}

/**
 * 核销兑换码：事务内锁行 → 校验 → 计数 +1 → 建已支付订单 → 顺延订阅。
 *
 * @return array{ok:bool,code:string,msg:string,plan_code?:string,expires_at?:string}
 */
function billing_redeem(PDO $pdo, int $uid, string $rawCode): array
{
    if ($uid <= 0) return ['ok' => false, 'code' => 'need_login', 'msg' => '请先登录'];
    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $rawCode) ?? '');
    if (strlen($code) < 6) return ['ok' => false, 'code' => 'invalid_code', 'msg' => '兑换码格式不正确'];

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare('SELECT * FROM billing_redeem_codes WHERE code = ? FOR UPDATE');
        $stmt->execute([$code]);
        $row = $stmt->fetch();
        if (!$row) {
            $pdo->rollBack();
            return ['ok' => false, 'code' => 'not_found', 'msg' => '兑换码不存在'];
        }
        $now = billing_now();
        if (!empty($row['expires_at']) && $row['expires_at'] < $now) {
            $pdo->rollBack();
            return ['ok' => false, 'code' => 'expired', 'msg' => '兑换码已过期'];
        }
        if ((int)$row['used_count'] >= (int)$row['max_uses']) {
            $pdo->rollBack();
            return ['ok' => false, 'code' => 'used_up', 'msg' => '兑换码已被用完'];
        }

        $hit = $pdo->prepare(
            'UPDATE billing_redeem_codes SET used_count = used_count + 1 WHERE id = ? AND used_count < max_uses'
        );
        $hit->execute([(int)$row['id']]);
        if ($hit->rowCount() !== 1) {
            $pdo->rollBack();
            return ['ok' => false, 'code' => 'used_up', 'msg' => '兑换码已被用完'];
        }

        $plan = billing_plan($pdo, (string)$row['plan_code']);
        if (!$plan) {
            $pdo->rollBack();
            return ['ok' => false, 'code' => 'bad_plan', 'msg' => '兑换码对应的套餐已下架'];
        }

        $months  = max(1, (int)$row['months']);
        $order   = billing_create_order($pdo, $uid, (string)$row['plan_code'], $months >= 12 ? 'year' : 'month', 'redeem', 0.0, '兑换码 ' . $code, 'paid');
        $sub     = billing_subscribe($pdo, $uid, (string)$row['plan_code'], $months, 'redeem', $order['id']);

        $pdo->commit();
        return [
            'ok'         => true,
            'code'       => 'redeemed',
            'msg'        => '已开通「' . $plan['name'] . '」，有效期至 ' . $sub['expires_at'],
            'plan_code'  => (string)$row['plan_code'],
            'expires_at' => $sub['expires_at'],
            'order_no'   => $order['order_no'],
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[BILLING_REDEEM] ' . $e->getMessage());
        return ['ok' => false, 'code' => 'server_error', 'msg' => '兑换失败，请稍后重试'];
    }
}
