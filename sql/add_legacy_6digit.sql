-- 标记原 6 位密码用户
-- 登录时若检测到 6 位旧密码，系统会自动在末尾补两个 0 升级为 8 位，并将该字段标记为 1
ALTER TABLE users ADD COLUMN legacy_6digit TINYINT(1) NOT NULL DEFAULT 0 COMMENT '是否原6位密码用户（末尾补00迁移）' AFTER password_hash;

CREATE INDEX idx_users_legacy_6digit ON users(legacy_6digit);
