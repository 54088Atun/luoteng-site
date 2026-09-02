// 管理后台 - 操作日志模块
// 依赖: admin-core.js（esc / maskIP / actionName / formatDetail）

let logPage = 1;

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
