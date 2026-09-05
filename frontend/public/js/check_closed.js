// 闭站检测 + 页面级维护提示 - 在需要保护的页面 head 中引入即可
// <script src="../js/check_closed.js?v=6"></script>
// 行为：
//   1. 全站闭站：非管理员跳 /maintenance 维护页；管理员注入顶部横幅（保留原逻辑）
//   2. 页面级关闭：本页面对应的后台开关被关闭时，就地弹出「正在维护」遮罩（管理员/超管放行）
(function () {
    // 静态页文件名 → 维护 key（与后台维护管理分组一致；非受控页如 admin*.php 不拦截）
    var KEY_BY_FILE = {
        'gallery.html': 'gallery-page',
        'artwork.html': 'artwork',
        'changelog.html': 'changelog',
        'contact.html': 'contact',
        'profile.html': 'profile',
        'extras.html': 'extras',
        'fortune.html': 'fortune',
        'clock.html': 'clock',
        'moodboard.html': 'moodboard',
        'spicy-meter.html': 'spicy-meter',
        'confession.html': 'confession',
        'rain.html': 'rain',
        'wuweiqiyue.html': 'wuweiqiyue',
        'secret.html': 'secret'
    };
    var PAGE_NAMES = {
        'gallery-page': '作品集页', artwork: '作品详情', changelog: '更新日志',
        extras: '小页面总览', fortune: '每日一筒', clock: '摸牌倒计时',
        moodboard: '心情板', 'spicy-meter': '牌运测试', confession: '告白墙',
        rain: '听雨', wuweiqiyue: '无畏契约准星生成器', secret: '悄悄话',
        games: '游戏中心', mahjong: '一键麻将', contact: '联系我们', profile: '个人中心'
    };
    function currentKey() {
        var m = location.pathname.match(/\/([^/]+)\.html$/);
        return (m && KEY_BY_FILE[m[1]]) ? KEY_BY_FILE[m[1]] : null;
    }
    function pageName(key) { return PAGE_NAMES[key] || '该页面'; }
    function isAdminRole(role) { return role === 'admin' || role === 'super_admin'; }

    // 就地维护提示遮罩（页面级，样式贴合站内弹窗）
    function showOverlay(key) {
        if (document.getElementById('pg-mnt-overlay')) return;
        var name = pageName(key);
        var ov = document.createElement('div');
        ov.id = 'pg-mnt-overlay';
        ov.style.cssText = 'position:fixed;inset:0;z-index:100000;display:flex;align-items:center;justify-content:center;padding:16px;background:rgba(10,12,18,.45);-webkit-backdrop-filter:blur(6px);backdrop-filter:blur(6px);font-family:"Segoe UI","PingFang SC","Microsoft YaHei",system-ui,sans-serif;';
        var card = document.createElement('div');
        card.style.cssText = 'width:100%;max-width:380px;text-align:center;padding:30px 26px 24px;border-radius:22px;background:#fdfbf7;border:1px solid rgba(140,180,197,.35);box-shadow:0 24px 60px -22px rgba(74,69,64,.3);';
        if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
            card.style.background = '#181c25';
            card.style.borderColor = 'rgba(140,180,197,.25)';
        }
        card.innerHTML =
            '<div style="width:60px;height:60px;margin:0 auto 12px;border-radius:18px;display:flex;align-items:center;justify-content:center;color:#c9a96e;background:rgba(201,169,110,.1);border:1px solid rgba(201,169,110,.25)">' +
              '<svg viewBox="0 0 48 48" width="38" height="38" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="24" cy="24" r="7"/><path d="M24 6v5M24 37v5M6 24h5M37 24h5M12 12l3.5 3.5M32.5 32.5L36 36M36 12l-3.5 3.5M15.5 32.5L12 36"/><circle cx="24" cy="24" r="2.4" fill="currentColor" stroke="none"/></svg>' +
            '</div>' +
            '<div style="font-size:.64rem;font-weight:700;letter-spacing:3px;text-transform:uppercase;color:#8cb4c5;margin-bottom:6px">Under Maintenance</div>' +
            '<h2 style="margin:0 0 8px;font-size:1.22rem;font-weight:800;color:#4a4540">「' + name + '」正在维护中</h2>' +
            '<p style="margin:0 0 18px;font-size:.9rem;line-height:1.8;color:#6b655e">该页面正在维护升级，暂时无法访问。工程师正在加急处理，请稍后再来看看～</p>' +
            '<div style="display:flex;justify-content:center;gap:10px;flex-wrap:wrap">' +
              '<a href="/" style="min-width:92px;padding:9px 18px;border-radius:999px;font-size:.88rem;font-weight:600;text-decoration:none;color:#4a4540;border:1px solid #e5e0d8">返回首页</a>' +
              '<button type="button" id="pgMntOk" style="min-width:92px;padding:9px 18px;border-radius:999px;font-size:.88rem;font-weight:600;cursor:pointer;border:none;background:#8cb4c5;color:#fff">知道了</button>' +
            '</div>';
        ov.appendChild(card);
        document.body.appendChild(ov);
        var okBtn = document.getElementById('pgMntOk');
        if (okBtn) okBtn.onclick = function () { ov.remove(); };
        // 暗色文字适配
        if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
            card.querySelector('h2').style.color = '#e8e4dc';
            card.querySelector('p').style.color = '#9a958d';
            card.querySelector('a').style.color = '#e8e4dc';
            card.querySelector('a').style.borderColor = '#2a2f3a';
        }
    }
    function injectBanner() {
        var banner = document.createElement('div');
        banner.id = 'maintenance-banner';
        banner.style.cssText = 'position:fixed;top:0;left:0;right:0;z-index:99999;background:linear-gradient(135deg,#8CB4C5,#6a9aaa);color:#fff;text-align:center;padding:6px;font-size:13px;font-family:system-ui,"PingFang SC",sans-serif';
        banner.textContent = '\u26A0 \u7F51\u7AD9\u7EF4\u62A4\u4E2D - \u4EC5\u7BA1\u7406\u5458\u53EF\u89C1';
        document.body.insertBefore(banner, document.body.firstChild);
        if (document.title.indexOf('[维护中]') === -1) {
            document.title = '[维护中] ' + document.title;
        }
    }

    // 全站状态（复用原 /api/admin/site_status.php）
    fetch('/api/admin/site_status.php', { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            var closed = !!(d && d.closed);
            function afterRole(role) {
                var isAdmin = isAdminRole(role);
                if (closed) {
                    if (isAdmin) {
                        injectBanner();
                        // 管理员继续检查页面级开关（便于预览提示，若被关仍展示）
                    } else {
                        window.location.href = '/maintenance';
                        return;
                    }
                }
                // 页面级维护检查
                var key = currentKey();
                if (!key) return;
                if (isAdmin) return; // 管理员放行页面级
                fetch('/api/maintenance.php', { credentials: 'same-origin' })
                    .then(function (r2) { return r2.json(); })
                    .then(function (mnt) {
                        if (mnt && mnt.pages && mnt.pages[key] === false) showOverlay(key);
                    })
                    .catch(function () {});
            }
            if (closed) {
                // 已闭站需先判断会话身份
                fetch('/api/check_session.php', { credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (s) { afterRole((s.user && s.user.role) || ''); })
                    .catch(function () { afterRole(''); });
            } else {
                afterRole('');
            }
        })
        .catch(function () {});
})();
