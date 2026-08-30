-- ============================================================
-- 陆筒工作室 changelog 表数据修正脚本
-- 目标库: luoteng (生产) / luoteng_test (测试)
-- 作用: 将 changelog 表中 v2.1 ~ v2.8 的 title/content 修正为准确的版本历史文案
--       （当前表中为占位式文案，与本项目实际更新历史不符）
-- 幂等性: 按 version 精确 UPDATE，仅更新已存在的行；可重复执行
-- 说明: 本脚本仅生成，不负责执行；执行请用 mysql 客户端或 phpMyAdmin
-- ============================================================

USE luoteng;

-- v2.8  数据创新模块上线（六模块内容创新）
UPDATE `changelog` SET
  `title`   = '数据创新模块上线',
  `content` = '麻将战绩周榜与变化趋势\n画廊热度榜与历史对比\nAI 风格图谱\n牌谱数据分析可视化\nAPI 服务化与违禁词自检\n反馈有礼与更新日志'
WHERE `version` = 'v2.8';

-- v2.7  hover 时长提升至 0.4s 渐进渐出
UPDATE `changelog` SET
  `title`   = 'hover 手感提升：渐进渐出时长增至 0.4s',
  `content` = '下划线/扫光/卡片 zoom/遮罩统一 --dur-slow(0.4s) + ease-out-soft 柔和曲线\n按压快反馈保持 0.15s 不被拖慢\n全站 hover 渐进渐出更自然平和'
WHERE `version` = 'v2.7';

-- v2.6  hover 动效柔和化
UPDATE `changelog` SET
  `title`   = 'hover 动效柔和化：渐进渐出过渡',
  `content` = '下划线/扫光补 opacity 联合过渡，消除僵硬硬切\n过渡曲线统一 ease-out-soft\n版本号全站同步递增'
WHERE `version` = 'v2.6';

-- v2.5  全站 hover 动效提升
UPDATE `changelog` SET
  `title`   = '全站 hover 动效提升',
  `content` = '按钮按压反馈\n作品卡片 hover zoom\n链接下划线滑入展开\n覆盖全站 CSS 与游戏子站'
WHERE `version` = 'v2.5';

-- v2.4  hover 质感专项
UPDATE `changelog` SET
  `title`   = 'hover 质感专项：全站过渡补齐',
  `content` = '全站 hover/focus-visible 补齐 transition，统一 150-250ms 柔和曲线\n颜色 hover 杜绝硬切\nfocus-visible 键盘态注入不与 hover 冲突\ncommon.css 魔法数字消除'
WHERE `version` = 'v2.4';

-- v2.3  全站动效规范统一
UPDATE `changelog` SET
  `title`   = '全站动效规范统一',
  `content` = 'easing/时长 CSS 变量化，替换魔法数字（--dur-fast/base/slow、--ease-out-soft）\nhover 统一 150-250ms 柔和曲线\n模态/入场动画统一 ease-out-soft'
WHERE `version` = 'v2.3';

-- v2.2  社区互动与移动端体验升级
UPDATE `changelog` SET
  `title`   = '社区互动与移动端体验升级',
  `content` = '告白墙/心情板点赞功能，点赞弹跳动画\n社区互动微交互优化（评论/留言动效）\n麻将页全新设计 + 游戏大厅页脚/筛选/hover 优化\n回到顶部独立注入 + 作品集加载更多 + 全站按钮加载态统一\n移动端专项：评论区排行榜卡片化、小游戏横屏适配\na11y 收尾：骨架屏同构消除 CLS、对比度加深、表单标签关联'
WHERE `version` = 'v2.2';

-- v2.1  全站可访问性与移动端体验基础
UPDATE `changelog` SET
  `title`   = '全站可访问性与移动端体验基础',
  `content` = '可访问性专项：对比度加深/触控目标优化/可爬取链接/语义标签\n留言防垃圾 + 后台权限细分 + 数据库备份 + 健康检查\nUX P0：动效与断点规范、吸顶阴影、移动端抽屉导航+底部 Tab 栏、单列布局、横屏处理、footer 与返回顶部、主题切换、44px 触控目标\nP1 体验：卡片 hover 提升、图片懒加载渐入、作品集骨架屏、阅读进度条'
WHERE `version` = 'v2.1';

-- 验证：执行后应看到 v2.8 在最上、v2.1 在最下，共 8 条准确文案
-- SELECT id, version, title, created_at FROM changelog ORDER BY created_at DESC;
