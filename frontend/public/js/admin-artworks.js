// 管理后台 - 作品管理模块
// 依赖: admin-core.js（esc / toast / myRole）

let artworkPage = 1;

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
