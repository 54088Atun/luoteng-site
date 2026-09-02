// 管理后台 - 评论管理模块
// 依赖: admin-core.js（esc / maskName / renderUserAvatar / formatTime / toast / myRole）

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
