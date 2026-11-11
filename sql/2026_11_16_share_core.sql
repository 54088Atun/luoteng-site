-- ============================================================
-- 陆筒分享 · W1 素材库地基（8 张表 + 许可/源种子数据）
-- 创建日期：2026-11-11
-- 对应任务卡：陆筒分享-W1-W2-任务卡.md §1
-- 说明：
--   1) 全部 CREATE TABLE IF NOT EXISTS，可重复执行
--   2) 种子用 INSERT ... ON DUPLICATE KEY UPDATE，重复执行行数不变
--   3) 执行前请确保已切换到站点对应的数据库；请在测试库验证后再到生产库执行
--   4) 字符集 utf8mb4 / utf8mb4_0900_ai_ci（服务端 8.0.13 已实测支持）
--   5) 表顺序按依赖关系排列：licenses → sources → assets → asset_files
--      → tags/asset_tags → ingest_jobs/ingest_logs
-- ============================================================

-- ------------------------------------------------------------
-- 1. 许可字典：所有许可判断以这张表为准，代码里不写死许可规则
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `licenses` (
  `code`                 VARCHAR(32)  NOT NULL COMMENT '许可代码（主键，如 cc0/pd/apache-2/by/by-sa）',
  `name`                 VARCHAR(64)  NOT NULL COMMENT '许可展示名称',
  `commercial_ok`        TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '是否允许商用（1=可进付费链路）',
  `attribution_required` TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '是否必须署名',
  `share_alike`          TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '是否要求相同方式共享（传染性许可）',
  `redistribute_ok`      TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '是否允许再分发（站内下载/打包导出）',
  `tier`                 TINYINT      NOT NULL COMMENT '许可分层 L0-L4（0 最宽松，4 视同不可用）',
  `template`             VARCHAR(255) DEFAULT NULL COMMENT '署名模板，占位 {title}/{author}/{source}',
  `sort_order`           SMALLINT     NOT NULL DEFAULT 0 COMMENT '展示排序（数值小的在前）',
  PRIMARY KEY (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='许可字典（L0-L4 分层与四要素规则）';

-- ------------------------------------------------------------
-- 2. 源注册表：条款快照路径、限速、UA 要求、启停与采集游标
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `sources` (
  `id`              INT AUTO_INCREMENT PRIMARY KEY,
  `code`            VARCHAR(48)  NOT NULL COMMENT '源代码（如 met/iconpark），采集 CLI 用',
  `name`            VARCHAR(96)  NOT NULL COMMENT '源显示名称',
  `homepage`        VARCHAR(255) NOT NULL COMMENT '源站主页或条款页',
  `api_base`        VARCHAR(255) DEFAULT NULL COMMENT 'API 基址或分发地址（如 npm registry）',
  `default_license` VARCHAR(32)  NOT NULL COMMENT '默认许可代码（逻辑指向 licenses.code）',
  `tier`            TINYINT      NOT NULL COMMENT '源整体许可分层',
  `rate_per_sec`    DECIMAL(4,2) NOT NULL DEFAULT 1.00 COMMENT '本站自限速率（请求/秒）',
  `ua_required`     TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '是否要求自定义 User-Agent',
  `tos_snapshot`    VARCHAR(255) DEFAULT NULL COMMENT '条款快照文件路径（docs/licenses/*.md）',
  `enabled`         TINYINT(1)   NOT NULL DEFAULT 1 COMMENT '是否启用采集（0=建记录但不跑）',
  `last_cursor`     VARCHAR(255) DEFAULT NULL COMMENT '上次采集游标（分页/offset）',
  `last_run_at`     DATETIME     DEFAULT NULL COMMENT '上次采集时间',
  `fail_streak`     TINYINT      NOT NULL DEFAULT 0 COMMENT '连续失败次数（达 3 自动停用）',
  `note`            VARCHAR(512) DEFAULT NULL COMMENT '备注（规模/限速/接入说明）',
  UNIQUE KEY `uk_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='采集源注册表';

-- ------------------------------------------------------------
-- 3. 素材主表
--    uk_source_asset 保证同一源内同一外部 ID 不重复入库
--    FULLTEXT ngram 用于中文标题检索（MVP 不引入向量库）
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `assets` (
  `id`              BIGINT AUTO_INCREMENT PRIMARY KEY,
  `source_id`       INT          NOT NULL COMMENT '来源源ID（sources.id）',
  `source_asset_id` VARCHAR(128) NOT NULL COMMENT '源内唯一ID（Met objectID / IconPark name）',
  `kind`            ENUM('photo','illustration','icon','texture','model','audio','video','other') NOT NULL COMMENT '素材类型',
  `title`           VARCHAR(255) NOT NULL COMMENT '素材标题',
  `author`          VARCHAR(128) DEFAULT NULL COMMENT '作者/权利人名（缺失即判 blocked）',
  `license_code`    VARCHAR(32)  NOT NULL COMMENT '许可代码（licenses.code）',
  `license_url`     VARCHAR(255) DEFAULT NULL COMMENT '许可原文链接',
  `source_url`      VARCHAR(255) NOT NULL COMMENT '来源页面链接（缺失即判 blocked）',
  `original_url`    VARCHAR(255) DEFAULT NULL COMMENT '原始文件直链',
  `thumb_path`      VARCHAR(255) DEFAULT NULL COMMENT '缩略图相对路径（冗余自 asset_files）',
  `width`           INT          DEFAULT NULL COMMENT '原始宽度（px）',
  `height`          INT          DEFAULT NULL COMMENT '原始高度（px）',
  `bytes`           INT          DEFAULT NULL COMMENT '原始文件字节数（上限约 2GB）',
  `mime`            VARCHAR(48)  DEFAULT NULL COMMENT 'MIME 类型（如 image/svg+xml）',
  `phash`           CHAR(16)     DEFAULT NULL COMMENT '感知哈希（16 位十六进制，用于去重）',
  `duplicate_of`    BIGINT       DEFAULT NULL COMMENT '重复于哪条素材（assets.id）',
  `quality_score`   DECIMAL(4,2) NOT NULL DEFAULT 0 COMMENT '质量分（0-99.99，喂检索排序）',
  `status`          ENUM('discovered','fetched','normalized','license_checked','tagged','needs_review','published','blocked','taken_down') NOT NULL DEFAULT 'discovered' COMMENT '流转状态：发现/已抓取/已标准化/许可已核/已打标/待复核/已发布/已拦截/已下架',
  `reject_reason`   VARCHAR(64)  DEFAULT NULL COMMENT '拦截原因码（如 no_image/missing_source_url/license_missing）',
  `reviewed_by`     INT          DEFAULT NULL COMMENT '审核人（users.id）',
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '入库时间',
  `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  UNIQUE KEY `uk_source_asset` (`source_id`, `source_asset_id`),
  KEY `idx_status` (`status`),
  KEY `idx_license` (`license_code`),
  KEY `idx_phash` (`phash`),
  KEY `idx_kind` (`kind`),
  KEY `idx_published` (`status`, `quality_score`),
  FULLTEXT KEY `ft_title` (`title`) WITH PARSER ngram
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='素材主表（双库之素材库）';

-- ------------------------------------------------------------
-- 4. 多档文件（缩略图/预览；原图仅 L0 且配置允许时落盘）
--    注意：MySQL 唯一索引对 NULL 不作去重比较，width 为 NULL 的行
--    不会触发 uk_asset_variant 冲突，写入侧需自行保证 width 有值。
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `asset_files` (
  `id`         BIGINT AUTO_INCREMENT PRIMARY KEY,
  `asset_id`   BIGINT      NOT NULL COMMENT '素材ID（assets.id）',
  `variant`    ENUM('thumb','preview','original') NOT NULL COMMENT '文件档位：缩略图/预览/原图',
  `format`     VARCHAR(16) NOT NULL COMMENT '文件格式（jpg/png/svg/webp）',
  `width`      INT         DEFAULT NULL COMMENT '文件宽度（px）',
  `height`     INT         DEFAULT NULL COMMENT '文件高度（px）',
  `bytes`      INT         DEFAULT NULL COMMENT '文件字节数（上限约 2GB）',
  `path`       VARCHAR(255) NOT NULL COMMENT '相对站点根的文件路径',
  `created_at` DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '生成时间',
  UNIQUE KEY `uk_asset_variant` (`asset_id`, `variant`, `width`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='素材多档文件';

-- ------------------------------------------------------------
-- 5. 标签与素材标签关联
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `tags` (
  `id`         INT AUTO_INCREMENT PRIMARY KEY,
  `name`       VARCHAR(32) NOT NULL COMMENT '标签名（如 水墨/国风/几何）',
  `slug`       VARCHAR(32) NOT NULL COMMENT 'URL 友好标识（唯一）',
  `origin`     ENUM('pool','ai','manual') NOT NULL DEFAULT 'manual' COMMENT '来源：池子/模型生成/人工',
  `created_at` DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  UNIQUE KEY `uk_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='标签字典';

CREATE TABLE IF NOT EXISTS `asset_tags` (
  `asset_id`   BIGINT       NOT NULL COMMENT '素材ID（assets.id）',
  `tag_id`     INT          NOT NULL COMMENT '标签ID（tags.id）',
  `confidence` DECIMAL(3,2) DEFAULT NULL COMMENT 'AI 置信度（0-1，人工打标为 NULL）',
  PRIMARY KEY (`asset_id`, `tag_id`),
  KEY `idx_tag` (`tag_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='素材-标签关联';

-- ------------------------------------------------------------
-- 6. 采集任务与日志
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ingest_jobs` (
  `id`           BIGINT AUTO_INCREMENT PRIMARY KEY,
  `source_id`    INT          NOT NULL COMMENT '来源源ID（sources.id）',
  `mode`         ENUM('seed','detail','incremental','full') NOT NULL DEFAULT 'seed' COMMENT '任务模式：种子/详情/增量/全量',
  `cursor`       VARCHAR(255) DEFAULT NULL COMMENT '本次任务起始游标',
  `target_limit` INT          NOT NULL DEFAULT 200 COMMENT '目标条数',
  `fetched`      INT          NOT NULL DEFAULT 0 COMMENT '已抓取条数',
  `accepted`     INT          NOT NULL DEFAULT 0 COMMENT '已接收条数',
  `blocked`      INT          NOT NULL DEFAULT 0 COMMENT '被闸门拦截条数',
  `failed`       INT          NOT NULL DEFAULT 0 COMMENT '失败条数',
  `status`       ENUM('queued','running','done','failed','stopped') NOT NULL DEFAULT 'queued' COMMENT '任务状态',
  `started_at`   DATETIME     DEFAULT NULL COMMENT '开始时间',
  `ended_at`     DATETIME     DEFAULT NULL COMMENT '结束时间',
  `note`         VARCHAR(512) DEFAULT NULL COMMENT '备注（中止原因等）',
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  KEY `idx_status` (`status`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='采集任务';

CREATE TABLE IF NOT EXISTS `ingest_logs` (
  `id`         BIGINT AUTO_INCREMENT PRIMARY KEY,
  `job_id`     BIGINT       NOT NULL COMMENT '任务ID（ingest_jobs.id）',
  `level`      ENUM('info','warn','error') NOT NULL DEFAULT 'info' COMMENT '日志级别',
  `code`       VARCHAR(64)  DEFAULT NULL COMMENT '事件码（如 http_429/parse_failed）',
  `message`    VARCHAR(512) NOT NULL COMMENT '日志正文',
  `payload`    JSON         DEFAULT NULL COMMENT '附加上下文（原始响应片段等）',
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '记录时间',
  KEY `idx_job` (`job_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='采集日志（单任务上限 200 行）';

-- ============================================================
-- 种子数据：许可字典（10 条）
-- 幂等：ON DUPLICATE KEY UPDATE，重复执行只更新不新增
-- ============================================================
INSERT INTO `licenses` (`code`,`name`,`commercial_ok`,`attribution_required`,`share_alike`,`redistribute_ok`,`tier`,`template`,`sort_order`) VALUES
('cc0',      'CC0 1.0 公共领域贡献',      1,0,0,1,0,NULL,10),
('pd',       '公有领域（Public Domain）',  1,0,0,1,0,NULL,20),
('apache-2', 'Apache-2.0',                1,1,0,1,0,'{title} · {author} · Apache-2.0（保留 NOTICE）',30),
('by',       'CC BY 4.0',                 1,1,0,1,1,'"{title}" by {author}, via {source}, CC BY 4.0',40),
('by-sa',    'CC BY-SA 4.0',              1,1,1,0,2,'"{title}" by {author}, via {source}, CC BY-SA 4.0',50),
('by-nc',    'CC BY-NC',                  0,1,0,0,4,NULL,60),
('by-nd',    'CC BY-ND',                  0,1,0,0,4,NULL,70),
('custom',   '自定义许可（逐条核定）',     0,1,0,0,4,NULL,80),
('mixed',    '混合许可（逐条判断）',       0,0,0,0,4,NULL,90),
('unknown',  '许可不明',                  0,0,0,0,4,NULL,100)
ON DUPLICATE KEY UPDATE
  `name`=VALUES(`name`),
  `commercial_ok`=VALUES(`commercial_ok`),
  `attribution_required`=VALUES(`attribution_required`),
  `share_alike`=VALUES(`share_alike`),
  `redistribute_ok`=VALUES(`redistribute_ok`),
  `tier`=VALUES(`tier`),
  `template`=VALUES(`template`),
  `sort_order`=VALUES(`sort_order`);

-- ============================================================
-- 种子数据：采集源（5 条，其中 3 条 enabled=0 待 W3 开启）
-- 注意：更新分支不含 enabled，避免重复执行把人工停用的源重新打开
-- ============================================================
INSERT INTO `sources` (`code`,`name`,`homepage`,`api_base`,`default_license`,`tier`,`rate_per_sec`,`ua_required`,`tos_snapshot`,`enabled`,`note`) VALUES
('met',        'The Met Open Access',      'https://www.metmuseum.org/about-the-met/policies-and-documents/open-access','https://collectionapi.metmuseum.org/public/collection/v1','cc0',0,1.00,0,'docs/licenses/met-20261111.md',1,'约 47 万件元数据、40 万+ CC0 图像；官方限速 80 req/s，本站自限 1'),
('iconpark',   'IconPark（字节跳动开源）',  'https://iconpark.oceanengine.com/','https://registry.npmjs.org/@icon-park/svg','apache-2',0,1.00,0,'docs/licenses/iconpark-20261111.md',1,'2000+ 图标，48×48 网格，npm 包带 icons.json'),
('smithsonian','Smithsonian Open Access',  'https://www.si.edu/openaccess','https://api.si.edu/openaccess/api/v1.0','cc0',0,0.50,1,'docs/licenses/smithsonian-20261111.md',0,'需 api.data.gov key，W3 接入'),
('polyhaven',  'Poly Haven',               'https://polyhaven.com/','https://api.polyhaven.com','cc0',0,0.50,1,'docs/licenses/polyhaven-20261111.md',0,'必须带自定义 UA，W3 接入'),
('openverse',  'Openverse',                'https://openverse.org/','https://api.openverse.org/v1','mixed',1,0.33,0,'docs/licenses/openverse-20261111.md',0,'逐条许可，匿名限速待官方复核，W3 接入')
ON DUPLICATE KEY UPDATE
  `name`=VALUES(`name`),
  `homepage`=VALUES(`homepage`),
  `api_base`=VALUES(`api_base`),
  `default_license`=VALUES(`default_license`),
  `tier`=VALUES(`tier`),
  `rate_per_sec`=VALUES(`rate_per_sec`),
  `ua_required`=VALUES(`ua_required`),
  `tos_snapshot`=VALUES(`tos_snapshot`),
  `note`=VALUES(`note`);
