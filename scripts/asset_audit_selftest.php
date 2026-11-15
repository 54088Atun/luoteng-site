<?php
/**
 * M1 · 素材许可与疑似重复审计纯函数自测
 *
 * 用法：php scripts/asset_audit_selftest.php
 * 仅使用内存样例，不加载 config.php，不连接数据库。
 * 退出码：0 全绿 / 1 有失败。
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("本脚本仅允许 CLI 执行\n");
}

require_once __DIR__ . '/../crawler/lib/asset_audit_lib.php';

error_reporting(E_ALL);
ini_set('display_errors', '1');

$pass = 0;
$fail = 0;
$failed = [];

function audit_same($expected, $actual, string $name): void {
    global $pass, $fail, $failed;
    if ($expected === $actual) {
        $pass++;
        echo "[PASS] {$name}\n";
        return;
    }

    $fail++;
    $failed[] = $name;
    $encode = static fn($value): string => json_encode(
        $value,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    echo "[FAIL] {$name} —— expected=" . $encode($expected)
        . " actual=" . $encode($actual) . "\n";
}

echo "== 许可四要素 ==\n";
$complete = [
    'license_code' => 'cc0',
    'license_url'  => 'https://creativecommons.org/publicdomain/zero/1.0/',
    'author'       => '作者',
    'source_url'   => 'https://example.com/asset/1',
];
audit_same([], asset_audit_license_issues($complete), '四要素齐全时不产生问题');

$fields = [
    'license_code' => 'license_missing',
    'license_url'  => 'license_missing_license_url',
    'author'       => 'license_missing_author',
    'source_url'   => 'license_missing_source_url',
];
$emptyValues = ['null' => null, 'empty' => '', 'whitespace' => " \t\n"];
foreach ($fields as $field => $reason) {
    $asset = $complete;
    unset($asset[$field]);
    audit_same([$reason], asset_audit_license_issues($asset), "{$field} 字段缺失");

    foreach ($emptyValues as $label => $value) {
        $asset = $complete;
        $asset[$field] = $value;
        audit_same([$reason], asset_audit_license_issues($asset), "{$field} 为 {$label}");
    }
}

audit_same(
    array_values($fields),
    asset_audit_license_issues([]),
    '四要素全部缺失时按固定顺序返回全部原因码'
);
$nonScalar = array_fill_keys(array_keys($fields), []);
audit_same(array_values($fields), asset_audit_license_issues($nonScalar), '非标量字段均视为缺失');

echo "\n== pHash 规范化与距离 ==\n";
audit_same('0123456789abcdef', asset_audit_normalize_phash('0123456789abcdef'), '接受 16 位小写十六进制');
audit_same('0123456789abcdef', asset_audit_normalize_phash("  0123456789ABCDEF\n"), '去除首尾空白并转小写');

$invalidPhashes = [
    'null' => null,
    'integer' => 1234567890123456,
    'empty' => '',
    'short' => '0123456789abcde',
    'long' => '0123456789abcdef0',
    'non_hex' => '0123456789abcdeg',
    'array' => [],
];
foreach ($invalidPhashes as $label => $value) {
    audit_same(null, asset_audit_normalize_phash($value), "拒绝非法 pHash：{$label}");
}

$zero = '0000000000000000';
$distance6 = '000000000000003f';
$distance7 = '000000000000007f';
audit_same(0, asset_audit_phash_distance($zero, $zero), '相同 pHash 距离为 0');
audit_same(6, asset_audit_phash_distance($zero, $distance6), '汉明距离恰好为 6');
audit_same(7, asset_audit_phash_distance($zero, $distance7), '汉明距离恰好为 7');
audit_same(null, asset_audit_phash_distance($zero, 'invalid'), '非法 pHash 不计算距离');
audit_same(true, asset_audit_phash_candidate($zero, $distance6), '距离 6 进入默认候选');
audit_same(false, asset_audit_phash_candidate($zero, $distance7), '距离 7 不进入默认候选');
audit_same(true, asset_audit_phash_candidate($zero, $distance7, 7), '自定义阈值 7 包含距离 7');
audit_same(false, asset_audit_phash_candidate($zero, $zero, -1), '负数阈值安全拒绝');
audit_same(false, asset_audit_phash_candidate($zero, $zero, 65), '超过 64 的阈值安全拒绝');
audit_same(false, asset_audit_phash_candidate($zero, null), '缺失 pHash 不进入候选');

echo "\n== 标题作者归一化 ==\n";
audit_same(
    '星夜thestarry1889',
    asset_audit_normalize_metadata(" 星 夜，【The-Starry】 1889! "),
    '忽略大小写、空白和中英文标点并保留 Unicode 字母数字'
);
audit_same('', asset_audit_normalize_metadata(" \t\n--- *** "), '空白或纯标点归一化为空串');
audit_same('', asset_audit_normalize_metadata([]), '非标量元数据归一化为空串');

$english = asset_audit_title_author_key([
    'title' => 'The Starry Night, 1889!',
    'author' => ' Vincent  van Gogh ',
]);
$englishVariant = asset_audit_title_author_key([
    'title' => 'the-starry-night 1889',
    'author' => 'vincent VAN GOGH',
]);
audit_same('thestarrynight1889|vincentvangogh', $english, '英文标题作者生成预期分组键');
audit_same($english, $englishVariant, '英文写法变体归入同一候选组');
audit_same('星夜高清|梵高', asset_audit_title_author_key([
    'title' => '星 夜（高清）',
    'author' => ' 梵 高 ',
]), '中文标题作者生成预期分组键');
audit_same(null, asset_audit_title_author_key(['title' => '---', 'author' => '作者']), '标题归一化为空时不分组');
audit_same(null, asset_audit_title_author_key(['title' => '标题', 'author' => ' *** ']), '作者归一化为空时不分组');
audit_same(null, asset_audit_title_author_key([]), '标题作者均缺失时不分组');

echo "\n" . str_repeat('-', 64) . "\n";
echo "PASS={$pass}  FAIL={$fail}\n";
if ($fail > 0) {
    echo '失败用例：' . implode(' | ', $failed) . "\n";
    exit(1);
}
echo "ALL GREEN\n";
exit(0);
