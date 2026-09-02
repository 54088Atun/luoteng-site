// 管理后台 - 游戏与数据库管理模块（麻将 / MySQL）
// 依赖: admin-core.js（esc / escHtml / toast / maskName / myRole）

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
