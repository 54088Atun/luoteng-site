<?php
/**
 * P0-8 识图通道探测：验证 ai-keys.local.php 里配的视觉供应商**是否真的能读图**。
 *
 * 为什么需要它：密钥只在服务器上，开发侧无法代验；而「HTTP 200」**不等于**「能看图」——
 * 上游对未知模型名可能是静默回落（实测 deepseek 通道对 `deepseek-v4-flash-vision-exp`
 * 的表现就是 200 + 响应里回显 `deepseek-flash`）。所以本脚本用**不可猜的随机数字图**做判别，
 * 并把响应里**回显的 model** 一并打印出来，避免把「回落」误读成「新模型生效」。
 *
 * 用法（在站点根目录执行；服务器上用宝塔 PHP，必须带路径）：
 *   /www/server/php/82/bin/php scripts/vision_probe.php
 *
 * 只读：不写库、不写文件、不修改任何配置。
 */

require_once __DIR__ . '/../api/ai_provider_lib.php';

$keysFile = __DIR__ . '/../api/ai-keys.local.php';
if (!is_file($keysFile)) {
    fwrite(STDERR, "找不到密钥文件：$keysFile\n");
    exit(2);
}
$keys = require $keysFile;

$attempts = ai_provider_vision_attempts($keys);
echo "======================================================================\n";
echo "识图通道探测\n";
echo "======================================================================\n";
echo "识图候选（按 vision.providers 顺序）: \n";
if ($attempts === []) {
    echo "  （无）—— 说明没有任何「已配密钥且在 vision.providers 里」的供应商。\n";
    echo "  图片理解会自动退回「OCR 摘要 + 投稿元数据」的纯文本兜底（不会整体报错）。\n";
    echo "  处理：在 api/ai-keys.local.php 里补 vision.providers 与对应供应商密钥。\n";
    exit(1);
}
foreach ($attempts as $i => $a) {
    $hasKey = !empty($keys[$a['provider']]['apiKey']);
    printf("  %d) %s  模型=%s  密钥=%s\n", $i + 1, $a['provider'], $a['model'], $hasKey ? '已配' : '缺失');
}

// ---- 生成随机数字图（不可猜 → 答对只可能是真读了图）----
$code = '';
for ($i = 0; $i < 4; $i++) {
    $code .= (string)random_int(1, 9);
}
$im = imagecreatetruecolor(140, 46);
imagefill($im, 0, 0, imagecolorallocate($im, 246, 240, 225));
imagestring($im, 5, 10, 15, $code, imagecolorallocate($im, 0, 0, 0));
$big = imagescale($im, 560, 184, IMG_BILINEAR_FIXED);
ob_start();
imagepng($big);
$png = (string)ob_get_clean();
imagedestroy($im);
imagedestroy($big);

$dataUrl = 'data:image/png;base64,' . base64_encode($png);
echo "\n随机判别串（只有真读图才可能答对）: $code\n";
echo "图片字节数: " . number_format(strlen($png)) . "\n\n";

$prompt = 'Transcribe exactly what is written in this image. Answer with the characters only.';

$passed = 0;
foreach ($attempts as $a) {
    $cfg = ai_provider_cfg($keys, $a['provider']);
    if (empty($cfg['apiKey']) || empty($cfg['endpoint'])) {
        printf("── %s：跳过（密钥或 endpoint 缺失）\n\n", $a['provider']);
        continue;
    }

    $payload = [
        'model'    => $a['model'],
        'messages' => [[
            'role'    => 'user',
            'content' => [
                ['type' => 'text', 'text' => $prompt],
                ['type' => 'image_url', 'image_url' => ['url' => $dataUrl]],
            ],
        ]],
        // 推理模型的 reasoning_tokens 也计入 max_tokens：给小了会只出推理、content 返回空串，
        // 极易被误判成「模型看不懂图」，故这里给足。
        'max_tokens' => 1500,
    ];

    // 证书校验：与主程序同口径 —— 不设置 sslVerify 即为严格校验；
    // 只有配置里**显式**设为 false 时才关闭（本地代理自签场景），且此处会打印实际模式，避免"悄悄不校验"。
    $sslVerify = !isset($cfg['sslVerify']) || !empty($cfg['sslVerify']);

    $ch = curl_init((string)$cfg['endpoint']);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $cfg['apiKey'],
        ],
        CURLOPT_TIMEOUT        => 60,
        CURLOPT_SSL_VERIFYPEER => $sslVerify,
        CURLOPT_SSL_VERIFYHOST => $sslVerify ? 2 : 0,
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
    ]);
    $t0   = microtime(true);
    $resp = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);
    $ms = (int)round((microtime(true) - $t0) * 1000);

    $json     = json_decode((string)$resp, true) ?: [];
    $echoed   = (string)($json['model'] ?? '?');
    $text     = trim((string)($json['choices'][0]['message']['content'] ?? ''));
    $readBack = ($text !== '' && strpos($text, $code) !== false);
    if ($readBack) {
        $passed++;
    }

    printf("── %s（请求 model=%s）\n", $a['provider'], $a['model']);
    printf("   HTTP %d   %dms   回显 model=%s   证书校验=%s\n", $http, $ms, $echoed, $sslVerify ? '严格' : '已关闭（配置里显式设了 sslVerify=false）');
    printf("   回答: %s\n", $text === '' ? '(空)' : $text);
    printf("   判定: %s\n", $readBack ? 'PASS — 正确读出判别串，确实能看图' : 'FAIL — 未读出判别串');
    if ($readBack && $echoed !== '?' && $echoed !== $a['model']) {
        printf("   注意: 回显 model(%s) 与请求名(%s) 不一致 —— 上游做了别名或回落，材料中不要声称跑的是该独立模型。\n", $echoed, $a['model']);
    }
    if ($curlErr !== '') {
        printf("   curl_error: %s\n", $curlErr);
    }
    if (isset($json['error'])) {
        printf("   上游错误: %s\n", json_encode($json['error'], JSON_UNESCAPED_UNICODE));
    }
    echo "\n";
}

echo "----------------------------------------------------------------------\n";
if ($passed > 0) {
    printf("结论：%d/%d 家识图通道可用。\n", $passed, count($attempts));
} else {
    printf("结论：0/%d 通过判别 —— 当前配置下识图不可用（会退回纯文本兜底）。\n", count($attempts));
}
echo "----------------------------------------------------------------------\n";
exit($passed > 0 ? 0 : 1);
