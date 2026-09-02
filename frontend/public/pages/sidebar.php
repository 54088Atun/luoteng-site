<?php if (!isset($active_page)) $active_page = ''; ?>
<aside class="sidebar">
        <div class="sidebar-brand">管理<span>后台</span></div>
        <nav class="sidebar-nav">
            <a class="nav-item<?php echo $active_page==='dashboard'?' active':''; ?>" data-page="dashboard">数据概览</a>
            <a class="nav-item<?php echo $active_page==='users'?' active':''; ?>" data-page="users" style="display:none;">用户管理</a>
            <a class="nav-item<?php echo $active_page==='artworks'?' active':''; ?>" data-page="artworks">作品管理</a>
            <a class="nav-item<?php echo $active_page==='comments'?' active':''; ?>" data-page="comments">评论管理</a>
            <a class="nav-item<?php echo $active_page==='logs'?' active':''; ?>" data-page="logs">操作日志</a>
            <a class="nav-item<?php echo $active_page==='feedback'?' active':''; ?>" data-page="feedback">反馈管理<span class="unread-badge" id="unreadBadge" style="display:none;"></span></a>
            <a class="nav-item<?php echo $active_page==='announce'?' active':''; ?>" data-page="announce">公告管理</a>
            <a class="nav-item<?php echo $active_page==='changelog'?' active':''; ?>" data-page="changelog">日志管理</a>
            <a class="nav-item<?php echo $active_page==='maintenance'?' active':''; ?>" data-page="maintenance">维护管理</a>
            <a class="nav-item<?php echo $active_page==='mahjong'?' active':''; ?>" data-page="mahjong">麻将管理</a>
            <a class="nav-item<?php echo $active_page==='mysql'?' active':''; ?>" data-page="mysql" style="display:none;">MySQL管理</a>
        </nav>
        <div class="sidebar-footer">
            <span id="adminInfo"></span>
            <a href="../index.html" class="back-link">返回前台</a>
        </div>
    </aside>
