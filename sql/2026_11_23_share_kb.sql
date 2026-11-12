-- ============================================================
-- 陆筒分享 W3 知识库 · 条目表
--
-- 背景：素材库（assets）已上线，用户需要"怎么用这些素材、许可怎么理解"的知识内容。
-- 本表承载独立于素材采集管线的人工/AI 撰写知识条目，前台 /kb 列表 + /kb/:id 详情页
-- 公开只读（status IN 'published' 才可见）。
--
-- 与 assets 的关系：
--   - kb_entries 可通过 asset_ids JSON 数组关联素材 id（1 条知识 → N 条素材）
--   - 不在 assets 表里加 kb_ids：素材采集管线独立，反向关联会污染采集适配器
--
-- 字段语义：
--   id             : BIGINT UNSIGNED（与 assets.id 对齐，跨表风格统一）
--   type           : ENUM 枚举，前端筛选用，W4 可扩展
--   content        : LONGTEXT 存 Markdown（支持 #标题 / ```代码块 / ![图片] / - 列表）
--   asset_ids      : JSON 数组，关联素材库 id，可为 NULL
--   tags           : JSON 数组，自由标签，可为空
--   ai_translation : JSON，存储 AI 辅助翻译（按 language 键：{"en": "..."}）
--   ai_assisted    : TINYINT(1)，粘性标记，与 artworks/announcements 同口径
--   license_code   : 默认 'by'（CC BY 4.0，存在于 licenses 表），不是 'cc-by-4.0'
--   status         : ENUM，只有 published 对外可见，draft 仅后台可见
--
-- 排序规则：utf8mb4_0900_ai_ci（与 assets/licenses/artworks 对齐，避免跨表 JOIN 报
-- Illegal mix of collations）
--
-- 幂等设计：
--   - 全文 CREATE TABLE IF NOT EXISTS + INSERT ON DUPLICATE KEY UPDATE
--   - title 加 UNIQUE KEY，重复执行只更新不新增
--   - 重跑只刷新内容类字段，不覆盖 status（人工下架不被冲掉）、不刷新 published_at（顺序不打乱）
--   - 索引合成 idx_status_published (status, published_at)，覆盖列表页典型查询
--     "WHERE status='published' ORDER BY published_at DESC"
--
-- 引号注意：content 正文里出现的 ASCII 单引号必须写成 \'（如 PHP 代码片段
-- str_replace(\' \', \'%20\', $url)），否则 mysql CLI 会在该处提前闭合字符串，
-- 报 errno 1064。参数绑定写入不会触发，但脚本要能被 CLI 直接执行。
-- 修复脚本：如果表已先建出来（如 `sql/2026_11_23_share_kb_fix.sql`），
-- 见同目录下 ALTER 脚本。
-- ============================================================

CREATE TABLE IF NOT EXISTS `kb_entries` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '条目ID（与 assets.id 对齐）',
  `type`           ENUM('knowledge', 'tutorial', 'case', 'faq') NOT NULL DEFAULT 'knowledge'
                   COMMENT '知识条目类型：knowledge=知识点 / tutorial=教程 / case=案例 / faq=问答',
  `title`          VARCHAR(200) NOT NULL COMMENT '条目标题',
  `summary`        VARCHAR(500) NOT NULL DEFAULT '' COMMENT '一句话摘要（列表页用）',
  `content`        LONGTEXT NOT NULL COMMENT '正文，Markdown 格式',
  `author`         VARCHAR(100) NOT NULL DEFAULT '' COMMENT '作者，空则视为"陆筒"',
  `license_code`   VARCHAR(30)  NOT NULL DEFAULT 'by' COMMENT '知识内容许可（licenses.code，默认 by=CC BY 4.0）',
  `asset_ids`      JSON DEFAULT NULL COMMENT '关联素材 id 数组，如 [1, 5, 12]',
  `tags`           JSON DEFAULT NULL COMMENT '标签数组，如 ["许可", "NSF"]',
  `ai_translation` JSON DEFAULT NULL COMMENT 'AI 翻译缓存，按 language 键，如 {"en": "...md..."}',
  `ai_assisted`    TINYINT(1) NOT NULL DEFAULT 0 COMMENT '文本是否曾采纳 AI 生成内容（粘性标记，不对外展示）',
  `status`         ENUM('draft', 'published') NOT NULL DEFAULT 'draft' COMMENT '发布状态，只有 published 对外可见',
  `published_at`   DATETIME DEFAULT NULL COMMENT '发布时间，draft 时为 NULL',
  `created_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_title` (`title`),
  KEY `idx_type_status` (`type`, `status`),
  KEY `idx_status_published` (`status`, `published_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='陆筒分享知识库条目';

-- ---- 3 条 seed（首次建表时写入；重复执行因 ON DUPLICATE KEY 只更新不新增） ----
INSERT INTO `kb_entries` (`type`, `title`, `summary`, `content`, `author`, `license_code`, `asset_ids`, `tags`, `status`, `published_at`) VALUES
('knowledge', '开放许可速查：CC0 / CC BY / CC BY-NC 有什么区别',
 '用一张表说清三种最常见的 Creative Commons 许可在商用、署名、修改权上的差异，帮你判断素材能不能用在商业项目里。',
 '# 开放许可速查

## 三种常见 CC 许可

| 许可 | 可商用 | 需署名 | 可修改 | 衍生同许可 |
|------|--------|--------|--------|------------|
| CC0 | ✅ | ❌ | ✅ | ❌ |
| CC BY | ✅ | ✅ | ✅ | ❌ |
| CC BY-NC | ❌ | ✅ | ✅ | ❌ |

## 怎么判断

1. 看许可 logo 上的小字：NC = Non-Commercial（不可商用）、SA = Share-Alike（衍生作品必须同许可）、ND = No Derivatives（不可修改）
2. 陆筒素材库每条素材的许可卡会直接告诉你"可商用/需署名"，不用自己查
3. 如果素材是 CC BY-NC，**绝对不能**用在有广告收入的项目（包括公众号、商业播客、付费课程配图）

## 常见误区

- ❌ "CC 0 是公共领域"：CC0 是贡献者主动放弃权利，不是法律意义上的公共领域（公共领域是版权过期）
- ❌ "署个名就行，不算商用"：署名是 CC BY 的要求，不代表你获得了商用权。CC BY-NC 即便署名也不能商用
- ❌ "我只是截图转存，不算修改"：裁剪、加水印、嵌入到视频/PPT 里，都算衍生作品，受许可约束',
 '陆筒', 'by', NULL, '["许可", "CC", "商用"]', 'published', NOW()),

('tutorial', 'NASA 素材怎么找：nasa_id、直链、缩略图全解析',
 'NASA Image and Video Library 是公版图片金矿，用 API 按关键词搜索、按 nasa_id 精确定位、取直链前记得把空格替换成 %20。',
 '# NASA 素材采集入门

## 搜索接口

```
GET https://images-api.nasa.gov/search?q=<关键词>&media_type=image&page_size=100
```

返回的 `collection.items` 里每条包含：
- `links[0].href`：直链（小尺寸缩略图约 300px，medium 约 1280px）
- `data[0].nasa_id`：NASA 内部 ID，唯一标识
- `data[0].title / photographer / keywords`：标题、摄影师、关键词数组

## 直链坑：空格要转义

少数 `nasa_id` 自带空格（如 `Moon to Mars ...`），直链原样带空格会 404。**统一用 `str_replace(\' \', \'%20\', $url)` 处理**。

## 许可

绝大多数 NASA 图片是**公有领域（Public Domain）**，但有例外：
- NASA logo / insignia：不可随意修改使用
- 第三方人物肖像：可能受版权保护

陆筒素材库已对入库 NASA 素材统一标记为 `pd` 许可。

## 限速

官方建议 ≤ 1000 请求/小时（≈ 0.28 req/s），采集时保守设 0.25 req/s 避免被临时封禁。',
 '陆筒', 'by', NULL, '["NASA", "采集", "API"]', 'published', NOW()),

('faq', '图标和 SVG 素材能直接改颜色吗',
 '大部分 SVG 图标用 currentColor 或 fill 控制颜色，改起来很简单；但有些导出的 SVG 把颜色硬编码成了十六进制，需要手动替换。',
 '# 图标颜色修改 FAQ

## 什么时候能直接改

- ✅ 图标 fill 用 `currentColor`：父元素设 `color` 即可
- ✅ 图标 fill 用 CSS 变量：改变量值即可
- ✅ 图标 stroke 用 `currentColor`：同上

## 什么时候需要手动替换

- ❌ 所有 fill/stroke 硬编码成 `#000000`、`#333333` 等十六进制
- ❌ 渐变（linearGradient）里硬编码了颜色

## 实操步骤

1. 下载 SVG，用代码编辑器打开
2. 全局搜索 `fill="#000000"`、`fill="#333"` 等，替换为 `fill="currentColor"`
3. 搜索 `stroke="#000000"` 同理
4. 保存后丢进浏览器预览，确认没变形

## 许可注意

- IconPark（Apache 2.0）→ 随便改，改完可以商用
- Font Awesome（CC BY / Free）→ 商用需 Pro 授权，Free 版要署名
- 原创 SVG → 看来源站点的许可声明',
 '陆筒', 'by', NULL, '["SVG", "图标", "颜色", "许可"]', 'published', NOW())

ON DUPLICATE KEY UPDATE
  `type`=VALUES(`type`),
  `summary`=VALUES(`summary`),
  `content`=VALUES(`content`),
  `author`=VALUES(`author`),
  `license_code`=VALUES(`license_code`);
-- 故意不更新 status 与 published_at：
--   seed 只负责首次写入，不覆盖人工下架状态，也不把发布时间推后打乱列表顺序。
--   首次插入仍写 status='published'（它在 INSERT 列清单里）。

-- ---- 核验（首次执行后应看到 3 行；重复执行行数不变） ----
-- SELECT id, type, title, status FROM kb_entries ORDER BY id;
--  1 | knowledge | 开放许可速查... | published
--  2 | tutorial  | NASA 素材怎么找... | published
--  3 | faq       | 图标和 SVG... | published
