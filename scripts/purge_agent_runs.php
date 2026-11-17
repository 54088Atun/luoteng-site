<?php
/**
 * 清理 90 天前的小筒 / 筒长运行轨迹。
 *
 * 用法：
 *   php scripts/purge_agent_runs.php            # dry-run，只统计待删行数
 *   php scripts/purge_agent_runs.php --dry-run  # 同上
 *   php scripts/purge_agent_runs.php --apply    # 先删步骤，再删运行记录
 *
 * 建议 cron 每日执行一次：
 *   0 4 * * * /usr/bin/php /www/wwwroot/<站点目录>/scripts/purge_agent_runs.php --apply >/dev/null 2>&1
 */
require_once __DIR__ . '/../api/config.php';
require_once __DIR__ . '/../api/agent/conversation_lib.php';

/**
 * 返回待删（或已删）的运行与步骤数量。
 * 调用方已有事务时不提交、不回滚，由调用方统一管理。
 */
function agent_runs_purge(PDO $pdo, bool $apply = false): array
{
    $cutoff = 'created_at < DATE_SUB(NOW(), INTERVAL 90 DAY)';
    $runs = (int)$pdo->query("SELECT COUNT(*) FROM agent_runs WHERE {$cutoff}")->fetchColumn();
    $steps = (int)$pdo->query(
        "SELECT COUNT(*) FROM agent_steps s
         JOIN agent_runs r ON r.id = s.run_id
         WHERE r.{$cutoff}"
    )->fetchColumn();

    if ($apply) {
        $ownTransaction = !$pdo->inTransaction();
        if ($ownTransaction) $pdo->beginTransaction();
        try {
            // agent_steps 没有外键级联，必须先删子表，避免遗留无归属步骤。
            $pdo->exec(
                "DELETE s FROM agent_steps s
                 JOIN agent_runs r ON r.id = s.run_id
                 WHERE r.{$cutoff}"
            );
            $pdo->exec("DELETE FROM agent_runs WHERE {$cutoff}");
            if ($ownTransaction) $pdo->commit();
        } catch (Throwable $e) {
            if ($ownTransaction && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    return ['runs' => $runs, 'steps' => $steps, 'applied' => $apply];
}

$direct = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__;
if ($direct && PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("本脚本仅允许 CLI 执行\n");
}

if ($direct) {
    $args = array_slice($argv, 1);
    $unknown = array_diff($args, ['--dry-run', '--apply']);
    if ($unknown || (in_array('--dry-run', $args, true) && in_array('--apply', $args, true))) {
        fwrite(STDERR, "用法：php scripts/purge_agent_runs.php [--dry-run|--apply]\n");
        exit(1);
    }

    $apply = in_array('--apply', $args, true);
    $pdo = db();
    $result = agent_runs_purge($pdo, $apply);
    $conv = agent_conversations_purge($pdo, $apply);
    echo $apply ? "模式：apply（删除 90 天前记录）\n" : "模式：dry-run（不写库，加 --apply 才删除）\n";
    echo ($apply ? '已删除：' : '待删除：') . "{$result['runs']} 条运行记录，{$result['steps']} 条步骤记录（保留 90 天）\n";
    echo ($apply ? '已删除：' : '待删除：') . "{$conv['conversations']} 个会话，{$conv['messages']} 条会话消息（保留 90 天）\n";
}
