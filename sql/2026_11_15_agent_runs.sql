-- 2026_11_15_agent_runs.sql
-- Agent 运行轨迹（W8）：agent_runs 一次运行一行，agent_steps 一步一行，供后台控制台回放与预算统计。
-- 幂等：重复执行安全。

CREATE TABLE IF NOT EXISTS `agent_runs` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`     INT NULL COMMENT '登录用户；匿名时为 NULL',
  `anon_key`    VARCHAR(64) NOT NULL DEFAULT '' COMMENT '匿名额度的身份键：真实客户端 IP + User-Agent 哈希',
  `agent`       VARCHAR(16) NOT NULL DEFAULT 'front' COMMENT 'front=小筒 / admin=筒长',
  `goal`        VARCHAR(500) NOT NULL DEFAULT '' COMMENT '用户目标原文（截断）',
  `plan_json`   JSON NULL,
  `step_count`  TINYINT NOT NULL DEFAULT 0,
  `tool_calls`  TINYINT NOT NULL DEFAULT 0,
  `status`      ENUM('ok','limited','error') NOT NULL DEFAULT 'ok',
  `cost_yuan`   DECIMAL(8,4) NOT NULL DEFAULT 0,
  `duration_ms` INT NOT NULL DEFAULT 0,
  `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_day` (`user_id`, `created_at`),
  KEY `idx_anon_day` (`anon_key`, `created_at`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Agent 运行记录';

CREATE TABLE IF NOT EXISTS `agent_steps` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `run_id`      BIGINT UNSIGNED NOT NULL,
  `step_no`     TINYINT NOT NULL,
  `tool`        VARCHAR(32) NOT NULL,
  `args_json`   JSON NULL,
  `ok`          TINYINT(1) NOT NULL DEFAULT 0,
  `summary`     VARCHAR(255) NOT NULL DEFAULT '',
  `duration_ms` INT NOT NULL DEFAULT 0,
  `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_run` (`run_id`, `step_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Agent 单步执行记录';
