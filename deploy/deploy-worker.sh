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
#      - safe_pull=false 时默认强同步（测试环境）
#   5. 完成后删除标记文件
# ============================================================
set -uo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
CONFIG_FILE="$SCRIPT_DIR/deploy.config.php"

# 从 deploy.config.php 读取配置项
read_config() {
    php -r '$c = require $argv[1]; echo $c[$argv[2]] ?? "";' "$CONFIG_FILE" "$1" 2>/dev/null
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
RESTART_WS="$(read_marker restart_ws)"
SAFE_PULL="$(read_marker safe_pull)"

[ -n "$TARGET_DIR" ] || exit 0

# 防并发锁：同一时刻只允许一个 worker 执行部署
exec 9>"$MARKER.lock"
flock -n 9 || exit 0

# 组装可选参数
EXTRA_ARGS=()
[ "$RUN_COMPOSER" = "1" ] && EXTRA_ARGS+=(--composer)
[ "$RESTART_WS" = "1" ] && EXTRA_ARGS+=(--restart-ws)
[ "$SAFE_PULL" = "1" ] && EXTRA_ARGS+=(--no-reset)

{
    echo ""
    MODE_LABEL="强同步(reset)"
    [ "$SAFE_PULL" = "1" ] && MODE_LABEL="安全pull(--no-reset)"
    echo "=== [$(date '+%Y-%m-%d %H:%M:%S')] 队列部署开始: $TARGET_DIR @ $BRANCH [$MODE_LABEL] ==="
    bash "$SCRIPT_DIR/deploy.sh" "$TARGET_DIR" "$BRANCH" "$PHP_BIN" "${EXTRA_ARGS[@]}"
    echo "=== [$(date '+%Y-%m-%d %H:%M:%S')] 队列部署结束 ==="
    echo "======================================================================"
} >> "$LOG_FILE" 2>&1

rm -f "$MARKER" "$MARKER.lock"
exit 0
