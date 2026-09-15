<?php
/**
 * 邮件去向追踪后台 API（邮件管理）
 *
 * GET（登录后台用户均可查，require_backend）
 *   purpose       邮件种类（verify/reset/test/notify/other）
 *   status        发送状态（pending/sent/failed）
 *   clicked       是否点击（1=有点击 / 0=无点击）
 *   keyword       关键词（对 email / subject 模糊）
 *   date_from     开始日期 YYYY-MM-DD（含当天 00:00:00）
 *   date_to       结束日期 YYYY-MM-DD（含当天 23:59:59）
 *   stats=1       额外返回 summary（不受分页影响，按当前筛选统计）
 *   list_purposes=1 返回邮件种类分布（供筛选下拉）
 *   page / per_page（默认 30，上限 100）
 *   export=1      导出 CSV（升级为 require_admin，观察者不可导出）
 *
 * POST（require_admin + verify_csrf）
 *   action=resend + id        按记录重新签发令牌并重发（verify/reset）
 *   action=purge  + keep_days 清理历史（仅 super_admin，范围 1-3650）
 *
 * 平滑降级：mail_logs 表尚未迁移时返回空结果，绝不 500。
 */
require __DIR__ . '/../config.php';
require_once __DIR__ . '/../mail_log_lib.php';

require_backend();

$method = $_SERVER['REQUEST_METHOD'];
$ready  = mail_logs_ready();

if ($method === 'GET') {
    $purpose      = trim($_GET['purpose'] ?? '');
    $status       = trim($_GET['status'] ?? '');
    $clicked      = trim((string)($_GET['clicked'] ?? ''));
    $keyword      = trim($_GET['keyword'] ?? '');
    $dateFrom     = trim($_GET['date_from'] ?? '');
    $dateTo       = trim($_GET['date_to'] ?? '');
    $page         = max(1, (int)($_GET['page'] ?? 1));
    $perPage      = (int)($_GET['per_page'] ?? 30);
    $perPage      = max(1, min(100, $perPage));
    $export       = !empty($_GET['export']);
    $wantStats    = !empty($_GET['stats']);
    $wantPurposes = !empty($_GET['list_purposes']);

    // 校验日期格式，非法时忽略
    if ($dateFrom !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) $dateFrom = '';
    if ($dateTo   !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo))   $dateTo = '';

    $conditions = [];
    $params     = [];
    if ($purpose !== '') {
        $conditions[] = 'mail_logs.purpose = ?';
        $params[] = $purpose;
    }
    if ($status !== '') {
        $conditions[] = 'mail_logs.status = ?';
        $params[] = $status;
    }
    if ($clicked === '1') {
        $conditions[] = 'mail_logs.click_count > 0';
    } elseif ($clicked === '0') {
        $conditions[] = 'mail_logs.click_count = 0';
    }
    if ($keyword !== '') {
        $conditions[] = '(mail_logs.email LIKE ? OR mail_logs.subject LIKE ?)';
        array_push($params, "%{$keyword}%", "%{$keyword}%");
    }
    if ($dateFrom !== '') {
        $conditions[] = 'mail_logs.created_at >= ?';
        $params[] = $dateFrom . ' 00:00:00';
    }
    if ($dateTo !== '') {
        $conditions[] = 'mail_logs.created_at <= ?';
        $params[] = $dateTo . ' 23:59:59';
    }
    $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);

    // 列表 SQL：LEFT JOIN users 带出用户名 / 昵称
    $listSql = 'SELECT mail_logs.id, mail_logs.user_id, u.username, u.nickname,
                       mail_logs.email, mail_logs.purpose, mail_logs.subject,
                       mail_logs.status, mail_logs.error, mail_logs.smtp_response,
                       mail_logs.selector, mail_logs.sent_at, mail_logs.clicked_at,
                       mail_logs.click_count, mail_logs.last_click_result,
                       mail_logs.ip, mail_logs.created_at
                FROM mail_logs
                LEFT JOIN users u ON u.id = mail_logs.user_id'
             . $where . ' ORDER BY mail_logs.created_at DESC, mail_logs.id DESC';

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
        header('Content-Disposition: attachment; filename="mail_logs_' . date('Ymd_His') . '.csv"');
        header('Cache-Control: no-store');

        $out = fopen('php://output', 'w');
        if ($out === false) {
            json_error('无法创建导出流', null, 500);
        }
        // UTF-8 BOM：保证 Excel 直接打开不乱码
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [
            'ID', '收件邮箱', '用户', '邮件种类', '发送状态', '失败原因', 'SMTP应答',
            '是否点击', '点击次数', '最近点击结果', '发送时间', '点击时间', '触发IP', '创建时间',
        ]);
        foreach ($rows as $r) {
            // 时间列前导空格强制 Excel 按文本处理，避免识别为日期导致显示 ### / 序列号
            fputcsv($out, [
                $r['id'],
                $r['email'],
                $r['username'] ?? '',
                mail_log_purpose_label((string)$r['purpose']),
                mail_log_status_label((string)$r['status']),
                $r['error'],
                $r['smtp_response'],
                ((int)$r['click_count'] > 0 ? '是' : '否'),
                (int)$r['click_count'],
                $r['last_click_result'],
                ' ' . (string)($r['sent_at'] ?? ''),
                ' ' . (string)($r['clicked_at'] ?? ''),
                $r['ip'],
                ' ' . (string)$r['created_at'],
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

    // ===== 分页查询 =====
    $result = db_paginate($listSql, $params, $page, $perPage);

    $rows = $result['rows'];
    foreach ($rows as &$row) {
        $row['id']              = (int)$row['id'];
        $row['user_id']         = (int)$row['user_id'];
        $row['click_count']     = (int)$row['click_count'];
        $row['purpose_label']   = mail_log_purpose_label((string)$row['purpose']);
        $row['status_label']    = mail_log_status_label((string)$row['status']);
        // 观察者仅查看：触发 IP 属隐私数据，按 **** 脱敏
        if (is_observer()) {
            $row['ip'] = mask_privacy($row['ip']);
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
    ];

    // summary：按当前筛选条件统计，不受分页影响
    if ($wantStats) {
        $s = db()->prepare(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) AS sent,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending,
                SUM(CASE WHEN click_count > 0 THEN 1 ELSE 0 END) AS clicked
             FROM mail_logs{$where}"
        );
        $s->execute($params);
        $sum = $s->fetch() ?: [];
        $sent    = (int)($sum['sent'] ?? 0);
        $clickedCnt = (int)($sum['clicked'] ?? 0);
        // 点击率 = 被点击的邮件 / 已发出的邮件，上限 100%。
        // 正常数据下 clicked ⊆ sent，但「发送中途进程被杀」会留下 pending 行，
        // 若该行被点击就会出现 clicked > sent。不夹取会直接显示成 200% 这种明显错误值。
        $rate = $sent > 0 ? round($clickedCnt / $sent * 100, 1) : 0;
        $resp['summary'] = [
            'total'      => (int)($sum['total'] ?? 0),
            'sent'       => $sent,
            'failed'     => (int)($sum['failed'] ?? 0),
            'pending'    => (int)($sum['pending'] ?? 0),
            'clicked'    => $clickedCnt,
            'click_rate' => min(100, max(0, $rate)),
        ];
    }

    // 邮件种类分布（供筛选下拉）
    if ($wantPurposes) {
        $p = db()->prepare(
            "SELECT purpose, COUNT(*) AS cnt FROM mail_logs{$where}
             GROUP BY purpose ORDER BY cnt DESC, purpose ASC LIMIT 100"
        );
        $p->execute($params);
        $items = [];
        foreach ($p->fetchAll() as $r) {
            $items[] = [
                'purpose' => (string)$r['purpose'],
                'label'   => mail_log_purpose_label((string)$r['purpose']),
                'cnt'     => (int)$r['cnt'],
            ];
        }
        $resp['purposes'] = $items;
    }

    json_out($resp);
}

if ($method === 'POST') {
    require_admin();
    verify_csrf();
    $data   = get_post();
    $action = $data['action'] ?? '';

    // 重发：按记录的 purpose/user_id/email 重新签发令牌并发送
    if ($action === 'resend') {
        $id = (int)($data['id'] ?? 0);
        if ($id <= 0) {
            json_out(['ok' => false, 'msg' => 'ID 无效'], 400);
        }
        if (!$ready) {
            json_out(['ok' => false, 'msg' => '邮件记录表尚未迁移，无法重发'], 503);
        }

        $stmt = db()->prepare('SELECT id, user_id, email, purpose FROM mail_logs WHERE id = ?');
        $stmt->execute([$id]);
        $log = $stmt->fetch();
        if (!$log) {
            json_out(['ok' => false, 'msg' => '邮件记录不存在'], 404);
        }

        $purpose = (string)$log['purpose'];
        if (!in_array($purpose, ['verify', 'reset'], true)) {
            json_out(['ok' => false, 'msg' => '该类型邮件不支持重发'], 400);
        }

        $uid = (int)$log['user_id'];
        if ($uid <= 0) {
            json_out(['ok' => false, 'msg' => '该记录未关联用户，无法重发'], 400);
        }

        // 目标用户必须存在
        $u = db()->prepare('SELECT id, email FROM users WHERE id = ?');
        $u->execute([$uid]);
        $user = $u->fetch();
        if (!$user) {
            json_out(['ok' => false, 'msg' => '目标用户不存在，无法重发'], 400);
        }

        // 收件邮箱：优先取记录中的邮箱，缺失时回退为账号当前邮箱
        $email = trim((string)$log['email']);
        if ($email === '') {
            $email = trim((string)($user['email'] ?? ''));
        }
        if ($email === '') {
            json_out(['ok' => false, 'msg' => '目标邮箱为空，无法重发'], 400);
        }

        // 重发会由 email_flow_lib 的埋点自动写入一条新的 mail_logs 记录
        require_once __DIR__ . '/../email_flow_lib.php';
        $res = ($purpose === 'reset')
            ? email_send_reset($uid, $email)
            : email_send_verification($uid, $email);

        admin_log('mail_log_resend', json_encode([
            'log_id' => $id, 'user_id' => $uid, 'purpose' => $purpose, 'ok' => $res['ok'],
        ], JSON_UNESCAPED_UNICODE));

        json_out(['ok' => (bool)$res['ok'], 'msg' => (string)$res['msg']], $res['ok'] ? 200 : 500);
    }

    // 清理历史：仅超级管理员
    if ($action === 'purge') {
        require_super_admin();
        $keepDays = (int)($data['keep_days'] ?? 90);
        if ($keepDays < 1 || $keepDays > 3650) {
            json_out(['ok' => false, 'msg' => '保留天数需在 1-3650 之间'], 400);
        }
        if (!$ready) {
            json_out(['ok' => false, 'msg' => '邮件记录表尚未迁移，无法清理'], 503);
        }

        $deleted = mail_log_purge($keepDays);
        admin_log('mail_log_purge', json_encode([
            'keep_days' => $keepDays, 'deleted' => $deleted,
        ], JSON_UNESCAPED_UNICODE));

        json_out([
            'ok'      => true,
            'msg'     => "已清理 {$deleted} 条早于 {$keepDays} 天前的邮件记录",
            'deleted' => $deleted,
        ]);
    }

    // 清空全部：仅超级管理员（按天数清理保留当日记录，此操作可彻底清空）
    if ($action === 'purge_all') {
        require_super_admin();
        if (!$ready) {
            json_out(['ok' => false, 'msg' => '邮件记录表尚未迁移，无法清空'], 503);
        }

        $deleted = mail_log_purge_all();
        admin_log('mail_log_purge_all', json_encode(['deleted' => $deleted], JSON_UNESCAPED_UNICODE));

        json_out([
            'ok'      => true,
            'msg'     => "已清空全部邮件记录（共 {$deleted} 条）",
            'deleted' => $deleted,
        ]);
    }

    json_out(['ok' => false, 'msg' => '未知操作'], 400);
}

json_out(['ok' => false, 'msg' => '不支持的请求方法'], 405);
