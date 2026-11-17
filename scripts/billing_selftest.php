<?php
/**
 * W10 · 会员套餐 / 订阅 / 兑换码离线自测
 *
 * 为什么需要：额度一旦写错，导出与助手会静默放宽或误拦；套餐、顺延、订单号
 * 这些又是「出错不报错」的纯函数。这里做确定性断言，不连生产库、不发网络。
 *
 * 用法：php scripts/billing_selftest.php
 * 退出码：0 = 全过；1 = 有失败项
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("仅允许 CLI 执行\n");
}

require_once __DIR__ . '/../api/export_lib.php';
require_once __DIR__ . '/../api/agent/budget_lib.php';

$fail = 0;
$pass = 0;

function check(string $label, bool $ok, string $detail = ''): void
{
    global $fail, $pass;
    if ($ok) {
        $pass++;
        echo "[PASS] {$label}\n";
        return;
    }
    $fail++;
    echo "[FAIL] {$label}" . ($detail !== '' ? " -> {$detail}" : '') . "\n";
}

/* 1. 兜底套餐与内置额度必须一致（防止两处数字漂移） */
$fallback = billing_fallback_plans();
check('兜底套餐 4 档', count($fallback) === 4);
foreach (['free', 'creator', 'pro', 'team'] as $code) {
    $plan = null;
    foreach ($fallback as $p) {
        if ($p['code'] === $code) $plan = $p;
    }
    check("兜底含 {$code}", $plan !== null);
    if (!$plan) continue;

    $builtin = export_quota($code);
    $limits  = billing_plan_limits($plan)['export'];
    foreach (['packs_per_day', 'items_per_pack', 'max_bytes', 'min_interval'] as $key) {
        check(
            "{$code}.{$key} 与 export_quota 一致",
            (int)$limits[$key] === (int)$builtin[$key],
            json_encode([$limits[$key], $builtin[$key]])
        );
    }
    check("{$code} variants 一致", ($limits['variants'] ?? []) === ($builtin['variants'] ?? []));
}

check('免费档助手 20 次/日', billing_plan_limits($fallback[0])['agent_runs_per_day'] === BILLING_FREE_AGENT_RUNS);
check('budget_lib 与 billing_lib 的免费额度一致', AGENT_FREE_DAILY_RUNS === BILLING_FREE_AGENT_RUNS);

/* 2. 行数据归一化 */
$row  = ['code' => 'creator', 'name' => '创作者版', 'price_month' => '19.00', 'price_year' => '168.00', 'limits_json' => '{"export":{"packs_per_day":20},"agent_runs_per_day":200}', 'is_public' => '1', 'enabled' => '1', 'sort_order' => '1'];
$norm = billing_normalize_plan($row);
check('limits_json 解析', ($norm['limits']['export']['packs_per_day'] ?? 0) === 20);
check('价格转 float', $norm['price_month'] === 19.0 && $norm['price_year'] === 168.0);
check('缺 limits 时助手额度回落 20', billing_plan_limits(['code' => 'x', 'limits' => []])['agent_runs_per_day'] === 20);
check('agent_runs_per_day=0 回落 20', billing_plan_limits(['code' => 'x', 'limits' => ['agent_runs_per_day' => 0]])['agent_runs_per_day'] === 20);

/* 3. 月份顺延 */
check('1 月 31 日 +1 月 → 2 月 28 日', billing_add_months('2026-01-31 10:00:00', 1) === '2026-02-28 10:00:00', billing_add_months('2026-01-31 10:00:00', 1));
check('闰年 2 月 29 日 +12 月 → 次年 2 月 28 日', billing_add_months('2024-02-29 08:30:00', 12) === '2025-02-28 08:30:00', billing_add_months('2024-02-29 08:30:00', 12));
check('+12 月跨年', billing_add_months('2026-11-14 09:00:00', 12) === '2027-11-14 09:00:00');
check('+1 月保留时分秒', billing_add_months('2026-11-14 23:59:59', 1) === '2026-12-14 23:59:59', billing_add_months('2026-11-14 23:59:59', 1));
check('months<1 按 1 处理', billing_add_months('2026-11-14 00:00:00', 0) === '2026-12-14 00:00:00');

/* 4. 金额与订单号 */
check('月付取 price_month', billing_amount(['price_month' => 19.0, 'price_year' => 168.0], 'month') === 19.0);
check('年付取 price_year', billing_amount(['price_month' => 19.0, 'price_year' => 168.0], 'year') === 168.0);
check('未知周期按月付', billing_amount(['price_month' => 49.0, 'price_year' => 468.0], 'week') === 49.0);

$no = billing_order_no();
check('订单号格式 LT+12 位+5 位', (bool)preg_match('/^LT\d{12}[A-Z0-9]{5}$/', $no), $no);
check('订单号长度 ≤32', strlen($no) <= 32);
check('订单号不重复', billing_order_no() !== $no);

/* 5. 兑换码字符集 */
$code = billing_code_generate(12);
check('兑换码 12 位', strlen($code) === 12);
check('兑换码不含易混字符 0O1I', !preg_match('/[0O1I]/', $code), $code);
$codes = [];
for ($i = 0; $i < 50; $i++) $codes[] = billing_code_generate(12);
check('50 个兑换码无重复', count(array_unique($codes)) === 50);

/* 6. 兑换入参校验（不连库路径） */
$r1 = billing_redeem(new PDO('sqlite::memory:'), 0, 'ABC123');
check('未登录不能兑换', $r1['ok'] === false && $r1['code'] === 'need_login');
$r2 = billing_redeem(new PDO('sqlite::memory:'), 3, 'A1');
check('过短兑换码被拒', $r2['ok'] === false && $r2['code'] === 'invalid_code');

/* 7. 读路径：用内存 SQLite 验证「套餐驱动额度」 */
$sqliteOk = in_array('sqlite', PDO::getAvailableDrivers(), true);
check('环境具备 pdo_sqlite（读路径断言）', $sqliteOk);
if ($sqliteOk) {
    $db = new PDO('sqlite::memory:');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->exec("CREATE TABLE plans (code TEXT PRIMARY KEY, name TEXT, tagline TEXT, price_month REAL, price_year REAL, limits_json TEXT, is_public INTEGER, enabled INTEGER, sort_order INTEGER)");
    $db->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, role TEXT)");
    $db->exec("CREATE TABLE subscriptions (id INTEGER PRIMARY KEY, user_id INTEGER, plan_code TEXT, started_at TEXT, expires_at TEXT, status TEXT, source TEXT, last_order_id INTEGER)");
    $ins = $db->prepare('INSERT INTO plans VALUES (?,?,?,?,?,?,?,?,?)');
    $ins->execute(['free', '免费版', '', 0, 0, '{"export":{"packs_per_day":1,"items_per_pack":6,"max_bytes":20971520,"min_interval":60,"unlimited":false,"variants":["preview","thumb"]},"agent_runs_per_day":20}', 1, 1, 0]);
    $ins->execute(['creator', '创作者版', '', 19, 168, '{"export":{"packs_per_day":20,"items_per_pack":50,"max_bytes":209715200,"min_interval":30,"unlimited":false,"variants":["preview","thumb","original"]},"agent_runs_per_day":200}', 1, 1, 1]);
    $ins->execute(['team', '团队版', '', 0, 1980, '{"export":{"packs_per_day":200,"items_per_pack":200,"max_bytes":524288000,"min_interval":10,"unlimited":false,"variants":["preview","thumb","original"]},"agent_runs_per_day":2000}', 0, 1, 3]);

    $plans = billing_plans($db, false);
    check('库内套餐 3 条', count($plans) === 3);
    check('公开套餐排除 team', count(billing_plans($db, true)) === 2);

    $creator = billing_plan($db, 'creator');
    check('billing_plan 读到 creator', $creator !== null && $creator['price_month'] === 19.0);

    $quota = export_quota_for($db, 'creator');
    check('creator 导出 20 包/日（来自库）', (int)$quota['packs_per_day'] === 20);
    check('creator 可下原图', in_array('original', $quota['variants'], true));
    check('free 仍为 1 包/日', (int)export_quota_for($db, 'free')['packs_per_day'] === 1);
    check('admin 档不受库影响', !empty(export_quota_for($db, 'admin')['unlimited']));

    $db->exec("INSERT INTO users VALUES (1, 'user')");
    $db->exec("INSERT INTO users VALUES (2, 'admin')");
    check('无订阅 → free', billing_plan_code_for_user($db, 1) === 'free');
    check('管理员 → admin', billing_plan_code_for_user($db, 2) === 'admin');
    check('管理员助手额度封顶 1000', billing_agent_daily($db, 2) === BILLING_ADMIN_AGENT_RUNS);

    $db->exec("INSERT INTO subscriptions VALUES (1, 1, 'creator', '2026-11-01 00:00:00', '2027-11-01 00:00:00', 'active', 'redeem', 1)");
    $sub = billing_active_subscription($db, 1);
    check('生效订阅可读出', $sub !== null && $sub['plan_code'] === 'creator');
    check('订阅用户档位为 creator', billing_plan_code_for_user($db, 1) === 'creator');
    check('订阅用户助手额度 200', billing_agent_daily($db, 1) === 200);
    check('订阅用户导出 20 包/日', (int)export_quota_for($db, billing_plan_code_for_user($db, 1))['packs_per_day'] === 20);

    $db->exec("UPDATE subscriptions SET expires_at = '2020-01-01 00:00:00' WHERE user_id = 1");
    check('过期订阅不再生效', billing_active_subscription($db, 1) === null);
    check('过期后回落 free', billing_plan_code_for_user($db, 1) === 'free');
}

/* 8. 模拟支付开关（默认开启，环境变量可关） */
check('模拟支付默认开启', billing_mock_pay_enabled() === true);
putenv('BILLING_MOCK_PAY=0');
check('BILLING_MOCK_PAY=0 关闭', billing_mock_pay_enabled() === false);
putenv('BILLING_MOCK_PAY=off');
check('BILLING_MOCK_PAY=off 关闭', billing_mock_pay_enabled() === false);
putenv('BILLING_MOCK_PAY=1');
check('BILLING_MOCK_PAY=1 开启', billing_mock_pay_enabled() === true);
putenv('BILLING_MOCK_PAY');

echo "\n结果：{$pass} 通过 / {$fail} 失败\n";
exit($fail === 0 ? 0 : 1);
