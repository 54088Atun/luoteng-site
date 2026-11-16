<?php
/**
 * 素材受控题材：纯文本规则推断 + 统一落库。
 * 普通来源标签原样保留；受控标签只使用 topic-* slug。
 */

/** 对外固定顺序的题材词表（code => 中文名）。 */
function asset_topic_definitions(): array {
    return [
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
}

function asset_topic_is_valid(string $topic): bool {
    return array_key_exists($topic, asset_topic_definitions());
}

function asset_topic_db_slug(string $topic): string {
    if (!asset_topic_is_valid($topic)) {
        throw new InvalidArgumentException('unknown asset topic: ' . $topic);
    }
    return 'topic-' . $topic;
}

/** 推断优先级与展示顺序分开：具体题材优先，设计元素与来源元数据靠后。 */
function asset_topic_rules(): array {
    return [
        'space' => ['space', 'astronaut', 'nasa', 'moon', 'lunar', 'mars', 'nebula', 'galaxy', 'satellite', 'rocket', 'spacecraft', 'earth', 'planet', 'planets', 'solar', 'universe', 'cosmos', 'astronomy', 'sun', '天文', '航天', '太空', '宇宙', '月球', '火星', '星云', '星系', '卫星', '火箭', '宇航员', '地球', '行星', '太阳'],
        'landscape' => ['nature', 'landscape', 'mountain', 'mountains', 'lake', 'forest', 'seascape', 'waterfall', 'desert', 'outdoor', 'scenery', 'valley', 'river', '风景', '自然', '山水', '湖泊', '山脉', '森林', '海景', '风光', '沙漠', '瀑布', '户外', '河谷'],
        'animals' => ['animal', 'animals', 'horse', 'horses', 'dog', 'cat', 'bird', 'fish', 'deer', 'stag', 'lion', 'tiger', 'elephant', 'butterfly', 'insect', '动物', '马', '狗', '猫', '鸟', '鱼', '鹿', '虎', '狮', '昆虫'],
        'plants' => ['plant', 'plants', 'flower', 'flowers', 'rose', 'botanical', 'tree', 'trees', 'leaf', 'leaves', '植物', '花卉', '花朵', '树木', '玫瑰', '樱花', '莲花', '菊花', '植物学'],
        'architecture' => ['architecture', 'building', 'buildings', 'castle', 'church', 'temple', 'bridge', 'palace', 'cathedral', 'house', 'houses', 'cityscape', '建筑', '房屋', '城堡', '教堂', '寺庙', '宫殿', '桥梁', '城市建筑'],
        'transportation' => ['transportation', 'transport', 'vehicle', 'car', 'cars', 'train', 'railway', 'airplane', 'aircraft', 'ship', 'boat', 'bicycle', 'bike', 'bus', 'traffic', 'travel', 'tourism', '交通', '汽车', '火车', '铁路', '飞机', '航空', '船舶', '自行车', '公交', '旅行', '旅游'],
        'food' => ['food', 'foods', 'fruit', 'fruits', 'vegetable', 'bread', 'cake', 'meal', 'restaurant', 'coffee', 'tea', 'drink', '食品', '美食', '食物', '水果', '蔬菜', '面包', '蛋糕', '咖啡', '茶', '饮料', '餐饮'],
        'technology' => ['technology', 'computer', 'hardware', 'software', 'digital', 'electronic', 'electronics', 'robot', 'device', 'devices', 'phone', 'camera', 'chip', 'circuit', 'internet', '科技', '硬件', '软件', '电脑', '计算机', '电子', '机器人', '设备', '手机', '相机', '芯片', '电路', '网络', '数码'],
        'business' => ['business', 'office', 'document', 'documents', 'finance', 'financial', 'money', 'chart', 'charts', 'graph', 'data', 'currency', 'shopping', 'ecommerce', 'e commerce', 'market', '商业', '办公', '文档', '金融', '财产', '货币', '电商', '购物', '数据图表', '图表', '数据', '市场', '营销'],
        'education' => ['education', 'school', 'book', 'books', 'library', 'student', 'study', 'learning', 'science', 'scientific', '教育', '学校', '校园', '书籍', '图书', '学生', '学习', '教学', '科学'],
        'people' => ['portrait', 'woman', 'man', 'girl', 'boy', 'people', 'person', 'human', 'face', 'child', 'children', 'baby', 'mother', 'family', 'astronaut', '人物', '人像', '肖像', '妇女', '男子', '儿童', '婴儿', '母婴', '手势', '用户人名'],
        'fashion' => ['fashion', 'clothing', 'dress', 'shoes', 'beauty', 'cosmetics', 'makeup', 'jewelry', 'textile', 'costume', '服饰', '时尚', '服装', '衣服', '鞋', '美妆', '化妆', '珠宝', '纺织'],
        'sports' => ['sport', 'sports', 'football', 'basketball', 'baseball', 'soccer', 'tennis', 'swimming', 'athlete', 'fitness', '体育', '运动', '足球', '篮球', '网球', '游泳', '健身'],
        'health' => ['health', 'medical', 'medicine', 'hospital', 'doctor', 'nurse', 'pharmacy', 'dental', 'healthcare', '医疗', '健康', '医学', '医院', '医生', '护士', '药品', '药物', '牙科', '卫生'],
        'media' => ['music', 'audio', 'video', 'film', 'movie', 'cinema', 'television', 'multimedia', '音乐', '音频', '视频', '电影', '影视', '多媒体', '唱片', '乐器'],
        'life' => ['life', 'home', 'household', 'furniture', 'kitchen', 'interior', 'daily', 'lifestyle', '生活', '居家', '家居', '家具', '厨房', '日常', '家庭', '生活用品'],
        'brand' => ['brand', 'brands', 'logo', 'logos', 'trademark', '品牌', '商标'],
        'design' => ['design', 'symbol', 'symbols', 'arrow', 'arrows', 'abstract', 'graphic', 'graphics', 'pattern', 'patterns', 'interface', 'edit', 'editing', 'shape', 'shapes', '设计', '符号', '箭头方向', '抽象图形', '图形', '图案', '界面', '编辑'],
        'art' => ['painting', 'paintings', 'sculpture', 'drawing', 'drawings', 'print', 'prints', 'artwork', 'artworks', 'museum', 'ceramic', 'ceramics', 'calligraphy', 'culture', 'cultural', '艺术', '绘画', '油画', '雕塑', '版画', '素描', '陶瓷', '书法', '文化', '文物', '工艺美术'],
    ];
}

function asset_topic_normalize(string $text): string {
    $lower = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
    $text = preg_replace('/[_\-]+/u', ' ', $lower) ?? $lower;
    return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
}

function asset_topic_contains(string $text, string $keyword): bool {
    if ($keyword === '') return false;
    if (preg_match('/^[\x20-\x7E]+$/', $keyword) === 1) {
        return preg_match('/(?<![a-z0-9])' . preg_quote($keyword, '/') . '(?![a-z0-9])/', $text) === 1;
    }
    return function_exists('mb_strpos')
        ? mb_strpos($text, $keyword, 0, 'UTF-8') !== false
        : strpos($text, $keyword) !== false;
}

/** 根据标题、可选描述和已有标签返回唯一题材；没有可靠证据时归其他。 */
function asset_topic_infer(array $asset, array $tags = []): string {
    $parts = [(string)($asset['title'] ?? ''), (string)($asset['description'] ?? '')];
    foreach ($tags as $tag) {
        $name = is_array($tag) ? ($tag['name'] ?? '') : $tag;
        if (is_scalar($name) && (string)$name !== '') $parts[] = (string)$name;
    }
    $text = asset_topic_normalize(implode(' | ', $parts));

    foreach (asset_topic_rules() as $topic => $keywords) {
        foreach ($keywords as $keyword) {
            if (asset_topic_contains($text, asset_topic_normalize($keyword))) return $topic;
        }
    }
    return 'other';
}

/** 写入唯一受控题材并清除本素材的旧受控题材；不触碰普通标签。 */
function asset_topic_assign(PDO $pdo, int $assetId, string $topic): void {
    if ($assetId <= 0) return;
    $definitions = asset_topic_definitions();
    $slug = asset_topic_db_slug($topic);

    $pdo->prepare(
        'INSERT INTO tags (name, slug, origin) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id), name = VALUES(name)'
    )->execute([$definitions[$topic], $slug, 'pool']);
    $tagId = (int)$pdo->lastInsertId();

    $pdo->prepare('INSERT IGNORE INTO asset_tags (asset_id, tag_id, confidence) VALUES (?, ?, 1.00)')
        ->execute([$assetId, $tagId]);
    $pdo->prepare(
        "DELETE at FROM asset_tags at JOIN tags t ON t.id = at.tag_id
         WHERE at.asset_id = ? AND t.slug LIKE 'topic-%' AND t.slug <> ?"
    )->execute([$assetId, $slug]);
}
