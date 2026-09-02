/**
 * 排行榜管理器
 * 管理所有游戏的分数记录和排行榜
 */

class LeaderboardManager {
    constructor() {
        this.maxRecordsPerGame = 10; // 每个游戏最多保存10条记录
        this.maxAgeDays = 30; // 排行榜记录保留30天
    }

    /**
     * 添加分数记录
     * @param {string} gameId - 游戏ID
     * @param {number} score - 分数
     * @param {string} playerName - 玩家名称，默认为'玩家'
     * @returns {boolean} 是否是新纪录
     */
    addScore(gameId, score, playerName) {
        // 自动获取玩家昵称：优先传入值，其次localStorage，最后兜底"玩家"
        if (!playerName || playerName === '玩家') {
            playerName = localStorage.getItem('playerNickname') || '玩家';
        }
        try {
            const key = `leaderboard_${gameId}`;
            // 先清理过期记录
            this.cleanExpiredRecords(gameId);
            const records = this.getTopScores(gameId, this.maxRecordsPerGame);
            
            // 添加新记录
            const newRecord = {
                score: score,
                playerName: playerName,
                timestamp: Date.now(),
                date: new Date().toLocaleString('zh-CN')
            };
            
            records.push(newRecord);
            
            // 按分数降序排序
            records.sort((a, b) => b.score - a.score);
            
            // 只保留前N条
            const topRecords = records.slice(0, this.maxRecordsPerGame);
            
            // 保存到localStorage
            localStorage.setItem(key, JSON.stringify(topRecords));
            
            // 更新最高分
            const isNewRecord = score > LocalStorageManager.getHighScore(gameId);
            if (isNewRecord) {
                LocalStorageManager.saveHighScore(gameId, score);
            }
            
            return isNewRecord;
        } catch (e) {
            console.error('添加分数记录失败:', e);
            return false;
        }
    }

    /**
     * 清理超过maxAgeDays天的过期记录
     * @param {string} gameId - 游戏ID
     * @returns {number} 清理掉的记录数
     */
    cleanExpiredRecords(gameId) {
        try {
            const key = `leaderboard_${gameId}`;
            const data = localStorage.getItem(key);
            if (!data) return 0;

            const records = JSON.parse(data);
            const cutoff = Date.now() - this.maxAgeDays * 24 * 60 * 60 * 1000;
            const currentPlayer = localStorage.getItem('playerNickname') || '';
            // 当前玩家的记录永久保留，不受30天限制
            const valid = records.filter(r =>
                r.timestamp >= cutoff || (currentPlayer && r.playerName === currentPlayer)
            );
            const removed = records.length - valid.length;

            if (removed > 0) {
                localStorage.setItem(key, JSON.stringify(valid));
            }
            return removed;
        } catch (e) {
            console.error('清理过期记录失败:', e);
            return 0;
        }
    }

    /**
     * 获取指定游戏的Top N分数
     * @param {string} gameId - 游戏ID
     * @param {number} limit - 返回记录数，默认10
     * @returns {Array} 分数记录数组
     */
    getTopScores(gameId, limit = 10) {
        try {
            const key = `leaderboard_${gameId}`;
            const data = localStorage.getItem(key);
            if (!data) {
                return [];
            }
            const records = JSON.parse(data);

            // 过滤超过30天的过期记录（当前玩家记录永久保留）
            const cutoff = Date.now() - this.maxAgeDays * 24 * 60 * 60 * 1000;
            const currentPlayer = localStorage.getItem('playerNickname') || '';
            const validRecords = records.filter(r =>
                r.timestamp >= cutoff || (currentPlayer && r.playerName === currentPlayer)
            );

            // 如果有过期记录被过滤，写回清理后的数据
            if (validRecords.length < records.length) {
                localStorage.setItem(key, JSON.stringify(validRecords));
            }

            return validRecords.slice(0, limit);
        } catch (e) {
            console.error('获取排行榜失败:', e);
            return [];
        }
    }

    /**
     * 获取所有游戏的最高分汇总
     * @returns {Object} 游戏ID到最高分的映射
     */
    getAllScores() {
        const gameIds = [
            'snake', 'tetris', 'tictactoe', 'breakout', 'game2048',
            'flappybird', 'numberguess', 'memorymatch', 'pacman', 'pong',
            'minesweeper', 'jumpgame', 'mazerunner', 'racer',
            'spaceshooter', 'fruitcatcher', 'slidingpuzzle', 'watersort', 'rhythmtap',
            'mahjong'
        ];
        
        const scores = {};
        gameIds.forEach(gameId => {
            const topScores = this.getTopScores(gameId, 1);
            scores[gameId] = topScores.length > 0 ? topScores[0].score : 0;
        });
        
        return scores;
    }

    /**
     * 清空指定游戏的排行榜
     * @param {string} gameId - 游戏ID
     * @returns {boolean}
     */
    clearLeaderboard(gameId) {
        try {
            const key = `leaderboard_${gameId}`;
            localStorage.removeItem(key);
            return true;
        } catch (e) {
            console.error('清空排行榜失败:', e);
            return false;
        }
    }

    /**
     * 清空所有游戏的排行榜
     * @returns {boolean}
     */
    clearAllLeaderboards() {
        try {
            const gameIds = [
                'snake', 'tetris', 'tictactoe', 'breakout', 'game2048',
                'flappybird', 'numberguess', 'memorymatch', 'pacman', 'pong',
                'minesweeper', 'jumpgame', 'mazerunner', 'racer',
                'spaceshooter', 'fruitcatcher', 'slidingpuzzle', 'watersort', 'rhythmtap',
                'mahjong'
            ];
            
            gameIds.forEach(gameId => {
                this.clearLeaderboard(gameId);
            });
            
            return true;
        } catch (e) {
            console.error('清空所有排行榜失败:', e);
            return false;
        }
    }

    /**
     * 获取指定游戏的最高分记录
     * @param {string} gameId - 游戏ID
     * @returns {Object|null} 最高分记录
     */
    getHighScoreRecord(gameId) {
        const topScores = this.getTopScores(gameId, 1);
        return topScores.length > 0 ? topScores[0] : null;
    }
}

// 创建全局排行榜管理器实例
const leaderboardManager = new LeaderboardManager();

