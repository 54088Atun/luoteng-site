<?php
/**
 * 演示材料 · 真实运营指标只读采集脚本（P0-25/26）
 *
 * 用法（服务器）：
 *   /www/server/php/82/bin/php /www/wwwroot/<站点>/scripts/collect_metrics.php
 *
 * 特性：
 *   - 纯只读 SELECT，不写库、不改数据、无副作用。
 *   - 每个查询独立 try/catch，单表缺失不影响整体输出。
 *   - 输出 JSON，直接回填 output/P0-25-26-真实数据与对照实验.md。
 */
error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once __DIR__ . '/../config.php';

$pdo = db();

function one(PDO $pdo, string $sql, array $params = []) {
    try {
        $st = $pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchColumn();
    } catch (Throwable $e) {
        return 'ERR:' . $e->getMessage();
    }
}

function col(PDO $pdo, string $sql) {
    try {
        return $pdo->query($sql)->fetchAll(PDO::FETCH_KEY_PAIR);
    } catch (Throwable $e) {
        return ['_err' => $e->getMessage()];
    }
}

$out = [
    'generated_at' => date('c'),
    // —— 投稿与审核 ——
    'submissions_total'      => one($pdo, 'SELECT COUNT(*) FROM submissions'),
    'submissions_by_status'  => col($pdo, "SELECT status, COUNT(*) FROM submissions GROUP BY status"),
    'submissions_by_type'    => col($pdo, "SELECT type, COUNT(*) FROM submissions GROUP BY type"),
    'submissions_ai_pre'     => one($pdo, "SELECT COUNT(*) FROM submissions WHERE ai_result IS NOT NULL AND ai_result<>''"),
    // —— 内容库 ——
    'artworks_published'     => one($pdo, "SELECT COUNT(*) FROM artworks WHERE status='published'"),
    'artworks_total'         => one($pdo, 'SELECT COUNT(*) FROM artworks'),
    'announcements_total'    => one($pdo, 'SELECT COUNT(*) FROM announcements'),
    // —— 用户 ——
    'users_total'            => one($pdo, 'SELECT COUNT(*) FROM users'),
    'users_active_30d'       => one($pdo, "SELECT COUNT(*) FROM users WHERE last_active >= (NOW() - INTERVAL 30 DAY)"),
    // —— AI 用量 ——
    'ai_usage_total'         => one($pdo, 'SELECT COUNT(*) FROM ai_usage'),
    'ai_usage_by_scene'      => col($pdo, 'SELECT scene, COUNT(*) FROM ai_usage GROUP BY scene'),
    'ai_usage_success_rate'  => one($pdo, 'SELECT ROUND(SUM(CASE WHEN ok=1 THEN 1 ELSE 0 END)*100.0/COUNT(*),2) FROM ai_usage WHERE created_at >= (NOW() - INTERVAL 30 DAY)'),
    'ai_usage_avg_latency_ms'=> one($pdo, 'SELECT ROUND(AVG(latency_ms),0) FROM ai_usage WHERE created_at >= (NOW() - INTERVAL 30 DAY)'),
    // —— 缓存工程化（P0-16 可量化口径）——
    // L1 响应缓存（ai_cache_lib.php，弱个性化短文案）：命中即**未调用上游**，token 记 0
    'cache_l1_hits'          => one($pdo, 'SELECT COALESCE(SUM(cache_hit),0) FROM ai_usage'),
    'cache_l1_hit_rate_pct'  => one($pdo, 'SELECT ROUND(COALESCE(SUM(cache_hit),0)*100.0/NULLIF(COUNT(*),0),2) FROM ai_usage'),
    // 上下文缓存（DeepSeek prompt cache）：命中部分按约 1/10 计价，真实输入成本看未命中部分
    // 统计口径必须排除 cache_hit=1 的行（那些 token 为 NULL，会拉低均值而失真）
    'cache_ctx_prompt_tokens'=> one($pdo, 'SELECT COALESCE(SUM(prompt_tokens),0) FROM ai_usage WHERE cache_hit=0'),
    'cache_ctx_cached_tokens'=> one($pdo, 'SELECT COALESCE(SUM(prompt_cached_tokens),0) FROM ai_usage WHERE cache_hit=0'),
    'cache_ctx_hit_rate_pct' => one($pdo, 'SELECT ROUND(COALESCE(SUM(prompt_cached_tokens),0)*100.0/NULLIF(SUM(prompt_tokens),0),2) FROM ai_usage WHERE cache_hit=0'),
    // —— 流量 ——
    'visit_logs_7d'          => one($pdo, 'SELECT COUNT(*) FROM visit_logs WHERE visited_at >= (NOW() - INTERVAL 7 DAY)'),
    'artwork_views_total'    => one($pdo, 'SELECT COUNT(*) FROM artwork_views'),
    // —— 审核耗时对照（实验一）——
    'review_latency'         => '见下方说明：SELECT reviewed_at-created_at 样本需按 ai_result 是否为空分组导出',
];

echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";

/*
 * 【对照实验补充查询（需在服务器手动执行后回填）】
 *
 * 实验一：AI 前 vs AI 后人工审核耗时
 *   SELECT
 *     CASE WHEN ai_result IS NULL OR ai_result='' THEN 'no_ai' ELSE 'ai_pre' END AS grp,
 *     ROUND(AVG(TIMESTAMPDIFF(SECOND, created_at, reviewed_at)),0) AS avg_sec,
 *     COUNT(*) AS n
 *   FROM submissions WHERE reviewed_at IS NOT NULL
 *   GROUP BY grp;
 *
 * 实验二：客服一轮解决率（代理指标：单会话仅 1 次 chatbot 调用）
 *   -- chatbot 会话维度需按 user_id + 日期聚合，此处给出总量与去重用户
 *   SELECT COUNT(*) AS calls, COUNT(DISTINCT user_id) AS users FROM ai_usage WHERE scene='chatbot';
 */
