-- 2026_11_18_agent_conversations.sql
-- 小筒会话历史（仅登录用户）：agent_conversations 一会话一行，agent_messages 一消息一行。
-- 匿名对话不落库，延续「匿名正文不入库」口径；登录用户可查看/删除自己的会话。
-- 幂等：CREATE TABLE IF NOT EXISTS，由 scripts/agent_runs_migrate.php 重复执行安全。

CREATE TABLE IF NOT EXISTS `agent_conversations` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`       INT NOT NULL COMMENT '归属用户；仅登录用户有会话历史',
  `title`         VARCHAR(60) NOT NULL DEFAULT '' COMMENT '首条用户消息截断，便于列表识别',
  `message_count` SMALLINT NOT NULL DEFAULT 0,
  `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_updated` (`user_id`, `updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='小筒会话（仅登录用户）';

CREATE TABLE IF NOT EXISTS `agent_messages` (
  `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `conversation_id` BIGINT UNSIGNED NOT NULL,
  `role`            ENUM('user','assistant') NOT NULL,
  `content`         MEDIUMTEXT NOT NULL,
  `run_id`          BIGINT UNSIGNED NULL COMMENT '对应 agent_runs.id；匿名/失败时可为空',
  `sources_json`    JSON NULL COMMENT '助手消息的来源列表（与 done.sources 同序）',
  `created_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_conversation` (`conversation_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='小筒会话消息（仅登录用户）';
