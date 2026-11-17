<?php
/**
 * api/agent/conversations.php —— 小筒会话历史（仅登录用户）
 *
 * GET  ?action=list                     会话列表（按最近更新倒序）
 * GET  ?action=get&id=123               单个会话 + 消息
 * POST ?action=delete {id}              删除会话（含消息）
 * POST ?action=rename {id, title}       会话改名
 *
 * 权限：必须登录；写操作校验 CSRF；所有查询都带 user_id，越权视为不存在。
 * 匿名用户不产生任何会话记录（对话正文不落库）。
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/conversation_lib.php';

if (empty($_SESSION['user_id'])) {
    json_error('请先登录', null, 401);
}
$uid = (int)$_SESSION['user_id'];
$pdo = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $action = (string)($_GET['action'] ?? 'list');

    if ($action === 'list') {
        json_success(['items' => agent_conversation_list($pdo, $uid)]);
    }

    if ($action === 'get') {
        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) {
            json_error('缺少会话 id');
        }
        $data = agent_conversation_get($pdo, $uid, $id);
        if ($data === null) {
            json_error('会话不存在', null, 404);
        }
        json_success($data);
    }

    json_error('未知操作', null, 400);
}

if ($method !== 'POST') {
    json_error('请求方式不支持', null, 405);
}

verify_csrf();
$body = get_post();
$action = (string)($body['action'] ?? '');
$id = (int)($body['id'] ?? 0);
if ($id <= 0) {
    json_error('缺少会话 id');
}

if ($action === 'delete') {
    if (!agent_conversation_delete($pdo, $uid, $id)) {
        json_error('会话不存在', null, 404);
    }
    json_success(['deleted' => true], '已删除');
}

if ($action === 'rename') {
    $title = trim((string)($body['title'] ?? ''));
    if ($title === '') {
        json_error('标题不能为空');
    }
    if (!agent_conversation_rename($pdo, $uid, $id, $title)) {
        json_error('会话不存在', null, 404);
    }
    json_success([], '已重命名');
}

json_error('未知操作', null, 400);
