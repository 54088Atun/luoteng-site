<?php
/**
 * M2 · 重复邮箱排查与处理
 *
 * 背景：
 *   users 表要加 uk_email 唯一索引，但同一邮箱只允许出现一次。
 *   若存在重复邮箱，加索引会失败，且这些账号的「忘记密码」会命中多条记录。
 *
 * 用法：
 *   1) 只查看（默认，不做任何修改）：
 *        php scripts/m2_fix_dup_email.php
 *
 *   2) 先预览将要执行的修改（dry-run，不写库）：
 *        php scripts/m2_fix_dup_email.php --fix-keep=3
 *
 *   3) 确认后真正执行（把 ID=3 之外的账号邮箱置为 NULL）：
 *        php scripts/m2_fix_dup_email.php --fix-keep=3 --yes
 *
 * 说明：
 *   - --fix-keep=<id>  保留该账号的邮箱，同组的其他账号邮箱置为 NULL
 *                      （这些账号之后走「登录后引导绑定邮箱」流程重新绑定）
 *   - 置为 NULL 而非空字符串，避免唯一索引下 '' 只能存在一行的冲突
 *   - 本脚本不涉及 email_verified 字段（该字段由 add_email_auth.sql 创建）
 */

if (PHP_SAPI !== 'cli') {
    exit("本脚本仅允许命令行执行\n");
}

require_once __DIR__ . '/../config.php';
error_reporting(E_ALL);
ini_set('display_errors', '1');

/**
 * UTF-8 安全截断（不依赖 mbstring 扩展）
 *
 * 背景：部分服务器 CLI 版 PHP 未启用 mbstring，直接调用 mb_substr 会
 * 抛 "Call to undefined function mb_substr()" 致命错误。
 * 此处优先用 mb_substr，缺失则回退到 PCRE（PHP 默认编译带 UTF-8 支持）。
 */
function u_cut(string $s, int $len): string {
    if (function_exists('mb_substr')) {
        return mb_substr($s, 0, $len);
    }
    if (preg_match('/^.{0,' . $len . '}/us', $s, $m)) {
        return $m[0];
    }
    return substr($s, 0, $len * 3); // 极端回退：按字节粗切，仅用于终端展示
}

/** 按显示宽度补空格（中文算 2 列），保证终端表格对齐 */
function u_pad(string $s, int $cols): string {
    $width = 0;
    $chars = preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    foreach ($chars as $ch) {
        $width += (strlen($ch) > 1) ? 2 : 1;
    }
    return $s . str_repeat(' ', max(0, $cols - $width));
}

// ---------- 解析参数 ----------
$keepId = 0;
$confirmed = false;
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--fix-keep=(\d+)$/', $arg, $m)) {
        $keepId = (int)$m[1];
    } elseif ($arg === '--yes') {
        $confirmed = true;
    } elseif ($arg === '--help' || $arg === '-h') {
        echo "用法：\n";
        echo "  php scripts/m2_fix_dup_email.php                  # 只查看\n";
        echo "  php scripts/m2_fix_dup_email.php --fix-keep=<id>          # 预览修改\n";
        echo "  php scripts/m2_fix_dup_email.php --fix-keep=<id> --yes    # 确认执行\n";
        exit(0);
    }
}

$pdo = db();

echo str_repeat('=', 72), "\n";
echo "M2 · 重复邮箱排查\n";
echo str_repeat('=', 72), "\n\n";

// ---------- 1. 全部账号一览（便于挑选保留哪个） ----------
echo str_repeat('-', 76), "\n";
echo "[1] 全部账号一览\n";
echo str_repeat('-', 76), "\n";
echo u_pad('ID', 6), u_pad('用户名', 18), u_pad('昵称', 18),
     u_pad('角色', 14), u_pad('注册时间', 21), "最后登录\n";
$users = $pdo->query(
    "SELECT id, username, nickname, role, email, created_at, last_login
     FROM users ORDER BY id"
)->fetchAll(PDO::FETCH_ASSOC);
foreach ($users as $u) {
    echo u_pad((string)$u['id'], 6),
         u_pad(u_cut((string)$u['username'], 16), 18),
         u_pad(u_cut((string)$u['nickname'], 16), 18),
         u_pad((string)($u['role'] ?? '-'), 14),
         u_pad(substr((string)$u['created_at'], 0, 19), 21),
         substr((string)($u['last_login'] ?? '-'), 0, 19), "\n";
}

// ---------- 2. 邮箱归属一览 ----------
echo "\n", str_repeat('-', 72), "\n";
echo "[2] 邮箱归属\n";
echo str_repeat('-', 72), "\n";
foreach ($users as $u) {
    $em = $u['email'];
    $show = ($em === null) ? '(NULL —— 未绑定)' : "'" . $em . "'";
    printf("  ID %-4s → %s\n", $u['id'], $show);
}

// ---------- 3. 重复邮箱分组 ----------
echo "\n", str_repeat('-', 72), "\n";
echo "[3] 重复邮箱分组\n";
echo str_repeat('-', 72), "\n";
$dups = $pdo->query(
    "SELECT email, COUNT(*) AS c FROM users
     WHERE email IS NOT NULL AND email <> ''
     GROUP BY email HAVING c > 1
     ORDER BY c DESC"
)->fetchAll(PDO::FETCH_ASSOC);

if (!$dups) {
    echo "  ✅ 无重复邮箱，可安全执行 add_email_auth.sql 的第 5 步加唯一索引\n";
    echo "\n", str_repeat('=', 72), "\n";
    echo "无需处理，直接执行 sql/add_email_auth.sql 即可。\n";
    echo str_repeat('=', 72), "\n";
    exit(0);
}

foreach ($dups as $d) {
    printf("\n  ⚠️ 邮箱 %s 被 %d 个账号共用：\n", $d['email'], $d['c']);
    $stmt = $pdo->prepare(
        "SELECT id, username, nickname, role, created_at, last_login
         FROM users WHERE email = ? ORDER BY id"
    );
    $stmt->execute([$d['email']]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        echo '       ID ', u_pad((string)$r['id'], 6),
             '@', u_pad(u_cut((string)$r['username'], 16), 18),
             u_pad(u_cut((string)$r['nickname'], 16), 18),
             'role=', u_pad((string)($r['role'] ?? '-'), 12),
             '注册=', u_pad(substr((string)$r['created_at'], 0, 10), 13),
             '末次登录=', substr((string)($r['last_login'] ?? '从未'), 0, 19), "\n";
    }
}

// ---------- 4. 执行处理 ----------
if ($keepId <= 0) {
    echo "\n", str_repeat('=', 72), "\n";
    echo "请从上面选定要保留邮箱的账号 ID，然后：\n";
    echo "  预览：php scripts/m2_fix_dup_email.php --fix-keep=<ID>\n";
    echo "  执行：php scripts/m2_fix_dup_email.php --fix-keep=<ID> --yes\n";
    echo "\n建议保留「你自己常用、最后登录时间最近」的那个账号。\n";
    echo "其余账号邮箱置为 NULL，之后登录时会被引导重新绑定邮箱。\n";
    echo str_repeat('=', 72), "\n";
    exit(0);
}

// 校验 keepId 存在且其邮箱确实重复
$stmt = $pdo->prepare("SELECT id, username, email FROM users WHERE id = ?");
$stmt->execute([$keepId]);
$keepUser = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$keepUser) {
    echo "\n❌ 账号 ID={$keepId} 不存在\n";
    exit(1);
}
if ($keepUser['email'] === null || $keepUser['email'] === '') {
    echo "\n❌ 账号 ID={$keepId} 的邮箱为空，无法作为保留对象\n";
    exit(1);
}

$stmt = $pdo->prepare(
    "SELECT id, username FROM users
     WHERE email = ? AND id <> ?"
);
$stmt->execute([$keepUser['email'], $keepId]);
$others = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "\n", str_repeat('-', 72), "\n";
echo "[4] 处理方案\n";
echo str_repeat('-', 72), "\n";
printf("  保留  ID %s (@%s) → %s\n", $keepUser['id'], $keepUser['username'], $keepUser['email']);
if (!$others) {
    echo "  同组无其他账号，无需修改\n";
    exit(0);
}
foreach ($others as $o) {
    printf("  置空  ID %s (@%s) → email = NULL\n", $o['id'], $o['username']);
}

if (!$confirmed) {
    echo "\n  ℹ️ 当前为预览模式，未修改任何数据。\n";
    echo "  确认无误后加 --yes 执行：\n";
    echo "    php scripts/m2_fix_dup_email.php --fix-keep={$keepId} --yes\n";
    exit(0);
}

// 真正执行
$pdo->beginTransaction();
try {
    $upd = $pdo->prepare("UPDATE users SET email = NULL WHERE email = ? AND id <> ?");
    $upd->execute([$keepUser['email'], $keepId]);
    $affected = $upd->rowCount();
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    echo "\n❌ 执行失败，已回滚：", $e->getMessage(), "\n";
    exit(1);
}

echo "\n  ✅ 已处理 {$affected} 个账号，邮箱置为 NULL\n";

// 复查
$left = $pdo->query(
    "SELECT COUNT(*) FROM (
        SELECT email FROM users
        WHERE email IS NOT NULL AND email <> ''
        GROUP BY email HAVING COUNT(*) > 1
     ) AS d"
)->fetchColumn();

echo "\n", str_repeat('-', 72), "\n";
echo "[5] 复查结果\n";
echo str_repeat('-', 72), "\n";
echo ((int)$left === 0)
    ? "  ✅ 重复邮箱已清零，可执行 sql/add_email_auth.sql\n"
    : "  ⚠️ 仍有 {$left} 组重复邮箱，请再次排查\n";

echo "\n", str_repeat('=', 72), "\n";
echo "下一步：执行 sql/add_email_auth.sql 完成迁移\n";
echo str_repeat('=', 72), "\n";
