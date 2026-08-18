<?php
/**
 * 图形验证码接口（防垃圾提交）
 *
 * 双模式：
 *  - GD 扩展可用：输出 PNG 图片（4 字符 + 干扰线 + 噪点），答案存 session
 *  - GD 不可用：返回 JSON 数学题（如 3 + 5 = ?），答案存 session
 *
 * 前端用法：
 *   const r = await api('/captcha.php');
 *   if (r.type === 'image')  <img src="/api/captcha.php?t=时间戳">  // 直接以图片方式加载本接口
 *   else                    展示 r.question 文本
 *
 * 提交表单时携带用户输入，后端与 $_SESSION['captcha'] 比对（不区分大小写），
 * 校验成功后立即销毁，一次性使用。验证码 5 分钟过期。
 */
require_once __DIR__ . '/config.php';

// config.php 已调用 session_start()，此处无需重复启动

// 防缓存，确保每次请求都拿到新验证码
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

// 清理过期验证码
if (!empty($_SESSION['captcha_ts']) && time() - $_SESSION['captcha_ts'] > 300) {
    unset($_SESSION['captcha'], $_SESSION['captcha_ts']);
}

// ========== 模式一：GD 图片验证码 ==========
if (function_exists('imagecreatetruecolor')) {
    $width  = 120;
    $height = 40;

    // 生成 4 位随机字符（排除易混淆的 0/O/1/I/l）
    $charset = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $code = '';
    for ($i = 0; $i < 4; $i++) {
        $code .= $charset[random_int(0, strlen($charset) - 1)];
    }
    $_SESSION['captcha']     = $code;
    $_SESSION['captcha_ts']  = time();

    $img = imagecreatetruecolor($width, $height);

    // 深色半透明背景（与站点深色主题协调）
    $bg = imagecolorallocate($img, 24, 28, 38);
    imagefilledrectangle($img, 0, 0, $width, $height, $bg);

    // 干扰线
    for ($i = 0; $i < 4; $i++) {
        $lineColor = imagecolorallocate($img, random_int(70, 160), random_int(70, 160), random_int(90, 180));
        imageline($img, random_int(0, $width), random_int(0, $height), random_int(0, $width), random_int(0, $height), $lineColor);
    }

    // 噪点
    for ($i = 0; $i < 120; $i++) {
        $noiseColor = imagecolorallocate($img, random_int(60, 180), random_int(60, 180), random_int(80, 200));
        imagesetpixel($img, random_int(0, $width - 1), random_int(0, $height - 1), $noiseColor);
    }

    // 字符（使用内置字体）
    $fonts = [5, 6]; // 内置 latin2 字体
    $x = 12;
    for ($i = 0; $i < 4; $i++) {
        $charColor = imagecolorallocate($img, random_int(200, 255), random_int(200, 255), random_int(200, 255));
        $font = $fonts[random_int(0, count($fonts) - 1)];
        imagechar($img, $font, $x, random_int(6, 16), $code[$i], $charColor);
        $x += 26;
    }

    // 输出 PNG
    header('Content-Type: image/png');
    imagepng($img);
    imagedestroy($img);
    exit;
}

// ========== 模式二：数学题验证码（无 GD 兜底） ==========
$a = random_int(2, 9);
$b = random_int(1, 9);
$op = random_int(0, 2); // 0:+ 1:- 2:*
$question = match ($op) {
    0       => "{$a} + {$b} = ?",
    1       => ($a > $b ? "{$a} - {$b}" : "{$b} - {$a}") . ' = ?',
    default => "{$a} × {$b} = ?",
};
$answer = match ($op) {
    0       => $a + $b,
    1       => $a > $b ? $a - $b : $b - $a,
    default => $a * $b,
};

$_SESSION['captcha']    = (string)$answer;
$_SESSION['captcha_ts'] = time();

header('Content-Type: application/json; charset=utf-8');
echo json_encode(['type' => 'math', 'question' => $question], JSON_UNESCAPED_UNICODE);
