<?php include __DIR__ . '/../check_closed.php'; ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>管理后台 - 陆筒工作室</title>
    <meta name="description" content="陆筒工作室管理后台。">
    <meta name="robots" content="noindex, nofollow">

    <link rel="stylesheet" href="../css/admin.css?v=17">
    <style>
        /* === 反馈管理 === */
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
        .unread-count { font-size: 0.85rem; color: var(--accent); background: rgba(231,76,60,0.15); padding: 4px 12px; border-radius: 20px; }

        /* === 公告管理 === */
        .ann-status { display: inline-block; padding: 2px 10px; border-radius: 12px; font-size: 0.75rem; font-weight: 600; }
        .ann-active { background: rgba(39,174,96,0.2); color: var(--green); }
        .ann-inactive { background: rgba(255,255,255,0.06); color: var(--text-dim); }
        .ann-content-preview { max-width: 300px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

        /* === 公告 & 维护 共用 === */
        .page-title-row { display: flex; align-items: center; justify-content: space-between; margin-bottom: 24px; flex-wrap: wrap; gap: 12px; }
        .empty-state { text-align: center; padding: 4rem 2rem; color: var(--text-dim); }
        .empty-state .empty-icon { font-size: 3rem; margin-bottom: 1rem; }
        .modal-box textarea { width: 100%; padding: 10px 12px; background: var(--bg); border: 1px solid var(--border); border-radius: 8px; color: var(--text); font-family: inherit; font-size: 0.85rem; resize: vertical; min-height: 120px; outline: none; transition: border-color 0.2s; }
        .modal-box textarea:focus { border-color: var(--accent); box-shadow: 0 0 0 2px var(--accent-glow); }
        .modal-box input[type="text"] { width: 100%; padding: 8px 12px; background: var(--bg); border: 1px solid var(--border); border-radius: 8px; color: var(--text); font-size: 0.85rem; outline: none; transition: border-color 0.2s; }
        .modal-box input[type="text"]:focus { border-color: var(--accent); box-shadow: 0 0 0 2px var(--accent-glow); }

        /* === 维护管理 === */
        .section-box {
            background: var(--bg-card); border: 1px solid var(--border);
            border-radius: 10px; padding: 24px; margin-bottom: 20px;
        }
        .section-box h2 { font-size: 1.1rem; margin-bottom: 16px; color: var(--text); }
        .section-box h3 { font-size: 0.95rem; margin-bottom: 14px; color: var(--text-dim); font-weight: 400; }
        .toggle-row {
            display: flex; align-items: center; justify-content: space-between;
            padding: 12px 16px; border-bottom: 1px solid var(--border);
            transition: background 0.15s;
        }
        .toggle-row:last-child { border-bottom: none; }
        .toggle-row:hover { background: rgba(140,180,197,0.04); }
        .toggle-info { display: flex; flex-direction: column; gap: 2px; }
        .toggle-name { font-size: 0.92rem; font-weight: 600; }
        .toggle-path { font-size: 0.75rem; color: var(--text-dim); }
        .site-toggle {
            display: flex; align-items: center; gap: 10px; cursor: pointer; user-select: none;
        }
        .site-toggle .toggle-track {
            width: 36px; height: 20px; background: var(--border);
            border-radius: 10px; position: relative; transition: background .25s; flex-shrink: 0;
        }
        .site-toggle .toggle-thumb {
            width: 14px; height: 14px; background: #fff;
            border-radius: 50%; position: absolute; top: 3px; left: 3px; transition: left .25s;
        }
        .site-toggle.closed .toggle-track { background: var(--accent); box-shadow: 0 0 8px var(--accent-glow); }
        .site-toggle.closed .toggle-thumb { left: 19px; }
        .site-toggle .toggle-label {
            font-size: 0.85rem; color: var(--text-dim); white-space: nowrap; min-width: 90px;
        }
        .site-toggle.closed .toggle-label { color: var(--accent); }

        /* === 麻将管理 === */
        #page-mahjong table { width:100%; border-collapse:collapse; font-size:0.82rem; }
        #page-mahjong th, #page-mahjong td { padding:10px 12px; text-align:left; border-bottom:1px solid var(--border); }
        #page-mahjong th { background:var(--bg); color:var(--text-dim); font-weight:600; white-space:nowrap; }
        #page-mahjong tr:hover { background:rgba(140,180,197,0.04); }
        #page-mahjong .badge { display:inline-block; padding:2px 8px; border-radius:10px; font-size:0.72rem; font-weight:600; }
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
        #page-mahjong .pagination { display:flex; gap:6px; justify-content:center; margin-top:16px; }
        #page-mahjong .pagination button { padding:6px 12px; border:1px solid var(--border); border-radius:6px; background:var(--bg); color:var(--text); cursor:pointer; font-size:0.8rem; }
        #page-mahjong .pagination button.active { background:var(--accent); color:#111; border-color:var(--accent); }
        .msg-toast { display:none; }

        /* === MySQL 管理 === */
        .mysql-layout { display:flex; gap:0; height:calc(100vh - 180px); border:1px solid var(--border); border-radius:10px; overflow:hidden; background:var(--bg-card); }
        .mysql-sidebar { width:220px; flex-shrink:0; background:rgba(0,0,0,0.15); border-right:1px solid var(--border); display:flex; flex-direction:column; }
        .mysql-sidebar-title { padding:14px 16px; font-size:0.9rem; font-weight:600; border-bottom:1px solid var(--border); color:var(--text); display:flex; justify-content:space-between; align-items:center; }
        .mysql-sidebar-title span { font-size:0.72rem; color:var(--text-dim); font-weight:400; background:var(--bg); padding:2px 8px; border-radius:10px; }
        .mysql-table-list { flex:1; overflow-y:auto; padding:4px 0; }
        .mysql-table-list-loading { padding:20px 16px; font-size:0.78rem; color:var(--text-dim); text-align:center; }
        .mysql-table-item { display:flex; align-items:center; padding:9px 14px; cursor:pointer; font-size:0.84rem; color:var(--text-dim); border-left:3px solid transparent; transition:.15s; }
        .mysql-table-item:hover { background:rgba(140,180,197,0.06); color:var(--text); }
        .mysql-table-item.active { border-left-color:var(--accent); color:var(--accent); background:rgba(140,180,197,0.08); }
        .mysql-table-item-name { flex:1; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        .mysql-table-item-rows { font-size:0.72rem; color:var(--text-dim); margin-left:8px; flex-shrink:0; }
        .mysql-sidebar-tip { padding:10px 14px; font-size:0.72rem; color:var(--text-dim); opacity:0.6; border-top:1px solid var(--border); }
        .mysql-main { flex:1; display:flex; flex-direction:column; min-width:0; overflow:hidden; }
        .mysql-structure-panel { padding:20px 24px; border-bottom:1px solid var(--border); overflow-y:auto; max-height:42%; flex-shrink:0; }
        .mysql-struct-title { font-size:0.95rem; font-weight:600; color:var(--text); margin:0 0 14px 0; }
        .mysql-struct-title .tbl-name { color:var(--accent); }
        .mysql-editor-section { flex:1; display:flex; flex-direction:column; overflow:hidden; min-height:0; padding:16px 24px 0 24px; }
        .mysql-editor-row { display:flex; gap:12px; align-items:flex-start; margin-bottom:12px; }
        .mysql-editor-row textarea { flex:1; background:var(--bg); border:1px solid var(--border); border-radius:8px; color:var(--accent); padding:12px; font-family:'SF Mono','Fira Code','Consolas',monospace; font-size:0.85rem; resize:vertical; outline:none; line-height:1.6; transition:border-color .2s; }
        .mysql-editor-row textarea:focus { border-color:var(--accent); box-shadow:0 0 0 2px var(--accent-glow); }
        .mysql-actions { display:flex; flex-direction:column; gap:8px; align-items:center; }
        .mysql-actions .btn { white-space:nowrap; }
        .mysql-shortcut { font-size:0.7rem; color:var(--text-dim); }
        .mysql-result-header { display:flex; justify-content:space-between; align-items:center; margin-bottom:10px; font-size:0.82rem; color:var(--text-dim); padding:0 4px; }
        .mysql-result-scroll { flex:1; overflow:auto; background:rgba(0,0,0,0.1); border:1px solid var(--border); border-radius:10px; padding:4px; margin-bottom:16px; }
        .mysql-result-scroll .data-table { font-size:0.8rem; margin:0; }
        .mysql-result-scroll .data-table th { position:sticky; top:0; z-index:1; background:var(--bg); }
        .mysql-struct-table { width:100%; border-collapse:collapse; font-size:0.84rem; }
        .mysql-struct-table th { background:var(--bg); color:var(--text-dim); font-weight:600; padding:10px 12px; text-align:left; border-bottom:2px solid var(--border); white-space:nowrap; }
        .mysql-struct-table td { padding:9px 12px; border-bottom:1px solid var(--border); color:var(--text); }
        .mysql-struct-table code { background:rgba(140,180,197,0.1); padding:2px 6px; border-radius:4px; font-size:0.82rem; color:#8CB4C5; }
        .mysql-struct-table .col-key { color:#f1c40f; font-weight:600; }
        .mysql-struct-table .col-extra { color:var(--text-dim); font-size:0.78rem; }
    </style>
    <script>window.CSRF_TOKEN = '<?php if(empty($_SESSION["csrf_token"])) $_SESSION["csrf_token"]=bin2hex(random_bytes(32)); echo $_SESSION["csrf_token"]; ?>';</script>
    <script src="../js/echarts.min.js" defer></script>
    <script src="../js/api-utils.js?v=3"></script>
    <script src="../js/admin-core.js?v=2" defer></script>
    <script src="../js/admin-dashboard.js?v=1" defer></script>
    <script src="../js/admin-users.js?v=1" defer></script>
    <script src="../js/admin-artworks.js?v=1" defer></script>
    <script src="../js/admin-comments.js?v=1" defer></script>
    <script src="../js/admin-logs.js?v=1" defer></script>
    <script src="../js/admin-content.js?v=1" defer></script>
    <script src="../js/admin-game.js?v=1" defer></script>
    <script src="../js/admin-changelog.js?v=1" defer></script>
    <script src="../js/check_closed.js?v=4"></script>
</head>
<body>

<div class="admin-layout">
    <?php $active_page='dashboard'; include __DIR__ . '/sidebar.php'; ?>

    <main class="admin-main">
        <!-- 数据概览 -->
        <div id="page-dashboard" class="page active">
            <h1 class="page-title">数据概览</h1>
            <div class="stat-cards">
                <div class="stat-card card-users"><div class="stat-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg></div><div class="stat-num" id="statUsers">0</div><div class="stat-label">用户总数</div><div class="stat-glow"></div></div>
                <div class="stat-card card-admins"><div class="stat-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4z"/></svg></div><div class="stat-num" id="statAdmins">0</div><div class="stat-label">管理员</div><div class="stat-glow"></div></div>
                <div class="stat-card card-visits"><div class="stat-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg></div><div class="stat-num" id="statVisits">0</div><div class="stat-label">总访问量</div><div class="stat-glow"></div></div>
                <div class="stat-card card-today"><div class="stat-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg></div><div class="stat-num" id="statToday">0</div><div class="stat-label">今日访问</div><div class="stat-glow"></div></div>
                <div class="stat-card card-artworks"><div class="stat-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg></div><div class="stat-num" id="statArtworks">0</div><div class="stat-label">作品总数</div><div class="stat-glow"></div></div>
                <div class="stat-card card-comments"><div class="stat-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg></div><div class="stat-num" id="statComments">0</div><div class="stat-label">评论总数</div><div class="stat-glow"></div></div>
            </div>

            <div class="charts-row">
                <div class="panel"><h3>角色分布</h3><div id="chartRole" class="chart-box"></div></div>
                <div class="panel"><h3>近7日访问趋势</h3><div id="chartDaily" class="chart-box"></div></div>
            </div>

            <div class="panel-row">
                <div class="panel">
                    <h3>最近注册</h3>
                    <table class="data-table">
                        <thead><tr><th>昵称</th><th>用户名</th><th>角色</th><th>注册时间</th></tr></thead>
                        <tbody id="recentUsers"></tbody>
                    </table>
                </div>
                <div class="panel">
                    <h3>最近访问</h3>
                    <table class="data-table">
                        <thead><tr><th>用户</th><th>页面</th><th>时间</th></tr></thead>
                        <tbody id="recentVisits"></tbody>
                    </table>
                </div>
            </div>

            <div class="panel" style="margin-top:20px;">
                <h3>最近操作</h3>
                <table class="data-table">
                    <thead><tr><th>操作人</th><th>动作</th><th>时间</th></tr></thead>
                    <tbody id="recentLogs"></tbody>
                </table>
            </div>
        </div>

        <!-- 用户管理 -->
        <div id="page-users" class="page">
            <h1 class="page-title">用户管理</h1>
            <div class="toolbar">
                <input type="text" id="userSearch" placeholder="搜索用户名/昵称/手机/邮箱...">
                <select id="roleFilter">
                    <option value="">全部角色</option>
                    <option value="super_admin">超级管理员</option>
                    <option value="admin">管理员</option>
                    <option value="user">普通用户</option>
                </select>
                <button class="btn" onclick="loadUsers()">搜索</button>
            </div>
            <table class="data-table">
                <thead><tr><th>ID</th><th>用户名</th><th>昵称</th><th>手机</th><th>邮箱</th><th>角色</th><th>注册时间</th><th>操作</th></tr></thead>
                <tbody id="userTable"></tbody>
            </table>
            <div class="pagination" id="userPagination"></div>
        </div>

        <!-- 作品管理 -->
        <div id="page-artworks" class="page">
            <h1 class="page-title">作品管理</h1>
            <div class="toolbar">
                <input type="text" id="artworkSearch" placeholder="搜索作品标题或描述...">
                <select id="artworkStatusFilter">
                    <option value="">全部状态</option>
                    <option value="published">已发布</option>
                    <option value="draft">草稿</option>
                    <option value="hidden">隐藏</option>
                </select>
                <button class="btn" onclick="loadArtworks()">搜索</button>
                <button class="btn btn-primary" id="btnAddArtwork" onclick="showArtworkForm()">新增作品</button>
            </div>
            <table class="data-table">
                <thead><tr><th>ID</th><th>标题</th><th>分类</th><th>状态</th><th>排序</th><th>创建时间</th><th>操作</th></tr></thead>
                <tbody id="artworkTable"></tbody>
            </table>
            <div class="pagination" id="artworkPagination"></div>
        </div>

        <!-- 评论管理 -->
        <div id="page-comments" class="page">
            <h1 class="page-title">评论管理</h1>
            <div class="toolbar">
                <input type="text" id="commentSearch" placeholder="搜索评论内容或用户昵称...">
                <select id="commentStatusFilter">
                    <option value="">全部状态</option>
                    <option value="approved">已通过</option>
                    <option value="pending">待审核</option>
                    <option value="deleted">已删除</option>
                </select>
                <button class="btn" onclick="loadComments()">搜索</button>
            </div>
            <div class="batch-bar" id="commentBatchBar">
                <label class="batch-info"><span id="batchCount">0</span> 条已选</label>
                <button class="btn btn-sm" onclick="batchUpdateComments('approved')">批量通过</button>
                <button class="btn btn-sm btn-danger" onclick="batchUpdateComments('deleted')">批量删除</button>
                <button class="btn btn-sm btn-ghost" onclick="clearBatchSelection()">取消选择</button>
            </div>
            <table class="data-table">
                <thead><tr><th style="width:36px;"><input type="checkbox" id="selectAll" onchange="toggleSelectAll(this)" title="全选"></th><th>头像</th><th>用户</th><th>评论内容</th><th>所属作品</th><th>状态</th><th>时间</th><th>操作</th></tr></thead>
                <tbody id="commentTable"></tbody>
            </table>
            <div class="pagination" id="commentPagination"></div>
        </div>

        <!-- 操作日志 -->
        <div id="page-logs" class="page">
            <h1 class="page-title">操作日志</h1>
            <div class="toolbar">
                <input type="text" id="logActionSearch" placeholder="搜索操作类型（如 delete_artwork、update_role）...">
                <button class="btn" onclick="loadLogs()">搜索</button>
            </div>
            <table class="data-table">
                <thead><tr><th>ID</th><th>管理员</th><th>动作</th><th>详情</th><th>IP</th><th>时间</th></tr></thead>
                <tbody id="logTable"></tbody>
            </table>
            <div class="pagination" id="logPagination"></div>
        </div>

        <!-- 反馈管理 -->
        <div id="page-feedback" class="page">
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
            <div id="feedbackEmpty" class="empty-state" style="display:none;">
                <div class="empty-icon">&#128236;</div>
                <p>暂无用户反馈</p>
            </div>
        </div>

        <!-- 公告管理 -->
        <div id="page-announce" class="page">
            <div class="page-title-row">
                <h1 class="page-title" style="margin-bottom:0;">公告管理</h1>
                <button class="btn btn-primary" onclick="annShowCreateModal()">新建公告</button>
            </div>
            <table class="data-table" id="annTable" style="display:none;">
                <thead>
                    <tr>
                        <th style="width:50px;">ID</th>
                        <th>标题</th>
                        <th style="width:300px;">内容摘要</th>
                        <th style="width:80px;">状态</th>
                        <th style="width:140px;">创建时间</th>
                        <th style="width:180px;">操作</th>
                    </tr>
                </thead>
                <tbody id="annBody"></tbody>
            </table>
            <div id="annEmpty" class="empty-state" style="display:none;">
                <p>暂无公告，点击"新建公告"发布第一条</p>
            </div>
        </div>

        <!-- 日志管理 -->
        <div id="page-changelog" class="page">
            <div class="page-title-row">
                <h1 class="page-title" style="margin-bottom:0;">日志管理</h1>
                <button class="btn btn-primary" id="clAddBtn" onclick="clShowCreate()">新增日志</button>
            </div>
            <div class="toolbar" style="margin-bottom:14px;">
                <input type="text" id="clSearch" placeholder="搜索版本号/标题/内容...">
                <select id="clStatusFilter">
                    <option value="">全部状态</option>
                    <option value="active">激活</option>
                    <option value="inactive">关闭</option>
                </select>
                <button class="btn" onclick="loadChangelog(1)">搜索</button>
            </div>
            <table class="data-table" id="clTable" style="display:none;">
                <thead>
                    <tr>
                        <th style="width:50px;">ID</th>
                        <th style="width:90px;">版本号</th>
                        <th>标题</th>
                        <th style="width:280px;">内容摘要</th>
                        <th style="width:70px;">状态</th>
                        <th style="width:140px;">时间</th>
                        <th style="width:190px;">操作</th>
                    </tr>
                </thead>
                <tbody id="clBody"></tbody>
            </table>
            <div id="clEmpty" class="empty-state" style="display:block;">
                <div class="empty-icon">&#128203;</div>
                <p>暂无日志，点击"新增日志"发布第一条</p>
            </div>
            <div class="pagination" id="clPagination"></div>
        </div>

        <!-- 维护管理 -->
        <div id="page-maintenance" class="page">
            <h1 class="page-title">维护管理</h1>
            <!-- 全站闭站开关 -->
            <div class="section-box">
                <h2>全站控制</h2>
                <div class="toggle-row">
                    <div class="toggle-info">
                        <span class="toggle-name">全站闭站</span>
                    </div>
                    <div class="site-toggle" id="toggle-site" onclick="maintToggleSwitch('site')">
                        <div class="toggle-track"><div class="toggle-thumb"></div></div>
                        <span class="toggle-label">站点运行中</span>
                    </div>
                </div>
            </div>
            <!-- 作品集开关 -->
            <div class="section-box">
                <h2>作品集</h2>
                <div class="toggle-row">
                    <div class="toggle-info">
                        <span class="toggle-name">作品集</span>
                        <span class="toggle-path">首页 gallery 区域</span>
                    </div>
                    <div class="site-toggle" id="toggle-gallery" onclick="maintToggleSwitch('gallery')">
                        <div class="toggle-track"><div class="toggle-thumb"></div></div>
                        <span class="toggle-label">运行中</span>
                    </div>
                </div>
            </div>
            <!-- 小小众小页面 -->
            <div class="section-box">
                <h2>小小众小页面</h2>
                <div id="pageToggles"></div>
            </div>
        </div>

        <!-- MySQL管理 -->
        <div id="page-mysql" class="page">
            <h1 class="page-title">MySQL 管理</h1>
            <div class="mysql-layout">
                <div class="mysql-sidebar">
                    <div class="mysql-sidebar-title">数据表 <span id="mysqlTableCount"></span></div>
                    <div class="mysql-table-list" id="mysqlTableList"></div>
                    <div class="mysql-sidebar-tip" id="mysqlSidebarTip">点击表名查看结构</div>
                </div>
                <div class="mysql-main">
                    <div class="mysql-structure-panel" id="mysqlStructurePanel">
                        <h3 class="mysql-struct-title" id="mysqlStructTitle">选择一张表查看结构</h3>
                        <table class="mysql-struct-table" id="mysqlStructTable" style="display:none;">
                            <thead><tr><th>字段</th><th>类型</th><th>允许 NULL</th><th>键</th><th>默认值</th><th>额外</th></tr></thead>
                            <tbody id="mysqlStructBody"></tbody>
                        </table>
                    </div>
                    <div class="mysql-editor-section" id="mysqlEditorSection" style="display:none;">
                        <div class="mysql-editor-row">
                            <textarea id="mysqlSql" placeholder="输入 SQL 查询语句（仅支持 SELECT / SHOW / DESCRIBE / EXPLAIN）..." rows="3"></textarea>
                            <div class="mysql-actions">
                                <button class="btn btn-primary" id="mysqlExecuteBtn" onclick="mysqlExecute()">执行</button>
                                <span class="mysql-shortcut">Ctrl+Enter</span>
                            </div>
                        </div>
                        <div class="mysql-result-header">
                            <span id="mysqlResultInfo"></span>
                            <span id="mysqlResultTime"></span>
                        </div>
                        <div class="mysql-result-scroll">
                            <table class="data-table" id="mysqlResultTable" style="display:none;">
                                <thead id="mysqlResultHead"></thead>
                                <tbody id="mysqlResultBody"></tbody>
                            </table>
                            <div class="empty-state" id="mysqlResultEmpty" style="display:block;">
                                <p>点击左侧表名查看结构，超级管理员可在此执行 SQL 查询</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 麻将管理 -->
        <div id="page-mahjong" class="page">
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
                    <button onclick="mjLoadRooms(1)">查询</button>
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
        </div>
    </main>
</div>

<!-- 公告编辑模态框 -->
<div class="modal-overlay" id="annModal">
    <div class="modal-box" style="width:500px;max-width:90%;">
        <h3 id="annModalTitle">新建公告</h3>
        <form id="annForm" onsubmit="annSubmit(event)">
            <input type="hidden" id="annId">
            <div class="form-group">
                <label>标题</label>
                <input type="text" id="annTitle" required placeholder="请输入公告标题">
            </div>
            <div class="form-group">
                <label>内容</label>
                <textarea id="annContent" required placeholder="请输入公告内容（支持换行）"></textarea>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn" onclick="annCloseModal()" style="background:#333;">取消</button>
                <button type="submit" class="btn btn-primary">保存</button>
            </div>
        </form>
        <div id="annMsg" style="margin-top:8px;font-size:0.82rem;"></div>
    </div>
</div>

<!-- 日志编辑模态框 -->
<div class="modal-overlay" id="clModal">
    <div class="modal-box" style="width:560px;max-width:92%;">
        <h3 id="clModalTitle">新增日志</h3>
        <form id="clForm" onsubmit="clSubmit(event)">
            <input type="hidden" id="clId">
            <div class="form-group">
                <label>版本号 *</label>
                <input type="text" id="clVersion" required maxlength="20" placeholder="如 v2.10">
            </div>
            <div class="form-group">
                <label>标题 *</label>
                <input type="text" id="clTitle" required maxlength="100" placeholder="如 新增日志管理功能">
            </div>
            <div class="form-group">
                <label>内容 *（支持多行）</label>
                <textarea id="clContent" required maxlength="5000" placeholder="请输入更新明细，每行一条"></textarea>
            </div>
            <div class="form-group">
                <label>状态</label>
                <select id="clActive">
                    <option value="1">激活（前台可见）</option>
                    <option value="0">关闭（前台隐藏）</option>
                </select>
            </div>
            <div class="form-group">
                <label>时间（留空使用当前时间）</label>
                <input type="datetime-local" id="clCreatedAt">
            </div>
            <div class="modal-actions">
                <button type="button" class="btn" onclick="clCloseModal()" style="background:#333;">取消</button>
                <button type="submit" class="btn btn-primary">保存</button>
            </div>
        </form>
        <div id="clMsg" style="margin-top:8px;font-size:0.82rem;"></div>
    </div>
</div>

<!-- 麻将豆子模态框 -->
<div class="modal-overlay" id="beansModal">
    <div class="modal-box">
        <h3>重置豆子</h3>
        <div class="form-group">
            <label>用户ID: <span id="beansUid"></span></label>
            <input type="number" id="beansAmount" value="500" min="0" max="99999">
        </div>
        <div class="modal-actions">
            <button class="btn-cancel" onclick="mjCloseBeansModal()">取消</button>
            <button class="btn-primary" onclick="mjDoResetBeans()">重置</button>
        </div>
    </div>
</div>

<div class="modal-overlay" id="userEditModal">
    <div class="modal-box" style="max-width:420px;">
        <h3>编辑用户</h3>
        <form id="userEditForm" onsubmit="saveUserEdit(event)">
            <input type="hidden" id="editUserId">
            <div class="form-group">
                <label>用户名</label>
                <input type="text" id="editUsername" required maxlength="30">
            </div>
            <div class="form-group">
                <label>昵称</label>
                <input type="text" id="editNickname" required maxlength="30">
            </div>
            <div class="form-group">
                <label>手机号</label>
                <input type="tel" id="editPhone" maxlength="11" placeholder="选填">
            </div>
            <div class="form-group">
                <label>邮箱</label>
                <input type="email" id="editEmail" placeholder="选填">
            </div>
            <div class="form-group">
                <label>角色</label>
                <select id="editRole">
                    <option value="user">普通用户</option>
                    <option value="observer">观察者</option>
                    <option value="admin">管理员</option>
                    <option value="super_admin">超级管理员</option>
                </select>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn" onclick="closeUserEdit()">取消</button>
                <button type="submit" class="btn btn-primary">保存</button>
            </div>
        </form>
        <div id="userEditMsg" style="margin-top:8px;font-size:0.82rem;"></div>
    </div>
</div>

<div class="modal-overlay" id="artworkModal">
    <div class="modal-box" style="max-width:700px;">
        <h3 id="artworkModalTitle">新增作品</h3>
        <form id="artworkForm" onsubmit="submitArtwork(event)">
            <input type="hidden" id="artworkId">
            <div class="form-group">
                <label>标题</label>
                <input type="text" id="artworkTitle" required>
            </div>
            <div class="form-group">
                <label>分类</label>
                <select id="artworkCategory">
                    <option value="插画">插画</option>
                    <option value="摄影">摄影</option>
                    <option value="设计">设计</option>
                    <option value="绘画">绘画</option>
                    <option value="装置">装置</option>
                    <option value="随笔">随笔</option>
                    <option value="其他">其他</option>
                </select>
            </div>
            <div class="form-group">
                <label>描述</label>
                <input type="text" id="artworkDesc">
            </div>
            <div class="form-group">
                <label>内容</label>
                <textarea id="artworkContent" rows="5"></textarea>
            </div>
            <div class="form-group">
                <label>状态</label>
                <select id="artworkStatus">
                    <option value="published">已发布</option>
                    <option value="draft">草稿</option>
                    <option value="hidden">隐藏</option>
                </select>
            </div>
            <div class="form-group">
                <label>排序序号</label>
                <input type="number" id="artworkSortOrder" min="0" value="0">
            </div>
            <div class="form-group">
                <label>
                    <input type="checkbox" id="artworkPinned" onchange="var so=document.getElementById('artworkSortOrder');if(this.checked){so.value='0';so.disabled=true;}else{so.disabled=false;}">
                    置顶（勾选后自动设为 0）
                </label>
            </div>
            <div class="form-group">
                <label>多图上传</label>
                <input type="file" id="artworkImagesInput" accept="image/*" multiple>
                <div class="image-file-list" id="multiImageGrid"></div>
            </div>
            <div class="form-group">
                <label>ZIP文件（可下载）</label>
                <input type="file" id="artworkFile" accept=".zip">
                <input type="hidden" id="artworkFileUrl">
                <span id="artworkFileLabel" style="font-size:12px;color:var(--text-muted);"></span>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn" onclick="closeArtworkForm()">取消</button>
                <button type="submit" class="btn btn-primary">保存</button>
            </div>
        </form>
        <div id="artworkFormMsg" style="margin-top:8px;"></div>
    </div>
</div>

</body>
</html>
