// 作品详情页
const id = new URLSearchParams(location.search).get('id');
const API = '../api';

async function loadArtwork() {
    const container = document.getElementById('artworkDetail');
    if (!id) { container.innerHTML = '<div class="login-gate"><p>作品不存在</p></div>'; return; }

    const r = await fetch(API + '/get_artwork.php?id=' + id).then(res => res.json());
    if (!r.ok || !r.artwork) {
        container.innerHTML = '<div class="login-gate"><p>作品不存在或已下架</p></div>';
        return;
    }

    const a = r.artwork;
    const images = a.images || [];
    const hasImages = images.length > 0;

    // 登录检查：通过 main.js 暴露的 setCurrentUser 同步登录态，保证与模块级 currentUser 一致
    const sess = await fetch(API + '/check_session.php').then(res => res.json());
    const isLoggedIn = sess.ok && sess.logged_in;
    if (isLoggedIn && typeof setCurrentUser === 'function') setCurrentUser(sess.user);

    let carouselHTML = '';
    if (hasImages) {
        const dots = images.map((_, i) => `<button class="carousel-dot${i===0?' active':''}" onclick="goTo(${i})"></button>`).join('');
        const imgs = images.map((img, i) => `<img src="${esc(img.image_url)}" class="${i===0?'active':''}" alt="${esc(a.title)}">`).join('');
        carouselHTML = `
            <div class="carousel" id="carousel">
                ${imgs}
                ${images.length > 1 ? '<button class="carousel-btn prev" onclick="prevSlide()">&#10094;</button><button class="carousel-btn next" onclick="nextSlide()">&#10095;</button>' : ''}
                <div class="carousel-dots">${dots}</div>
            </div>`;
    }

    let contentBlock = '';
    if (isLoggedIn) {
        contentBlock = a.content ? `<div class="content">${esc(a.content)}</div>` : '';
    }

    let downloadBtn = '';
    if (isLoggedIn && a.file_url) {
        downloadBtn = `<a href="${esc(a.file_url)}" class="btn-download" download>下载文件</a>`;
    }

    let loginGate = '';
    if (!isLoggedIn) {
        loginGate = `
            <div class="login-gate">
                <p>登录后查看详情与下载文件</p>
                <button class="btn-login-gate" onclick="goLogin()">登录</button>
            </div>`;
    }

    let aiTagsHTML = '';
    if (a.ai_style || a.ai_tags || a.is_ai) {
        let tags = [];
        if (a.is_ai == 1) tags.push('AI 辅助/生成');
        if (a.ai_style) tags.push(a.ai_style);
        if (a.ai_tags) tags = tags.concat(String(a.ai_tags).split(',').map(function (t) { return t.trim(); }).filter(Boolean));
        if (tags.length) {
            aiTagsHTML = '<div class="artwork-ai-tags">' + tags.map(function (t) {
                return '<span class="artwork-ai-tag">' + esc(t) + '</span>';
            }).join('') + '</div>';
        }
    }

    container.innerHTML = `
        <div class="artwork-nav"><a href="../index.html">首页</a> / <a href="gallery.html">作品集</a> / ${esc(a.title)}</div>
        ${carouselHTML}
        <div class="artwork-info">
            <span class="tag">${esc(a.category)}</span>
            <h1>${esc(a.title)}</h1>
            ${aiTagsHTML}
            ${a.description ? '<p class="desc">' + esc(a.description) + '</p>' : ''}
            ${contentBlock}
            <div class="artwork-actions">
                ${downloadBtn}
            </div>
        </div>
        ${loginGate}
        <div class="comments-section" id="commentsSection"></div>
    `;

    // 加载评论区
    if (isLoggedIn) {
        // 评论表单
        var cs = document.getElementById('commentsSection');
        cs.innerHTML += `
            <h2>评论</h2>
            <div class="comment-form" id="commentForm">
                <textarea id="commentInput" placeholder="写下你的评论..."></textarea>
                <div class="comment-actions">
                    <button class="btn-submit" onclick="submitComment()">发表评论</button>
                </div>
            </div>
            <div id="commentsList"></div>
        `;
        loadComments();
    } else {
        var cs2 = document.getElementById('commentsSection');
        cs2.innerHTML = '<div class="login-gate" style="margin-top:2rem;"><p>登录后查看评论</p><button class="btn-login-gate" onclick="goLogin()">登录</button></div>';
    }

    // 轮播自动播放
    if (hasImages && images.length > 1) {
        window._carouselTotal = images.length;
        window._carouselIdx = 0;
        window._carouselTimer = setInterval(nextSlide, 5000);
        document.getElementById('carousel').addEventListener('mouseenter', () => clearInterval(window._carouselTimer));
        document.getElementById('carousel').addEventListener('mouseleave', () => { window._carouselTimer = setInterval(nextSlide, 5000); });
    }
}

function goTo(i) {
    window._carouselIdx = i;
    updateCarousel();
}
function prevSlide() {
    window._carouselIdx = (window._carouselIdx - 1 + window._carouselTotal) % window._carouselTotal;
    updateCarousel();
}
function nextSlide() {
    window._carouselIdx = (window._carouselIdx + 1) % window._carouselTotal;
    updateCarousel();
}
function updateCarousel() {
    document.querySelectorAll('#carousel img').forEach((el, j) => el.classList.toggle('active', j === window._carouselIdx));
    document.querySelectorAll('.carousel-dot').forEach((el, j) => el.classList.toggle('active', j === window._carouselIdx));
}

function goLogin() {
    window.location.href = '../index.html?action=login';
}

function esc(s) { return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

// === 评论区 ===
async function loadComments() {
    console.log('[loadComments] called');
    var list = document.getElementById('commentsList');
    if (!list) { console.warn('[loadComments] commentsList not found'); return; }
    var r = await fetch(API + '/comments.php?artwork_id=' + id + '&_=' + Date.now()).then(function(res) { return res.json(); });
    console.log('[loadComments] fetch ok=' + r.ok + ' comments count=' + ((r.comments && r.comments.length) || 0));
    if (!r.ok) { list.innerHTML = ''; return; }

    var comments = r.comments || [];
    if (!comments.length) {
        list.innerHTML = '<div class="no-comments">暂无评论，来说两句吧</div>';
        return;
    }

    // 构建树形结构：顶层评论 + 回复
    var topLevel = comments.filter(function(c) { return !c.parent_id; });
    var replies = {};
    comments.forEach(function(c) {
        if (c.parent_id) {
            if (!replies[c.parent_id]) replies[c.parent_id] = [];
            replies[c.parent_id].push(c);
        }
    });

    list.innerHTML = topLevel.map(function(c) {
        return renderComment(c, replies[c.id] || [], replies);
    }).join('');
}

function renderComment(c, childReplies, replies) {
    var time = c.created_at ? c.created_at.replace(' ', ' ').substr(0, 16) : '';
    var isOwn = currentUser && currentUser.id == c.user_id;
    var isAdmin = currentUser && (currentUser.role === 'admin' || currentUser.role === 'super_admin');
    var canDelete = isOwn || isAdmin;

    var initial = (c.nickname || '匿').charAt(0);
    var avatarHTML = (c.avatar && (c.avatar.startsWith('/') || c.avatar.startsWith('http')))
        ? '<div class="comment-avatar"><img src="' + esc(c.avatar) + '" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:50%;display:block" onerror="this.style.display=\'none\';this.nextElementSibling.style.display=\'inline-flex\'"><span style="display:none;align-items:center;justify-content:center;width:100%;height:100%;border-radius:50%;background:linear-gradient(135deg,var(--accent),#7BA3B4);color:#fff;font-size:12px;font-weight:700">' + initial.toUpperCase() + '</span></div>'
        : '<div class="comment-avatar">' + esc(initial) + '</div>';
    var html = '<div class="comment-item' + (c.parent_id ? ' reply' : '') + '" id="comment-' + c.id + '">' +
        '<div class="comment-header">' +
        avatarHTML +
        '<span class="comment-nickname">' + esc(c.nickname || '匿名') + '</span>' +
        '<span class="comment-time">' + time + '</span>' +
        '<div class="comment-actions">' +
        '<button class="btn-reply" onclick="showReplyForm(' + c.id + ')">回复</button>' +
        (canDelete ? '<button class="btn-delete" onclick="deleteComment(' + c.id + ')">删除</button>' : '') +
        '</div></div>' +
        '<div class="comment-body"><p>' + esc(c.content) + '</p></div>' +
        '<div class="comment-reply-form" id="replyForm-' + c.id + '" style="display:none;">' +
        '<textarea id="replyInput-' + c.id + '" placeholder="回复 ' + esc(c.nickname) + '..."></textarea>' +
        '<div class="comment-actions">' +
        '<button class="btn-cancel" onclick="cancelReply(' + c.id + ')">取消</button>' +
        '<button class="btn-submit" onclick="submitComment(' + c.id + ')">回复</button>' +
        '</div></div>' +
        '</div>';

    if (childReplies.length) {
        var nested = childReplies.map(function(r) { return renderComment(r, replies[r.id] || [], replies); }).join('');
        if (c.parent_id) {
            // 嵌套回复保持原有结构直接渲染
            html += nested;
        } else {
            // #14 评论渐进展开：顶层评论的回复默认折叠，点击展开（grid-template-rows 高度过渡，动画仅交互必要）
            html += '<div class="comment-replies">' +
                '<button type="button" class="replies-toggle" id="replies-toggle-' + c.id + '" data-count="' + childReplies.length + '" onclick="toggleReplies(' + c.id + ')">展开 ' + childReplies.length + ' 条回复</button>' +
                '<div class="comment-replies-wrap" id="replies-wrap-' + c.id + '"><div class="comment-replies-inner">' + nested + '</div></div>' +
                '</div>';
        }
    }
    return html;
}

// #14 评论渐进展开：切换回复列表展开/收起
function toggleReplies(commentId) {
    var wrap = document.getElementById('replies-wrap-' + commentId);
    var btn = document.getElementById('replies-toggle-' + commentId);
    if (!wrap) return;
    if (wrap.classList.contains('open')) {
        wrap.classList.remove('open');
        var n = (btn && btn.dataset.count) ? parseInt(btn.dataset.count, 10) : 0;
        btn.textContent = '展开 ' + n + ' 条回复';
    } else {
        wrap.classList.add('open');
        if (btn) btn.textContent = '收起回复';
    }
}

function showReplyForm(commentId) {
    var form = document.getElementById('replyForm-' + commentId);
    if (form) { form.style.display = ''; form.querySelector('textarea').focus(); }
}

function cancelReply(commentId) {
    var form = document.getElementById('replyForm-' + commentId);
    if (form) form.style.display = 'none';
}

async function submitComment(parentId) {
    var btn = null; // #19 提交按钮（统一加载态）
    try {
        console.log('[submitComment] called, parentId=' + parentId);
        var input;
        if (parentId) {
            input = document.getElementById('replyInput-' + parentId);
            console.log('[submitComment] replyInput-' + parentId + ' found=' + !!input);
        } else {
            input = document.getElementById('commentInput');
        }
        if (!input) { console.warn('[submitComment] input not found, aborting'); return; }
        var content = input.value.trim();
        if (!content) { console.log('[submitComment] empty content, aborting'); return; }

        var body = { artwork_id: parseInt(id), content: content };
        if (parentId) body.parent_id = parentId;

        // #19 统一按钮加载态：定位评论/回复按钮
        btn = parentId
            ? document.querySelector('#replyForm-' + parentId + ' button')
            : document.querySelector('#commentForm button');
        if (btn) setBtnLoading(btn, '提交中...');

        var r = await fetch(API + '/comments.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(body)
        }).then(function(res) { return res.json(); });
        if (btn) resetBtnLoading(btn);
        console.log('[submitComment] API response ok=' + r.ok + ' msg=' + (r.msg || ''));

        if (r.ok) {
            input.value = '';
            if (parentId) cancelReply(parentId);
            console.log('[submitComment] calling loadComments');
            await loadComments();
            console.log('[submitComment] loadComments done');
        } else {
            alert(r.msg || '评论失败');
        }
    } catch(e) {
        console.error('[submitComment] error:', e);
        if (btn) resetBtnLoading(btn);
        alert('提交失败：' + e.message);
    }
}

async function deleteComment(commentId) {
    if (!confirm('确定要删除这条评论吗？')) return;
    var r = await fetch(API + '/comments.php?id=' + commentId, { method: 'DELETE' }).then(function(res) { return res.json(); });
    if (r.ok) {
        loadComments();
    } else {
        alert(r.msg || '删除失败');
    }
}

function formatTime(t) {
    if (!t) return '';
    return t.replace('T', ' ').substr(0, 16);
}

loadArtwork();
