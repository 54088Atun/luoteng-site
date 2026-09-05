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
:root{
  --bg:#fdfbf7;--surface:rgba(255,253,250,.72);--border:rgba(140,180,197,.28);
  --text:#4a4540;--dim:#6b655e;--accent:#6fa4b8;--gold:#c9a96e;
  --shadow:0 24px 60px -22px rgba(74,69,64,.25);
}
@media (prefers-color-scheme:dark){
  :root{--bg:#0f1218;--surface:rgba(24,28,37,.72);--border:rgba(140,180,197,.22);--text:#e8e4dc;--dim:#9a958d;--accent:#8cb4c5;--gold:#d4b57a;--shadow:0 24px 60px -22px rgba(0,0,0,.55)}
}
body{
  min-height:100vh;
  font-family:"Segoe UI","PingFang SC","Microsoft YaHei",system-ui,sans-serif;
  background:
    radial-gradient(900px 420px at 12% 0%, rgba(140,180,197,.20), transparent 60%),
    radial-gradient(820px 460px at 100% 100%, rgba(201,169,110,.20), transparent 55%),
    var(--bg);
  color:var(--text);
  overflow-x:hidden;
}
.grid{
  position:fixed;inset:0;pointer-events:none;z-index:0;
  background-image:linear-gradient(rgba(120,130,140,.05) 1px,transparent 1px),linear-gradient(90deg,rgba(120,130,140,.05) 1px,transparent 1px);
  background-size:42px 42px;
  -webkit-mask-image:radial-gradient(ellipse at center,rgba(0,0,0,.7),transparent 82%);
  mask-image:radial-gradient(ellipse at center,rgba(0,0,0,.7),transparent 82%);
}
.orb{position:fixed;border-radius:50%;pointer-events:none;z-index:0;filter:blur(8px);opacity:.55}
.orb-a{width:340px;height:340px;left:-90px;top:-90px;background:radial-gradient(circle,rgba(140,180,197,.4),transparent 70%);animation:float 12s ease-in-out infinite}
.orb-b{width:300px;height:300px;right:-80px;bottom:-80px;background:radial-gradient(circle,rgba(201,169,110,.38),transparent 70%);animation:float 14s ease-in-out infinite reverse}
@keyframes float{0%,100%{transform:translate(0,0) scale(1)}50%{transform:translate(24px,-18px) scale(1.06)}}
.mnt{position:relative;z-index:1;min-height:100vh;display:flex;flex-direction:column;align-items:center;padding:26px 16px 24px}
.mnt-head{display:flex;align-items:center;gap:10px;margin-bottom:20px}
.mnt-head img{width:42px;height:42px;border-radius:50%;object-fit:cover;border:2px solid rgba(140,180,197,.35);box-shadow:0 4px 16px -4px rgba(140,180,197,.5)}
.mnt-brand{font-size:1.06rem;font-weight:700;line-height:1.25;display:flex;flex-direction:column}
.mnt-brand small{font-size:.68rem;font-weight:600;color:var(--dim);letter-spacing:2px;text-transform:uppercase}
.mnt-card{width:100%;max-width:640px;text-align:center;padding:34px 28px 26px;border-radius:26px;background:var(--surface);border:1px solid var(--border);box-shadow:var(--shadow);-webkit-backdrop-filter:blur(20px) saturate(150%);backdrop-filter:blur(20px) saturate(150%)}
.mnt-icon{width:76px;height:76px;margin:0 auto 14px;display:flex;align-items:center;justify-content:center;border-radius:22px;color:var(--accent);background:rgba(140,180,197,.1);border:1px solid rgba(140,180,197,.22)}
.gear{transform-origin:center;animation:spin 9s linear infinite}
@keyframes spin{to{transform:rotate(360deg)}}
.eyebrow{font-size:.68rem;font-weight:700;letter-spacing:4px;text-transform:uppercase;color:var(--gold);margin-bottom:6px}
.mnt-title{font-size:1.9rem;font-weight:800;letter-spacing:1px}
.mnt-sub{margin-top:8px;font-size:.95rem;color:var(--dim)}
.mnt-announce{display:none;margin:16px auto 0;max-width:480px;font-size:.88rem;line-height:1.8;background:rgba(201,169,110,.08);border:1px solid rgba(201,169,110,.3);border-radius:14px;padding:10px 14px;word-break:break-word}
.mnt-announce.show{display:block}
.cd{display:none;flex-wrap:wrap;justify-content:center;gap:12px;margin:24px auto 10px}
.cd.show{display:flex}
.cd-seg{min-width:70px;padding:12px 8px 10px;border-radius:16px;background:rgba(140,180,197,.07);border:1px solid var(--border)}
.cd-seg.ghost{opacity:.32}
.cd-num{display:block;font-size:1.95rem;font-weight:800;line-height:1.1;font-variant-numeric:tabular-nums;letter-spacing:1px;background:linear-gradient(135deg,var(--accent),var(--gold));-webkit-background-clip:text;background-clip:text;color:transparent}
.cd-label{display:block;margin-top:3px;font-size:.72rem;color:var(--dim)}
.resume{display:none;align-items:center;justify-content:center;gap:8px;flex-wrap:wrap;margin-top:4px;font-size:.9rem;color:var(--dim)}
.resume.show{display:flex}
.resume b{color:var(--text);font-size:1.05rem;font-variant-numeric:tabular-nums}
.idle{display:none;align-items:center;justify-content:center;gap:10px;margin-top:20px;font-size:.9rem;color:var(--dim)}
.idle.show{display:flex}
.spinner{width:14px;height:14px;border-radius:50%;border:2px solid rgba(140,180,197,.25);border-top-color:var(--accent);animation:spin .9s linear infinite}
.welfare{margin-top:22px;border-top:1px dashed rgba(201,169,110,.4);padding-top:14px}
.welfare-btn{display:inline-flex;align-items:center;gap:6px;background:none;border:none;cursor:pointer;font-size:.82rem;font-weight:600;color:var(--gold);padding:4px 10px;border-radius:999px;font-family:inherit}
.welfare-btn:hover{background:rgba(201,169,110,.12)}
.welfare-panel{display:none;margin-top:12px;padding:14px;border-radius:16px;background:rgba(140,180,197,.06);border:1px solid var(--border)}
.welfare-panel.open{display:block}
.welfare-desc{font-size:.82rem;color:var(--dim);line-height:1.7;margin-bottom:10px}
.welfare-links{display:flex;flex-wrap:wrap;justify-content:center;gap:8px}
.welfare-links a{font-size:.8rem;font-weight:600;color:var(--accent);text-decoration:none;border:1px solid rgba(140,180,197,.35);padding:6px 13px;border-radius:999px;transition:.2s}
.welfare-links a:hover{background:var(--accent);color:#fff;border-color:var(--accent)}
.mnt-foot{margin-top:auto;padding-top:26px;text-align:center;width:100%}
.thanks{font-size:.88rem;color:var(--dim);letter-spacing:3px;margin-bottom:10px}
.tools{display:flex;align-items:center;justify-content:center;gap:16px;flex-wrap:wrap;font-size:.78rem}
.tools a,.tools button{color:var(--dim);text-decoration:none;border-bottom:1px dashed rgba(150,145,140,.5);padding-bottom:1px;background:none;border-top:none;border-left:none;border-right:none;cursor:pointer;font-size:.78rem;font-family:inherit}
.tools a:hover,.tools button:hover{color:var(--accent);border-color:var(--accent)}
@media (max-width:520px){.mnt-card{padding:24px 16px 20px;border-radius:20px}.mnt-title{font-size:1.5rem}.cd-seg{min-width:56px}.cd-num{font-size:1.5rem}.cd{gap:8px}}
@media (prefers-reduced-motion:reduce){.gear,.orb,.spinner{animation:none}}
</style>
</head>
<body>
<div class="grid"></div>
<span class="orb orb-a"></span>
<span class="orb orb-b"></span>

<div class="mnt">
  <div class="mnt-head">
    <img src="css/images/logo/logo2D.png" alt="陆筒工作室">
    <div class="mnt-brand">陆筒工作室<small>Luto Studio</small></div>
  </div>

  <div class="mnt-card">
    <div class="mnt-icon">
      <svg viewBox="0 0 48 48" width="46" height="46" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><g class="gear"><circle cx="24" cy="24" r="7"/><path d="M24 4v6M24 38v6M4 24h6M38 24h6M10 10l4 4M34 34l4 4M38 10l-4 4M14 34l-4 4"/></g><circle cx="24" cy="24" r="2.6" fill="currentColor" stroke="none"/></svg>
    </div>
    <p class="eyebrow">Scheduled Maintenance</p>
    <h1 class="mnt-title">网站升级维护中</h1>
    <p class="mnt-sub">系统正在进行优化，稍后即恢复访问</p>
    <p class="mnt-announce" id="announce"><?= htmlspecialchars($announcement, ENT_QUOTES, 'UTF-8') ?></p>

    <div class="cd" id="cd">
      <div class="cd-seg" data-unit="d"><span class="cd-num" data-v="d">00</span><span class="cd-label">天</span></div>
      <div class="cd-seg" data-unit="h"><span class="cd-num" data-v="h">00</span><span class="cd-label">时</span></div>
      <div class="cd-seg" data-unit="m"><span class="cd-num" data-v="m">00</span><span class="cd-label">分</span></div>
      <div class="cd-seg" data-unit="s"><span class="cd-num" data-v="s">00</span><span class="cd-label">秒</span></div>
    </div>
    <div class="resume" id="resume">
      <span>预计恢复</span><b id="resumeClock"></b>
      <span class="cnt" id="cnt"></span>
    </div>
    <div class="idle" id="idle"><span class="spinner"></span><span>正在加紧处理，请稍候回来看看</span></div>

    <div class="welfare">
      <button type="button" class="welfare-btn" id="welfareBtn" aria-expanded="false">等待时，帮一个孩子回家</button>
      <div class="welfare-panel" id="welfarePanel">
        <p class="welfare-desc">您的一次转发，都可能点亮一个家庭团圆的希望。以下公益组织长期接收寻亲信息：</p>
        <div class="welfare-links">
          <a href="https://www.baobeihuijia.com/" target="_blank" rel="noopener">宝贝回家寻亲网</a>
          <a href="https://www.rangaihuijia.com/" target="_blank" rel="noopener">让爱回家公益</a>
          <a href="https://gongyi.qq.com/" target="_blank" rel="noopener">腾讯联合公益</a>
          <a href="https://volunteer.cdn-go.cn/404/latest/404.html" target="_blank" rel="noopener">404寻亲计划</a>
        </div>
      </div>
    </div>
  </div>

  <div class="mnt-foot">
    <p class="thanks">感谢您的理解与温情守候</p>
    <div class="tools">
      <button type="button" id="giftBtn">点我有惊喜</button>
      <a href="?action=login">管理员入口</a>
    </div>
  </div>
</div>

<audio id="giftAudio" src="assets/audio/niganma.mp3" preload="none"></audio>
<script>
(function(){
  var ann=document.getElementById('announce');
  if(ann && ann.textContent.trim()!=='') ann.classList.add('show');
  document.getElementById('giftBtn').onclick=function(){
    var a=document.getElementById('giftAudio');a.currentTime=0;a.play().catch(function(){});
  };
  var wb=document.getElementById('welfareBtn'),wp=document.getElementById('welfarePanel');
  wb.onclick=function(){
    var open=wp.classList.toggle('open');
    wb.setAttribute('aria-expanded',open?'true':'false');
    wb.firstChild.textContent = open?'收起公益信息':'等待时，帮一个孩子回家';
  };
  var resumeAt=<?= $resumeJson ?>;
  function parseDT(s){ if(!s) return null; var m=/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?/.exec(String(s)); if(!m) return null; var d=new Date(+m[1],+m[2]-1,+m[3],+m[4],+m[5],+(m[6]||0)); return isNaN(d.getTime())?null:d; }
  var target=parseDT(resumeAt);
  var cd=document.getElementById('cd');
  var idle=document.getElementById('idle');
  var pad=function(n){return String(n).padStart(2,'0')};
  var units={d:0,h:0,m:0,s:0};
  function tickSeg(){
    Object.keys(units).forEach(function(u){ var el=document.querySelector('[data-v="'+u+'"]'); if(el) el.textContent=pad(units[u]); });
  }
  if(target){
    var resume=document.getElementById('resume');
    var clockEl=document.getElementById('resumeClock');
    var cnt=document.getElementById('cnt');
    var t=target; clockEl.textContent=pad(t.getHours())+':'+pad(t.getMinutes());
    cd.classList.add('show'); resume.classList.add('show');
    function tick(){
      var ms=target.getTime()-Date.now();
      if(ms<=0){ units={d:0,h:0,m:0,s:0}; tickSeg(); cnt.textContent='即将恢复，请稍候'; return; }
      var ts=Math.floor(ms/1000);
      units.d=Math.floor(ts/86400); units.h=Math.floor(ts%86400/3600); units.m=Math.floor(ts%3600/60); units.s=ts%60;
      tickSeg();
      var daySeg=document.querySelector('[data-unit="d"]');
      if(daySeg){ daySeg.classList.toggle('ghost', units.d<=0); }
      if(ms<=0){ cnt.textContent='即将恢复，请稍候'; return; }
      var mins=Math.max(1,Math.ceil(ms/60000));
      if(mins>=60){ var hh=Math.floor(mins/60); cnt.textContent=(hh>=24?Math.floor(hh/24)+' 天 '+(hh%24)+' 小时后':hh+' 小时后'); }
      else cnt.textContent=mins+' 分钟后';
    }
    tick(); setInterval(tick,1000);
  } else {
    idle.classList.add('show');
  }
  // 站点重新开放后自动刷新
  setInterval(function(){
    fetch('/api/site_status.php',{credentials:'same-origin'}).then(function(r){return r.json()}).then(function(d){ if(d&&d.data&&d.data.closed===false){ location.reload(); } }).catch(function(){});
  },15000);
})();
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
