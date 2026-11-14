<?php
/**
 * api/pricing.php —— 订阅套餐公开列表（W10）
 *
 * GET → { ok, currency, plans[], payment }
 *
 * 只读、无需登录。套餐数字全部来自 plans.limits_json（表未迁移时回落
 * api/billing_lib.php 的兜底定义），前台不写死价格与额度。
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/billing_lib.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    json_out(['ok' => false, 'msg' => '不支持的方法'], 405);
}

$plans = billing_plans(db(), true);
$list  = [];
foreach ($plans as $plan) {
    $limits = billing_plan_limits($plan);
    $list[] = [
        'code'        => $plan['code'],
        'name'        => $plan['name'],
        'tagline'     => $plan['tagline'],
        'price_month' => $plan['price_month'],
        'price_year'  => $plan['price_year'],
        'limits'      => [
            'export_packs_per_day' => (int)($limits['export']['packs_per_day'] ?? 0),
            'items_per_pack'       => (int)($limits['export']['items_per_pack'] ?? 0),
            'agent_runs_per_day'   => (int)$limits['agent_runs_per_day'],
            'unlimited_export'     => !empty($limits['export']['unlimited']),
        ],
        'is_public'   => $plan['is_public'],
    ];
}

json_out([
    'ok'       => true,
    'currency' => 'CNY',
    'plans'    => $list,
    'payment'  => [
        // 本轮不接真实支付：下单只落 pending，开通走后台手动或兑换码
        'mode' => 'manual',
        'msg'  => '在线支付通道接入中：可先使用兑换码开通，或联系我们开通团队版',
    ],
]);
