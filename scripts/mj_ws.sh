#!/usr/bin/env bash
# ============================================================
# 麻将 WebSocket 服务管理脚本
# 封装 Workerman 的 start/stop/restart/reload/status 命令，
# 统一使用宝塔 PHP 8.2（带 pcntl/posix 扩展，Workerman 必需）。
#
# 用法：
#   bash scripts/mj_ws.sh start     前台启动（调试用）
#   bash scripts/mj_ws.sh start -d  后台守护启动（生产用）
#   bash scripts/mj_ws.sh stop      停止
#   bash scripts/mj_ws.sh restart   重启
#   bash scripts/mj_ws.sh status    查看状态
#   bash scripts/mj_ws.sh reload    平滑重启（见下方警告）
# ============================================================

# 宝塔 PHP 8.2 完整路径（Workerman 依赖 pcntl/posix，系统 php 8.3 可能缺失）
PHP_BIN="/www/server/php/82/bin/php"
# 若不存在则回退到系统 php
[ -x "$PHP_BIN" ] || PHP_BIN="php"

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SERVER="$SCRIPT_DIR/../ws/server.php"

# 检查 server.php 是否存在
if [ ! -f "$SERVER" ]; then
    echo "错误：找不到 $SERVER"
    exit 1
fi

# 检查 pcntl 扩展（Workerman 运行必需）
if ! "$PHP_BIN" -m | grep -qi pcntl; then
    echo "警告：当前 PHP 未加载 pcntl 扩展，Workerman 无法运行。"
    echo "请确认使用宝塔 PHP 8.2 完整路径：$PHP_BIN"
    echo "可用版本：ls /www/server/php/"
fi

cd "$SCRIPT_DIR/../ws" || exit 1

case "${1:-}" in
    start)
        echo "启动 WebSocket 服务（daemon 后台模式）..."
        exec "$PHP_BIN" "$SERVER" start -d
        ;;
    start-fg)
        echo "前台启动 WebSocket 服务（Ctrl+C 停止，调试用）..."
        exec "$PHP_BIN" "$SERVER" start
        ;;
    stop)
        echo "停止 WebSocket 服务..."
        exec "$PHP_BIN" "$SERVER" stop
        ;;
    restart)
        echo "重启 WebSocket 服务..."
        exec "$PHP_BIN" "$SERVER" restart -d
        ;;
    reload)
        echo "平滑重启 WebSocket 服务..."
        echo ""
        echo "!!! 警告 !!!"
        echo "本服务为单进程（count=1），内存中的房间/连接状态会在 reload 时丢失。"
        echo "进行中的牌局会短暂断线，玩家重连后从数据库恢复房间，但牌桌实时状态可能重置。"
        echo "若非必要，建议使用 restart 并提前通知在线玩家。"
        echo ""
        exec "$PHP_BIN" "$SERVER" reload
        ;;
    status)
        exec "$PHP_BIN" "$SERVER" status
        ;;
    *)
        echo "用法：bash scripts/mj_ws.sh {start|start-fg|stop|restart|reload|status}"
        echo ""
        echo "  start     后台守护启动（生产推荐）"
        echo "  start-fg  前台启动（调试）"
        echo "  stop      停止服务"
        echo "  restart   重启服务"
        echo "  reload    平滑重启（会丢失内存状态，谨慎）"
        echo "  status    查看运行状态"
        exit 1
        ;;
esac
