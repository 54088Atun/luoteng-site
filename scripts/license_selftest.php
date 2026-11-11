<?php
/**
 * W1 §2 许可判定自测（api/license_lib.php）
 *
 * 覆盖：
 *   - 进程内缓存：首次调用只查库 1 次，同进程再调 100 次不再查库
 *   - 用例 1–14：分层、四要素、下载/付费场景、未知 code 降级
 *   - 附加：by 型署名渲染、cc0 不产出空模板、license_view 结构
 *
 * 用法：
 *   php scripts/license_selftest.php
 *   退出码：0 全绿 / 1 有失败 / 2 前置条件不满足（licenses 表不可用）
 *
 * 说明：
 *   api/config.php 会把 error_reporting 关掉（Web 端兜底口径），
 *   本脚本加载后重新打开，确保断言期间的 PHP 警告可见。
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("仅允许 CLI 执行\n"); }

$ROOT = dirname(__DIR__);
require_once $ROOT . '/api/license_lib.php';

error_reporting(E_ALL);
ini_set('display_errors', '1');

final class R {
    public static int $pass = 0;
    public static int $fail = 0;
    public static array $failed = [];
}

function ok(bool $cond, string $name, string $detail = ''): void {
    if ($cond) {
        R::$pass++;
        echo "[PASS] {$name}\n";
        return;
    }
    R::$fail++;
    R::$failed[] = $name;
    echo "[FAIL] {$name}" . ($detail !== '' ? " —— {$detail}" : '') . "\n";
}

function hr(string $title = ''): void {
    echo str_repeat('-', 64), ($title !== '' ? " {$title}" : ''), "\n";
}

/** 当前会话累计 SELECT 次数（SHOW 语句不计入 Com_select） */
function com_select(PDO $pdo): int {
    $row = $pdo->query("SHOW SESSION STATUS LIKE 'Com_select'")->fetch(PDO::FETCH_NUM);
    return (int)($row[1] ?? -1);
}

/* ---------- 前置：licenses 表必须可用 ---------- */
try {
    db()->query('SELECT 1 FROM licenses LIMIT 1');
} catch (Throwable $e) {
    echo "[ABORT] licenses 表不可用，请先执行 sql/2026_11_16_share_core.sql\n";
    echo '        ' . $e->getMessage() . "\n";
    exit(2);
}

/* ---------- 0. 进程内缓存（必须在任何 license_* 调用之前取样） ---------- */
hr('0. 进程内缓存');
$pdo = db();
$c0  = com_select($pdo);
license_row('cc0');
$c1 = com_select($pdo);
for ($i = 0; $i < 100; $i++) { license_row('cc0'); }
$c2 = com_select($pdo);

ok($c1 - $c0 === 1, '首次调用只查库 1 次', 'delta=' . ($c1 - $c0));
ok($c2 - $c1 === 0, '再调 100 次不再查库', 'delta=' . ($c2 - $c1));

/* ---------- 1. 分层与开关 ---------- */
hr('1. 分层与开关');
ok(license_tier('cc0') === 0 && license_allows_download('cc0') && license_allows_paid('cc0') && !license_requires_attribution('cc0'),
    '#1 cc0 = tier0 / 可下载 / 可付费 / 无需署名');

ok(license_tier('pd') === 0 && license_allows_download('pd') && license_allows_paid('pd') && !license_requires_attribution('pd'),
    '#2 pd = 同 cc0');

ok(license_tier('apache-2') === 0 && license_allows_download('apache-2') && license_allows_paid('apache-2') && license_requires_attribution('apache-2'),
    '#3 apache-2 = tier0 / 可下载 / 可付费 / 需署名');

ok(license_tier('by') === 1 && license_allows_download('by') && license_allows_paid('by') && license_requires_attribution('by'),
    '#4 by = tier1 / 可下载 / 可付费 / 需署名');

ok(license_tier('by-sa') === 2 && !license_allows_download('by-sa') && !license_allows_paid('by-sa'),
    '#5 by-sa = tier2 / 不可下载 / 不可付费');

ok(license_tier('by-nc') === 4 && !license_allows_paid('by-nc'), '#6 by-nc = tier4 / 不可付费');
ok(license_tier('by-nd') === 4 && !license_allows_paid('by-nd'), '#7 by-nd = tier4 / 不可付费');

ok(license_tier('unknown') === 4 && !license_allows_download('unknown') && !license_allows_paid('unknown')
   && !license_requires_attribution('unknown') && !license_can_redistribute('unknown'),
    '#8 unknown = 全 false');

ok(license_tier('mixed') === 4 && !license_allows_download('mixed') && !license_allows_paid('mixed')
   && !license_can_redistribute('mixed'),
    '#9 mixed = 全 false（逐条判定，不允许整源放行）');

$row = license_row('cc0x');
ok($row['code'] === 'unknown' && license_allows_paid('cc0x') === false,
    '#10 不存在的 cc0x → 退回 unknown 行且不可付费（不抛异常）');

/* ---------- 2. 四要素与场景校验 ---------- */
hr('2. 四要素与场景校验');

$r = license_check_asset(['license_code' => 'by', 'author' => '', 'source_url' => 'https://example.com/a']);
ok($r['ok'] === false && $r['code'] === 'license_missing_author' && in_array('author', $r['missing'], true),
    '#11 by + author 空 → license_missing_author', json_encode($r, JSON_UNESCAPED_UNICODE));

$r = license_check_asset(['license_code' => 'cc0', 'source_url' => '']);
ok($r['ok'] === false && $r['code'] === 'license_missing_source_url' && in_array('source_url', $r['missing'], true),
    '#12 cc0 + source_url 空 → license_missing_source_url', json_encode($r, JSON_UNESCAPED_UNICODE));

$r = license_check_asset(['license_code' => 'by-sa', 'author' => '某人', 'source_url' => 'https://example.com/b', 'intent' => 'download']);
ok($r['ok'] === false && $r['code'] === 'license_not_redistributable',
    '#13 by-sa 素材调下载判定 → license_not_redistributable', json_encode($r, JSON_UNESCAPED_UNICODE));

$r = license_check_asset(['license_code' => 'by-nc', 'author' => '某人', 'source_url' => 'https://example.com/c', 'intent' => 'paid']);
ok($r['ok'] === false && $r['code'] === 'license_not_commercial',
    '#14 by-nc 素材调付费判定 → license_not_commercial', json_encode($r, JSON_UNESCAPED_UNICODE));

$r = license_check_asset(['license_code' => 'by', 'author' => '佚名', 'source_url' => 'https://example.com/a', 'intent' => 'paid']);
ok($r['ok'] === true && $r['code'] === null && $r['missing'] === [],
    '#15 by 四要素齐全 + 付费场景 → 放行', json_encode($r, JSON_UNESCAPED_UNICODE));

/* ---------- 3. 署名渲染与许可卡 ---------- */
hr('3. 署名渲染与许可卡');

$text = license_attribution(['license_code' => 'by', 'title' => '星夜', 'author' => '佚名', 'source_url' => 'https://example.com/a']);
ok($text === '"星夜" by 佚名, via https://example.com/a, CC BY 4.0',
    'by 型署名按模板渲染', $text);

$text = license_attribution(['license_code' => 'cc0', 'title' => '星夜', 'author' => '佚名', 'source_url' => 'https://example.com/a']);
ok($text === '', 'cc0 返回空串（不产出空模板产物）', $text);

$view = license_view([
    'license_code' => 'apache-2',
    'title'        => '图标',
    'author'       => '字节跳动',
    'source_url'   => 'https://iconpark.oceanengine.com/official',
    'license_url'  => 'https://www.apache.org/licenses/LICENSE-2.0',
]);
ok($view['code'] === 'apache-2' && $view['commercial'] === true && $view['attribution'] === true
   && $view['download'] === true && $view['attribution_text'] !== ''
   && $view['license_url'] === 'https://www.apache.org/licenses/LICENSE-2.0',
    'license_view 结构完整（apache-2）', json_encode($view, JSON_UNESCAPED_UNICODE));

/* ---------- 汇总 ---------- */
hr();
echo 'PASS=' . R::$pass . '  FAIL=' . R::$fail . "\n";
if (R::$fail > 0) {
    echo '失败用例：' . implode(' | ', R::$failed) . "\n";
    exit(1);
}
echo "ALL GREEN\n";
exit(0);
