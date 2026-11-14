<?php
/**
 * crawler/quality.php —— 素材质量分（W11）
 *
 * 口径见设计方案 §8.2 / §15：0–5 分，发布门槛 ≥ 3.0。
 * 权重：分辨率 40% + 元数据完整度 25% + 来源可信度 20% + 许可完整度 15%。
 * 方案里最后 15% 原本是「构图/清晰度（可选模型）」，本期没有视觉模型，
 * 用「许可完整度」替代并在文档写明偏差，避免空着不算分。
 *
 * 纯函数、不连库，采集（crawler/run.php）与回填（scripts/recompute_quality.php）共用。
 */

/** 夹在 0..1 */
function quality_clamp(float $v): float
{
    return max(0.0, min(1.0, $v));
}

/**
 * 分辨率分：按长边与像素量综合；矢量与音视频单独处理。
 */
function quality_resolution_score(array $row): float
{
    $mime = strtolower((string)($row['mime'] ?? ''));
    $kind = strtolower((string)($row['kind'] ?? ''));

    if ($mime === 'image/svg+xml' || $mime === 'image/svg') {
        return 0.65; // 矢量无分辨率概念，给中上档
    }
    if (in_array($kind, ['audio', 'video'], true)) {
        $bytes = (int)($row['bytes'] ?? 0);
        return $bytes > 0 ? quality_clamp(0.35 + min(1, $bytes / (5 * 1024 * 1024)) * 0.5) : 0.3;
    }

    $w = (int)($row['width'] ?? 0);
    $h = (int)($row['height'] ?? 0);
    if ($w <= 0 || $h <= 0) {
        // 未知尺寸：有文件体积就按中等偏下，完全没信息给最低
        return (int)($row['bytes'] ?? 0) > 0 ? 0.35 : 0.15;
    }

    $longEdge = max($w, $h);
    $mp       = ($w * $h) / 1000000;
    return quality_clamp(0.7 * min(1, $longEdge / 3500) + 0.3 * min(1, $mp / 6));
}

/** 元数据完整度：标题、作者、体积、尺寸、来源页、许可页各占一档 */
function quality_metadata_score(array $row): float
{
    $score = 0.0;

    $title = trim((string)($row['title'] ?? ''));
    $titleLen = function_exists('mb_strlen') ? mb_strlen($title, 'UTF-8') : strlen($title);
    if ($title !== '' && $titleLen >= 3 && strcasecmp($title, 'Untitled') !== 0) {
        $score += 0.35;
    }

    $author = trim((string)($row['author'] ?? ''));
    if ($author !== '' && strcasecmp($author, 'Unknown') !== 0) {
        $score += 0.25;
    }

    if ((int)($row['bytes'] ?? 0) > 0) $score += 0.10;

    $mime = strtolower((string)($row['mime'] ?? ''));
    if ($mime === 'image/svg+xml' || ((int)($row['width'] ?? 0) > 0 && (int)($row['height'] ?? 0) > 0)) {
        $score += 0.10;
    }

    if (str_starts_with((string)($row['source_url'] ?? ''), 'http')) $score += 0.10;
    if (str_starts_with((string)($row['license_url'] ?? ''), 'http')) $score += 0.10;

    return round(quality_clamp($score), 4);
}

/** 来源可信度：按源注册表的 tier（与许可分级同序） */
function quality_source_score(array $row): float
{
    $tier = isset($row['source_tier']) ? (int)$row['source_tier'] : 2;
    $map  = [0 => 1.0, 1 => 0.8, 2 => 0.55, 3 => 0.25];
    return $map[$tier] ?? 0.4;
}

/** 许可完整度：CC0/PD 满分，CC BY 次之，未知最低 */
function quality_license_score(array $row): float
{
    $code = strtolower((string)($row['license_code'] ?? 'unknown'));
    if (in_array($code, ['cc0', 'pd', 'apache-2'], true)) return 1.0;
    if (in_array($code, ['by', 'by-sa'], true)) return 0.85;
    if ($code === 'custom') return 0.7;
    if ($code === 'mixed') return 0.5;
    return 0.2;
}

/**
 * 质量分（0–5，两位小数）。
 * @param array $row assets 行 + 可选 source_tier
 */
function crawler_quality_score(array $row): float
{
    $score = 0.40 * quality_resolution_score($row)
           + 0.25 * quality_metadata_score($row)
           + 0.20 * quality_source_score($row)
           + 0.15 * quality_license_score($row);

    return round(quality_clamp($score) * 5, 2);
}
