/**
 * 公共功能模块
 * 提供本地存储管理、页面导航等通用功能
 */

// 本地存储管理器
const LocalStorageManager = {
    /**
     * 保存游戏最高分
     * @param {string} gameId - 游戏ID
     * @param {number} score - 分数
     */
    saveHighScore(gameId, score) {
        try {
            const key = `highscore_${gameId}`;
            const currentHigh = this.getHighScore(gameId);
            if (score > currentHigh) {
                localStorage.setItem(key, score.toString());
                return true;
            }
            return false;
        } catch (e) {
            console.error('保存最高分失败:', e);
            return false;
        }
    },

    /**
     * 获取游戏最高分
     * @param {string} gameId - 游戏ID
     * @returns {number} 最高分，默认0
     */
    getHighScore(gameId) {
        try {
            const key = `highscore_${gameId}`;
            const score = localStorage.getItem(key);
            return score ? parseInt(score, 10) : 0;
        } catch (e) {
            console.error('获取最高分失败:', e);
            return 0;
        }
    },

    /**
     * 保存设置
     * @param {Object} settings - 设置对象
     */
    saveSettings(settings) {
        try {
            localStorage.setItem('gameSettings', JSON.stringify(settings));
            return true;
        } catch (e) {
            console.error('保存设置失败:', e);
            return false;
        }
    },

    /**
     * 获取设置
     * @returns {Object} 设置对象
     */
    getSettings() {
        try {
            const settings = localStorage.getItem('gameSettings');
            return settings ? JSON.parse(settings) : {
                soundEnabled: true,
                musicEnabled: true,
                soundVolume: 0.7,
                musicVolume: 0.5
            };
        } catch (e) {
            console.error('获取设置失败:', e);
            return {
                soundEnabled: true,
                musicEnabled: true,
                soundVolume: 0.7,
                musicVolume: 0.5
            };
        }
    },

    /**
     * 清除所有数据
     */
    clearAll() {
        try {
            const keys = Object.keys(localStorage);
            keys.forEach(key => {
                if (key.startsWith('highscore_') || key.startsWith('leaderboard_') || key === 'gameSettings') {
                    localStorage.removeItem(key);
                }
            });
            return true;
        } catch (e) {
            console.error('清除数据失败:', e);
            return false;
        }
    }
};

// 页面导航辅助函数
const GameNavigator = {
    /**
     * 导航到游戏页面
     * @param {string} gameId - 游戏ID
     */
    navigateToGame(gameId) {
        window.location.href = `${gameId}.html`;
    },

    /**
     * 返回首页
     */
    goHome() {
        window.location.href = '../../index.html#pages';
    },

    /**
     * 获取当前游戏ID
     * @returns {string|null} 游戏ID
     */
    getCurrentGameId() {
        const path = window.location.pathname;
        const match = path.match(/games\/(\w+)\.html/);
        return match ? match[1] : null;
    }
};

// 响应式工具函数
const ResponsiveUtils = {
    /**
     * 检测是否为移动设备
     * @returns {boolean}
     */
    isMobile() {
        return window.innerWidth < 768;
    },

    /**
     * 检测是否为平板设备
     * @returns {boolean}
     */
    isTablet() {
        return window.innerWidth >= 768 && window.innerWidth < 1024;
    },

    /**
     * 检测是否为桌面设备
     * @returns {boolean}
     */
    isDesktop() {
        return window.innerWidth >= 1024;
    },

    /**
     * 获取设备类型
     * @returns {string} 'mobile' | 'tablet' | 'desktop'
     */
    getDeviceType() {
        if (this.isMobile()) return 'mobile';
        if (this.isTablet()) return 'tablet';
        return 'desktop';
    }
};

// 工具函数
const Utils = {
    /**
     * 防抖函数
     * @param {Function} func - 要防抖的函数
     * @param {number} wait - 等待时间（毫秒）
     * @returns {Function}
     */
    debounce(func, wait) {
        let timeout;
        return function executedFunction(...args) {
            const later = () => {
                clearTimeout(timeout);
                func(...args);
            };
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
        };
    },

    /**
     * 节流函数
     * @param {Function} func - 要节流的函数
     * @param {number} limit - 时间限制（毫秒）
     * @returns {Function}
     */
    throttle(func, limit) {
        let inThrottle;
        return function(...args) {
            if (!inThrottle) {
                func.apply(this, args);
                inThrottle = true;
                setTimeout(() => inThrottle = false, limit);
            }
        };
    },

    /**
     * 格式化数字（添加千分位）
     * @param {number} num - 数字
     * @returns {string}
     */
    formatNumber(num) {
        return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    },

    /**
     * 格式化时间（秒转MM:SS）
     * @param {number} seconds - 秒数
     * @returns {string}
     */
    formatTime(seconds) {
        const mins = Math.floor(seconds / 60);
        const secs = Math.floor(seconds % 60);
        return `${mins.toString().padStart(2, '0')}:${secs.toString().padStart(2, '0')}`;
    }
};

// ===== 游戏结束弹窗 (GameModal) =====
window.GameModal = {
    /**
     * 显示游戏结束弹窗，每次显示前自动移除已有弹窗避免重复堆叠
     * @param {Object} options
     * @param {string} options.title - 标题（如"游戏结束"、"恭喜"）
     * @param {string} options.message - 消息内容（支持HTML）
     * @param {string} options.type - 'success'|'error'|'info'，默认'error'
     * @param {string} options.icon - 图标emoji，不传则按type自动选择
     * @param {Function} options.onClose - 关闭后回调
     */
    show(options = {}) {
        // 先移除已有弹窗
        this.close();

        const { title, message, type = 'error', icon, onClose } = options;

        const iconMap = {
            success: '🎉',
            error: '💀',
            info: 'ℹ️'
        };

        const overlay = document.createElement('div');
        overlay.className = 'game-modal-overlay';

        const modal = document.createElement('div');
        modal.className = `game-modal ${type}`;

        let html = '';
        html += `<div class="game-modal-icon">${icon || iconMap[type] || 'ℹ️'}</div>`;
        html += `<div class="game-modal-title">${title}</div>`;
        html += `<div class="game-modal-message">${message}</div>`;
        html += `<button class="game-modal-btn">确定</button>`;

        modal.innerHTML = html;
        overlay.appendChild(modal);
        document.body.appendChild(overlay);

        const closeHandler = () => {
            if (overlay.parentNode) {
                overlay.remove();
            }
            if (onClose) onClose();
        };

        // 点击按钮关闭
        modal.querySelector('.game-modal-btn').addEventListener('click', closeHandler);
        // 点击遮罩关闭
        overlay.addEventListener('click', (e) => {
            if (e.target === overlay) closeHandler();
        });
    },

    /** 关闭当前弹窗 */
    close() {
        const existing = document.querySelector('.game-modal-overlay');
        if (existing) existing.remove();
    }
};

// ===== 动画工具 (AnimUtils) =====
const AnimUtils = {
    _styleInjected: false,

    _injectStyles() {
        if (this._styleInjected) return;
        const style = document.createElement('style');
        style.textContent = `
            @keyframes anim-particle {
                0% { transform: translate(0,0) scale(0); opacity: 1; }
                100% { transform: translate(var(--px),var(--py)) scale(0); opacity: 0; }
            }
            @keyframes anim-popIn {
                0% { transform: scale(0); opacity: 0; }
                60% { transform: scale(1.2); opacity: 1; }
                100% { transform: scale(1); opacity: 1; }
            }
            @keyframes anim-scoreFloat {
                0% { transform: translateY(0); opacity: 1; }
                100% { transform: translateY(-40px); opacity: 0; }
            }
            @keyframes anim-shake {
                0%,100% { transform: translateX(0); }
                10%,50%,90% { transform: translateX(-4px); }
                30%,70% { transform: translateX(4px); }
            }
            @keyframes anim-flash {
                0%,100% { opacity: 1; }
                50% { opacity: 0.3; }
            }
        `;
        document.head.appendChild(style);
        this._styleInjected = true;
    },

    /**
     * 线性插值
     */
    lerp(a, b, t) {
        return a + (b - a) * t;
    },

    /**
     * 粒子爆炸效果
     * @param {number} x - 中心X坐标（相对容器）
     * @param {number} y - 中心Y坐标（相对容器）
     * @param {string} color - 粒子颜色
     * @param {number} count - 粒子数量
     * @param {HTMLElement} container - 容器元素
     */
    particleBurst(x, y, color, count, container) {
        this._injectStyles();
        const frag = document.createDocumentFragment();
        for (let i = 0; i < count; i++) {
            const particle = document.createElement('div');
            const angle = (Math.PI * 2 * i) / count + (Math.random() - 0.5) * 0.5;
            const dist = 20 + Math.random() * 40;
            const px = Math.cos(angle) * dist;
            const py = Math.sin(angle) * dist;
            particle.style.cssText = `
                position:absolute; left:${x}px; top:${y}px;
                width:${3 + Math.random() * 4}px; height:${3 + Math.random() * 4}px;
                background:${color}; border-radius:50%;
                pointer-events:none;
                --px:${px}px; --py:${py}px;
                animation:anim-particle ${0.3 + Math.random() * 0.4}s ease-out forwards;
            `;
            frag.appendChild(particle);
        }
        container.appendChild(frag);
        setTimeout(() => {
            container.querySelectorAll('[style*="--px"]').forEach(el => {
                if (el.style.left === `${x}px` || el.style.top === `${y}px`) {
                    el.remove();
                }
            });
        }, 800);
    },

    /**
     * 抖动效果
     */
    shake(el, duration = 400) {
        this._injectStyles();
        el.style.animation = `anim-shake ${duration}ms ease-in-out`;
        setTimeout(() => { el.style.animation = ''; }, duration);
    },

    /**
     * 弹性弹出效果
     */
    popIn(el, duration = 300) {
        this._injectStyles();
        el.style.animation = `anim-popIn ${duration}ms ease-out`;
        setTimeout(() => { el.style.animation = ''; }, duration);
    },

    /**
     * 分数飘字
     */
    scoreFloat(x, y, text, color = '#fff') {
        const el = document.createElement('div');
        el.textContent = text;
        el.style.cssText = `
            position:absolute; left:${x}px; top:${y}px;
            color:${color}; font-size:18px; font-weight:bold;
            pointer-events:none; z-index:1000;
            text-shadow:0 0 4px rgba(0,0,0,0.5);
            animation:anim-scoreFloat 0.8s ease-out forwards;
        `;
        const container = document.querySelector('.game-canvas-container') || document.body;
        container.appendChild(el);
        setTimeout(() => el.remove(), 800);
    },

    /**
     * 闪烁效果
     */
    flash(el, color, times = 3) {
        this._injectStyles();
        const orig = el.style.backgroundColor;
        let count = 0;
        const interval = setInterval(() => {
            el.style.backgroundColor = (count % 2 === 0) ? color : orig;
            count++;
            if (count >= times * 2) {
                clearInterval(interval);
                el.style.backgroundColor = orig;
            }
        }, 80);
    }
};

// 导出（如果使用模块系统）
if (typeof module !== 'undefined' && module.exports) {
    module.exports = { LocalStorageManager, GameNavigator, ResponsiveUtils, Utils, AnimUtils };
}

