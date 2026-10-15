<?php
/**
 * 投稿图片预筛（P2-2）· 单元自测
 *
 * 目的：锁死「图片预筛只增加参考标记、绝不改变放行决策」这条语义，
 * 并保证四件事在重构后仍然成立：
 *   ① 敏感词表重构（sensitive_word_*）对外行为与旧版一致；
 *   ② 待检图片的收集口径与 moderation_cleanup_payload_images() 一致（含「不把 zip 当图片」）；
 *   ③ dHash 对重压/缩放稳定，对内容不同的图能分开；
 *   ④ 四类图片容器（PNG/JPEG/GIF/WebP）的内嵌文本都能真扫出来——含中文。
 *
 * 其中 ③④ 是本功能最容易「静默失效」的地方：解析器写错一个字节序或字符集，
 * 函数不会报错，只会永远返回空，指标上看不出任何异常，所以必须有用例把它们钉住。
 *
 * 用法（需用站点同版本 PHP）：
 *   php scripts/image_prescreen_selftest.php --run
 *   php scripts/image_prescreen_selftest.php --run --db     # 追加黑名单表读写用例（会写库后自行清理）
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../api/image_prescreen_lib.php';

if (PHP_SAPI !== 'cli') { http_response_code(403); exit("仅允许 CLI 执行\n"); }

function line(string $s = ''): void { echo $s, "\n"; }
function hr(): void { line(str_repeat('-', 68)); }

$argvAll = array_slice($argv, 1);
if (!in_array('--run', $argvAll, true)) {
    line('用法: php scripts/image_prescreen_selftest.php --run [--db]');
    line('  --db  额外验证 image_prescreen_blocklist 建表/写入/去重/读取');
    exit(0);
}
$withDb = in_array('--db', $argvAll, true);

$GLOBALS['pass'] = 0;
$GLOBALS['fail'] = 0;
$GLOBALS['failures'] = [];

function ok(bool $cond, string $label, string $detail = ''): void {
    if ($cond) {
        $GLOBALS['pass']++;
        line('  PASS  ' . $label);
        return;
    }
    $GLOBALS['fail']++;
    $GLOBALS['failures'][] = $label . ($detail !== '' ? ' :: ' . $detail : '');
    line('  FAIL  ' . $label . ($detail !== '' ? '  → ' . $detail : ''));
}

/** 临时目录：所有测试产物都落在这里，退出时统一清理 */
$GLOBALS['tmp'] = sys_get_temp_dir() . '/img_prescreen_selftest_' . getmypid();
@mkdir($GLOBALS['tmp'], 0775, true);
$GLOBALS['uploads_tmp'] = [];   // 在站点 uploads/images 下创建的临时文件

register_shutdown_function(function () {
    foreach (($GLOBALS['uploads_tmp'] ?? []) as $f) { @unlink($f); }
    foreach (glob(($GLOBALS['tmp'] ?? '') . '/*') ?: [] as $f) { @unlink($f); }
    @rmdir($GLOBALS['tmp'] ?? '');
});

function tmpfile_in(string $name): string { return $GLOBALS['tmp'] . '/' . $name; }

/* ================= 图片构造工具 ================= */

/** 生成一张有结构的测试图（渐变 + 方块），保证 dHash 稳定可比 */
function make_image(int $w, int $h, string $variant = 'a') {
    $im = imagecreatetruecolor($w, $h);
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $r = (int)(255 * $x / max(1, $w));
            $g = (int)(255 * $y / max(1, $h));
            $b = $variant === 'a' ? ($x + $y) % 256 : 255 - (($x * $y) % 256);
            imagesetpixel($im, $x, $y, imagecolorallocate($im, $r, $g, $b));
        }
    }
    return $im;
}

/**
 * 二分屏测试图。
 *
 * $invert=false（默认）= 左黑右白 / 上黑下白；$invert=true = 左白右黑 / 上白下黑。
 * 注意 dHash 的语义是「左像素亮于右像素记 1」，因此方向为「暗→亮」时整行都记 0，
 * 左右分屏与上下分屏都会退化成全 0（距离 0，不可区分）；只有「亮→暗」才有区分度。
 */
function make_half_split(int $w, int $h, bool $vertical = true, bool $invert = false) {
    $im    = imagecreatetruecolor($w, $h);
    $dark  = imagecolorallocate($im, 0, 0, 0);
    $light = imagecolorallocate($im, 255, 255, 255);
    imagefill($im, 0, 0, $dark);
    [$first, $second] = $invert ? [$light, $dark] : [$dark, $light];
    $midW = (int)($w / 2);
    $midH = (int)($h / 2);
    if ($vertical) {
        imagefilledrectangle($im, 0, 0, max(0, $midW - 1), $h, $first);
        imagefilledrectangle($im, $midW, 0, $w, $h, $second);
    } else {
        imagefilledrectangle($im, 0, 0, $w, max(0, $midH - 1), $first);
        imagefilledrectangle($im, 0, $midH, $w, $h, $second);
    }
    return $im;
}

/** 在 PNG 的 IEND 之前插入一个 tEXt 块（PNG 的块长度是大端，这里是正确写法） */
function png_with_text(string $png, string $keyword, string $text): string {
    $chunk = $keyword . "\0" . $text;
    $body  = 'tEXt' . $chunk;
    $raw   = pack('N', strlen($chunk)) . $body . pack('N', crc32($body));
    $iend  = strrpos($png, 'IEND');
    if ($iend === false) return $png;
    $start = $iend - 4; // IEND 块的长度字段起点
    return substr($png, 0, $start) . $raw . substr($png, $start);
}

/** 在 JPEG 的 SOI 之后插入一个 COM 段（段长度字段含自身 2 字节，大端） */
function jpeg_with_comment(string $jpg, string $text): string {
    $seg = pack('H*', 'fffe') . pack('n', strlen($text) + 2) . $text;
    return substr($jpg, 0, 2) . $seg . substr($jpg, 2);
}

/** 在 GIF 的头部（签名+LSD+全局色表）之后插入注释扩展块 */
function gif_with_comment(string $gif, string $text): string {
    $packed = ord($gif[10]);
    $gct    = ($packed & 0x80) ? 3 * (1 << (($packed & 0x07) + 1)) : 0;
    $at     = 13 + $gct;
    $block  = "\x21\xFE";
    foreach (str_split($text, 250) as $part) { $block .= chr(strlen($part)) . $part; }
    $block .= "\x00";
    return substr($gif, 0, $at) . $block . substr($gif, $at);
}

/** 在 WebP 的 RIFF 头之后插入 XMP chunk（chunk 尺寸与 RIFF 尺寸都是小端） */
function webp_with_xmp(string $webp, string $text): string {
    $data  = $text . "\0";                       // 顺手验证「奇数尺寸需补齐到偶数字节」
    $chunk = 'XMP ' . pack('V', strlen($data)) . $data . (strlen($data) % 2 ? "\0" : '');
    $out   = substr($webp, 0, 12) . $chunk . substr($webp, 12);
    return substr($out, 0, 4) . pack('V', strlen($out) - 8) . substr($out, 8);
}

/* ============================================================ */

line('投稿图片预筛（P2-2）单元自测');
line('PHP ' . PHP_VERSION . ' / GD=' . (extension_loaded('gd') ? 'yes' : 'no')
    . ' / 站点根=' . realpath(__DIR__ . '/..'));
hr();

/* ---------- A. 敏感词表重构：行为一致性 ---------- */
line('A. 敏感词表（config.php 重构后行为一致性）');

$list = sensitive_word_list();
ok(is_array($list) && count($list) > 0, 'A1 词表非空', 'count=' . count($list));
ok(count($list) === count(array_unique($list)), 'A2 词表无重复项');

ok(sensitive_word_hits('这是一段完全正常的作品描述') === [], 'A3 正常文本不命中');
$hits = sensitive_word_hits('出售色情视频，另有赌博网站导流');
ok(in_array('色情', $hits, true), 'A4 命中色情', json_encode($hits, JSON_UNESCAPED_UNICODE));
ok(in_array('赌博网站', $hits, true), 'A5 命中赌博网站', json_encode($hits, JSON_UNESCAPED_UNICODE));
$dup = sensitive_word_hits('色情色情色情');
ok(count($dup) === 1, 'A6 命中词去重', json_encode($dup, JSON_UNESCAPED_UNICODE));

ok(sensitive_words('来点裸聊') === true, 'A7 sensitive_words 真例为 true');
ok(sensitive_words('一幅山水画的教学分享') === false, 'A8 sensitive_words 假例为 false');
ok(sensitive_words('') === false && sensitive_word_hits('') === [], 'A9 空串不命中且不报错');

$p1 = sensitive_word_pattern();
$p2 = sensitive_word_pattern();
ok($p1 === $p2 && $p1 !== '', 'A10 正则编译结果可重复（static 缓存不破坏行为）');
ok(preg_match($p1, '冰毒') === 1, 'A11 编译后的正则可用');

$twoChar = ['色情', '裸聊', '约炮', '冰毒', '迷药', '傻逼'];
$missTwo = [];
foreach ($twoChar as $w) { if (!sensitive_word_hits($w)) $missTwo[] = $w; }
ok($missTwo === [], 'A12 两字词可独立命中（后续元数据解析的长度下限依赖它）', implode('/', $missTwo));
hr();

/* ---------- B. 待检文件收集口径 ---------- */
line('B. 待检图片收集（与清理逻辑同口径）');

$payloadB = [
    'image_urls' => ['/uploads/images/sub_a1.png', '/uploads/images/sub_a2.png', '/uploads/images/sub_a1.png'],
    'icon'       => '/uploads/images/u_icon.webp',
    'cover'      => '/uploads/images/sub_a1.png',
    'file_url'   => '/uploads/images/subz_pack.zip',
];
$collected = image_prescreen_collect_urls($payloadB);
ok(in_array('/uploads/images/sub_a1.png', $collected, true), 'B1 收回 image_urls');
ok(in_array('/uploads/images/u_icon.webp', $collected, true), 'B2 收回 icon');
ok(count($collected) === count(array_unique($collected)), 'B3 结果去重', json_encode($collected, JSON_UNESCAPED_UNICODE));
$hasZip = false;
foreach ($collected as $u) { if (str_ends_with($u, '.zip')) $hasZip = true; }
ok($hasZip === false, 'B4 不把 zip 当图片（zip 由人工核验）');
ok(image_prescreen_has_zip($payloadB) === true, 'B5 能识别出存在压缩包');
ok(image_prescreen_has_zip(['image_urls' => ['/uploads/images/sub_a1.png']]) === false, 'B6 无 zip 时为 false');
ok(image_prescreen_collect_urls(['image_urls' => ['x', 123, null, 'y']]) === ['x', 'y'], 'B7 非字符串元素被忽略');
hr();

/* ---------- C. 路径白名单（防穿越） ---------- */
line('C. URL → 本地路径（仅接受 uploads/images 下的 sub_/u_ 图片）');

$reject = [
    '/uploads/images/../../config.php',
    '/uploads/images/sub_../../config.php',
    '/uploads/images/..%2f..%2fconfig.php',
    '/uploads/other/sub_x.png',
    '/etc/passwd',
    'https://evil.example.com/sub_x.png',
    '',
];
$badC = [];
foreach ($reject as $r) {
    if (image_prescreen_local_path($r) !== null) $badC[] = $r;
}
ok($badC === [], 'C1 非法/穿越路径一律返回 null', implode(' | ', $badC));
ok(image_prescreen_local_path('/uploads/images/sub_不存在的文件.png') === null, 'C2 合法命名但文件不存在 → null');

// 真实文件：建在站点 uploads/images 下（只为验证白名单放行），结束后删除
$realName = 'sub_selftest_' . getmypid() . '.png';
$realPath = __DIR__ . '/../uploads/images/' . $realName;
$made = @imagepng(make_image(80, 60), $realPath);
if ($made) $GLOBALS['uploads_tmp'][] = $realPath;
// 库返回的是 api/../uploads/images/<name>，用例这边是 scripts/../uploads/images/<name>：
// 同一文件的不同写法，必须经 realpath() 归一后再比较，否则比的是字符串而不是文件。
$gotC3 = image_prescreen_local_path('/uploads/images/' . $realName);
$rpGot = $gotC3 === null ? false : realpath($gotC3);
$rpExp = realpath($realPath);
ok($made && $rpGot !== false && $rpExp !== false && $rpGot === $rpExp,
    'C3 放行 uploads/images 下的 sub_ 图片',
    'returned=' . var_export($gotC3, true) . ' expected=' . $realPath);
ok(image_prescreen_local_path('/uploads/images/' . $realName . '.jpg') === null, 'C4 扩展名不符 → null');
hr();

/* ---------- D. dHash ---------- */
line('D. 感知哈希 dHash');

$imgA = tmpfile_in('a.png');
imagepng(make_image(200, 150, 'a'), $imgA);
$d1 = image_prescreen_dhash($imgA);
$d2 = image_prescreen_dhash($imgA);
ok($d1 !== null && $d1 === $d2, 'D1 同一文件两次哈希一致', (string)$d1);
ok(is_string($d1) && preg_match('/^[0-9a-f]{16}$/', (string)$d1) === 1, 'D2 哈希为 16 位十六进制', (string)$d1);

// 重压缩 + 缩放：上传链路会经 GD 重压（quality 80、宽度 ≤1600），哈希必须仍稳定
$imgA2 = tmpfile_in('a_recompressed.jpg');
$bigA  = make_image(200, 150, 'a');
imagejpeg($bigA, $imgA2, 60);
// 缩放必须对「同一张位图」做 imagescale()：make_image() 的 b 通道依赖绝对坐标，
// 直接按新尺寸重新生成得到的不是原图的缩放版，两者必然不等价。
$recompressed = tmpfile_in('a_small.jpg');
$smallA = imagescale(make_image(200, 150, 'a'), 100, 75, IMG_BICUBIC);
imagejpeg($smallA, $recompressed, 80);
$d3 = image_prescreen_dhash($imgA2);
$d4 = image_prescreen_dhash($recompressed);
ok($d3 !== null && image_prescreen_hamming((string)$d1, (string)$d3) <= IMG_PRESCREEN_HAMMING,
    'D3 JPEG 重压(quality 60)后距离 ≤ ' . IMG_PRESCREEN_HAMMING, 'distance=' . image_prescreen_hamming((string)$d1, (string)$d3));
ok($d4 !== null && image_prescreen_hamming((string)$d1, (string)$d4) <= IMG_PRESCREEN_HAMMING,
    'D4 缩放 50% 后距离 ≤ ' . IMG_PRESCREEN_HAMMING, 'distance=' . image_prescreen_hamming((string)$d1, (string)$d4));

// dHash 只记录「亮→暗」的过渡：左白右黑 / 上白下黑 才有区分度；
// 反向（暗→亮）两种布局都会退化成全 0，因此这里用 invert=true 构造可区分的一对。
$imgV = tmpfile_in('v.png');
imagepng(make_half_split(200, 150, true, true), $imgV);
$imgH = tmpfile_in('h.png');
imagepng(make_half_split(200, 150, false, true), $imgH);
$imgB = tmpfile_in('b.png');
imagepng(make_image(200, 150, 'b'), $imgB);
$dV = image_prescreen_dhash($imgV);
$dH = image_prescreen_dhash($imgH);
$dB = image_prescreen_dhash($imgB);
ok($dV !== null && $dH !== null && image_prescreen_hamming((string)$dV, (string)$dH) > IMG_PRESCREEN_HAMMING,
    'D5 左右分屏 vs 上下分屏 → 距离 > ' . IMG_PRESCREEN_HAMMING . '（能区分布局方向）',
    'distance=' . image_prescreen_hamming((string)$dV, (string)$dH));
ok($dB !== null && image_prescreen_hamming((string)$d1, (string)$dB) > IMG_PRESCREEN_HAMMING,
    'D6 内容不同的两张图距离 > ' . IMG_PRESCREEN_HAMMING, 'distance=' . image_prescreen_hamming((string)$d1, (string)$dB));

$tiny = tmpfile_in('tiny.png');
imagepng(make_image(5, 5), $tiny);
ok(image_prescreen_dhash($tiny) === null, 'D7 过小图（5×5）→ null（不做差分比较）');

$notImg = tmpfile_in('notimage.txt');
file_put_contents($notImg, "这不是图片\n");
ok(image_prescreen_dhash($notImg) === null, 'D8 非图片文件 → null');
ok(image_prescreen_dhash($GLOBALS['tmp'] . '/no_such_file.png') === null, 'D9 文件不存在 → null（不抛异常）');
ok(image_prescreen_sha256((string)$imgA) !== '' && image_prescreen_sha256((string)$imgV) !== image_prescreen_sha256((string)$imgA),
    'D10 sha256 可用且能区分文件');
hr();

/* ---------- E. 汉明距离 ---------- */
line('E. 汉明距离');

ok(image_prescreen_hamming('abcdef0123456789', 'abcdef0123456789') === 0, 'E1 完全相同 → 0');
ok(image_prescreen_hamming('0', 'f') === 4, 'E2 单个 nibble 全异 → 4');
ok(image_prescreen_hamming('0000000000000000', 'ffffffffffffffff') === 64, 'E3 全反 → 64');
ok(image_prescreen_hamming('', '') === 64, 'E4 空串 → 64（视为不相似，不报错）');
ok(image_prescreen_hamming('abcd', 'abcdef') === 64, 'E5 长度不等 → 64');
hr();

/* ---------- F. 内嵌文本提取 ---------- */
line('F. 内嵌文本（PNG/JPEG/GIF/WebP，含中文）');

$secret = '裸聊加微信';
$benign = 'Shot on Luoteng Camera';

// PNG tEXt
$pngClean = file_get_contents($imgA);
$pngText  = png_with_text((string)$pngClean, 'Comment', $secret);
$pngPath  = tmpfile_in('png_text.png');
file_put_contents($pngPath, $pngText);
ok(str_contains(implode("\n", image_prescreen_png_text($pngText)), $secret), 'F1 PNG tEXt 能提取到中文文本');
ok(image_prescreen_text_hits(image_prescreen_extract_text($pngPath)) !== [],
    'F2 extract_text(PNG tEXt) 命中违禁词', json_encode(image_prescreen_text_hits(image_prescreen_extract_text($pngPath)), JSON_UNESCAPED_UNICODE));

$pngBenign = png_with_text((string)$pngClean, 'Software', $benign);
$pngBenignPath = tmpfile_in('png_benign.png');
file_put_contents($pngBenignPath, $pngBenign);
ok(str_contains(implode("\n", image_prescreen_png_text($pngBenign)), 'Luoteng'), 'F3 PNG tEXt 能提取到正常文本');
ok(image_prescreen_text_hits(image_prescreen_extract_text($pngBenignPath)) === [], 'F4 正常文本不误报');

// JPEG COM
$jpgBase = tmpfile_in('base.jpg');
imagejpeg(make_image(120, 90, 'a'), $jpgBase, 85);
$jpgText = jpeg_with_comment((string)file_get_contents($jpgBase), $secret);
$jpgPath = tmpfile_in('jpg_text.jpg');
file_put_contents($jpgPath, $jpgText);
ok(str_contains(implode("\n", image_prescreen_jpeg_text($jpgText)), $secret), 'F5 JPEG COM 注释能提取到中文文本');
ok(image_prescreen_text_hits(image_prescreen_extract_text($jpgPath)) !== [], 'F6 extract_text(JPEG COM) 命中违禁词');

// GIF 注释扩展块
$gifBase = tmpfile_in('base.gif');
imagegif(make_image(60, 40, 'a'), $gifBase);
$gifText = gif_with_comment((string)file_get_contents($gifBase), $secret);
$gifPath = tmpfile_in('gif_text.gif');
file_put_contents($gifPath, $gifText);
ok(str_contains(implode("\n", image_prescreen_gif_text($gifText)), $secret), 'F7 GIF 注释块能提取到中文文本');
ok(image_prescreen_text_hits(image_prescreen_extract_text($gifPath)) !== [], 'F8 extract_text(GIF 注释) 命中违禁词');

// WebP XMP（GD 未必支持 webp，不支持时用合成 RIFF 直接验证解析函数）
$webpOk = (imagetypes() & IMG_WEBP) !== 0;
if ($webpOk) {
    $webpBase = tmpfile_in('base.webp');
    $webpOk   = (bool)@imagewebp(make_image(80, 60, 'a'), $webpBase, 80);
}
if ($webpOk) {
    $webpText = webp_with_xmp((string)file_get_contents(tmpfile_in('base.webp')), $secret);
    $webpPath = tmpfile_in('webp_text.webp');
    file_put_contents($webpPath, $webpText);
    $found = implode("\n", image_prescreen_webp_text($webpText));
    ok(str_contains($found, $secret), 'F9 WebP XMP chunk 能提取到中文文本（小端尺寸）', $found === '' ? '解析结果为空' : '');
    ok(image_prescreen_text_hits(image_prescreen_extract_text($webpPath)) !== [], 'F10 extract_text(WebP XMP) 命中违禁词');
} else {
    // 合成一个最小可解析 RIFF/WEBP 容器，绕开 GD 的 webp 支持
    $xmp  = '<x:xmpmeta><dc:description>' . $secret . '</dc:description></x:xmpmeta>';
    $body = 'XMP ' . pack('V', strlen($xmp)) . $xmp;
    $syn  = 'RIFF' . pack('V', 4 + strlen($body)) . 'WEBP' . $body;
    ok(str_contains(implode("\n", image_prescreen_webp_text($syn)), $secret), 'F9 WebP XMP chunk 能提取到中文文本（合成容器）');
    line('  SKIP  F10 GD 不支持 webp 编码，已用合成容器覆盖解析函数');
}

// 容器识别的 magic 头兜底：XMP/EXIF 放在容器最前面会让 getimagesize() 直接返回 false，
// 若只认 getimagesize() 就会「静默漏扫」——指标上看不出任何异常，审核员却以为已经扫过。
// 这是本功能最危险的失效模式，必须钉死。
$synText = 'XMP ' . pack('V', strlen($secret)) . $secret;
$synXmp  = 'RIFF' . pack('V', 4 + strlen($synText)) . 'WEBP' . $synText;
$synPath = tmpfile_in('webp_xmp_first.webp');
file_put_contents($synPath, $synXmp);
ok(image_prescreen_image_type($synXmp, $synPath) === IMAGETYPE_WEBP,
    'F13 XMP 前置的 WebP（getimagesize 失败）仍能识别为 WebP（magic 头兜底）',
    'getimagesize=' . var_export(@getimagesize($synPath), true));
ok(image_prescreen_text_hits(image_prescreen_extract_text($synPath)) !== [],
    'F14 extract_text(XMP 前置的 WebP) 能取到文本，而不是静默返回空');
ok(image_prescreen_image_type('this is definitely not an image', tmpfile_in('no_such_file.bin')) === 0,
    'F15 非图片 → 0（兜底不把未知文件误判成图片）');

// 干净重压图：元数据被剥离是正常现象，不应误报
$plain = tmpfile_in('plain.jpg');
imagejpeg(make_image(120, 90, 'b'), $plain, 85);
ok(image_prescreen_text_hits(image_prescreen_extract_text($plain)) === [], 'F11 无元数据的重压图 → 无命中（不误报）');
ok(image_prescreen_extract_text($notImg) === '', 'F12 非图片文件 → 空文本，不报错');
hr();

/* ---------- G. 判定四档 ---------- */
line('G. 判定结论（suspicious / normal / unknown）');

$localClean = [
    'files' => 1, 'hashes' => ['sub_a.png' => '0123456789abcdef'],
    'hash_hits' => [], 'meta_hits' => [], 'unreadable' => [],
    'notes' => [], 'scanned_at' => '2026-01-01 00:00:00',
];
$v = image_prescreen_verdict($localClean);
ok($v['verdict'] === 'normal' && $v['level'] === 'none', 'G1 有图且无命中 → normal/none', json_encode([$v['verdict'], $v['level']]));
ok($v['ocr']['status'] === 'pending', 'G2 未跑 OCR → ocr.status=pending');
ok(str_contains($v['summary'], '不代表安全'), 'G3 normal 文案必须提示「不代表安全」（防止审核员放松警惕）');

$localMeta = $localClean;
$localMeta['meta_hits'] = [['file' => 'sub_a.png', 'words' => ['色情']]];
$v = image_prescreen_verdict($localMeta);
ok($v['verdict'] === 'suspicious' && $v['level'] === 'low', 'G4 元数据命中 → suspicious/low');
ok(($v['hits'][0]['source'] ?? '') === 'metadata' && str_contains($v['hits'][0]['detail'], '色情'), 'G5 命中线索含来源与命中的词');

$localBlock = $localClean;
$localBlock['hash_hits'] = [['file' => 'sub_a.png', 'match' => 'sub_old.png', 'distance' => 1]];
$v = image_prescreen_verdict($localBlock);
ok($v['verdict'] === 'suspicious' && $v['level'] === 'high', 'G6 黑名单相似命中 → suspicious/high');
ok(str_contains($v['hits'][0]['detail'], '相似度'), 'G7 黑名单线索给出相似度');

$localBoth = $localBlock;
$localBoth['meta_hits'] = [['file' => 'sub_a.png', 'words' => ['裸聊']]];
ok(image_prescreen_verdict($localBoth)['level'] === 'high', 'G8 多信号并存时取最高档 high');

$v = image_prescreen_verdict($localClean, ['status' => 'done', 'hits' => ['冰毒'], 'notes' => []]);
ok($v['level'] === 'low' && str_contains($v['hits'][0]['detail'], '冰毒'), 'G9 OCR 命中 → low 且线索含 OCR 命中的词');
ok(image_prescreen_verdict($localClean, ['status' => 'done', 'hits' => [], 'notes' => ['OCR 已跑，未发现文字']])['verdict'] === 'normal',
    'G10 OCR 完成但无命中 → 仍是 normal');

// 没有可解析图片：必须报 unknown，绝不能显示「正常」
$v = image_prescreen_verdict(['files' => 0, 'hashes' => [], 'hash_hits' => [], 'meta_hits' => [],
    'unreadable' => [], 'notes' => ['压缩包内容未展开检查（仍由人工核验）'], 'scanned_at' => '2026-01-01 00:00:00']);
ok($v['verdict'] === 'unknown' && $v['level'] === 'unknown', 'G11 仅有 zip、无图 → unknown（不冒充「正常」）');
ok($v['ocr']['status'] === 'skipped', 'G12 无图 → ocr.status=skipped');
ok(str_contains($v['summary'], '未检查'), 'G13 unknown 文案明示「未检查」');
ok(in_array('压缩包内容未展开检查（仍由人工核验）', $v['notes'], true), 'G14 zip 待人工核验的提示被保留');

$v = image_prescreen_verdict(['files' => 1, 'hashes' => [], 'hash_hits' => [], 'meta_hits' => [],
    'unreadable' => ['sub_broken.png'], 'notes' => [], 'scanned_at' => '2026-01-01 00:00:00'], ['status' => 'failed', 'hits' => [], 'notes' => ['OCR 失败']]);
ok($v['verdict'] === 'unknown', 'G15 图全部解不开 → unknown');
ok(in_array('OCR 失败', $v['notes'], true), 'G16 OCR 失败原因进入 notes');
ok(image_prescreen_verdict($localClean)['version'] === IMG_PRESCREEN_VERSION, 'G17 结构带版本号（便于日后兼容旧记录）');
hr();

/* ---------- H. run() 端到端（真实文件） ---------- */
line('H. run() 端到端');

$e2e = tmpfile_in('e2e.png');
imagepng(make_image(200, 150, 'a'), $e2e);
$e2eName = 'sub_selftest_e2e_' . getmypid() . '.png';
$e2eReal = __DIR__ . '/../uploads/images/' . $e2eName;
$made = @copy($e2e, $e2eReal);
if ($made) $GLOBALS['uploads_tmp'][] = $e2eReal;

if ($made) {
    $dh = image_prescreen_dhash($e2eReal);
    $res = image_prescreen_run(
        ['image_urls' => ['/uploads/images/' . $e2eName], 'file_url' => '/uploads/images/subz_x.zip'],
        [['file' => 'sub_bad.png', 'dhash' => $dh, 'sha256' => image_prescreen_sha256($e2eReal)]]
    );
    ok($res['files'] === 1, 'H1 收集到 1 张图');
    ok($res['verdict'] === 'suspicious' && ($res['hits'][0]['source'] ?? '') === 'blocklist',
        'H2 同哈希进黑名单 → 判定可疑（high）');
    ok(count($res['notes']) >= 1, 'H3 zip 提示未被丢弃');
    ok(is_array($res['hashes']) && count($res['hashes']) === 1, 'H4 返回每图指纹（供 worker/复核使用）');

    $res2 = image_prescreen_run(['image_urls' => ['/uploads/images/' . $e2eName]], []);
    ok($res2['verdict'] === 'normal', 'H5 无黑名单 → normal');

    // H6–H8 黑名单「自匹配」排除（2026-10-15）
    // 投稿被驳回时其图片指纹会写进黑名单（条目里带 submission_id），此后同一投稿再被重扫
    // 必然命中自己。这里锁住三条语义：自己的条目排除、他人的条目仍拦、未传 id 时行为不变。
    $selfHits  = [['file' => $e2eName, 'dhash' => $dh, 'sha256' => '', 'submission_id' => 14, 'reason' => '111']];
    $own = image_prescreen_run(['image_urls' => ['/uploads/images/' . $e2eName]], $selfHits, null, 14);
    ok($own['verdict'] === 'normal' && ($own['hits'] ?? []) === [],
        'H6 黑名单条目属于本投稿自己 → 不命中（消除自引用）', (string)($own['verdict'] ?? ''));
    ok(strpos(implode(' ', (array)($own['notes'] ?? [])), '该图曾因「111」被驳回') !== false,
        'H6b 自引用信息以 note 保留（不静默丢弃）', implode(' | ', (array)($own['notes'] ?? [])));

    $otherHits = [['file' => 'other_submission.jpg', 'dhash' => $dh, 'sha256' => '', 'submission_id' => 99, 'reason' => '冒充他人']];
    $other = image_prescreen_run(['image_urls' => ['/uploads/images/' . $e2eName]], $otherHits, null, 14);
    ok($other['verdict'] === 'suspicious', 'H7 黑名单条目来自他人 → 仍命中（重投仍被拦）', (string)($other['verdict'] ?? ''));
    ok(strpos((string)($other['hits'][0]['detail'] ?? ''), '收录原因') !== false,
        'H7b 命中详情带上收录原因', (string)($other['hits'][0]['detail'] ?? ''));

    $noId = image_prescreen_run(['image_urls' => ['/uploads/images/' . $e2eName]], $selfHits);
    ok($noId['verdict'] === 'suspicious', 'H8 未传 selfSubmissionId(0) → 保持原行为（不排除）', (string)($noId['verdict'] ?? ''));
} else {
    ok(false, 'H* 端到端用例无法执行（uploads/images 不可写）');
}
hr();

/* ---------- I. 黑名单表（可选，需 --db） ---------- */
if ($withDb) {
    line('I. 黑名单表（--db）');
    try {
        // 复用根 config.php 的 db()，不要自行拼接 DSN（各站点未必定义 DB_PORT）
        $pdo = db();
        image_prescreen_ensure_schema($pdo);
        image_prescreen_ensure_schema($pdo); // 幂等：重复调用不应抛错
        ok(true, 'I1 建表幂等，重复调用无异常');

        $testDhash = 'f' . substr(md5((string)getmypid()), 0, 15);
        $pdo->prepare('DELETE FROM image_prescreen_blocklist WHERE dhash = ?')->execute([$testDhash]);

        ok(image_prescreen_blocklist_add($pdo, 'not-a-hash', '', 'x.png', 0, 'x') === false, 'I2 非法 dhash 被拒');
        ok(image_prescreen_blocklist_add($pdo, $testDhash, str_repeat('a', 64), 'selftest.png', 0, '自测') === true, 'I3 正常收录');
        ok(image_prescreen_blocklist_add($pdo, $testDhash, '', 'selftest.png', 0, '自测') === false, 'I4 同 dhash 重复收录被跳过');

        $rows = image_prescreen_blocklist_load($pdo);
        $hit = false;
        foreach ($rows as $r) { if (($r['dhash'] ?? '') === $testDhash) $hit = true; }
        ok($hit, 'I5 收录后可被 load 读回（能被扫描命中）');

        // I5b 集成锁：load() 必须把 submission_id / reason 一并带出。
        // 少了这两个字段，scan() 的「排除本投稿自己的条目」与命中详情的「收录原因」会**静默失效**
        // ——单测 H6 因为是自己造的数据，抓不到这个（2026-10-15 实际踩过）。
        $one = null;
        foreach ($rows as $r) { if (($r['dhash'] ?? '') === $testDhash) $one = $r; }
        ok(is_array($one) && array_key_exists('submission_id', $one) && array_key_exists('reason', $one)
            && (string)$one['reason'] === '自测',
            'I5b load() 带出 submission_id 与 reason（否则排除自匹配会静默失效）',
            is_array($one) ? implode(',', array_keys($one)) : 'null');

        $pdo->prepare('DELETE FROM image_prescreen_blocklist WHERE dhash = ?')->execute([$testDhash]);
        $rows = image_prescreen_blocklist_load($pdo);
        $still = false;
        foreach ($rows as $r) { if (($r['dhash'] ?? '') === $testDhash) $still = true; }
        ok($still === false, 'I6 测试数据已清理（不留痕）');
    } catch (Throwable $e) {
        ok(false, 'I* 数据库用例执行失败', $e->getMessage());
    }
    hr();
} else {
    line('I. 黑名单表：已跳过（加 --db 启用）');
    hr();
}

/* ---------- 汇总 ---------- */
$total = $GLOBALS['pass'] + $GLOBALS['fail'];
line('结果: ' . $GLOBALS['pass'] . '/' . $total . ' 通过，' . $GLOBALS['fail'] . ' 失败');
if ($GLOBALS['fail'] > 0) {
    line('');
    line('失败用例:');
    foreach ($GLOBALS['failures'] as $f) line('  - ' . $f);
    exit(1);
}
line('全部通过。');
exit(0);
