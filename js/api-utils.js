// api-utils.js - 统一 API 封装
// 所有页面引用此文件后，可直接使用 window.api() / window.apiPost()
// 自动附加 CSRF Token + JWT Bearer、统一 JSON 解析、FormData 支持
// 版本号: v3

(function() {
    var API_BASE = '../api';

    // ===== JWT 存取 =====
    window.setJWT = function(token) {
        try { localStorage.setItem('mj_jwt', token); } catch(e) {}
    };

    window.getJWT = function() {
        try { return localStorage.getItem('mj_jwt') || ''; } catch(e) { return ''; }
    };

    window.clearJWT = function() {
        try { localStorage.removeItem('mj_jwt'); } catch(e) {}
    };

    // ===== API Base 路径可配置 =====
    window.setApiBase = function(base) {
        API_BASE = base;
    };

    function safeJson(res) {
        return res.text().then(function(text) {
            try { return JSON.parse(text); }
            catch(e) { return { success: false, ok: false, logged_in: false, message: '服务器响应异常 (非JSON)', _raw: text.substring(0, 200) }; }
        });
    }

    /** 构建完整 URL：仅完整 URL 原样使用，其余（含 / 开头的根相对路径）统一拼接 API_BASE */
    function buildUrl(path) {
        if (path.indexOf('http') === 0 || path.indexOf('//') === 0) return path;
        return API_BASE + path;
    }

    window.api = function(path, options) {
        options = options || {};
        var headers = { 'X-CSRF-Token': window.CSRF_TOKEN || '' };

        // 自动注入 JWT Authorization
        var jwt = window.getJWT();
        if (jwt) headers['Authorization'] = 'Bearer ' + jwt;

        var opts = {
            method: options.method || 'GET',
            headers: headers,
            credentials: 'same-origin'
        };
        if (!(options.body instanceof FormData)) {
            opts.headers['Content-Type'] = 'application/json';
        }
        if (options.body) {
            opts.body = options.body instanceof FormData ? options.body : JSON.stringify(options.body);
        }
        return fetch(buildUrl(path), opts)
            .then(function(res) {
                return safeJson(res).then(function(data) {
                    data._status = res.status;
                    // 5xx 服务器错误打日志，便于排查
                    if (res.status >= 500) {
                        console.error('[api] 服务器错误', path, res.status);
                    }
                    return data;
                });
            })
            .catch(function(err) {
                // 网络层失败（断网 / 超时 / CORS）：统一兜底，
                // 避免调用方因未捕获的 reject 中断业务流程
                console.error('[api] 请求失败:', path, err);
                return { success: false, ok: false, msg: '网络异常，请稍后重试', message: '网络异常，请稍后重试', _status: 0 };
            });
    };

    window.apiPost = function(path, data) {
        return window.api(path, { method: 'POST', body: data });
    };
})();
