#!/usr/bin/env bash
# ============================================================
# 前端构建与发布（本地执行）
#
# 背景：`frontend/dist` 是构建产物，已不再提交入库（见 .gitignore）。
#       服务器 Nginx docroot 仍指向 `<站点>/frontend/dist`，因此产物必须由
#       「本地构建 → 上传」补齐，而不是让服务器自己构建。
#
# 为什么不在服务器构建：本项目服务器为 2C2G。element-plus / echarts / sass /
#       vite 的 npm install + vite build 峰值内存可达 1.5G+，在 2C2G 上极易 OOM
#       或长时间无响应，会把同机的 PHP / MySQL / WebSocket 一起拖垮。
#
# 用法（在仓库根目录执行）：
#   bash deploy/publish-frontend.sh --site=test              # 构建 + 预览将上传什么（不传）
#   bash deploy/publish-frontend.sh --site=test --apply      # 构建 + 实际上传
#   bash deploy/publish-frontend.sh --site=prod --apply
#
#   --site=test|prod   目标站点（必填）；也可用环境变量 SITE_HOST / SITE_USER / SITE_DIR 覆盖
#   --apply            实际执行上传（不加则只构建 + 干跑 rsync）
#   --skip-build       跳过 npm 构建，只上传现有 dist/（dist 缺失时报错退出）
#   --delete           上传后删除服务器 dist 中本地不存在的文件（保持完全一致）
#   --host / --user / --dir   手动指定 SSH 目标与服务器目录
#
# 前置：本地已装 Node.js；已配置免密 SSH（ssh <user>@<host> 可直接登录）；
#       本地具备 rsync（Git for Windows 自带；Windows 也可用 WSL / Git Bash 执行）。
# ============================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "$SCRIPT_DIR/.." && pwd)"

SITE=""
APPLY=false
SKIP_BUILD=false
DO_DELETE=false
SITE_HOST="${SITE_HOST:-}"
SITE_USER="${SITE_USER:-root}"
SITE_DIR_OVERRIDE="${SITE_DIR:-}"

for arg in "$@"; do
    case "$arg" in
        --site=*)      SITE="${arg#*=}" ;;
        --apply)       APPLY=true ;;
        --skip-build)  SKIP_BUILD=true ;;
        --delete)      DO_DELETE=true ;;
        --host=*)      SITE_HOST="${arg#*=}" ;;
        --user=*)      SITE_USER="${arg#*=}" ;;
        --dir=*)       SITE_DIR_OVERRIDE="${arg#*=}" ;;
        -h|--help)
            sed -n '1,30p' "${BASH_SOURCE[0]}"
            exit 0
            ;;
        *)
            echo "警告：忽略未知参数 $arg"
            ;;
    esac
done

# ---- 站点解析 ----
case "$SITE" in
    test)
        SITE_HOST="${SITE_HOST:-test.luoteng.top}"
        SITE_DIR="${SITE_DIR_OVERRIDE:-/www/wwwroot/luoteng.top.test}"
        ;;
    prod)
        SITE_HOST="${SITE_HOST:-luoteng.top}"
        SITE_DIR="${SITE_DIR_OVERRIDE:-/www/wwwroot/luoteng.top}"
        ;;
    "")
        echo "错误：缺少 --site=test|prod（或用 SITE_HOST / SITE_DIR 环境变量指定目标）"
        exit 1
        ;;
    *)
        echo "错误：未知站点 '$SITE'（仅支持 test / prod）"
        exit 1
        ;;
esac
[ -n "$SITE_HOST" ] || { echo "错误：未解析出目标主机，请用 --host 指定"; exit 1; }

DIST_DIR="$REPO_ROOT/frontend/dist"
REMOTE="${SITE_USER}@${SITE_HOST}:${SITE_DIR}/frontend/dist/"

echo "==> 目标：${SITE_USER}@${SITE_HOST}:${SITE_DIR}/frontend/dist/"

# ---- 1. 构建 ----
if [ "$SKIP_BUILD" = true ]; then
    echo "==> [1/4] 跳过构建（--skip-build）"
    if [ ! -d "$DIST_DIR" ]; then
        echo "错误：$DIST_DIR 不存在，无法跳过构建，请先执行一次完整构建"
        exit 1
    fi
else
    echo "==> [1/4] 本地构建前端（npm install + npm run build）"
    cd "$REPO_ROOT/frontend"
    if [ ! -d node_modules ]; then
        npm install --no-audit --no-fund
    else
        # 依赖已在本地，仅在 package.json / lock 有变动时才需要重装
        echo "    node_modules 已存在，跳过 npm install（依赖有变动时请先手动 npm install）"
    fi
    npm run build
fi

if [ ! -f "$DIST_DIR/index.html" ]; then
    echo "错误：构建后未找到 $DIST_DIR/index.html，构建可能失败"
    exit 1
fi
echo "    产物文件数：$(find "$DIST_DIR" -type f | wc -l)"

# ---- 2. 生成构建标记（便于线上核对版本） ----
cd "$REPO_ROOT"
if git rev-parse --git-dir >/dev/null 2>&1; then
    COMMIT="$(git log -1 --format='%h %s' 2>/dev/null || echo 'unknown')"
    BUILD_TIME="$(date '+%Y-%m-%d %H:%M:%S')"
    printf '%s\n%s\n' "$BUILD_TIME" "$COMMIT" > "$DIST_DIR/.build-info"
    echo "==> [2/4] 写入构建标记 .build-info：$COMMIT"
else
    echo "==> [2/4] 非 git 目录，跳过构建标记"
fi

# ---- 3. 上传 ----
RSYNC_OPTS=(-az --human-readable --omit-dir-times)
[ "$DO_DELETE" = true ] && RSYNC_OPTS+=(--delete)
[ "$APPLY" != true ] && RSYNC_OPTS+=(--dry-run)

echo "==> [3/4] 上传 dist（$([ "$APPLY" = true ] && echo 实际执行 || echo '干跑预览'))"
if ! command -v rsync >/dev/null 2>&1; then
    echo "错误：本地未找到 rsync。"
    echo "      Windows 请在 Git Bash 中执行；或改用 tar + scp 方式手动上传："
    echo "      tar -C frontend -czf dist.tar.gz dist && scp dist.tar.gz ${SITE_USER}@${SITE_HOST}:/tmp/ && \\"
    echo "      ssh ${SITE_USER}@${SITE_HOST} 'tar -xzf /tmp/dist.tar.gz -C ${SITE_DIR}/frontend && rm -f /tmp/dist.tar.gz'"
    exit 1
fi
rsync "${RSYNC_OPTS[@]}" "$DIST_DIR/" "$REMOTE"

# ---- 4. 收尾：属主与权限 ----
if [ "$APPLY" = true ]; then
    echo "==> [4/4] 修复远端属主与权限（www:www）"
    # shellcheck disable=SC2029
    ssh "${SITE_USER}@${SITE_HOST}" \
        "chown -R www:www '${SITE_DIR}/frontend/dist' && chmod -R u+rwX,go+rX '${SITE_DIR}/frontend/dist'"
    echo ""
    echo "✅ 前端发布完成"
    echo "   提示：dist 不入库，无需 git commit；如需回滚请重新构建对应提交并再次发布。"
else
    echo "==> [4/4] 干跑结束（未做任何远端改动）"
    echo ""
    echo "确认无误后加 --apply 实际上传。"
fi
