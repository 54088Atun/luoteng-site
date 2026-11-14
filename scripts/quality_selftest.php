<?php
/**
 * W11 · 素材质量分离线自测
 *
 * 用法：php scripts/quality_selftest.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("仅允许 CLI 执行\n");
}

require_once __DIR__ . '/../crawler/quality.php';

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

/* 1. 分辨率 */
check('4K 横图分辨率接近满分', quality_resolution_score(['width' => 3840, 'height' => 2160]) >= 0.95);
check('1000×800 分辨率明显更低', quality_resolution_score(['width' => 1000, 'height' => 800]) < 0.35);
check('无尺寸无体积给最低档', quality_resolution_score([]) === 0.15);
check('无尺寸但有体积给 0.35', quality_resolution_score(['bytes' => 1024]) === 0.35);
check('SVG 按矢量给 0.65', quality_resolution_score(['mime' => 'image/svg+xml']) === 0.65);
check('音视频按体积给分', quality_resolution_score(['kind' => 'video', 'bytes' => 5 * 1024 * 1024]) > 0.8);

/* 2. 元数据 */
$fullMeta = [
    'title' => 'Stag at Sharkey\'s',
    'author' => 'George Bellows',
    'bytes' => 123456,
    'width' => 3400,
    'height' => 2542,
    'source_url' => 'https://example.org/a',
    'license_url' => 'https://creativecommons.org/publicdomain/zero/1.0/',
];
check('完整元数据满分', quality_metadata_score($fullMeta) === 1.0);
check('Untitled 不算有效标题', quality_metadata_score(['title' => 'Untitled']) < 0.35);
check('Unknown 作者不算有效作者', quality_metadata_score(['author' => 'Unknown']) < 0.25);
check('缺来源页扣分', quality_metadata_score(['title' => 'abc', 'author' => 'x', 'bytes' => 1, 'width' => 1, 'height' => 1, 'license_url' => 'https://a']) === 0.9);

/* 3. 来源与许可 */
check('tier0 来源满分', quality_source_score(['source_tier' => 0]) === 1.0);
check('tier2 来源 0.55', quality_source_score(['source_tier' => 2]) === 0.55);
check('未知 tier 给 0.4', quality_source_score(['source_tier' => 9]) === 0.4);
check('CC0 许可满分', quality_license_score(['license_code' => 'cc0']) === 1.0);
check('CC BY 许可 0.85', quality_license_score(['license_code' => 'by']) === 0.85);
check('未知许可 0.2', quality_license_score(['license_code' => 'unknown']) === 0.2);

/* 4. 总分 */
$high = $fullMeta + ['kind' => 'photo', 'mime' => 'image/jpeg', 'license_code' => 'cc0', 'source_tier' => 0];
check('高质图 ≥4.5', crawler_quality_score($high) >= 4.5, (string)crawler_quality_score($high));
check('高质图 ≤5', crawler_quality_score($high) <= 5.0);

$low = ['title' => 'Untitled', 'author' => 'Unknown', 'width' => 200, 'height' => 150, 'license_code' => 'unknown', 'source_tier' => 3];
check('低质图 <2.5', crawler_quality_score($low) < 2.5, (string)crawler_quality_score($low));

$icon = ['title' => 'Setting', 'author' => 'IconPark', 'mime' => 'image/svg+xml', 'license_code' => 'apache-2',
         'license_url' => 'https://www.apache.org/licenses/LICENSE-2.0', 'source_url' => 'https://iconpark.oceanengine.com/',
         'source_tier' => 0];
$iconScore = crawler_quality_score($icon);
check('IconPark 图标在 3.5–4.5', $iconScore >= 3.5 && $iconScore <= 4.5, (string)$iconScore);

check('分数保留两位小数', crawler_quality_score($high) === round(crawler_quality_score($high), 2));
check('空行仍能给出 0–5 的分数', crawler_quality_score([]) >= 0 && crawler_quality_score([]) <= 5);

echo "\n结果：{$pass} 通过 / {$fail} 失败\n";
exit($fail === 0 ? 0 : 1);
