<?php include __DIR__ . '/../check_closed.php'; ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>用户反馈管理 - 陆筒工作室</title>
    <meta name="description" content="陆筒工作室用户反馈管理后台。">
    <meta name="robots" content="noindex, nofollow">

    <link rel="stylesheet" href="../css/admin.css?v=13">
    <script>window.CSRF_TOKEN = '<?php if(empty($_SESSION["csrf_token"])) $_SESSION["csrf_token"]=bin2hex(random_bytes(32)); echo $_SESSION["csrf_token"]; ?>';</script>
    <script src="../js/api-utils.js?v=3"></script>
    <style>
        .feedback-row { cursor: pointer; transition: background 0.15s; }
        .feedback-row:hover td { background: rgba(255,255,255,0.03); }
        .feedback-content-preview {
            max-width: 400px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
            display: inline-block; vertical-align: middle;
        }
        .feedback-content-full {
            display: none; white-space: pre-wrap; word-break: break-all;
            color: var(--text); font-size: 0.88rem; line-height: 1.7;
            margin-top: 8px; padding: 12px; background: var(--bg);
            border-radius: 8px; border: 1px solid var(--border);
        }
        .feedback-content-full.open { display: block; }
        .badge { display: inline-block; padding: 2px 10px; border-radius: 12px; font-size: 0.75rem; font-weight: 600; }
        .badge-unread { background: rgba(231,76,60,0.2); color: var(--accent); }
        .badge-read { background: rgba(255,255,255,0.06); color: var(--text-dim); }
        .badge-user { background: rgba(52,152,219,0.2); color: var(--blue); font-size: 0.75rem; padding: 1px 8px; border-radius: 10px; }
        .empty-state { text-align: center; padding: 4rem 2rem; color: var(--text-dim); }
        .empty-state .empty-icon { font-size: 3rem; margin-bottom: 1rem; }
        .page-title-row { display: flex; align-items: center; justify-content: space-between; margin-bottom: 24px; flex-wrap: wrap; gap: 12px; }
        .unread-count { font-size: 0.85rem; color: var(--accent); background: rgba(231,76,60,0.15); padding: 4px 12px; border-radius: 20px; animation: badgePopIn 0.3s ease-out; transform-origin: center; }
        /* #15 通知徽章 pop-in：未读徽章出现时弹跳进入 */
        @keyframes badgePopIn {
            0% { transform: scale(1.3); opacity: 0; }
            60% { transform: scale(0.95); }
            100% { transform: scale(1); opacity: 1; }
        }
        @media (prefers-reduced-motion: reduce) {
            .unread-count { animation: none; }
        }
    </style>
    <script src="../js/check_closed.js?v=6"></script>
</head>
<body>

<div class="admin-layout">
    <?php $active_page='feedback'; include __DIR__ . '/sidebar.php'; ?>

    <main class="admin-main">
        <div class="page active">
            <div class="page-title-row">
                <h1 class="page-title" style="margin-bottom:0;">反馈管理</h1>
                <span class="unread-count" id="feedCount" style="display:none;"></span>
            </div>
            <table class="data-table" id="feedbackTable" style="display:none;">
                <thead>
                    <tr>
                        <th style="width:50px;">序号</th>
                        <th style="width:80px;">用户</th>
                        <th>反馈内容</th>
                        <th style="width:160px;">联系方式</th>
                        <th style="width:140px;">提交时间</th>
                        <th style="width:80px;">状态</th>
                        <th style="width:90px;">操作</th>
                    </tr>
                </thead>
                <tbody id="feedbackBody"></tbody>
            </table>
            <div id="emptyState" class="empty-state" style="display:none;">
                <div class="empty-icon">📭</div>
                <p>暂无用户反馈</p>
            </div>
        </div>
    </main>
</div>

<script>
var isObserver = false;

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
    isObserver = r.user.role === 'observer';
    if (!isObserver) {
        var usersLink = document.querySelector('.sidebar-nav a[onclick*="adminPage\'"][onclick*="users"]');
        if (usersLink) usersLink.style.display = '';
    }
    loadFeedbacks();
    fetchSidebarUnread();
})();

async function fetchSidebarUnread() {
    try {
        const r = await api('/feedback.php?action=unread_count');
        if (r.success || r.ok) {
            const badge = document.getElementById('feedCount');
            if (badge) {
                if (r.count > 0) {
                    badge.textContent = r.count;
                    badge.style.display = 'inline-block';
                } else {
                    badge.style.display = 'none';
                }
            }
            // 同时更新顶部未读计数
            const unreadBadge = document.getElementById('feedCount');
            if (unreadBadge) {
                if (r.count > 0) {
                    unreadBadge.style.display = 'inline-block';
                    unreadBadge.textContent = r.count + ' 条未读';
                } else {
                    unreadBadge.style.display = 'none';
                }
            }
        }
    } catch(e) {}
}

async function apiGet(path) {
    const res = await fetch('../api' + path, { credentials: 'same-origin' });
    return safeJson(res);
}

async function apiPost(path, data) {
    const res = await fetch('../api' + path, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': window.CSRF_TOKEN || '' },
        credentials: 'same-origin',
        body: JSON.stringify(data)
    });
    return safeJson(res);
}

async function loadFeedbacks() {
    const r = await apiGet('/feedback.php?action=list');
    if (!r.success && !r.ok) {
        document.getElementById('emptyState').style.display = 'block';
        document.getElementById('emptyState').querySelector('p').textContent = r.message || r.msg || '加载失败';
        return;
    }

    const data = r.data || [];
    if (!data.length) {
        document.getElementById('emptyState').style.display = 'block';
        document.getElementById('feedbackTable').style.display = 'none';
        return;
    }

    document.getElementById('emptyState').style.display = 'none';
    document.getElementById('feedbackTable').style.display = '';

    const unreadCount = data.filter(function(f) { return f.is_read == 0; }).length;
    const badge = document.getElementById('feedCount');
    if (unreadCount > 0) {
        badge.style.display = 'inline-block';
        badge.textContent = unreadCount + ' 条未读';
    } else {
        badge.style.display = 'none';
    }

    document.getElementById('feedbackBody').innerHTML = data.map(function(f, i) {
        var isUnread = f.is_read == 0;
        return '<tr class="feedback-row" onclick="toggleExpand(' + f.id + ')">'
            + '<td>' + (i + 1) + '</td>'
            + '<td>' + (f.user_id ? '<span class="badge-user">ID:' + f.user_id + '</span>' : '<span style="color:var(--text-dim);">游客</span>') + '</td>'
            + '<td>'
                + '<span class="feedback-content-preview">' + esc(f.content) + '</span>'
                + '<div class="feedback-content-full" id="fbFull-' + f.id + '">' + esc(f.content) + '</div>'
            + '</td>'
            + '<td>' + esc(f.contact) + '</td>'
            + '<td>' + f.created_at + '</td>'
            + '<td><span class="badge ' + (isUnread ? 'badge-unread' : 'badge-read') + '" id="fbStatus-' + f.id + '">' + (isUnread ? '未读' : '已读') + '</span></td>'
            + '<td>'
                + (isUnread && !isObserver ? '<button class="btn btn-sm" onclick="markRead(' + f.id + ', event)">标记已读</button>' : '')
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
        var btn = event.target;
        btn.parentElement.innerHTML = '';
        fetchSidebarUnread();
    } else {
        alert(r.message || r.msg || '操作失败');
    }
}

function esc(s) {
    return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}
</script>

</body>
</html>
