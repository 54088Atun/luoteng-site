-- ============================================================
-- 陆筒分享 W7 知识库 · 来源文档与切片
--
-- 背景：kb_entries 是「对外可读的条目」，但方案 §9.3 要求按标题层级切片
--       （500–800 字、重叠 15%），每片带 doc_id + 锚点，供检索与「依据卡片」定位。
--       条目正文与来源文档可能是一对一，也可能一个来源文档拆成多个条目，因此拆两层：
--         kb_docs   —— 来源文档（标题 / 作者 / 出版方 / 许可 / 来源链接 / 正文）
--         kb_chunks —— 切片（doc_id + seq + 标题路径 + 锚点 + 正文）
--
-- 与 kb_entries 的关系：
--   kb_docs.entry_id 可空并唯一：人工条目与来源文档一对一；批量导入的论文元数据
--   可能先有 docs、后决定是否发布为 entry，故不强制外键，避免导入被条目流程卡住。
--
-- 字段语义：
--   doc_type      : entry=人工条目 / paper=论文元数据 / classic=公版文本 / dataset=公开数据 / tutorial=教程
--   license_code  : 与 licenses.code 同口径（cc0 / pd / by / by-sa / by-nc / by-nd / apache-2 / custom / mixed / unknown）
--   license_url   : 许可原文链接；四要素之一
--   source_url    : 来源页面；四要素之一，缺失即不应入库（由导入器拦截）
--   content_hash  : SHA-256，重复导入判定用，避免同一来源反复写
--   status        : active=参与检索 / archived=保留但不再检索
--   kb_chunks.anchor : 稳定锚点（如 c-0012），回答里的依据卡片用它拼 /kb/:id#anchor
--   kb_chunks.heading: 该片所属标题路径（如「二、许可 / 2.1 CC BY」），检索结果摘要用
--
-- 索引：
--   FULLTEXT(heading, content) WITH PARSER ngram —— MySQL 8 原生中文召回，零外部依赖
--   idx_doc_seq (doc_id, seq) —— 按文档取片、按顺序渲染
--   idx_status   —— 检索前先过滤 active
--
-- 幂等：全部 CREATE TABLE IF NOT EXISTS；回填 docs 用 ON DUPLICATE KEY UPDATE，
--       不覆盖 content_hash 相同记录的 updated_at 语义（由脚本决定是否重写）。
-- ============================================================

CREATE TABLE IF NOT EXISTS `kb_docs` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `entry_id`      BIGINT UNSIGNED DEFAULT NULL COMMENT '对应 kb_entries.id；批量导入的元数据可先为空',
  `doc_type`      ENUM('entry', 'paper', 'classic', 'dataset', 'tutorial') NOT NULL DEFAULT 'entry'
                  COMMENT '来源文档类型',
  `title`         VARCHAR(300) NOT NULL COMMENT '文档标题',
  `author`        VARCHAR(200) NOT NULL DEFAULT '' COMMENT '作者 / 机构，空则视为「陆筒」',
  `publisher`     VARCHAR(120) NOT NULL DEFAULT '' COMMENT '出版方 / 来源站，如 OpenAlex、Wikimedia',
  `language`      VARCHAR(16)  NOT NULL DEFAULT 'zh' COMMENT '正文主语言（ISO 639-1）',
  `license_code`  VARCHAR(30)  NOT NULL DEFAULT 'by' COMMENT 'licenses.code 同口径',
  `license_url`   VARCHAR(255) NOT NULL DEFAULT '' COMMENT '许可原文链接',
  `source_url`    VARCHAR(255) NOT NULL COMMENT '来源页面链接',
  `content`       LONGTEXT NOT NULL COMMENT '文档正文，Markdown / 纯文本',
  `content_hash`  CHAR(64) NOT NULL DEFAULT '' COMMENT 'SHA-256，重复导入判定',
  `status`        ENUM('active', 'archived') NOT NULL DEFAULT 'active' COMMENT '是否参与检索',
  `fetched_at`    DATETIME DEFAULT NULL COMMENT '从来源抓取/导入的时间',
  `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_entry_id` (`entry_id`),
  UNIQUE KEY `uk_source_url` (`source_url`(191)),
  KEY `idx_type_status` (`doc_type`, `status`),
  KEY `idx_license` (`license_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='知识库来源文档';

CREATE TABLE IF NOT EXISTS `kb_chunks` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `doc_id`     BIGINT UNSIGNED NOT NULL COMMENT 'kb_docs.id',
  `seq`        SMALLINT UNSIGNED NOT NULL COMMENT '文档内顺序，从 1 开始',
  `heading`    VARCHAR(300) NOT NULL DEFAULT '' COMMENT '所属标题路径，检索摘要用',
  `anchor`     VARCHAR(40)  NOT NULL COMMENT '稳定锚点，如 c-0012',
  `content`    MEDIUMTEXT NOT NULL COMMENT '切片正文',
  `char_count` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '字符数（按 mb_strlen 计）',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_doc_seq` (`doc_id`, `seq`),
  KEY `idx_doc` (`doc_id`),
  FULLTEXT KEY `ft_content` (`heading`, `content`) WITH PARSER ngram
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='知识库切片';

-- ---- 回填：现有条目一对一映射为来源文档 ----
-- 只写空 entry_id 的条目；重复执行靠 uk_entry_id 命中后更新内容字段，不新增。
-- 不覆盖 status：人工在后台下架的条目不会被回填重新拉回。
INSERT INTO `kb_docs`
  (`entry_id`, `doc_type`, `title`, `author`, `publisher`, `language`,
   `license_code`, `license_url`, `source_url`, `content`, `content_hash`, `status`, `fetched_at`)
SELECT
  k.`id`,
  'entry',
  k.`title`,
  k.`author`,
  '陆筒分享',
  'zh',
  k.`license_code`,
  '',
  CONCAT('https://luoteng.top/kb/', k.`id`),
  k.`content`,
  SHA2(k.`content`, 256),
  'active',
  k.`created_at`
FROM `kb_entries` k
ON DUPLICATE KEY UPDATE
  `doc_type`     = VALUES(`doc_type`),
  `title`        = VALUES(`title`),
  `author`       = VALUES(`author`),
  `publisher`    = VALUES(`publisher`),
  `license_code` = VALUES(`license_code`),
  `content`      = VALUES(`content`),
  `content_hash` = VALUES(`content_hash`);

-- ---- 核验 ----
-- SELECT COUNT(*) AS docs FROM kb_docs;                     -- 首次应为 3
-- SELECT COUNT(*) AS chunks FROM kb_chunks;                 -- 切片脚本执行后 > 0
-- SELECT doc_id, seq, anchor, heading, char_count FROM kb_chunks ORDER BY doc_id, seq LIMIT 10;
