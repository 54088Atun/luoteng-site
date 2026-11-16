<?php
/**
 * 双库聚合搜索 · 关键词规则
 *
 * 只做纯函数处理，不连数据库：
 *   - 归一化关键词（去首尾空白、压缩内部空白、长度上限）
 *   - 校验关键词是否可用于搜索
 *   - 生成安全的 LIKE 模式（转义 % _ \，避免用户输入被当通配符）
 */

const SEARCH_QUERY_MAX = 50;

function search_normalize_query(string $q): string {
    $q = trim($q);
    $q = preg_replace('/\s+/u', ' ', $q) ?? $q;
    return function_exists('mb_substr')
        ? mb_substr($q, 0, SEARCH_QUERY_MAX, 'UTF-8')
        : substr($q, 0, SEARCH_QUERY_MAX);
}

function search_query_is_valid(string $q): bool {
    $q = trim($q);
    if ($q === '') return false;
    $len = function_exists('mb_strlen') ? mb_strlen($q, 'UTF-8') : strlen($q);
    return $len <= SEARCH_QUERY_MAX;
}

/** 生成 %关键词% 的 LIKE 模式；MySQL 默认以反斜杠为转义符 */
function search_like_pattern(string $q): string {
    return '%' . strtr($q, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
}
