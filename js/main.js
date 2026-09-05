// 她胃痛总吃辣 - 前端主逻辑
const API_BASE = '/api';

// === 工具函数 ===
const $ = (s, ctx) => (ctx || document).querySelector(s);
const $$ = (s, ctx) => (ctx || document).querySelectorAll(s);

async function api(path, data = null) {
    const opts = {
        method: data ? 'POST' : 'GET',
        headers: { 'Content-Type': 'application/json' },
    };
    if (data) opts.body = JSON.stringify(data);
    try {
        const res = await fetch(API_BASE + path, opts);
        const result = await res.json().catch(() => ({}));
        result._status = res.status;
        if (res.status >= 500) console.error('[api] 服务器错误', path, res.status);
        return result;
    } catch (err) {
        // 网络层失败（断网 / 超时）：统一兜底，避免调用方中断
        console.error('[api] 请求失败:', path, err);
        return { ok: false, msg: '网络异常，请稍后重试', _status: 0 };
    }
}

// === 会话管理 ===
let currentUser = null;

async function checkSession() {
    const r = await api('/check_session.php');
    if (r.ok && r.logged_in) {
        currentUser = r.user;
        updateNav();
        loadHistory();
    }
}

// 供子页面（artwork/profile 等）同步登录态：artwork.js 等文件无法直接给模块级 let 变量赋值，
// 统一走此入口，避免 window.currentUser 与模块级 currentUser 双变量不一致导致误判未登录
window.setCurrentUser = function (u) {
    currentUser = u;
    if (typeof updateNav === 'function') updateNav();
};

function updateNav() {
    const navUser = $('#navUser');
    if (!navUser) return;
    if (currentUser) {
        const name = currentUser.nickname || currentUser.username;
        const adminLink = (currentUser.role === 'super_admin' || currentUser.role === 'admin' || currentUser.role === 'observer')
            ? '<a href="pages/admin.php" class="admin-link">管理</a>' : '';
        let avatarHtml = '';
        if (currentUser.avatar) {
            const avatarSrc = (currentUser.avatar.startsWith('/') || currentUser.avatar.startsWith('http'))
                ? currentUser.avatar
                : (currentUser.avatar.indexOf('/') !== -1
                    ? '/' + currentUser.avatar
                    : '/uploads/avatars/' + currentUser.avatar);
            avatarHtml = '<span class="nav-avatar-wrap">'
                + '<img class="nav-avatar" src="' + escapeHtml(avatarSrc) + '" alt="" onerror="var s=this.nextElementSibling;this.style.display=\'none\';if(s)s.style.display=\'flex\'">'
                + '<span class="nav-avatar-fallback" style="display:none">' + escapeHtml(name).charAt(0).toUpperCase() + '</span>'
                + '</span>';
        } else {
            avatarHtml = '<span class="nav-avatar-wrap">'
                + '<span class="nav-avatar-fallback">' + escapeHtml(name).charAt(0).toUpperCase() + '</span>'
                + '</span>';
        }
        navUser.innerHTML = `
            ${adminLink}${avatarHtml}<a href="pages/profile.html" class="user-greeting">${escapeHtml(name)} 个人中心</a>
            <button class="btn btn-logout" onclick="logout()">退出</button>
        `;
    } else {
        navUser.innerHTML = `
            <button class="btn btn-login" onclick="openModal('login')">登录</button>
            <button class="btn btn-register" onclick="openModal('register')">注册</button>
        `;
    }
    const deleteArea = $('#deleteArea');
    if (deleteArea) deleteArea.style.display = currentUser ? 'block' : 'none';
}

async function logout() {
    await api('/logout.php');
    currentUser = null;
    updateNav();
    const historyList = $('#historyList');
    if (historyList) historyList.innerHTML = '<div class="history-empty">已退出登录</div>';
}

// === 模态框 ===
let modalMode = 'login';

function openModal(mode, message) {
    modalMode = mode;
    const overlay = $('#modalOverlay');
    // 子页面没有 modal 容器，降级为 toast + 跳转首页
    if (!overlay) {
        showToast(message || '请先登录');
        setTimeout(function() { window.location.href = '../index.html?action=' + mode; }, 800);
        return;
    }
    overlay.classList.add('active');
    $('#modalTitle').innerHTML = mode === 'login' ? '登<span>录</span>' : '注<span>册</span>';
    const accountGroup = $('#modalAccountGroup');
    const extraGroup = $('#modalExtraGroup');
    const userInput = $('#modalUsername');
    const nickInput = $('#modalNickname');
    if (mode === 'login') {
        accountGroup.style.display = 'block';
        extraGroup.style.display = 'block';
        userInput.closest('.form-group').style.display = 'none';
        nickInput.closest('.form-group').style.display = 'none';
        $('#modalConfirmPasswordGroup').style.display = 'none';
        $('#modalPhone').closest('.form-group').style.display = 'none';
        $('#modalEmail').closest('.form-group').style.display = 'none';
        extraGroup.querySelector('p').style.display = 'none';
        userInput.required = false;
        nickInput.required = false;
        $('#modalAccount').required = true;
    } else {
        accountGroup.style.display = 'none';
        extraGroup.style.display = 'block';
        userInput.closest('.form-group').style.display = 'block';
        nickInput.closest('.form-group').style.display = 'block';
        $('#modalConfirmPasswordGroup').style.display = 'block';
        $('#modalPhone').closest('.form-group').style.display = 'block';
        $('#modalEmail').closest('.form-group').style.display = 'block';
        extraGroup.querySelector('p').style.display = 'block';
        userInput.required = false;
        nickInput.required = false;
        $('#modalAccount').required = false;
    }
    // 登录兼容 6 位旧数字密码，注册要求 8-20 位任意字符
    const pwdInput = $('#modalPassword');
    pwdInput.minLength = mode === 'login' ? 6 : 8;
    pwdInput.maxLength = 20;
    pwdInput.placeholder = mode === 'login' ? '6 位旧密码或 8-20 位新密码' : '8-20 位，数字/字母/字符';

    $('#modalSubmit').textContent = mode === 'login' ? '登录' : '注册';
    $('#modalSwitch').innerHTML = mode === 'login'
        ? '没有账号？<a onclick="openModal(\'register\')">去注册</a>'
        : '已有账号？<a onclick="openModal(\'login\')">去登录</a>';
    const msgEl = $('#modalMsg');
    if (message) {
        msgEl.style.color = '#ff8c00';
        msgEl.textContent = message;
    } else {
        msgEl.textContent = '';
    }
    $('#modalForm').reset();
    overlay.onclick = e => { if (e.target === overlay) closeModal(); };
}

function closeModal() {
    $('#modalOverlay').classList.remove('active');
}

// === #19 统一按钮加载态工具 ===
// 提交中：加 .btn-loading（CSS 内嵌 spinner）+ 文案变化；完成后 reset 还原文案
function setBtnLoading(btn, label) {
    if (!btn) return;
    btn.dataset.origLabel = btn.textContent;
    btn.classList.add('btn-loading');
    btn.setAttribute('aria-label', label || '提交中');
    btn.textContent = label || '提交中...';
}
function resetBtnLoading(btn) {
    if (!btn) return;
    btn.classList.remove('btn-loading');
    btn.removeAttribute('aria-label');
    btn.textContent = btn.dataset.origLabel || btn.textContent;
    delete btn.dataset.origLabel;
}

async function handleFormSubmit(e) {
    e.preventDefault();
    const password = $('#modalPassword').value;
    const msgEl = $('#modalMsg');

    // 密码规则：注册为 8-20 位任意字符；登录额外兼容旧 6 位纯数字密码
    const isSixDigit = /^\d{6}$/.test(password);
    const isNewFormat = /^\S{8,20}$/.test(password);
    const okForLogin = isNewFormat || (modalMode === 'login' && isSixDigit);
    if (!okForLogin) {
        msgEl.style.color = '#8CB4C5';
        msgEl.textContent = modalMode === 'login'
            ? '密码为 6 位旧数字密码，或 8-20 位不含空格的任意字符'
            : '密码需为 8-20 位，可使用数字、字母和特殊字符';
        return;
    }

    if (modalMode === 'login') {
        const account = $('#modalAccount').value.trim();
        if (!account) {
            msgEl.style.color = '#8CB4C5';
            msgEl.textContent = '请输入用户名/手机号/邮箱';
            return;
        }
        setBtnLoading($('#modalSubmit'), '登录中...');
        const r = await api('/login.php', { account, password });
        resetBtnLoading($('#modalSubmit'));
        if (r.ok) {
            currentUser = r.user;
            sessionStorage.removeItem('ann_shown');
            updateNav();
            loadHistory();
            closeModal();
            // 原 6 位密码用户登录后给出醒目提示
            if (r.legacy_6digit) {
                showLegacyPrompt(r.msg || '您的账户仍使用原 6 位密码，系统已自动在末尾补两个 0，建议尽快修改密码。');
            }
            if (r.user.role === 'super_admin' || r.user.role === 'admin' || r.user.role === 'observer') {
                window.location.href = 'pages/admin.php';
            }
        } else {
            // 429 锁定状态用醒目的错误色，其他保持提示色
            const isLocked = r._status === 429;
            msgEl.style.color = isLocked ? '#ff6b6b' : '#8CB4C5';
            msgEl.textContent = r.msg || '登录失败';

            if (isLocked) {
                const submitBtn = e.target.querySelector('button[type="submit"]');
                if (submitBtn) {
                    submitBtn.disabled = true;
                    // 15 分钟后自动恢复（与后端锁定时间一致）
                    setTimeout(() => { submitBtn.disabled = false; }, 15 * 60 * 1000);
                }
            }
        }
    } else {
        const confirmPassword = $('#modalConfirmPassword').value;
        if (password !== confirmPassword) {
            msgEl.style.color = '#8CB4C5';
            msgEl.textContent = '两次输入的密码不一致';
            return;
        }
        const username = $('#modalUsername').value.trim();
        const nickname = $('#modalNickname').value.trim();
        const phone = $('#modalPhone').value.trim();
        const email = $('#modalEmail').value.trim();
        setBtnLoading($('#modalSubmit'), '注册中...');
        const r = await api('/register.php', { username, nickname, password, confirm_password: confirmPassword, phone, email });
        resetBtnLoading($('#modalSubmit'));
        if (r.ok) {
            currentUser = r.user;
            updateNav();
            loadHistory();
            closeModal();
        } else {
            msgEl.style.color = '#8CB4C5';
            msgEl.textContent = r.msg || '注册失败';
        }
    }
}

// === 密码可见性切换 ===
window.togglePwd = function(inputId, el) {
    var input = document.getElementById(inputId);
    if (input.type === 'password') {
        input.type = 'text';
        el.textContent = '🙈';
    } else {
        input.type = 'password';
        el.textContent = '👁';
    }
};

// === 随机昵称 ===
function randomNickname() {
    const adjs = ['清一色','混一色','杠上花','海底捞','自摸','听牌','碰碰胡','十三幺','大四喜','小三元'];
    const nouns = ['一筒','二筒','三筒','五筒','六筒','七筒','八筒','九筒','红中','发财','白板','幺鸡'];
    const nick = adjs[Math.floor(Math.random() * adjs.length)] + nouns[Math.floor(Math.random() * nouns.length)] + Math.floor(Math.random() * 90 + 10);
    $('#modalNickname').value = nick;
}

// === 作品集加载 ===
// #11 骨架屏：数据加载完成前渲染 shimmer 骨架块（对齐卡片尺寸），加载后由真实卡片替换
function renderGallerySkeleton(grid) {
    var n = grid.dataset.showAll === 'true' ? 9 : 5;
    var html = '';
    for (var i = 0; i < n; i++) {
        // 与 .gallery-card 同构（card-image + card-body），保证替换时高度一致，避免 CLS
        html += '<div class="gallery-skeleton" aria-hidden="true">' +
            '<div class="card-image"></div>' +
            '<div class="card-body">' +
            '<span class="sk-line sk-tag"></span>' +
            '<span class="sk-line sk-title"></span>' +
            '<span class="sk-line sk-desc"></span>' +
            '</div>' +
            '</div>';
    }
    grid.innerHTML = html;
}

// #10 图片懒加载渐入：IntersectionObserver 监听 .gallery-card 图片，进入视口加 .fade-in 淡入（保留 loading="lazy"）
var __galleryImgObserver = null;
function observeGalleryImages() {
    var imgs = $$('.gallery-card .card-image img');
    if (!imgs.length) return;
    if (typeof IntersectionObserver === 'undefined') {
        imgs.forEach(function (img) { img.classList.add('fade-in'); });
        return;
    }
    if (!__galleryImgObserver) {
        __galleryImgObserver = new IntersectionObserver(function (entries) {
            entries.forEach(function (en) {
                if (en.isIntersecting) {
                    en.target.classList.add('fade-in');
                    __galleryImgObserver.unobserve(en.target);
                }
            });
        }, { rootMargin: '100px 0px' });
    }
    imgs.forEach(function (img) {
        if (!img.classList.contains('fade-in')) __galleryImgObserver.observe(img);
    });
}

// Gallery state（#18 加载更多：首屏渲染 galleryPerPage 条，点击「加载更多」逐步追加）
let galleryAllArtworks = [];
let galleryLoadedCount = 9;
let galleryPerPage = 9;

function artworkCardHTML(w, i, icons) {
    const icon = icons[i % icons.length];
    const imageHTML = (w.images && w.images.length)
        ? '<img src="' + escapeHtml(w.images[0].image_url) + '" alt="' + escapeHtml(w.title) + '" loading="lazy">'
        : (w.image_url ? '<img src="' + escapeHtml(w.image_url) + '" alt="' + escapeHtml(w.title) + '" loading="lazy">' : icon);
    // 站点根绝对路径：兼容首页(index.html 根目录)与画廊页(/pages/gallery.html)两种入口，避免 pages/ 下解析成 /pages/pages/artwork.html 404
    const href = '/pages/artwork.html?id=' + w.id;
    // 卡片为真实链接（可爬取/可键盘访问），下载链接作为兄弟元素避免 a 嵌套
    return '<div class="gallery-card">' +
        '<a class="gallery-card-link" href="' + href + '" onclick="recordVisit(\'' + escapeHtml(w.title) + '\', \'pages/artwork.html?id=' + w.id + '\')">' +
        '<div class="card-image">' + imageHTML + '</div>' +
        '<div class="card-body">' +
        '<span class="card-tag">' + escapeHtml(w.category) + '</span>' +
        '<h3>' + escapeHtml(w.title) + '</h3>' +
        '<p>' + escapeHtml(w.description) + '</p>' +
        '</div></a>' +
        (w.file_url ? '<a href="' + escapeHtml(w.file_url) + '" class="gallery-download" download>下载文件</a>' : '') +
        '</div>';
}

// #11 骨架屏收尾：数据加载完成后先让骨架 shimmer 停止并淡出，再替换为真实卡片（避免闪动）
var __galleryPaintToken = 0;
function paintGallery(grid, html) {
    var skeletons = grid.querySelectorAll('.gallery-skeleton');
    if (!skeletons.length) {
        grid.innerHTML = html;
        return;
    }
    var token = ++__galleryPaintToken;
    skeletons.forEach(function (s) { s.classList.add('is-done'); });
    setTimeout(function () {
        if (token !== __galleryPaintToken) return; // 期间有新的渲染请求，放弃本次延迟替换
        grid.innerHTML = html;
    }, 200);
}

// #18 加载更多：渲染已加载条数，更新「加载更多」按钮状态
function renderGalleryPage() {
    var icons = ['🎨', '📷', '✏️', '🖌️', '📐', '🖊️'];
    var grid = $('#galleryGrid');
    if (!grid) return;
    var items = galleryAllArtworks.slice(0, galleryLoadedCount);
    paintGallery(grid, items.map(function(w, i) {
        return artworkCardHTML(w, i, icons);
    }).join(''));
    updateLoadMore();
    observeGalleryImages();
}
function updateLoadMore() {
    var btn = $('#loadMoreBtn');
    if (!btn) return;
    var total = galleryAllArtworks.length;
    var done = $('#loadMoreDone');
    if (total > 0 && galleryLoadedCount >= total) {
        btn.style.display = 'none';
        if (done) done.style.display = '';
    } else {
        btn.style.display = total > 0 ? '' : 'none';
        if (done) done.style.display = 'none';
    }
}

function loadMoreGallery() {
    galleryLoadedCount += galleryPerPage;
    renderGalleryPage();
}

async function loadArtworks() {
    var grid = $('#galleryGrid');
    if (!grid) return;
    // #11 骨架屏：仅在网格为空（首屏/整页）时显示，避免搜索重载时闪动
    if (grid.children.length === 0) renderGallerySkeleton(grid);
    var searchInput = $('#gallerySearch');
    var search = searchInput ? searchInput.value.trim() : '';
    var clearBtn = $('#gallerySearchClear');
    if (clearBtn) clearBtn.classList.toggle('visible', search.length > 0);

    var params = search ? '?search=' + encodeURIComponent(search) : '';
    var r = await api('/get_artworks.php' + params);
    if (!r.ok || !r.artworks.length) {
        paintGallery(grid, '<p style="color:var(--text-dim);text-align:center;grid-column:1/-1;">' + (search ? '未找到匹配作品' : '暂无作品') + '</p>');
        return;
    }

    if (grid.dataset.showAll === 'true' && !search) {
        galleryAllArtworks = r.artworks;
        galleryLoadedCount = Math.min(galleryPerPage, r.artworks.length);
        renderGalleryPage();
        return;
    }

    var icons = ['🎨', '📷', '✏️', '🖌️', '📐', '🖊️'];
    var displayWorks = r.artworks;
    var hasMore = r.artworks.length > 5 && !search && !grid.dataset.showAll;
    if (hasMore) displayWorks = r.artworks.slice(0, 5);

    paintGallery(grid, displayWorks.map(function(w, i) {
        return artworkCardHTML(w, i, icons);
    }).join(''));
    observeGalleryImages();

    // #18 搜索/首页场景不显示「加载更多」按钮（搜索展示全部匹配，首页为"查看更多"卡片）
    var lmBtn = $('#loadMoreBtn');
    if (lmBtn) lmBtn.style.display = 'none';
    var lmDone = $('#loadMoreDone');
    if (lmDone) lmDone.style.display = 'none';

    if (hasMore) {
        grid.innerHTML += '<a class="gallery-card gallery-more-card" href="pages/gallery.html" style="display:flex;align-items:center;justify-content:center;flex-direction:column;text-decoration:none;border:2px dashed #d0cbc4;min-height:200px;">' +
            '<div class="page-icon" style="font-size:2.5rem;">📂</div>' +
            '<h4 style="margin-top:0.5rem;color:#6b6058;">查看更多作品</h4>' +
            '<p style="color:var(--text-dim);">浏览全部作品 →</p>' +
            '</a>';
    }
}

// === 浏览历史 ===
async function loadHistory() {
    const list = $('#historyList');
    if (!list || !currentUser) return;
    const r = await api('/get_history.php');
    if (!r.ok || !r.history.length) {
        list.innerHTML = '<div class="history-empty">还没有浏览记录，去逛逛吧~</div>';
        return;
    }
    list.innerHTML = r.history.map(h => `
        <div class="history-item">
            <a href="${escapeHtml(h.page_url)}">${escapeHtml(h.page_name)}</a>
            <span class="time">${formatTime(h.visited_at)}</span>
        </div>
    `).join('');
}

async function recordVisit(pageName, pageUrl) {
    if (!currentUser) {
        openModal('login', '请先注册/登录后再使用此功能');
        return false;
    }
    if (currentUser) {
        await api('/save_history.php', { page_name: pageName, page_url: pageUrl });
    }

    // 维护检查：作品集页面
    if (window.__maintenance && pageUrl && pageUrl.startsWith('pages/artwork.html') && !window.__maintenance.gallery) {
        showMaintOverlay();
        return false;
    }

    if (pageUrl && !pageUrl.startsWith('#')) {
        window.location.href = '/' + pageUrl;
    }
    return false;
}

function showMaintOverlay() {
    if (document.getElementById('maint-overlay')) return;
    var overlay = document.createElement('div');
    overlay.id = 'maint-overlay';
    overlay.className = 'ann-overlay';
    overlay.innerHTML =
        '<div class="ann-modal">' +
            '<h2>页面正在维护，请耐心等待</h2>' +
            '<div class="ann-content">该页面暂时关闭维护中，站长正在努力修复，请稍后再来~</div>' +
            '<div class="ann-actions">' +
                '<button class="ann-close">关闭</button>' +
            '</div>' +
        '</div>';
    document.body.appendChild(overlay);
    overlay.querySelector('.ann-close').onclick = function() {
        overlay.remove();
    };
}

function formatTime(dt) {
    const d = new Date(dt);
    const now = new Date();
    const diff = now - d;
    if (diff < 60000) return '刚刚';
    if (diff < 3600000) return Math.floor(diff / 60000) + '分钟前';
    if (diff < 86400000) return Math.floor(diff / 3600000) + '小时前';
    return d.toLocaleDateString('zh-CN');
}

function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
}

// === 彩蛋: Konami 代码 ===
let konamiIndex = 0;
const konamiCode = ['ArrowUp','ArrowUp','ArrowDown','ArrowDown','ArrowLeft','ArrowRight','ArrowLeft','ArrowRight','b','a'];
document.addEventListener('keydown', e => {
    if (e.key === konamiCode[konamiIndex]) {
        konamiIndex++;
        if (konamiIndex === konamiCode.length) {
            konamiIndex = 0;
            // 隐藏小页已迁移为 Vue 路由
            window.location.href = '/extras/secret';
        }
    } else {
        konamiIndex = 0;
    }
});

// === 删除记录 ===
let deleteMenuOpen = false;

function showToast(message, isError) {
    let toast = $('#toastNotification');
    if (!toast) {
        toast = document.createElement('div');
        toast.id = 'toastNotification';
        toast.style.cssText = 'position:fixed;bottom:2rem;left:50%;transform:translateX(-50%);z-index:300;padding:0.7rem 1.5rem;border-radius:8px;font-size:0.9rem;color:#fff;transition:opacity 0.3s;pointer-events:none;';
        document.body.appendChild(toast);
    }
    toast.style.background = isError ? 'rgba(255,59,59,0.9)' : 'rgba(0,180,100,0.9)';
    toast.style.opacity = '1';
    toast.textContent = message;
    clearTimeout(toast._timeout);
    toast._timeout = setTimeout(function() { toast.style.opacity = '0'; }, 2500);
}

/**
 * 展示原 6 位密码用户的登录提示
 */
function showLegacyPrompt(message) {
    if (document.getElementById('legacy-prompt-overlay')) return;
    const overlay = document.createElement('div');
    overlay.id = 'legacy-prompt-overlay';
    overlay.className = 'ann-overlay';
    overlay.innerHTML =
        '<div class="ann-modal">' +
            '<h2>密码已自动补齐</h2>' +
            '<div class="ann-content">' + escapeHtml(message) + '</div>' +
            '<div class="ann-actions">' +
                '<button class="ann-close">我知道了</button>' +
            '</div>' +
        '</div>';
    document.body.appendChild(overlay);
    overlay.querySelector('.ann-close').onclick = function() {
        overlay.remove();
    };
    overlay.onclick = function(e) {
        if (e.target === overlay) overlay.remove();
    };
}

function toggleDeleteMenu() {
    if (!currentUser) {
        openModal('login', '请先注册/登录后再使用此功能');
        return;
    }
    const menu = $('#deleteMenu');
    if (!menu) return;
    deleteMenuOpen = !deleteMenuOpen;
    menu.style.display = deleteMenuOpen ? 'block' : 'none';
}

async function deleteRecords(type) {
    if (!currentUser) return;
    const labels = { all: '全部记录', visits: '浏览记录', confessions: '告白墙', moods: '心情板' };
    if (!confirm('确定删除你的「' + (labels[type] || type) + '」吗？此操作不可恢复。')) return;
    const r = await api('/delete_records.php', { type: type });
    if (r.ok) {
        const menu = $('#deleteMenu');
        if (menu) menu.style.display = 'none';
        deleteMenuOpen = false;
        showToast(r.msg);
        loadHistory();
    } else {
        showToast(r.msg || '删除失败', true);
    }
}

// 点击其他地方关闭删除菜单
document.addEventListener('click', function(e) {
    if (deleteMenuOpen && !e.target.closest('#deleteMenu') && !e.target.closest('#deleteBtn')) {
        const menu = $('#deleteMenu');
        if (menu) menu.style.display = 'none';
        deleteMenuOpen = false;
    }
});

// === 移动端抽屉导航（全屏滑入，仅 ≤768px 生效） ===
// 由 JS 注入汉堡按钮 + 抽屉 + 遮罩，克隆导航链接与用户区到抽屉
function initMobileDrawer() {
    var navbar = document.querySelector('.navbar');
    if (!navbar) return;

    // 1. 汉堡按钮（插到 nav-logo 之后，44×44 触控目标）
    var toggle = document.createElement('button');
    toggle.className = 'menu-toggle';
    toggle.setAttribute('aria-label', '打开菜单');
    toggle.setAttribute('aria-expanded', 'false');
    toggle.innerHTML = '<svg viewBox="0 0 24 24"><path d="M3 6h18M3 12h18M3 18h18"/></svg>';
    var logo = navbar.querySelector('.nav-logo');
    if (logo) {
        logo.parentNode.insertBefore(toggle, logo.nextSibling);
    } else {
        navbar.appendChild(toggle);
    }

    // 2. 抽屉容器 + 遮罩（追加到 body）
    var drawer = document.createElement('div');
    drawer.className = 'nav-drawer';
    drawer.setAttribute('aria-label', '导航菜单');
    var overlay = document.createElement('div');
    overlay.className = 'nav-overlay';
    document.body.appendChild(drawer);
    document.body.appendChild(overlay);

    // 3. 克隆导航链接与用户区进抽屉（内联 onclick 保留）
    var links = navbar.querySelector('.nav-links');
    var linksContainer = document.createElement('div');
    linksContainer.className = 'nav-drawer-links';
    if (links) {
        linksContainer.innerHTML = links.innerHTML;
    }
    drawer.appendChild(linksContainer);

    // 用户区容器：每次打开时从顶部导航实时同步（克隆当前 DOM 状态，而非初始快照）
    var drawerUser = document.createElement('div');
    drawerUser.className = 'nav-user nav-drawer-user';
    drawer.appendChild(drawerUser);

    // 4. 打开/关闭逻辑
    function syncDrawerUser() {
        var navUser = navbar.querySelector('#navUser, .nav-user');
        if (!navUser) return;
        drawerUser.innerHTML = navUser.innerHTML;
    }
    function openDrawer() {
        syncDrawerUser();
        document.body.classList.add('nav-open');
        toggle.setAttribute('aria-expanded', 'true');
        toggle.setAttribute('aria-label', '关闭菜单');
        toggle.innerHTML = '<svg viewBox="0 0 24 24"><path d="M18 6L6 18M6 6l12 12"/></svg>';
    }
    function closeDrawer() {
        document.body.classList.remove('nav-open');
        toggle.setAttribute('aria-expanded', 'false');
        toggle.setAttribute('aria-label', '打开菜单');
        toggle.innerHTML = '<svg viewBox="0 0 24 24"><path d="M3 6h18M3 12h18M3 18h18"/></svg>';
    }
    toggle.addEventListener('click', function() {
        if (document.body.classList.contains('nav-open')) {
            closeDrawer();
        } else {
            openDrawer();
        }
    });
    overlay.addEventListener('click', closeDrawer);
    // 点击抽屉内链接/按钮后关闭
    drawer.addEventListener('click', function(e) {
        if (e.target.closest('a, button')) closeDrawer();
    });
    // Esc 关闭
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') closeDrawer();
    });
}

// === 移动端底部 Tab 栏（悬浮岛，仅 ≤768px 显示） ===
// 由 JS 统一注入，覆盖所有引用 main.js 的前台页面（游戏区后续单独接入）
function initMobileTabbar() {
    // 图标：Feather 风格内联 SVG（stroke），不依赖外部资源
    var ICONS = {
        home: '<svg viewBox="0 0 24 24"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>',
        grid: '<svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>',
        gamepad: '<svg viewBox="0 0 24 24"><path d="M15 5H9a7 7 0 0 0-7 7v4a3 3 0 0 0 6 0v-1h8v1a3 3 0 0 0 6 0v-4a7 7 0 0 0-7-7z"/><circle cx="7.5" cy="11" r="0.5"/><circle cx="10.5" cy="8.5" r="0.5"/></svg>',
        user: '<svg viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
        layers: '<svg viewBox="0 0 24 24"><polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/></svg>'
    };

    var path = window.location.pathname;
    var inPages = path.indexOf('/pages/') !== -1;
    var base = inPages ? '../' : '';
    var items = [
        { label: '首页', icon: ICONS.home, href: base + 'index.html', active: path === '/' || path.endsWith('/index.html') || path.endsWith('/index.php') },
        { label: '作品集', icon: ICONS.grid, href: base + 'pages/gallery.html', active: path.indexOf('/pages/gallery') !== -1 },
        { label: '游戏', icon: ICONS.gamepad, href: '/games', active: path.indexOf('/games') !== -1 && path !== '/games/mahjong' },
        { label: '小小众', icon: ICONS.layers, href: base + 'pages/extras.html', active: path.indexOf('/pages/extras') !== -1 },
        { label: '我的', icon: ICONS.user, href: base + 'pages/profile.html', active: path.indexOf('/pages/profile') !== -1 }
    ];

    var tabbar = document.createElement('nav');
    tabbar.className = 'mobile-tabbar';
    tabbar.setAttribute('aria-label', '主导航');
    var html = '';
    for (var i = 0; i < items.length; i++) {
        var it = items[i];
        html += '<a href="' + it.href + '"' + (it.active ? ' class="active" aria-current="page"' : '') + '>' +
            it.icon + '<span>' + it.label + '</span></a>';
    }
    tabbar.innerHTML = html;
    document.body.appendChild(tabbar);
    document.body.classList.add('has-mobile-tabbar');
}

// === 主题切换过渡接线（#4） ===
// CSS 规则 html.theme-transition * 已就绪（style.css），此处接线使其可被触发：
// 主题切换时给 <html> 短暂添加 .theme-transition 类，过渡结束后移除。
// 站点暂未实现主题切换 UI，暴露全局 hook + 监听自定义 themechange 事件供未来接入。
window.addThemeTransition = function (duration) {
    var d = duration || 300;
    var html = document.documentElement;
    html.classList.add('theme-transition');
    clearTimeout(window.__themeTransitionTimer);
    window.__themeTransitionTimer = setTimeout(function () {
        html.classList.remove('theme-transition');
    }, d + 50);
};
document.addEventListener('themechange', function (e) {
    window.addThemeTransition(e && e.detail && e.detail.duration);
});

// === 前台公共页脚 + 返回顶部（B 项） ===
// 由 JS 统一注入，避免 10+ 页面重复维护；页面已存在 <footer> 时跳过（index/gallery/extras/wuweiqiyue 自带）
function initSiteFooter() {
    if (document.querySelector('footer')) return;

    var footer = document.createElement('footer');
    footer.className = 'footer';
    footer.setAttribute('role', 'contentinfo');
    footer.innerHTML =
        '<p>© 2026 陆筒工作室 | Luto Studio · 六圆点构筑的私人创作隔间</p>' +
        '<p><a href="https://beian.miit.gov.cn/" rel="noreferrer" target="_blank">黔ICP备2025046386号-2</a></p>' +
        '<p><a href="https://beian.mps.gov.cn/#/query/webSearch?code=52012102005239" rel="noreferrer" target="_blank">' +
        '<img src="/css/images/备案图标.png" alt="备案图标" loading="lazy" style="width:16px;height:16px;vertical-align:middle;margin-right:4px;border:0;">' +
        '贵公网安备52012102005239号</a></p>';
    document.body.appendChild(footer);
}

// === 返回顶部（#17）===
// 独立注入，覆盖所有引用 main.js 的页面（含自带 footer 的 index/gallery/extras/wuweiqiyue），滚动超 400px 显示（rAF 节流）
function initBackToTop() {
    // 返回顶部按钮：触控目标 48px，滚动超 400px 显示（rAF 节流）
    var btn = document.createElement('button');
    btn.className = 'back-to-top';
    btn.setAttribute('aria-label', '返回顶部');
    btn.innerHTML = '↑';
    btn.addEventListener('click', function() {
        var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (reduce) { window.scrollTo(0, 0); return; }
        window.scrollTo({ top: 0, behavior: 'smooth' });
    });
    document.body.appendChild(btn);

    var ticking = false;
    function updateTopBtn() {
        btn.classList.toggle('show', window.scrollY > 400);
        ticking = false;
    }
    window.addEventListener('scroll', function() {
        if (!ticking) {
            window.requestAnimationFrame(updateTopBtn);
            ticking = true;
        }
    }, { passive: true });
    updateTopBtn();
}

// === 阅读进度条（#12）===
// 长内容页（滚动高度 > 视口 2.5 倍）顶部注入 2px 渐变进度条，滚动 rAF 更新 scaleX
function initReadingProgress() {
    var doc = document.documentElement;
    var threshold = Math.max(window.innerHeight * 2.5, 1600);
    if (doc.scrollHeight <= threshold) return;

    var bar = document.createElement('div');
    bar.className = 'reading-progress';
    bar.setAttribute('aria-hidden', 'true');
    document.body.appendChild(bar);

    var ticking = false;
    function update() {
        var st = window.scrollY || doc.scrollTop;
        var sh = doc.scrollHeight - window.innerHeight;
        var p = sh > 0 ? Math.min(1, Math.max(0, st / sh)) : 0;
        bar.style.transform = 'scaleX(' + p + ')';
        ticking = false;
    }
    window.addEventListener('scroll', function () {
        if (!ticking) { window.requestAnimationFrame(update); ticking = true; }
    }, { passive: true });
    window.addEventListener('resize', function () {
        if (!ticking) { window.requestAnimationFrame(update); ticking = true; }
    });
    update();
}

// === 磁吸按钮（#20）===
// 鼠标靠近 hero CTA 时，按钮朝光标方向小幅位移（≤6px），离开回弹；仅桌面精确指针设备启用
function initMagnetButtons() {
    if (!window.matchMedia('(hover: hover) and (pointer: fine)').matches) return;
    var btns = $$('.hero-actions .btn-primary');
    if (!btns.length) return;
    var MAX = 6;
    btns.forEach(function (btn) {
        var raf = null;
        var pending = null;
        function apply() {
            var p = pending; pending = null;
            if (p) {
                btn.style.setProperty('--magnet-x', p.x + 'px');
                btn.style.setProperty('--magnet-y', p.y + 'px');
            }
            raf = null;
        }
        btn.addEventListener('mousemove', function (e) {
            var r = btn.getBoundingClientRect();
            var hx = Math.max(r.width / 2, 1);
            var hy = Math.max(r.height / 2, 1);
            var nx = Math.max(-1, Math.min(1, (e.clientX - (r.left + r.width / 2)) / hx));
            var ny = Math.max(-1, Math.min(1, (e.clientY - (r.top + r.height / 2)) / hy));
            pending = { x: (nx * MAX).toFixed(1), y: (ny * MAX).toFixed(1) };
            if (!raf) raf = window.requestAnimationFrame(apply);
        }, { passive: true });
        btn.addEventListener('mouseleave', function () {
            if (raf) window.cancelAnimationFrame(raf);
            raf = null; pending = null;
            btn.style.setProperty('--magnet-x', '0px');
            btn.style.setProperty('--magnet-y', '0px');
        });
    });
}

// === 卡片 3D 倾斜（#21）===
// 鼠标在卡片内移动时按位置旋转 rotateX/rotateY（≤8°），离开回弹；仅桌面精确指针设备启用
function initCardTilt() {
    if (!window.matchMedia('(hover: hover) and (pointer: fine)').matches) return;
    var cards = $$('.gallery-card, .page-card');
    if (!cards.length) return;
    var MAX_X = 6;  // rotateX，随鼠标 Y 变化
    var MAX_Y = 8;  // rotateY，随鼠标 X 变化
    cards.forEach(function (card) {
        var raf = null;
        var pending = null;
        function apply() {
            var p = pending; pending = null;
            if (p) {
                card.style.setProperty('--tilt-x', p.rx + 'deg');
                card.style.setProperty('--tilt-y', p.ry + 'deg');
            }
            raf = null;
        }
        card.addEventListener('mousemove', function (e) {
            var r = card.getBoundingClientRect();
            if (!r.width || !r.height) return;
            var px = Math.max(0, Math.min(1, (e.clientX - r.left) / r.width));
            var py = Math.max(0, Math.min(1, (e.clientY - r.top) / r.height));
            pending = {
                rx: ((0.5 - py) * MAX_X).toFixed(2),
                ry: ((px - 0.5) * MAX_Y).toFixed(2)
            };
            if (!raf) raf = window.requestAnimationFrame(apply);
        }, { passive: true });
        card.addEventListener('mouseleave', function () {
            if (raf) window.cancelAnimationFrame(raf);
            raf = null; pending = null;
            card.style.setProperty('--tilt-x', '0deg');
            card.style.setProperty('--tilt-y', '0deg');
        });
    });
}

// === 初始化 ===
document.addEventListener('DOMContentLoaded', () => {
    checkSession();
    loadArtworks();
    initMobileTabbar();
    initMobileDrawer();
    initSiteFooter();
    initBackToTop();
    initReadingProgress();
    initMagnetButtons();
    initCardTilt();

    // 导航栏滚动阴影：用 IntersectionObserver 观察页首哨兵元素，替代 scroll 监听，滚动不占主线程
    // 根视口上边界内缩 60px → 滚动超过 60px 时哨兵脱离可见区，触发 .scrolled
    const navbar = document.querySelector('.navbar');
    if (navbar) {
        const sentinel = document.createElement('div');
        sentinel.style.cssText = 'position:absolute;top:0;left:0;width:1px;height:1px;pointer-events:none;';
        document.body.prepend(sentinel);
        const navShadowObserver = new IntersectionObserver(function (entries) {
            navbar.classList.toggle('scrolled', !entries[0].isIntersecting);
        }, { rootMargin: '-60px 0px 0px 0px' });
        navShadowObserver.observe(sentinel);
    }

    // 从子页面跳转回来时自动打开登录/注册弹窗
    const params = new URLSearchParams(window.location.search);
    const action = params.get('action');
    if (action === 'login' || action === 'register') {
        openModal(action, '请先注册/登录后再使用此功能');
        // 清除 URL 参数，避免刷新后重复弹窗
        const url = new URL(window.location);
        url.searchParams.delete('action');
        window.history.replaceState({}, '', url);
    }
});
