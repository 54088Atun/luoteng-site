-- ============================================================
-- AI 生成内容标识 · 后台追溯字段
--
-- 背景：《人工智能生成合成内容标识办法》（2025-09-01 施行）要求生成合成内容
--       具备可感知的显式标识。前台显式标识已由 frontend/src/components/AiGeneratedBadge.vue
--       覆盖；本迁移补充**后台可查**的记录：管理员用 AI 文案助手（ai_writer.php）
--       生成并「采纳」的文本会写入作品描述/内容、公告标题/内容等正式站内内容，
--       需在库中留下痕迹，便于事后核查。
--
-- 字段语义（重要）：
--   ai_assisted = 1 表示「该记录的文本曾采纳过 AI 生成内容」，是**粘性标记**：
--   一旦置 1 不会被后续人工编辑重置为 0。原因是 AI 参与过的文本可能仍部分留存，
--   保守保留痕迹比误清更安全；本字段仅内部可查，不在前台展示。
--
-- 执行说明：在目标数据库（测试库 / 生产库）中分别执行，无需指定库名。
--   语句为幂等设计，重复执行会因列已存在而报 1060 错误，可安全忽略；
--   代码侧另有 ensure 逻辑自动补列（见 api/admin/artworks.php、api/announcement.php），
--   因此本文件主要用于 DBA 显式留档与手动执行。
-- ============================================================

-- 作品表：描述 / 内容字段可能采纳过 AI 文案
ALTER TABLE artworks
  ADD COLUMN ai_assisted TINYINT(1) NOT NULL DEFAULT 0 COMMENT '文本是否曾采纳 AI 生成内容（1=是，粘性标记，不对外展示）';

-- 公告表：标题 / 内容字段可能采纳过 AI 文案
ALTER TABLE announcements
  ADD COLUMN ai_assisted TINYINT(1) NOT NULL DEFAULT 0 COMMENT '文本是否曾采纳 AI 生成内容（1=是，粘性标记，不对外展示）';

-- 核验（可选）：
--   SHOW COLUMNS FROM artworks LIKE 'ai_assisted';
--   SHOW COLUMNS FROM announcements LIKE 'ai_assisted';
--   SELECT id, title, ai_assisted FROM artworks WHERE ai_assisted = 1;
