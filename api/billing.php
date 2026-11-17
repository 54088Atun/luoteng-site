<?php
/**
 * api/billing.php —— 会员：我的套餐、下单、兑换码核销、支付回调占位（W10）
 *
 * GET  ?action=me                当前套餐 + 额度用量 + 最近订单（需登录）
 * POST { action:'create_order', plan:'creator', cycle:'month'|'year' }
 * POST { action:'mock_pay', order_no:'LT...' }                 模拟支付（演示用，需登录）
 * POST { action:'redeem', code:'XXXX' }
 * POST { action:'notify', order_no, channel, pay_no, secret }   支付回调占位（无会话）
 *
 * 口径：
 * - 本轮按「模拟支付」运行：create_order 落 pending 订单，前端收银台点「模拟支付」
 *   调 mock_pay 入账并开通订阅，订单 pay_channel 记为 mock，不接任何真实渠道、
 *   不产生扣款。BILLING_MOCK_PAY=0 可关闭该动作。
 * - notify 为将来接真实支付预留，需要 BILLING_NOTIFY_SECRET，未配置返回 503。
 * - 写操作与全站一致：登录 + 邮箱已验证 + CSRF + 限流。
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/export_lib.php';
require_once __DIR__ . '/agent/budget_lib.php';

$pdo    = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uid    = (int)($_SESSION['user_id'] ?? 0);

/** 订阅剩余天数（向上取整，过期或缺失为 0） */
function billing_days_left(?string $expiresAt): int
{
    if (!$expiresAt) return 0;
    $left = strtotime($expiresAt) - strtotime(billing_now());
    return $left > 0 ? (int)ceil($left / 86400) : 0;
}

/* ---------------- GET ---------------- */
if ($method === 'GET') {
    if ($uid <= 0) json_out(['ok' => false, 'msg' => '请先登录'], 401);
    if (($_GET['action'] ?? 'me') !== 'me') json_out(['ok' => false, 'msg' => '未知操作'], 400);

    $planCode = export_plan_for_user($pdo, $uid);
    $plan     = $planCode === 'admin' || $planCode === 'granted'
        ? ['name' => $planCode === 'admin' ? '管理员' : '限免授权']
        : (billing_plan($pdo, $planCode) ?: ['name' => '免费版']);
    $sub      = billing_active_subscription($pdo, $uid);
    $quota    = export_quota_for($pdo, $planCode);

    $agentLimit = !empty($quota['unlimited'])
        ? BILLING_ADMIN_AGENT_RUNS
        : billing_agent_daily($pdo, $uid);

    $orders = [];
    try {
        $stmt = $pdo->prepare(
            'SELECT order_no, plan_code, cycle, amount, status, source, created_at, paid_at
             FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT 5'
        );
        $stmt->execute([$uid]);
        $orders = $stmt->fetchAll() ?: [];
    } catch (Throwable $e) {
        error_log('[BILLING_ORDERS] ' . $e->getMessage());
    }

    json_out([
        'ok'        => true,
        'plan_code' => $planCode,
        'plan_name' => (string)$plan['name'],
        'subscription' => $sub ? [
            'plan_code'  => (string)$sub['plan_code'],
            'plan_name'  => (string)($sub['plan_name'] ?? $sub['plan_code']),
            'started_at' => (string)$sub['started_at'],
            'expires_at' => (string)$sub['expires_at'],
            'days_left'  => billing_days_left((string)$sub['expires_at']),
        ] : null,
        'limits' => [
            'export_packs_per_day' => (int)($quota['packs_per_day'] ?? 0),
            'items_per_pack'       => (int)($quota['items_per_pack'] ?? 0),
            'max_bytes'            => (int)($quota['max_bytes'] ?? 0),
            'unlimited_export'     => !empty($quota['unlimited']),
            'agent_runs_per_day'   => $agentLimit,
        ],
        'usage' => [
            'export_packs_today' => (int)export_pack_day_count($pdo, $uid),
            'agent_runs_today'   => (int)agent_runs_today($pdo, ['user_id' => $uid, 'anon_key' => '']),
        ],
        'orders' => array_map(static function (array $o): array {
            return [
                'order_no'   => (string)$o['order_no'],
                'plan_code'  => (string)$o['plan_code'],
                'cycle'      => (string)$o['cycle'],
                'amount'     => (float)$o['amount'],
                'status'     => (string)$o['status'],
                'source'     => (string)$o['source'],
                'created_at' => (string)$o['created_at'],
                'paid_at'    => $o['paid_at'] ? (string)$o['paid_at'] : null,
            ];
        }, $orders),
    ]);
}

if ($method !== 'POST') {
    json_out(['ok' => false, 'msg' => '不支持的方法'], 405);
}

$body   = get_post();
$action = (string)($body['action'] ?? '');

/* ---------------- 支付回调占位（无会话，靠共享密钥） ---------------- */
if ($action === 'notify') {
    $secret = (string)(getenv('BILLING_NOTIFY_SECRET') ?: '');
    if ($secret === '') {
        json_out(['ok' => false, 'code' => 'not_configured', 'msg' => '支付通道未接入'], 503);
    }

    $orderNo = trim((string)($body['order_no'] ?? ''));
    $channel = trim((string)($body['channel'] ?? '')) ?: 'manual';
    $payNo   = trim((string)($body['pay_no'] ?? ''));
    $given   = (string)($body['secret'] ?? '');

    if (!hash_equals($secret, $given)) {
        json_out(['ok' => false, 'code' => 'bad_sign', 'msg' => '签名校验失败'], 403);
    }

    $result = billing_mark_paid($pdo, $orderNo, $channel, $payNo);
    if ($result['ok']) {
        admin_log('billing_notify', json_encode([
            'order_no' => $orderNo,
            'channel'  => $channel,
            'already'  => $result['already'] ?? false,
        ], JSON_UNESCAPED_UNICODE));
    }
    json_out($result, $result['ok'] ? 200 : 422);
}

/* ---------------- 以下均需登录 ---------------- */
if ($uid <= 0) json_out(['ok' => false, 'msg' => '请先登录'], 401);
verify_csrf();

/* ---------------- 下单（支付占位） ---------------- */
if ($action === 'create_order') {
    ratelimit('billing_order', 10, 60, 'u' . $uid);

    $planCode = trim((string)($body['plan'] ?? ''));
    $cycle    = (string)($body['cycle'] ?? 'month');
    if (!in_array($cycle, ['month', 'year'], true)) $cycle = 'month';

    $plan = billing_plan($pdo, $planCode);
    if (!$plan || (int)$plan['enabled'] !== 1) {
        json_out(['ok' => false, 'code' => 'bad_plan', 'msg' => '套餐不存在或已下架'], 422);
    }
    if ((int)$plan['is_public'] !== 1) {
        json_out(['ok' => false, 'code' => 'contact_us', 'msg' => '该套餐请联系客服开通'], 422);
    }
    $amount = billing_amount($plan, $cycle);
    if ($amount <= 0) {
        json_out(['ok' => false, 'code' => 'free_plan', 'msg' => '该套餐无需购买'], 422);
    }

    try {
        $order = billing_create_order($pdo, $uid, $planCode, $cycle, 'payment', $amount);
    } catch (Throwable $e) {
        error_log('[BILLING_ORDER] ' . $e->getMessage());
        json_out(['ok' => false, 'code' => 'server_error', 'msg' => '下单失败，请稍后重试'], 500);
    }

    json_out([
        'ok'       => true,
        'order_no' => $order['order_no'],
        'amount'   => $amount,
        'plan'     => $planCode,
        'cycle'    => $cycle,
        'status'   => 'pending',
        'pay_mode' => 'mock',
        'msg'      => '订单已创建（订单号 ' . $order['order_no'] . '），请在收银台完成模拟支付。',
    ]);
}

/* ---------------- 模拟支付（演示用，不产生真实扣款） ---------------- */
if ($action === 'mock_pay') {
    if (!billing_mock_pay_enabled()) {
        json_out(['ok' => false, 'code' => 'mock_disabled', 'msg' => '模拟支付已关闭'], 403);
    }
    require_verified_email();
    ratelimit('billing_mock_pay', 10, 60, 'u' . $uid);

    $orderNo = trim((string)($body['order_no'] ?? ''));
    if ($orderNo === '') {
        json_out(['ok' => false, 'code' => 'bad_order', 'msg' => '缺少订单号'], 422);
    }

    $stmt = $pdo->prepare(
        'SELECT order_no, user_id, plan_code, cycle, amount, status FROM orders WHERE order_no = ? LIMIT 1'
    );
    $stmt->execute([$orderNo]);
    $order = $stmt->fetch();
    if (!$order) {
        json_out(['ok' => false, 'code' => 'not_found', 'msg' => '订单不存在'], 404);
    }
    // 只允许本人订单；跨用户连状态都不透露
    if ((int)$order['user_id'] !== $uid) {
        json_out(['ok' => false, 'code' => 'not_found', 'msg' => '订单不存在'], 404);
    }
    if ($order['status'] !== 'pending') {
        json_out(['ok' => false, 'code' => 'bad_status', 'msg' => '订单状态不可支付'], 422);
    }

    $payNo  = 'MOCK' . date('ymdHis') . strtoupper(bin2hex(random_bytes(2)));
    $result = billing_mark_paid($pdo, $orderNo, 'mock', $payNo);
    if (!$result['ok']) {
        json_out($result, 422);
    }

    $sub = billing_active_subscription($pdo, $uid);
    admin_log('billing_mock_pay', json_encode([
        'user_id'  => $uid,
        'order_no' => $orderNo,
        'plan'     => (string)$order['plan_code'],
        'cycle'    => (string)$order['cycle'],
        'amount'   => (float)$order['amount'],
        'already'  => !empty($result['already']),
    ], JSON_UNESCAPED_UNICODE));

    json_out([
        'ok'          => true,
        'order_no'    => $orderNo,
        'plan_code'   => (string)$order['plan_code'],
        'cycle'       => (string)$order['cycle'],
        'amount'      => (float)$order['amount'],
        'pay_channel' => 'mock',
        'pay_no'      => $payNo,
        'expires_at'  => $sub ? (string)$sub['expires_at'] : null,
        'msg'         => $sub
            ? '模拟支付成功，已开通，有效期至 ' . $sub['expires_at']
            : '模拟支付成功，订阅已入账',
    ]);
}

/* ---------------- 兑换码核销 ---------------- */
if ($action === 'redeem') {
    require_verified_email();
    ratelimit('billing_redeem', 5, 300, 'u' . $uid);

    $result = billing_redeem($pdo, $uid, (string)($body['code'] ?? ''));
    if ($result['ok']) {
        admin_log('billing_redeem', json_encode([
            'user_id'    => $uid,
            'plan_code'  => $result['plan_code'] ?? '',
            'expires_at' => $result['expires_at'] ?? '',
        ], JSON_UNESCAPED_UNICODE));
    }
    json_out($result, $result['ok'] ? 200 : 422);
}

json_out(['ok' => false, 'msg' => '未知操作'], 400);
