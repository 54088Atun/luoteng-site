<?php include __DIR__ . '/../check_closed.php'; ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>麻将管理 - 陆筒工作室</title>
    <meta name="description" content="陆筒工作室麻将管理后台。">
    <meta name="robots" content="noindex, nofollow">

    <link rel="stylesheet" href="../css/admin.css?v=13">
    <script>window.CSRF_TOKEN = '<?php if(empty($_SESSION["csrf_token"])) $_SESSION["csrf_token"]=bin2hex(random_bytes(32)); echo $_SESSION["csrf_token"]; ?>';</script>
    <script src="../js/api-utils.js?v=3"></script>
    <style>
        .section-box { background:var(--bg-card); border:1px solid var(--border); border-radius:10px; padding:20px; margin-bottom:20px; }
        .section-box h2 { font-size:1.05rem; margin-bottom:14px; }
        .stat-row { display:flex; gap:16px; flex-wrap:wrap; margin-bottom:16px; }
        .stat-item { background:var(--bg); border:1px solid var(--border); border-radius:8px; padding:14px 18px; flex:1; min-width:120px; }
        .stat-item .num { font-size:1.6rem; font-weight:700; color:var(--accent); }
        .stat-item .lbl { font-size:0.78rem; color:var(--text-dim); margin-top:2px; }
        .tabs { display:flex; gap:4px; margin-bottom:16px; border-bottom:1px solid var(--border); padding-bottom:0; }
        .tab-btn { background:none; border:none; color:var(--text-dim); padding:8px 16px; cursor:pointer; font-size:0.88rem; border-bottom:2px solid transparent; margin-bottom:-1px; transition:.2s; }
        .tab-btn.active { color:var(--accent); border-bottom-color:var(--accent); }
        .tab-content { display:none; }
        .tab-content.active { display:block; }
        .filter-row { display:flex; gap:10px; align-items:center; margin-bottom:14px; flex-wrap:wrap; }
        .filter-row select, .filter-row input { padding:6px 10px; border:1px solid var(--border); border-radius:6px; background:var(--bg); color:var(--text); font-size:0.82rem; }
        .filter-row button { padding:6px 16px; background:var(--accent); color:#111; border:none; border-radius:6px; cursor:pointer; font-size:0.82rem; font-weight:600; }
        .filter-row button:hover { opacity:.85; }
        table { width:100%; border-collapse:collapse; font-size:0.82rem; }
        th, td { padding:10px 12px; text-align:left; border-bottom:1px solid var(--border); }
        th { background:var(--bg); color:var(--text-dim); font-weight:600; white-space:nowrap; }
        tr:hover { background:rgba(140,180,197,0.04); }
        .badge { display:inline-block; padding:2px 8px; border-radius:10px; font-size:0.72rem; font-weight:600; }
        .badge-waiting { background:#8CB4C520; color:#8CB4C5; }
        .badge-playing { background:#f39c1220; color:#f39c12; }
        .badge-finished { background:#7f8c8d20; color:#7f8c8d; }
        .badge-private { background:#9b59b620; color:#9b59b6; }
        .badge-match { background:#27ae6020; color:#27ae60; }
        .badge-bot { background:#e74c3c20; color:#e74c3c; }
        .badge-human { background:#2ecc7120; color:#2ecc71; }
        .action-btn { padding:4px 12px; border-radius:6px; border:1px solid var(--accent); background:transparent; color:var(--accent); cursor:pointer; font-size:0.78rem; transition:.2s; }
        .action-btn:hover { background:var(--accent); color:#111; }
        .action-btn.danger { border-color:#e74c3c; color:#e74c3c; }
        .action-btn.danger:hover { background:#e74c3c; color:#fff; }
        .modal-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,0.5); z-index:999; align-items:center; justify-content:center; }
        .modal-overlay.show { display:flex; }
        .modal-box { background:var(--bg-card); border:1px solid var(--border); border-radius:12px; padding:24px; max-width:400px; width:90%; }
        .modal-box h3 { margin-bottom:16px; }
        .modal-box .form-group { margin-bottom:12px; }
        .modal-box label { display:block; font-size:0.82rem; margin-bottom:4px; color:var(--text-dim); }
        .modal-box input { width:100%; padding:8px 12px; border:1px solid var(--border); border-radius:6px; background:var(--bg); color:var(--text); box-sizing:border-box; }
        .modal-box .modal-actions { display:flex; gap:10px; justify-content:flex-end; margin-top:16px; }
        .modal-box .btn-primary { background:var(--accent); color:#111; border:none; padding:8px 20px; border-radius:6px; cursor:pointer; font-weight:600; }
        .modal-box .btn-cancel { background:transparent; border:1px solid var(--border); color:var(--text); padding:8px 20px; border-radius:6px; cursor:pointer; }
        .pagination { display:flex; gap:6px; justify-content:center; margin-top:16px; }
        .pagination button { padding:6px 12px; border:1px solid var(--border); border-radius:6px; background:var(--bg); color:var(--text); cursor:pointer; font-size:0.8rem; }
        .pagination button.active { background:var(--accent); color:#111; border-color:var(--accent); }
        .msg-toast { position:fixed; top:16px; right:16px; background:var(--accent); color:#111; padding:10px 20px; border-radius:8px; font-size:0.82rem; z-index:1000; display:none; font-weight:600; }
    </style>
</head>
<body>

<div class="admin-layout">
    <?php $active_page='mahjong'; include __DIR__ . '/sidebar.php'; ?>

    <main class="admin-main">
        <h1 class="page-title">麻将游戏管理</h1>

        <div class="stat-row" id="statOverview"></div>

        <div class="tabs">
            <button class="tab-btn active" data-tab="rooms">房间列表</button>
            <button class="tab-btn" data-tab="games">对局记录</button>
            <button class="tab-btn" data-tab="users">玩家豆子</button>
        </div>

        <div id="tab-rooms" class="tab-content active">
            <div class="filter-row">
                <select id="roomStatus">
                    <option value="">全部状态</option>
                    <option value="waiting">等待中</option>
                    <option value="playing">对战中</option>
                    <option value="finished">已结束</option>
                </select>
                <select id="roomType">
                    <option value="">全部类型</option>
                    <option value="guizhou">贵阳捉鸡</option>
                    <option value="chongqing">重庆换三张</option>
                    <option value="chengdu">成都血战</option>
                    <option value="guangdong">广东推倒胡</option>
                    <option value="beifang">北方推倒胡</option>
                </select>
                <button onclick="loadRooms(1)">查询</button>
            </div>
            <table>
                <thead><tr><th>房间号</th><th>类型</th><th>房主</th><th>人数</th><th>模式</th><th>状态</th><th>创建时间</th><th>操作</th></tr></thead>
                <tbody id="roomTable"></tbody>
            </table>
            <div class="pagination" id="roomPagination"></div>
        </div>

        <div id="tab-games" class="tab-content">
            <table>
                <thead><tr><th>ID</th><th>房间号</th><th>赢家</th><th>胡型</th><th>翻倍</th><th>鸡数</th><th>自摸</th><th>结算时间</th></tr></thead>
                <tbody id="gameTable"></tbody>
            </table>
            <div class="pagination" id="gamePagination"></div>
        </div>

        <div id="tab-users" class="tab-content">
            <table>
                <thead><tr><th>UID</th><th>昵称</th><th>豆子</th><th>总局数</th><th>胜场</th><th>胜率</th><th>操作</th></tr></thead>
                <tbody id="userTable"></tbody>
            </table>
            <div class="pagination" id="userPagination"></div>
        </div>
    </main>
</div>

<div class="msg-toast" id="toast"></div>

<div class="modal-overlay" id="beansModal">
    <div class="modal-box">
        <h3>重置豆子</h3>
        <div class="form-group">
            <label>用户ID: <span id="beansUid"></span></label>
            <input type="number" id="beansAmount" value="500" min="0" max="99999">
        </div>
        <div class="modal-actions">
            <button class="btn-cancel" onclick="closeBeansModal()">取消</button>
            <button class="btn-primary" onclick="doResetBeans()">重置</button>
        </div>
    </div>
</div>

<script>
let currentResetUid = 0;

function toast(msg) {
    var t = document.getElementById('toast');
    t.textContent = msg; t.style.display = 'block';
    setTimeout(function() { t.style.display = 'none'; }, 2500);
}

async function init() {
    var r = await fetch('../api/admin/check.php', {credentials:'same-origin'});
    var d = await r.json();
    if (!d.ok) { document.body.innerHTML = '<h2 style="text-align:center;margin-top:100px;">无权访问 / 请先登录</h2>'; return; }
    document.getElementById('adminInfo').textContent = d.role === 'super_admin' ? '超级管理员' : d.role === 'observer' ? '观察者' : '管理员';
    window._isObserver = d.role === 'observer';
    if (window._isObserver) toast('观察者仅可查看，无操作权限');
    loadOverview();
    loadRooms(1);

    document.querySelectorAll('.tab-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var tab = this.dataset.tab;
            document.querySelectorAll('.tab-btn').forEach(function(b) { b.classList.remove('active'); });
            document.querySelectorAll('.tab-content').forEach(function(c) { c.classList.remove('active'); });
            this.classList.add('active');
            document.getElementById('tab-' + tab).classList.add('active');
            if (tab === 'games') loadGames(1);
            if (tab === 'users') loadUsers(1);
            if (tab === 'rooms') loadRooms(1);
        });
    });
}

async function loadOverview() {
    var r = await fetch(API + '?action=overview');
    var d = await r.json();
    if (!d.ok) return;
    var o = d.overview;
    document.getElementById('statOverview').innerHTML =
        '<div class="stat-item"><div class="num">' + o.rooms_total + '</div><div class="lbl">总房间</div></div>' +
        '<div class="stat-item"><div class="num">' + o.rooms_active + '</div><div class="lbl">活跃房间</div></div>' +
        '<div class="stat-item"><div class="num">' + o.games_total + '</div><div class="lbl">总局数</div></div>' +
        '<div class="stat-item"><div class="num">' + o.users_total + '</div><div class="lbl">玩家数</div></div>' +
        '<div class="stat-item"><div class="num">' + o.beans_avg + '</div><div class="lbl">人均豆子</div></div>';
}

async function loadRooms(page) {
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
        return '<tr><td>' + r.id + '</td><td>' + (typeNames[r.game_type] || r.game_type) + '</td><td>' + (r.owner_name || ('UID:' + r.owner_uid)) + '</td><td>' + r.player_count + '/' + r.max_players + '</td><td><span class="badge ' + (modeBadges[r.room_type] || '') + '">' + (r.room_type === 'match' ? '匹配' : '开房') + '</span></td><td><span class="badge ' + (statusBadges[r.status] || '') + '">' + (statusNames[r.status] || r.status) + '</span></td><td>' + r.created_at + '</td><td>' + (r.status !== 'finished' && !window._isObserver ? '<button class="action-btn danger" onclick="closeRoom(\'' + r.id + '\')">关闭</button>' : '-') + '</td></tr>';
    }).join('');

    var p = document.getElementById('roomPagination');
    var html = '';
    for (var i = 1; i <= d.pages; i++) {
        html += '<button class="' + (i === page ? 'active' : '') + '" onclick="loadRooms(' + i + ')">' + i + '</button>';
    }
    p.innerHTML = html;
}

async function closeRoom(id) {
    if (!confirm('确认关闭房间 ' + id + '？')) return;
    var d = await apiPost('/admin/mahjong.php', { action: 'close_room', room_id: id });
    if (d.ok) { toast('房间已关闭'); loadRooms(1); loadOverview(); } else { toast(d.msg || '操作失败'); }
}

async function loadGames(page) {
    var d = await api('/admin/mahjong.php?action=games&page=' + page);
    var tbody = document.getElementById('gameTable');

    tbody.innerHTML = d.games.map(function(g) {
        return '<tr><td>' + g.id + '</td><td>' + g.room_id + '</td><td>' + (g.winner_name || '-') + '</td><td>' + (g.fan_type || '-') + '</td><td>×' + g.fan_multiplier + '</td><td>' + g.chicken_count + '</td><td>' + (g.is_self_draw ? '是' : '否') + '</td><td>' + g.created_at + '</td></tr>';
    }).join('');

    var p = document.getElementById('gamePagination');
    var html = '';
    for (var i = 1; i <= d.pages; i++) {
        html += '<button class="' + (i === page ? 'active' : '') + '" onclick="loadGames(' + i + ')">' + i + '</button>';
    }
    p.innerHTML = html;
}

async function loadUsers(page) {
    var r = await fetch(API + '?action=users&page=' + page);
    var d = await r.json();
    var tbody = document.getElementById('userTable');

    tbody.innerHTML = d.users.map(function(u) {
        var rate = u.total_games > 0 ? (u.total_wins / u.total_games * 100).toFixed(1) + '%' : '-';
        var name = u.nickname || u.username || ('UID:' + u.uid);
        var btn = window._isObserver ? '-' : '<button class="action-btn" onclick="showBeansModal(' + u.uid + ',' + u.beans + ')">重置豆子</button>';
        return '<tr><td>' + u.uid + '</td><td>' + name + '</td><td>' + u.beans + '</td><td>' + (u.total_games || 0) + '</td><td>' + (u.total_wins || 0) + '</td><td>' + rate + '</td><td>' + btn + '</td></tr>';
    }).join('');

    var p = document.getElementById('userPagination');
    var html = '';
    for (var i = 1; i <= d.pages; i++) {
        html += '<button class="' + (i === page ? 'active' : '') + '" onclick="loadUsers(' + i + ')">' + i + '</button>';
    }
    p.innerHTML = html;
}

function showBeansModal(uid, cur) {
    currentResetUid = uid;
    document.getElementById('beansUid').textContent = uid;
    document.getElementById('beansAmount').value = cur;
    document.getElementById('beansModal').classList.add('show');
}

function closeBeansModal() {
    document.getElementById('beansModal').classList.remove('show');
}

async function doResetBeans() {
    var amount = document.getElementById('beansAmount').value;
    var d = await apiPost('/admin/mahjong.php', { action: 'reset_beans', uid: currentResetUid, beans: parseInt(amount) });
    if (d.ok) { toast('豆子已重置'); closeBeansModal(); loadUsers(1); loadOverview(); } else { toast(d.msg || '操作失败'); }
}

init();
</script>

</body>
</html>
