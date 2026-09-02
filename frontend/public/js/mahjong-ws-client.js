/**
 * MahjongWSClient - 贵阳捉鸡麻将 WebSocket 客户端封装
 *
 * 职责：
 * 1. 自动连接、JWT 认证、心跳保活、断线重连。
 * 2. 统一消息发送：auth / join_room / player_action / chat / ping。
 * 3. 事件驱动：state_sync / player_joined / player_left / chat / error 等。
 * 4. 提供便捷方法：draw / discard / peng / gang / hu / pass / chat。
 */
(function (root) {
    'use strict';

    const WS_URL = 'wss://luoteng.top/ws';

    function defaultWsUrl() {
        return WS_URL;
    }

    function MahjongWSClient(options) {
        options = options || {};
        this.url = options.url || defaultWsUrl();
        this.token = options.token || (root.getJWT ? root.getJWT() : '');
        this.roomId = options.roomId || '';
        this.autoJoin = options.autoJoin !== false;
        this.autoReconnect = options.autoReconnect !== false;

        this.ws = null;
        this.connected = false;
        this.authed = false;
        this.intentionalClose = false;
        this.uid = null;

        this.state = null;
        this.players = [];
        this.status = '';

        this._listeners = {};
        this._queue = [];
        this._reconnectTimer = null;
        this._reconnectAttempts = 0;
        this._heartbeatTimer = null;
        this._pongTimer = null;

        this.connect();
    }

    MahjongWSClient.prototype.on = function (type, fn) {
        if (!this._listeners[type]) this._listeners[type] = [];
        this._listeners[type].push(fn);
        return this;
    };

    MahjongWSClient.prototype.off = function (type, fn) {
        if (!this._listeners[type]) return this;
        if (!fn) {
            this._listeners[type] = [];
            return this;
        }
        this._listeners[type] = this._listeners[type].filter(function (cb) { return cb !== fn; });
        return this;
    };

    MahjongWSClient.prototype._emit = function (type, data) {
        var list = this._listeners[type];
        if (!list || !list.length) return;
        for (var i = 0; i < list.length; i++) {
            try { list[i](data); } catch (e) { console.error('[WS] listener error', e); }
        }
    };

    MahjongWSClient.prototype.connect = function () {
        var self = this;
        if (this.ws) {
            try { this.ws.close(); } catch (e) {}
            this.ws = null;
        }
        this.intentionalClose = false;
        try {
            this.ws = new WebSocket(this.url);
        } catch (e) {
            this._emit('error', { code: 0, message: '创建 WebSocket 失败', detail: e.message });
            this._scheduleReconnect();
            return;
        }

        this.ws.onopen = function () { self._onOpen(); };
        this.ws.onmessage = function (ev) { self._onMessage(ev); };
        this.ws.onclose = function (ev) { self._onClose(ev); };
        this.ws.onerror = function (ev) { self._onError(ev); };
    };

    MahjongWSClient.prototype._onOpen = function () {
        this.connected = true;
        this._reconnectAttempts = 0;
        this._startHeartbeat();
        this._emit('open', {});

        // 优先使用构造时传入的 token，其次动态读取 localStorage
        var token = this.token || (root.getJWT ? root.getJWT() : '');
        if (token) {
            this.auth(token);
        } else if (this.roomId && this.autoJoin) {
            this.joinRoom(this.roomId);
        }
    };

    MahjongWSClient.prototype._onMessage = function (ev) {
        var msg;
        try {
            msg = JSON.parse(ev.data);
        } catch (e) {
            console.error('[WS] 非法 JSON 消息', ev.data);
            return;
        }

        // 收到任何消息都视为服务端存活，重置 pong 等待
        this._resetPongTimeout();

        switch (msg.type) {
            case 'auth':
                if (msg.ok) {
                    this.authed = true;
                    this.uid = msg.uid || null;
                    this._flushQueue();
                    this._emit('auth', msg);
                    if (this.roomId && this.autoJoin) {
                        this.joinRoom(this.roomId);
                    }
                } else {
                    this._emit('error', { code: 401, message: msg.error || '认证失败' });
                    this.close(false);
                }
                break;

            case 'state_sync':
                this.state = msg.state || null;
                this.players = msg.players || [];
                if (msg.status) this.status = msg.status;
                this._emit('state_sync', msg);
                break;

            case 'player_joined':
            case 'player_leave':
            case 'player_offline':
            case 'chat':
            case 'pong':
                this._emit(msg.type, msg);
                break;

            case 'error':
                this._emit('error', { code: msg.code, message: msg.message, detail: msg.detail });
                break;

            default:
                this._emit(msg.type, msg);
        }
    };

    MahjongWSClient.prototype._onClose = function (ev) {
        this.connected = false;
        this.authed = false;
        this._stopHeartbeat();
        var info = { code: ev ? ev.code : null, reason: ev ? ev.reason : '' };
        this._emit('close', info);
        if (!this.intentionalClose && this.autoReconnect) {
            this._scheduleReconnect();
        }
    };

    MahjongWSClient.prototype._onError = function (ev) {
        this._emit('error', { code: 0, message: 'WebSocket 连接错误' });
    };

    MahjongWSClient.prototype._scheduleReconnect = function () {
        var self = this;
        if (this._reconnectTimer) return;
        var delay = Math.min(1000 * Math.pow(2, this._reconnectAttempts), 10000);
        this._reconnectAttempts++;
        this._reconnectTimer = setTimeout(function () {
            self._reconnectTimer = null;
            self.connect();
        }, delay);
    };

    MahjongWSClient.prototype._startHeartbeat = function () {
        var self = this;
        this._stopHeartbeat();
        this._heartbeatTimer = setInterval(function () {
            if (self.connected) {
                self.ping();
                self._waitForPong();
            }
        }, 25000);
    };

    MahjongWSClient.prototype._stopHeartbeat = function () {
        if (this._heartbeatTimer) {
            clearInterval(this._heartbeatTimer);
            this._heartbeatTimer = null;
        }
        this._resetPongTimeout();
    };

    MahjongWSClient.prototype._waitForPong = function () {
        var self = this;
        this._resetPongTimeout();
        this._pongTimer = setTimeout(function () {
            self._emit('error', { code: 0, message: '心跳超时，正在重连' });
            try {
                if (self.ws) self.ws.close();
            } catch (e) {}
            self._scheduleReconnect();
        }, 15000);
    };

    MahjongWSClient.prototype._resetPongTimeout = function () {
        if (this._pongTimer) {
            clearTimeout(this._pongTimer);
            this._pongTimer = null;
        }
    };

    MahjongWSClient.prototype._send = function (msg) {
        if (this.connected && this.ws && this.ws.readyState === WebSocket.OPEN) {
            this.ws.send(JSON.stringify(msg));
        } else {
            this._queue.push(msg);
        }
    };

    MahjongWSClient.prototype._flushQueue = function () {
        while (this._queue.length) {
            var msg = this._queue.shift();
            if (this.connected && this.ws && this.ws.readyState === WebSocket.OPEN) {
                this.ws.send(JSON.stringify(msg));
            }
        }
    };

    MahjongWSClient.prototype.close = function (intentional) {
        this.intentionalClose = intentional !== false;
        this.autoReconnect = false;
        this._stopHeartbeat();
        if (this._reconnectTimer) {
            clearTimeout(this._reconnectTimer);
            this._reconnectTimer = null;
        }
        if (this.ws) {
            try { this.ws.close(); } catch (e) {}
            this.ws = null;
        }
        this.connected = false;
        this.authed = false;
    };

    /** 发送任意消息（供业务层直接调用） */
    MahjongWSClient.prototype.send = function (msg) {
        this._send(msg);
    };

    MahjongWSClient.prototype.reconnectNow = function () {
        this.intentionalClose = false;
        this.autoReconnect = true;
        this.connect();
    };

    MahjongWSClient.prototype.auth = function (token) {
        this.token = token || this.token;
        this._send({ type: 'auth', token: this.token });
    };

    MahjongWSClient.prototype.joinRoom = function (roomId) {
        if (roomId) this.roomId = roomId;
        if (!this.roomId) return;
        this._send({ type: 'join_room', room_id: this.roomId });
    };

    MahjongWSClient.prototype.leaveRoom = function () {
        this._send({ type: 'leave_room' });
    };

    MahjongWSClient.prototype.sendAction = function (action, tile) {
        this._send({ type: 'player_action', action: action, tile: tile || 0 });
    };

    MahjongWSClient.prototype.draw = function () { this.sendAction('draw'); };
    MahjongWSClient.prototype.discard = function (tile) { this.sendAction('discard', tile); };
    MahjongWSClient.prototype.peng = function (tile) { this.sendAction('peng', tile); };
    MahjongWSClient.prototype.gang = function (tile) { this.sendAction('gang', tile); };
    MahjongWSClient.prototype.hu = function (tile) { this.sendAction('hu', tile); };
    MahjongWSClient.prototype.pass = function () { this.sendAction('pass'); };

    MahjongWSClient.prototype.chat = function (text) {
        if (!text) return;
        this._send({ type: 'chat', text: String(text) });
    };

    MahjongWSClient.prototype.startGame = function () {
        this._send({ type: 'start_game' });
    };

    MahjongWSClient.prototype.ping = function () {
        this._send({ type: 'ping' });
    };

    MahjongWSClient.prototype.myPos = function () {
        var self = this;
        if (!this.uid || !this.players) return -1;
        for (var i = 0; i < this.players.length; i++) {
            if (this.players[i].uid === this.uid) return i;
        }
        return -1;
    };

    MahjongWSClient.prototype.isMyTurn = function () {
        return this.state && this.state.currentPlayer === this.myPos();
    };

    MahjongWSClient.prototype.canAutoDraw = function () {
        if (!this.isMyTurn()) return false;
        if (this.status !== 'playing') return false;
        if (!this.state || this.state.settled) return false;
        if (this.state.activeActions && this.state.activeActions.length) return false;
        if (this.state.turnDrawn) return false;
        return true;
    };

    root.MahjongWSClient = MahjongWSClient;
})(window);
