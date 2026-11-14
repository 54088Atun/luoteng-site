<?php
/**
 * W11 · 投诉 SLA 与校验离线自测
 *
 * 用法：php scripts/complaint_selftest.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("仅允许 CLI 执行\n");
}

require_once __DIR__ . '/../api/complaint_lib.php';

$fail = 0;
$pass = 0;

function check(string $label, bool $ok, string $detail = ''): void
{
    global $fail, $pass;
    if ($ok) {
        $pass++;
        echo "[PASS] {$label}\n";
        return;
    }
    $fail++;
    echo "[FAIL] {$label}" . ($detail !== '' ? " -> {$detail}" : '') . "\n";
}

/* 1. 编号与标签 */
$no = complaint_no();
check('编号格式 LT+6 位数字+6 位字母数字', (bool)preg_match('/^LT\d{6}[A-Z0-9]{6}$/', $no), $no);
check('编号不含易混字符 0O1I', !preg_match('/[0O1I]/', substr($no, 8)), $no);
check('编号长度 ≤24', strlen($no) <= 24);
check('两次编号不同', complaint_no() !== $no);
check('类型标签：copyright', complaint_claim_label('copyright') === '版权/著作权');
check('类型标签：未知值回落其他', complaint_claim_label('xxx') === '其他');
check('状态标签：pending', complaint_status_label('pending') === '待受理');

/* 2. SLA */
check('SLA 为 48 小时', COMPLAINT_SLA_HOURS === 48);
check('截止时间 = 创建 +48h', complaint_sla_due('2026-11-14 10:00:00') === '2026-11-16 10:00:00', complaint_sla_due('2026-11-14 10:00:00'));
check('跨月顺延', complaint_sla_due('2026-11-30 23:00:00') === '2026-12-02 23:00:00');

$row = ['status' => 'pending', 'first_response_at' => null, 'created_at' => '2026-11-14 10:00:00'];
$s1 = complaint_sla_state($row, '2026-11-15 10:00:00');
check('未到期不算超时', $s1['overdue'] === false && $s1['hours_left'] === 24.0, json_encode($s1));
$s2 = complaint_sla_state($row, '2026-11-16 11:00:00');
check('超过 48h 判超时', $s2['overdue'] === true && $s2['hours_left'] < 0, json_encode($s2));
$s3 = complaint_sla_state(['status' => 'pending', 'first_response_at' => '2026-11-14 12:00:00', 'created_at' => '2026-11-14 10:00:00'], '2026-11-17 10:00:00');
check('已响应不再算超时', $s3['overdue'] === false);
$s4 = complaint_sla_state(['status' => 'resolved', 'first_response_at' => null, 'created_at' => '2026-11-01 10:00:00'], '2026-11-20 10:00:00');
check('已结案不判超时', $s4['overdue'] === false);
$s5 = complaint_sla_state(['status' => 'rejected', 'first_response_at' => null, 'created_at' => '2026-11-01 10:00:00'], '2026-11-20 10:00:00');
check('已驳回不判超时', $s5['overdue'] === false);

/* 3. 联系方式 */
check('邮箱通过', complaint_contact_ok('a@b.com'));
check('带加号邮箱通过', complaint_contact_ok('a+tag@b.co'));
check('手机号通过', complaint_contact_ok('13800138000'));
check('带横线电话通过', complaint_contact_ok('+86 138-0013-8000'));
check('空值拒绝', !complaint_contact_ok('   '));
check('乱填拒绝', !complaint_contact_ok('不是联系方式'));
check('纯字母拒绝', !complaint_contact_ok('abcdef'));

/* 4. 证据链接 */
check('空链接允许', complaint_evidence_ok(''));
check('http 允许', complaint_evidence_ok('http://example.com/a.png'));
check('https 允许', complaint_evidence_ok('https://example.com/a.png'));
check('javascript: 拒绝', !complaint_evidence_ok('javascript:alert(1)'));
check('ftp 拒绝', !complaint_evidence_ok('ftp://example.com/a.png'));
check('相对路径拒绝', !complaint_evidence_ok('/uploads/a.png'));

echo "\n结果：{$pass} 通过 / {$fail} 失败\n";
exit($fail === 0 ? 0 : 1);
