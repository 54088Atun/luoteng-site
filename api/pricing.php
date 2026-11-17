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
        // 本轮按模拟支付运行：下单 → 前台收银台模拟支付 → 开通订阅，不接真实渠道
        'mode' => 'mock',
        'msg'  => '演示环境：下单后在收银台完成「模拟支付」即可开通，不会产生真实扣款；团队版请联系我们开通。',
    ],
]);
