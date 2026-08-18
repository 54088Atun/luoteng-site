<?php include __DIR__ . '/../check_closed.php'; ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>维护管理 - 陆筒工作室</title>
    <meta name="description" content="陆筒工作室维护管理后台。">
    <meta name="robots" content="noindex, nofollow">

    <link rel="stylesheet" href="../css/admin.css?v=13">
    <script>window.CSRF_TOKEN = '<?php if(empty($_SESSION["csrf_token"])) $_SESSION["csrf_token"]=bin2hex(random_bytes(32)); echo $_SESSION["csrf_token"]; ?>';</script>
    <script src="../js/api-utils.js?v=3"></script>
    <style>
        .section-box {
            background: var(--bg-card); border: 1px solid var(--border);
            border-radius: 10px; padding: 24px; margin-bottom: 20px;
        }
        .section-box h2 { font-size: 1.1rem; margin-bottom: 16px; color: var(--text); }
        .section-box h3 { font-size: 0.95rem; margin-bottom: 14px; color: var(--text-dim); font-weight: 400; }

        .toggle-row {
            display: flex; align-items: center; justify-content: space-between;
            padding: 12px 16px; border-bottom: 1px solid var(--border);
            transition: background 0.15s;
        }
        .toggle-row:last-child { border-bottom: none; }
        .toggle-row:hover { background: rgba(140,180,197,0.04); }
        .toggle-info { display: flex; flex-direction: column; gap: 2px; }
        .toggle-name { font-size: 0.92rem; font-weight: 600; }
        .toggle-path { font-size: 0.75rem; color: var(--text-dim); }

        .site-toggle {
            display: flex; align-items: center; gap: 10px; cursor: pointer; user-select: none;
        }
        .site-toggle .toggle-track {
            width: 36px; height: 20px; background: var(--border);
            border-radius: 10px; position: relative; transition: background .25s; flex-shrink: 0;
        }
        .site-toggle .toggle-thumb {
            width: 14px; height: 14px; background: #fff;
            border-radius: 50%; position: absolute; top: 3px; left: 3px; transition: left .25s;
        }
        .site-toggle.closed .toggle-track { background: var(--accent); box-shadow: 0 0 8px var(--accent-glow); }
        .site-toggle.closed .toggle-thumb { left: 19px; }
        .site-toggle .toggle-label {
            font-size: 0.85rem; color: var(--text-dim); white-space: nowrap; min-width: 90px;
        }
        .site-toggle.closed .toggle-label { color: var(--accent); }
    </style>
    <script src="../js/check_closed.js?v=4"></script>
</head>
<body>

<div class="admin-layout">
    <?php $active_page='maintenance'; include __DIR__ . '/sidebar.php'; ?>

    <main class="admin-main">
        <div class="page active">
            <h1 class="page-title">维护管理</h1>

            <!-- 全站闭站开关 -->
            <div class="section-box">
                <h2>全站控制</h2>
                <div class="toggle-row">
                    <div class="toggle-info">
                        <span class="toggle-name">全站闭站</span>
                    </div>
                    <div class="site-toggle" id="toggle-site" onclick="toggleSwitch('site')">
                        <div class="toggle-track"><div class="toggle-thumb"></div></div>
                        <span class="toggle-label">站点运行中</span>
                    </div>
                </div>
            </div>

            <!-- 作品集开关 -->
            <div class="section-box">
                <h2>作品集</h2>
                <div class="toggle-row">
                    <div class="toggle-info">
                        <span class="toggle-name">作品集</span>
                        <span class="toggle-path">首页 gallery 区域</span>
                    </div>
                    <div class="site-toggle" id="toggle-gallery" onclick="toggleSwitch('gallery')">
                        <div class="toggle-track"><div class="toggle-thumb"></div></div>
                        <span class="toggle-label">运行中</span>
                    </div>
                </div>
            </div>

            <!-- 小小众小页面 -->
            <div class="section-box">
                <h2>小小众小页面</h2>
                <div id="pageToggles"></div>
            </div>
        </div>
    </main>
</div>

<script>
console.log('%c admin_maintenance v1 %c loaded', 'background:#8CB4C5;color:#fff;padding:2px 6px;border-radius:3px', '');

var pagesConfig = [
    {key:'fortune', name:'每日一筒', path:'pages/fortune.html'},
    {key:'clock', name:'摸牌倒计时', path:'pages/clock.html'},
    {key:'moodboard', name:'心情板', path:'pages/moodboard.html'},
    {key:'spicy-meter', name:'牌运测试', path:'pages/spicy-meter.html'},
    {key:'confession', name:'告白墙', path:'pages/confession.html'},
    {key:'rain', name:'听雨', path:'pages/rain.html'},
    {key:'wuweiqiyue', name:'无畏契约准星生成器', path:'pages/wuweiqiyue.html'},
    {key:'games', name:'经典小游戏合集', path:'pages/games/index.php'},
    {key:'contact', name:'联系我们', path:'pages/contact.html'},
    {key:'mahjong', name:'一键麻将', path:'pages/games/mahjong.html'}
];

var maintenanceState = {};

async function safeJson(res) {
    var text = await res.text();
    try { return JSON.parse(text); }
    catch(e) { return {ok:false, message:'服务器响应异常'}; }
}

async function apiGet(path) {
    var res = await fetch('../api' + path, {credentials:'same-origin'});
    return safeJson(res);
}

async function apiCall(path, method, data) {
    var opts = {method:method, headers:{'Content-Type':'application/json','X-CSRF-Token': window.CSRF_TOKEN || ''}, credentials:'same-origin'};
    if (data) opts.body = JSON.stringify(data);
    var res = await fetch('../api' + path, opts);
    return safeJson(res);
}

function setToggleState(el, on, labelOn, labelOff) {
    if (on) {
        el.classList.remove('closed');
        el.querySelector('.toggle-label').textContent = labelOn;
    } else {
        el.classList.add('closed');
        el.querySelector('.toggle-label').textContent = labelOff;
    }
}

async function toggleSwitch(target) {
    var r = await apiPost('/admin/maintenance.php', {action:'toggle', target:target});
    if (!r.ok) {
        alert(r.message || r.msg || '操作失败');
        return;
    }

    if (target === 'site') {
        maintenanceState.site_closed = r.site_closed;
        var el = document.getElementById('toggle-site');
        setToggleState(el, !r.site_closed, '站点运行中', '站点已关闭');
    } else if (target === 'gallery') {
        maintenanceState.maintenance.gallery = r.gallery;
        var el = document.getElementById('toggle-gallery');
        setToggleState(el, r.gallery, '运行中', '已关闭');
    } else if (target.indexOf('pages.') === 0) {
        var pageKey = target.replace('pages.', '');
        maintenanceState.maintenance.pages[pageKey] = r.enabled;
        var el = document.getElementById('toggle-' + pageKey);
        setToggleState(el, r.enabled, '运行中', '已关闭');
    }
}

function renderPageToggles() {
    var html = '';
    for (var i = 0; i < pagesConfig.length; i++) {
        var p = pagesConfig[i];
        var enabled = maintenanceState.maintenance.pages[p.key];
        var cls = enabled ? '' : ' closed';
        var label = enabled ? '运行中' : '已关闭';
        html +=
        '<div class="toggle-row">' +
            '<div class="toggle-info">' +
                '<span class="toggle-name">' + escHtml(p.name) + '</span>' +
                '<span class="toggle-path">' + escHtml(p.path) + '</span>' +
            '</div>' +
            '<div class="site-toggle' + cls + '" id="toggle-' + p.key + '" onclick="toggleSwitch(\'pages.' + p.key + '\')">' +
                '<div class="toggle-track"><div class="toggle-thumb"></div></div>' +
                '<span class="toggle-label">' + label + '</span>' +
            '</div>' +
        '</div>';
    }
    document.getElementById('pageToggles').innerHTML = html;
}

function escHtml(s) { return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

function toast(msg, isError) {
    var t = document.createElement('div');
    t.className = 'toast' + (isError ? ' error' : '');
    t.textContent = msg;
    document.body.appendChild(t);
    setTimeout(function(){ t.remove(); }, 2600);
}

(async function init() {
    var r = await api('/check_session.php');
    if (!r.ok || !r.logged_in) {
        document.body.innerHTML = '<h2 style="text-align:center;margin-top:100px;color:#8CB4C5;">请先登录</h2>';
        setTimeout(function(){ window.location.href = '../index.html?action=login'; }, 1500);
        return;
    }
    if (r.user.role !== 'admin' && r.user.role !== 'super_admin' && r.user.role !== 'observer') {
        document.body.innerHTML = '<h2 style="text-align:center;margin-top:100px;color:#8CB4C5;">无权访问，仅管理员可查看</h2>';
        setTimeout(function(){ window.location.href = '../index.html'; }, 1500);
        return;
    }

    var roleDisplay = r.user.role === 'super_admin' ? '超级管理员' : r.user.role === 'observer' ? '观察者' : '管理员';
    document.getElementById('adminInfo').textContent = roleDisplay;
    window._isObserver = r.user.role === 'observer';
    if (!window._isObserver) {
        var usersLink = document.querySelector('.sidebar-nav a[onclick*="adminPage\'"][onclick*="users"]');
        if (usersLink) usersLink.style.display = '';
    }

    // 加载状态
    var state = await api('/admin/maintenance.php');
    if (!state.ok) { toast('加载状态失败', true); return; }
    maintenanceState = state;

    // 渲染全站开关
    var el = document.getElementById('toggle-site');
    setToggleState(el, !state.site_closed, '站点运行中', '站点已关闭');

    // 渲染作品集开关
    el = document.getElementById('toggle-gallery');
    setToggleState(el, state.maintenance.gallery, '运行中', '已关闭');

    // 渲染小页面列表
    renderPageToggles();

    // 观察者禁止点击开关
    if (window._isObserver) {
        var toggles = document.querySelectorAll('.site-toggle');
        for (var i = 0; i < toggles.length; i++) {
            toggles[i].style.pointerEvents = 'none';
            toggles[i].style.opacity = '0.6';
        }
        toast('观察者仅可查看，无操作权限');
    }
})();
</script>

</body>
</html>
