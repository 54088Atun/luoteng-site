USE luoteng;
-- 为用户表添加最后活跃时间字段，用于好友在线状态判断
ALTER TABLE users ADD COLUMN last_active DATETIME DEFAULT NULL;
