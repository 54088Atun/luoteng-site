<?php
/**
 * P0-8 image_vision_lib 自测：站内图片 → 多模态部件的**安全边界**。
 *
 * 为什么必须自测：这里挡的是路径穿越与 SSRF。正例只能证明「能读图」，
 * 真正会出事的是负例（`..`、非 /uploads 前缀、外部 URL、可执行扩展名），
 * 所以下面负例数量刻意多于正例。
 *
 * 运行：php scripts/image_vision_selftest.php
 */

require_once __DIR__ . '/../api/image_vision_lib.php';

$pass = 0;
$fail = 0;
function check(string $name, bool $ok): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "  [ok] $name\n";
    } else {
        $fail++;
        echo "  [FAIL] $name\n";
    }
}

echo "======================================================================\n";
echo "P0-8 image_vision_lib 自测（站内图片 → 多模态部件）\n";
echo "======================================================================\n";

// 搭一个临时「站点根」，不依赖真实站点目录（也避免污染真实 uploads）
$root = sys_get_temp_dir() . '/lt_vision_' . bin2hex(random_bytes(4));
@mkdir($root . '/uploads/images', 0777, true);

$tinyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
file_put_contents($root . '/uploads/images/a.png', $tinyPng);
file_put_contents($root . '/uploads/images/evil.php', '<?php echo 1;');
file_put_contents($root . '/secret.txt', 'top secret');

$dataPrefix = 'data:image/png;base64,';
$part = image_vision_part('/uploads/images/a.png', $root);

echo "-- 正例 --\n";
check('站内合法图片 → 命中', is_array($part));
check('部件类型为 image_url（OpenAI 多模态格式）', is_array($part) && ($part['type'] ?? '') === 'image_url');
check('返回 data:image/png;base64 前缀', is_array($part) && strpos((string)($part['image_url']['url'] ?? ''), $dataPrefix) === 0);
check('base64 与源文件一致', is_array($part) && ($part['image_url']['url'] ?? '') === $dataPrefix . base64_encode($tinyPng));

echo "-- 负例：路径穿越 / SSRF / 扩展名 --\n";
check('`..` 目录穿越（/uploads/../../secret.txt）→ 拒绝', image_vision_part('/uploads/../../secret.txt', $root) === null);
check('`..` 目录穿越（/uploads/images/../../../secret.txt）→ 拒绝', image_vision_part('/uploads/images/../../../secret.txt', $root) === null);
check('非 /uploads 前缀（/images/a.png）→ 拒绝', image_vision_part('/images/a.png', $root) === null);
check('站点根下的敏感文件（/secret.txt）→ 拒绝', image_vision_part('/secret.txt', $root) === null);
check('外部 URL（https://evil.com/uploads/a.png）→ 拒绝', image_vision_part('https://evil.com/uploads/a.png', $root) === null);
check('协议相对 URL（//evil.com/uploads/a.png）→ 拒绝', image_vision_part('//evil.com/uploads/a.png', $root) === null);
check('可执行扩展名（evil.php）→ 拒绝', image_vision_part('/uploads/images/evil.php', $root) === null);
check('文件不存在 → 拒绝', image_vision_part('/uploads/images/nope.png', $root) === null);
check('空字符串 → 拒绝', image_vision_part('', $root) === null);
check('纯空格 → 拒绝', image_vision_part('   ', $root) === null);

echo "-- 1280x 缩略图优先（控制 base64 体积）--\n";
$thumbBody = $tinyPng . str_repeat("\x00", 64); // 故意加料，便于区分取自哪一份
file_put_contents($root . '/uploads/images/a.1280x.png', $thumbBody);
$thumbPart = image_vision_part('/uploads/images/a.png', $root);
check('存在 1280x 时取缩略图而非原图', is_array($thumbPart) && strpos((string)($thumbPart['image_url']['url'] ?? ''), base64_encode($thumbBody)) !== false);

echo "-- 超限体积 → 拒绝 --\n";
file_put_contents($root . '/uploads/images/big.png', $tinyPng . str_repeat("\x00", IMAGE_VISION_MAX_BYTES));
check('超过 4MB 上限 → 拒绝', image_vision_part('/uploads/images/big.png', $root) === null);

// 清理临时站点根
$rm = function (string $dir) use (&$rm): void {
    if (!is_dir($dir)) return;
    foreach (scandir($dir) as $f) {
        if ($f === '.' || $f === '..') continue;
        $p = $dir . '/' . $f;
        is_dir($p) ? $rm($p) : @unlink($p);
    }
    @rmdir($dir);
};
$rm($root);

echo "----------------------------------------------------------------------\n";
echo "通过 $pass 项，失败 $fail 项\n";
echo $fail === 0 ? "image_vision_lib 自测全部通过\n" : "存在失败项，请检查\n";
echo "----------------------------------------------------------------------\n";
exit($fail === 0 ? 0 : 1);
