<?php include __DIR__ . '/../check_closed.php'; ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>公告管理 - 陆筒工作室</title>
    <meta name="description" content="陆筒工作室公告管理后台。">
    <meta name="robots" content="noindex, nofollow">

    <link rel="stylesheet" href="../css/admin.css?v=13">
    <script>window.CSRF_TOKEN = '<?php if(empty($_SESSION["csrf_token"])) $_SESSION["csrf_token"]=bin2hex(random_bytes(32)); echo $_SESSION["csrf_token"]; ?>';</script>
    <script src="../js/api-utils.js?v=3"></script>
    <style>
        .ann-status { display: inline-block; padding: 2px 10px; border-radius: 12px; font-size: 0.75rem; font-weight: 600; }
        .ann-active { background: rgba(39,174,96,0.2); color: var(--green); }
        .ann-inactive { background: rgba(255,255,255,0.06); color: var(--text-dim); }
        .ann-content-preview { max-width: 300px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .page-title-row { display: flex; align-items: center; justify-content: space-between; margin-bottom: 24px; flex-wrap: wrap; gap: 12px; }
        .btn-primary { background: linear-gradient(135deg, var(--accent), #c0392b); }
        .modal-box textarea { width: 100%; padding: 10px 12px; background: var(--bg); border: 1px solid var(--border); border-radius: 8px; color: var(--text); font-family: inherit; font-size: 0.85rem; resize: vertical; min-height: 120px; outline: none; transition: border-color 0.2s; }
        .modal-box textarea:focus { border-color: var(--accent); box-shadow: 0 0 0 2px var(--accent-glow); }
        .modal-box input[type="text"] { width: 100%; padding: 8px 12px; background: var(--bg); border: 1px solid var(--border); border-radius: 8px; color: var(--text); font-size: 0.85rem; outline: none; transition: border-color 0.2s; }
        .modal-box input[type="text"]:focus { border-color: var(--accent); box-shadow: 0 0 0 2px var(--accent-glow); }
        .empty-state { text-align: center; padding: 4rem 2rem; color: var(--text-dim); }
    </style>
    <script src="../js/check_closed.js?v=4"></script>
</head>
<body>

<div class="admin-layout">
    <?php $active_page='announce'; include __DIR__ . '/sidebar.php'; ?>

    <main class="admin-main">
        <div class="page active">
            <div class="page-title-row">
                <h1 class="page-title" style="margin-bottom:0;">公告管理</h1>
                <button class="btn btn-primary" onclick="showCreateModal()">新建公告</button>
            </div>
            <table class="data-table" id="annTable" style="display:none;">
                <thead>
                    <tr>
                        <th style="width:50px;">ID</th>
                        <th>标题</th>
                        <th style="width:300px;">内容摘要</th>
                        <th style="width:80px;">状态</th>
                        <th style="width:140px;">创建时间</th>
                        <th style="width:180px;">操作</th>
                    </tr>
                </thead>
                <tbody id="annBody"></tbody>
            </table>
            <div id="emptyState" class="empty-state" style="display:none;">
                <p>暂无公告，点击"新建公告"发布第一条</p>
            </div>
        </div>
    </main>
</div>

<!-- 公告编辑模态框 -->
<div class="modal-overlay" id="annModal">
    <div class="modal-box" style="width:500px;max-width:90%;">
        <h3 id="annModalTitle">新建公告</h3>
        <form id="annForm" onsubmit="submitAnn(event)">
            <input type="hidden" id="annId">
            <div class="form-group">
                <label>标题</label>
                <input type="text" id="annTitle" required placeholder="请输入公告标题">
            </div>
            <div class="form-group">
                <label>内容</label>
                <textarea id="annContent" required placeholder="请输入公告内容（支持换行）"></textarea>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn" onclick="closeAnnModal()" style="background:#333;">取消</button>
                <button type="submit" class="btn btn-primary">保存</button>
            </div>
        </form>
        <div id="annMsg" style="margin-top:8px;font-size:0.82rem;"></div>
    </div>
</div>

<script>
console.log('%c admin_announce v3 %c loaded', 'background:#8CB4C5;color:#fff;padding:2px 6px;border-radius:3px', '');

// 权限检查
(async function init() {
    const r = await api('/check_session.php');
    if (!r.ok || !r.logged_in) {
        document.body.innerHTML = '<h2 style="text-align:center;margin-top:100px;color:#8CB4C5;">请先登录</h2>';
        setTimeout(function() { window.location.href = '../index.html?action=login'; }, 1500);
        return;
    }
    if (r.user.role !== 'admin' && r.user.role !== 'super_admin' && r.user.role !== 'observer') {
        document.body.innerHTML = '<h2 style="text-align:center;margin-top:100px;color:#8CB4C5;">无权访问，仅管理员可查看</h2>';
        setTimeout(function() { window.location.href = '../index.html'; }, 1500);
        return;
    }
    var roleDisplay = r.user.role === 'super_admin' ? '超级管理员' : r.user.role === 'observer' ? '观察者' : '管理员';
    document.getElementById('adminInfo').textContent = roleDisplay;
    window._isObserver = r.user.role === 'observer';
    if (window._isObserver) {
        var btns = document.querySelectorAll('[onclick="showCreateModal()"]');
        for (var i = 0; i < btns.length; i++) btns[i].style.display = 'none';
    } else {
        var usersLink = document.querySelector('.sidebar-nav a[onclick*="adminPage\'"][onclick*="users"]');
        if (usersLink) usersLink.style.display = '';
    }
    loadAnnouncements();
    fetchUnreadBadge();
})();

async function fetchUnreadBadge() {
    try {
        const r = await apiGet('/feedback.php?action=unread_count');
        if (r.success || r.ok) {
            const badge = document.getElementById('sidebarBadge');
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

async function loadAnnouncements() {
    const r = await api('/announcement.php?action=all');
    if (!r.success && !r.ok) { showEmpty(r.message || r.msg || '加载失败'); return; }

    const data = r.data || [];
    if (!data.length) { showEmpty('暂无公告'); return; }

    document.getElementById('emptyState').style.display = 'none';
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
                + (window._isObserver ? '<span style="color:var(--text-dim);font-size:0.78rem;">仅查看</span>' : (
                    '<button class=\'btn btn-sm\' onclick=\'showEditModal(' + a.id + ', "' + escJs(a.title) + '", "' + escJs(a.content) + '")\'>编辑</button>'
                    + '<button class=\'btn btn-sm ' + (a.is_active == 1 ? 'btn-danger' : '') + '\' onclick=\'toggleAnn(' + a.id + ', ' + a.is_active + ')\'>' + (a.is_active == 1 ? '关闭' : '激活') + '</button>'
                    + '<button class=\'btn btn-sm btn-danger\' onclick=\'deleteAnn(' + a.id + ')\'>删除</button>'
                ))
            + '</td>'
        + '</tr>';
    }).join('');
}

function showEmpty(msg) {
    document.getElementById('annTable').style.display = 'none';
    var es = document.getElementById('emptyState');
    es.style.display = 'block';
    es.querySelector('p').textContent = msg;
}

function showCreateModal() {
    document.getElementById('annId').value = '';
    document.getElementById('annTitle').value = '';
    document.getElementById('annContent').value = '';
    document.getElementById('annModalTitle').textContent = '新建公告';
    document.getElementById('annMsg').textContent = '';
    document.getElementById('annModal').classList.add('active');
}

function showEditModal(id, title, content) {
    document.getElementById('annId').value = id;
    document.getElementById('annTitle').value = title;
    document.getElementById('annContent').value = content;
    document.getElementById('annModalTitle').textContent = '编辑公告';
    document.getElementById('annMsg').textContent = '';
    document.getElementById('annModal').classList.add('active');
}

function closeAnnModal() {
    document.getElementById('annModal').classList.remove('active');
}

async function submitAnn(e) {
    e.preventDefault();
    const id = document.getElementById('annId').value;
    const title = document.getElementById('annTitle').value.trim();
    const content = document.getElementById('annContent').value.trim();
    const msgEl = document.getElementById('annMsg');

    if (!title || !content) { msgEl.textContent = '标题和内容不能为空'; msgEl.style.color = '#8CB4C5'; return; }

    let r;
    if (id) {
        r = await apiCall('/announcement.php', 'PUT', { id: parseInt(id), title, content });
    } else {
        r = await apiCall('/announcement.php', 'POST', { title, content });
    }

    if (r.success || r.ok) {
        closeAnnModal();
        loadAnnouncements();
        toast(id ? '公告已更新' : '公告已发布');
    } else {
        msgEl.textContent = r.message || r.msg || '操作失败';
        msgEl.style.color = '#8CB4C5';
    }
}

async function toggleAnn(id, currentActive) {
    var action = currentActive == 1 ? '关闭' : '激活';
    if (!confirm('确定' + action + '该公告？')) return;
    const r = await api('/announcement.php', { method: 'PUT', body: { id: id, is_active: currentActive == 1 ? 0 : 1 } });
    if (r.success) {
        loadAnnouncements();
        toast('公告已' + action);
    } else {
        toast(r.message || '操作失败', true);
    }
}

async function deleteAnn(id) {
    if (!confirm('确定删除该公告？此操作不可撤销。')) return;
    const r = await apiCall('/announcement.php', 'DELETE', { id: id });
    if (r.success) {
        loadAnnouncements();
        toast('公告已删除');
    } else {
        toast(r.message || '操作失败', true);
    }
}

function esc(s) { return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
function escJs(s) { return String(s).replace(/\\/g,'\\\\').replace(/"/g,'\\"').replace(/\n/g,'\\n'); }

function toast(msg, isError) {
    var t = document.createElement('div');
    t.className = 'toast' + (isError ? ' error' : '');
    t.textContent = msg;
    document.body.appendChild(t);
    setTimeout(function() { t.remove(); }, 2600);
}
</script>

</body>
</html>
