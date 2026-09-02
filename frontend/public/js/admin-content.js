// 管理后台 - 内容管理模块（反馈 / 公告 / 维护）
// 依赖: admin-core.js（esc / toast / myRole）

// ===== 反馈管理 =====
let _feedbackInitialized = false;
async function handleFeedbackPanel() {
    if (_feedbackInitialized) { loadFeedbacks(); return; }
    _feedbackInitialized = true;
    loadFeedbacks();
    fetchSidebarUnread();
}

async function fetchSidebarUnread() {
    try {
        const r = await api('/feedback.php?action=unread_count');
        if (r.success || r.ok) {
            const badge = document.getElementById('feedCount');
            if (badge) {
                if (r.count > 0) {
                    badge.textContent = r.count + ' 条未读';
                    badge.style.display = 'inline-block';
                } else { badge.style.display = 'none'; }
            }
            const unreadBadge = document.getElementById('unreadBadge');
            if (unreadBadge) {
                if (r.count > 0) {
                    unreadBadge.textContent = r.count;
                    unreadBadge.style.display = 'inline-block';
                } else { unreadBadge.style.display = 'none'; }
            }
        }
    } catch(e) {}
}

async function loadFeedbacks() {
    const r = await api('/feedback.php?action=list');
    if (!r.success && !r.ok) {
        document.getElementById('feedbackEmpty').style.display = 'block';
        document.getElementById('feedbackTable').style.display = 'none';
        return;
    }
    const data = r.data || [];
    if (!data.length) {
        document.getElementById('feedbackEmpty').style.display = 'block';
        document.getElementById('feedbackTable').style.display = 'none';
        return;
    }
    document.getElementById('feedbackEmpty').style.display = 'none';
    document.getElementById('feedbackTable').style.display = '';

    const unreadCount = data.filter(function(f) { return f.is_read == 0; }).length;
    const badge = document.getElementById('feedCount');
    if (unreadCount > 0) {
        badge.style.display = 'inline-block';
        badge.textContent = unreadCount + ' 条未读';
    } else { badge.style.display = 'none'; }

    document.getElementById('feedbackBody').innerHTML = data.map(function(f, i) {
        var isUnread = f.is_read == 0;
        return '<tr class="feedback-row" onclick="toggleExpand(' + f.id + ')">'
            + '<td>' + (i + 1) + '</td>'
            + '<td>' + (f.user_id ? '<span class="badge-user">ID:' + f.user_id + '</span>' : '<span style="color:var(--text-dim);">游客</span>') + '</td>'
            + '<td>'
                + '<span class="feedback-content-preview">' + esc(f.content) + '</span>'
                + '<div class="feedback-content-full" id="fbFull-' + f.id + '">' + esc(f.content) + '</div>'
            + '</td>'
            + '<td>' + maskContact(f.contact) + '</td>'
            + '<td>' + f.created_at + '</td>'
            + '<td><span class="badge ' + (isUnread ? 'badge-unread' : 'badge-read') + '" id="fbStatus-' + f.id + '">' + (isUnread ? '未读' : '已读') + '</span></td>'
            + '<td>'
                + (isUnread && myRole !== 'observer' ? '<button class="btn btn-sm" onclick="markRead(' + f.id + ', event)">标记已读</button>' : '')
            + '</td>'
        + '</tr>';
    }).join('');
}

function toggleExpand(id) {
    var el = document.getElementById('fbFull-' + id);
    if (!el) return;
    el.classList.toggle('open');
}

async function markRead(id, event) {
    event.stopPropagation();
    var r = await apiPost('/feedback.php?action=read', { id: id });
    if (r.success || r.ok) {
        var statusEl = document.getElementById('fbStatus-' + id);
        if (statusEl) {
            statusEl.textContent = '已读';
            statusEl.className = 'badge badge-read';
        }
        event.target.parentElement.innerHTML = '';
        fetchSidebarUnread();
    } else {
        toast(r.message || r.msg || '操作失败', true);
    }
}

// ===== 公告管理 =====
let _announceInitialized = false;
async function handleAnnouncePanel() {
    if (_announceInitialized) { loadAnnouncements(); return; }
    _announceInitialized = true;
    loadAnnouncements();
    fetchAnnUnreadBadge();
}

async function fetchAnnUnreadBadge() {
    try {
        const r = await api('/feedback.php?action=unread_count');
        if (r.success || r.ok) {
            const badge = document.getElementById('unreadBadge');
            if (badge) {
                if (r.count > 0) {
                    badge.textContent = r.count;
                    badge.style.display = 'inline-block';
                } else { badge.style.display = 'none'; }
            }
        }
    } catch(e) {}
}

async function loadAnnouncements() {
    const r = await api('/announcement.php?action=all');
    if (!r.success && !r.ok) { annShowEmpty(r.message || r.msg || '加载失败'); return; }

    const data = r.data || [];
    if (!data.length) { annShowEmpty('暂无公告'); return; }

    document.getElementById('annEmpty').style.display = 'none';
    document.getElementById('annTable').style.display = '';

    document.getElementById('annBody').innerHTML = data.map(function(a) {
        var preview = a.content.length > 40 ? a.content.substring(0, 40) + '...' : a.content;
        return '<tr>'
            + '<td>' + a.id + '</td>'
            + '<td>' + esc(a.title) + '</td>'
            + '<td><span class="ann-content-preview" title="' + esc(a.content) + '">' + esc(preview) + '</span></td>'
            + '<td><span class="ann-status ' + (a.is_active == 1 ? 'ann-active' : 'ann-inactive') + '">' + (a.is_active == 1 ? '激活' : '关闭') + '</span></td>'
            + '<td>' + a.created_at + '</td>'
            + '<td>'
                + (myRole === 'observer' ? '<span style="color:var(--text-dim);font-size:0.78rem;">仅查看</span>' : (
                    '<button class="btn btn-sm" onclick="annShowEditModal(' + a.id + ', \'' + escJs(a.title) + '\', \'' + escJs(a.content) + '\')">编辑</button>'
                    + '<button class="btn btn-sm ' + (a.is_active == 1 ? 'btn-danger' : '') + '" onclick="annToggle(' + a.id + ', ' + a.is_active + ')">' + (a.is_active == 1 ? '关闭' : '激活') + '</button>'
                    + '<button class="btn btn-sm btn-danger" onclick="annDelete(' + a.id + ')">删除</button>'
                ))
            + '</td>'
        + '</tr>';
    }).join('');
}

function annShowEmpty(msg) {
    document.getElementById('annTable').style.display = 'none';
    var es = document.getElementById('annEmpty');
    es.style.display = 'block';
    es.querySelector('p').textContent = msg;
}

function annShowCreateModal() {
    document.getElementById('annId').value = '';
    document.getElementById('annTitle').value = '';
    document.getElementById('annContent').value = '';
    document.getElementById('annModalTitle').textContent = '新建公告';
    document.getElementById('annMsg').textContent = '';
    document.getElementById('annModal').classList.add('active');
}

function annShowEditModal(id, title, content) {
    document.getElementById('annId').value = id;
    document.getElementById('annTitle').value = title;
    document.getElementById('annContent').value = content;
    document.getElementById('annModalTitle').textContent = '编辑公告';
    document.getElementById('annMsg').textContent = '';
    document.getElementById('annModal').classList.add('active');
}

function annCloseModal() {
    document.getElementById('annModal').classList.remove('active');
}

async function annApiCall(path, method, data) {
    var opts = { method: method, headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.CSRF_TOKEN || '' }, credentials: 'same-origin' };
    if (data) opts.body = JSON.stringify(data);
    var res = await fetch('../api' + path, opts);
    try { return await res.json(); } catch(e) { return { ok: false, message: '服务器响应异常' }; }
}

async function annSubmit(e) {
    e.preventDefault();
    const id = document.getElementById('annId').value;
    const title = document.getElementById('annTitle').value.trim();
    const content = document.getElementById('annContent').value.trim();
    const msgEl = document.getElementById('annMsg');

    if (!title || !content) { msgEl.textContent = '标题和内容不能为空'; msgEl.style.color = '#8CB4C5'; return; }

    let r;
    if (id) {
        r = await annApiCall('/announcement.php', 'PUT', { id: parseInt(id), title, content });
    } else {
        r = await annApiCall('/announcement.php', 'POST', { title, content });
    }

    if (r.success || r.ok) {
        annCloseModal();
        loadAnnouncements();
        toast(id ? '公告已更新' : '公告已发布');
    } else {
        msgEl.textContent = r.message || r.msg || '操作失败';
        msgEl.style.color = '#8CB4C5';
    }
}

async function annToggle(id, currentActive) {
    var action = currentActive == 1 ? '关闭' : '激活';
    if (!confirm('确定' + action + '该公告？')) return;
    const r = await annApiCall('/announcement.php', 'PUT', { id: id, is_active: currentActive == 1 ? 0 : 1 });
    if (r.success) {
        loadAnnouncements();
        toast('公告已' + action);
    } else {
        toast(r.message || '操作失败', true);
    }
}

async function annDelete(id) {
    if (!confirm('确定删除该公告？此操作不可撤销。')) return;
    const r = await annApiCall('/announcement.php', 'DELETE', { id: id });
    if (r.success) {
        loadAnnouncements();
        toast('公告已删除');
    } else {
        toast(r.message || '操作失败', true);
    }
}

function escJs(s) { return String(s).replace(/\\/g, '\\\\').replace(/"/g, '\\"').replace(/\n/g, '\\n'); }

// ===== 维护管理 =====
async function handleMaintenancePanel() {
    // 清空上次渲染，每次进入都重新拉取最新状态
    document.getElementById('pageToggles').innerHTML = '';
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
        {key:'mahjong', name:'一键麻将', path:'pages/games/mahjong.html'},
        {key:'artwork', name:'作品详情', path:'pages/artwork.html'},
        {key:'extras', name:'小小众导航', path:'pages/extras.html'},
        {key:'gallery-page', name:'作品集画廊', path:'pages/gallery.html'},
        {key:'profile', name:'个人中心', path:'pages/profile.html'},
        {key:'secret', name:'秘密页面', path:'pages/secret.html'}
    ];

    var state = await api('/admin/maintenance.php');
    if (!state.ok) { toast('加载状态失败', true); return; }

    function setToggleState(el, on, labelOn, labelOff) {
        if (on) {
            el.classList.remove('closed');
            el.querySelector('.toggle-label').textContent = labelOn;
        } else {
            el.classList.add('closed');
            el.querySelector('.toggle-label').textContent = labelOff;
        }
    }

    // 全站闭站仅超级管理员可见（后端已强制校验）
    var siteBox = document.getElementById('toggle-site');
    if (siteBox) siteBox = siteBox.closest('.section-box');
    if (siteBox && myRole !== 'super_admin') {
        siteBox.style.display = 'none';
    }

    var el = document.getElementById('toggle-site');
    setToggleState(el, !state.site_closed, '站点运行中', '站点已关闭');

    el = document.getElementById('toggle-gallery');
    setToggleState(el, state.maintenance.gallery, '运行中', '已关闭');

    // 页面的 escHtml
    function escHtml(s) { return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

    var html = '';
    for (var i = 0; i < pagesConfig.length; i++) {
        var p = pagesConfig[i];
        var enabled = state.maintenance.pages[p.key];
        var cls = enabled ? '' : ' closed';
        var label = enabled ? '运行中' : '已关闭';
        html +=
        '<div class="toggle-row">' +
            '<div class="toggle-info">' +
                '<span class="toggle-name">' + escHtml(p.name) + '</span>' +
                '<span class="toggle-path">' + escHtml(p.path) + '</span>' +
            '</div>' +
            '<div class="site-toggle' + cls + '" id="toggle-' + p.key + '" onclick="maintToggleSwitch(\'pages.' + p.key + '\')">' +
                '<div class="toggle-track"><div class="toggle-thumb"></div></div>' +
                '<span class="toggle-label">' + label + '</span>' +
            '</div>' +
        '</div>';
    }
    document.getElementById('pageToggles').innerHTML = html;

    if (myRole === 'observer') {
        var toggles = document.querySelectorAll('#page-maintenance .site-toggle');
        for (var j = 0; j < toggles.length; j++) {
            toggles[j].style.pointerEvents = 'none';
            toggles[j].style.opacity = '0.6';
        }
        toast('观察者仅可查看，无操作权限');
    }
}

async function maintToggleSwitch(target) {
    var r = await apiPost('/admin/maintenance.php', {action:'toggle', target:target});
    if (!r.ok) {
        toast(r.message || r.msg || '操作失败', true);
        return;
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
    if (target === 'site') {
        var el = document.getElementById('toggle-site');
        setToggleState(el, !r.site_closed, '站点运行中', '站点已关闭');
    } else if (target === 'gallery') {
        var el = document.getElementById('toggle-gallery');
        setToggleState(el, r.gallery, '运行中', '已关闭');
    } else if (target.indexOf('pages.') === 0) {
        var pageKey = target.replace('pages.', '');
        var el = document.getElementById('toggle-' + pageKey);
        setToggleState(el, r.enabled, '运行中', '已关闭');
    }
}
