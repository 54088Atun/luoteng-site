<?php
/**
 * 主页作品集 - 点击热度排行榜 API
 * GET /api/artwork_hot.php?limit=3
 *
 * 口径：热度 = 浏览×1 + 点赞×3 + 收藏×4 + 评论×2（全站累计，不限时间窗口）
 *
 * 为什么用「累计」而不是「本周」：
 *   本站流量很小，实测近 7 天全站作品浏览仅个位数。若按周窗口统计，
 *   榜单长期只有 1 条，页面看起来像坏了（这正是既有 artwork_stats.php
 *   本周榜的真实表现）。累计口径下榜单稳定，并随流量自然增长。
 *
 * 为什么互动权重高于浏览：
 *   浏览同一人可反复产生，权重最低；点赞与收藏需要登录、意图更强，
 *   评论的创作成本最高，故分别给到 3 / 4 / 2 的权重。
 *
 * 健壮性：排行榜是主页的附加模块，任何异常都不应影响主页渲染，
 *   故整体兜底——出错时返回空榜，由前端隐藏该区块。
 *
 * 返回：{ ok, list: [...], limit, total }
 *   list 仅含「热度 > 0」的作品，已按热度倒序；无热度的作品不参与榜单。
 */
require __DIR__ . '/config.php';

// limit 收口：避免被构造超大值拖慢查询
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 3;
if ($limit < 1)  $limit = 1;
if ($limit > 10) $limit = 10;

/** 按作品聚合计数。每张表独立容错：任一表缺失只让该维度按 0 计，不影响其余维度。 */
function artwork_hot_count(PDO $pdo, string $sql): array
{
    try {
        $out = [];
        foreach ($pdo->query($sql)->fetchAll() as $r) {
            $out[(int)$r['k']] = (int)$r['cnt'];
        }
        return $out;
    } catch (\Throwable $e) {
        return [];
    }
}

try {
    $pdo = db();

    // 已发布作品（与 get_artworks.php 的默认过滤保持一致）
    $works = $pdo->query(
        "SELECT id, title, image_url, category, created_at
         FROM artworks
         WHERE status = 'published'
         ORDER BY sort_order ASC, created_at DESC"
    )->fetchAll();

    if ($works === []) {
        json_out(data: ['ok' => true, 'list' => [], 'limit' => $limit, 'total' => 0]);
    }

    $views     = artwork_hot_count($pdo, "SELECT artwork_id AS k, COUNT(*) AS cnt FROM artwork_views GROUP BY artwork_id");
    $likes     = artwork_hot_count($pdo, "SELECT target_id AS k, COUNT(*) AS cnt FROM likes WHERE target_type = 'artwork' GROUP BY target_id");
    $favorites = artwork_hot_count($pdo, "SELECT target_id AS k, COUNT(*) AS cnt FROM favorites WHERE target_type = 'artwork' GROUP BY target_id");
    $comments  = artwork_hot_count($pdo, "SELECT artwork_id AS k, COUNT(*) AS cnt FROM comments GROUP BY artwork_id");

    // 权重：浏览 1 / 点赞 3 / 收藏 4 / 评论 2
    $wView = 1;
    $wLike = 3;
    $wFav  = 4;
    $wCmt  = 2;

    $list = [];
    foreach ($works as $w) {
        $id  = (int)$w['id'];
        $v   = $views[$id]     ?? 0;
        $l   = $likes[$id]     ?? 0;
        $f   = $favorites[$id] ?? 0;
        $c   = $comments[$id]  ?? 0;
        $score = $v * $wView + $l * $wLike + $f * $wFav + $c * $wCmt;

        if ($score <= 0) continue; // 无热度不进榜

        $list[] = [
            'id'        => $id,
            'title'     => $w['title'],
            'image'     => $w['image_url'],
            'category'  => $w['category'],
            'views'     => $v,
            'likes'     => $l,
            'favorites' => $f,
            'comments'  => $c,
            'score'     => $score,
        ];
    }

    // 热度倒序；并列时浏览量高者优先，再并列按 id 保证顺序稳定（避免每次刷新跳动）
    usort($list, function ($a, $b) {
        if ($b['score'] !== $a['score']) return $b['score'] - $a['score'];
        if ($b['views'] !== $a['views']) return $b['views'] - $a['views'];
        return $a['id'] - $b['id'];
    });

    $total = count($list);
    $list  = array_slice($list, 0, $limit);

    // 补上名次，前端无需自行计算
    foreach ($list as $i => &$item) {
        $item['rank'] = $i + 1;
    }
    unset($item);

    json_out(data: [
        'ok'    => true,
        'list'  => $list,
        'limit' => $limit,
        'total' => $total,
    ]);
} catch (\Throwable $e) {
    // 兜底：排行榜不可用时返回空榜（不抛 500），主页据此隐藏该区块
    safe_error('artwork_hot 失败: ' . $e->getMessage());
    json_out(data: ['ok' => false, 'list' => [], 'limit' => $limit, 'total' => 0]);
}
