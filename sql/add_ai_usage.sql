-- ============================================================
-- AI 调用用量表（P0-2）
--
-- 目的：为全站 AI 调用建立可观测性 —— 调用次数、耗时、字符量、上游 token 消耗，
--       使成本可度量、异常可排查（此前零记录，成本完全不可见）。
--
-- 【隐私约束 · 重要】
--   本表**只存度量指标，不存对话正文**。禁止新增任何可还原用户对话内容的字段
--   （prompt 文本、回复文本、用户输入等）。ai_usage 长期留存，一旦落库正文
--   即等同于建立「用户对话内容库」，与站点隐私边界自相矛盾。
--   新增字段前自问：这个字段能否反推出用户说了什么？能，就不要加。
--
-- 是否需要执行本文件：**通常不需要**。
--   本表由代码幂等创建 —— api/ai_usage_lib.php 的 ai_usage_ensure_schema()
--   在首次记录用量时检查并按需 CREATE TABLE。本文件用于 DBA 显式留档，
--   或在代码尚未部署时先行建表。
--
-- 幂等性：使用 CREATE TABLE IF NOT EXISTS，**可安全重复执行**（不会报错）。
--
-- 执行范围：在目标数据库（测试库 luoteng_test / 生产库）中分别执行，无需指定库名。
-- ============================================================

CREATE TABLE IF NOT EXISTS ai_usage (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  scene          VARCHAR(32)  NOT NULL DEFAULT 'generic' COMMENT '调用场景：chatbot / sign / unlock / luck / countdown / rain / secret / polish / expand / simplify / translate_en / translate_ja / extract_tags / moderation / generic',
  user_id        INT UNSIGNED DEFAULT NULL COMMENT '触发用户；未登录为 NULL',
  provider       VARCHAR(16)  NOT NULL DEFAULT 'deepseek' COMMENT '服务商',
  model          VARCHAR(48)  NOT NULL DEFAULT '' COMMENT '模型名',
  prompt_chars   INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '提示词字符数（仅计数，不存正文）',
  reply_chars    INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '回复字符数（仅计数，不存正文）',
  prompt_tokens  INT UNSIGNED DEFAULT NULL COMMENT '取自上游 usage 字段；取不到为 NULL，不伪造估算',
  prompt_cached_tokens INT UNSIGNED DEFAULT NULL COMMENT 'prompt_tokens 中命中上下文缓存的部分（P2-3）；命中部分约为未命中的 1/10 计价',
  reply_tokens   INT UNSIGNED DEFAULT NULL COMMENT '同上',
  latency_ms     INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '上游耗时（毫秒）',
  ok             TINYINT(1)   NOT NULL DEFAULT 1 COMMENT '1=成功 0=失败',
  err_code       VARCHAR(64)  NOT NULL DEFAULT '' COMMENT '失败归类，如 http_429 / timeout / network',
  prompt_version VARCHAR(24)  NOT NULL DEFAULT '' COMMENT '预留：配合 prompt 版本管理做效果对比',
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_scene_time (scene, created_at),
  KEY idx_user_time  (user_id, created_at),
  KEY idx_time       (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='AI 调用用量（不含对话正文）';


-- ---------- 增量升级：为已存在的旧表补列 ----------
-- 场景：表在 P2-3 之前就已建好（本项目两站均属此情况）。
-- CREATE TABLE IF NOT EXISTS 对已存在的表不做任何改动，因此必须显式补列。
-- 下面这条**重复执行会报 #1060 Duplicate column name，属正常**（列已存在）；
-- 代码侧 ai_usage_ensure_schema() 会先查 information_schema 再决定是否 ALTER，故通常无需手工执行。
--
-- ALTER TABLE ai_usage
--   ADD COLUMN prompt_cached_tokens INT UNSIGNED DEFAULT NULL
--   COMMENT 'prompt_tokens 中命中上下文缓存的部分（P2-3）；命中部分约为未命中的 1/10 计价'
--   AFTER prompt_tokens;


-- ---------- 核验 ----------
-- SHOW COLUMNS FROM ai_usage;                                   -- 期望 15 列（P2-3 起含 prompt_cached_tokens）
-- SELECT COUNT(*) FROM ai_usage;                                -- 首次部署应为 0
-- 触发几次 AI 调用后，按场景看用量与成功率：
-- SELECT scene,
--        COUNT(*)                                   AS calls,
--        SUM(ok)                                    AS ok_calls,
--        ROUND(AVG(ok) * 100, 1)                    AS ok_rate_pct,
--        ROUND(AVG(latency_ms))                     AS avg_latency_ms,
--        SUM(COALESCE(prompt_tokens, 0))            AS prompt_tokens,
--        SUM(COALESCE(prompt_cached_tokens, 0))     AS cached_tokens,
--        ROUND(SUM(COALESCE(prompt_cached_tokens, 0)) * 100.0
--              / NULLIF(SUM(COALESCE(prompt_tokens, 0)), 0), 1) AS cache_hit_pct,
--        SUM(COALESCE(reply_tokens, 0))             AS reply_tokens
--   FROM ai_usage
--  WHERE created_at >= CURDATE()
--  GROUP BY scene
--  ORDER BY calls DESC;
--
-- 说明（P2-3）：缓存命中部分按约 1/10 计价，只看 prompt_tokens 会高估成本；
-- 想比较真实的输入侧成本趋势，请用 (prompt_tokens - prompt_cached_tokens) 这部分。
--
-- 排查近期失败：
-- SELECT created_at, scene, provider, model, err_code, latency_ms
--   FROM ai_usage WHERE ok = 0 ORDER BY id DESC LIMIT 20;
--
-- 按天看调用趋势：
-- SELECT DATE(created_at) AS d, COUNT(*) AS calls
--   FROM ai_usage GROUP BY d ORDER BY d DESC LIMIT 14;
--
-- 清理历史明细（表体积增长后可选；保留最近 90 天）：
-- DELETE FROM ai_usage WHERE created_at < DATE_SUB(NOW(), INTERVAL 90 DAY);
