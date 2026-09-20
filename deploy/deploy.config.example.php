<?php
/**
 * Gitee Webhook 自动部署 —— 配置文件模板
 *
 * 使用方法：
 *   1. 复制本文件为 deploy.config.php：cp deploy.config.example.php deploy.config.php
 *   2. 修改 secret 为强随机字符串（Gitee Webhook 中填同一个值）
 *   3. 确认 target_dir 指向目标站点目录
 *
 * 注意：deploy.config.php 已被 .gitignore 忽略，不会提交到仓库。
 *
 * 测试 / 生产两套配置参考：
 *   测试环境：target_dir=/www/wwwroot/luoteng.top.test，safe_pull=false（强同步）
 *   生产环境：target_dir=/www/wwwroot/luoteng.top，   safe_pull=true （安全 pull，禁止 reset/clean）
 */

return [
    // Webhook 密钥：Gitee → 仓库 → 管理 → WebHooks → 密码
    // 建议用以下命令生成：php -r "echo bin2hex(random_bytes(32));"
    'secret' => '请修改为强随机字符串',

    // 目标站点目录（测试环境），webhook 触发后在此目录执行 git pull
    'target_dir' => '/www/wwwroot/luoteng.top.test',

    // 监听的分支
    'branch' => 'master',

    // 部署日志文件（确保目录可写，如 /www/wwwroot/luoteng.top.test/logs/）
    // 注意：宝塔站点默认有 open_basedir 限制（仅允许站点目录与 /tmp/），
    //       日志与队列标记请放在站点目录内（如 logs/），否则 webhook 无法写入。
    'log_file' => '/www/wwwroot/luoteng.top.test/logs/webhook.log',

    // PHP 二进制路径（用于 composer / 可选脚本）
    // 宝塔 PHP 8.2 完整路径；找不到时回退到 PATH 中的 php
    'php_bin' => '/www/server/php/82/bin/php',

    // 部署完成后是否自动执行 composer install（vendor/ 被 git 忽略时需要）
    'run_composer' => true,

    // 部署完成后是否在服务器上构建前端（npm install + npm run build）
    //
    // 默认 false（强烈建议保持关闭）：
    //   frontend/dist 已改为「本地构建产物、不入库」。正确做法是在本地执行
    //   `bash deploy/publish-frontend.sh`（或手动 npm run build + 上传 dist），
    //   服务器只负责 git 同步，不承担构建。
    //   本项目服务器为 2C2G，element-plus / echarts / sass / vite 的
    //   npm install + vite build 峰值内存可达 1.5G+，极易触发 OOM 或长时间无响应，
    //   把 PHP/MySQL/WebSocket 一起拖垮。
    //
    // 仅在临时排障、且服务器配置足够时才改为 true（会启用 deploy.sh --frontend）。
    'run_frontend_build' => false,

    // 部署完成后是否重启麻将 WebSocket 服务（ws/ 代码变更时需要）
    'restart_ws' => false,

    // 部署模式（重要）：
    //   false = 强同步（测试环境）：git reset --hard + git clean，丢弃本地改动，仅限测试！
    //   true  = 安全 pull（生产环境）：git merge --ff-only，不 reset / 不 clean，
    //           本地有未提交改动或分支分叉时自动失败中止，绝不覆盖线上文件。
    'safe_pull' => false,

    // Server酱 SendKey（可选）：填了之后部署成功/失败会推送到微信。
    // 申请：https://sct.ftqq.com/ 扫码登录后复制 SendKey；留空则不发通知。
    // 免费额度每天 5 条，部署通知够用。
    'serverchan_key' => '',
];
