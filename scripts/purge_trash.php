<?php
/**
 * 投稿回收站定时清理脚本
 *
 * 规则（对齐产品策略）：
 *   - 投稿因驳回/下架进入回收站（status='draft' 且 trashed_at 非空）
 *   - 超过 30 天未恢复 → 彻底删除（含物理图片与附件）
 *   - 作者主动删除进入回收站的同一规则：若删除时间超过 30 天仍未恢复，一并清理
 *     （前端对作者删除展示 15 天找回期，到期后用户不可见，此处统一物理清除）
 *
 * 建议 cron 每日执行一次：
 *   0 4 * * * /usr/bin/php /www/wwwroot/<站点目录>/scripts/purge_trash.php >/dev/null 2>&1
 */
require_once __DIR__ . '/../api/config.php';
require_once __DIR__ . '/../api/moderation_lib.php';

$cleaned = moderation_purge_expired('P30D');
echo date('Y-m-d H:i:s') . " purge_trash cleaned={$cleaned}\n";
error_log('[PURGE_TRASH] ' . date('Y-m-d H:i:s') . " cleaned={$cleaned}");
