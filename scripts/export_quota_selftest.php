<?php
/**
 * W6 · 素材导出额度与许可判定离线自测
 *
 * 为什么需要：额度、许可可导出判定、清单渲染都不连库，出错时不会抛异常，
 * 只会静默放行或生成错误清单（例如把 CC BY 素材打进 ZIP、清单漏掉免责声明）。
 * 因此这里对 api/export_lib.php 的纯函数做确定性断言，不连库、不发网络。
 *
 * 用法：php scripts/export_quota_selftest.php
 * 退出码：0 = 全过；1 = 有失败项
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("仅允许 CLI 执行\n");
}

require_once __DIR__ . '/../api/export_lib.php';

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

/* 1. 额度结构 */
$free = export_quota('free');
check('free 每日 1 包', ($free['packs_per_day'] ?? 0) === 1, json_encode($free));
check('free 单包 6 张', ($free['items_per_pack'] ?? 0) === 6);
check('free 展示档为 preview+thumb', ($free['variants'] ?? []) === ['preview', 'thumb']);
check('free 单包 20MB', ($free['max_bytes'] ?? 0) === 20 * 1024 * 1024);
check('free 最小间隔 60s', ($free['min_interval'] ?? 0) === 60);

$unknown = export_quota('not-a-plan');
check('未知档位回落 free', $unknown === $free);

$creator = export_quota('creator');
check('creator 额度高于 free', $creator['packs_per_day'] > $free['packs_per_day'] && $creator['items_per_pack'] > $free['items_per_pack']);

/* 1b. 管理员永久豁免 / 限免档 */
$adminQ = export_quota('admin');
check('admin 不限包数', ($adminQ['unlimited'] ?? false) === true && (int)$adminQ['packs_per_day'] === 0);
check('admin 单包 50 张', (int)$adminQ['items_per_pack'] === 50);
$granted = export_quota('granted');
check('granted 每日 20 包', (int)$granted['packs_per_day'] === 20 && ($granted['unlimited'] ?? true) === false);
check('granted 单包 50 张', (int)$granted['items_per_pack'] === 50);
check('free 不是不限', ($free['unlimited'] ?? true) === false);
check('admin 角色 → admin 档', export_role_plan('admin') === 'admin');
check('super_admin 角色 → admin 档', export_role_plan('super_admin') === 'admin');
check('user 角色 → free', export_role_plan('user') === 'free');
check('observer 角色 → free', export_role_plan('observer') === 'free');

/* 2. 许可可导出判定 */
check('CC0（tier=0/可商用）可导出', export_license_exportable(['tier' => 0, 'commercial_ok' => 1]));
check('Apache-2.0（tier=0/可商用）可导出', export_license_exportable(['tier' => 0, 'commercial_ok' => 1, 'license_code' => 'apache-2']));
check('CC BY（tier=1）不可导出', !export_license_exportable(['tier' => 1, 'commercial_ok' => 1]));
check('tier=0 但非商用不可导出', !export_license_exportable(['tier' => 0, 'commercial_ok' => 0]));
check('缺字段按不可导出处理', !export_license_exportable([]));

/* 3. 打包校验 */
$empty = export_validate_pack([], $free);
check('空选择 → 422 no_items', ($empty['status'] ?? 0) === 422 && ($empty['body']['code'] ?? '') === 'no_items');

$tooMany = [];
for ($i = 1; $i <= 7; $i++) {
    $tooMany[] = ['id' => $i, 'tier' => 0, 'commercial_ok' => 1, 'file_bytes' => 1000, 'license_code' => 'cc0', 'license_name' => 'CC0'];
}
$over = export_validate_pack($tooMany, $free);
check('7 张 → 422 too_many_items', ($over['status'] ?? 0) === 422 && ($over['body']['code'] ?? '') === 'too_many_items');

$badLicense = [['id' => 9, 'tier' => 1, 'commercial_ok' => 1, 'file_bytes' => 1000, 'license_code' => 'by', 'license_name' => 'CC BY 4.0']];
$bad = export_validate_pack($badLicense, $free);
check('CC BY → 422 license_not_exportable', ($bad['status'] ?? 0) === 422 && ($bad['body']['code'] ?? '') === 'license_not_exportable');

$huge = [['id' => 10, 'tier' => 0, 'commercial_ok' => 1, 'file_bytes' => 21 * 1024 * 1024, 'license_code' => 'cc0', 'license_name' => 'CC0']];
$big = export_validate_pack($huge, $free);
check('超体积 → 413 pack_too_large', ($big['status'] ?? 0) === 413 && ($big['body']['code'] ?? '') === 'pack_too_large');

$okRows = [['id' => 11, 'tier' => 0, 'commercial_ok' => 1, 'file_bytes' => 2048, 'license_code' => 'cc0', 'license_name' => 'CC0', 'title' => '示例素材', 'author' => '某作者', 'source_name' => 'The Met', 'source_url' => 'https://example.org/a', 'license_url' => 'https://creativecommons.org/publicdomain/zero/1.0/', 'attribution_required' => 0]];
check('合法 1 张 → 通过', export_validate_pack($okRows, $free) === null);

/* 4. 次日重置秒数 */
$retry = export_retry_after();
check('retry_after 在 1..86400', $retry >= 1 && $retry <= 86400, (string)$retry);

/* 5. 清单渲染 */
$html = export_manifest_html($okRows, '2026-11-14 18:00:00', 'free');
check('HTML 含标题', str_contains($html, '示例素材'));
check('HTML 含作者', str_contains($html, '某作者'));
check('HTML 含许可名', str_contains($html, 'CC0'));
check('HTML 含来源链接', str_contains($html, 'https://example.org/a'));
check('HTML 含免责声明', str_contains($html, EXPORT_MANIFEST_DISCLAIMER));
check('HTML 无 Apache NOTICE', !str_contains($html, 'Apache License 2.0 NOTICE'));

$txt = export_manifest_text($okRows, '2026-11-14 18:00:00', 'free');
check('TXT 含四要素', str_contains($txt, '示例素材') && str_contains($txt, '某作者') && str_contains($txt, 'CC0') && str_contains($txt, 'https://example.org/a'));
check('TXT 含免责声明', str_contains($txt, EXPORT_MANIFEST_DISCLAIMER));

$apache = [['id' => 12, 'tier' => 0, 'commercial_ok' => 1, 'license_code' => 'apache-2', 'license_name' => 'Apache-2.0', 'title' => '图标', 'author' => 'IconPark', 'source_name' => 'IconPark', 'source_url' => 'https://example.org/i', 'license_url' => '', 'attribution_required' => 0]];
check('Apache-2.0 HTML 带 NOTICE', str_contains(export_manifest_html($apache, '2026-11-14 18:00:00', 'free'), 'Apache License 2.0 NOTICE'));
check('Apache-2.0 TXT 带 NOTICE', str_contains(export_manifest_text($apache, '2026-11-14 18:00:00', 'free'), 'Apache License 2.0 NOTICE'));

/* 6. 转义与文件名 */
$xss = [['id' => 13, 'tier' => 0, 'commercial_ok' => 1, 'license_code' => 'cc0', 'license_name' => 'CC0', 'title' => '<script>alert(1)</script>', 'author' => '', 'source_name' => '', 'source_url' => '', 'license_url' => '', 'attribution_required' => 0]];
$htmlXss = export_manifest_html($xss, '2026-11-14 18:00:00', 'free');
check('标题已转义', str_contains($htmlXss, '&lt;script&gt;') && !str_contains($htmlXss, '<script>alert(1)</script>'));

check('中文标题文件名保留', export_safe_filename('缩小 图标', 42, 'png') === '42-缩小_图标.png');
check('空标题回退 asset', export_safe_filename('   ', 7, 'jpg') === '7-asset.jpg');

echo "\n结果：{$pass} 通过 / {$fail} 失败\n";
exit($fail === 0 ? 0 : 1);
