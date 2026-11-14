<?php
/**
 * api/admin/billing.php —— 会员与订单（后台，W10）
 *
 * GET  ?action=overview                概览：套餐 + 统计 + 最近订单 + 最近兑换码
 * GET  ?action=orders&status=&plan=&q=&page=1
 * GET  ?action=codes
 * POST { action:'save_plan', code, name, tagline, price_month, price_year, is_public, enabled, limits }
 * POST { action:'open',   user_id, plan_code, months, note? }     手动开通 / 顺延
 * POST { action:'cancel', user_id }                               立即退订
 * POST { action:'refund', order_id, reason? }                     订单退款（并退订）
 * POST { action:'create_codes', plan_code, months, count, max_uses, expires_at?, note? }
 *
 * 权限：require_admin()，模块键 billing（超管天然放行；普通管理员需在用户管理勾选）。
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../billing_lib.php';

$pdo    = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

require_admin();

/** 订单行 → 前端结构（含用户名） */
function billing_admin_order_row(array $r): array
{
    return [
        'id'         => (int)$r['id'],
        'order_no'   => (string)$r['order_no'],
        'user_id'    => (int)$r['user_id'],
        'username'   => (string)($r['username'] ?? ''),
        'nickname'   => (string)($r['nickname'] ?? ''),
        'plan_code'  => (string)$r['plan_code'],
        'cycle'      => (string)$r['cycle'],
        'amount'     => (float)$r['amount'],
        'status'     => (string)$r['status'],
        'source'     => (string)$r['source'],
        'pay_channel' => (string)($r['pay_channel'] ?? ''),
        'paid_at'    => $r['paid_at'] ? (string)$r['paid_at'] : null,
        'created_at' => (string)$r['created_at'],
        'remark'     => (string)($r['remark'] ?? ''),
    ];
}

/* ---------------- GET ---------------- */
if ($method === 'GET') {
    $action = (string)($_GET['action'] ?? 'overview');

    if ($action === 'orders') {
        $where  = [];
        $params = [];
        $status = trim((string)($_GET['status'] ?? ''));
        if (in_array($status, ['pending', 'paid', 'cancelled', 'refunded'], true)) {
            $where[]  = 'o.status = ?';
            $params[] = $status;
        }
        $plan = trim((string)($_GET['plan'] ?? ''));
        if ($plan !== '') {
            $where[]  = 'o.plan_code = ?';
            $params[] = $plan;
        }
        $q = trim((string)($_GET['q'] ?? ''));
        if ($q !== '') {
            $where[]  = '(o.order_no LIKE ? OR u.username LIKE ? OR u.nickname LIKE ?)';
            $like     = '%' . $q . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $page  = max(1, (int)($_GET['page'] ?? 1));
        $size  = 20;
        $sql   = 'FROM orders o LEFT JOIN users u ON u.id = o.user_id';
        if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);

        $count = $pdo->prepare('SELECT COUNT(*) ' . $sql);
        $count->execute($params);
        $total = (int)$count->fetchColumn();

        $stmt = $pdo->prepare(
            'SELECT o.*, u.username, u.nickname ' . $sql . ' ORDER BY o.id DESC LIMIT ' . $size . ' OFFSET ' . (($page - 1) * $size)
        );
        $stmt->execute($params);

        json_out([
            'ok'     => true,
            'orders' => array_map('billing_admin_order_row', $stmt->fetchAll() ?: []),
            'total'  => $total,
            'page'   => $page,
            'pages'  => max(1, (int)ceil($total / $size)),
        ]);
    }

    if ($action === 'codes') {
        $rows = $pdo->query(
            'SELECT id, code, plan_code, months, max_uses, used_count, expires_at, note, created_at
             FROM billing_redeem_codes ORDER BY id DESC LIMIT 100'
        )->fetchAll() ?: [];
        json_out(['ok' => true, 'codes' => array_map(static function (array $r): array {
            return [
                'id'         => (int)$r['id'],
                'code'       => (string)$r['code'],
                'plan_code'  => (string)$r['plan_code'],
                'months'     => (int)$r['months'],
                'max_uses'   => (int)$r['max_uses'],
                'used_count' => (int)$r['used_count'],
                'expires_at' => $r['expires_at'] ? (string)$r['expires_at'] : null,
                'note'       => (string)($r['note'] ?? ''),
                'created_at' => (string)$r['created_at'],
            ];
        }, $rows)]);
    }

    if ($action !== 'overview') json_out(['ok' => false, 'msg' => '未知操作'], 400);

    $since = date('Y-m-d H:i:s', strtotime('-30 days'));
    $stmt  = $pdo->prepare(
        "SELECT COUNT(*) AS cnt, COALESCE(SUM(amount), 0) AS amount FROM orders
         WHERE status = 'paid' AND paid_at >= ?"
    );
    $stmt->execute([$since]);
    $paid = $stmt->fetch() ?: ['cnt' => 0, 'amount' => 0];

    $activeSubs = (int)$pdo->query(
        "SELECT COUNT(*) FROM subscriptions WHERE status = 'active' AND expires_at > NOW()"
    )->fetchColumn();
    $pending = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'pending'")->fetchColumn();

    $recentOrders = $pdo->query(
        'SELECT o.*, u.username, u.nickname FROM orders o LEFT JOIN users u ON u.id = o.user_id
         ORDER BY o.id DESC LIMIT 10'
    )->fetchAll() ?: [];

    $recentSubs = $pdo->query(
        'SELECT s.*, u.username, u.nickname FROM subscriptions s LEFT JOIN users u ON u.id = s.user_id
         ORDER BY s.expires_at DESC LIMIT 10'
    )->fetchAll() ?: [];

    $codes = $pdo->query(
        'SELECT code, plan_code, months, max_uses, used_count, expires_at FROM billing_redeem_codes
         ORDER BY id DESC LIMIT 5'
    )->fetchAll() ?: [];

    json_out([
        'ok'    => true,
        'stats' => [
            'paid_30d'      => (int)$paid['cnt'],
            'revenue_30d'   => (float)$paid['amount'],
            'active_subs'   => $activeSubs,
            'pending_orders' => $pending,
        ],
        'plans' => billing_plans($pdo),
        'orders' => array_map('billing_admin_order_row', $recentOrders),
        'subscriptions' => array_map(static function (array $r): array {
            return [
                'user_id'    => (int)$r['user_id'],
                'username'   => (string)($r['username'] ?? ''),
                'nickname'   => (string)($r['nickname'] ?? ''),
                'plan_code'  => (string)$r['plan_code'],
                'started_at' => (string)$r['started_at'],
                'expires_at' => (string)$r['expires_at'],
                'status'     => (string)$r['status'],
                'source'     => (string)$r['source'],
            ];
        }, $recentSubs),
        'codes' => $codes,
    ]);
}

if ($method !== 'POST') {
    json_out(['ok' => false, 'msg' => '不支持的方法'], 405);
}

verify_csrf();
$body   = get_post();
$action = (string)($body['action'] ?? '');

/* ---------------- 套餐保存 ---------------- */
if ($action === 'save_plan') {
    $code = trim((string)($body['code'] ?? ''));
    $plan = billing_plan($pdo, $code);
    if (!$plan) json_out(['ok' => false, 'msg' => '套餐不存在'], 404);

    $name = trim((string)($body['name'] ?? $plan['name']));
    if ($name === '' || mb_strlen($name, 'UTF-8') > 64) {
        json_out(['ok' => false, 'msg' => '套餐名需为 1–64 字'], 422);
    }
    $priceMonth = (float)($body['price_month'] ?? $plan['price_month']);
    $priceYear  = (float)($body['price_year'] ?? $plan['price_year']);
    if ($priceMonth < 0 || $priceYear < 0) json_out(['ok' => false, 'msg' => '价格不能为负'], 422);

    $limits = billing_plan_limits($plan);
    $in     = is_array($body['limits'] ?? null) ? $body['limits'] : [];
    $export = $limits['export'];
    foreach (['packs_per_day', 'items_per_pack', 'max_bytes', 'min_interval'] as $key) {
        if (isset($in[$key])) {
            $val = (int)$in[$key];
            if ($val < 0) json_out(['ok' => false, 'msg' => '额度不能为负'], 422);
            $export[$key] = $val;
        }
    }
    if (isset($in['agent_runs_per_day'])) {
        $agent = (int)$in['agent_runs_per_day'];
        if ($agent < 1) json_out(['ok' => false, 'msg' => '助手次数需 ≥ 1'], 422);
    } else {
        $agent = $limits['agent_runs_per_day'];
    }

    $pdo->prepare(
        'UPDATE plans SET name = ?, tagline = ?, price_month = ?, price_year = ?, limits_json = ?,
                is_public = ?, enabled = ?, sort_order = ? WHERE code = ?'
    )->execute([
        $name,
        mb_substr((string)($body['tagline'] ?? $plan['tagline']), 0, 128, 'UTF-8'),
        $priceMonth,
        $priceYear,
        json_encode(['export' => $export, 'agent_runs_per_day' => $agent], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        isset($body['is_public']) ? (int)(bool)$body['is_public'] : $plan['is_public'],
        isset($body['enabled']) ? (int)(bool)$body['enabled'] : $plan['enabled'],
        isset($body['sort_order']) ? (int)$body['sort_order'] : $plan['sort_order'],
        $code,
    ]);

    admin_log('billing_plan_save', json_encode(['code' => $code, 'price_month' => $priceMonth, 'price_year' => $priceYear], JSON_UNESCAPED_UNICODE));
    json_out(['ok' => true, 'msg' => '已保存']);
}

/* ---------------- 手动开通 / 顺延 ---------------- */
if ($action === 'open') {
    $userId = (int)($body['user_id'] ?? 0);
    $planCode = trim((string)($body['plan_code'] ?? ''));
    $months = (int)($body['months'] ?? 1);
    $note   = trim((string)($body['note'] ?? ''));

    if ($userId <= 0) json_out(['ok' => false, 'msg' => '请选择用户'], 422);
    if (!billing_plan($pdo, $planCode)) json_out(['ok' => false, 'msg' => '套餐不存在'], 422);
    if ($months < 1 || $months > 36) json_out(['ok' => false, 'msg' => '时长需为 1–36 个月'], 422);

    $stmt = $pdo->prepare('SELECT id, username FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    if (!$user) json_out(['ok' => false, 'msg' => '用户不存在'], 404);

    $pdo->beginTransaction();
    try {
        $order = billing_create_order($pdo, $userId, $planCode, $months >= 12 ? 'year' : 'month', 'manual', 0.0, $note !== '' ? $note : '后台手动开通', 'paid');
        $sub   = billing_subscribe($pdo, $userId, $planCode, $months, 'manual', $order['id']);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[BILLING_OPEN] ' . $e->getMessage());
        json_out(['ok' => false, 'msg' => '开通失败，请稍后重试'], 500);
    }

    admin_log('billing_sub_open', json_encode([
        'user_id'   => $userId,
        'plan_code' => $planCode,
        'months'    => $months,
        'order_no'  => $order['order_no'],
    ], JSON_UNESCAPED_UNICODE));

    json_out([
        'ok'         => true,
        'msg'        => '已开通至 ' . $sub['expires_at'],
        'expires_at' => $sub['expires_at'],
        'order_no'   => $order['order_no'],
    ]);
}

/* ---------------- 退订 ---------------- */
if ($action === 'cancel') {
    $userId = (int)($body['user_id'] ?? 0);
    if ($userId <= 0) json_out(['ok' => false, 'msg' => '缺少用户'], 422);

    $ok = billing_cancel_subscription($pdo, $userId);
    if (!$ok) json_out(['ok' => false, 'msg' => '该用户没有生效中的订阅'], 404);

    admin_log('billing_sub_cancel', json_encode(['user_id' => $userId], JSON_UNESCAPED_UNICODE));
    json_out(['ok' => true, 'msg' => '已退订，立即恢复免费额度']);
}

/* ---------------- 退款 ---------------- */
if ($action === 'refund') {
    $orderId = (int)($body['order_id'] ?? 0);
    $reason  = trim((string)($body['reason'] ?? ''));
    if ($orderId <= 0) json_out(['ok' => false, 'msg' => '缺少订单'], 422);

    $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? LIMIT 1');
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();
    if (!$order) json_out(['ok' => false, 'msg' => '订单不存在'], 404);
    if ($order['status'] !== 'paid') json_out(['ok' => false, 'msg' => '只有已支付订单可退款'], 422);

    $pdo->prepare("UPDATE orders SET status = 'refunded', remark = ? WHERE id = ?")
        ->execute([mb_substr('退款：' . ($reason !== '' ? $reason : '后台操作'), 0, 255, 'UTF-8'), $orderId]);

    // 只回滚「这笔订单开通的那段订阅」：订阅的最后订单号一致才退订，避免误伤后续续费
    $stmt = $pdo->prepare('SELECT last_order_id FROM subscriptions WHERE user_id = ? LIMIT 1');
    $stmt->execute([(int)$order['user_id']]);
    $lastOrderId = (int)($stmt->fetchColumn() ?: 0);
    if ($lastOrderId === $orderId) {
        billing_cancel_subscription($pdo, (int)$order['user_id']);
    }

    admin_log('billing_refund', json_encode(['order_id' => $orderId, 'order_no' => (string)$order['order_no']], JSON_UNESCAPED_UNICODE));
    json_out(['ok' => true, 'msg' => '已退款' . ($lastOrderId === $orderId ? '，并结束订阅' : '')]);
}

/* ---------------- 生成兑换码 ---------------- */
if ($action === 'create_codes') {
    $planCode = trim((string)($body['plan_code'] ?? ''));
    $months   = (int)($body['months'] ?? 1);
    $count    = (int)($body['count'] ?? 1);
    $maxUses  = (int)($body['max_uses'] ?? 1);
    $note     = mb_substr(trim((string)($body['note'] ?? '')), 0, 100, 'UTF-8');
    $expires  = trim((string)($body['expires_at'] ?? ''));

    if (!billing_plan($pdo, $planCode)) json_out(['ok' => false, 'msg' => '套餐不存在'], 422);
    if ($months < 1 || $months > 36) json_out(['ok' => false, 'msg' => '时长需为 1–36 个月'], 422);
    if ($count < 1 || $count > 50) json_out(['ok' => false, 'msg' => '单次生成 1–50 个'], 422);
    if ($maxUses < 1 || $maxUses > 1000) json_out(['ok' => false, 'msg' => '每码可用次数 1–1000'], 422);

    $expiresAt = null;
    if ($expires !== '') {
        $raw = str_replace('T', ' ', $expires);
        if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $raw)) {
            json_out(['ok' => false, 'msg' => '过期时间格式不正确'], 422);
        }
        $expiresAt = strlen($raw) === 16 ? $raw . ':00' : $raw;
    }

    $ins  = $pdo->prepare(
        'INSERT INTO billing_redeem_codes (code, plan_code, months, max_uses, expires_at, note, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $made = [];
    for ($i = 0; $i < $count; $i++) {
        for ($try = 0; $try < 5; $try++) {
            $code = billing_code_generate(12);
            try {
                $ins->execute([$code, $planCode, $months, $maxUses, $expiresAt, $note !== '' ? $note : null, (int)$_SESSION['user_id']]);
                $made[] = $code;
                break;
            } catch (Throwable $e) {
                // 唯一键冲突：换一个再试；连续 5 次失败说明随机源异常
                if ($try === 4) {
                    error_log('[BILLING_CODES] ' . $e->getMessage());
                    json_out(['ok' => false, 'msg' => '生成失败，请重试'], 500);
                }
            }
        }
    }

    admin_log('billing_codes_create', json_encode(['plan_code' => $planCode, 'count' => count($made), 'months' => $months], JSON_UNESCAPED_UNICODE));
    json_out(['ok' => true, 'codes' => $made, 'msg' => '已生成 ' . count($made) . ' 个兑换码']);
}

json_out(['ok' => false, 'msg' => '未知操作'], 400);
