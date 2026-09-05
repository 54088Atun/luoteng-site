// 闭站检测 - 在需要保护的页面 head 中引入即可
// <script src="../js/check_closed.js?v=5"></script>
(function () {
    // 使用绝对路径，消除相对路径解析歧义
    fetch('/api/admin/site_status.php', { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            if (!d.closed) return; // 未闭站，什么都不做

            // 第二步：已闭站，检查当前用户身份
            fetch('/api/check_session.php', { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (s) {
                    // check_session 返回结构：{ ok, logged_in, user: { id, role, ... } }
                    var role = (s.user && s.user.role) || '';
                    if (role === 'admin' || role === 'super_admin') {
                        // 管理员：注入固定顶部横幅
                        var banner = document.createElement('div');
                        banner.id = 'maintenance-banner';
                        banner.style.cssText = 'position:fixed;top:0;left:0;right:0;z-index:99999;background:linear-gradient(135deg,#8CB4C5,#6a9aaa);color:#fff;text-align:center;padding:6px;font-size:13px;font-family:system-ui,"PingFang SC",sans-serif';
                        banner.textContent = '\u26A0 \u7F51\u7AD9\u7EF4\u62A4\u4E2D - \u4EC5\u7BA1\u7406\u5458\u53EF\u89C1';
                        document.body.insertBefore(banner, document.body.firstChild);
                        // 修改 document.title
                        if (document.title.indexOf('[维护中]') === -1) {
                            document.title = '[维护中] ' + document.title;
                        }
                    } else {
                        // 非管理员：进入统一维护页（Vue SPA /maintenance 路由）
                        window.location.href = '/maintenance';
                    }
                })
                .catch(function () {
                    // check_session 失败（未登录等），进入统一维护页
                    window.location.href = '/maintenance';
                });
        })
        .catch(function () {});
})();
