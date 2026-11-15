<?php
/**
 * W7 · 知识库切片纯函数自测
 *
 * 用法：php scripts/kb_chunk_selftest.php
 * 只用内存样例，不加载 config.php，不连接数据库。
 * 退出码：0 全绿 / 1 有失败。
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("本脚本仅允许 CLI 执行\n");
}

require_once __DIR__ . '/../api/kb_chunk_lib.php';

error_reporting(E_ALL);
ini_set('display_errors', '1');

$pass = 0;
$fail = 0;
$failed = [];

function kb_same($expected, $actual, string $name): void
{
    global $pass, $fail, $failed;
    if ($expected === $actual) {
        $pass++;
        echo "[PASS] {$name}\n";
        return;
    }
    $fail++;
    $failed[] = $name;
    $encode = static fn($v): string => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    echo "[FAIL] {$name} —— expected=" . $encode($expected) . ' actual=' . $encode($actual) . "\n";
}

function kb_true(bool $condition, string $name): void
{
    kb_same(true, $condition, $name);
}

echo "== 空输入与短文本 ==\n";
kb_same([], kb_chunk_split(''), '空字符串返回空数组');
kb_same([], kb_chunk_split(" \t\n\n  "), '纯空白返回空数组');
kb_same([], kb_chunk_split('###    '), '只有空标题返回空数组');

$short = kb_chunk_split("# 标题\n\n" . str_repeat('文', 600));
kb_same(1, count($short), '短文只切一片');
kb_same('标题', $short[0]['heading'], '短文标题路径正确');
kb_same('c-0001', $short[0]['anchor'], '首片锚点为 c-0001');
kb_same(600, $short[0]['char_count'], 'char_count 与正文长度一致');
kb_same(kb_chunk_len($short[0]['content']), $short[0]['char_count'], 'char_count 用字符数而非字节数');

$noHeading = kb_chunk_split(str_repeat('无标题正文', 50));
kb_same('', $noHeading[0]['heading'], '无标题文档 heading 为空串');

echo "\n== 长文切分与上限 ==\n";
$para = static fn(int $n, string $ch): string => "第{$n}段：" . str_repeat($ch, 290);
$long = "# 总标题\n\n" . implode("\n\n", [$para(1, '甲'), $para(2, '乙'), $para(3, '丙'), $para(4, '丁')]);
$chunks = kb_chunk_split($long, 500, 800, 0.15);
kb_true(count($chunks) >= 2, '长文切成多片');
$maxLen = 0;
foreach ($chunks as $chunk) {
    $maxLen = max($maxLen, $chunk['char_count']);
}
kb_true($maxLen <= 800, '每片不超过 800 字上限');
kb_same(kb_chunk_len($chunks[0]['content']), $chunks[0]['char_count'], '首片 char_count 自洽');
kb_same(
    mb_substr($chunks[0]['content'], -120, null, 'UTF-8'),
    mb_substr($chunks[1]['content'], 0, 120, 'UTF-8'),
    '第二片以第一片末尾 120 字重叠开头'
);

$anchors = array_column($chunks, 'anchor');
kb_same(['c-0001', 'c-0002'], $anchors, '锚点按序生成');
kb_same(count($anchors), count(array_unique($anchors)), '锚点不重复');

echo "\n== 标题层级 ==\n";
$headingDoc = "# 一级\n\n" . str_repeat('甲', 700) . "\n\n## 二级\n\n" . str_repeat('乙', 700);
$headingChunks = kb_chunk_split($headingDoc, 500, 800, 0.15);
kb_same(2, count($headingChunks), '跨标题长文切两片');
kb_same('一级', $headingChunks[0]['heading'], '首片归属一级标题');
kb_same('一级 / 二级', $headingChunks[1]['heading'], '次片带完整标题路径');
foreach ($headingChunks as $chunk) {
    kb_true($chunk['char_count'] <= 800, '标题切换后仍不超上限');
}

echo "\n== 代码围栏与超长段落 ==\n";
$code = kb_chunk_split("# 代码\n\n```php\nline1\n\nline2\n```\n\n尾段");
kb_same(1, count($code), '代码围栏内的空行不切段');
kb_true(str_contains($code[0]['content'], "line1\n\nline2"), '代码块完整保留');

$oneLine = kb_chunk_split(str_repeat('句号。', 300), 500, 800, 0.15);
kb_true(count($oneLine) >= 2, '超长单段被二次切分');
foreach ($oneLine as $chunk) {
    kb_true($chunk['char_count'] <= 800, '超长单段切分后不超上限');
}

echo "\n== 参数边界 ==\n";
$clamped = kb_chunk_split('文字内容', 800, 100);
kb_same(1, count($clamped), 'max < min 时按 min 兜底仍可切分');
$clamped2 = kb_chunk_split(str_repeat('乙', 1200), 500, 800, 0.9);
kb_true(count($clamped2) >= 2, 'overlap 超过 0.5 时被收窄而非报错');

echo "\n" . str_repeat('-', 64) . "\n";
echo "PASS={$pass}  FAIL={$fail}\n";
if ($fail > 0) {
    echo '失败用例：' . implode(' | ', $failed) . "\n";
    exit(1);
}
echo "ALL GREEN\n";
exit(0);
