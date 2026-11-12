-- ============================================================
-- kb_entries 表结构修复（2026-11-23）
--
-- 前置条件：kb_entries 表已存在，且 3 条种子数据已在库中。
-- 目的：修复 2026_11_23_share_kb.sql 初版遗留的 3 个缺陷 + 对齐 2 处风格
--
-- 逐条执行，每步后确认：
--   1. 默认值 license_code='cc-by-4.0' → 实际 licenses.code 是 'by'（CC BY 4.0）
--      ALTER 不能直接 MODIFY + 改默认值后再回填旧数据，拆两步
--   2. UNIQUE KEY `uk_title`：防止脚本重复执行时插重复 seed
--   3. 索引合成 idx_status_published，覆盖列表页查询
--      "WHERE status='published' ORDER BY published_at DESC"
--      （旧 idx_status / idx_published 各自只能覆盖一半）
--   4. 排序规则 utf8mb4_unicode_ci → utf8mb4_0900_ai_ci
--      （与 assets/licenses/artworks 对齐，避免跨表 JOIN 报 Illegal mix of collations）
--   5. id INT UNSIGNED → BIGINT UNSIGNED（与 assets.id 风格统一）
--
-- 每步失败的处理：MySQL 8.0 ALTER 是 online DDL（LOCK=NONE 默认），表量大才锁。
-- 已建 3 条数据，没风险。报 #1091 类似 "Duplicate index" / "Duplicate key name"
--   → 说明该步已执行过，跳过即可，继续下一步。
--
-- 执行完成后跑核验 SQL（脚本末尾）。
-- ============================================================


-- 1. license_code 默认值 + 回填旧数据
--    旧 3 条 seed 存的是 'cc-by-4.0'，licenses 表里不存在，改成 'by'
ALTER TABLE `kb_entries`
  MODIFY `license_code` VARCHAR(30) NOT NULL DEFAULT 'by' COMMENT '知识内容许可（licenses.code，默认 by=CC BY 4.0）';

UPDATE `kb_entries` SET `license_code` = 'by' WHERE `license_code` = 'cc-by-4.0';


-- 2. UNIQUE KEY uk_title（幂等保护）
ALTER TABLE `kb_entries` ADD UNIQUE KEY `uk_title` (`title`);


-- 3. 合成索引 idx_status_published
ALTER TABLE `kb_entries` ADD KEY `idx_status_published` (`status`, `published_at`);


-- 4. 排序规则对齐 utf8mb4_0900_ai_ci
--    注意：字符集本身已经是 utf8mb4，只改 COLLATE
--    ALTER TABLE CONVERT TO CHARACTER SET x COLLATE y 会改所有字符串列，
--    包括 content（LONGTEXT），一次性完成。
ALTER TABLE `kb_entries` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;


-- 5. id BIGINT UNSIGNED（与 assets.id 对齐）
ALTER TABLE `kb_entries` MODIFY `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT;


-- ============================================================
-- 核验（全部返回 OK）
-- ============================================================

-- 核验 1：license_code 默认值 + 回填
SELECT
  table_name,
  column_name,
  column_default,
  column_type
FROM information_schema.columns
WHERE table_schema = DATABASE() AND table_name = 'kb_entries' AND column_name = 'license_code';
-- 期望：column_default='by', column_type='varchar(30)'

SELECT id, title, license_code FROM kb_entries ORDER BY id;
-- 期望：3 条全是 'by'

-- 核验 2：UNIQUE KEY uk_title
SHOW INDEX FROM kb_entries WHERE Key_name = 'uk_title';
-- 期望：1 行，Key_name='uk_title', Column_name='title'

-- 核验 3：idx_status_published
SHOW INDEX FROM kb_entries WHERE Key_name = 'idx_status_published';
-- 期望：1 行，Column_name='status' 在前

-- 核验 4：排序规则
SELECT
  table_name,
  table_collation
FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_name = 'kb_entries';
-- 期望：table_collation='utf8mb4_0900_ai_ci'

-- 核验 5：id 类型
SELECT column_name, column_type
FROM information_schema.columns
WHERE table_schema = DATABASE() AND table_name = 'kb_entries' AND column_name = 'id';
-- 期望：column_type='bigint unsigned'
