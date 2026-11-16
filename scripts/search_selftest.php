<?php
/**
 * 双库聚合搜索 · 纯内存自测
 *
 * 覆盖：关键词归一化、长度校验、LIKE 通配符转义。
 * 不连接数据库；SQL 行为由接口联调验证。
 */

$lib = __DIR__ . '/../api/search_lib.php';
if (!is_file($lib)) {
    echo "[FAIL] 搜索规则库尚不存在\n";
    exit(1);
}
require_once $lib;

$pass = 0;
$fail = 0;

function search_same($expected, $actual, string $name): void {
    global $pass, $fail;
    if ($expected === $actual) {
        $pass++;
        echo "[PASS] {$name}\n";
        return;
    }
    $fail++;
    echo "[FAIL] {$name}\n  期望: " . var_export($expected, true) . "\n  实际: " . var_export($actual, true) . "\n";
}

search_same('creative commons', search_normalize_query('  creative   commons  '), '去除首尾空白并压缩内部空格');
search_same('风景 素材', search_normalize_query("风景\t素材"), '制表符归一为空格');
search_same(str_repeat('字', 50), search_normalize_query(str_repeat('字', 60)), '关键词长度上限 50 字');
search_same(true, search_query_is_valid('a'), '单字符合法');
search_same(true, search_query_is_valid('许可'), '中文关键词合法');
search_same(false, search_query_is_valid(''), '空关键词不合法');
search_same(false, search_query_is_valid('   '), '纯空白不合法');
search_same(false, search_query_is_valid(str_repeat('字', 51)), '超过 50 字不合法');
search_same('%cc%', search_like_pattern('cc'), '普通关键词包一层通配');
search_same('%100\%%', search_like_pattern('100%'), '百分号转义');
search_same('%a\_b%', search_like_pattern('a_b'), '下划线转义');
search_same('%a\\\\b%', search_like_pattern('a\b'), '反斜杠转义');
search_same('%风景%', search_like_pattern('风景'), '中文关键词原样匹配');

echo "\nPASS={$pass} FAIL={$fail}\n";
exit($fail === 0 ? 0 : 1);
