#!/usr/bin/env bash
# ============================================================
# Gitee Webhook 自动部署脚本
#
# 用法：
#   bash deploy/deploy.sh <目标目录> <分支> [--composer] [--frontend] [--restart-ws] [--no-reset]
#
# 参数：
#   <目标目录>   站点目录（必填）
#   <分支>       要同步的分支，默认 master
#   --composer   同步后执行 composer install（vendor/ 被 git 忽略时需要）
#   --frontend   同步后执行 npm install + npm run build（构建 Vue 前端到 dist/）
#                ⚠ 默认不要使用：frontend/dist 已不再入库，正确做法是本地构建后
#                  上传（bash deploy/publish-frontend.sh）。2C2G 服务器跑 vite build
#                  易 OOM。deploy.config.php 的 run_frontend_build 应保持 false。
#   --restart-ws 同步后重启麻将 WebSocket 服务（ws/ 代码变更时需要）
#   --no-reset   安全模式（生产环境）：仅快进合并，不 reset / 不 clean
#
# 行为：
#   【默认：强同步模式（非生产）】
#     1. git fetch + reset --hard 强制对齐远端（允许丢弃本地改动）
#     2. git clean 清理多余文件，但保留敏感配置、上传目录与前端 dist（本地构建上传的产物）
#     3. 可选：composer install --no-dev
#     4. 可选：npm install + npm run build（默认关闭，见上）
#     5. 可选：重启 WebSocket 服务
#
#   【--no-reset：安全模式（生产环境）】
#     1. git fetch + merge --ff-only 快进合并（安全 pull）
#     2. 本地存在未提交改动 / 分支分叉时直接失败中止，绝不覆盖线上文件
#     3. 不执行 git clean，未跟踪文件（上传、运行数据等）一律保留
#     4. 可选：composer install --no-dev / npm install + npm run build / 重启 WebSocket 服务
#
# 注意：
#   - 强同步模式会丢弃目录内所有未提交改动，仅限非生产环境；生产部署必须加 --no-reset。
#   - 敏感文件（config/db_config.php、api/ai-keys.local.php、uploads/ 等）
#     不在仓库中，--keep 列表保证它们不被 git clean 删除。
# ============================================================
set -euo pipefail

# ---- 参数解析（flags 与位置参数解耦，顺序无关） ----
# 兼容两种写法：
#   旧式：bash deploy.sh <dir> <branch> [<php_bin>] [flags...]
#   推荐：bash deploy.sh <dir> <branch> --no-reset [--composer] ...
# flags 从全部参数中提取；位置参数依次为 目标目录 / 分支 / PHP_BIN。
# --xxx 无论出现在第几位都不会被误当成 PHP_BIN（修复 2026-09-06 生产误走强同步）。
TARGET_DIR=""
BRANCH=""
PHP_BIN=""
RUN_COMPOSER=false
RUN_FRONTEND_BUILD=false
RESTART_WS=false
NO_RESET=false
_positional=0
for arg in "$@"; do
    case "$arg" in
        --composer)   RUN_COMPOSER=true ;;
        --frontend)   RUN_FRONTEND_BUILD=true ;;
        --restart-ws) RESTART_WS=true ;;
        --no-reset)   NO_RESET=true ;;
        --*)          echo "警告：忽略未知参数 $arg" ;;
        *)
            # 非 flag 参数按序：1=目标目录 2=分支 3=PHP_BIN（可空）
            _positional=$((_positional + 1))
            case "$_positional" in
                1) TARGET_DIR="$arg" ;;
                2) BRANCH="$arg" ;;
                3) PHP_BIN="$arg" ;;
                *) echo "警告：忽略多余参数 $arg" ;;
            esac
            ;;
    esac
done
[ -z "$BRANCH" ] && BRANCH="master"
unset _positional

if [ -z "$PHP_BIN" ] || [ ! -x "$PHP_BIN" ]; then
    if [ -x "/www/server/php/82/bin/php" ]; then
        PHP_BIN="/www/server/php/82/bin/php"
    else
        PHP_BIN="php"
    fi
fi

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

# ---------- 参数校验 ----------
if [ -z "$TARGET_DIR" ]; then
    echo "错误：缺少目标目录参数"
    echo "用法：bash deploy/deploy.sh <目标目录> <分支> [--composer] [--frontend] [--restart-ws] [--no-reset]"
    exit 1
fi
if [ ! -d "$TARGET_DIR/.git" ]; then
    echo "错误：$TARGET_DIR 不是 Git 仓库（缺少 .git），请先 git clone"
    exit 1
fi

echo "==> [1/6] 切换到目标目录：$TARGET_DIR"
cd "$TARGET_DIR"

echo "==> [2/6] 拉取远端分支：$BRANCH"
git fetch origin "$BRANCH"

if [ "$NO_RESET" = true ]; then
    # ========== 安全模式（生产环境）：仅快进合并，绝不覆盖 ==========
    # 本地存在未提交改动 / 分支分叉时 ff-only 会失败并中止，保护线上文件；
    # 不执行 git clean，未跟踪文件（上传、运行数据等）一律保留。
    echo "==> [3/6] 安全快进合并（保留本地改动，失败即中止）"
    if ! git merge --ff-only "origin/$BRANCH"; then
        echo "❌ 安全合并失败：本地存在未提交改动或分支分叉，部署已中止。"
        echo "   请人工检查后再处理，如需强制对齐可手动执行：git reset --hard origin/$BRANCH"
        exit 1
    fi
else
    # ========== 强同步模式（非生产环境）：允许丢弃本地改动 ==========
    echo "==> [3/6] 强制对齐远端（丢弃本地未提交改动）"
    git reset --hard "origin/$BRANCH"

    # git clean 会删除未跟踪文件，用 --keep 保护敏感配置和运行数据
    echo "==> [3.5/6] 清理多余文件（保护敏感配置与上传目录）"
    git clean -fd \
        --exclude=config/db_config.php \
        --exclude=config/cdn_local.php \
        --exclude=api/ai-keys.local.php \
        --exclude=api/deepseek.key \
        --exclude=redis_config.php \
        --exclude=uploads \
        --exclude=frontend/node_modules \
        --exclude=frontend/dist \
        --exclude=deploy/deploy.config.php \
        --exclude=maintenance.json \
        --exclude=site_closed.json \
        --exclude=site_settings.json \
        --exclude=artwork_categories.json \
        --exclude=artwork_tags.json \
        --exclude=banners.json \
        --exclude=nav_items.json \
        || true
fi

# ---------- 可选步骤 ----------
if [ "$RUN_COMPOSER" = true ]; then
    echo "==> [4/6] 安装 Composer 依赖"
    if [ -f composer.json ]; then
        if [ -f "$TARGET_DIR/composer.phar" ]; then
            "$PHP_BIN" "$TARGET_DIR/composer.phar" install --no-dev --no-interaction --prefer-dist 2>/dev/null \
                || echo "警告：composer install 失败，请手动检查 vendor/"
        else
            composer install --no-dev --no-interaction --prefer-dist 2>/dev/null \
                || echo "警告：composer install 失败，请手动检查 vendor/"
        fi
    fi
fi

if [ "$RUN_FRONTEND_BUILD" = true ]; then
    echo "==> [5/6] 构建前端（npm install + npm run build）"
    if [ -f "$TARGET_DIR/frontend/package.json" ]; then
        cd "$TARGET_DIR/frontend"
        if command -v npm >/dev/null 2>&1; then
            npm install --no-audit --no-fund 2>/dev/null \
                || echo "警告：npm install 失败，请检查 Node.js 环境与网络"
            npm run build 2>/dev/null \
                || echo "警告：npm run build 失败，请手动检查 frontend/"
            # 构建产物 dist/ 默认属主为 root，需让 nginx/php-fpm 可读
            if [ -d "$TARGET_DIR/frontend/dist" ]; then
                chown -R www:www "$TARGET_DIR/frontend/dist" 2>/dev/null || true
                chmod -R u+rwX,go+rX "$TARGET_DIR/frontend/dist" 2>/dev/null || true
            fi
        else
            echo "警告：未找到 npm，请先在宝塔安装 Node.js 版本管理器并启用默认版本"
        fi
    else
        echo "警告：未找到 frontend/package.json，跳过前端构建"
    fi
fi

if [ "$RESTART_WS" = true ]; then
    echo "==> [5.5/6] 重启麻将 WebSocket 服务"
    # 优先走 systemd 前台托管，避免 daemon 模式与 mj-websocket.service 抢端口导致重启循环
    if systemctl list-unit-files mj-websocket.service >/dev/null 2>&1; then
        systemctl restart mj-websocket || echo "警告：systemd 重启 WebSocket 服务失败"
    elif [ -f "$TARGET_DIR/scripts/mj_ws.sh" ]; then
        bash "$TARGET_DIR/scripts/mj_ws.sh" restart || echo "警告：WebSocket 服务重启失败"
    fi
fi

echo "==> [6/6] 修复目录权限（属主 www）"
chown -R www:www "$TARGET_DIR" 2>/dev/null || true
chmod -R u+rwX,go+rX "$TARGET_DIR" 2>/dev/null || true

# 上面 chmod -R 的 go+rX 会把敏感文件从 640 放宽回 644，这里单独收紧。
# 说明：640 不是安全边界（Nginx worker 以 www 运行，属主可读即可被下载），
#       真正的边界是 Nginx 拦截规则与「密钥内联」，这里只是少一份暴露面。
for f in api/deepseek.key api/ai-keys.local.php config/db_config.php; do
    if [ -f "$TARGET_DIR/$f" ]; then
        chmod 640 "$TARGET_DIR/$f" 2>/dev/null || true
    fi
done

echo ""
echo "✅ 部署完成：$(date '+%Y-%m-%d %H:%M:%S')"
echo "   当前版本：$(git log -1 --oneline)"
