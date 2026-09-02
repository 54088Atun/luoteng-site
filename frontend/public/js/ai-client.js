/**
 * AI 统一客户端（后端代理版）
 * 不再直接调用 DeepSeek / Gemini，统一请求 /api/ai-proxy.php
 * 避免前端泄露 API Key
 */

const AIClient = {
    /**
     * 调用 AI（自动选择提供者）
     * @param {string} prompt - 提示词
     * @param {object} options
     * @param {string} options.provider - 'deepseek' | 'gemini' | 'auto'
     * @param {number} options.temperature - 温度 0-1
     * @returns {Promise<string>} AI 回复文本
     */
    async ask(prompt, options = {}) {
        const provider = options.provider || 'auto';
        const temperature = options.temperature ?? 0.3;

        try {
            const controller = new AbortController();
            const timeoutId = setTimeout(() => controller.abort(), 15000);

            const res = await fetch('/api/ai-proxy.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    prompt: prompt,
                    provider: provider,
                    temperature: temperature
                }),
                signal: controller.signal
            });
            clearTimeout(timeoutId);

            const data = await res.json();
            if (!data.ok) {
                throw new Error(data.msg || 'AI 代理返回错误');
            }
            return data.reply;
        } catch (e) {
            console.error('AI 调用失败:', e.message);
            throw e;
        }
    },

    /**
     * 获取井字棋 AI 落子位置
     * @param {string[]} board - 9格数组（'X'/'O'/''）
     * @returns {Promise<number>} 0-8 落子位置，-1 表示失败回退本地AI
     */
    async getTicTacToeMove(board) {
        const boardStr = `
 0 │ 1 │ 2
───┼───┼───
 3 │ 4 │ 5
───┼───┼───
 6 │ 7 │ 8

当前棋盘：
${board[0] || ' '} │ ${board[1] || ' '} │ ${board[2] || ' '}
───┼───┼───
${board[3] || ' '} │ ${board[4] || ' '} │ ${board[5] || ' '}
───┼───┼───
${board[6] || ' '} │ ${board[7] || ' '} │ ${board[8] || ' '}

你是 O 方（后手），目标是获胜或阻止 X 获胜。
只回复一个数字（0-8），表示你的落子位置。不要任何解释。`;

        try {
            const reply = await this.ask(boardStr, { temperature: 0.1 });
            const match = reply.match(/\d/);
            if (match !== null) {
                const pos = parseInt(match[0], 10);
                if (pos >= 0 && pos <= 8 && board[pos] === '') {
                    return pos;
                }
            }
            console.warn('AI 返回无效落子:', reply);
            return -1;
        } catch (e) {
            console.error('AI 落子请求失败:', e.message);
            return -1;
        }
    }
};
