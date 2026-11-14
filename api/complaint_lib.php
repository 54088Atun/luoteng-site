<?php
/**
 * api/complaint_lib.php —— 投诉工单的编号、SLA 与校验（W11）
 *
 * 设计约束：
 * 1. 不连库、不读会话，纯函数，便于 scripts/complaint_selftest.php 离线断言；
 * 2. SLA 为「48 小时内首次响应」（设计方案 §5.2 硬规则 5），到期时间按 Asia/Shanghai 实时计算，
 *    不落库，避免改期或时区漂移；
 * 3. 状态机：pending → processing → resolved / rejected；任意未结案状态都可直接 resolved / rejected。
 */

const COMPLAINT_SLA_HOURS = 48;

/** 投诉类型（与表 ENUM 一致） */
function complaint_claim_types(): array
{
    return ['copyright', 'privacy', 'license', 'other'];
}

/** 类型中文名 */
function complaint_claim_label(string $type): string
{
    $map = [
        'copyright' => '版权/著作权',
        'privacy'   => '隐私/肖像',
        'license'   => '许可标注有误',
        'other'     => '其他',
    ];
    return $map[$type] ?? '其他';
}

/** 状态中文名 */
function complaint_status_label(string $status): string
{
    $map = [
        'pending'    => '待受理',
        'processing' => '处理中',
        'resolved'   => '已处置',
        'rejected'   => '已驳回',
    ];
    return $map[$status] ?? $status;
}

/** 回执编号：LT + yymmdd + 6 位大写字母数字（易混字符已剔除） */
function complaint_no(): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $tail     = '';
    for ($i = 0; $i < 6; $i++) {
        $tail .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return 'LT' . date('ymd') . $tail;
}

/** 首次响应截止时间（MySQL DATETIME） */
function complaint_sla_due(string $createdAt): string
{
    $tz = new DateTimeZone('Asia/Shanghai');
    $dt = new DateTime($createdAt, $tz);
    $dt->modify('+' . COMPLAINT_SLA_HOURS . ' hours');
    return $dt->format('Y-m-d H:i:s');
}

/**
 * SLA 状态。
 * @return array{due_at:string,overdue:bool,hours_left:float}
 */
function complaint_sla_state(array $row, ?string $now = null): array
{
    $tz    = new DateTimeZone('Asia/Shanghai');
    $nowDt = new DateTime($now ?? 'now', $tz);
    $due   = new DateTime(complaint_sla_due((string)$row['created_at']), $tz);

    $closed = in_array((string)$row['status'], ['resolved', 'rejected'], true);
    $responded = !empty($row['first_response_at']);

    $left = ($due->getTimestamp() - $nowDt->getTimestamp()) / 3600;
    return [
        'due_at'     => $due->format('Y-m-d H:i:s'),
        'overdue'    => (!$closed && !$responded && $left < 0),
        'hours_left' => round($left, 1),
    ];
}

/** 联系方式：邮箱或 5–20 位电话（允许 + - 空格） */
function complaint_contact_ok(string $contact): bool
{
    $contact = trim($contact);
    if ($contact === '') return false;
    if (filter_var($contact, FILTER_VALIDATE_EMAIL)) return true;
    return (bool)preg_match('/^\+?[0-9][0-9\-\s]{4,19}$/', $contact);
}

/** 证据链接：只接受 http(s) 绝对地址，允许留空 */
function complaint_evidence_ok(string $url): bool
{
    $url = trim($url);
    if ($url === '') return true;
    if (!filter_var($url, FILTER_VALIDATE_URL)) return false;
    return (bool)preg_match('#^https?://#i', $url);
}
