#!/bin/bash
# 日志轮转脚本（Linux 入口）
# 使用方式：chmod +x /www/wwwroot/luoteng.top/scripts/rotate_logs.sh
# cron 示例：0 3 * * * /www/wwwroot/luoteng.top/scripts/rotate_logs.sh >/dev/null 2>&1

php /www/wwwroot/luoteng.top/scripts/rotate_logs.php
