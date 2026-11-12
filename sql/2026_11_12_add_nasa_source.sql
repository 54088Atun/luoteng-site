-- ==== 陆筒分享 · 新增 NASA 源 ====
-- 执行日期：2026-11-12
-- 幂等：ON DUPLICATE KEY UPDATE，可重复执行不报错
-- 请在测试库验证通过后再到生产库执行
-- 背景：Smithsonian 的 Open Access API 不返回图片地址（实测 2026-11-12），
--       改用 NASA Image and Library 作为有图公有领域源。

INSERT INTO sources (code,name,homepage,api_base,default_license,tier,rate_per_sec,ua_required,tos_snapshot,enabled,note) VALUES
('nasa','NASA Image and Library','https://images.nasa.gov/','https://images-api.nasa.gov','pd',0,0.25,0,'docs/licenses/nasa-20261112.md',1,'公有领域为主；含 NASA logo / 第三方素材 / 人物肖像的记录不适用；官方建议 1000 请求/小时，本站自限 0.25')
ON DUPLICATE KEY UPDATE
  name            = VALUES(name),
  homepage        = VALUES(homepage),
  api_base        = VALUES(api_base),
  default_license = VALUES(default_license),
  tier            = VALUES(tier),
  rate_per_sec    = VALUES(rate_per_sec),
  ua_required     = VALUES(ua_required),
  tos_snapshot    = VALUES(tos_snapshot),
  enabled         = VALUES(enabled),
  note            = VALUES(note);
