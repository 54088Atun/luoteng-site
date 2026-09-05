-- ============================================================
-- 陆筒工作室 更新日志(changelog) 全量权威时间线脚本 v1.0 ~ v2.9
-- 目标库: luoteng (生产 www.luoteng.top) / luoteng_test (测试 test.luoteng.top)
-- 说明:
--   1) 从建站开始覆盖所有功能迭代，共 16 条版本：
--      v1.0 建站上线 / v1.1 麻将 / v1.2 密码安全 / v1.3 好友邀请 /
--      v1.4 在线状态+索引优化 / v1.5 点赞 / v1.6 机器人陪玩 /
--      v2.1 可访问性+移动端基础 / v2.2 社区互动+移动端升级 /
--      v2.3~v2.7 动效规范与 hover 专项 / v2.8 六模块创新 / v2.9 导航与链接优化
--   2) created_at 为版本「上线日」（权威公告口径），用于前台时间倒序展示
--   3) 幂等 UPSERT：
--      - INSERT ... WHERE NOT EXISTS version 守卫（不存在的版本补录）
--      - UPDATE 覆盖已有 version 的 title/content/created_at（可重复执行收敛）
--   4) 两个库建议都执行一次：生产用于校准 v1.0~v1.6 日期，
--      测试用于补齐缺失版本并统一日期
-- 说明: 本脚本仅生成，不负责执行；执行请用 mysql 客户端或 phpMyAdmin
-- ============================================================

USE luoteng;

-- ============================================================
-- v1.0  网站正式上线（基线：用户/作品/评论/社区模块）
-- 上线日: 2026-07-31
-- ============================================================
INSERT INTO `changelog` (`version`, `title`, `content`, `created_at`)
SELECT 'v1.0', '网站正式上线',
  '用户注册登录与个人中心\n作品集展示与作品详情、评论互动\n告白墙与心情板（互动社区模块）\n页面访问统计与后台管理',
  '2026-07-31 00:00:00'
WHERE NOT EXISTS (SELECT 1 FROM `changelog` WHERE `version` = 'v1.0');
UPDATE `changelog` SET
  `title`   = '网站正式上线',
  `content` = '用户注册登录与个人中心\n作品集展示与作品详情、评论互动\n告白墙与心情板（互动社区模块）\n页面访问统计与后台管理',
  `created_at` = '2026-07-31 00:00:00'
WHERE `version` = 'v1.0';

-- ============================================================
-- v1.1  在线麻将模块上线（好友/豆子/实时对战）
-- 上线日: 2026-08-04
-- ============================================================
INSERT INTO `changelog` (`version`, `title`, `content`, `created_at`)
SELECT 'v1.1', '在线麻将模块上线',
  '在线麻将实时对战（WebSocket）\n好友系统与邀请对战\n豆子资产与对局记录',
  '2026-08-04 00:00:00'
WHERE NOT EXISTS (SELECT 1 FROM `changelog` WHERE `version` = 'v1.1');
UPDATE `changelog` SET
  `title`   = '在线麻将模块上线',
  `content` = '在线麻将实时对战（WebSocket）\n好友系统与邀请对战\n豆子资产与对局记录',
  `created_at` = '2026-08-04 00:00:00'
WHERE `version` = 'v1.1';

-- ============================================================
-- v1.2  密码安全升级（旧 6 位密码兼容迁移）
-- 上线日: 2026-08-11
-- ============================================================
INSERT INTO `changelog` (`version`, `title`, `content`, `created_at`)
SELECT 'v1.2', '密码安全升级',
  '旧 6 位密码用户兼容：登录时自动补 00 升级为 8 位\n新增 legacy_6digit 标记字段与索引，平滑迁移历史账号',
  '2026-08-11 00:00:00'
WHERE NOT EXISTS (SELECT 1 FROM `changelog` WHERE `version` = 'v1.2');
UPDATE `changelog` SET
  `title`   = '密码安全升级',
  `content` = '旧 6 位密码用户兼容：登录时自动补 00 升级为 8 位\n新增 legacy_6digit 标记字段与索引，平滑迁移历史账号',
  `created_at` = '2026-08-11 00:00:00'
WHERE `version` = 'v1.2';

-- ============================================================
-- v1.3  好友邀请功能
-- 上线日: 2026-08-12
-- ============================================================
INSERT INTO `changelog` (`version`, `title`, `content`, `created_at`)
SELECT 'v1.3', '好友邀请功能',
  '麻将好友邀请与房间邀请\n支持 pending / accepted / rejected / expired 四种状态\n邀请过期时间控制与双向索引',
  '2026-08-12 00:00:00'
WHERE NOT EXISTS (SELECT 1 FROM `changelog` WHERE `version` = 'v1.3');
UPDATE `changelog` SET
  `title`   = '好友邀请功能',
  `content` = '麻将好友邀请与房间邀请\n支持 pending / accepted / rejected / expired 四种状态\n邀请过期时间控制与双向索引',
  `created_at` = '2026-08-12 00:00:00'
WHERE `version` = 'v1.3';

-- ============================================================
-- v1.4  在线状态与索引性能优化
-- 上线日: 2026-08-15
-- ============================================================
INSERT INTO `changelog` (`version`, `title`, `content`, `created_at`)
SELECT 'v1.4', '在线状态与索引性能优化',
  '用户最后活跃时间 last_active，支持好友在线状态判断\n全库 13 表索引优化：唯一索引/复合索引/普通索引补全\n覆盖登录识别、后台筛选、作品列表、评论查询、访问统计、点赞等高频场景',
  '2026-08-15 12:00:00'
WHERE NOT EXISTS (SELECT 1 FROM `changelog` WHERE `version` = 'v1.4');
UPDATE `changelog` SET
  `title`   = '在线状态与索引性能优化',
  `content` = '用户最后活跃时间 last_active，支持好友在线状态判断\n全库 13 表索引优化：唯一索引/复合索引/普通索引补全\n覆盖登录识别、后台筛选、作品列表、评论查询、访问统计、点赞等高频场景',
  `created_at` = '2026-08-15 12:00:00'
WHERE `version` = 'v1.4';

-- ============================================================
-- v1.5  点赞功能（告白墙/心情板多态点赞）
-- 上线日: 2026-08-15（时刻晚于 v1.4，保证同日内的倒序展示）
-- ============================================================
INSERT INTO `changelog` (`version`, `title`, `content`, `created_at`)
SELECT 'v1.5', '点赞功能上线',
  '告白墙/心情板多态点赞（likes 表，target_type + target_id）\n唯一约束防刷，同一用户对同一内容仅可点赞一次\n用户注销外键级联自动清理点赞',
  '2026-08-15 18:00:00'
WHERE NOT EXISTS (SELECT 1 FROM `changelog` WHERE `version` = 'v1.5');
UPDATE `changelog` SET
  `title`   = '点赞功能上线',
  `content` = '告白墙/心情板多态点赞（likes 表，target_type + target_id）\n唯一约束防刷，同一用户对同一内容仅可点赞一次\n用户注销外键级联自动清理点赞',
  `created_at` = '2026-08-15 18:00:00'
WHERE `version` = 'v1.5';

-- ============================================================
-- v1.6  机器人陪玩
-- 上线日: 2026-08-16
-- ============================================================
INSERT INTO `changelog` (`version`, `title`, `content`, `created_at`)
SELECT 'v1.6', '机器人陪玩上线',
  '麻将房间支持机器人占座陪玩\n玩家表新增 is_bot 标识与人机昵称字段',
  '2026-08-16 00:00:00'
WHERE NOT EXISTS (SELECT 1 FROM `changelog` WHERE `version` = 'v1.6');
UPDATE `changelog` SET
  `title`   = '机器人陪玩上线',
  `content` = '麻将房间支持机器人占座陪玩\n玩家表新增 is_bot 标识与人机昵称字段',
  `created_at` = '2026-08-16 00:00:00'
WHERE `version` = 'v1.6';

-- ============================================================
-- v2.1  全站可访问性与移动端体验基础
-- 上线日: 2026-08-18
-- ============================================================
INSERT INTO `changelog` (`version`, `title`, `content`, `created_at`)
SELECT 'v2.1', '全站可访问性与移动端体验基础',
  '可访问性专项：对比度加深/触控目标优化/可爬取链接/语义标签\n留言防垃圾 + 后台权限细分 + 数据库备份 + 健康检查\nUX P0：动效与断点规范、吸顶阴影、移动端抽屉导航+底部 Tab 栏、单列布局、横屏处理、footer 与返回顶部、主题切换、44px 触控目标\nP1 体验：卡片 hover 提升、图片懒加载渐入、作品集骨架屏、阅读进度条',
  '2026-08-18 20:49:00'
WHERE NOT EXISTS (SELECT 1 FROM `changelog` WHERE `version` = 'v2.1');
UPDATE `changelog` SET
  `title`   = '全站可访问性与移动端体验基础',
  `content` = '可访问性专项：对比度加深/触控目标优化/可爬取链接/语义标签\n留言防垃圾 + 后台权限细分 + 数据库备份 + 健康检查\nUX P0：动效与断点规范、吸顶阴影、移动端抽屉导航+底部 Tab 栏、单列布局、横屏处理、footer 与返回顶部、主题切换、44px 触控目标\nP1 体验：卡片 hover 提升、图片懒加载渐入、作品集骨架屏、阅读进度条',
  `created_at` = '2026-08-18 20:49:00'
WHERE `version` = 'v2.1';

-- ============================================================
-- v2.2  社区互动与移动端体验升级
-- 上线日: 2026-08-19
-- ============================================================
INSERT INTO `changelog` (`version`, `title`, `content`, `created_at`)
SELECT 'v2.2', '社区互动与移动端体验升级',
  '告白墙/心情板点赞功能，点赞弹跳动画\n社区互动微交互优化（评论/留言动效）\n麻将页全新设计 + 游戏大厅页脚/筛选/hover 优化\n回到顶部独立注入 + 作品集加载更多 + 全站按钮加载态统一\n移动端专项：评论区排行榜卡片化、小游戏横屏适配\na11y 收尾：骨架屏同构消除 CLS、对比度加深、表单标签关联',
  '2026-08-19 15:57:00'
WHERE NOT EXISTS (SELECT 1 FROM `changelog` WHERE `version` = 'v2.2');
UPDATE `changelog` SET
  `title`   = '社区互动与移动端体验升级',
  `content` = '告白墙/心情板点赞功能，点赞弹跳动画\n社区互动微交互优化（评论/留言动效）\n麻将页全新设计 + 游戏大厅页脚/筛选/hover 优化\n回到顶部独立注入 + 作品集加载更多 + 全站按钮加载态统一\n移动端专项：评论区排行榜卡片化、小游戏横屏适配\na11y 收尾：骨架屏同构消除 CLS、对比度加深、表单标签关联',
  `created_at` = '2026-08-19 15:57:00'
WHERE `version` = 'v2.2';

-- ============================================================
-- v2.3  全站动效规范统一
-- 上线日: 2026-08-19
-- ============================================================
INSERT INTO `changelog` (`version`, `title`, `content`, `created_at`)
SELECT 'v2.3', '全站动效规范统一',
  'easing/时长 CSS 变量化，替换魔法数字（--dur-fast/base/slow、--ease-out-soft）\nhover 统一 150-250ms 柔和曲线\n模态/入场动画统一 ease-out-soft',
  '2026-08-19 19:46:00'
WHERE NOT EXISTS (SELECT 1 FROM `changelog` WHERE `version` = 'v2.3');
UPDATE `changelog` SET
  `title`   = '全站动效规范统一',
  `content` = 'easing/时长 CSS 变量化，替换魔法数字（--dur-fast/base/slow、--ease-out-soft）\nhover 统一 150-250ms 柔和曲线\n模态/入场动画统一 ease-out-soft',
  `created_at` = '2026-08-19 19:46:00'
WHERE `version` = 'v2.3';

-- ============================================================
-- v2.4  hover 质感专项
-- 上线日: 2026-08-19
-- ============================================================
INSERT INTO `changelog` (`version`, `title`, `content`, `created_at`)
SELECT 'v2.4', 'hover 质感专项：全站过渡补齐',
  '全站 hover/focus-visible 补齐 transition，统一 150-250ms 柔和曲线\n颜色 hover 杜绝硬切\nfocus-visible 键盘态注入不与 hover 冲突\ncommon.css 魔法数字消除',
  '2026-08-19 20:11:00'
WHERE NOT EXISTS (SELECT 1 FROM `changelog` WHERE `version` = 'v2.4');
UPDATE `changelog` SET
  `title`   = 'hover 质感专项：全站过渡补齐',
  `content` = '全站 hover/focus-visible 补齐 transition，统一 150-250ms 柔和曲线\n颜色 hover 杜绝硬切\nfocus-visible 键盘态注入不与 hover 冲突\ncommon.css 魔法数字消除',
  `created_at` = '2026-08-19 20:11:00'
WHERE `version` = 'v2.4';

-- ============================================================
-- v2.5  全站 hover 动效提升
-- 上线日: 2026-08-20
-- ============================================================
INSERT INTO `changelog` (`version`, `title`, `content`, `created_at`)
SELECT 'v2.5', '全站 hover 动效提升',
  '按钮按压反馈\n作品卡片 hover zoom\n链接下划线滑入展开\n覆盖全站 CSS 与游戏子站',
  '2026-08-20 12:56:00'
WHERE NOT EXISTS (SELECT 1 FROM `changelog` WHERE `version` = 'v2.5');
UPDATE `changelog` SET
  `title`   = '全站 hover 动效提升',
  `content` = '按钮按压反馈\n作品卡片 hover zoom\n链接下划线滑入展开\n覆盖全站 CSS 与游戏子站',
  `created_at` = '2026-08-20 12:56:00'
WHERE `version` = 'v2.5';

-- ============================================================
-- v2.6  hover 动效柔和化
-- 上线日: 2026-08-20
-- ============================================================
INSERT INTO `changelog` (`version`, `title`, `content`, `created_at`)
SELECT 'v2.6', 'hover 动效柔和化：渐进渐出过渡',
  '下划线/扫光补 opacity 联合过渡，消除僵硬硬切\n过渡曲线统一 ease-out-soft\n版本号全站同步递增',
  '2026-08-20 13:30:00'
WHERE NOT EXISTS (SELECT 1 FROM `changelog` WHERE `version` = 'v2.6');
UPDATE `changelog` SET
  `title`   = 'hover 动效柔和化：渐进渐出过渡',
  `content` = '下划线/扫光补 opacity 联合过渡，消除僵硬硬切\n过渡曲线统一 ease-out-soft\n版本号全站同步递增',
  `created_at` = '2026-08-20 13:30:00'
WHERE `version` = 'v2.6';

-- ============================================================
-- v2.7  hover 时长提升至 0.4s
-- 上线日: 2026-08-20
-- ============================================================
INSERT INTO `changelog` (`version`, `title`, `content`, `created_at`)
SELECT 'v2.7', 'hover 手感提升：渐进渐出时长增至 0.4s',
  '下划线/扫光/卡片 zoom/遮罩统一 --dur-slow(0.4s) + ease-out-soft 柔和曲线\n按压快反馈保持 0.15s 不被拖慢\n全站 hover 渐进渐出更自然平和',
  '2026-08-20 15:07:00'
WHERE NOT EXISTS (SELECT 1 FROM `changelog` WHERE `version` = 'v2.7');
UPDATE `changelog` SET
  `title`   = 'hover 手感提升：渐进渐出时长增至 0.4s',
  `content` = '下划线/扫光/卡片 zoom/遮罩统一 --dur-slow(0.4s) + ease-out-soft 柔和曲线\n按压快反馈保持 0.15s 不被拖慢\n全站 hover 渐进渐出更自然平和',
  `created_at` = '2026-08-20 15:07:00'
WHERE `version` = 'v2.7';

-- ============================================================
-- v2.8  数据创新模块上线（六模块内容创新）
-- 上线日: 2026-08-20
-- ============================================================
INSERT INTO `changelog` (`version`, `title`, `content`, `created_at`)
SELECT 'v2.8', '数据创新模块上线',
  '麻将战绩周榜与变化趋势\n画廊热度榜与历史对比\nAI 风格图谱\n牌谱数据分析可视化\nAPI 服务化与违禁词自检\n反馈有礼与更新日志',
  '2026-08-20 18:49:00'
WHERE NOT EXISTS (SELECT 1 FROM `changelog` WHERE `version` = 'v2.8');
UPDATE `changelog` SET
  `title`   = '数据创新模块上线',
  `content` = '麻将战绩周榜与变化趋势\n画廊热度榜与历史对比\nAI 风格图谱\n牌谱数据分析可视化\nAPI 服务化与违禁词自检\n反馈有礼与更新日志',
  `created_at` = '2026-08-20 18:49:00'
WHERE `version` = 'v2.8';

-- ============================================================
-- v2.9  导航与链接体验优化
-- 上线日: 2026-08-21
-- ============================================================
INSERT INTO `changelog` (`version`, `title`, `content`, `created_at`)
SELECT 'v2.9', '导航与链接体验优化',
  '主导航瘦身：AI 风格图谱/更新日志/开放 API 移入次级入口，仅保留核心四项\n导航横线改深暖金提升对比度，修复游戏页 favicon logo 404\n修复画廊主网格跳转详情页相对路径 bug，改用站点根绝对路径，首页与画廊页均正常跳转',
  '2026-08-21 18:29:00'
WHERE NOT EXISTS (SELECT 1 FROM `changelog` WHERE `version` = 'v2.9');
UPDATE `changelog` SET
  `title`   = '导航与链接体验优化',
  `content` = '主导航瘦身：AI 风格图谱/更新日志/开放 API 移入次级入口，仅保留核心四项\n导航横线改深暖金提升对比度，修复游戏页 favicon logo 404\n修复画廊主网格跳转详情页相对路径 bug，改用站点根绝对路径，首页与画廊页均正常跳转',
  `created_at` = '2026-08-21 18:29:00'
WHERE `version` = 'v2.9';

-- ============================================================
-- 验证：执行后应看到 v2.9 在最上、v1.0 在最下，共 16 条完整时间线
-- SELECT id, version, title, created_at FROM changelog ORDER BY created_at DESC;
-- ============================================================
