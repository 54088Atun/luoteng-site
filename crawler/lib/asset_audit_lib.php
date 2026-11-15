<?php
/**
 * crawler/lib/asset_audit_lib.php —— 素材许可与疑似重复纯函数
 *
 * 只处理调用方传入的数据，不连接数据库、不下载图片、不回写状态。
 * pHash 与标题作者结果均为疑似候选证据，不能直接作为自动去重依据。
 */

/**
 * 检查许可四要素，返回全部缺失原因码。
 * 四要素缺一即 blocked 是设计方案的硬规则，因此作者不随许可层级豁免。
 *
 * @return string[]
 */
function asset_audit_license_issues(array $asset): array {
    $reasons = [
        'license_code' => 'license_missing',
        'license_url'  => 'license_missing_license_url',
        'author'       => 'license_missing_author',
        'source_url'   => 'license_missing_source_url',
    ];

    $issues = [];
    foreach ($reasons as $field => $reason) {
        $value = $asset[$field] ?? null;
        if (!is_scalar($value) || trim((string)$value) === '') {
            $issues[] = $reason;
        }
    }
    return $issues;
}

/** 仅接受 64 bit pHash 的 16 位十六进制表示，统一转为小写。 */
function asset_audit_normalize_phash($value): ?string {
    if (!is_string($value)) return null;
    $value = strtolower(trim($value));
    return preg_match('/^[0-9a-f]{16}$/D', $value) === 1 ? $value : null;
}

/**
 * 计算两个已有 pHash 的汉明距离；任一值非法时返回 null，不参与候选比较。
 */
function asset_audit_phash_distance($left, $right): ?int {
    $left  = asset_audit_normalize_phash($left);
    $right = asset_audit_normalize_phash($right);
    if ($left === null || $right === null) return null;

    static $bitCounts = [0, 1, 1, 2, 1, 2, 2, 3, 1, 2, 2, 3, 2, 3, 3, 4];
    $distance = 0;
    for ($i = 0; $i < 16; $i++) {
        $distance += $bitCounts[hexdec($left[$i]) ^ hexdec($right[$i])];
    }
    return $distance;
}

/** 汉明距离不超过阈值时只标记为疑似同图候选。 */
function asset_audit_phash_candidate($left, $right, int $threshold = 6): bool {
    if ($threshold < 0 || $threshold > 64) return false;
    $distance = asset_audit_phash_distance($left, $right);
    return $distance !== null && $distance <= $threshold;
}

/**
 * 归一化标题或作者：忽略大小写、空白与标点，保留 Unicode 字母和数字。
 * 该结果用于缩小人工复核范围，不推断两条素材必然相同。
 */
function asset_audit_normalize_metadata($value): string {
    if (!is_scalar($value)) return '';
    $value = trim((string)$value);
    if ($value === '') return '';

    $value = function_exists('mb_strtolower')
        ? mb_strtolower($value, 'UTF-8')
        : strtolower($value);
    return preg_replace('/[^\p{L}\p{N}]+/u', '', $value) ?? '';
}

/** 标题和作者均非空才生成疑似候选分组键，分隔符不会出现在归一化内容中。 */
function asset_audit_title_author_key(array $asset): ?string {
    $title  = asset_audit_normalize_metadata($asset['title'] ?? null);
    $author = asset_audit_normalize_metadata($asset['author'] ?? null);
    if ($title === '' || $author === '') return null;
    return $title . '|' . $author;
}
