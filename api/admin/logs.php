<?php
/**
 * 操作日志查询 / 导出 / 清理 API（A-05）
 *
 * GET（登录后台用户均可查；导出 export=1 返回 CSV 附件）
 *   admin_name 管理员名（模糊）
 *   action     操作类型（精确）
 *   keyword    关键词（对 detail / action 模糊）
 *   date_from  开始日期 YYYY-MM-DD（含当天 00:00:00）
 *   date_to    结束日期 YYYY-MM-DD（含当天 23:59:59）
 *   page / export=1
 *   另支持 list_actions=1 返回操作类型分布（供筛选下拉）。
 *
 * POST（require_admin + verify_csrf；破坏性操作，均限超级管理员）
 *   action=purge     + keep_days  清理指定天数之前的日志（1-3650）
 *   action=purge_all              清空全部日志（含今天）
 *
 * 保留策略：日志默认永久保留，只有手动触发清理时才会删除（无定时清理任务）。
 */
require __DIR__ . '/../config.php';

$method = $_SERVER['REQUEST_METHOD'];

// ===== POST：清理（破坏性，仅超级管理员）=====
if ($method === 'POST') {
    require_admin();
    verify_csrf();
    $data   = get_post();
    $action = $data['action'] ?? '';

    if ($action === 'purge') {
        require_super_admin();
        $keepDays = (int)($data['keep_days'] ?? 90);
        if ($keepDays < 1 || $keepDays > 3650) {
            json_out(['ok' => false, 'msg' => '保留天数需在 1-3650 之间'], 400);
        }

        $deleted = admin_logs_purge($keepDays);
        // 注意：这条审计记录写在删除之后，不会被本次清理误删
        admin_log('admin_logs_purge', json_encode([
            'keep_days' => $keepDays, 'deleted' => $deleted,
        ], JSON_UNESCAPED_UNICODE));

        json_out([
            'ok'      => true,
            'msg'     => "已清理 {$deleted} 条早于 {$keepDays} 天前的操作日志",
            'deleted' => $deleted,
        ]);
    }

    if ($action === 'purge_all') {
        require_super_admin();
        $deleted = admin_logs_purge_all();
        admin_log('admin_logs_purge_all', json_encode(['deleted' => $deleted], JSON_UNESCAPED_UNICODE));

        json_out([
            'ok'      => true,
            'msg'     => "已清空全部操作日志（共 {$deleted} 条）",
            'deleted' => $deleted,
        ]);
    }

    json_out(['ok' => false, 'msg' => '未知操作'], 400);
}

require_backend();

// 操作类型分布（下拉选项来源）
if ($_GET['list_actions'] ?? 0) {
    $stmt = db()->query(
        "SELECT action, COUNT(*) AS cnt FROM admin_logs
         GROUP BY action ORDER BY cnt DESC, action ASC LIMIT 100"
    );
    json_out(['ok' => true, 'actions' => $stmt->fetchAll()]);
}

if ($method !== 'GET') {
    json_out(['ok' => false, 'msg' => '请求方式不支持'], 405);
}

$adminName = trim($_GET['admin_name'] ?? '');
$action    = trim($_GET['action'] ?? '');
$keyword   = trim($_GET['keyword'] ?? '');
$dateFrom  = trim($_GET['date_from'] ?? '');
$dateTo    = trim($_GET['date_to'] ?? '');
$page      = max(1, (int)($_GET['page'] ?? 1));
$export    = (bool)($_GET['export'] ?? false);

// 校验时间格式，非法时忽略
if ($dateFrom !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) $dateFrom = '';
if ($dateTo   !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo))   $dateTo = '';

$conditions = [];
$params     = [];

if ($adminName !== '') {
    $conditions[] = 'admin_name LIKE ?';
    $params[] = "%{$adminName}%";
}
if ($action !== '') {
    $conditions[] = 'action = ?';
    $params[] = $action;
}
if ($keyword !== '') {
    $conditions[] = '(detail LIKE ? OR action LIKE ?)';
    array_push($params, "%{$keyword}%", "%{$keyword}%");
}
if ($dateFrom !== '') {
    $conditions[] = 'created_at >= ?';
    $params[] = $dateFrom . ' 00:00:00';
}
if ($dateTo !== '') {
    $conditions[] = 'created_at <= ?';
    $params[] = $dateTo . ' 23:59:59';
}

$where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
$baseSql = 'SELECT id, admin_id, admin_name, action, detail, ip, created_at FROM admin_logs' . $where;

// ===== CSV 导出（A-05）：仅管理员/超管可下载（观察者只读不导出）=====
if ($export) {
    require_admin();
    $stmt = db()->prepare($baseSql . ' ORDER BY created_at DESC, id DESC LIMIT 50000');
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="admin_logs_' . date('Ymd_His') . '.csv"');
    header('Cache-Control: no-store');

    $out = fopen('php://output', 'w');
    if ($out === false) {
        json_error('无法创建导出流', null, 500);
    }
    // UTF-8 BOM：保证 Excel 直接打开不乱码
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['ID', '管理员', '操作类型', '详情', 'IP', '时间']);
    foreach ($rows as $r) {
        // 时间列前导空格强制 Excel 按文本处理，避免识别为日期导致显示 ### / 序列号
        $createdAt = ' ' . $r['created_at'];

        // 详情：入库多为 JSON 字符串，还原为中文可读（\uXXXX → 中文）；非 JSON 保持原文
        $detail = $r['detail'];
        if (is_string($detail) && str_starts_with(trim($detail), '{')) {
            $decoded = json_decode($detail, true);
            if (is_array($decoded)) {
                $detail = json_encode($decoded, JSON_UNESCAPED_UNICODE);
            }
        }

        fputcsv($out, [
            $r['id'],
            $r['admin_name'],
            $r['action'],
            $detail,
            $r['ip'],
            $createdAt,
        ]);
    }
    fclose($out);
    exit;
}

// ===== 分页查询 =====
$result = db_paginate($baseSql . ' ORDER BY created_at DESC, id DESC', $params, $page, 30);

// 观察者仅查看：IP 属隐私数据，列表按 **** 脱敏
$rows = $result['rows'];
foreach ($rows as &$row) {
    $row['ip'] = mask_privacy($row['ip']);
}
unset($row);

json_out([
    'ok'       => true,
    'logs'     => $rows,
    'total'    => $result['total'],
    'page'     => $result['page'],
    'pages'    => $result['total_pages'],
    'per_page' => $result['per_page'],
]);
