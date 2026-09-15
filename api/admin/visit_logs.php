<?php
/**
 * 访问日志后台 API（访问日志管理）
 *
 * GET（登录后台用户均可查，require_backend）
 *   visitor_type  访客类型（user=登录用户 / guest=陌生人）
 *   keyword       关键词（对 page_name / page_url / ip 模糊）
 *   page_url      指定页面路径（精确）
 *   ip            指定 IP（精确）
 *   date_from     开始日期 YYYY-MM-DD（含当天 00:00:00）
 *   date_to       结束日期 YYYY-MM-DD（含当天 23:59:59）
 *   stats=1       额外返回 summary（不受分页影响，按当前筛选统计）
 *   list_pages=1  返回页面访问分布（供筛选下拉）
 *   page / per_page（默认 30，上限 100）
 *   export=1      导出 CSV（升级为 require_admin，观察者不可导出）
 *
 * POST（require_admin + verify_csrf）
 *   action=purge + keep_days  清理历史（仅 super_admin，范围 1-3650）
 *
 * 隐私：观察者视角下 IP / visitor_key 走 mask_privacy 脱敏（读取层权威脱敏）。
 * 平滑降级：visit_logs 表尚未迁移时返回空结果，绝不 500。
 */
require __DIR__ . '/../config.php';
require_once __DIR__ . '/../visit_log_lib.php';

require_backend();

$method = $_SERVER['REQUEST_METHOD'];
$ready  = visit_logs_ready();
$selfHost = (string)($_SERVER['HTTP_HOST'] ?? '');

if ($method === 'GET') {
    $visitorType = trim($_GET['visitor_type'] ?? '');
    $keyword     = trim($_GET['keyword'] ?? '');
    $pageUrl     = trim($_GET['page_url'] ?? '');
    $ip          = trim($_GET['ip'] ?? '');
    $dateFrom    = trim($_GET['date_from'] ?? '');
    $dateTo      = trim($_GET['date_to'] ?? '');
    $page        = max(1, (int)($_GET['page'] ?? 1));
    $perPage     = (int)($_GET['per_page'] ?? 30);
    $perPage     = max(1, min(100, $perPage));
    $export      = !empty($_GET['export']);
    $wantStats   = !empty($_GET['stats']);
    $wantPages   = !empty($_GET['list_pages']);

    if ($dateFrom !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) $dateFrom = '';
    if ($dateTo   !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo))   $dateTo = '';

    $conditions = [];
    $params     = [];

    if ($visitorType === 'user') {
        $conditions[] = 'visit_logs.user_id > 0';
    } elseif ($visitorType === 'guest') {
        $conditions[] = 'visit_logs.user_id = 0';
    }
    if ($pageUrl !== '') {
        $conditions[] = 'visit_logs.page_url = ?';
        $params[] = $pageUrl;
    }
    if ($ip !== '') {
        $conditions[] = 'visit_logs.ip = ?';
        $params[] = $ip;
    }
    if ($keyword !== '') {
        $conditions[] = '(visit_logs.page_name LIKE ? OR visit_logs.page_url LIKE ? OR visit_logs.ip LIKE ?)';
        array_push($params, "%{$keyword}%", "%{$keyword}%", "%{$keyword}%");
    }
    if ($dateFrom !== '') {
        $conditions[] = 'visit_logs.visited_at >= ?';
        $params[] = $dateFrom . ' 00:00:00';
    }
    if ($dateTo !== '') {
        $conditions[] = 'visit_logs.visited_at <= ?';
        $params[] = $dateTo . ' 23:59:59';
    }
    $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);

    // LEFT JOIN users：带出昵称/用户名；陌生人 user_id=0 匹配不到，保持为 NULL
    $listSql = 'SELECT visit_logs.id, visit_logs.user_id, visit_logs.visitor_key,
                       visit_logs.ip, visit_logs.user_agent, visit_logs.page_name,
                       visit_logs.page_url, visit_logs.referer, visit_logs.visited_at,
                       u.username, u.nickname
                FROM visit_logs
                LEFT JOIN users u ON u.id = visit_logs.user_id'
             . $where . ' ORDER BY visit_logs.visited_at DESC, visit_logs.id DESC';

    // ===== CSV 导出（仅管理员/超管；观察者只读不导出）=====
    if ($export) {
        require_admin();
        $rows = [];
        if ($ready) {
            $stmt = db()->prepare($listSql . ' LIMIT 50000');
            $stmt->execute($params);
            $rows = $stmt->fetchAll();
        }

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="visit_logs_' . date('Ymd_His') . '.csv"');
        header('Cache-Control: no-store');

        $out = fopen('php://output', 'w');
        if ($out === false) {
            json_error('无法创建导出流', null, 500);
        }
        fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM：保证 Excel 直接打开不乱码
        fputcsv($out, [
            'ID', '访客类型', '用户', '匿名访客标识', 'IP', '设备', '页面名称', '页面路径', '来源', '访问时间',
        ]);
        foreach ($rows as $r) {
            $uid = (int)$r['user_id'];
            $who = $uid > 0
                ? trim((string)($r['nickname'] ?? '') . ($r['username'] ? ' @' . $r['username'] : ''))
                : '';
            fputcsv($out, [
                $r['id'],
                visit_log_visitor_label($uid),
                $who,
                (string)($r['visitor_key'] ?? ''),
                $r['ip'],
                visit_log_ua_label((string)$r['user_agent']),
                $r['page_name'],
                $r['page_url'],
                visit_log_referer_label((string)$r['referer'], $selfHost),
                // 时间列前导空格强制 Excel 按文本处理，避免识别为日期导致显示 ###
                ' ' . (string)$r['visited_at'],
            ]);
        }
        fclose($out);
        exit;
    }

    // 表未迁移：平滑降级，返回空结果而非 500
    if (!$ready) {
        json_out([
            'ok'       => true,
            'logs'     => [],
            'total'    => 0,
            'page'     => $page,
            'pages'    => 1,
            'per_page' => $perPage,
            'migrated' => false,
        ]);
    }

    $result = db_paginate($listSql, $params, $page, $perPage);

    $rows = $result['rows'];
    foreach ($rows as &$row) {
        $row['id']          = (int)$row['id'];
        $row['user_id']     = (int)$row['user_id'];
        $row['is_guest']    = $row['user_id'] <= 0;
        $row['visitor_label'] = visit_log_visitor_label($row['user_id']);
        $row['device']      = visit_log_ua_label((string)$row['user_agent']);
        $row['referer_label'] = visit_log_referer_label((string)$row['referer'], $selfHost);
        // 观察者仅查看：IP 与匿名标识属隐私数据，走统一脱敏
        $row['ip'] = mask_privacy($row['ip']);
        if (is_observer()) {
            $row['visitor_key'] = mask_privacy($row['visitor_key']);
        }
    }
    unset($row);

    $resp = [
        'ok'       => true,
        'logs'     => $rows,
        'total'    => $result['total'],
        'page'     => $result['page'],
        'pages'    => $result['total_pages'],
        'per_page' => $result['per_page'],
        'self_host' => $selfHost,
    ];

    // summary：按当前筛选统计，不受分页影响
    if ($wantStats) {
        $s = db()->prepare(
            "SELECT
                COUNT(*)                                  AS total,
                SUM(CASE WHEN user_id > 0 THEN 1 ELSE 0 END) AS user_visits,
                SUM(CASE WHEN user_id = 0 THEN 1 ELSE 0 END) AS guest_visits,
                COUNT(DISTINCT ip)                        AS unique_ip,
                COUNT(DISTINCT CASE WHEN user_id > 0 THEN CONCAT('u', user_id)
                                    ELSE visitor_key END) AS unique_visitor,
                SUM(CASE WHEN DATE(visited_at) = CURDATE() THEN 1 ELSE 0 END) AS today
             FROM visit_logs{$where}"
        );
        $s->execute($params);
        $sum = $s->fetch() ?: [];
        $resp['summary'] = [
            'total'          => (int)($sum['total'] ?? 0),
            'user_visits'    => (int)($sum['user_visits'] ?? 0),
            'guest_visits'   => (int)($sum['guest_visits'] ?? 0),
            'unique_ip'      => (int)($sum['unique_ip'] ?? 0),
            'unique_visitor' => (int)($sum['unique_visitor'] ?? 0),
            'today'          => (int)($sum['today'] ?? 0),
        ];
    }

    // 页面访问分布（供筛选下拉）
    if ($wantPages) {
        $p = db()->prepare(
            "SELECT page_url, MAX(page_name) AS page_name, COUNT(*) AS cnt
             FROM visit_logs{$where}
             GROUP BY page_url ORDER BY cnt DESC, page_url ASC LIMIT 100"
        );
        $p->execute($params);
        $items = [];
        foreach ($p->fetchAll() as $r) {
            $items[] = [
                'page_url'  => (string)$r['page_url'],
                'page_name' => (string)($r['page_name'] ?: $r['page_url']),
                'cnt'       => (int)$r['cnt'],
            ];
        }
        $resp['pages_dist'] = $items;
    }

    json_out($resp);
}

if ($method === 'POST') {
    require_admin();
    verify_csrf();
    $data   = get_post();
    $action = $data['action'] ?? '';

    // 清理历史：仅超级管理员
    if ($action === 'purge') {
        require_super_admin();
        $keepDays = (int)($data['keep_days'] ?? 90);
        if ($keepDays < 1 || $keepDays > 3650) {
            json_out(['ok' => false, 'msg' => '保留天数需在 1-3650 之间'], 400);
        }
        if (!$ready) {
            json_out(['ok' => false, 'msg' => '访问日志表尚未迁移，无法清理'], 503);
        }

        $deleted = visit_log_purge($keepDays);
        admin_log('visit_log_purge', json_encode([
            'keep_days' => $keepDays, 'deleted' => $deleted,
        ], JSON_UNESCAPED_UNICODE));

        json_out([
            'ok'      => true,
            'msg'     => "已清理 {$deleted} 条早于 {$keepDays} 天前的访问记录",
            'deleted' => $deleted,
        ]);
    }

    // 清空全部：仅超级管理员（按天数清理删不掉当天记录，此操作可彻底清空）
    if ($action === 'purge_all') {
        require_super_admin();
        if (!$ready) {
            json_out(['ok' => false, 'msg' => '访问日志表尚未迁移，无法清空'], 503);
        }

        $deleted = visit_log_purge_all();
        admin_log('visit_log_purge_all', json_encode(['deleted' => $deleted], JSON_UNESCAPED_UNICODE));

        json_out([
            'ok'      => true,
            'msg'     => "已清空全部访问记录（共 {$deleted} 条）",
            'deleted' => $deleted,
        ]);
    }

    json_out(['ok' => false, 'msg' => '未知操作'], 400);
}

json_out(['ok' => false, 'msg' => '不支持的请求方法'], 405);
