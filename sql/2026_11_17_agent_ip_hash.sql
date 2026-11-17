-- 2026_11_17_agent_ip_hash.sql
-- 小筒每 IP 每日硬上限：只保存不可逆哈希，用于限流与后台聚合观测。

ALTER TABLE `agent_runs`
  ADD COLUMN `ip_hash` VARCHAR(48) NOT NULL DEFAULT '' COMMENT '客户端 IP 的截断 SHA-256 哈希；不保存原始 IP' AFTER `anon_key`,
  ADD KEY `idx_ip_agent_day` (`ip_hash`, `agent`, `created_at`);
