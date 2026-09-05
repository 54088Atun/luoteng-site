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
        $mntInfo = site_closed_info();
        $closedAt = $mntInfo['closed_at'] ?? '';
        $announcement = $mntInfo['announcement'] ?? '';
        $resumeAt = $mntInfo['resume_at'] ?? '';
        $resumeJson = json_encode($resumeAt, JSON_UNESCAPED_UNICODE);
        ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>网站升级维护中 - 陆筒工作室</title>
<style>
*{margin:0;padding:0;box-sizing:border-box}
body{
  min-height:100vh;
  font-family:"Segoe UI","PingFang SC","Microsoft YaHei",system-ui,sans-serif;
  background:
    radial-gradient(1200px 500px at 15% -5%, rgba(255,190,150,.35), transparent 60%),
    radial-gradient(900px 480px at 110% 15%, rgba(255,214,170,.4), transparent 55%),
    linear-gradient(160deg,#fdf6ec 0%,#fbf0e6 45%,#f8e9dd 100%);
  color:#4c3626;
  display:flex;
  align-items:center;
  justify-content:center;
}
.mnt-wrap{width:100%;max-width:620px;padding:40px 16px 30px;display:flex;flex-direction:column;align-items:center;min-height:100vh}
.mnt-head{display:flex;align-items:center;gap:10px;margin-bottom:24px}
.mnt-head img{width:40px;height:40px;border-radius:50%;object-fit:cover;border:2px solid rgba(255,255,255,.85);box-shadow:0 2px 8px rgba(160,100,60,.18)}
.mnt-brand{font-size:1.06rem;font-weight:700;color:#6b4a35;line-height:1.25;display:flex;flex-direction:column}
.mnt-brand small{font-size:.68rem;font-weight:600;color:#b08a68;letter-spacing:1px}
.mnt-card{width:100%;background:rgba(255,253,250,.92);border:1px solid rgba(214,160,120,.35);border-radius:22px;padding:30px 26px 24px;box-shadow:0 18px 50px -18px rgba(140,80,40,.28);text-align:center}
.mnt-title-row{display:flex;align-items:center;justify-content:center;gap:10px}
.mnt-cog{color:#d98b4f;animation:mnt-spin 8s linear infinite}
@keyframes mnt-spin{to{transform:rotate(360deg)}}
.mnt-title{font-size:1.65rem;font-weight:800;color:#4c3626;letter-spacing:1px}
.mnt-sub{margin-top:10px;font-size:.98rem;color:#8a6a52}
.mnt-announce{margin-top:14px;font-size:.9rem;color:#6e513b;background:#fbeedf;border:1px solid #f0d6b8;border-radius:12px;padding:9px 14px;line-height:1.7;word-break:break-word;display:none}
.mnt-announce.show{display:block}
.mnt-divider{display:flex;align-items:center;gap:10px;margin:18px 0}
.mnt-divider:before,.mnt-divider:after{content:"";flex:1;height:1px;background:#edd9c4}
.mnt-divider span{width:6px;height:6px;border-radius:50%;background:#e0a46e}
.love-block{background:linear-gradient(160deg,#fff5f0,#ffece2);border:1px solid #ffd3c0;border-radius:16px;padding:18px 16px 20px}
.love-title{display:inline-flex;align-items:center;gap:6px;font-size:1.08rem;font-weight:800;color:#d5543e}
.love-title svg{color:#e2604a}
.love-desc{font-size:.88rem;color:#9a5f4b;line-height:1.85;margin:9px 0 14px}
.love-links{display:flex;flex-wrap:wrap;justify-content:center;gap:8px}
.love-btn{display:inline-block;font-size:.82rem;font-weight:600;color:#fff;background:linear-gradient(135deg,#e5664d,#d5543e);padding:8px 14px;border-radius:999px;text-decoration:none;box-shadow:0 3px 10px -2px rgba(213,84,62,.5);transition:transform .2s,box-shadow .2s}
.love-btn:hover{transform:translateY(-2px);box-shadow:0 6px 16px -2px rgba(213,84,62,.6)}
.mnt-resume{display:none;align-items:center;justify-content:center;gap:8px;flex-wrap:wrap;margin-top:18px;font-size:.88rem}
.mnt-resume.show{display:flex}
.resume-label{color:#8a6a52}
.resume-time{font-size:1.25rem;font-weight:800;color:#4c3626;font-variant-numeric:tabular-nums}
.resume-count{color:#d5543e;font-weight:600;background:#fff0ea;border:1px solid #ffd9cb;padding:4px 12px;border-radius:999px;font-variant-numeric:tabular-nums}
.mnt-foot{margin-top:auto;padding-top:26px;text-align:center;width:100%}
.mnt-thanks{font-size:.92rem;color:#9a7a5e;letter-spacing:2px;margin-bottom:10px}
.mnt-tools{display:flex;align-items:center;justify-content:center;gap:14px;flex-wrap:wrap;font-size:.8rem}
.mnt-admin,.mnt-gift{text-decoration:none;border-bottom:1px dashed #d0b094;padding-bottom:1px;color:#b08a68;background:none;cursor:pointer;font-size:.8rem;font-family:inherit}
.mnt-admin:hover,.mnt-gift:hover{color:#d5543e;border-color:#d5543e}
@media (max-width:520px){.mnt-card{padding:22px 16px 20px;border-radius:18px}.mnt-title{font-size:1.35rem}.love-desc br{display:none}}
@media (prefers-reduced-motion:reduce){.mnt-cog{animation:none}}
</style>
</head>
<body>
<div class="mnt-wrap">
  <div class="mnt-head">
    <img src="css/images/logo/logo2D.png" alt="陆筒工作室">
    <div class="mnt-brand">陆筒工作室<small>Luto Studio</small></div>
  </div>

  <div class="mnt-card">
    <div class="mnt-title-row">
      <svg class="mnt-cog" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
      <h1 class="mnt-title">网站升级维护中</h1>
    </div>
    <p class="mnt-sub">系统正在进行优化，稍后即恢复访问</p>
    <p class="mnt-announce" id="mntAnnounce"><?= htmlspecialchars($announcement, ENT_QUOTES, 'UTF-8') ?></p>

    <div class="mnt-divider"><span></span></div>

    <div class="love-block">
      <div class="love-title">
        <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M12 21s-7.5-4.7-10-9.3C.4 8.6 2.3 5 5.7 5c2 0 3.4 1.1 4.3 2.5h4c.9-1.4 2.3-2.5 4.3-2.5 3.4 0 5.3 3.6 3.7 6.7C19.5 16.3 12 21 12 21z"/></svg>
        传递爱心 · 寻找走失儿童
      </div>
      <p class="love-desc">在我们短暂分别的这几分钟里，您可以帮助扩散寻亲信息。<br>您的每一次关注，都可能是一个家庭团圆的希望。</p>
      <div class="love-links">
        <a class="love-btn" href="https://www.baobeihuijia.com/" target="_blank" rel="noopener">宝贝回家寻亲网</a>
        <a class="love-btn" href="https://www.rangaihuijia.com/" target="_blank" rel="noopener">让爱回家公益</a>
        <a class="love-btn" href="https://gongyi.qq.com/" target="_blank" rel="noopener">腾讯联合公益</a>
        <a class="love-btn" href="https://volunteer.cdn-go.cn/404/latest/404.html" target="_blank" rel="noopener">404寻亲计划</a>
      </div>
    </div>

    <div class="mnt-resume" id="mntResume">
      <span class="resume-label">预计恢复时间</span>
      <span class="resume-time" id="resumeTime"></span>
      <span class="resume-count" id="resumeCount"></span>
    </div>
  </div>

  <div class="mnt-foot">
    <p class="mnt-thanks">感谢您的理解与温情守候</p>
    <div class="mnt-tools">
      <button type="button" class="mnt-gift" onclick="playSurprise()">🎁 点我有惊喜</button>
      <a class="mnt-admin" href="?action=login">管理员入口</a>
    </div>
  </div>
</div>

<audio id="surpriseAudio" src="assets/audio/niganma.mp3" preload="none"></audio>
<script>
(function(){
  var RESUME_AT = <?= $resumeJson ?>;
  var ann = document.getElementById('mntAnnounce');
  if (ann && ann.textContent.trim() !== '') ann.classList.add('show');

  function parseDT(s){
    if(!s) return null;
    var m=/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?/.exec(String(s));
    if(!m) return null;
    var d=new Date(+m[1],+m[2]-1,+m[3],+m[4],+m[5],+(m[6]||0));
    return isNaN(d.getTime())?null:d;
  }
  var target=parseDT(RESUME_AT);
  var box=document.getElementById('mntResume');
  var timeEl=document.getElementById('resumeTime');
  var countEl=document.getElementById('resumeCount');
  if(target && box){
    box.classList.add('show');
    var p=function(n){return String(n).padStart(2,'0')};
    timeEl.textContent=p(target.getHours())+':'+p(target.getMinutes());
    function tick(){
      var remain=target.getTime()-Date.now();
      if(remain<=0){ countEl.textContent='即将恢复，请稍候刷新'; return; }
      var mins=Math.max(1,Math.ceil(remain/60000));
      if(mins>=60){
        var h=Math.floor(mins/60),m=mins%60;
        countEl.textContent=m?('约剩 '+h+' 小时 '+m+' 分'):('约剩 '+h+' 小时');
      }else{
        countEl.textContent='约剩 '+mins+' 分钟';
      }
    }
    tick();
    setInterval(tick,30000);
  }

  // 站点重新开放后自动刷新，无需访客手动刷新
  setInterval(function(){
    fetch('/api/site_status.php',{credentials:'same-origin'})
      .then(function(r){return r.json()})
      .then(function(d){
        if(d && d.data && d.data.closed===false){ location.reload(); }
      }).catch(function(){});
  },30000);
})();

function playSurprise(){
  var a=document.getElementById('surpriseAudio');
  a.currentTime=0;
  a.play().catch(function(){});
}
</script>
</body>
</html>
<?php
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
