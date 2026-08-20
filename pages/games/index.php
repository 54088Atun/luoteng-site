<?php
session_start();
require_once __DIR__ . '/../../api/config.php';
header('Content-Type: text/html; charset=utf-8');

$isLoggedIn = isset($_SESSION['user_id']);
$userInfo = null;

if ($isLoggedIn) {
    try {
        $pdo = db();
        $stmt = $pdo->prepare('SELECT id, username, nickname, role, avatar FROM users WHERE id = ?');
        $stmt->execute([$_SESSION['user_id']]);
        $userInfo = $stmt->fetch();
        if (!$userInfo) {
            session_destroy();
            $isLoggedIn = false;
        }
    } catch (Exception $e) {
        $isLoggedIn = false;
    }
}
?><!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>陆筒工作室 | 小游戏合集</title>
    <meta name="description" content="陆筒工作室经典小游戏合集：20 款 H5 小游戏在线畅玩，无需下载，打开即玩。">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="陆筒工作室">
    <meta property="og:title" content="陆筒工作室 | 小游戏合集">
    <meta property="og:description" content="陆筒工作室经典小游戏合集：20 款 H5 小游戏在线畅玩，无需下载，打开即玩。">
    <meta property="og:image" content="https://luoteng.top/css/images/logo/logo2D.png">
    <meta property="og:url" content="https://luoteng.top/pages/games/index.php">
    <meta name="twitter:card" content="summary">
    <meta name="twitter:title" content="陆筒工作室 | 小游戏合集">
    <meta name="twitter:description" content="陆筒工作室经典小游戏合集：20 款 H5 小游戏在线畅玩，无需下载，打开即玩。">
    <meta name="twitter:image" content="https://luoteng.top/css/images/logo/logo2D.png">

    <link rel="icon" href="../../css/images/logo/logo2D.png">
    <link rel="stylesheet" href="css/common.css?v=10">
    <link rel="stylesheet" href="css/homepage.css?v=7">
    <style>
        /* CSS 变量 fallback：依赖 common.css/homepage.css，此处兜底 */
        :root {
            --text-primary: #ffffff;
            --text-secondary: #d0d0d0;
            --border-color: #2a3f5f;
            --secondary-color: #50c878;
        }
        /* 登录蒙层 */
        .login-overlay {
            position: fixed; top: 0; left: 0; width: 100%; height: 100%;
            background: rgba(0,0,0,0.6); z-index: 9999;
            display: flex; align-items: center; justify-content: center;
        }
        .login-card {
            background: #fff; border-radius: 16px; padding: 2.5rem 2rem;
            width: 400px; max-width: 90vw; text-align: center;
            box-shadow: 0 8px 40px rgba(0,0,0,0.15);
        }
        .login-card h2 { margin: 0 0 0.5rem; font-size: 1.5rem; color: #333; }
        .login-card .sub { color: #999; font-size: 0.85rem; margin-bottom: 1.5rem; }
        .login-card .field { margin-bottom: 1rem; text-align: left; }
        .login-card label { display: block; font-size: 0.85rem; color: #666; margin-bottom: 0.3rem; }
        .login-card input[type="text"],
        .login-card input[type="password"] {
            width: 100%; padding: 0.65rem 0.8rem; border: 1px solid #ddd;
            border-radius: 8px; font-size: 0.95rem; box-sizing: border-box;
            transition: border-color .2s;
        }
        .login-card input:focus { outline: none; border-color: #8CB4C5; }
        .login-card .login-btn {
            width: 100%; padding: 0.7rem; border: none; border-radius: 8px;
            background: linear-gradient(135deg, #8CB4C5, #6a9aaa); color: #fff;
            font-size: 1rem; cursor: pointer; margin-top: 0.5rem; transition: opacity .2s;
        }
        .login-card .login-btn:hover { opacity: 0.85; }
        .login-card .login-btn:disabled { opacity: 0.5; cursor: not-allowed; }
        .login-card .err { color: #e74c3c; font-size: 0.85rem; margin-top: 0.5rem; min-height: 1.2em; }

        /* 用户信息区 */
        .user-info {
            display: flex; align-items: center; gap: 0.5rem;
            color: var(--text-primary, #333); font-size: 0.9rem;
        }
        .user-avatar {
            width: 36px; height: 36px; border-radius: 50%;
            object-fit: cover; border: 2px solid #8CB4C5; background: #e8e8e8;
        }
        .user-avatar-placeholder {
            width: 36px; height: 36px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            background: linear-gradient(135deg, #8CB4C5, #6a9aaa);
            color: #fff; font-size: 0.9rem; font-weight: bold;
            border: 2px solid #8CB4C5;
        }

        /* #16 排行榜滚动：内容超高时限定高度纵向滚动 */
        #leaderboardContent {
            max-height: 55vh;
            overflow-y: auto;
            padding-right: 6px;
            scroll-behavior: auto;
        }
        #leaderboardContent::-webkit-scrollbar { width: 6px; }
        #leaderboardContent::-webkit-scrollbar-track { background: transparent; }
        #leaderboardContent::-webkit-scrollbar-thumb { background: rgba(140,180,197,0.45); border-radius: 3px; }

        /* #22 排行榜卡片化：≤768px 单列卡片（圆角+留白），桌面（≥768px）回归紧凑分隔线列表 */
        .lb-list { display: flex; flex-direction: column; }
        .lb-card {
            display: flex; align-items: center; gap: 0.75rem;
            padding: 0.55rem 0.2rem;
            border-bottom: 1px solid var(--border-color);
        }
        .lb-card:last-child { border-bottom: none; }
        .lb-rank {
            width: 26px; height: 26px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            background: rgba(80,200,120,0.15);
            color: var(--secondary-color, #50c878);
            font-weight: bold; font-size: 0.8rem; flex-shrink: 0;
        }
        .lb-name {
            flex: 1; min-width: 0;
            color: var(--text-primary); font-size: 0.9rem;
            overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        }
        .lb-score {
            color: var(--secondary-color, #50c878);
            font-weight: bold; font-size: 0.9rem; flex-shrink: 0;
        }
        @media (max-width: 768px) {
            .lb-list { gap: 0.5rem; }
            .lb-card {
                background: rgba(255,255,255,0.05);
                border: 1px solid var(--border-color);
                border-bottom: 1px solid var(--border-color);
                border-radius: 10px;
                padding: 0.6rem 0.8rem;
            }
            .lb-card:last-child { border-bottom: 1px solid var(--border-color); }
        }
        @media (max-width: 480px) {
            .lb-card { padding: 0.7rem 0.6rem; }
            .lb-name { font-size: 0.85rem; }
            .lb-score { font-size: 0.85rem; }
        }
    </style>
    <style>
        /* 手机端强制四列 —— 内联 !important 确保不被外部 CSS 覆盖 */
        @media (max-width: 767px) {
            .games-grid.grid-4,
            .games-grid.grid-3 {
                grid-template-columns: repeat(4, 1fr) !important;
            }

            /* 游戏卡片进一步压缩 */
            .games-grid {
                gap: 0.3rem !important;
            }
            .game-card {
                padding: 0.3rem 0.15rem !important;
                border-radius: 6px !important;
            }
            .game-card-icon {
                font-size: 1.2rem !important;
            }
            .game-card-title {
                font-size: 0.6rem !important;
            }

            /* Hero 区域压缩 */
            .hero-section {
                padding: 0.8rem 0.3rem !important;
                margin-bottom: 0.8rem !important;
            }
            .hero-title {
                font-size: 1rem !important;
            }

            /* 统计区压缩 */
            .stats-section {
                gap: 0.3rem !important;
            }
            .stat-card {
                padding: 0.3rem 0.15rem !important;
            }
            .stat-value {
                font-size: 0.9rem !important;
            }
            .stat-label {
                font-size: 0.65rem !important;
            }
        }
    </style>
</head>
<body>
    <?php if (!$isLoggedIn): ?>
    <!-- 登录蒙层 -->
    <div class="login-overlay" id="loginOverlay">
        <div class="login-card">
            <h2>登录游戏中心</h2>
            <p class="sub">登录后可访问所有游戏</p>
            <div class="field">
                <label for="loginAccount">账号</label>
                <input type="text" id="loginAccount" placeholder="请输入账号" autocomplete="username">
            </div>
            <div class="field">
                <label for="loginPassword">密码</label>
                <input type="password" id="loginPassword" placeholder="请输入密码" autocomplete="current-password">
            </div>
            <div class="err" id="loginErr"></div>
            <button class="login-btn" id="loginBtn">登 录</button>
        </div>
    </div>
    <?php endif; ?>

    <nav class="navbar">
        <a href="#" class="navbar-brand">🎮 游戏中心</a>
        <ul class="navbar-nav">
            <li><a href="../../index.html#pages">🏠 返回首页</a></li>
            <li><a href="#" id="leaderboardBtn">📊 排行榜</a></li>
            <li><a href="#" id="settingsBtn">⚙️ 设置</a></li>
        </ul>
        <?php if ($isLoggedIn && $userInfo): ?>
        <div class="user-info" style="margin-left: auto;">
            <?php if (!empty($userInfo['avatar'])): ?>
                <img class="user-avatar" src="<?php echo htmlspecialchars('../../' . $userInfo['avatar']); ?>" alt="头像" loading="lazy">
            <?php else: ?>
                <span class="user-avatar-placeholder"><?php echo htmlspecialchars(mb_substr($userInfo['nickname'] ?: $userInfo['username'], 0, 1)); ?></span>
            <?php endif; ?>
            <span><?php echo htmlspecialchars($userInfo['nickname'] ?: $userInfo['username']); ?></span>
        </div>
        <?php endif; ?>
    </nav>

    <div class="container">
        <div class="hero-section">
            <h1 class="hero-title">经典小游戏</h1>
            <p class="hero-subtitle">精选HTML5小游戏集合，随时随地享受游戏乐趣</p>
        </div>

        <?php if ($isLoggedIn): ?>
        <div class="controls-section">
            <button class="control-btn" id="soundToggle">
                <span id="soundIcon">🔊</span>
                <span id="soundText">音效: 开</span>
            </button>
            <button class="control-btn" id="musicToggle">
                <span id="musicIcon">🎵</span>
                <span id="musicText">音乐: 开</span>
            </button>
        </div>

        <div class="stats-section">
            <div class="stat-card">
                <div class="stat-value" id="totalGames">—</div>
                <div class="stat-label">游戏总数</div>
            </div>
            <div class="stat-card">
                <div class="stat-value" id="totalScore">0</div>
                <div class="stat-label">总最高分</div>
            </div>
            <div class="stat-card">
                <div class="stat-value" id="playedGames">0</div>
                <div class="stat-label">已玩游戏</div>
            </div>
        </div>

        <div class="game-filter" role="group" aria-label="游戏分类筛选">
            <button class="filter-chip active" data-category="" onclick="audioManager.playSound('click'); filterGames('')">全部</button>
            <button class="filter-chip" data-category="休闲" onclick="audioManager.playSound('click'); filterGames('休闲')">休闲</button>
            <button class="filter-chip" data-category="益智" onclick="audioManager.playSound('click'); filterGames('益智')">益智</button>
            <button class="filter-chip" data-category="动作" onclick="audioManager.playSound('click'); filterGames('动作')">动作</button>
        </div>

        <div class="games-grid grid grid-4" id="gamesGrid">
            <!-- 游戏卡片将通过JavaScript动态生成 -->
        </div>

        <!-- 独立麻将卡片 -->
        <div class="hero-section" style="margin-top: 3rem;">
            <h2 class="hero-title">🀄 特色游戏</h2>
            <p class="hero-subtitle">地方特色玩法，不一样的游戏体验</p>
        </div>
        <div class="games-grid" style="max-width: 500px; margin: 0 auto;">
            <div class="game-card" data-game-id="mahjong" onclick="audioManager.playSound('click'); GameNavigator.navigateToGame('mahjong');">
                <div class="game-card-content">
                    <div class="game-card-icon">🀄</div>
                    <div class="game-card-title">一键麻将</div>
                    <div class="game-card-description">贵阳捉鸡·多规则玩法</div>
                    <div class="game-card-score" id="mahjongHighScore">最高分: 0</div>
                </div>
            </div>
        </div>
        <?php else: ?>
        <div style="text-align:center; padding:3rem; color:var(--text-secondary);">
            <p style="font-size:1.5rem; margin-bottom:0.5rem;">🔒</p>
            <p>请先登录后查看游戏列表</p>
        </div>
        <?php endif; ?>
    </div>

    <!-- 排行榜模态框 -->
    <div class="modal" id="leaderboardModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title">📊 排行榜</h2>
                <button class="modal-close" id="closeLeaderboard">&times;</button>
            </div>
            <div id="leaderboardContent">
            </div>
        </div>
    </div>

    <!-- 设置模态框 -->
    <div class="modal" id="settingsModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title">⚙️ 设置</h2>
                <button class="modal-close" id="closeSettings">&times;</button>
            </div>
            <div id="settingsContent">
                <div style="margin-bottom: 1.5rem;">
                    <label for="soundVolume" style="display: block; margin-bottom: 0.5rem;">音效音量: <span id="soundVolumeValue">70</span>%</label>
                    <input type="range" id="soundVolume" min="0" max="100" value="70" style="width: 100%;">
                </div>
                <div style="margin-bottom: 1.5rem;">
                    <label for="musicVolume" style="display: block; margin-bottom: 0.5rem;">音乐音量: <span id="musicVolumeValue">50</span>%</label>
                    <input type="range" id="musicVolume" min="0" max="100" value="50" style="width: 100%;">
                </div>
                <button class="btn btn-danger" id="clearDataBtn">清除所有数据</button>
            </div>
        </div>
    </div>

    <script src="js/common.js?v=3"></script>
    <script src="js/audio-manager.js?v=2"></script>
    <script src="js/leaderboard.js?v=7"></script>
    <script>
        // 注入登录玩家昵称到localStorage，供排行榜使用
        <?php if ($isLoggedIn && $userInfo): ?>
        localStorage.setItem('playerNickname', <?php echo json_encode($userInfo['nickname'] ?: $userInfo['username']); ?>);
        <?php else: ?>
        localStorage.removeItem('playerNickname');
        <?php endif; ?>

        // 登录逻辑
        <?php if (!$isLoggedIn): ?>
        document.getElementById('loginBtn').addEventListener('click', function() {
            var account = document.getElementById('loginAccount').value.trim();
            var password = document.getElementById('loginPassword').value;
            var btn = this;
            var err = document.getElementById('loginErr');

            if (!account || !password) {
                err.textContent = '请输入账号和密码';
                return;
            }

            err.textContent = '';
            btn.disabled = true;
            btn.textContent = '登录中...';

            fetch('../../api/login.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({account: account, password: password})
            })
            .then(function(r) {
                return r.json().then(function(data) {
                    data._status = r.status;
                    return data;
                });
            })
            .then(function(data) {
                if (data.ok) {
                    location.reload();
                } else {
                    var isLocked = data._status === 429;
                    err.textContent = data.msg || '账号或密码错误';
                    if (isLocked) {
                        // 15 分钟后自动恢复，与后端锁定时间一致
                        setTimeout(function() {
                            btn.disabled = false;
                            btn.textContent = '登 录';
                        }, 15 * 60 * 1000);
                    } else {
                        btn.disabled = false;
                        btn.textContent = '登 录';
                    }
                }
            })
            .catch(function() {
                err.textContent = '网络错误，请重试';
                btn.disabled = false;
                btn.textContent = '登 录';
            });
        });

        document.getElementById('loginPassword').addEventListener('keydown', function(e) {
            if (e.key === 'Enter') document.getElementById('loginBtn').click();
        });
        <?php endif; ?>

        // 游戏列表配置（category: 休闲 / 益智 / 动作，供分类筛选）
        const games = [
            { id: 'snake', name: '贪吃蛇', icon: '🐍', description: '控制蛇吃食物变长，避免撞墙或自己', category: '休闲' },
            { id: 'tetris', name: '俄罗斯方块', icon: '🧩', description: '旋转下落方块，填满一行消除', category: '益智' },
            { id: 'tictactoe', name: '井字棋', icon: '⭕', description: '两人轮流下棋，先连成一线获胜', category: '益智' },
            { id: 'breakout', name: '打砖块', icon: '🎯', description: '移动挡板反弹球，打碎所有砖块', category: '动作' },
            { id: 'game2048', name: '2048', icon: '🔢', description: '滑动合并相同数字，直到得到2048', category: '益智' },
            { id: 'flappybird', name: 'Flappy Bird', icon: '🐦', description: '点击让小鸟飞起，避开管道', category: '动作' },
            { id: 'numberguess', name: '猜数字', icon: '🔍', description: '猜1-100之间的数，提示高低', category: '益智' },
            { id: 'memorymatch', name: '记忆翻牌', icon: '🎴', description: '翻开卡片找相同图案，限时匹配', category: '益智' },
            { id: 'pacman', name: '吃豆人', icon: '👾', description: '控制角色吃点，避开敌人', category: '动作' },
            { id: 'pong', name: '弹球', icon: '🏓', description: '两人或人机对打，用挡板回球', category: '动作' },
            { id: 'minesweeper', name: '扫雷', icon: '💣', description: '点击格子，避开地雷，标记可疑区', category: '益智' },
            { id: 'jumpgame', name: '跳一跳', icon: '🦘', description: '点击蓄力跳到下一个平台', category: '动作' },
            { id: 'mazerunner', name: '迷宫', icon: '🌀', description: '用方向键走出迷宫', category: '益智' },
            { id: 'racer', name: '赛车', icon: '🏎️', description: '控制小车避开障碍或收集金币', category: '动作' },
            { id: 'spaceshooter', name: '太空射击', icon: '🚀', description: '控制飞船射击敌人', category: '动作' },
            { id: 'fruitcatcher', name: '接水果', icon: '🍎', description: '移动篮子接下落水果', category: '休闲' },
            { id: 'slidingpuzzle', name: '拼图游戏', icon: '🧩', description: '拖动方块还原图片', category: '益智' },
            { id: 'watersort', name: '倒水谜题', icon: '🧪', description: '将同色液体倒入同一试管', category: '益智' },
            { id: 'rhythmtap', name: '节奏点击', icon: '🎵', description: '跟随节拍点击出现的圆圈', category: '休闲' }
        ];

        // 初始化页面
        function initHomePage() {
            // 未登录时为登录门禁页，无游戏网格等元素，跳过初始化避免 null 报错
            if (!document.getElementById('gamesGrid')) return;
            renderGames();
            updateStats();
            updateMahjongScore();
            setupEventListeners();
            updateAudioControls();
            
            // 播放主页背景音乐
            if (audioManager && audioManager.isMusicEnabled()) {
                audioManager.playMusic('bgm-main', true);
            }
        }

        // 当前筛选分类（'' 为全部）
        let currentFilter = '';

        // 渲染游戏列表
        function renderGames() {
            const grid = document.getElementById('gamesGrid');
            const list = currentFilter ? games.filter(g => g.category === currentFilter) : games;
            grid.innerHTML = list.map(game => {
                const highScore = LocalStorageManager.getHighScore(game.id);
                return `
                    <div class="game-card" data-game-id="${game.id}">
                        <div class="game-card-content">
                            <div class="game-card-icon">${game.icon}</div>
                            <div class="game-card-title">${game.name}</div>
                            <div class="game-card-description">${game.description}</div>
                            <div class="game-card-score">最高分: ${Utils.formatNumber(highScore)}</div>
                        </div>
                    </div>
                `;
            }).join('');

            document.querySelectorAll('.game-card').forEach(card => {
                card.addEventListener('click', function() {
                    const gameId = this.dataset.gameId;
                    audioManager.playSound('click');
                    GameNavigator.navigateToGame(gameId);
                });
            });
        }

        // 分类筛选（休闲/益智/动作，'' 为全部）
        function filterGames(category) {
            currentFilter = category;
            document.querySelectorAll('.filter-chip').forEach(chip => {
                chip.classList.toggle('active', chip.dataset.category === category);
            });
            renderGames();
        }

        function updateStats() {
            document.getElementById('totalGames').textContent = games.length;
            const allScores = leaderboardManager.getAllScores();
            const totalScore = Object.values(allScores).reduce((sum, score) => sum + score, 0);
            const playedGames = Object.values(allScores).filter(score => score > 0).length;
            document.getElementById('totalScore').textContent = Utils.formatNumber(totalScore);
            document.getElementById('playedGames').textContent = playedGames;
        }

        function updateMahjongScore() {
            const el = document.getElementById('mahjongHighScore');
            if (el) {
                const score = LocalStorageManager.getHighScore('mahjong');
                el.textContent = '最高分: ' + Utils.formatNumber(score);
            }
        }

        function setupEventListeners() {
            document.getElementById('soundToggle').addEventListener('click', () => {
                const enabled = audioManager.toggleSound();
                updateAudioControls();
                audioManager.playSound('click');
            });
            document.getElementById('musicToggle').addEventListener('click', () => {
                const enabled = audioManager.toggleMusic();
                updateAudioControls();
                if (enabled) audioManager.playMusic('bgm-main', true);
            });
            document.getElementById('soundVolume').addEventListener('input', (e) => {
                const volume = e.target.value / 100;
                audioManager.setSoundVolume(volume);
                document.getElementById('soundVolumeValue').textContent = e.target.value;
            });
            document.getElementById('musicVolume').addEventListener('input', (e) => {
                const volume = e.target.value / 100;
                audioManager.setMusicVolume(volume);
                document.getElementById('musicVolumeValue').textContent = e.target.value;
            });
            document.getElementById('leaderboardBtn').addEventListener('click', () => showLeaderboard());
            document.getElementById('closeLeaderboard').addEventListener('click', () => {
                document.getElementById('leaderboardModal').classList.remove('active');
                stopLeaderboardScroll();
            });
            document.getElementById('settingsBtn').addEventListener('click', () => showSettings());
            document.getElementById('closeSettings').addEventListener('click', () => {
                document.getElementById('settingsModal').classList.remove('active');
            });
            document.getElementById('clearDataBtn').addEventListener('click', () => {
                if (confirm('确定要清除所有游戏数据吗？此操作不可恢复！')) {
                    LocalStorageManager.clearAll();
                    leaderboardManager.clearAllLeaderboards();
                    renderGames();
                    updateStats();
                    alert('数据已清除');
                }
            });
            document.getElementById('leaderboardModal').addEventListener('click', (e) => {
                if (e.target.id === 'leaderboardModal') { e.target.classList.remove('active'); stopLeaderboardScroll(); }
            });
            document.getElementById('settingsModal').addEventListener('click', (e) => {
                if (e.target.id === 'settingsModal') e.target.classList.remove('active');
            });

            // #16 绑定排行榜 hover/触摸暂停（仅一次）
            bindLeaderboardScrollHover();
        }

        function updateAudioControls() {
            const soundEnabled = audioManager.isSoundEnabled();
            const musicEnabled = audioManager.isMusicEnabled();
            document.getElementById('soundIcon').textContent = soundEnabled ? '🔊' : '🔇';
            document.getElementById('soundText').textContent = '音效: ' + (soundEnabled ? '开' : '关');
            document.getElementById('musicIcon').textContent = musicEnabled ? '🎵' : '🔇';
            document.getElementById('musicText').textContent = '音乐: ' + (musicEnabled ? '开' : '关');
            const settings = LocalStorageManager.getSettings();
            document.getElementById('soundVolume').value = (settings.soundVolume * 100) || 70;
            document.getElementById('musicVolume').value = (settings.musicVolume * 100) || 50;
            document.getElementById('soundVolumeValue').textContent = Math.round((settings.soundVolume * 100) || 70);
            document.getElementById('musicVolumeValue').textContent = Math.round((settings.musicVolume * 100) || 50);
        }

        // #16 排行榜滚动：内容超高时自动缓慢上滚，鼠标悬停/触摸时暂停
        let lbScrollTimer = null;
        let lbScroller = null;
        function lbStep() {
            const sc = lbScroller;
            if (!sc) return;
            if (sc.scrollHeight > sc.clientHeight + 4) {
                if (sc.scrollTop + sc.clientHeight >= sc.scrollHeight - 4) {
                    sc.scrollTop = 0;
                } else {
                    sc.scrollTop += 1;
                }
            }
            lbScrollTimer = setTimeout(lbStep, 60);
        }
        function startLeaderboardScroll() {
            stopLeaderboardScroll();
            const sc = document.getElementById('leaderboardContent');
            if (!sc) return;
            const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            if (reduceMotion) return;
            lbScroller = sc;
            lbStep();
        }
        function stopLeaderboardScroll() {
            if (lbScrollTimer) { clearTimeout(lbScrollTimer); lbScrollTimer = null; }
        }
        function bindLeaderboardScrollHover() {
            const sc = document.getElementById('leaderboardContent');
            if (!sc) return;
            sc.addEventListener('mouseenter', stopLeaderboardScroll);
            sc.addEventListener('mouseleave', () => {
                if (document.getElementById('leaderboardModal').classList.contains('active')) startLeaderboardScroll();
            });
            sc.addEventListener('touchstart', stopLeaderboardScroll, { passive: true });
            sc.addEventListener('touchend', () => {
                if (document.getElementById('leaderboardModal').classList.contains('active')) startLeaderboardScroll();
            });
        }

        function showLeaderboard() {
            const content = document.getElementById('leaderboardContent');
            let html = '';
            games.forEach(game => {
                const topScores = leaderboardManager.getTopScores(game.id, 5);
                html += `
                    <div style="margin-bottom: 2rem;">
                        <h3 style="margin-bottom: 1rem; color: var(--text-primary);">${game.icon} ${game.name}</h3>
                        ${topScores.length > 0 ? `
                            <div class="lb-list">
                                ${topScores.map((record, index) => `
                                    <div class="lb-card">
                                        <span class="lb-rank">${index + 1}</span>
                                        <span class="lb-name">${record.playerName}</span>
                                        <span class="lb-score">${Utils.formatNumber(record.score)}</span>
                                    </div>
                                `).join('')}
                            </div>
                        ` : '<p style="color: var(--text-secondary);">暂无记录</p>'}
                    </div>
                `;
            });
            const mahjongScores = leaderboardManager.getTopScores('mahjong', 5);
            html += `
                <div style="margin-bottom: 2rem;">
                    <h3 style="margin-bottom: 1rem; color: var(--text-primary);">🀄 一键麻将</h3>
                    ${mahjongScores.length > 0 ? `
                        <div class="lb-list">
                            ${mahjongScores.map((record, index) => `
                                <div class="lb-card">
                                    <span class="lb-rank">${index + 1}</span>
                                    <span class="lb-name">${record.playerName}</span>
                                    <span class="lb-score">${Utils.formatNumber(record.score)}</span>
                                </div>
                            `).join('')}
                        </div>
                    ` : '<p style="color: var(--text-secondary);">暂无记录</p>'}
                </div>
            `;
            content.innerHTML = html;
            document.getElementById('leaderboardModal').classList.add('active');
            startLeaderboardScroll();
        }

        function showSettings() {
            document.getElementById('settingsModal').classList.add('active');
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initHomePage);
        } else {
            initHomePage();
        }
    </script>

<footer class="game-footer">
    <p>© 2026 陆筒工作室 | Luto Studio · 游戏中心</p>
    <p><a href="https://beian.miit.gov.cn/" rel="noreferrer" target="_blank">黔ICP备2025046386号-2</a></p>
    <p><a href="https://beian.mps.gov.cn/#/query/webSearch?code=52012102005239" rel="noreferrer" target="_blank">
        <img src="/css/images/备案图标.png" alt="备案图标" loading="lazy" style="width:16px;height:16px;vertical-align:middle;margin-right:4px;border:0;">
        贵公网安备52012102005239号
    </a></p>
</footer>

</body>
</html>
