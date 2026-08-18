#!/usr/bin/env bash
# ============================================================
# Gitee Webhook 自动部署脚本
#
# 用法：
#   bash deploy/deploy.sh <目标目录> <分支> [--composer] [--restart-ws]
#
# 参数：
#   <目标目录>   测试环境站点目录（必填）
#   <分支>       要同步的分支，默认 master
#   --composer   同步后执行 composer install（vendor/ 被 git 忽略时需要）
#   --restart-ws 同步后重启麻将 WebSocket 服务（ws/ 代码变更时需要）
#
# 行为：
#   1. git fetch + reset --hard 强制对齐远端（测试环境，允许强同步）
#   2. 清理多余文件，但保留敏感配置与上传目录
#   3. 可选：composer install --no-dev
#   4. 可选：重启 WebSocket 服务
#
# 注意：
#   - 本脚本会丢弃测试环境目录内所有未提交改动，请勿在生产环境使用！
#   - 敏感文件（config/db_config.php、api/ai-keys.local.php、uploads/ 等）
#     不在仓库中，--keep 列表保证它们不被 git clean 删除。
# ============================================================
set -euo pipefail

TARGET_DIR="${1:-}"
BRANCH="${2:-master}"
# PHP 二进制（可由 webhook.php 作为第 3 参传入；独立运行时自动探测）
PHP_BIN="${3:-}"
shift 3 || true

RUN_COMPOSER=false
RESTART_WS=false
for arg in "$@"; do
    case "$arg" in
        --composer)   RUN_COMPOSER=true ;;
        --restart-ws) RESTART_WS=true ;;
    esac
done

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
    echo "用法：bash deploy/deploy.sh <目标目录> <分支> [--composer] [--restart-ws]"
    exit 1
fi
if [ ! -d "$TARGET_DIR/.git" ]; then
    echo "错误：$TARGET_DIR 不是 Git 仓库（缺少 .git），请先 git clone"
    exit 1
fi

echo "==> [1/5] 切换到目标目录：$TARGET_DIR"
cd "$TARGET_DIR"

echo "==> [2/5] 拉取远端分支：$BRANCH"
git fetch origin "$BRANCH"

echo "==> [3/5] 强制对齐远端（丢弃本地未提交改动）"
git reset --hard "origin/$BRANCH"

# git clean 会删除未跟踪文件，用 --keep 保护敏感配置和运行数据
echo "==> [3.5/5] 清理多余文件（保护敏感配置与上传目录）"
git clean -fd \
    --exclude=config/db_config.php \
    --exclude=api/ai-keys.local.php \
    --exclude=redis_config.php \
    --exclude=uploads \
    --exclude=deploy/deploy.config.php \
    --exclude=maintenance.json \
    --exclude=site_closed.json \
    || true

# ---------- 可选步骤 ----------
if [ "$RUN_COMPOSER" = true ]; then
    echo "==> [4/5] 安装 Composer 依赖"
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

if [ "$RESTART_WS" = true ]; then
    echo "==> [4.5/5] 重启麻将 WebSocket 服务"
    if [ -f "$TARGET_DIR/scripts/mj_ws.sh" ]; then
        bash "$TARGET_DIR/scripts/mj_ws.sh" restart || echo "警告：WebSocket 服务重启失败"
    fi
fi

echo "==> [5/5] 修复目录权限（属主 www）"
chown -R www:www "$TARGET_DIR" 2>/dev/null || true
chmod -R u+rwX,go+rX "$TARGET_DIR" 2>/dev/null || true

echo ""
echo "✅ 部署完成：$(date '+%Y-%m-%d %H:%M:%S')"
echo "   当前版本：$(git log -1 --oneline)"
