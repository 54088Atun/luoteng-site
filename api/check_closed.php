<?php
// 闭站检测 - 兼容 PHP include 与 SPA JSON 请求

require_once __DIR__ . '/../site_closed.php';

$isClosed = site_is_closed();

// SPA / API 请求：返回 JSON
$accept = $_SERVER['HTTP_ACCEPT'] ?? '';
$isJson = isset($_GET['format']) && $_GET['format'] === 'json'
       || str_contains($accept, 'application/json');

if ($isJson) {
    require_once __DIR__ . '/../config.php';
    $flagFile = __DIR__ . '/../site_closed.json';
    $announcement = '';
    if (file_exists($flagFile)) {
        $flag = json_decode(file_get_contents($flagFile), true);
        $announcement = $flag['announcement'] ?? '';
    }
    json_success([
        'closed'       => $isClosed,
        'announcement' => $announcement,
        'admin_bypass' => is_admin_session(),
    ]);
}

// PHP 页面 include：原有 HTML 逻辑
$isAdmin = is_admin_session();

if (!$isClosed) return;

if ($isAdmin) {
    $GLOBALS['site_closed_banner'] = true;
    return;
}

header('HTTP/1.1 503 Service Unavailable');
?><!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>网站维护中</title>
<style>
*{margin:0;padding:0;box-sizing:border-box}
body{background:#121212;color:#fff;display:flex;align-items:center;justify-content:center;min-height:100vh;font-family:"Segoe UI","PingFang SC",sans-serif}
.wrap{text-align:center;padding:40px}
.wrap svg{width:64px;height:64px;color:#e63946;margin-bottom:24px}
.wrap h1{font-size:1.8rem;font-weight:700;margin-bottom:12px}
.wrap p{color:#888;font-size:0.95rem;line-height:1.8}
</style>
</head>
<body>
<div class="wrap">
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/></svg>
<h1>网站维护中</h1>
<p>站长正在进行维护，请稍后再来。</p>
</div>
</body>
</html>
<?php exit; ?>