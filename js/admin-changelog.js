// 管理后台 - 日志管理模块（changelog）
// 依赖: admin-core.js（esc / escJs / toast / myRole）

let clPage = 1;
let _changelogInitialized = false;

async function handleChangelogPanel() {
    if (_changelogInitialized) { loadChangelog(clPage); return; }
    _changelogInitialized = true;
    if (myRole === 'observer') {
        var addBtn = document.getElementById('clAddBtn');
        if (addBtn) addBtn.style.display = 'none';
    }
    loadChangelog(1);
}

async function loadChangelog(page = 1) {
    clPage = page;
    const q = document.getElementById('clSearch').value.trim();
    const status = document.getElementById('clStatusFilter').value;
    let params = '?page=' + page;
    if (q) params += '&q=' + encodeURIComponent(q);
    if (status) params += '&status=' + encodeURIComponent(status);

    const r = await api('/admin/changelog.php' + params);
    if (!r.ok) { toast(r.msg || '加载失败', true); return; }

    const items = r.items || [];
    const tbody = document.getElementById('clBody');
    if (!items.length) {
        tbody.innerHTML = '';
        document.getElementById('clEmpty').style.display = 'block';
        document.getElementById('clTable').style.display = 'none';
        document.getElementById('clPagination').innerHTML = '';
        return;
    }
    document.getElementById('clEmpty').style.display = 'none';
    document.getElementById('clTable').style.display = '';

    tbody.innerHTML = items.map(function(a) {
        var preview = a.content.length > 50 ? a.content.substring(0, 50) + '...' : a.content;
        var ops;
        if (myRole === 'observer') {
            ops = '<span style="color:var(--text-dim);font-size:0.78rem;">仅查看</span>';
        } else {
            ops = '<button class="btn btn-sm" onclick="clShowEdit(' + a.id + ')">编辑</button>'
                + '<button class="btn btn-sm ' + (a.is_active == 1 ? 'btn-danger' : '') + '" onclick="clToggleActive(' + a.id + ', ' + a.is_active + ')">' + (a.is_active == 1 ? '关闭' : '激活') + '</button>'
                + '<button class="btn btn-sm btn-danger" onclick="clDelete(' + a.id + ')">删除</button>';
        }
        return '<tr>'
            + '<td>' + a.id + '</td>'
            + '<td><strong>' + esc(a.version) + '</strong></td>'
            + '<td>' + esc(a.title) + '</td>'
            + '<td><span class="ann-content-preview" title="' + esc(a.content) + '">' + esc(preview) + '</span></td>'
            + '<td><span class="ann-status ' + (a.is_active == 1 ? 'ann-active' : 'ann-inactive') + '">' + (a.is_active == 1 ? '激活' : '关闭') + '</span></td>'
            + '<td style="white-space:nowrap;">' + esc(a.created_at) + '</td>'
            + '<td style="white-space:nowrap;">' + ops + '</td>'
        + '</tr>';
    }).join('');

    let pagHTML = '';
    const totalPages = r.total_pages || 1;
    for (let i = 1; i <= totalPages; i++) {
        pagHTML += '<button' + (i === page ? ' disabled style="font-weight:bold;border-color:var(--accent);color:var(--accent);"' : '') + ' onclick="loadChangelog(' + i + ')">' + i + '</button>';
    }
    document.getElementById('clPagination').innerHTML = pagHTML;
}

function clShowCreate() {
    document.getElementById('clId').value = '';
    document.getElementById('clVersion').value = '';
    document.getElementById('clTitle').value = '';
    document.getElementById('clContent').value = '';
    document.getElementById('clActive').value = '1';
    document.getElementById('clCreatedAt').value = '';
    document.getElementById('clModalTitle').textContent = '新增日志';
    document.getElementById('clMsg').textContent = '';
    document.getElementById('clModal').classList.add('active');
}

async function clShowEdit(id) {
    const r = await api('/admin/changelog.php?id=' + id);
    if (!r.ok || !r.item) { toast('加载失败', true); return; }
    const a = r.item;
    document.getElementById('clId').value = a.id;
    document.getElementById('clVersion').value = a.version;
    document.getElementById('clTitle').value = a.title;
    document.getElementById('clContent').value = a.content;
    document.getElementById('clActive').value = String(a.is_active);
    document.getElementById('clCreatedAt').value = a.created_at ? a.created_at.replace(' ', 'T').substr(0, 16) : '';
    document.getElementById('clModalTitle').textContent = '编辑日志';
    document.getElementById('clMsg').textContent = '';
    document.getElementById('clModal').classList.add('active');
}

function clCloseModal() {
    document.getElementById('clModal').classList.remove('active');
    document.getElementById('clMsg').textContent = '';
}

async function clSubmit(e) {
    e.preventDefault();
    const id = document.getElementById('clId').value;
    const version = document.getElementById('clVersion').value.trim();
    const title = document.getElementById('clTitle').value.trim();
    const content = document.getElementById('clContent').value.trim();
    const is_active = parseInt(document.getElementById('clActive').value) || 1;
    const createdAtRaw = document.getElementById('clCreatedAt').value;
    const created_at = createdAtRaw ? createdAtRaw.replace('T', ' ') + ':00' : '';
    const msgEl = document.getElementById('clMsg');

    if (!version || !title || !content) {
        msgEl.textContent = '版本号、标题、内容均不能为空';
        msgEl.style.color = '#8CB4C5';
        return;
    }

    const body = { version: version, title: title, content: content, is_active: is_active, created_at: created_at };
    const method = id ? 'PUT' : 'POST';
    if (id) body.id = parseInt(id);

    const r = await api('/admin/changelog.php', { method: method, body: body });

    if (r.ok) {
        clCloseModal();
        loadChangelog(clPage);
        toast(id ? '日志已更新' : '日志已创建');
    } else {
        msgEl.textContent = r.msg || '操作失败';
        msgEl.style.color = '#8CB4C5';
    }
}

async function clToggleActive(id, currentActive) {
    const action = currentActive == 1 ? '关闭' : '激活';
    if (!confirm('确定' + action + '该日志？关闭后前台更新日志页不再展示。')) return;
    const r = await api('/admin/changelog.php', { method: 'PATCH', body: { id: id, is_active: currentActive == 1 ? 0 : 1 } });
    if (!r.ok) { toast(r.msg || '操作失败', true); return; }
    loadChangelog(clPage);
    toast('日志已' + action);
}

async function clDelete(id) {
    if (!confirm('确定删除该日志？此操作不可恢复。')) return;
    const r = await api('/admin/changelog.php?id=' + id, { method: 'DELETE' });
    if (!r.ok) { toast(r.msg || '操作失败', true); return; }
    loadChangelog(clPage);
    toast('日志已删除');
}
