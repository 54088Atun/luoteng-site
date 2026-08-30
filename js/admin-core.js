// 管理后台 - 核心模块
// 依赖: 需先加载 ../js/api-utils.js（提供 window.api / window.apiPost）
// 加载顺序: admin-core → admin-dashboard → admin-users → admin-artworks → admin-comments → admin-logs → admin-content → admin-game

// 权限检查
let myRole = '';
(async function init() {
    const r = await api('/admin/check.php');
    if (!r.ok) { document.body.innerHTML = '<h2 style="text-align:center;margin-top:100px;">无权访问 / 请先登录</h2>'; return; }
    myRole = r.role;
    document.getElementById('adminInfo').textContent = r.role === 'super_admin' ? '超级管理员' : r.role === 'observer' ? '观察者' : '管理员';
    loadDashboard();
    fetchUnreadCount();
    initSiteToggle();
    if (myRole === 'observer') {
        var addBtn = document.getElementById('btnAddArtwork');
        if (addBtn) addBtn.style.display = 'none';
    } else {
        var usersNav = document.querySelector('.nav-item[data-page="users"]');
        if (usersNav) usersNav.style.display = '';
        var mysqlNav = document.querySelector('.nav-item[data-page="mysql"]');
        if (mysqlNav) mysqlNav.style.display = '';
        if (myRole === 'super_admin') {
            var edSec = document.getElementById('mysqlEditorSection');
            if (edSec) edSec.style.display = '';
        }
    }
    // 从子页面返回时恢复上次的页面
    var restorePage = sessionStorage.getItem('adminPage');
    if (restorePage) {
        sessionStorage.removeItem('adminPage');
        var targetNav = document.querySelector('.nav-item[data-page="' + restorePage + '"]');
        if (targetNav) {
            document.querySelectorAll('.nav-item').forEach(function(x) { x.classList.remove('active'); });
            targetNav.classList.add('active');
            document.querySelectorAll('.page').forEach(function(x) { x.classList.remove('active'); });
            var pageEl = document.getElementById('page-' + restorePage);
            if (pageEl) pageEl.classList.add('active');
            if (restorePage === 'dashboard') loadDashboard();
            if (restorePage === 'users') loadUsers();
            if (restorePage === 'artworks') loadArtworks();
            if (restorePage === 'comments') loadComments();
            if (restorePage === 'logs') loadLogs();
            if (restorePage === 'feedback') handleFeedbackPanel();
            if (restorePage === 'announce') handleAnnouncePanel();
            if (restorePage === 'changelog') handleChangelogPanel();
            if (restorePage === 'maintenance') handleMaintenancePanel();
            if (restorePage === 'mahjong') handleMahjongPanel();
        }
    }
})();

// 获取未读反馈数并更新徽章
async function fetchUnreadCount() {
    try {
        const r = await api('/feedback.php?action=unread_count');
        if (r.success) {
            const badge = document.getElementById('unreadBadge');
            if (badge) {
                if (r.count > 0) {
                    badge.textContent = r.count;
                    badge.style.display = 'inline-block';
                } else {
                    badge.style.display = 'none';
                }
            }
        }
    } catch(e) {}
}

// 一键闭站开关（仅超级管理员，与后端 site_status.php 权限一致）
async function initSiteToggle() {
    if (myRole !== 'super_admin') return;
    const toggle = document.getElementById('siteToggle');
    if (!toggle) return;
    try {
        const r = await api('/admin/site_status.php');
        if (r.closed) toggle.classList.add('closed');
        updateToggleLabel(toggle, r.closed);
        toggle.addEventListener('click', async function() {
            var isClosed = toggle.classList.contains('closed');
            var action = isClosed ? 'open' : 'close';
            var msg = isClosed ? '确定要开放站点吗？' : '确定要关闭站点吗？关闭后普通访客将看到维护页面。';
            if (!confirm(msg)) return;
            toggle.style.pointerEvents = 'none';
            toggle.style.opacity = '0.5';
            var res = await apiPost('/admin/site_status.php', { action: action });
            if (res.ok) {
                if (action === 'close') toggle.classList.add('closed');
                else toggle.classList.remove('closed');
                updateToggleLabel(toggle, res.closed);
            }
            toggle.style.pointerEvents = '';
            toggle.style.opacity = '';
        });
    } catch(e) {}
}
function updateToggleLabel(el, closed) {
    var lbl = el.querySelector('.toggle-label');
    if (lbl) lbl.textContent = closed ? '站点已关闭' : '站点运行中';
}

// 导航
document.querySelectorAll('.nav-item').forEach(el => {
    el.addEventListener('click', e => {
        if (el.hasAttribute('href') && el.getAttribute('href')) return;
        e.preventDefault();
        document.querySelectorAll('.nav-item').forEach(x => x.classList.remove('active'));
        el.classList.add('active');
        document.querySelectorAll('.page').forEach(x => x.classList.remove('active'));
        document.getElementById('page-' + el.dataset.page).classList.add('active');
        if (el.dataset.page === 'dashboard') loadDashboard();
        if (el.dataset.page === 'users') loadUsers();
        if (el.dataset.page === 'artworks') loadArtworks();
        if (el.dataset.page === 'comments') loadComments();
        if (el.dataset.page === 'logs') loadLogs();
        if (el.dataset.page === 'feedback') handleFeedbackPanel();
        if (el.dataset.page === 'announce') handleAnnouncePanel();
        if (el.dataset.page === 'changelog') handleChangelogPanel();
        if (el.dataset.page === 'maintenance') handleMaintenancePanel();
        if (el.dataset.page === 'mahjong') handleMahjongPanel();
        if (el.dataset.page === 'mysql') handleMysqlPanel();
    });
});

// === 通用工具函数 ===
function roleName(r) {
    return r === 'super_admin' ? '超级管理员' : r === 'admin' ? '管理员' : r === 'observer' ? '观察者' : '普通用户';
}

function esc(s) { return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

function escHtml(s) {
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

// 观察者敏感信息遮蔽
function maskName(s) { return myRole === 'observer' ? '用户***' : esc(s); }
function maskContact(s) { return myRole === 'observer' ? '***' : esc(s); }
function maskIP(s) { return myRole === 'observer' ? '***' : esc(s); }
function renderUserAvatar(avatar, nickname) {
    if (myRole === 'observer') {
        return '<span style="display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;border-radius:50%;background:var(--accent);color:#fff;font-size:12px;font-weight:700">用</span>';
    }
    if (avatar && (avatar.startsWith('/') || avatar.startsWith('http'))) {
        return '<img src="' + esc(avatar) + '" style="width:32px;height:32px;border-radius:50%;object-fit:cover;display:block" onerror="this.style.display=\'none\';this.nextElementSibling.style.display=\'inline-flex\'" alt=""><span style="display:none;align-items:center;justify-content:center;width:32px;height:32px;border-radius:50%;background:var(--accent);color:#fff;font-size:12px;font-weight:700">' + (esc(nickname) || '?')[0].toUpperCase() + '</span>';
    }
    return '<span style="display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;border-radius:50%;background:var(--accent);color:#fff;font-size:12px;font-weight:700">' + (esc(nickname) || '?')[0].toUpperCase() + '</span>';
}

function toast(msg, isError = false) {
    const t = document.createElement('div');
    t.className = 'toast' + (isError ? ' error' : '');
    t.textContent = msg;
    document.body.appendChild(t);
    setTimeout(() => t.remove(), 2600);
}

function formatTime(t) {
    if (!t) return '';
    return t.replace('T', ' ').substr(0, 16);
}

function actionName(a) {
    var map = {
        'login': '登录',
        'save_artwork': '新增作品',
        'update_artwork': '编辑作品',
        'delete_artwork': '删除作品',
        'delete_comment': '删除评论',
        'update_role': '修改角色',
        'delete_user': '删除用户',
        'update_user': '编辑用户',
    };
    return map[a] || a;
}

function formatDetail(detail) {
    if (!detail) return '—';
    try {
        var obj = JSON.parse(detail);
        return Object.entries(obj).map(function(kv) {
            return kv[0] + '=' + kv[1];
        }).join(', ');
    } catch(e) {
        return esc(detail);
    }
}
