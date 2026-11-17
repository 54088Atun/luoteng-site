<?php
/**
 * scripts/agent_conversations_selftest.php —— 小筒会话历史（批 1）
 *
 * 覆盖：
 *   1. 迁移：agent_conversations / agent_messages 两张表存在
 *   2. 归属隔离：只能列出/读取/删除自己的会话
 *   3. 追加一轮：消息顺序、标题取首条用户消息、message_count 正确
 *   4. 改名与删除（先删消息再删会话）
 *   5. 90 天清理：dry-run 只统计，apply 只删旧会话
 *   6. 接口与运行时的接线（登录校验、CSRF、conversation_id 落库）
 *
 * 用法：php scripts/agent_conversations_selftest.php
 */
require_once __DIR__ . '/../api/config.php';

$pass = 0;
$fail = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "[PASS] {$name}\n";
        return;
    }
    $fail++;
    echo "[FAIL] {$name}" . ($detail !== '' ? " -> {$detail}" : '') . "\n";
}

$libPath = __DIR__ . '/../api/agent/conversation_lib.php';
$apiPath = __DIR__ . '/../api/agent/conversations.php';
$hasLib = is_file($libPath);
if ($hasLib) {
    require_once $libPath;
}

$pdo = db();
$tables = array_merge(
    $pdo->query("SHOW TABLES LIKE 'agent_c%'")->fetchAll(PDO::FETCH_COLUMN),
    $pdo->query("SHOW TABLES LIKE 'agent_m%'")->fetchAll(PDO::FETCH_COLUMN)
);
check('迁移已建立会话与消息表', is_file(__DIR__ . '/../sql/2026_11_18_agent_conversations.sql')
    && in_array('agent_conversations', $tables, true) && in_array('agent_messages', $tables, true),
    implode(',', $tables));
check('会话库函数齐全', $hasLib
    && function_exists('agent_conversation_create') && function_exists('agent_conversation_list')
    && function_exists('agent_conversation_get') && function_exists('agent_conversation_append_turn')
    && function_exists('agent_conversation_rename') && function_exists('agent_conversation_delete')
    && function_exists('agent_conversations_purge'));
check('会话接口存在且要求登录与 CSRF', is_file($apiPath)
    && str_contains((string)file_get_contents($apiPath), 'json_error')
    && str_contains((string)file_get_contents($apiPath), 'verify_csrf'));

$aRun = (string)file_get_contents(__DIR__ . '/../api/agent/agent_run.php');
check('运行时接收 conversation_id 并落库', str_contains($aRun, 'conversation_id')
    && str_contains($aRun, 'agent_conversation_append_turn'));
$purge = (string)file_get_contents(__DIR__ . '/purge_agent_runs.php');
check('清理脚本包含 90 天会话清理', str_contains($purge, 'agent_conversations_purge'));

if (!$hasLib || !in_array('agent_conversations', $tables, true)) {
    echo "\n通过 {$pass} 项，失败 {$fail} 项\n";
    exit($fail === 0 ? 0 : 1);
}

$userA = 990001;
$userB = 990002;
$created = [];
try {
    $pdo->exec("DELETE FROM agent_conversations WHERE user_id IN ({$userA}, {$userB})");

    $cid = agent_conversation_create($pdo, $userA, '');
    $created[] = $cid;
    check('创建会话返回 id', $cid > 0, (string)$cid);

    agent_conversation_append_turn(
        $pdo,
        $cid,
        '帮我找 8 张可商用的国风 16:9 图片',
        '给你找到 3 条可商用素材。【1】',
        1234,
        [['kind' => 'artwork', 'id' => 3334, 'title' => '国风山水']]
    );
    $one = agent_conversation_get($pdo, $userA, $cid);
    check('追加一轮后消息为 user→assistant', is_array($one)
        && array_column($one['messages'], 'role') === ['user', 'assistant'], json_encode($one['messages'] ?? []));
    check('标题取首条用户消息并截断', is_array($one)
        && mb_strlen((string)$one['conversation']['title'], 'UTF-8') > 0
        && mb_strlen((string)$one['conversation']['title'], 'UTF-8') <= 30, (string)($one['conversation']['title'] ?? ''));
    check('message_count 与消息数一致', (int)($one['conversation']['message_count'] ?? 0) === 2,
        (string)($one['conversation']['message_count'] ?? ''));
    check('助手消息保存来源与 run_id', ($one['messages'][1]['sources'][0]['title'] ?? '') === '国风山水'
        && (int)($one['messages'][1]['run_id'] ?? 0) === 1234, json_encode($one['messages'][1] ?? []));

    agent_conversation_append_turn($pdo, $cid, '换成 4:3', '已换成 4:3。', 1235, []);
    $two = agent_conversation_get($pdo, $userA, $cid);
    check('第二轮追加后计数与标题不变', (int)($two['conversation']['message_count'] ?? 0) === 4
        && ($two['conversation']['title'] ?? '') === ($one['conversation']['title'] ?? ''), json_encode($two['conversation'] ?? []));

    $listA = agent_conversation_list($pdo, $userA);
    check('会话列表按最近更新返回', count($listA) === 1 && (int)$listA[0]['id'] === $cid, json_encode($listA));

    check('他人无法读取该会话', agent_conversation_get($pdo, $userB, $cid) === null);
    check('他人无法改名或删除', agent_conversation_rename($pdo, $userB, $cid, '越权') === false
        && agent_conversation_delete($pdo, $userB, $cid) === false);
    check('本人可以改名', agent_conversation_rename($pdo, $userA, $cid, '国风素材') === true
        && (agent_conversation_get($pdo, $userA, $cid)['conversation']['title'] ?? '') === '国风素材');

    // 90 天清理：造一条 91 天前的旧会话 + 一条新会话
    $oldCid = agent_conversation_create($pdo, $userA, '旧会话');
    $newCid = agent_conversation_create($pdo, $userA, '新会话');
    $created[] = $oldCid;
    $created[] = $newCid;
    agent_conversation_append_turn($pdo, $oldCid, '旧问题', '旧回答', 1, []);
    agent_conversation_append_turn($pdo, $newCid, '新问题', '新回答', 2, []);
    $pdo->exec("UPDATE agent_conversations SET updated_at = DATE_SUB(NOW(), INTERVAL 91 DAY) WHERE id = {$oldCid}");

    $dry = agent_conversations_purge($pdo, false);
    $oldMsgsBefore = (int)$pdo->query("SELECT COUNT(*) FROM agent_messages WHERE conversation_id = {$oldCid}")->fetchColumn();
    check('会话清理 dry-run 只统计', $dry['conversations'] >= 1 && $dry['messages'] >= 2
        && $oldMsgsBefore === 2
        && (int)$pdo->query("SELECT COUNT(*) FROM agent_conversations WHERE id = {$oldCid}")->fetchColumn() === 1,
        json_encode($dry));

    agent_conversations_purge($pdo, true);
    check('会话清理 apply 删旧留新', (int)$pdo->query("SELECT COUNT(*) FROM agent_conversations WHERE id = {$oldCid}")->fetchColumn() === 0
        && (int)$pdo->query("SELECT COUNT(*) FROM agent_messages WHERE conversation_id = {$oldCid}")->fetchColumn() === 0
        && (int)$pdo->query("SELECT COUNT(*) FROM agent_conversations WHERE id = {$newCid}")->fetchColumn() === 1);

    check('本人删除会话后消息一并删除', agent_conversation_delete($pdo, $userA, $cid) === true
        && (int)$pdo->query("SELECT COUNT(*) FROM agent_messages WHERE conversation_id = {$cid}")->fetchColumn() === 0);
} catch (Throwable $e) {
    check('会话历史行为', false, $e->getMessage());
} finally {
    $pdo->exec("DELETE FROM agent_conversations WHERE user_id IN ({$userA}, {$userB})");
    foreach ($created as $id) {
        $pdo->exec('DELETE FROM agent_messages WHERE conversation_id = ' . (int)$id);
    }
}

echo "\n通过 {$pass} 项，失败 {$fail} 项\n";
exit($fail === 0 ? 0 : 1);
