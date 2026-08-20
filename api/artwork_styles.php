<?php
/**
 * 画廊 - AI 风格图谱聚合 API（创新模块3）
 * GET /api/artwork_styles.php
 *
 * 返回：
 *   styles    风格分组列表（含作品数与代表性作品）
 *   aiCount   AI 辅助/生成作品数
 *   total     已发布作品总数
 */
require __DIR__ . '/config.php';

$pdo = db();

// 全量已发布作品（含 AI 字段）
$stmt = $pdo->query(
    "SELECT id, title, image_url, category, ai_style, ai_tags, is_ai
     FROM artworks WHERE status = 'published'
     ORDER BY sort_order ASC, created_at DESC"
);
$works = $stmt->fetchAll();

$total   = count($works);
$aiCount = 0;

// 按主风格聚合
$groups = [];
foreach ($works as $w) {
    if ((int)$w['is_ai'] === 1) $aiCount++;
    $style = trim((string)($w['ai_style'] ?? ''));
    if ($style === '') $style = '未分类';
    if (!isset($groups[$style])) {
        $groups[$style] = ['style' => $style, 'count' => 0, 'works' => []];
    }
    $groups[$style]['count']++;
    if (count($groups[$style]['works']) < 6) {
        $groups[$style]['works'][] = [
            'id'    => $w['id'],
            'title' => $w['title'],
            'image' => $w['image_url'],
        ];
    }
}

$styles = array_values($groups);
// 未分类置底
usort($styles, function ($a, $b) {
    $aBottom = $a['style'] === '未分类' ? 1 : 0;
    $bBottom = $b['style'] === '未分类' ? 1 : 0;
    if ($aBottom !== $bBottom) return $aBottom - $bBottom;
    return $b['count'] - $a['count'];
});

json_out(data: [
    'ok'      => true,
    'total'   => $total,
    'aiCount' => $aiCount,
    'styles'  => $styles,
]);
