-- 陆筒分享 W10 · 会员 / 订单 / 订阅 / 兑换码
-- 约定：只新增脚本，不改历史脚本；全部 CREATE TABLE IF NOT EXISTS + INSERT IGNORE，可重复执行。
-- 套餐额度写在 plans.limits_json，导出与助手两处都从这里读（口径见 api/billing_lib.php）。

CREATE TABLE IF NOT EXISTS `plans` (
  `code`        VARCHAR(32)   NOT NULL COMMENT '套餐代码：free / creator / pro / team',
  `name`        VARCHAR(64)   NOT NULL,
  `tagline`     VARCHAR(128)  DEFAULT NULL COMMENT '一句话卖点',
  `price_month` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `price_year`  DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `limits_json` JSON          NOT NULL COMMENT '{"export":{...},"agent_runs_per_day":20}',
  `is_public`   TINYINT(1)    NOT NULL DEFAULT 1 COMMENT '0 = 仅后台手动开通（B 端）',
  `enabled`     TINYINT(1)    NOT NULL DEFAULT 1,
  `sort_order`  INT           NOT NULL DEFAULT 0,
  `updated_at`  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='订阅套餐';

CREATE TABLE IF NOT EXISTS `orders` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_no`    VARCHAR(32)     NOT NULL,
  `user_id`     INT UNSIGNED    NOT NULL,
  `plan_code`   VARCHAR(32)     NOT NULL,
  `cycle`       ENUM('month','year') NOT NULL,
  `amount`      DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
  `status`      ENUM('pending','paid','cancelled','refunded') NOT NULL DEFAULT 'pending',
  `source`      ENUM('manual','redeem','payment') NOT NULL DEFAULT 'manual',
  `pay_channel` VARCHAR(24)     DEFAULT NULL,
  `pay_no`      VARCHAR(64)     DEFAULT NULL,
  `paid_at`     DATETIME        DEFAULT NULL,
  `remark`      VARCHAR(255)    DEFAULT NULL,
  `created_at`  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_order_no` (`order_no`),
  KEY `idx_user_time` (`user_id`,`created_at`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='会员订单';

CREATE TABLE IF NOT EXISTS `subscriptions` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`       INT UNSIGNED    NOT NULL,
  `plan_code`     VARCHAR(32)     NOT NULL,
  `started_at`    DATETIME        NOT NULL,
  `expires_at`    DATETIME        NOT NULL,
  `status`        ENUM('active','expired','cancelled') NOT NULL DEFAULT 'active',
  `source`        ENUM('manual','redeem','payment') NOT NULL DEFAULT 'manual',
  `last_order_id` BIGINT UNSIGNED DEFAULT NULL,
  `created_at`    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_user` (`user_id`),
  KEY `idx_expires` (`expires_at`),
  KEY `idx_plan` (`plan_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='用户订阅（一人一行，续费顺延）';

CREATE TABLE IF NOT EXISTS `billing_redeem_codes` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code`       VARCHAR(32)     NOT NULL,
  `plan_code`  VARCHAR(32)     NOT NULL,
  `months`     TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `max_uses`   INT UNSIGNED    NOT NULL DEFAULT 1,
  `used_count` INT UNSIGNED    NOT NULL DEFAULT 0,
  `expires_at` DATETIME        DEFAULT NULL COMMENT '兑换码本身的有效期',
  `note`       VARCHAR(100)    DEFAULT NULL,
  `created_by` INT UNSIGNED    DEFAULT NULL,
  `created_at` DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_code` (`code`),
  KEY `idx_plan` (`plan_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='订阅兑换码';

-- 种子：INSERT IGNORE，重跑不会覆盖后台改过的价格与额度
INSERT IGNORE INTO `plans` (`code`,`name`,`tagline`,`price_month`,`price_year`,`limits_json`,`is_public`,`sort_order`) VALUES
('free',    '免费版',   '先看看能免费用到什么', 0.00,   0.00, '{"export":{"packs_per_day":1,"items_per_pack":6,"max_bytes":20971520,"min_interval":60,"unlimited":false,"variants":["preview","thumb"]},"agent_runs_per_day":20}', 1, 0),
('creator', '创作者版', '每周都在找素材的人',   19.00,  168.00, '{"export":{"packs_per_day":20,"items_per_pack":50,"max_bytes":209715200,"min_interval":30,"unlimited":false,"variants":["preview","thumb","original"]},"agent_runs_per_day":200}', 1, 1),
('pro',     '专业版',   '批量出图与商用授权',   49.00,  468.00, '{"export":{"packs_per_day":50,"items_per_pack":100,"max_bytes":419430400,"min_interval":15,"unlimited":false,"variants":["preview","thumb","original"]},"agent_runs_per_day":500}', 1, 2),
('team',    '团队版',   '私有库与合规审计（联系开通）', 0.00, 1980.00, '{"export":{"packs_per_day":200,"items_per_pack":200,"max_bytes":524288000,"min_interval":10,"unlimited":false,"variants":["preview","thumb","original"]},"agent_runs_per_day":2000}', 0, 3);
