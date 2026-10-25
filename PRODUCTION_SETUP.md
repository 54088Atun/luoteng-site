# 生产环境上线落位清单（luoteng.top）

> 用途：同一套仓库同时部署「测试 test.luoteng.top」与「生产 luoteng.top」。
> 本文件汇总两套环境的 remote 约定、敏感配置、数据库命名与上线步骤，避免 test 名称/配置被误带到生产。

## 一、Git 仓库与 remote 约定

| remote | Gitee 仓库 | 用途 | 说明 |
| --- | --- | --- | --- |
| `origin` | `Atun54088/luoteng-site-test` | 测试仓库 | 日常开发推送对象；测试站 webhook 自动部署 |
| `prod` | `Atun54088/luoteng-site` | 生产仓库 | 仅在上线时 `git push prod master`；生产站 webhook 自动部署 |

- 开发工作区只把日常提交推到 `origin`（测试）。
- 上线流程：测试充分 → `git push prod master` → 生产端落地（webhook 或手动）→ 生产配套改动（见下）。
- 切勿把测试专属配置/路径写进生产仓库可执行路径（用 deploy.config.php 区分，见下）。

## 二、数据库命名规范（生产必须用正式库）

| 环境 | 库名 | 账号 | 说明 |
| --- | --- | --- | --- |
| 测试 | `luoteng_test` | `luoteng_test` | 独立测试库，绝不与生产共用 |
| 生产 | `luoteng` | `luoteng`（或独立生产专用账号） | 服务器 `config/db_config.php` 指定 |

- 表名前缀（如 `game_mj_*`、`artworks`）两库一致，无 test 后缀；仅库名/账号区分环境。
- SQL 脚本注释中出现的「luoteng (生产) / luoteng_test (测试)」仅为执行提示，脚本本身无环境耦合。

## 三、生产敏感配置落位（均不入库，需服务器手工放置）

生产目录：`/www/wwwroot/luoteng.top`

| 文件 | 作用 | 生产取值要点 |
| --- | --- | --- |
| `config/db_config.php` | 数据库连接 | 库 `luoteng`、账号为生产专用、`DB_HOST/CHARSET` 按实际 |
| `api/ai-keys.local.php` | AI 密钥（**推荐把 apiKey 直接内联在本文件**） | 本文件已被 `.gitignore` 忽略，需手工放置：`cp deploy/test-env/ai-keys.local.php.example api/ai-keys.local.php` 后填入真实 Key。**不要**添加 `sslVerify` 键（不设置即严格证书校验）；`endpoint` 域名必须是官方 `api.deepseek.com`；测试站与生产站各用一把独立密钥 |
| `api/deepseek.key` | 旧版：外部纯文本密钥（**建议弃用**） | 仅在沿用旧写法（`ai-keys.local.php` 内 `file_get_contents(__DIR__ . '/deepseek.key')`）时才需要。该文件是纯文本且落在 web 目录内，Nginx 拦截规则一旦漂移即可被公网下载（2026-09-19 已实际发生）。用 `php deploy/security/inline-ai-key.php <路径> --apply` 内联后即可删除 |
| `redis_config.php` | Redis（可选） | 密码按实际；不存在则自动降级 |
| `deploy/deploy.config.php` | 生产 webhook | `target_dir=/www/wwwroot/luoteng.top`、`safe_pull=true`（禁止 reset/clean）、独立强随机 `secret` |
| `site_settings.json` 等运行态 | 后台站点配置 | 后台设置自动生成；不随 git |
| `artwork_categories.json` | 作品分类词表 | 后台「分类标签」写入；不随 git，`deploy.sh` 的 `git clean` 已 `--exclude` 保护 |
| `artwork_tags.json` | 作品标签规范池 | 同上；投稿页与画廊筛选共用该词表 |
| `banners.json` | 主页轮播配置 | 后台写入；不随 git |

检查命令：

```bash
ls -l /www/wwwroot/luoteng.top/config/db_config.php \
      /www/wwwroot/luoteng.top/api/ai-keys.local.php \
      /www/wwwroot/luoteng.top/deploy/deploy.config.php 2>&1

# deepseek.key 仅在沿用旧写法时存在；完成密钥内联后应查无此文件（正常）
ls -l /www/wwwroot/luoteng.top/api/deepseek.key 2>&1
```

> Nginx 层加固（敏感后缀拦截 + ACME 放行）与密钥内联建议走脚本执行，见 `deploy/README.md` 第六节「安全基线检查清单」。

## 四、生产配套改动（推送落地后执行）

1. **nginx（最小 diff，勿整份覆盖）**：docroot → `/www/wwwroot/luoteng.top/frontend/dist`；
   SPA fallback `location / { try_files $uri $uri/ /index.html; }`；
   `/api/` 与 `.php` 显式指回项目根 + PHP 8.2 fastcgi；
   保留 SSL/安全头/uploads 拦截/访问日志规则。
   完整参考：仓库 `luoteng.top.nginx.conf`。
2. `nginx -t` 通过后 `nginx -s reload`。
3. **重启麻将 WS**（低峰执行，会中断进行中的牌局）：
   `systemctl restart mj-websocket`（勿用 `scripts/mj_ws.sh`，systemd 托管下会双进程冲突）。
   重启后自动预载进行中的对局，新恢复/中止保护逻辑生效。
4. 验证 `/ws` 握手：curl 应返回 `101 Switching Protocols`。
5. **数据库结构变更**：本项目多数新表/新列由代码幂等补齐（首次请求自动 `CREATE`/`ALTER`），无需手工执行。
   下列迁移已提供显式 SQL 供留档 / 手动执行：
   - `sql/add_ai_assisted.sql` —— 为 `artworks`、`announcements` 增加 AI 生成内容追溯列 `ai_assisted`；
     重复执行报 `#1060 Duplicate column name` 属正常（列已存在）。
   - `sql/add_ai_usage.sql` —— 建 `ai_usage` 表（AI 调用用量，**不含对话正文**）；
     用 `CREATE TABLE IF NOT EXISTS`，可安全重复执行。
     **P2-3 起新增 `prompt_cached_tokens` 列**（记录输入 token 中命中上下文缓存的部分，命中价约为未命中的 1/10）。
      **P2-4 起新增 `cache_hit` 列**（1 = 命中本地 L1 响应缓存、未调用推理服务；此时 token 记 NULL）。
      已存在的旧表由代码经 `information_schema` 判断后幂等补列，通常无需手工执行；
     若需手工补，见该 SQL 文件内注释掉的 `ALTER TABLE`（重复执行报 `#1060` 属正常）。
   核验：`SHOW COLUMNS FROM artworks LIKE 'ai_assisted';` / `SHOW TABLES LIKE 'ai_usage';` /
        `SHOW COLUMNS FROM ai_usage LIKE 'prompt_cached_tokens';` / `SHOW COLUMNS FROM ai_usage LIKE 'cache_hit';`（期望均有）


## 五、上线后验证清单

```bash
curl -s -o /dev/null -w '%{http_code}\n' https://luoteng.top/                    # 200
curl -s -o /dev/null -w '%{http_code}\n' https://luoteng.top/gallery             # 200（SPA 路由）
curl -s -o /dev/null -w '%{http_code}\n' https://luoteng.top/admin/login         # 200（后台 SPA）
curl -s -o /dev/null -w '%{http_code}\n' https://luoteng.top/api/check_session.php  # 200
curl -s https://luoteng.top/api/artwork_taxonomy.php                             # success:true，分类非空
curl -s 'https://luoteng.top/api/artwork_hot.php?limit=3'                        # ok:true（无热度数据时 list 为空属正常）
```

浏览器逐项：首页（含作品集首端点击热度榜）/ 画廊筛选 / 作品详情（多图轮播 + 点击放大）/ 投稿流程 / 小页面 / 游戏中心 / 后台登录（作品管理作者列、分类标签管理）/ AI 文案 / 麻将建房与对局 / 听雨播放。

## 六、已知环境差异提示

- 测试站 `/ws` 曾直连生产 8282（测试库与生产库不一致会导致"房间不存在"）。若需测试站麻将独立跑通，需另起 8283 + 测试库的 WS 实例并把测试站 nginx `/ws` 指向 8283——与本次生产上线无关，单独处理。
- 生产 WS 服务连生产库、测试 WS 服务连测试库，二者必须各自与所在站点 API 同库同服。
