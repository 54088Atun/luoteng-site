<?php
/**
 * 素材受控题材规则纯内存自测。
 * 用法：php scripts/asset_topics_selftest.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("本脚本仅允许 CLI 执行\n");
}

$lib = __DIR__ . '/../crawler/lib/asset_topics.php';
if (!is_file($lib)) {
    echo "[FAIL] 受控题材规则库尚不存在\n";
    exit(1);
}
require_once $lib;

error_reporting(E_ALL);
ini_set('display_errors', '1');

$pass = 0;
$fail = 0;

function topic_same($expected, $actual, string $name): void {
    global $pass, $fail;
    if ($expected === $actual) {
        $pass++;
        echo "[PASS] {$name}\n";
        return;
    }
    $fail++;
    $encode = static fn($value): string => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    echo "[FAIL] {$name} —— expected=" . $encode($expected) . " actual=" . $encode($actual) . "\n";
}

$definitions = [
    'landscape' => '风景',
    'people' => '人物',
    'animals' => '动物',
    'plants' => '植物',
    'architecture' => '建筑',
    'transportation' => '交通出行',
    'food' => '美食',
    'technology' => '科技',
    'business' => '商业办公',
    'education' => '教育',
    'art' => '文化艺术',
    'fashion' => '时尚美妆',
    'sports' => '体育运动',
    'health' => '医疗健康',
    'media' => '音乐影音',
    'life' => '生活居家',
    'space' => '天文航天',
    'design' => '设计元素',
    'brand' => '品牌',
    'other' => '其他',
];

topic_same($definitions, asset_topic_definitions(), '受控题材词表与固定顺序');
topic_same('topic-landscape', asset_topic_db_slug('landscape'), '题材数据库 slug 使用受控前缀');
topic_same(true, asset_topic_is_valid('other'), '其他是合法题材');
topic_same(false, asset_topic_is_valid('unknown'), '拒绝未知题材');

$cases = [
    '英文风景标题优先于画布材质' => ['landscape', ['title' => 'Mountain landscape at dusk'], ['Oil on canvas']],
    '中文自然标签归为风景' => ['landscape', ['title' => '无题'], ['自然']],
    '人物肖像优先于绘画分类' => ['people', ['title' => 'Portrait of a Woman'], ['Paintings']],
    '母婴儿童归为人物' => ['people', ['title' => '图标'], ['母婴儿童']],
    '动物名称可识别' => ['animals', ['title' => 'Two horses in a field'], []],
    '植物与花卉可识别' => ['plants', ['title' => 'Botanical study of a rose'], []],
    'IconPark 建筑分类' => ['architecture', ['title' => '图标'], ['建筑']],
    'IconPark 交通旅游分类' => ['transportation', ['title' => '图标'], ['交通旅游']],
    'IconPark 食品分类' => ['food', ['title' => '图标'], ['食品']],
    'IconPark 硬件分类' => ['technology', ['title' => '图标'], ['硬件']],
    'IconPark 办公文档分类' => ['business', ['title' => '图标'], ['办公文档']],
    '教育关键词' => ['education', ['title' => 'School books and education'], []],
    '雕塑归为文化艺术' => ['art', ['title' => ' marble sculpture '], []],
    'IconPark 服饰分类' => ['fashion', ['title' => '图标'], ['服饰']],
    'IconPark 体育运动分类' => ['sports', ['title' => '图标'], ['体育运动']],
    'IconPark 医疗健康分类' => ['health', ['title' => '图标'], ['医疗健康']],
    'IconPark 多媒体音乐分类' => ['media', ['title' => '图标'], ['多媒体音乐']],
    '居家生活关键词' => ['life', ['title' => '家居生活'], []],
    '航天内容优先于宇航员人物词' => ['space', ['title' => 'Apollo astronaut on the Moon'], []],
    'IconPark 编辑分类归为设计元素' => ['design', ['title' => '图标'], ['编辑']],
    '箭头方向归为设计元素' => ['design', ['title' => '图标'], ['箭头方向']],
    '品牌分类独立保留' => ['brand', ['title' => '图标'], ['品牌']],
    '材质不能单独证明题材' => ['other', ['title' => 'Untitled'], ['Oil on canvas']],
    '馆藏部门不能单独证明题材' => ['other', ['title' => 'Untitled'], ['The American Wing']],
    '投稿描述参与题材判断' => ['landscape', ['title' => '周末记录', 'description' => '一张山间湖泊风景照片'], []],
    '英文单词按边界匹配' => ['other', ['title' => 'Sunset Boulevard'], ['The American Wing']],
    '数组标签行与字符串标签等价' => ['animals', ['title' => '图标'], [['name' => '动物']]],
    '空信息使用其他兜底' => ['other', ['title' => ''], []],
];

foreach ($cases as $name => [$expected, $asset, $tags]) {
    topic_same($expected, asset_topic_infer($asset, $tags), $name);
}

echo "\nPASS={$pass} FAIL={$fail}\n";
exit($fail > 0 ? 1 : 0);
