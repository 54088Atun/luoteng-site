<?php
/**
 * visit_logs 数据库迁移执行器（PHP 直连业务库，不依赖 phpMyAdmin / mysql 客户端）
 *
 * 用法（在站点根目录执行）：
 *   php scripts/visit_logs_migrate.php            # 预览：只显示将要执行的动作，不改任何数据
 *   php scripts/visit_logs_migrate.php --check    # 只做迁移后核验
 *   php scripts/visit_logs_migrate.php --yes      # 正式执行迁移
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
$doExecute = false;
$doCheck   = false;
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
            echo "用法: php scripts/visit_logs_migrate.php [--yes] [--check]\n";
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
 * visit_logs 建表语句（与 sql/add_visit_logs.sql 保持一致）。
 * 内联在 PHP 里执行，SQL 文件仅供人工查阅。
 */
const VISIT_LOGS_DDL = <<<'SQL'
CREATE TABLE IF NOT EXISTS `visit_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL DEFAULT 0 COMMENT '关联 users.id，0=陌生人（未登录）',
  `visitor_key` char(32) DEFAULT NULL COMMENT '匿名访客本地标识（32位十六进制）',
  `ip` varchar(45) NOT NULL DEFAULT '' COMMENT '客户端 IP',
  `user_agent` varchar(255) NOT NULL DEFAULT '' COMMENT '浏览器 UA（已截断）',
  `page_name` varchar(100) NOT NULL DEFAULT '' COMMENT '页面名称',
  `page_url` varchar(255) NOT NULL DEFAULT '' COMMENT '页面路径',
  `referer` varchar(255) NOT NULL DEFAULT '' COMMENT '来源页（站外来源或站内上一页）',
  `visited_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '访问时间',
  PRIMARY KEY (`id`),
  KEY `idx_user_visited` (`user_id`,`visited_at`),
  KEY `idx_visitor_visited` (`visitor_key`,`visited_at`),
  KEY `idx_ip` (`ip`),
  KEY `idx_visited` (`visited_at`),
  KEY `idx_page_url` (`page_url`(64))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='网站访问日志（含未登录陌生人）'
SQL;

function line(string $s = ''): void { echo $s, "\n"; }
function hr(): void { line(str_repeat('-', 72)); }
function step(string $tag, string $msg): void { line(sprintf('  %s %s', $tag, $msg)); }

line(str_repeat('=', 72));
line('visit_logs · 网站访问日志表迁移');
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
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'visit_logs'"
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
    step($exists ? '✅' : '❌', 'visit_logs 表    ' . ($exists ? '已创建' : '不存在'));
    if (!$exists) {
        line();
        line('   表尚未创建，请执行：php scripts/visit_logs_migrate.php --yes');
        return;
    }

    $cols = $pdo->query(
        "SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, IFNULL(COLUMN_DEFAULT, 'NULL') AS def
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'visit_logs'
         ORDER BY ORDINAL_POSITION"
    )->fetchAll();
    line();
    line('列清单（' . count($cols) . ' 列）：');
    hr();
    foreach ($cols as $c) {
        printf("  %-20s %-28s 可空=%-3s 默认=%s\n",
            $c['COLUMN_NAME'], $c['COLUMN_TYPE'], $c['IS_NULLABLE'], $c['def']);
    }

    $idx = $pdo->query(
        "SELECT INDEX_NAME, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS cols
         FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'visit_logs'
         GROUP BY INDEX_NAME ORDER BY INDEX_NAME"
    )->fetchAll();
    line();
    line('索引清单（' . count($idx) . ' 个）：');
    hr();
    foreach ($idx as $i) {
        printf("  %-22s (%s)\n", $i['INDEX_NAME'], $i['cols']);
    }

    $cnt = (int)$pdo->query('SELECT COUNT(*) FROM visit_logs')->fetchColumn();
    $anon = (int)$pdo->query('SELECT COUNT(*) FROM visit_logs WHERE user_id = 0')->fetchColumn();
    line();
    line('已有记录数 : ' . $cnt . '（其中陌生人 ' . $anon . ' 条）');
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
    step('⏭', '[1/1] visit_logs 表已存在，跳过');
} else {
    step('➕', '[1/1] 创建 visit_logs 表（含 idx_user_visited/idx_visitor_visited/idx_ip/idx_visited/idx_page_url）');
}
line();

// ---------- 预览模式：到此为止 ----------
if (!$doExecute) {
    if ($exists) {
        line('✅ 表已存在，无需执行任何变更。');
        line('   如需查看核验报告：php scripts/visit_logs_migrate.php --check');
    } else {
        line('预览完成：共 1 项变更待执行。');
        line();
        line('将要执行的 SQL：');
        foreach (explode("\n", VISIT_LOGS_DDL) as $l) {
            line('      ' . $l);
        }
        line();
        line('确认无误后执行：php scripts/visit_logs_migrate.php --yes');
    }
    line();
    exit(0);
}

// ---------- 正式执行 ----------
line('开始执行迁移…');
line();
$failed = 0;
if ($exists) {
    step('⏭', 'visit_logs 表已存在，跳过');
} else {
    try {
        $pdo->exec(VISIT_LOGS_DDL);
        step('✅', '创建 visit_logs 表');
    } catch (Throwable $e) {
        $failed++;
        step('❌', '创建 visit_logs 表 —— ' . $e->getMessage());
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
line('  1. 前台随便访问几个页面（含退出登录后的陌生访问），确认 visit_logs 出现记录');
line('  2. 后台「访问日志管理」查看列表、按访客类型/IP/页面/日期筛选');
line('  3. 历史记录清理：后台「访问日志管理」→ 清理，或调用 POST api/admin/visit_logs.php action=purge');
line(str_repeat('=', 72));

exit($failed > 0 ? 1 : 0);
