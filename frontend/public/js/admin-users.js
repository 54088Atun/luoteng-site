// 管理后台 - 用户管理模块
// 依赖: admin-core.js（esc / roleName / toast / myRole）

let userPage = 1;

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
