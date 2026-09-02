// 管理后台
// 依赖: 需先加载 ../js/api-utils.js（提供 window.api / window.apiPost）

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
        if (el.dataset.page === 'maintenance') handleMaintenancePanel();
        if (el.dataset.page === 'mahjong') handleMahjongPanel();
        if (el.dataset.page === 'mysql') handleMysqlPanel();
    });
});

// 数据概览
async function loadDashboard() {
    const r = await api('/admin/dashboard.php');
    if (!r.ok) return;
    const d = r.data;
    animateCount('statUsers', d.stats.total_users);
    animateCount('statAdmins', d.stats.admin_count);
    animateCount('statVisits', d.stats.total_visits);
    animateCount('statToday', d.stats.today_visits);
    animateCount('statArtworks', d.stats.total_artworks);
    animateCount('statComments', d.stats.total_comments);

    document.getElementById('recentUsers').innerHTML = d.recent_users.map(u => `
        <tr><td>${maskName(u.nickname)}</td><td>${maskName(u.username)}</td><td><span class="tag tag-${u.role==='super_admin'?'super':u.role==='admin'?'admin':u.role==='observer'?'observer':'user'}">${roleName(u.role)}</span></td><td>${u.created_at}</td></tr>
    `).join('');

    document.getElementById('recentVisits').innerHTML = d.recent_visits.map(v => `
        <tr><td>${maskName(v.nickname)}</td><td>${esc(v.page_name)}</td><td>${v.visited_at}</td></tr>
    `).join('');

    document.getElementById('recentLogs').innerHTML = d.recent_logs.map(l => `
        <tr><td>${esc(l.admin_name)}</td><td>${actionName(l.action)}</td><td>${l.created_at}</td></tr>
    `).join('');

    // ECharts 图表
    renderRoleChart(d.role_dist);
    renderDailyChart(d.daily_visits);
}

function renderRoleChart(roleDist) {
    if (typeof echarts === 'undefined') return;
    var dom = document.getElementById('chartRole');
    if (!dom) return;
    var chart = echarts.init(dom);
    var names = roleDist.map(function(r) { return roleName(r.role); });
    var data = roleDist.map(function(r) { return { name: roleName(r.role), value: parseInt(r.cnt) }; });
    chart.setOption({
        tooltip: { trigger: 'item' },
        legend: { bottom: 0, textStyle: { color: '#aaa' } },
        color: ['#8CB4C5', '#3498db', '#27ae60', '#f39c12', '#9b59b6'],
        series: [{
            type: 'pie',
            radius: ['45%', '72%'],
            center: ['50%', '46%'],
            avoidLabelOverlap: false,
            itemStyle: { borderRadius: 4, borderColor: 'transparent', borderWidth: 3 },
            label: { color: '#ccc', fontSize: 13 },
            emphasis: { scaleSize: 10 },
            data: data
        }]
    });
    window.addEventListener('resize', function() { chart.resize(); });
}

function renderDailyChart(dailyVisits) {
    if (typeof echarts === 'undefined') return;
    var dom = document.getElementById('chartDaily');
    if (!dom) return;
    var chart = echarts.init(dom);
    var dates = dailyVisits.map(function(v) { return v.date.substring(5); });
    var values = dailyVisits.map(function(v) { return parseInt(v.cnt); });
    chart.setOption({
        tooltip: { trigger: 'axis' },
        grid: { left: '3%', right: '4%', bottom: '10%', top: '8%', containLabel: true },
        xAxis: {
            type: 'category', boundaryGap: false,
            data: dates,
            axisLine: { lineStyle: { color: '#444' } },
            axisLabel: { color: '#999' }
        },
        yAxis: {
            type: 'value', minInterval: 1,
            axisLabel: { color: '#999' },
            splitLine: { lineStyle: { color: '#2a2a2a' } }
        },
        series: [{
            type: 'line',
            smooth: true,
            symbol: 'circle',
            symbolSize: 8,
            data: values,
            lineStyle: { width: 3, color: new echarts.graphic.LinearGradient(0,0,1,0,[
                {offset:0, color:'#27ae60'},{offset:1, color:'#3498db'}
            ])},
            itemStyle: { color: '#3498db' },
            areaStyle: {
                color: new echarts.graphic.LinearGradient(0,0,0,1,[
                    {offset:0, color:'rgba(39,174,96,0.35)'},
                    {offset:1, color:'rgba(39,174,96,0.02)'}
                ])
            }
        }]
    });
    window.addEventListener('resize', function() { chart.resize(); });
}

function animateCount(id, target) {
    var el = document.getElementById(id);
    if (!el) return;
    var current = 0;
    var step = Math.max(1, Math.floor(target / 40));
    var timer = setInterval(function() {
        current += step;
        if (current >= target) { current = target; clearInterval(timer); }
        el.textContent = current;
    }, 25);
}

// 用户管理
let userPage = 1;

// 作品管理
let artworkPage = 1;
async function loadUsers(page = 1) {
    userPage = page;
    const search = document.getElementById('userSearch').value;
    const role = document.getElementById('roleFilter').value;
    const params = new URLSearchParams({ page, search, role });
    const r = await api('/admin/users.php?' + params.toString());
    if (!r.ok) return;

    document.getElementById('userTable').innerHTML = r.users.map(u => `
        <tr>
            <td>${u.id}</td>
            <td>${esc(u.username)}</td>
            <td>${esc(u.nickname)}</td>
            <td>${esc(u.phone)}</td>
            <td>${esc(u.email)}</td>
            <td><span class="tag tag-${u.role==='super_admin'?'super':u.role==='admin'?'admin':u.role==='observer'?'observer':'user'}">${roleName(u.role)}</span></td>
            <td>${u.created_at}</td>
            <td>
                ${myRole === 'observer' ? '<span style="color:var(--text-dim);font-size:0.78rem;">仅查看</span>' : myRole === 'super_admin' ? `<button class="btn btn-outline btn-sm" onclick="openUserEdit(${u.id},'${esc(u.username)}','${esc(u.nickname)}','${esc(u.phone)}','${esc(u.email)}','${u.role}')">编辑</button>` : '<span style="color:var(--text-dim);font-size:0.78rem;">仅查看</span>'}
                ${myRole === 'super_admin' && u.role !== 'super_admin' ? `<button class="btn btn-sm btn-danger" onclick="deleteUser(${u.id},'${esc(u.username)}')">删除</button>` : ''}
            </td>
        </tr>
    `).join('');

    const totalPages = Math.ceil(r.total / r.per_page);
    const pag = document.getElementById('userPagination');
    pag.innerHTML = `
        <button ${userPage <= 1 ? 'disabled' : ''} onclick="loadUsers(${userPage - 1})">上一页</button>
        <span>${userPage} / ${totalPages || 1}</span>
        <button ${userPage >= totalPages ? 'disabled' : ''} onclick="loadUsers(${userPage + 1})">下一页</button>
    `;
}

// 用户编辑弹窗
function openUserEdit(id, username, nickname, phone, email, role) {
    document.getElementById('editUserId').value = id;
    document.getElementById('editUsername').value = username;
    document.getElementById('editNickname').value = nickname;
    document.getElementById('editPhone').value = phone || '';
    document.getElementById('editEmail').value = email || '';
    document.getElementById('editRole').value = role;
    document.getElementById('userEditModal').classList.add('active');
    document.getElementById('userEditMsg').textContent = '';
}

function closeUserEdit() {
    document.getElementById('userEditModal').classList.remove('active');
}

async function saveUserEdit(e) {
    e.preventDefault();
    const id = document.getElementById('editUserId').value;
    const body = {
        action: 'update_user',
        user_id: parseInt(id),
        username: document.getElementById('editUsername').value.trim(),
        nickname: document.getElementById('editNickname').value.trim(),
        phone: document.getElementById('editPhone').value.trim(),
        email: document.getElementById('editEmail').value.trim(),
        role: document.getElementById('editRole').value
    };
    const r = await apiPost('/admin/users.php', body);
    const msg = document.getElementById('userEditMsg');
    if (r.ok) {
        closeUserEdit();
        loadUsers(userPage);
        toast('用户信息已更新');
    } else {
        msg.style.color = '#8CB4C5';
        msg.textContent = r.msg;
    }
}

async function deleteUser(id, username) {
    if (!confirm('确定删除用户「' + username + '」？此操作不可撤销。')) return;
    const r = await apiPost('/admin/users.php', { action: 'delete_user', user_id: id });
    if (r.ok) { loadUsers(userPage); toast('用户已删除'); }
    else toast(r.msg, true);
}

function roleName(r) {
    return r === 'super_admin' ? '超级管理员' : r === 'admin' ? '管理员' : r === 'observer' ? '观察者' : '普通用户';
}

function esc(s) { return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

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


async function loadArtworks(page = 1) {
    artworkPage = page;
    const search = document.getElementById('artworkSearch').value.trim();
    const status = document.getElementById('artworkStatusFilter').value;
    let params = '?page=' + page;
    if (search) params += '&search=' + encodeURIComponent(search);
    if (status) params += '&status=' + encodeURIComponent(status);

    const r = await api('/admin/artworks.php' + params);
    if (!r.ok) { toast(r.msg, true); return; }

    const tbody = document.getElementById('artworkTable');
    tbody.innerHTML = r.artworks.map(a => `
        <tr>
            <td>${a.id}</td>
            <td>${esc(a.title)}</td>
            <td>${a.category}</td>
            <td>
                <select onchange="toggleArtworkStatus(${a.id}, this.value)" style="font-size:12px;padding:4px;" ${myRole === 'observer' ? 'disabled' : ''}>
                    <option value="published" ${a.status === 'published' ? 'selected' : ''}>已发布</option>
                    <option value="draft" ${a.status === 'draft' ? 'selected' : ''}>草稿</option>
                    <option value="hidden" ${a.status === 'hidden' ? 'selected' : ''}>隐藏</option>
                </select>
            </td>
            ${myRole === 'observer' ? '<td>—</td>' : `
            <td style="white-space:nowrap;">
                <button class="btn btn-sm" style="padding:2px 6px;font-size:11px;min-width:28px;" onclick="moveArtwork(${a.id},'up')" title="上移">↑</button>
                <button class="btn btn-sm" style="padding:2px 6px;font-size:11px;min-width:28px;" onclick="moveArtwork(${a.id},'down')" title="下移">↓</button>
            </td>`}
            <td>${a.created_at}</td>
            ${myRole === 'observer' ? '' : `
            <td>
                <button class="btn" style="padding:4px 10px;font-size:12px;" onclick="showArtworkForm(${a.id})">编辑</button>
                <button class="btn btn-danger" style="padding:4px 10px;font-size:12px;" onclick="deleteArtwork(${a.id})">删除</button>
            </td>`}
        </tr>
    `).join('');

    let pagHTML = '';
    const totalPages = Math.ceil(r.total / r.per_page);
    for (let i = 1; i <= totalPages; i++) {
        pagHTML += `<button class="btn" style="padding:4px 10px;margin:2px;${i === page ? 'font-weight:bold;background:var(--accent);color:#fff;' : ''}" onclick="loadArtworks(${i})">${i}</button>`;
    }
    document.getElementById('artworkPagination').innerHTML = pagHTML;
}

async function toggleArtworkStatus(id, status) {
    const r = await api('/admin/artworks.php', { method: 'PATCH', body: { id, status } });
    if (!r.ok) { toast(r.msg, true); loadArtworks(artworkPage); }
}

async function deleteArtwork(id) {
    if (!confirm('确定删除该作品？')) return;
    const r = await api('/admin/artworks.php?id=' + id, { method: 'DELETE' });
    if (!r.ok) { toast(r.msg, true); return; }
    loadArtworks(artworkPage);
    toast('作品已删除');
}

async function moveArtwork(id, direction) {
    const r = await apiPost('/admin/artworks.php', { action: 'reorder', id: id, direction: direction });
    if (!r.ok) { toast(r.msg, true); return; }
    loadArtworks(artworkPage);
    toast('排序已更新');
}

let editingArtworkId = null;
let multiImageList = [];

function getFileName(url) {
    try { const parts = new URL(url).pathname.split('/'); return parts[parts.length - 1] || url; } catch { return url; }
}

function renderMultiImages() {
    const grid = document.getElementById('multiImageGrid');
    if (!grid) return;
    grid.innerHTML = multiImageList.map((img, i) => `
        <div class="image-file-item">
            <span class="file-link" onclick="window.open('${img.image_url}','_blank')" title="点击预览">${getFileName(img.image_url)}</span>
            <button class="del-btn" onclick="removeImage(${i})">×</button>
        </div>
    `).join('');
}

async function removeImage(idx) {
    const img = multiImageList[idx];
    if (!img) return;
    if (img.id) {
        const r = await api('/admin/artwork_images.php?id=' + img.id, { method: 'DELETE' });
        if (!r.ok) { toast(r.msg, true); return; }
    }
    multiImageList.splice(idx, 1);
    renderMultiImages();
    toast('已移除');
}

function showArtworkForm(id) {
    document.getElementById('artworkModal').classList.add('active');
    multiImageList = [];
    document.getElementById('multiImageGrid').innerHTML = '';
    document.getElementById('artworkImagesInput').value = '';

    if (id) {
        editingArtworkId = id;
        document.getElementById('artworkModalTitle').textContent = '编辑作品';
        api('/admin/artworks.php?id=' + id).then(r => {
            const a = r.artwork;
            if (!a) return;
            document.getElementById('artworkId').value = a.id;
            document.getElementById('artworkTitle').value = a.title;
            document.getElementById('artworkDesc').value = a.description || '';
            document.getElementById('artworkContent').value = a.content || '';
            document.getElementById('artworkCategory').value = a.category;
            document.getElementById('artworkStatus').value = a.status;
            document.getElementById('artworkSortOrder').value = a.sort_order || 0;
            if (a.sort_order === 0) {
                document.getElementById('artworkPinned').checked = true;
                document.getElementById('artworkSortOrder').disabled = true;
            } else {
                document.getElementById('artworkPinned').checked = false;
                document.getElementById('artworkSortOrder').disabled = false;
            }
            document.getElementById('artworkFileUrl').value = a.file_url || '';
            document.getElementById('artworkFileLabel').textContent = a.file_url ? '当前: ' + a.file_url : '';
            if (a.images && a.images.length) {
                multiImageList = a.images.map(img => ({ id: img.id, image_url: img.image_url }));
                renderMultiImages();
            }
        });
    } else {
        editingArtworkId = null;
        document.getElementById('artworkModalTitle').textContent = '新增作品';
        document.getElementById('artworkId').value = '';
        document.getElementById('artworkTitle').value = '';
        document.getElementById('artworkDesc').value = '';
        document.getElementById('artworkContent').value = '';
        document.getElementById('artworkCategory').value = '插画';
        document.getElementById('artworkStatus').value = 'published';
        document.getElementById('artworkSortOrder').value = '';
        document.getElementById('artworkPinned').checked = false;
        document.getElementById('artworkSortOrder').disabled = false;
        document.getElementById('artworkFileUrl').value = '';
        document.getElementById('artworkFileLabel').textContent = '';
    }
}

function closeArtworkForm() {
    document.getElementById('artworkModal').classList.remove('active');
    document.getElementById('artworkFormMsg').textContent = '';
    document.getElementById('artworkFile').value = '';
    document.getElementById('artworkImagesInput').value = '';
    document.getElementById('artworkFileLabel').textContent = '';
    document.getElementById('multiImageGrid').innerHTML = '';
    document.getElementById('artworkSortOrder').value = '';
    document.getElementById('artworkPinned').checked = false;
    document.getElementById('artworkSortOrder').disabled = false;
    multiImageList = [];
    editingArtworkId = null;
}

async function submitArtwork(e) {
    e.preventDefault();
    const id = document.getElementById('artworkId').value;
    const zipInput = document.getElementById('artworkFile');
    const zipFile = zipInput ? zipInput.files[0] : null;

    let fileUrl = document.getElementById('artworkFileUrl').value;

    if (zipFile) {
        const fd = new FormData();
        fd.append('file', zipFile);
        const r = await uploadFile(fd);
        if (r.ok) fileUrl = r.url;
        else { document.getElementById('artworkFormMsg').textContent = '文件上传失败: ' + r.msg; return; }
    }

    const imageUrl = multiImageList.length ? multiImageList[0].image_url : '';

    let sortOrder = parseInt(document.getElementById('artworkSortOrder').value) || 0;
    if (document.getElementById('artworkPinned').checked) sortOrder = 0;

    const body = {
        title: document.getElementById('artworkTitle').value.trim(),
        description: document.getElementById('artworkDesc').value.trim(),
        content: document.getElementById('artworkContent').value.trim(),
        category: document.getElementById('artworkCategory').value,
        status: document.getElementById('artworkStatus').value,
        image_url: imageUrl,
        file_url: fileUrl,
        sort_order: sortOrder
    };

    const method = id ? 'PUT' : 'POST';
    if (id) body.id = parseInt(id);

    const r = await api('/admin/artworks.php', { method, body });

    if (r.ok) {
        if (!id && r.id && multiImageList.length) {
            const newId = r.id;
            const pendingImages = multiImageList.filter(img => !img.id && !img._placeholder);
            for (const img of pendingImages) {
                await apiPost('/admin/artwork_images.php', { artwork_id: newId, image_url: img.image_url });
            }
        }
        closeArtworkForm();
        loadArtworks(artworkPage);
        toast(id ? '作品已更新' : '作品已创建');
    } else {
        document.getElementById('artworkFormMsg').textContent = r.msg;
    }
}

async function uploadFile(formData) {
    let resp;
    try {
        resp = await fetch('../api/admin/upload.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-CSRF-Token': window.CSRF_TOKEN || '' },
            body: formData
        });
    } catch (e) {
        return { ok: false, msg: '网络异常，请稍后重试', code: 'NETWORK_ERROR' };
    }
    const text = await resp.text();
    try {
        return JSON.parse(text);
    } catch (e) {
        // 非 JSON 响应：请求体在到达 PHP 前已被服务器/Nginx 拦截（如 413），返回的是 HTML 错误页
        if (resp.status === 413) {
            return { ok: false, msg: '文件过大，超出服务器上传限制，请压缩后重试或调整服务器配置', code: 'REQUEST_TOO_LARGE' };
        }
        return { ok: false, msg: '上传失败（服务器错误 HTTP ' + resp.status + '）', code: 'HTTP_' + resp.status };
    }
}

// 多图上传
document.addEventListener('DOMContentLoaded', function() {
    const multiInput = document.getElementById('artworkImagesInput');
    if (!multiInput) return;
    multiInput.addEventListener('change', async function() {
        const files = this.files;
        if (!files.length) return;
        const targetId = editingArtworkId;
        for (const file of files) {
            const placeholderUrl = URL.createObjectURL(file);
            const placeholderIdx = multiImageList.length;
            multiImageList.push({ id: null, image_url: placeholderUrl });
            renderMultiImages();
            const items = document.querySelectorAll('.image-file-item');
            const item = items[placeholderIdx];
            if (item) item.classList.add('uploading');
            const fd = new FormData();
            fd.append('file', file);
            if (targetId) fd.append('artwork_id', targetId);
            const r = await uploadFile(fd);
            if (item) item.classList.remove('uploading');
            if (r.ok) {
                const entry = multiImageList[placeholderIdx];
                if (targetId) entry.id = r.image_id || null;
                entry.image_url = r.url;
                entry._placeholder = false;
                renderMultiImages();
            } else {
                toast('上传失败: ' + r.msg, true);
                multiImageList.splice(placeholderIdx, 1);
                renderMultiImages();
            }
        }
        this.value = '';
    });
});

// 操作日志
let logPage = 1;

// 评论管理
let commentPage = 1;

async function loadComments(page) {
    commentPage = page || commentPage;
    var search = document.getElementById('commentSearch').value.trim();
    var status = document.getElementById('commentStatusFilter').value;
    var params = new URLSearchParams({ page: commentPage });
    if (search) params.set('search', search);
    if (status) params.set('status', status);
    var r = await api('/admin/comments.php?' + params.toString());
    if (!r.ok) { toast(r.msg, true); return; }

    clearBatchSelection();
    document.getElementById('commentTable').innerHTML = r.data.map(function(c) {
        var statusTag = c.status === 'approved' ? '<span class="tag tag-admin">已通过</span>' :
                        c.status === 'pending'  ? '<span class="tag" style="background:#f39c12;color:#fff;">待审核</span>' :
                        '<span class="tag" style="background:#666;color:#ccc;text-decoration:line-through;">已删除</span>';
        var shortContent = c.content.length > 50 ? c.content.substring(0, 50) + '...' : c.content;
        return '<tr data-comment-id="' + c.id + '">' +
            '<td><input type="checkbox" class="comment-check" onchange="onCommentCheckbox(this)" data-id="' + c.id + '"></td>' +
            '<td><span style="display:inline-block;width:32px;height:32px;position:relative;vertical-align:middle">' +
                renderUserAvatar(c.user_avatar, c.user_nickname) +
            '</span></td>' +
            '<td>' + maskName(c.user_nickname) + '</td>' +
            '<td style="max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="' + esc(c.content) + '">' + esc(shortContent) + '</td>' +
            '<td>' + esc(c.artwork_title || '—') + '</td>' +
            '<td>' + statusTag + '</td>' +
            '<td style="white-space:nowrap;">' + formatTime(c.created_at) + '</td>' +
            '<td style="white-space:nowrap;">' +
                (myRole !== 'observer' ? '<select onchange="updateCommentStatus(' + c.id + ', this.value)" style="font-size:12px;padding:4px;margin-right:4px;">' +
                    '<option value="approved" ' + (c.status === 'approved' ? 'selected' : '') + '>通过</option>' +
                    '<option value="pending" ' + (c.status === 'pending'  ? 'selected' : '') + '>待审</option>' +
                    '<option value="deleted" ' + (c.status === 'deleted'  ? 'selected' : '') + '>删除</option>' +
                '</select>' : '') +
                (myRole !== 'observer' ? '<button class="btn btn-danger" style="padding:2px 8px;font-size:11px;" onclick="deleteCommentAdmin(' + c.id + ')">×</button>' : '<span style="color:var(--text-dim);font-size:0.78rem;">仅查看</span>') +
            '</td>' +
            '</tr>';
    }).join('');

    var totalPages = Math.ceil(r.total / r.per_page);
    var pag = document.getElementById('commentPagination');
    pag.innerHTML = '<button ' + (commentPage <= 1 ? 'disabled' : '') + ' onclick="loadComments(' + (commentPage - 1) + ')">上一页</button>' +
        '<span>' + commentPage + ' / ' + (totalPages || 1) + '</span>' +
        '<button ' + (commentPage >= totalPages ? 'disabled' : '') + ' onclick="loadComments(' + (commentPage + 1) + ')">下一页</button>';
}

async function updateCommentStatus(id, status) {
    var r = await api('/admin/comments.php', { method: 'PATCH', body: { id: id, status: status } });
    if (!r.ok) { toast(r.msg, true); loadComments(commentPage); }
    else toast('状态已更新');
}

async function deleteCommentAdmin(id) {
    if (!confirm('确定永久删除该评论？')) return;
    var r = await api('/admin/comments.php?id=' + id, { method: 'DELETE' });
    if (r.ok) { loadComments(commentPage); toast('评论已删除'); }
    else toast(r.msg, true);
}

// === 批量操作 ===
var selectedComments = {};

function onCommentCheckbox(cb) {
    var id = parseInt(cb.getAttribute('data-id'));
    var row = cb.closest('tr');
    if (cb.checked) {
        selectedComments[id] = true;
        row.classList.add('selected');
    } else {
        delete selectedComments[id];
        row.classList.remove('selected');
    }
    updateBatchBar();
}

function toggleSelectAll(master) {
    var checks = document.querySelectorAll('.comment-check');
    var allChecked = master.checked;
    checks.forEach(function(cb) {
        cb.checked = allChecked;
        var id = parseInt(cb.getAttribute('data-id'));
        var row = cb.closest('tr');
        if (allChecked) {
            selectedComments[id] = true;
            row.classList.add('selected');
        } else {
            delete selectedComments[id];
            row.classList.remove('selected');
        }
    });
    updateBatchBar();
}

function clearBatchSelection() {
    selectedComments = {};
    document.querySelectorAll('.comment-check').forEach(function(cb) { cb.checked = false; });
    document.querySelectorAll('#commentTable tr.selected').forEach(function(r) { r.classList.remove('selected'); });
    document.getElementById('selectAll').checked = false;
    updateBatchBar();
}

function updateBatchBar() {
    var count = Object.keys(selectedComments).length;
    document.getElementById('batchCount').textContent = count;
    var bar = document.getElementById('commentBatchBar');
    if (count > 0) bar.classList.add('visible');
    else bar.classList.remove('visible');
    document.getElementById('selectAll').checked = (count > 0 && count === document.querySelectorAll('.comment-check').length);
}

async function batchUpdateComments(status) {
    var ids = Object.keys(selectedComments).map(Number);
    if (ids.length === 0) return;
    var actionText = status === 'deleted' ? '删除' : (status === 'approved' ? '通过' : '更新');
    if (!confirm('确定批量' + actionText + '这 ' + ids.length + ' 条评论？')) return;

    var failCount = 0;
    for (var i = 0; i < ids.length; i++) {
        var r = await api('/admin/comments.php', { method: 'PATCH', body: { id: ids[i], status: status } });
        if (!r.ok) failCount++;
    }
    if (failCount > 0) {
        toast('批量' + actionText + '完成，' + failCount + ' 条失败', true);
    } else {
        toast(ids.length + ' 条评论已批量' + actionText);
    }
    clearBatchSelection();
    loadComments(commentPage);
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

async function loadLogs(page) {
    logPage = page || logPage;
    var search = document.getElementById('logActionSearch').value.trim();
    var params = new URLSearchParams({ page: logPage });
    if (search) params.set('action', search);
    var r = await api('/admin/logs.php?' + params.toString());
    if (!r.ok) return;

    document.getElementById('logTable').innerHTML = r.logs.map(function(l) {
        return '<tr>' +
            '<td>' + l.id + '</td>' +
            '<td><span class="tag tag-admin">' + esc(l.admin_name) + '</span></td>' +
            '<td>' + actionName(l.action) + '</td>' +
            '<td style="max-width:300px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="' + esc(l.detail || '') + '">' + formatDetail(l.detail) + '</td>' +
            '<td style="font-family:monospace;font-size:0.78rem;">' + maskIP(l.ip) + '</td>' +
            '<td style="white-space:nowrap;">' + l.created_at + '</td>' +
            '</tr>';
    }).join('');

    var totalPages = r.pages || 1;
    var pag = document.getElementById('logPagination');
    pag.innerHTML = '<button ' + (logPage <= 1 ? 'disabled' : '') + ' onclick="loadLogs(' + (logPage - 1) + ')">上一页</button>' +
        '<span>' + logPage + ' / ' + totalPages + '</span>' +
        '<button ' + (logPage >= totalPages ? 'disabled' : '') + ' onclick="loadLogs(' + (logPage + 1) + ')">下一页</button>';
}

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

// ===== 麻将管理 =====
let _mahjongInitialized = false;
async function handleMahjongPanel() {
    if (_mahjongInitialized) { return; }
    _mahjongInitialized = true;

    loadMjOverview();
    loadMjRooms(1);

    document.querySelectorAll('#page-mahjong .tab-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var tab = this.dataset.tab;
            document.querySelectorAll('#page-mahjong .tab-btn').forEach(function(b) { b.classList.remove('active'); });
            document.querySelectorAll('#page-mahjong .tab-content').forEach(function(c) { c.classList.remove('active'); });
            this.classList.add('active');
            document.getElementById('tab-' + tab).classList.add('active');
            if (tab === 'games') loadMjGames(1);
            if (tab === 'users') loadMjUsers(1);
            if (tab === 'rooms') loadMjRooms(1);
        });
    });
}

async function loadMjOverview() {
    var d = await api('/admin/mahjong.php?action=overview');
    if (!d.ok) return;
    var o = d.overview;
    document.getElementById('statOverview').innerHTML =
        '<div class="stat-item"><div class="num">' + o.rooms_total + '</div><div class="lbl">总房间</div></div>' +
        '<div class="stat-item"><div class="num">' + o.rooms_active + '</div><div class="lbl">活跃房间</div></div>' +
        '<div class="stat-item"><div class="num">' + o.games_total + '</div><div class="lbl">总局数</div></div>' +
        '<div class="stat-item"><div class="num">' + o.users_total + '</div><div class="lbl">玩家数</div></div>' +
        '<div class="stat-item"><div class="num">' + o.beans_avg + '</div><div class="lbl">人均豆子</div></div>';
}

async function loadMjRooms(page) {
    var status = document.getElementById('roomStatus').value;
    var type = document.getElementById('roomType').value;
    var params = '?action=rooms&page=' + page;
    if (status) params += '&status=' + encodeURIComponent(status);
    if (type) params += '&type=' + encodeURIComponent(type);

    var d = await api('/admin/mahjong.php' + params);
    var tbody = document.getElementById('roomTable');
    var typeNames = { guizhou: '贵阳捉鸡', chongqing: '重庆换三张', chengdu: '成都血战', guangdong: '广东推倒胡', beifang: '北方推倒胡' };
    var statusBadges = { waiting: 'badge-waiting', playing: 'badge-playing', finished: 'badge-finished' };
    var modeBadges = { private: 'badge-private', match: 'badge-match' };
    var statusNames = { waiting: '等待中', playing: '对战中', finished: '已结束' };

    tbody.innerHTML = d.rooms.map(function(r) {
        return '<tr><td>' + r.id + '</td><td>' + (typeNames[r.game_type] || r.game_type) + '</td><td>' + (r.owner_name ? maskName(r.owner_name) : ('UID:' + r.owner_uid)) + '</td><td>' + r.player_count + '/' + r.max_players + '</td><td><span class="badge ' + (modeBadges[r.room_type] || '') + '">' + (r.room_type === 'match' ? '匹配' : '开房') + '</span></td><td><span class="badge ' + (statusBadges[r.status] || '') + '">' + (statusNames[r.status] || r.status) + '</span></td><td>' + r.created_at + '</td><td>' + (r.status !== 'finished' && myRole !== 'observer' ? '<button class="action-btn danger" onclick="mjCloseRoom(\'' + r.id + '\')">关闭</button>' : '-') + '</td></tr>';
    }).join('');

    var p = document.getElementById('roomPagination');
    var html = '';
    for (var i = 1; i <= d.pages; i++) {
        html += '<button class="' + (i === page ? 'active' : '') + '" onclick="loadMjRooms(' + i + ')">' + i + '</button>';
    }
    p.innerHTML = html;
}

async function mjCloseRoom(id) {
    if (!confirm('确认关闭房间 ' + id + '？')) return;
    var d = await apiPost('/admin/mahjong.php', { action: 'close_room', room_id: id });
    if (d.ok) { toast('房间已关闭'); loadMjRooms(1); loadMjOverview(); } else { toast(d.msg || '操作失败', true); }
}

async function loadMjGames(page) {
    var d = await api('/admin/mahjong.php?action=games&page=' + page);
    var tbody = document.getElementById('gameTable');

    tbody.innerHTML = d.games.map(function(g) {
        return '<tr><td>' + g.id + '</td><td>' + g.room_id + '</td><td>' + (g.winner_name ? maskName(g.winner_name) : '-') + '</td><td>' + (g.fan_type || '-') + '</td><td>x' + g.fan_multiplier + '</td><td>' + g.chicken_count + '</td><td>' + (g.is_self_draw ? '是' : '否') + '</td><td>' + g.created_at + '</td></tr>';
    }).join('');

    var p = document.getElementById('gamePagination');
    var html = '';
    for (var i = 1; i <= d.pages; i++) {
        html += '<button class="' + (i === page ? 'active' : '') + '" onclick="loadMjGames(' + i + ')">' + i + '</button>';
    }
    p.innerHTML = html;
}

async function loadMjUsers(page) {
    var d = await api('/admin/mahjong.php?action=users&page=' + page);
    var tbody = document.getElementById('userTable');

    tbody.innerHTML = d.users.map(function(u) {
        var rate = u.total_games > 0 ? (u.total_wins / u.total_games * 100).toFixed(1) + '%' : '-';
        var name = myRole === 'observer' ? '用户***' : (u.nickname || u.username || ('UID:' + u.uid));
        var btn = myRole === 'observer' ? '-' : '<button class="action-btn" onclick="mjShowBeansModal(' + u.uid + ',' + u.beans + ')">重置豆子</button>';
        return '<tr><td>' + u.uid + '</td><td>' + name + '</td><td>' + u.beans + '</td><td>' + (u.total_games || 0) + '</td><td>' + (u.total_wins || 0) + '</td><td>' + rate + '</td><td>' + btn + '</td></tr>';
    }).join('');

    var p = document.getElementById('userPagination');
    var html = '';
    for (var i = 1; i <= d.pages; i++) {
        html += '<button class="' + (i === page ? 'active' : '') + '" onclick="loadMjUsers(' + i + ')">' + i + '</button>';
    }
    p.innerHTML = html;
}

let mjCurrentResetUid = 0;
function mjShowBeansModal(uid, cur) {
    mjCurrentResetUid = uid;
    document.getElementById('beansUid').textContent = uid;
    document.getElementById('beansAmount').value = cur;
    document.getElementById('beansModal').classList.add('show');
}

function mjCloseBeansModal() {
    document.getElementById('beansModal').classList.remove('show');
}

async function mjDoResetBeans() {
    var amount = document.getElementById('beansAmount').value;
    var d = await apiPost('/admin/mahjong.php', { action: 'reset_beans', uid: mjCurrentResetUid, beans: parseInt(amount) });
    if (d.ok) { toast('豆子已重置'); mjCloseBeansModal(); loadMjUsers(1); loadMjOverview(); } else { toast(d.msg || '操作失败', true); }
}

// ===== MySQL 管理 =====
let _mysqlInitialized = false;
let _mysqlTables = [];

async function handleMysqlPanel() {
    if (_mysqlInitialized) {
        loadMysqlTables();
        return;
    }
    _mysqlInitialized = true;

    // Ctrl+Enter 快捷键（仅超管可用）
    if (myRole === 'super_admin') {
        document.getElementById('mysqlSql').addEventListener('keydown', function(e) {
            if (e.ctrlKey && e.key === 'Enter') { e.preventDefault(); mysqlExecute(); }
        });
    }

    loadMysqlTables();
}

async function loadMysqlTables() {
    var list = document.getElementById('mysqlTableList');
    list.innerHTML = '<div class="mysql-table-list-loading">加载中...</div>';
    try {
        var r = await api('/admin/mysql.php?action=tables');
        if (!r.ok) { list.innerHTML = '<div class="mysql-table-list-loading" style="color:var(--accent);">加载失败</div>'; return; }
        _mysqlTables = r.tables || [];
        document.getElementById('mysqlTableCount').textContent = '(' + _mysqlTables.length + ')';
        if (_mysqlTables.length === 0) {
            list.innerHTML = '<div class="mysql-table-list-loading">无数据表</div>';
            return;
        }
        list.innerHTML = _mysqlTables.map(function(t) {
            return '<div class="mysql-table-item" onclick="mysqlShowStructure(\'' + escHtml(t.name) + '\')">'
                + '<span class="mysql-table-item-name">' + escHtml(t.name) + '</span>'
                + '<span class="mysql-table-item-rows">' + t.rows.toLocaleString() + ' 行</span>'
            + '</div>';
        }).join('');
    } catch(e) {
        list.innerHTML = '<div class="mysql-table-list-loading" style="color:var(--accent);">请求失败</div>';
    }
}

async function mysqlShowStructure(tableName) {
    // 高亮选中
    document.querySelectorAll('.mysql-table-item').forEach(function(el) { el.classList.remove('active'); });
    var items = document.querySelectorAll('.mysql-table-item');
    for (var i = 0; i < items.length; i++) {
        if (items[i].querySelector('.mysql-table-item-name').textContent.trim() === tableName) {
            items[i].classList.add('active');
            break;
        }
    }

    // 加载表结构
    var title = document.getElementById('mysqlStructTitle');
    var table = document.getElementById('mysqlStructTable');
    var tbody = document.getElementById('mysqlStructBody');
    title.innerHTML = '表结构：<span class="tbl-name">' + escHtml(tableName) + '</span>';
    tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;color:var(--text-dim);padding:20px;">加载中...</td></tr>';
    table.style.display = '';

    try {
        var r = await api('/admin/mysql.php?action=columns&table=' + encodeURIComponent(tableName));
        if (!r.ok) {
            tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;color:var(--accent);padding:20px;">' + escHtml(r.msg) + '</td></tr>';
            return;
        }
        var cols = r.columns || [];
        if (cols.length === 0) {
            tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;color:var(--text-dim);padding:20px;">该表无字段</td></tr>';
            return;
        }
        tbody.innerHTML = cols.map(function(c) {
            var keyHtml = c.key === 'PRI' ? '<span class="col-key">PRI</span>' :
                          c.key === 'UNI' ? '<span class="col-key">UNI</span>' :
                          c.key === 'MUL' ? c.key : (c.key || '-');
            var extraHtml = c.extra ? '<span class="col-extra">' + escHtml(c.extra) + '</span>' : '-';
            return '<tr>'
                + '<td><code>' + escHtml(c.field) + '</code></td>'
                + '<td>' + escHtml(c.type) + '</td>'
                + '<td>' + (c.nullable === 'YES' ? 'YES' : 'NO') + '</td>'
                + '<td>' + keyHtml + '</td>'
                + '<td>' + (c.default !== null ? '<code>' + escHtml(String(c.default)) + '</code>' : '<em style="color:var(--text-dim);">NULL</em>') + '</td>'
                + '<td>' + extraHtml + '</td>'
            + '</tr>';
        }).join('');
    } catch(e) {
        tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;color:var(--accent);padding:20px;">请求失败</td></tr>';
    }

    // 超管：预填 SQL
    if (myRole === 'super_admin') {
        document.getElementById('mysqlSql').value = 'SELECT * FROM `' + tableName + '` LIMIT 100';
    }
}

async function mysqlExecute() {
    var sql = document.getElementById('mysqlSql').value.trim();
    if (!sql) { toast('请输入 SQL 语句', true); return; }

    var btn = document.getElementById('mysqlExecuteBtn');
    var origText = btn.textContent;
    btn.textContent = '执行中...';
    btn.disabled = true;

    try {
        var r = await apiPost('/admin/mysql.php', { sql: sql });
        var infoEl = document.getElementById('mysqlResultInfo');
        var timeEl = document.getElementById('mysqlResultTime');
        var table = document.getElementById('mysqlResultTable');
        var empty = document.getElementById('mysqlResultEmpty');

        if (!r.ok) {
            infoEl.textContent = r.msg;
            timeEl.textContent = '';
            table.style.display = 'none';
            empty.style.display = 'block';
            empty.querySelector('p').textContent = r.msg;
            return;
        }

        var colCount = (r.columns || []).length;
        var rowCount = r.count || 0;
        var info = rowCount + ' 行 × ' + colCount + ' 列';
        if (r.truncated) info += '（已截断，仅显示前 1000 行）';
        infoEl.textContent = info;
        timeEl.textContent = r.elapsed_ms + ' ms';

        if (rowCount === 0) {
            table.style.display = 'none';
            empty.style.display = 'block';
            empty.querySelector('p').textContent = '查询成功，但无返回数据';
            return;
        }

        table.style.display = '';
        empty.style.display = 'none';

        var head = document.getElementById('mysqlResultHead');
        head.innerHTML = '<tr>' + r.columns.map(function(c) { return '<th>' + escHtml(c) + '</th>'; }).join('') + '</tr>';

        var body = document.getElementById('mysqlResultBody');
        body.innerHTML = r.rows.map(function(row) {
            return '<tr>' + r.columns.map(function(c) {
                var v = row[c];
                if (v === null) return '<td style="color:var(--text-dim);font-style:italic;">NULL</td>';
                var s = String(v);
                if (s.length > 200) s = escHtml(s.substring(0, 200)) + '...';
                else s = escHtml(s);
                return '<td>' + s + '</td>';
            }).join('') + '</tr>';
        }).join('');
    } catch(e) {
        toast('请求失败: ' + e.message, true);
    } finally {
        btn.textContent = origText;
        btn.disabled = false;
    }
}

function escHtml(s) {
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}
