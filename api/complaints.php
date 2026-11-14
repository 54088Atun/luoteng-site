<?php
/**
 * api/complaints.php —— 侵权 / 隐私 / 许可投诉提交（公开，W11）
 *
 * GET  ?action=meta                 投诉类型与 SLA 说明（前台表单用）
 * POST { asset_id?, claim_type, contact, content, evidence_url? }
 *      → { ok, complaint_no, due_at, msg }
 *
 * 规则（设计方案 §5.2）：
 * - 投诉入口无需登录，但必须留下可达联系方式；48 小时内首次响应；
 * - 防刷：每 IP 每小时 5 次；正文做敏感词与长度校验；
 * - 提交只落工单，不自动下架；下架由后台人工确认后执行并留痕。
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/complaint_lib.php';

$pdo    = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    if (($_GET['action'] ?? '') !== 'meta') {
        json_out(['ok' => false, 'msg' => '未知操作'], 400);
    }
    $types = [];
    foreach (complaint_claim_types() as $code) {
        $types[] = ['code' => $code, 'label' => complaint_claim_label($code)];
    }
    json_out([
        'ok'        => true,
        'sla_hours' => COMPLAINT_SLA_HOURS,
        'types'     => $types,
    ]);
}

if ($method !== 'POST') {
    json_out(['ok' => false, 'msg' => '不支持的方法'], 405);
}

ratelimit('complaint', 5, 3600);

$body       = get_post();
$assetId    = (int)($body['asset_id'] ?? 0);
$claimType  = (string)($body['claim_type'] ?? 'copyright');
$contact    = trim((string)($body['contact'] ?? ''));
$content    = trim((string)($body['content'] ?? ''));
$evidence   = trim((string)($body['evidence_url'] ?? ''));

if (!in_array($claimType, complaint_claim_types(), true)) {
    json_out(['ok' => false, 'msg' => '投诉类型不正确'], 422);
}
if (!complaint_contact_ok($contact)) {
    json_out(['ok' => false, 'msg' => '请填写有效的邮箱或电话，便于我们回复'], 422);
}
if (mb_strlen($content, 'UTF-8') < 10) {
    json_out(['ok' => false, 'msg' => '请至少填写 10 个字的说明'], 422);
}
if (mb_strlen($content, 'UTF-8') > 2000) {
    json_out(['ok' => false, 'msg' => '说明最多 2000 字'], 422);
}
if (!complaint_evidence_ok($evidence)) {
    json_out(['ok' => false, 'msg' => '证据链接需为 http(s) 地址'], 422);
}
if (sensitive_words($content)) {
    json_out(['ok' => false, 'msg' => '内容包含不当词汇'], 422);
}

$assetTitle = '';
if ($assetId > 0) {
    $stmt = $pdo->prepare('SELECT id, title FROM assets WHERE id = ? LIMIT 1');
    $stmt->execute([$assetId]);
    $asset = $stmt->fetch();
    if (!$asset) {
        json_out(['ok' => false, 'msg' => '素材不存在，请刷新页面后重试'], 404);
    }
    $assetTitle = (string)$asset['title'];
} else {
    $assetId = 0;
}

$no = complaint_no();
try {
    $stmt = $pdo->prepare(
        'INSERT INTO complaints (complaint_no, asset_id, user_id, contact, claim_type, content, evidence_url)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $no,
        $assetId > 0 ? $assetId : null,
        isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null,
        $contact,
        $claimType,
        $content,
        $evidence !== '' ? $evidence : null,
    ]);
} catch (Throwable $e) {
    // 表未迁移（生产尚未执行 sql/2026_11_14_complaints.sql）时不吞掉投诉：明确告知备用渠道
    error_log('[COMPLAINT_INSERT] ' . $e->getMessage());
    json_out([
        'ok'  => false,
        'msg' => '投诉通道暂时不可用，请改用「联系我们」或页脚邮箱反馈，我们会同样在 48 小时内响应。',
    ], 503);
}

$due = complaint_sla_due(date('Y-m-d H:i:s'));

json_out([
    'ok'           => true,
    'complaint_no' => $no,
    'due_at'       => $due,
    'asset_title'  => $assetTitle,
    'msg'          => '投诉已受理（编号 ' . $no . '），我们会在 ' . COMPLAINT_SLA_HOURS . ' 小时内通过您留下的联系方式回复；如核实侵权将先行下架。',
]);
