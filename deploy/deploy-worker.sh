#!/usr/bin/env bash
# ============================================================
# Webhook 部署 worker（配合 webhook.php 的队列标记机制）
#
# 背景：宝塔 php-fpm 默认禁用 proc_open/shell_exec 等函数，
#       webhook.php 无法直接执行 deploy.sh，故改为写标记文件
#       （pending-deploy.json），由本脚本消费。
#
# 使用：添加到计划任务，每 30 秒执行一次（root）：
#   * * * * * bash <站点目录>/deploy/deploy-worker.sh >/dev/null 2>&1
#   * * * * * sleep 30; bash <站点目录>/deploy/deploy-worker.sh >/dev/null 2>&1
#
# 行为：
#   1. 检查标记文件存在性，不存在直接退出（无操作）
#   2. 读取标记中的 target_dir / branch / php_bin / safe_pull / 可选参数
#   3. flock 防并发（避免 30 秒间隔与长任务重叠）
#   4. 执行 deploy.sh 并把输出追加到 webhook 日志
#      - safe_pull=true 时透传 --no-reset（生产安全 pull，不 reset / 不 clean）
#      - safe_pull=false 时默认强同步（非生产环境）
#   5. 若配置了 serverchan_key（Server酱），部署结果推送到微信
#   6. 完成后删除标记文件
# ============================================================
set -uo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
CONFIG_FILE="$SCRIPT_DIR/deploy.config.php"

# 从 deploy.config.php 读取配置项
read_config() {
    php -r '$c = require $argv[1]; echo $c[$argv[2]] ?? "";' "$CONFIG_FILE" "$1" 2>/dev/null
}

# Server酱 SendKey（可选）：留空则部署结果不推送通知
SERVERCHAN_KEY="$(read_config serverchan_key)"

# 发送 Server酱 推送（微信）；key 为空时静默跳过，不影响部署流程
# 优先级：curl → wget → php 兜底
notify() {
    local title="$1" desp="$2"
    [ -z "$SERVERCHAN_KEY" ] && return 0
    local api_url="https://sctapi.ftqq.com/${SERVERCHAN_KEY}.send"
    if command -v curl >/dev/null 2>&1; then
        curl -s -m 10 -X POST "$api_url" \
            --data-urlencode "title=${title}" \
            --data-urlencode "desp=${desp}" >/dev/null 2>&1
    elif command -v wget >/dev/null 2>&1; then
        wget -q -T 10 --post-data "title=$(printf '%s' "$title" | sed 's/&/%26/g;s/ /%20/g')&desp=$(printf '%s' "$desp" | sed 's/&/%26/g;s/ /%20/g;s/</%3C/g;s/>/%3E/g')" "$api_url" >/dev/null 2>&1
    else
        "${PHP_BIN:-php}" -r '
            $k=$argv[1];$u=$argv[2];$d=$argv[3];
            $ctx=stream_context_create(["http"=>["method"=>"POST","header"=>"Content-Type: application/x-www-form-urlencoded","content"=>http_build_query(["title"=>$u,"desp"=>$d])]]);
            @file_get_contents("https://sctapi.ftqq.com/{$k}.send",false,$ctx);
        ' "$SERVERCHAN_KEY" "$title" "$desp" >/dev/null 2>&1
    fi
}

LOG_FILE="$(read_config log_file)"
LOG_FILE="${LOG_FILE:-/www/wwwroot/deploy-logs/webhook.log}"
LOG_DIR="$(dirname "$LOG_FILE")"
MARKER="$LOG_DIR/pending-deploy.json"

# 无标记直接退出（每 30 秒一次的空转开销可忽略）
[ -f "$MARKER" ] || exit 0

# 读取标记内容
read_marker() {
    php -r '$m = json_decode(file_get_contents($argv[1]), true); echo $m[$argv[2]] ?? "";' "$MARKER" "$1" 2>/dev/null
}

TARGET_DIR="$(read_marker target_dir)"
BRANCH="$(read_marker branch)"
BRANCH="${BRANCH:-master}"
PHP_BIN="$(read_marker php_bin)"
RUN_COMPOSER="$(read_marker run_composer)"
RUN_FRONTEND_BUILD="$(read_marker run_frontend_build)"
RESTART_WS="$(read_marker restart_ws)"
SAFE_PULL="$(read_marker safe_pull)"

[ -n "$TARGET_DIR" ] || exit 0

# 防并发锁：同一时刻只允许一个 worker 执行部署
exec 9>"$MARKER.lock"
flock -n 9 || exit 0

# 组装可选参数
EXTRA_ARGS=()
[ "$RUN_COMPOSER" = "1" ] && EXTRA_ARGS+=(--composer)
[ "$RUN_FRONTEND_BUILD" = "1" ] && EXTRA_ARGS+=(--frontend)
[ "$RESTART_WS" = "1" ] && EXTRA_ARGS+=(--restart-ws)
[ "$SAFE_PULL" = "1" ] && EXTRA_ARGS+=(--no-reset)

DEPLOY_START="$(date '+%Y-%m-%d %H:%M:%S')"
{
    echo ""
    MODE_LABEL="强同步(reset)"
    [ "$SAFE_PULL" = "1" ] && MODE_LABEL="安全pull(--no-reset)"
    echo "=== [$DEPLOY_START] 队列部署开始: $TARGET_DIR @ $BRANCH [$MODE_LABEL] ==="
} >> "$LOG_FILE" 2>&1

# 执行部署并捕获输出（同时写日志），供 Server酱 推送使用
DEPLOY_OUTPUT="$(bash "$SCRIPT_DIR/deploy.sh" "$TARGET_DIR" "$BRANCH" "$PHP_BIN" "${EXTRA_ARGS[@]}" 2>&1)"
DEPLOY_RC=$?

{
    echo "$DEPLOY_OUTPUT"
    echo "=== [$(date '+%Y-%m-%d %H:%M:%S')] 队列部署结束 (rc=$DEPLOY_RC) ==="
    echo "======================================================================"
} >> "$LOG_FILE" 2>&1

# ---- Server酱 推送（可选）----
if [ -n "$SERVERCHAN_KEY" ]; then
    COMMIT_SHORT="$(read_marker commit)"
    CUR_HEAD="$(cd "$TARGET_DIR" && git log -1 --oneline 2>/dev/null || echo 'n/a')"
    if [ "$DEPLOY_RC" -eq 0 ]; then
        NT_TITLE="✅ 部署成功 ${MODE_LABEL}: ${TARGET_DIR##*/}"
        NT_DESP="### 部署结果：成功\n\n- **目录**: ${TARGET_DIR}\n- **分支**: ${BRANCH}\n- **模式**: ${MODE_LABEL}\n- **提交**: ${COMMIT_SHORT}\n- **当前HEAD**: ${CUR_HEAD}\n- **开始时间**: ${DEPLOY_START}\n\n\`\`\`text\n$(echo "$DEPLOY_OUTPUT" | tail -n 20)\n\`\`\`"
    else
        NT_TITLE="❌ 部署失败 ${MODE_LABEL}: ${TARGET_DIR##*/}"
        NT_DESP="### 部署结果：失败（rc=${DEPLOY_RC}）\n\n- **目录**: ${TARGET_DIR}\n- **分支**: ${BRANCH}\n- **模式**: ${MODE_LABEL}\n- **提交**: ${COMMIT_SHORT}\n- **开始时间**: ${DEPLOY_START}\n\n> 安全模式遇到本地改动/分叉会失败中止，不会覆盖线上文件，请登录服务器检查。\n\n\`\`\`text\n$(echo "$DEPLOY_OUTPUT" | tail -n 30)\n\`\`\`"
    fi
    notify "$NT_TITLE" "$NT_DESP"
fi

rm -f "$MARKER" "$MARKER.lock"
exit "$DEPLOY_RC"
