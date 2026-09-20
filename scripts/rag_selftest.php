<?php
/**
 * W3-6 · RAG 一期（关键词/BM25）离线自测
 *
 * 为什么需要这个脚本（优化方案 P0-5 / P0-6 / P0-7）：
 *   api/rag_lib.php 一旦接入客服链路（W3-7），它出错的形式不是「报错」，而是
 *   **静默给出不相关的答案**——切分把答案劈成两半、分词漏掉中文词、元数据过滤
 *   把该给的内容滤掉、注入预算超限把上下文挤爆……这些都不会让请求失败，只会让
 *   演示现场「答非所问」，还极难在联调时定位。
 *
 * 因此本脚本把 rag_lib.php 里**所有不依赖数据库与网络**的纯函数拉出来做确定性断言：
 *   1. 缓存层：目录覆盖、读写往返、损坏自愈、清空；
 *   2. 分词：CJK bigram、单字停用词、全角归一、拉丁整词；
 *   3. 切分：300~500 字落点、相邻 80 字重叠、超长单句硬切、空输入；
 *   4. 索引构建：chunk 字段结构、df/avg_dl、预留向量字段、错误透传、空正文；
 *   5. 检索与排序：token 解析、标题加权、同文档去重、topN/topK 夹取；
 *   6. 元数据过滤：source/status/category/tags/date_from/date_to 六项口径；
 *   7. 片段与注入渲染：命中定位、'…' 前缀、注入预算与截断标记；
 *   8. 边界与降级：无检索词、degraded 语义、命中结果抹掉向量字段；
 *   9. 预留向量层：一期关闭、余弦相似度、融合排序（二期接入后此处会改为强断言）。
 *
 * 关键设计：**只测纯函数，不连库、不发网络、不读站点配置**
 *   rag_index() / rag_search() 的语料来自数据库与站点配置（必须在线），
 *   离线无法复现；所以 rag_lib.php 把「算法」与「语料」拆成两层，
 *   本脚本注入合成语料走 rag_index_build() / rag_search_in() 这一层。
 *   若这两层的拆分解耦被破坏（例如把建索引逻辑塞回 rag_index()），本脚本会立刻失败。
 *
 * 隔离措施：
 *   LUOTENG_RAG_CACHE_DIR 指向本进程私有临时目录并在结束时清空，
 *   避免污染测试站/生产站共享的索引缓存。
 *
 * 用法：
 *   php scripts/rag_selftest.php
 *   php scripts/rag_selftest.php --verbose
 *
 * 退出码：0 = 全部通过；1 = 有失败项（可直接接进 CI/提交前检查）。
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit("仅允许 CLI 执行\n"); }

$ROOT    = dirname(__DIR__);
$VERBOSE = in_array('--verbose', array_slice($argv, 1), true);

/* ---------- 缓存隔离：本进程私有目录，测完清空 ---------- */

$RAG_TMP = rtrim(sys_get_temp_dir(), '/\\') . '/rag_selftest_' . getmypid();
@mkdir($RAG_TMP, 0700, true);
putenv('LUOTENG_RAG_CACHE_DIR=' . $RAG_TMP);

require_once $ROOT . '/api/rag_lib.php';

/* ---------- 断言框架（与 ai_contract_selftest.php 同款） ---------- */

final class Result {
    public static int $pass = 0;
    public static int $fail = 0;
    public static array $failed = [];
}

function l(string $s = ''): void { echo $s, "\n"; }
function hr(): void { l(str_repeat('-', 72)); }

function dump($v): string {
    if (is_bool($v))    return $v ? 'true' : 'false';
    if ($v === null)    return 'null';
    if (is_scalar($v))  return var_export($v, true);
    return (string)json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function check(string $name, $actual, $expected): void {
    if ($actual === $expected) {
        Result::$pass++;
        if ($GLOBALS['VERBOSE']) l('  ok   ' . $name . ' = ' . dump($actual));
        return;
    }
    Result::$fail++;
    Result::$failed[] = $name;
    l('  FAIL ' . $name);
    l('       期望: ' . dump($expected));
    l('       实际: ' . dump($actual));
}

function check_true(string $name, bool $cond, string $detail = ''): void {
    if ($cond) {
        Result::$pass++;
        if ($GLOBALS['VERBOSE']) l('  ok   ' . $name . ($detail !== '' ? ' (' . $detail . ')' : ''));
        return;
    }
    Result::$fail++;
    Result::$failed[] = $name;
    l('  FAIL ' . $name . ($detail !== '' ? ' — ' . $detail : ''));
}

/** 浮点比较：IEEE754 下「同一算式」未必逐位相等（如 1.0 可能得 0.9999999999999998），故按容差断言 */
function check_close(string $name, $actual, $expected, float $eps = 1e-9): void {
    $ok = is_numeric($actual) && is_numeric($expected) && abs((float)$actual - (float)$expected) <= $eps;
    check_true($name, $ok, '实际=' . dump($actual) . ' 期望=' . dump($expected));
}

/** 合成语料构造器（结构对齐 rag_doc()，不含任何真实站点数据） */
function mkdoc(string $id, array $over = []): array {
    return array_merge([
        'doc_id' => $id, 'source' => 'faq', 'title' => $id . ' 标题',
        'url' => '/' . $id, 'category' => 'faq', 'tags' => [], 'date' => '',
        'status' => 'published', 'text' => '',
    ], $over);
}

hr();
l('RAG 一期自测（关键词 / BM25）');
l('临时缓存目录: ' . $RAG_TMP);
hr();

/* ================================================================== */
/* 1. 缓存层                                                          */
/* ================================================================== */

l('[1] 缓存层');

check('缓存目录可被 LUOTENG_RAG_CACHE_DIR 覆盖', rag_cache_dir(), $RAG_TMP);

$cacheFile = rag_cache_dir() . '/probe.json';
rag_cache_write($cacheFile, ['generated_at' => '2026-09-20 12:00:00', 'chunks' => [], 'n' => 3]);
check_true('写后可读', is_file($cacheFile), $cacheFile);
check('读写往返一致', rag_cache_read($cacheFile), ['generated_at' => '2026-09-20 12:00:00', 'chunks' => [], 'n' => 3]);
check('不存在返回 null', rag_cache_read(rag_cache_dir() . '/nope.json'), null);

// 结构损坏：应删除文件并静默降级（不能把坏索引一直喂给检索）
file_put_contents($cacheFile, '{ 半个 JSON');
check('损坏缓存返回 null', rag_cache_read($cacheFile), null);
check_true('损坏缓存被删除（自愈）', !is_file($cacheFile), $cacheFile);

// 开关
putenv('LUOTENG_RAG_CACHE=0');
check('LUOTENG_RAG_CACHE=0 时关闭缓存', rag_cache_enabled(), false);
rag_cache_write($cacheFile, ['x' => 1]);
check_true('关闭时不落盘', !is_file($cacheFile));
putenv('LUOTENG_RAG_CACHE=');
check('恢复后默认启用', rag_cache_enabled(), true);

// 清空
rag_cache_write(rag_cache_dir() . '/a.json', ['x' => 1]);
rag_cache_write(rag_cache_dir() . '/b.json', ['x' => 1]);
check('清空缓存返回删除文件数', rag_cache_flush(), 2);
check('清空后目录为空', rag_cache_flush(), 0);

/* ================================================================== */
/* 2. 分词                                                           */
/* ================================================================== */

l('[2] 分词（CJK bigram + 拉丁整词）');

check('中文二元组', rag_tokenize('作品集'), ['作品', '品集']);
check('中文与拉丁混合（先中文后拉丁）', rag_tokenize('Ai 作品'), ['作品', 'ai']);
check('全角字母数字归一为半角', rag_tokenize('１２３４'), ['1234']);
check('单字停用词被丢弃', rag_tokenize('的'), []);
check('空串无 token', rag_tokenize('   '), []);
check('标点不产生 token', rag_tokenize('？！。，'), []);
check('单字非停用词保留（退化召回）', rag_tokenize('猫'), ['猫']);
check('长串中文按相邻二字滑窗', rag_tokenize('甲乙丙'), ['甲乙', '乙丙']);
check('长度 1 的拉丁词丢弃', rag_tokenize('a b'), []);
check('大写拉丁转小写', rag_tokenize('Gallery'), ['gallery']);
check_true('停用词表非空且含常用功能词', in_array('的', rag_stopwords(), true));

/* ================================================================== */
/* 3. 切分（300~500 字 + 80 字重叠）                                  */
/* ================================================================== */

l('[3] 切分');

check('空文本切分为空数组', rag_chunk_text(''), []);
check('纯空白切分为空数组', rag_chunk_text("  \n\t "), []);

// 短文本（<= RAG_CHUNK_MAX）整段返回，不做无意义切分
$shortText = str_repeat('短', 400);
check('短文本保持单段', rag_chunk_text($shortText), [$shortText]);

// 长文本：以 16 字句单元重复 60 次 = 960 字
$unit     = '这是一段用于测试切分的文本内容。';
$longText = str_repeat($unit, 60);
$pieces   = rag_chunk_text($longText);
check_true('长文本被切成多段', count($pieces) > 2, 'count=' . count($pieces));

$lens = array_map(fn($p) => mb_strlen($p), $pieces);
$mid  = array_slice($lens, 0, -1);
$overMax = array_filter($lens, fn($n) => $n > RAG_CHUNK_MAX);
check_true('每段不超过 RAG_CHUNK_MAX', $overMax === [], 'max=' . max($lens));
$underMin = array_filter($mid, fn($n) => $n < RAG_CHUNK_MIN);
check_true('非末段不低于 RAG_CHUNK_MIN', $underMin === [], 'lens=' . implode(',', $lens));

$overlapOk = true;
for ($i = 1; $i < count($pieces); $i++) {
    $tail = mb_substr($pieces[$i - 1], -(int)RAG_CHUNK_OVERLAP);
    if (!str_starts_with($pieces[$i], $tail)) $overlapOk = false;
}
check_true('相邻段保留 ' . RAG_CHUNK_OVERLAP . ' 字重叠', $overlapOk);

// 无标点超长单句：只能硬切，且仍保留重叠
$hard = rag_chunk_text(str_repeat('字', 1200));
check('超长单句硬切落点', array_map(fn($p) => mb_strlen($p), $hard), [500, 500, 360]);
check_true('硬切后连接可覆盖全部内容长度', array_sum(array_map(fn($p) => mb_strlen($p), $hard)) >= 1200);

// 重叠上限受 max/2 约束：传入 999 应被夹取为 100（=200/2）
$clamped = rag_chunk_text(str_repeat('字', 600), 100, 200, 999);
check('重叠超上限被夹取为 max/2', array_map(fn($p) => mb_strlen($p), $clamped), [200, 200, 200, 200, 200]);
check_true('夹取后按 100 字重叠', str_starts_with($clamped[1], mb_substr($clamped[0], -100)));

/* ================================================================== */
/* 4. 索引构建                                                        */
/* ================================================================== */

l('[4] 索引构建');

$bodyFaq  = '本站作品集页面支持按分类筛选，并可以批量下载原图。';
$bodyArt  = '作品集收录了春日系列共十二张照片。';
$docs = [
    mkdoc('faq-1', ['source' => 'faq', 'title' => '作品集上传说明', 'url' => '/faq#1',
        'category' => 'faq', 'tags' => ['作品'], 'date' => '2026-01-10',
        'status' => 'published', 'text' => $bodyFaq]),
    mkdoc('art-1', ['source' => 'artwork', 'title' => '春日摄影集', 'url' => '/art/1',
        'category' => 'artwork', 'tags' => ['摄影', '春'], 'date' => '2026-03-20',
        'status' => 'published', 'text' => $bodyArt]),
    mkdoc('notice-1', ['source' => 'announcement', 'title' => '站内公告', 'url' => '/notice/1',
        'category' => 'notice', 'tags' => [], 'date' => '2026-05-01',
        'status' => 'published', 'text' => $longText]),
];
$idx = rag_index_build($docs, [], '2026-09-20 12:00:00');

check('docs = 传入文档数', $idx['docs'], 3);
check('doc_total = 有正文的文档数', $idx['doc_total'], 3);
check('chunk_total = chunks 实际条数', $idx['chunk_total'], count($idx['chunks']));
check('generated_at 原样透传', $idx['generated_at'], '2026-09-20 12:00:00');
check('无错误时 errors 为空', $idx['errors'], []);
check_true('avg_dl > 0', $idx['avg_dl'] > 0, 'avg_dl=' . round($idx['avg_dl'], 2));

$c0 = $idx['chunks'][0];
check('cid = doc_id#段号', $c0['cid'], 'faq-1#0');
check('短文档只有一段', $c0['chunk_total'], 1);
check('段长 = 正文 mb_strlen', $c0['len'], mb_strlen($bodyFaq));
check('正文原样入索引', $c0['text'], $bodyFaq);
check('doc_id / source / url 透传', [$c0['doc_id'], $c0['source'], $c0['url']], ['faq-1', 'faq', '/faq#1']);
check('date / status 透传', [$c0['date'], $c0['status']], ['2026-01-10', 'published']);
check('tags 保持数组', $c0['tags'], ['作品']);

// 预留向量字段：一期恒为 null / 空串（二期回填入口）
check('预留 embedding = null', $c0['embedding'], null);
check('预留 vector = null', $c0['vector'], null);
check('预留 vector_model = 空串', $c0['vector_model'], '');

// 长文档 = 多段，段内序号连续
$longChunks = array_values(array_filter($idx['chunks'], fn($c) => $c['doc_id'] === 'notice-1'));
check('长文档段数', count($longChunks), count($pieces));
check('段内 chunk_index 连续', array_column($longChunks, 'chunk_index'), range(0, count($longChunks) - 1));
check('每段 chunk_total 均等于文档段数', array_unique(array_column($longChunks, 'chunk_total')), [count($longChunks)]);

// df 统计：正文与标题都计入（唯一 token 计一次）
check_true('df 收录正文词', isset($idx['df']['作品']) && $idx['df']['作品'] >= 2, 'df[作品]=' . ($idx['df']['作品'] ?? 0));
// 「说明」只出现在 faq-1 标题「作品集上传说明」中（bigram 切分为 作品/品集/集上/上传/传说/说明），
// 三篇正文与其他标题均不含 → 命中即证明标题词已并入 df
check_true('df 收录标题词', ($idx['df']['说明'] ?? 0) >= 1, 'df[说明]=' . ($idx['df']['说明'] ?? 0));
check('仅标题出现的词 df = 1', $idx['df']['说明'] ?? 0, 1);
check_true('df 值不超过 chunk_total', max($idx['df']) <= $idx['chunk_total'], 'max_df=' . max($idx['df']));

// 容错：空正文不计入 doc_total；非数组项被跳过
$emptyIdx = rag_index_build([mkdoc('only-title')]);
check('空正文：docs 仍计入', $emptyIdx['docs'], 1);
check('空正文：doc_total = 0', $emptyIdx['doc_total'], 0);
check('空正文：chunk_total = 0', $emptyIdx['chunk_total'], 0);
check('空正文：avg_dl = 0.0', $emptyIdx['avg_dl'], 0.0);

$mixedIdx = rag_index_build([$docs[0], 'not-an-array', 123, null]);
check('非数组项被跳过（docs 按传入计数）', $mixedIdx['docs'], 4);
check('非数组项不产生 chunk', $mixedIdx['chunk_total'], 1);

// 错误透传：降级信息必须原样带出，供上层判断是否可注入
$degradedIdx = rag_index_build([], ['db: 作品表读取失败', 'faq: 文案缺失']);
check('语料侧错误原样透传', $degradedIdx['errors'], ['db: 作品表读取失败', 'faq: 文案缺失']);
check('空语料 chunk_total = 0', $degradedIdx['chunk_total'], 0);
check_true('generatedAt 为空时自动取当前时间',
    (bool)preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string)$degradedIdx['generated_at']),
    $degradedIdx['generated_at']);

/* ================================================================== */
/* 5. 检索与排序                                                      */
/* ================================================================== */

l('[5] 检索与排序');

// 同正文、异标题：验证标题命中的额外加权
$sameBody = '本站作品集页面展示了全部作品集内容并支持筛选。';
$rankIdx  = rag_index_build([
    mkdoc('T', ['title' => '作品集',   'text' => $sameBody]),
    mkdoc('U', ['title' => '关于我们', 'text' => $sameBody]),
]);
$rank = rag_search_in($rankIdx, '作品集');

check('token 与分词结果一致', $rank['tokens'], ['作品', '品集']);
check('matched = 通过过滤的 chunk 数', $rank['matched'], 2);
check('total = 索引 chunk 总数', $rank['total'], 2);
check('标题命中排在首位', $rank['hits'][0]['doc_id'], 'T');
check_true('标题加权确实提高了分数',
    (float)$rank['hits'][0]['score'] > (float)$rank['hits'][1]['score'],
    $rank['hits'][0]['score'] . ' vs ' . $rank['hits'][1]['score']);
check('score 已四舍五入 4 位', round((float)$rank['hits'][0]['score'], 4), (float)$rank['hits'][0]['score']);
check('embedding_used 一期恒为 false', $rank['embedding_used'], false);
check('无错误时 degraded = false', $rank['degraded'], false);
check_true('命中项带可读片段', $rank['hits'][0]['snippet'] !== '', $rank['hits'][0]['snippet']);

// 命中项必须抹掉向量字段（一期无向量，且不应把 null 泄露给前端）
check_true('命中项不含 embedding 字段', !array_key_exists('embedding', $rank['hits'][0]));
check_true('命中项不含 vector 字段', !array_key_exists('vector', $rank['hits'][0]));
check_true('命中项保留 chunk 元信息', array_key_exists('url', $rank['hits'][0]) && array_key_exists('doc_id', $rank['hits'][0]));

// 同文档多段：先按文档去重保证来源多样
$longOnlyIdx = rag_index_build([mkdoc('solo', ['title' => '长文', 'text' => $longText])]);
$solo = rag_search_in($longOnlyIdx, '测试切分', [], 3);
check('只有一篇候选时命中数仍受 topN 约束', count($solo['hits']), 3);
check('候选不足时同一文档可取多段补齐', array_unique(array_column($solo['hits'], 'doc_id')), ['solo']);
check_true('补齐的段落不重复注入同一 chunk',
    count(array_unique(array_column($solo['hits'], 'cid'))) === count($solo['hits']));

// topN / topK 夹取
$manyDocs = [];
for ($i = 0; $i < 25; $i++) {
    $manyDocs[] = mkdoc('m' . $i, ['text' => '作品集说明第 ' . $i . ' 篇']);
}
$manyIdx = rag_index_build($manyDocs);
check('夹具规模', $manyIdx['chunk_total'], 25);
check('topN 下限夹取（0 → 1）', count(rag_search_in($manyIdx, '作品集', [], 0, 0)['hits']), 1);
check('topN 上限夹取（999 → 20）', count(rag_search_in($manyIdx, '作品集', [], 999, 999)['hits']), 20);
check('topK < topN 时抬到 topN（5,1 → 5）', count(rag_search_in($manyIdx, '作品集', [], 5, 1)['hits']), 5);
check('topN=2 时只返回 2 条', count(rag_search_in($manyIdx, '作品集', [], 2, 30)['hits']), 2);
$dedup = rag_search_in($manyIdx, '作品集', [], 3, 30);
check('每篇文档在首选轮次中只出现一次', count(array_unique(array_column($dedup['hits'], 'doc_id'))), 3);

/* ================================================================== */
/* 6. 元数据过滤（P0-6 口径）                                          */
/* ================================================================== */

l('[6] 元数据过滤');

// 6 篇候选，正文都含「作品集」，另有 1 篇（ff-6）只通过过滤但打不出分，
// 用来把 matched（过过滤的 chunk 数）与 hits（打分为正的命中数）分开验证。
$filterDocs = [
    mkdoc('ff-1', ['source' => 'faq', 'category' => 'faq', 'status' => 'published',
        'tags' => ['作品'], 'date' => '2026-01-10', 'text' => '作品集说明：支持按分类筛选并批量下载原图。']),
    mkdoc('ff-2', ['source' => 'artwork', 'category' => 'artwork', 'status' => 'published',
        'tags' => ['摄影', '作品'], 'date' => '2026-03-20', 'text' => '作品集收录春日系列共十二张照片。']),
    mkdoc('ff-3', ['source' => 'announcement', 'category' => 'notice', 'status' => 'published',
        'tags' => [], 'date' => '2026-05-01', 'text' => '作品集页面将于下周更新，请留意公告。']),
    mkdoc('ff-4', ['source' => 'artwork', 'category' => 'artwork', 'status' => 'draft',
        'tags' => ['作品'], 'date' => '', 'text' => '作品集草稿，尚未对外发布。']),
    mkdoc('ff-5', ['source' => 'faq', 'category' => 'faq', 'status' => 'archived',
        'tags' => ['更新'], 'date' => '2026-02-15', 'text' => '作品集旧版说明已归档。']),
    mkdoc('ff-6', ['source' => 'faq', 'category' => 'faq', 'status' => 'published',
        'tags' => [], 'date' => '2026-06-01', 'text' => '本页介绍听雨页面的用法与背景音乐设置。']),
];
$fIdx = rag_index_build($filterDocs);
check('过滤夹具规模', $fIdx['chunk_total'], 6);

$mOnly = fn(array $filters) => rag_search_in($fIdx, '作品集', $filters, 20, 30);

$noFilter = $mOnly([]);
check('无过滤：matched 含未打分项', $noFilter['matched'], 6);
check('无过滤：hits 只含打分命中项', count($noFilter['hits']), 5);

// source：字符串与数组两种写法都要生效
check('source 单值', $mOnly(['source' => 'faq'])['matched'], 3);
check('source 单值：hits 排除未打分项', count($mOnly(['source' => 'faq'])['hits']), 2);
check('source 数组取并集', $mOnly(['source' => ['faq', 'artwork']])['matched'], 5);
check('source 无匹配项时为空', $mOnly(['source' => 'no-such-source'])['matched'], 0);

// status
check('status 单值', $mOnly(['status' => 'published'])['matched'], 4);
check('status 数组', $mOnly(['status' => ['draft', 'archived']])['matched'], 2);

// category
check('category 精确匹配', $mOnly(['category' => 'artwork'])['matched'], 2);

// tags：任一命中即通过（不是全包含）
check('tags 任一命中', $mOnly(['tags' => ['作品']])['matched'], 3);
check('tags 单标签精确', $mOnly(['tags' => ['摄影']])['matched'], 1);
check('tags 无交集时不通过', $mOnly(['tags' => ['不存在的标签']])['matched'], 0);

// date：字典序比较；date 为空的文档跳过日期过滤（不能被静默丢掉）
check('date_from 下界', $mOnly(['date_from' => '2026-03-01'])['matched'], 4);
check('date_to 上界', $mOnly(['date_to' => '2026-02-01'])['matched'], 2);
check('date_from + date_to 闭区间', $mOnly(['date_from' => '2026-03-01', 'date_to' => '2026-05-31'])['matched'], 3);
$inRange = $mOnly(['date_from' => '2026-03-01']);
check_true('空日期文档不被日期过滤丢弃',
    in_array('ff-4', array_column($inRange['hits'], 'doc_id'), true),
    implode(',', array_column($inRange['hits'], 'doc_id')));

// 组合条件：与门
$combo = $mOnly(['source' => 'faq', 'status' => 'published']);
check('source + status 与门', $combo['matched'], 2);
check('source + status 与门：hits', count($combo['hits']), 1);
check('过滤命中项保留溯源字段', [$combo['hits'][0]['doc_id'], $combo['hits'][0]['source']], ['ff-1', 'faq']);

/* ================================================================== */
/* 7. 片段与注入渲染                                                   */
/* ================================================================== */

l('[7] 片段与注入渲染');

// 片段：命中词靠后时前置省略号，让读者一眼看到「为什么命中」
$farText = str_repeat('前', 60) . '作品集' . str_repeat('后', 100);
$snipFar = rag_snippet($farText, rag_tokenize('作品集'));
check_true('命中词靠后时以省略号开头', str_starts_with($snipFar, '…'), $snipFar);
check_true('片段仍包含命中词', str_contains($snipFar, '作品集'));
check('片段总长 = 省略号 + 140 字预算', mb_strlen($snipFar), 141);

// 命中词在前 40 字内：原样返回，不加省略号（避免无意义的视觉噪声）
$nearText = '作品集页面支持按分类筛选。';
check('命中词靠前时原样返回', rag_snippet($nearText, rag_tokenize('作品集')), $nearText);

// 无命中：退化为普通截断，且尾部补省略号表明还有后续
$snipNone = rag_snippet(str_repeat('无关内容', 50), rag_tokenize('作品集'));
check('无命中时截断到 140 字', mb_strlen($snipNone), 140);
check_true('截断后以省略号收尾', str_ends_with($snipNone, '…'), $snipNone);

// 边界
check('空白文本片段为空串', rag_snippet("  \n ", rag_tokenize('作品集')), '');
check('长度 1 的查询词不参与定位（防噪声）', rag_snippet('甲乙丙', ['甲']), '甲乙丙');

// 注入渲染：块头格式、空链接不留括号
$hits2 = [
    ['title' => '标题一', 'url' => '/a', 'text' => '正文一'],
    ['title' => '标题二', 'url' => '/b', 'text' => '正文二'],
];
check('空命中渲染为空串', rag_format_context([]), '');
check('多段拼接格式', rag_format_context($hits2), "【1】标题一（/a）\n正文一\n\n【2】标题二（/b）\n正文二");
check('无链接时不输出括号', rag_format_context([['title' => '无链接', 'url' => '', 'text' => '内容']]), "【1】无链接\n内容");

// 预算控制：第一块完整、第二块按剩余预算截断、最后追加截断标记
$hitsBig = [
    ['title' => '标题一', 'url' => '/a', 'text' => '正文一'],
    ['title' => '标题二', 'url' => '/b', 'text' => str_repeat('正文内容', 60)],
];
$ctx200 = rag_format_context($hitsBig, 200);
check_true('超预算时追加截断标记', str_contains($ctx200, '（更多相关内容未全部列出…）'));
check_true('被截断的块仍保留块头', str_contains($ctx200, '【2】标题二（/b）'));
check('截断后总长 = 完整块 + 截断块 + 标记', mb_strlen($ctx200), 216);

// 剩余预算不足以放块头（<80 字）时不再硬塞半截正文，只留标记
check('剩余预算过小时只留截断标记', rag_format_context($hits2, 12), '（更多相关内容未全部列出…）');

// 默认预算
check('RAG_MAX_CHARS 默认 2200', RAG_MAX_CHARS, 2200);
check('默认预算与显式传 RAG_MAX_CHARS 等价', rag_format_context($hits2), rag_format_context($hits2, RAG_MAX_CHARS));
$ctxHuge = rag_format_context([['title' => '长文', 'url' => '/long', 'text' => str_repeat('内容', 1500)]]);
check_true('默认预算下超长正文被截断', str_contains($ctxHuge, '（更多相关内容未全部列出…）'), 'len=' . mb_strlen($ctxHuge));
check_true('默认预算下渲染长度不超过预算太多', mb_strlen($ctxHuge) <= RAG_MAX_CHARS + 40, 'len=' . mb_strlen($ctxHuge));

/* ================================================================== */
/* 8. 边界与降级                                                       */
/* ================================================================== */

l('[8] 边界与降级');

// 无检索词：必须提前返回。若继续打分，整库都会以 score=0 落进候选池，
// 上层就可能把一堆无关内容当「命中」注入提示词。
$noToken = rag_search_in($fIdx, '的');
check('无检索词：tokens 为空', $noToken['tokens'], []);
check('无检索词：hits 为空', $noToken['hits'], []);
check('无检索词：matched = 0', $noToken['matched'], 0);
check('无检索词：total 仍为索引规模', $noToken['total'], 6);
check('无检索词：context 为空串', $noToken['context'], '');
check('无检索词：给出明确错误信息', $noToken['errors'], ['query: 未解析出有效检索词']);
check('无检索词：degraded 只反映语料侧（此处 false）', $noToken['degraded'], false);

$emptyQuery = rag_search_in($fIdx, '');
check('空查询与纯停用词同路径', $emptyQuery['errors'], ['query: 未解析出有效检索词']);
check('空查询：hits 为空', $emptyQuery['hits'], []);

// 语料侧降级：错误原样透传，上层据此决定是否仍可注入 RAG 上下文
$degradedSearch = rag_search_in($degradedIdx, '作品集');
check('语料错误原样透传', $degradedSearch['errors'], ['db: 作品表读取失败', 'faq: 文案缺失']);
check('语料错误 → degraded = true', $degradedSearch['degraded'], true);
check('空索引下无命中', $degradedSearch['hits'], []);
check('空索引下 total = 0', $degradedSearch['total'], 0);

// 有检索词但全库打不出分：matched 计「过过滤」的 chunk，hits 才计「打分命中」
$noHitSearch = rag_search_in($fIdx, '天气预报', [], 20, 30);
check_true('无相关词时 tokens 非空', $noHitSearch['tokens'] !== [], dump($noHitSearch['tokens']));
check('无相关词：matched 仍计过过滤的 chunk', $noHitSearch['matched'], 6);
check('无相关词：hits 为空', $noHitSearch['hits'], []);
check('无相关词：context 为空串', $noHitSearch['context'], '');
check('无相关词：不视为语料降级', $noHitSearch['degraded'], false);

// 过滤条件排除全部候选
$filteredOut = rag_search_in($fIdx, '作品集', ['status' => 'no-such-status'], 20, 30);
check('过滤全排除：matched = 0', $filteredOut['matched'], 0);
check('过滤全排除：hits 为空', $filteredOut['hits'], []);
check('过滤全排除：total 不受影响', $filteredOut['total'], 6);

// 查询词去重
check('重复查询词被去重', rag_search_in($fIdx, '作品集 作品集')['tokens'], ['作品', '品集']);

// 空索引：不应报错，只是没有内容可给
$emptySearch = rag_search_in(rag_index_build([]), '作品集');
check('空索引：total = 0', $emptySearch['total'], 0);
check('空索引：hits 为空', $emptySearch['hits'], []);
check('空索引：degraded = false（语料为空不等于降级）', $emptySearch['degraded'], false);

/* ================================================================== */
/* 9. 预留向量层（二期）                                               */
/* ================================================================== */

l('[9] 预留向量层');

check('嵌入默认关闭（无配置文件与环境变量）', rag_embedding_config()['enabled'], false);
check('嵌入未就绪', rag_embedding_enabled(), false);
check_true('配置需说明未启用原因', str_contains(rag_embedding_config()['note'], '一期'), rag_embedding_config()['note']);

// 余弦：正交 0、同向 1、空/零向量 0、维度不等按较短侧截断计算（浮点按容差比较）
check_close('正交向量相似度 0', rag_cosine([1.0, 0.0], [0.0, 1.0]), 0.0);
check_close('同向向量相似度 1', rag_cosine([1.0, 2.0], [1.0, 2.0]), 1.0);
check_close('空向量相似度 0', rag_cosine([], [1.0, 2.0]), 0.0);
check_close('零向量相似度 0', rag_cosine([0.0, 0.0], [1.0, 2.0]), 0.0);
check_close('维度不等时按较短侧计算', rag_cosine([1.0, 2.0], [1.0, 2.0, 9.0]), 1.0);

// 一期所有 chunk 的 vector 均为 null，向量召回必然为空（非空入参需连库，此处不测）
check('空查询向量返回空数组', rag_vector_search([]), []);

// 融合：两侧各自按最大值归一化后加权，alpha 为关键词侧权重
$kwHits = [['cid' => 'a', 'score' => 2.0], ['cid' => 'b', 'score' => 1.0]];
$vhHits = [['cid' => 'b', 'score' => 0.8], ['cid' => 'c', 'score' => 0.4]];

$merged = rag_hybrid_merge($kwHits, $vhHits, 0.5);
check('融合后按分数降序', array_column($merged, 'cid'), ['b', 'a', 'c']);
check('融合分数 = 归一化加权和', array_column($merged, 'score'), [0.75, 0.5, 0.25]);

$mergedKw = rag_hybrid_merge($kwHits, $vhHits, 5.0);   // alpha 上界夹取到 1.0
check('alpha > 1 夹取为 1（纯关键词）', array_column($mergedKw, 'cid'), ['a', 'b', 'c']);
check('alpha = 1 时向量侧权重清零', array_column($mergedKw, 'score'), [1.0, 0.5, 0.0]);

$mergedVec = rag_hybrid_merge($kwHits, $vhHits, -1.0); // alpha 下界夹取到 0.0
check('alpha < 0 夹取为 0（纯向量）', array_column($mergedVec, 'cid'), ['b', 'c', 'a']);
check('alpha = 0 时关键词侧权重清零', array_column($mergedVec, 'score'), [1.0, 0.5, 0.0]);

/* ================================================================== */
/* 收尾                                                                */
/* ================================================================== */

hr();
l(sprintf('通过 %d 项，失败 %d 项', Result::$pass, Result::$fail));
if (Result::$failed !== []) {
    l('失败项：');
    foreach (Result::$failed as $name) l('  - ' . $name);
}
l(Result::$fail === 0 ? 'RAG 一期自测全部通过' : 'RAG 一期自测存在失败项，请修复后重跑');

// 清理本进程私有缓存目录，不污染测试站/生产站共享索引缓存
rag_cache_flush();
@rmdir($RAG_TMP);
hr();

exit(Result::$fail === 0 ? 0 : 1);
