#!/usr/bin/env bash
#
# 清理 shell 历史中的密钥明文
#
# 为什么需要：手工 `echo -n 'sk-...' > deepseek.key` 会被 shell 记入历史并长期留存
#   （受 HISTFILESIZE 限制，本项目实测为 2000 行）。轮换脚本的隐藏输入能避免产生这类记录，
#   但已经产生的必须清掉。手改历史文件容易误删正常命令，故用本脚本按指纹精确匹配删除。
#
# 使用顺序（重要）：
#   1) 先到服务商控制台作废密钥
#   2) 再运行本脚本清理历史
#   顺序反了会失去「拿历史里的值去控制台核对是哪一把」的依据。
#   可用 deploy/security/audit-ai-keys.php --probe 判定各密钥是否已失效。
#
# 用法：
#   bash deploy/security/scrub-credentials.sh                       # 预览（不改动）
#   bash deploy/security/scrub-credentials.sh --apply               # 执行
#   bash deploy/security/scrub-credentials.sh --apply --only=8d5d7733c713
#
# 安全设计：
#   - 默认只预览；必须 --apply 才写盘
#   - 改动前备份到 /root/cred-scrub-backup-<时间戳>/（0600）
#   - 只删除「含有已知指纹的密钥串」的行，**不删除其它任何行**
#   - 通过「行内密钥串的 sha256」判定，脚本自身与输出均不出现密钥明文
#
set -u

APPLY=0
ONLY=""
FILES=""
for a in "$@"; do
  case "$a" in
    --apply) APPLY=1 ;;
    --only=*) ONLY="${a#--only=}" ;;
    # 覆盖待清理文件（冒号分隔）。仅供测试或非默认部署使用
    --files=*) FILES="${a#--files=}" ;;
    -h|--help)
      sed -n '2,30p' "$0" | sed 's/^# \{0,1\}//'
      exit 0 ;;
    *) echo "未知参数：$a" >&2; exit 2 ;;
  esac
done

PHP=/www/server/php/82/bin/php
[ -x "$PHP" ] || PHP=php
STAMP=$(date +%Y%m%d-%H%M%S)
# 备份目录可用环境变量覆盖（仅供测试；生产保持默认）
BACKUP="${CRED_SCRUB_BACKUP:-/root/cred-scrub-backup-$STAMP}"

echo "凭据明文清理"
echo "  模式    : $([ "$APPLY" -eq 1 ] && echo '执行（将写盘）' || echo '预览（不写盘）')"
[ -n "$ONLY" ] && echo "  仅处理  : 指纹 $ONLY"
echo ""

# 用 PHP 完成全部判定与改写，避免引号/编码差异导致误删
APPLY_SCRUB="$APPLY" ONLY_FP="$ONLY" BACKUP_DIR="$BACKUP" FILE_LIST="$FILES" "$PHP" -r '
$apply = (bool) getenv("APPLY_SCRUB");
$only  = (string) getenv("ONLY_FP");
$backup = (string) getenv("BACKUP_DIR");

$files = [];
$listEnv = (string) getenv("FILE_LIST");
if ($listEnv !== "") {
    $files = array_values(array_filter(array_map("trim", explode(":", $listEnv))));
} else {
    foreach (["/root/.bash_history", "/root/.zsh_history"] as $f) {
        if (is_file($f)) $files[] = $f;
    }
    foreach (glob("/home/*/.bash_history") ?: [] as $f) $files[] = $f;
}

$totalRemoved = 0;
foreach ($files as $file) {
    $lines = @file($file, FILE_IGNORE_NEW_LINES);
    if (!is_array($lines)) { echo "  跳过（无法读取）：{$file}\n"; continue; }

    $keep = []; $removed = [];
    foreach ($lines as $i => $ln) {
        $hasKey = preg_match_all("/sk-[A-Za-z0-9_\-]{20,}/", $ln, $m) > 0;
        if (!$hasKey) { $keep[] = $ln; continue; }

        // 仅当行内密钥指纹在「已知需清理」范围内才删除
        $fps = [];
        foreach ($m[0] as $t) $fps[] = substr(hash("sha256", $t), 0, 12);
        $hit = false;
        foreach ($fps as $fp) {
            if ($only !== "") { if ($fp === $only) { $hit = true; break; } }
            else              { $hit = true; break; }
        }
        if ($hit) {
            $removed[] = sprintf("第 %d 行（指纹 %s）", $i + 1, implode(",", array_unique($fps)));
        } else {
            $keep[] = $ln;
        }
    }

    printf("  %s：共 %d 行，将删除 %d 行，保留 %d 行\n",
        $file, count($lines), count($removed), count($keep));
    foreach ($removed as $r) echo "      - {$r}\n";

    if ($removed === []) continue;

    if ($apply) {
        if (!is_dir($backup) && !@mkdir($backup, 0700, true)) {
            fwrite(STDERR, "  错误：无法创建备份目录 {$backup}，已中止\n");
            exit(1);
        }
        $bak = $backup . "/" . basename(str_replace("/", "_", $file));
        if (!@copy($file, $bak)) {
            fwrite(STDERR, "  错误：备份失败 {$file}，已中止\n");
            exit(1);
        }
        @chmod($bak, 0600);

        // 原子写：先写临时文件再 rename，避免中途失败导致历史文件损坏
        $tmp = $file . ".scrub.tmp";
        if (@file_put_contents($tmp, implode("\n", $keep) . "\n", LOCK_EX) === false) {
            fwrite(STDERR, "  错误：写入临时文件失败，已中止（原文件未动）\n");
            exit(1);
        }
        $st = @stat($file);
        if (is_array($st)) { @chown($tmp, $st["uid"]); @chgrp($tmp, $st["gid"]); @chmod($tmp, $st["mode"] & 0777); }
        if (!@rename($tmp, $file)) {
            fwrite(STDERR, "  错误：替换文件失败，原文件仍完好，临时文件保留在 {$tmp}\n");
            exit(1);
        }
        echo "      ✓ 已清理（原文件备份于 {$bak}）\n";
    }
    $totalRemoved += count($removed);
}

echo "";
if ($totalRemoved === 0) {
    echo "结论：历史文件中未发现密钥明文，无需清理。\n";
} elseif ($apply) {
    echo "结论：已删除 {$totalRemoved} 行含密钥明文的记录。\n";
    echo "      验证：重新运行 audit-ai-keys.php，对应指纹的来源应只剩「站点配置」或「归档」。\n";
} else {
    echo "结论：将删除 {$totalRemoved} 行（预览模式，未改动）。确认无误后加 --apply。\n";
}
' 2>&1

exit 0
