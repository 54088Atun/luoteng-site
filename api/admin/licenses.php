<?php
/**
 * api/admin/licenses.php —— 后台「许可字典」
 *
 * GET                                  许可列表（含各许可下的素材数与可公开数）
 * POST { action: 'update', code, ... }  修改许可四要素 / 分层 / 署名模板 / 排序
 *
 * 权限：GET require_backend()（观察者只读）；写操作 require_super_admin() + verify_csrf()
 *      许可字典直接决定前台「可商用 / 需署名 / 可导出」判定，按设计文档只允许超管改。
 * 说明：投诉工单仍在 /admin/complaints，不在本接口内重复实现。
 */
require __DIR__ . '/../config.php';

$pdo    = db();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    require_backend();

    $stmt = $pdo->query(
        'SELECT l.code, l.name, l.commercial_ok, l.attribution_required, l.share_alike,
                l.redistribute_ok, l.tier, l.template, l.sort_order,
                (SELECT COUNT(*) FROM assets a WHERE a.license_code = l.code) AS asset_count,
                (SELECT COUNT(*) FROM assets a WHERE a.license_code = l.code
                   AND a.status IN (\'license_checked\', \'published\')) AS public_count
         FROM licenses l
         ORDER BY l.sort_order ASC, l.tier ASC, l.code ASC'
    );
    $items = $stmt->fetchAll();

    foreach ($items as &$row) {
        $row['commercial_ok']        = (bool)$row['commercial_ok'];
        $row['attribution_required'] = (bool)$row['attribution_required'];
        $row['share_alike']          = (bool)$row['share_alike'];
        $row['redistribute_ok']      = (bool)$row['redistribute_ok'];
        $row['tier']                 = (int)$row['tier'];
        $row['sort_order']           = (int)$row['sort_order'];
        $row['asset_count']          = (int)$row['asset_count'];
        $row['public_count']         = (int)$row['public_count'];
    }
    unset($row);

    json_out(['ok' => true, 'items' => $items, 'total' => count($items)]);
}

if ($method === 'POST') {
    require_super_admin();
    verify_csrf();

    $data = get_post();
    if (($data['action'] ?? '') !== 'update') {
        json_out(['ok' => false, 'msg' => '不支持的操作'], 400);
    }

    $code = trim((string)($data['code'] ?? ''));
    if ($code === '') json_out(['ok' => false, 'msg' => '许可代码不能为空'], 400);

    $stmt = $pdo->prepare('SELECT * FROM licenses WHERE code = ?');
    $stmt->execute([$code]);
    $old = $stmt->fetch();
    if (!$old) json_out(['ok' => false, 'msg' => '许可不存在'], 404);

    $name = trim((string)($data['name'] ?? ''));
    if ($name === '' || mb_strlen($name) > 64) {
        json_out(['ok' => false, 'msg' => '许可名称需为 1–64 字'], 422);
    }

    $tier       = (int)($data['tier'] ?? $old['tier']);
    $sortOrder  = (int)($data['sort_order'] ?? $old['sort_order']);
    $template   = trim((string)($data['template'] ?? ''));
    if ($tier < 0 || $tier > 4) json_out(['ok' => false, 'msg' => '许可分层需在 L0–L4'], 422);
    if (mb_strlen($template) > 255) json_out(['ok' => false, 'msg' => '署名模板过长'], 422);

    $commercial   = !empty($data['commercial_ok']) ? 1 : 0;
    $attribution  = !empty($data['attribution_required']) ? 1 : 0;
    $shareAlike   = !empty($data['share_alike']) ? 1 : 0;
    $redistribute = !empty($data['redistribute_ok']) ? 1 : 0;

    // 允许再分发必然可商用（tier 0/1）；除非显式把 tier 提到 2 以上，否则按四要素自动收敛
    if ($redistribute === 1 && $commercial === 0) {
        json_out(['ok' => false, 'msg' => '允许再分发的前提是可商用'], 422);
    }
    if ($commercial === 1 && $tier > 1) {
        json_out(['ok' => false, 'msg' => '可商用许可的分层只能是 L0 或 L1'], 422);
    }

    $pdo->prepare(
        'UPDATE licenses
         SET name = ?, commercial_ok = ?, attribution_required = ?, share_alike = ?,
             redistribute_ok = ?, tier = ?, template = ?, sort_order = ?
         WHERE code = ?'
    )->execute([
        $name, $commercial, $attribution, $shareAlike,
        $redistribute, $tier, $template === '' ? null : $template, $sortOrder, $code,
    ]);

    admin_log('update_license', json_encode([
        'code'     => $code,
        'operator' => (int)$_SESSION['user_id'],
        'before'   => [
            'tier' => (int)$old['tier'], 'commercial_ok' => (int)$old['commercial_ok'],
            'attribution_required' => (int)$old['attribution_required'],
        ],
        'after'    => [
            'tier' => $tier, 'commercial_ok' => $commercial,
            'attribution_required' => $attribution,
        ],
    ]));

    json_out(['ok' => true, 'msg' => '许可已保存']);
}

json_out(['ok' => false, 'msg' => '不支持的请求方法'], 405);
