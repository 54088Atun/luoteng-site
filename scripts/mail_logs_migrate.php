<?php
/**
 * mail_logs 数据库迁移执行器（PHP 直连业务库，不依赖 phpMyAdmin / mysql 客户端）
 *
 * 为什么需要这个脚本：
 *   sql/add_mail_logs.sql 走 phpMyAdmin 导入时，若左侧未先选中站点库，
 *   DATABASE() 会返回 information_schema，脚本里的核验语句会落到系统库。
 *   本脚本经 config/db_config.php 直连业务库执行，没有选库歧义。
 *
 * 用法（在站点根目录执行）：
 *   php scripts/mail_logs_migrate.php            # 预览：只显示将要执行的动作，不改任何数据
 *   php scripts/mail_logs_migrate.php --check    # 只做迁移后核验
 *   php scripts/mail_logs_migrate.php --yes      # 正式执行迁移
 *
 * 幂等：表已存在则跳过并提示；可重复执行不会中断。
 */

require_once __DIR__ . '/../config.php';

// config.php 内设了 error_reporting(0)，此处重新开启以便看到诊断信息
error_reporting(E_ALL);
ini_set('display_errors', '1');

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("本脚本仅允许 CLI 执行\n");
}

// ---------- 参数解析 ----------
$doExecute = false;   // 是否真正执行
$doCheck   = false;   // 只做核验
foreach (array_slice($argv, 1) as $arg) {
    switch ($arg) {
        case '--yes':
        case '-y':
            $doExecute = true;
            break;
        case '--check':
            $doCheck = true;
            break;
        case '--help':
        case '-h':
            echo "用法: php scripts/mail_logs_migrate.php [--yes] [--check]\n";
            echo "  （无参数）  = 预览模式，只显示将执行的动作\n";
            echo "  --yes       = 正式执行迁移\n";
            echo "  --check     = 只做迁移后核验\n";
            exit(0);
        default:
            echo "未知参数: {$arg}（用 --help 查看用法）\n";
            exit(1);
    }
}

/**
 * mail_logs 建表语句（与 sql/add_mail_logs.sql 保持一致）。
 * 内联在 PHP 里执行，SQL 文件仅供人工查阅。
 */
const MAIL_LOGS_DDL = <<<'SQL'
CREATE TABLE IF NOT EXISTS `mail_logs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL DEFAULT 0 COMMENT '关联 users.id，0=无关联',
  `email` varchar(100) NOT NULL DEFAULT '' COMMENT '收件邮箱',
  `purpose` varchar(20) NOT NULL DEFAULT 'other' COMMENT '邮件种类：verify/reset/test/notify/other',
  `subject` varchar(255) NOT NULL DEFAULT '' COMMENT '邮件主题',
  `status` varchar(16) NOT NULL DEFAULT 'pending' COMMENT '发送状态：pending/sent/failed',
  `error` varchar(500) NOT NULL DEFAULT '' COMMENT '失败原因（仅失败时）',
  `smtp_response` varchar(255) NOT NULL DEFAULT '' COMMENT 'SMTP 应答摘要（如 250 Data Ok: queued as ...）',
  `selector` char(32) DEFAULT NULL COMMENT '关联 email_tokens.selector，用于统计点击',
  `sent_at` datetime DEFAULT NULL COMMENT '发出时间（SMTP 接受）',
  `clicked_at` datetime DEFAULT NULL COMMENT '首次点击邮件链接时间',
  `click_count` int unsigned NOT NULL DEFAULT 0 COMMENT '链接点击次数',
  `last_click_result` varchar(16) NOT NULL DEFAULT '' COMMENT '最近一次点击结果：ok/used/expired/mismatch/not_found',
  `ip` varchar(45) NOT NULL DEFAULT '' COMMENT '触发发送的客户端 IP',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_email` (`email`),
  KEY `idx_user` (`user_id`),
  KEY `idx_purpose` (`purpose`),
  KEY `idx_status` (`status`),
  KEY `idx_selector` (`selector`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='邮件发送与点击追踪'
SQL;

function line(string $s = ''): void { echo $s, "\n"; }
function hr(): void { line(str_repeat('-', 72)); }
function step(string $tag, string $msg): void { line(sprintf('  %s %s', $tag, $msg)); }

line(str_repeat('=', 72));
line('mail_logs · 邮件去向追踪表迁移');
line(str_repeat('=', 72));
line('PHP 版本   : ' . PHP_VERSION);
line('配置主机   : ' . (defined('DB_HOST') ? DB_HOST : '(未定义)'));
line('配置库名   : ' . (defined('DB_NAME') ? DB_NAME : '(未定义)'));
line('执行模式   : ' . ($doCheck ? '仅核验' : ($doExecute ? '正式执行' : '预览（不改动任何数据）')));
line('执行时间   : ' . date('Y-m-d H:i:s'));
line();

// ---------- 连接数据库 ----------
try {
    $pdo = db();
} catch (Throwable $e) {
    line('❌ 数据库连接失败：' . $e->getMessage());
    line('   请检查 config/db_config.php 的库名与凭据。');
    exit(1);
}
line('数据库连接 : ✅ 成功');
try {
    $actualDb = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
    line('当前实际库 : ' . $actualDb);
    if (defined('DB_NAME') && $actualDb !== DB_NAME) {
        line('⚠️ 实际库名与配置不一致，请先确认后再继续。');
    }
} catch (Throwable $e) {
    line('⚠️ 无法读取当前库名：' . $e->getMessage());
}
line();

// ---------- 元信息读取辅助 ----------
$tableExists = function () use ($pdo): bool {
    $stmt = $pdo->query(
        "SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mail_logs'"
    );
    return (int)$stmt->fetchColumn() > 0;
};

// ---------- 迁移后核验 ----------
$runVerify = function () use ($pdo, $tableExists): void {
    line();
    line(str_repeat('=', 72));
    line('迁移结果核验');
    line(str_repeat('=', 72));

    $exists = $tableExists();
    step($exists ? '✅' : '❌', 'mail_logs 表    ' . ($exists ? '已创建' : '不存在'));
    if (!$exists) {
        line();
        line('   表尚未创建，请执行：php scripts/mail_logs_migrate.php --yes');
        return;
    }

    // 列清单
    $cols = $pdo->query(
        "SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, IFNULL(COLUMN_DEFAULT, 'NULL') AS def
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mail_logs'
         ORDER BY ORDINAL_POSITION"
    )->fetchAll();
    line();
    line('列清单（' . count($cols) . ' 列）：');
    hr();
    foreach ($cols as $c) {
        printf("  %-20s %-28s 可空=%-3s 默认=%s\n",
            $c['COLUMN_NAME'], $c['COLUMN_TYPE'], $c['IS_NULLABLE'], $c['def']);
    }

    // 索引清单
    $idx = $pdo->query(
        "SELECT INDEX_NAME, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS cols
         FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mail_logs'
         GROUP BY INDEX_NAME ORDER BY INDEX_NAME"
    )->fetchAll();
    line();
    line('索引清单（' . count($idx) . ' 个）：');
    hr();
    foreach ($idx as $i) {
        printf("  %-20s (%s)\n", $i['INDEX_NAME'], $i['cols']);
    }

    // 记录数
    $cnt = (int)$pdo->query('SELECT COUNT(*) FROM mail_logs')->fetchColumn();
    line();
    line('已有记录数 : ' . $cnt);
};

// ---------- --check：只核验 ----------
if ($doCheck) {
    $runVerify();
    line();
    exit(0);
}

// ---------- 规划动作 ----------
$exists = $tableExists();
line('迁移步骤：');
hr();
if ($exists) {
    step('⏭', '[1/1] mail_logs 表已存在，跳过');
} else {
    step('➕', '[1/1] 创建 mail_logs 表（含 idx_email/idx_user/idx_purpose/idx_status/idx_selector/idx_created）');
}
line();

// ---------- 预览模式：到此为止 ----------
if (!$doExecute) {
    if ($exists) {
        line('✅ 表已存在，无需执行任何变更。');
        line('   如需查看核验报告：php scripts/mail_logs_migrate.php --check');
    } else {
        line('预览完成：共 1 项变更待执行。');
        line();
        line('将要执行的 SQL：');
        foreach (explode("\n", MAIL_LOGS_DDL) as $l) {
            line('      ' . $l);
        }
        line();
        line('确认无误后执行：php scripts/mail_logs_migrate.php --yes');
    }
    line();
    exit(0);
}

// ---------- 正式执行 ----------
line('开始执行迁移…');
line();
$failed = 0;
if ($exists) {
    step('⏭', 'mail_logs 表已存在，跳过');
} else {
    try {
        $pdo->exec(MAIL_LOGS_DDL);
        step('✅', '创建 mail_logs 表');
    } catch (Throwable $e) {
        $failed++;
        step('❌', '创建 mail_logs 表 —— ' . $e->getMessage());
    }
}

line();
if ($failed > 0) {
    line('❌ 迁移结束，但有 ' . $failed . ' 个步骤失败，请把上面输出发给开发者排查。');
} else {
    line('✅ 迁移执行完毕。');
}

$runVerify();
line();
line(str_repeat('=', 72));
line('下一步：');
line('  1. 触发一次发信（邮箱验证 / 找回密码），确认 mail_logs 出现记录且 status=sent');
line('  2. 点击邮件链接，确认 click_count / last_click_result 被更新');
line('  3. 后台「邮件管理」查看列表、筛选与 CSV 导出');
line('  4. 历史记录清理：后台「邮件管理」→ 清理，或调用 POST api/admin/mail_logs.php action=purge');
line(str_repeat('=', 72));

exit($failed > 0 ? 1 : 0);
