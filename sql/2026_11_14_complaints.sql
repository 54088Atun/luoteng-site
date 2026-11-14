-- 陆筒分享 W11 · 侵权投诉工单（设计方案 §5.2 硬规则 5、§11.2）
-- 只新增脚本，可重复执行；SLA 按 48 小时在代码里计算，不落库，避免时区/改期漂移。

CREATE TABLE IF NOT EXISTS `complaints` (
  `id`                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `complaint_no`      VARCHAR(24)     NOT NULL COMMENT '给投诉人回执的编号',
  `asset_id`          BIGINT UNSIGNED DEFAULT NULL,
  `user_id`           INT UNSIGNED    DEFAULT NULL COMMENT '登录用户提交时记录',
  `contact`           VARCHAR(100)    NOT NULL COMMENT '邮箱或电话',
  `claim_type`        ENUM('copyright','privacy','license','other') NOT NULL DEFAULT 'copyright',
  `content`           TEXT            NOT NULL,
  `evidence_url`      VARCHAR(255)    DEFAULT NULL,
  `status`            ENUM('pending','processing','resolved','rejected') NOT NULL DEFAULT 'pending',
  `action`            ENUM('none','takedown','restored','license_fix') NOT NULL DEFAULT 'none',
  `asset_prev_status` VARCHAR(24)     DEFAULT NULL COMMENT '下架前的素材状态，用于恢复',
  `resolution_note`   VARCHAR(500)    DEFAULT NULL,
  `handled_by`        INT UNSIGNED    DEFAULT NULL,
  `first_response_at` DATETIME        DEFAULT NULL,
  `resolved_at`       DATETIME        DEFAULT NULL,
  `created_at`        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_no` (`complaint_no`),
  KEY `idx_status_time` (`status`,`created_at`),
  KEY `idx_asset` (`asset_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='侵权/隐私/许可投诉工单';
