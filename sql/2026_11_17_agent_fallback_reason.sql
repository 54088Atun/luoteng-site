-- 2026_11_17_agent_fallback_reason.sql
-- 小筒/筒长运行轨迹补两列：降级归因与规划缓存命中，供控制台切片与命中率观测。
-- 幂等：由 scripts/agent_runs_migrate.php 按列存在性跳过，重复执行安全。

ALTER TABLE `agent_runs`
  ADD COLUMN `fallback_reason` VARCHAR(32) NOT NULL DEFAULT '' COMMENT '降级归因：no_keys/plan_parse_fail/timeout/cost_cap/answer_fail；空串=未降级' AFTER `status`,
  ADD COLUMN `plan_cache_hit` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1=本次规划命中缓存，未调用规划模型' AFTER `fallback_reason`,
  ADD KEY `idx_fallback_day` (`fallback_reason`, `created_at`);
