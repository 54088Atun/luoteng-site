<?php
/**
 * crawler/lib/normalize.php —— 通用清洗（各源适配器共用）
 *
 * 只做与源无关的机械处理：去控制字符、压空白、按字符数限长、类型推断。
 * 任何「这个源该填什么」的判断都留在 crawler/sources/*.php，避免耦合。
 */

/**
 * 清洗文本：去控制字符与多余空白，空值退回 $fallback，按字符数截断。
 *
 * @param mixed  $s        原始值（null / 数组 / 标量都接受）
 * @param int    $max      最大字符数（与 DB 列宽一致，按字符而非字节）
 * @param string $fallback 清洗后为空时的兜底
 */
function norm_text($s, int $max, string $fallback = ''): string {
    if ($s === null || is_array($s) || is_object($s)) return $fallback;

    $s = (string)$s;
    $s = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $s) ?? $s;
    $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
    $s = trim($s);

    if ($s === '') return $fallback;
    return function_exists('mb_substr') ? mb_substr($s, 0, $max, 'UTF-8') : substr($s, 0, $max);
}

/** 清洗为整数；非数字或空返回 null（宽高/字节数解析失败时不阻塞入库） */
function norm_int($v): ?int {
    if ($v === null || $v === '' || is_array($v)) return null;
    if (!is_numeric($v)) return null;
    return (int)$v;
}

/** 清洗为字符串数组（去空、去重、限长），兼容 array 与逗号分隔字符串 */
function norm_list($v, int $maxItem = 32, int $maxItems = 12): array {
    if ($v === null) return [];

    $items = is_array($v) ? $v : preg_split('/[,，;；|]/u', (string)$v);
    $out   = [];
    foreach ($items as $item) {
        $text = norm_text($item, $maxItem);
        if ($text === '') continue;
        $out[$text] = true;
        if (count($out) >= $maxItems) break;
    }
    return array_keys($out);
}

/**
 * 推断素材类型，返回 assets.kind 的合法枚举值。
 *
 * @param string $mime 已知 MIME（可空）
 * @param string $hint 调用方显式提示：icon / texture / model / audio / video
 */
function norm_kind(string $mime = '', string $hint = ''): string {
    $mime = strtolower(trim($mime));
    $hint = strtolower(trim($hint));

    if ($hint === 'icon' || str_contains($mime, 'svg')) return 'icon';
    if ($hint === 'texture') return 'texture';
    if ($hint === 'model')   return 'model';
    if ($hint === 'audio' || str_starts_with($mime, 'audio/')) return 'audio';
    if ($hint === 'video' || str_starts_with($mime, 'video/')) return 'video';

    return 'photo';
}
