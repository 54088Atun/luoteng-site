<?php
/**
 * 投稿链路服务器自检（临时诊断用）
 * 用法：/www/server/php/82/bin/php /www/wwwroot/<站点>/scripts/diag_submissions.php
 * 输出各项检查结果，不修改任何数据。
 */
error_reporting(E_ALL);
ini_set('display_errors', '1');

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../api/moderation_lib.php';

$pdo = db();
echo "=== PHP ===\n", PHP_VERSION, "\n\n";

echo "=== 表结构 submissions ===\n";
try {
    $cols = $pdo->query('SHOW COLUMNS FROM submissions')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($cols as $c) {
        echo str_pad($c['Field'], 18), $c['Type'], "\n";
    }
} catch (Throwable $e) {
    echo '!! 读取列失败: ', $e->getMessage(), "\n";
}
echo "\n=== 模拟 GET 详情(id=7, 无权限约束仅测 SQL) ===\n";
try {
    $stmt = $pdo->prepare('SELECT id, type, title, payload, status, ai_result, review_reason, created_at, reviewed_at, trashed_at FROM submissions WHERE id = ?');
    $stmt->execute([7]);
    $r = $stmt->fetch();
    echo 'SQL OK, row=', $r ? 'yes' : 'no', "\n";
} catch (Throwable $e) {
    echo '!! SQL 失败: ', $e->getMessage(), "\n";
}

echo "=== 逐条模拟 GET 详情（与 /api/submissions.php?id=N 完全一致） ===\n";
try {
    $ids = $pdo->query('SELECT id FROM submissions ORDER BY id DESC LIMIT 30')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $sid) {
        try {
            $stmt = $pdo->prepare('SELECT id, type, title, payload, status, ai_result, review_reason, created_at, reviewed_at, trashed_at FROM submissions WHERE id = ?');
            $stmt->execute([$sid]);
            $r = $stmt->fetch();
            $pl = $r ? json_decode((string)$r['payload'], true) : [];
            $extra = $r ? ('result_id=' . ($pl['result_id'] ?? '?') . ' ref=' . ($pl['result_ref'] ?? '?')) : 'NONE';
            echo "#{$sid} OK ({$extra})\n";
        } catch (Throwable $e) {
            echo "#{$sid} !! {$e->getMessage()}\n";
        }
    }
} catch (Throwable $e) {
    echo '!! 无法枚举投稿: ', $e->getMessage(), "\n";
}

echo "\n=== 模拟重投 UPDATE（含 trashed_at=NULL，与 resubmit 分支一致） ===\n";
try {
    $stmt = $pdo->prepare("UPDATE submissions SET title='__diag__', payload=payload, status='pending', review_reason='', ai_result=NULL, reviewed_at=NULL, trashed_at=NULL WHERE id = ?");
    $stmt->execute([0]);
    echo "UPDATE SQL OK (0 行受影响属正常)\n";
} catch (Throwable $e) {
    echo "!! 重投 UPDATE 失败: {$e->getMessage()}\n";
}

echo "\n=== 最近投稿记录 ===\n";
try {
    $rows = $pdo->query('SELECT id,user_id,type,title,status,trashed_at FROM submissions ORDER BY id DESC LIMIT 10')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) {
        echo "#{$r['id']} {$r['type']} '{$r['title']}' status={$r['status']} trash=" . ($r['trashed_at'] ?? 'NULL') . "\n";
    }
} catch (Throwable $e) {
    echo '!! ', $e->getMessage(), "\n";
}

echo "\n=== artworks 是否存在对应投稿行 ===\n";
try {
    $rows = $pdo->query("SELECT id,title,status,author_id FROM artworks WHERE author_id IS NOT NULL ORDER BY id DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) {
        echo "#{$r['id']} '{$r['title']}' status={$r['status']} author={$r['author_id']}\n";
    }
} catch (Throwable $e) {
    echo '!! ', $e->getMessage(), "\n";
}

echo "\n=== AI 密钥 ===\n";
$keysFile = __DIR__ . '/../api/ai-keys.local.php';
if (!file_exists($keysFile)) {
    echo '!! api/ai-keys.local.php 不存在\n';
} else {
    $k = require $keysFile;
    echo 'default=', $k['default'] ?? '?', "\n";
    echo 'deepseek.apiKey=', isset($k['deepseek']['apiKey']) ? (strlen((string)$k['deepseek']['apiKey']) > 4 ? substr((string)$k['deepseek']['apiKey'], 0, 4) . '...(' . strlen((string)$k['deepseek']['apiKey']) . '字符)' : '(空)') : '(未配置)', "\n";
    echo 'deepseek.endpoint=', $k['deepseek']['endpoint'] ?? '(未配置)', "\n";
    echo 'model=', $k['deepseek']['model'] ?? 'deepseek-chat', "\n";
}

echo "\n=== Redis 缓存可用性 ===\n";
if (class_exists('RedisCache')) {
    $redis = RedisCache::instance();
    echo 'available=', $redis->isAvailable() ? 'yes' : 'no', "\n";
} else {
    echo 'RedisCache 类未加载（无 Redis）\n';
}

echo "\n=== 日志尾部 MODERATION/SUB 相关 ===\n";
$logs = [
    __DIR__ . '/../api/error_log',
    ini_get('error_log'),
    '/www/wwwroot/deploy-logs/webhook.log',
];
foreach (array_unique(array_filter($logs)) as $lf) {
    if (is_file($lf) && is_readable($lf)) {
        $lines = array_slice(file($lf, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES), -15);
        foreach ($lines as $ln) {
            if (preg_match('/MODERATION|SUB_|ai-keys|AI|SQLSTATE|Fatal|Uncaught/i', $ln)) {
                echo basename($lf), ': ', mb_substr($ln, 0, 300), "\n";
            }
        }
    }
}

echo "\n=== DONE ===\n";
