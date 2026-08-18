<?php
// 一键闭站：管理员跳过限制可正常访问，普通用户看到维护页
require_once __DIR__ . '/site_closed.php';
$isClosed = site_is_closed();

if ($isClosed) {
    $isAdmin = is_admin_session();

    // 管理员入口：始终展示登录页（已登录用户由 admin_login.html 自身处理）
    if (isset($_GET['action']) && $_GET['action'] === 'login') {
        readfile(__DIR__ . '/pages/admin_login.html');
        exit;
    }

    if (!$isAdmin) {
        http_response_code(503);
        echo '<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>网站维护中</title>
<style>
*{margin:0;padding:0;box-sizing:border-box}
body{background:#FDFBF7;color:#333;display:flex;align-items:center;justify-content:center;min-height:100vh;font-family:"Segoe UI","PingFang SC","Microsoft YaHei",sans-serif}
.wrap{text-align:center;padding:40px}
.wrap svg{width:64px;height:64px;color:#8CB4C5;margin-bottom:24px}
.wrap h1{font-size:1.8rem;font-weight:700;margin-bottom:12px;color:#555}
.wrap p{color:#888;font-size:0.95rem;line-height:1.8;margin-bottom:12px}
.btn-surprise{padding:12px 32px;font-size:1.1rem;background:linear-gradient(135deg,#8CB4C5,#6a9aaa);color:#fff;border:none;border-radius:8px;cursor:pointer;transition:0.3s;margin-top:8px}
.btn-surprise:hover{background:linear-gradient(135deg,#C9A96E,#b8943f);transform:scale(1.05)}
.admin-link{position:fixed;bottom:20px;right:20px;color:#C9A96E;font-size:0.8rem;text-decoration:none;transition:0.3s}
.admin-link:hover{color:#8CB4C5}
</style>
</head>
<body>
<div class="wrap">
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/></svg>
<h1>网站维护中</h1>
<p>站长正在进行维护，请稍后再来。</p>
<button class="btn-surprise" onclick="playSurprise()">点我有惊喜</button>
</div>
<a class="admin-link" href="?action=login">管理员入口</a>
<audio id="surpriseAudio" src="assets/audio/niganma.mp3" preload="auto"></audio>
<script>
function playSurprise(){
  var a=document.getElementById("surpriseAudio");
  a.currentTime=0;
  a.play().catch(function(){});
}
</script>
</body>
</html>';
        exit;
    }
}

// 网站开放或管理员访问，正常渲染 index.html
if ($isClosed && $isAdmin) {
    ob_start();
    readfile(__DIR__ . '/index.html');
    $html = ob_get_clean();
    // 在 <title> 标签后面拼接 [维护中]  前缀
    $html = preg_replace('/<title>/i', '<title>[维护中] ', $html, 1);
    // 在 <body> 标签后面注入横幅
    $banner = '<div id="maintenance-banner" style="position:fixed;top:0;left:0;right:0;z-index:99999;background:linear-gradient(135deg,#8CB4C5,#6a9aaa);color:#fff;text-align:center;padding:6px;font-size:13px;font-family:system-ui,\'PingFang SC\',sans-serif">⚠ 网站维护中 - 仅管理员可见</div>';
    $html = preg_replace('/<body[^>]*>/i', '$0' . $banner, $html, 1);
    echo $html;
} else {
    readfile(__DIR__ . '/index.html');
}
