<?php
/**
 * api/billing.php —— 会员：我的套餐、下单、兑换码核销、支付回调占位（W10）
 *
 * GET  ?action=me                当前套餐 + 额度用量 + 最近订单（需登录）
 * POST { action:'create_order', plan:'creator', cycle:'month'|'year' }
 * POST { action:'redeem', code:'XXXX' }
 * POST { action:'notify', order_no, channel, pay_no, secret }   支付回调占位（无会话）
 *
 * 口径：
 * - 本轮不接真实支付：create_order 只落 pending 订单并提示「支付通道接入中」；
 *   开通靠后台手动或兑换码；notify 需要 BILLING_NOTIFY_SECRET，未配置返回 503。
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
        'pay_mode' => 'manual',
        'msg'      => '订单已创建（订单号 ' . $order['order_no'] . '）。在线支付通道接入中，可先用兑换码开通或联系我们。',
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
