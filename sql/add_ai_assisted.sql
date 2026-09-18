-- ============================================================
-- AI 生成内容标识 · 后台追溯字段（P0-5）
--
-- 背景：《人工智能生成合成内容标识办法》（2025-09-01 施行）要求生成合成内容
--       具备可感知的显式标识。前台显式标识已由 frontend/src/components/AiGeneratedBadge.vue
--       覆盖；本迁移补充**后台可查**的记录：管理员用 AI 文案助手（api/admin/ai_writer.php）
--       生成并「采纳」的文本会写入作品描述/内容、公告标题/内容等正式站内内容，
--       需在库中留下痕迹，便于事后核查。
--
-- 字段语义（重要）：
--   ai_assisted = 1 表示「该记录的文本曾采纳过 AI 生成内容」，是**粘性标记**：
--   一旦置 1 不会被后续人工编辑重置为 0。原因是 AI 参与过的文本可能仍部分留存，
--   保守保留痕迹比误清更安全。本字段仅内部可查，不在前台展示。
--
-- 是否需要执行本文件：**通常不需要**。
--   两列均已由代码幂等补齐 —— api/moderation_lib.php 的 ensure_moderation_schema()
--   在每次站点请求（含公开接口）时检查并按需 ALTER。本文件用于 DBA 显式留档，
--   或在代码尚未部署时先行建列。
--
-- 执行注意：MySQL 不支持 ADD COLUMN IF NOT EXISTS，因此**重复执行会报错**。
--   - 报 #1060 Duplicate column name 'ai_assisted' → 说明该列已存在（多半是代码已自动建好），
--     直接跳过该条即可，不影响任何功能。
--   - 建议逐条执行，以便区分是哪张表命中「已存在」。
--
-- 执行范围：在目标数据库（测试库 luoteng_test / 生产库）中分别执行，无需指定库名。
-- ============================================================


-- ---------- 1. 作品表：描述 / 内容字段可能采纳过 AI 文案 ----------
-- 列位置：紧随 sort_order（与 artworks 其余结构演进列保持一致）
ALTER TABLE artworks
  ADD COLUMN ai_assisted TINYINT(1) NOT NULL DEFAULT 0 COMMENT '文本是否曾采纳 AI 生成内容（1=是，粘性标记，不对外展示）' AFTER sort_order;


-- ---------- 2. 公告表：标题 / 内容字段可能采纳过 AI 文案 ----------
ALTER TABLE announcements
  ADD COLUMN ai_assisted TINYINT(1) NOT NULL DEFAULT 0 COMMENT '文本是否曾采纳 AI 生成内容（1=是，粘性标记，不对外展示）';


-- ---------- 核验 ----------
-- SHOW COLUMNS FROM artworks      LIKE 'ai_assisted';   -- 期望 1 行
-- SHOW COLUMNS FROM announcements LIKE 'ai_assisted';   -- 期望 1 行
-- 查看已留痕的记录（新上线时通常为空，采纳过 AI 文案后才有数据）：
-- SELECT id, title, ai_assisted FROM artworks      WHERE ai_assisted = 1;
-- SELECT id, title, ai_assisted FROM announcements WHERE ai_assisted = 1;
--
-- 如需取消标记（仅在确认误标时手工操作，正常流程不应出现）：
-- UPDATE artworks      SET ai_assisted = 0 WHERE id = ?;
-- UPDATE announcements SET ai_assisted = 0 WHERE id = ?;
