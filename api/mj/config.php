<?php
/**
 * 麻将游戏 - 数据库配置与公共函数
 * /api/mj/
 * 
 * 复用全局 config.php 的 db()、json_out() 等基础函数，
 * 仅保留麻将子系统独有的 auth()、json()、post()、randStr() 和 TABLE_* 常量。
 */

// OPTIONS 预检：必须在 require 全局 config 前处理，因为全局会直接 exit
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    $allowed_origins = ['https://www.luoteng.top', 'https://luoteng.top', 'http://luoteng.top'];
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    header('Access-Control-Allow-Origin: ' . (in_array($origin, $allowed_origins, true) ? $origin : 'https://www.luoteng.top'));
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    header('Access-Control-Allow-Credentials: true');
    http_response_code(204);
    exit;
}

// 引入全局配置（db / json_out / get_post / session_start / DB 常量等）
require_once __DIR__ . '/../../config.php';

// 覆盖全局 CORS * 为麻将子系统专用 origin（带 credentials）
if (php_sapi_name() !== 'cli') {
    $allowed_origins = ['https://www.luoteng.top', 'https://luoteng.top', 'http://luoteng.top'];
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    header('Access-Control-Allow-Origin: ' . (in_array($origin, $allowed_origins, true) ? $origin : 'https://www.luoteng.top'));
    header('Access-Control-Allow-Credentials: true');
}

// ---- JWT 认证 ----
define('JWT_SECRET', 'Lut0_G4me_MJ_K3y_2024_Secure!XyZ');
define('JWT_EXPIRE', 7 * 24 * 3600); // 7天

/** Base64 URL-Safe 编码 */
function base64url_encode($data) {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

/** Base64 URL-Safe 解码 */
function base64url_decode($data) {
    return base64_decode(strtr($data, '-_', '+/'));
}

/**
 * 签发 JWT
 * @param int    $uid  用户 ID
 * @param string $role 角色（默认 user）
 * @return string JWT 字符串
 */
function generateJWT($uid, $role = 'user') {
    $header = base64url_encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
    $payload = base64url_encode(json_encode([
        'uid'  => $uid,
        'role' => $role,
        'iat'  => time(),
        'exp'  => time() + JWT_EXPIRE,
    ]));
    $signature = base64url_encode(hash_hmac('sha256', "$header.$payload", JWT_SECRET, true));
    return "$header.$payload.$signature";
}

/**
 * 验证 JWT
 * @param string $token JWT 字符串
 * @return array|null 成功返回 payload 数组，失败返回 null
 */
function verifyJWT($token) {
    $parts = explode('.', $token);
    if (count($parts) !== 3) return null;
    [$header, $payload, $signature] = $parts;

    $expected = base64url_encode(hash_hmac('sha256', "$header.$payload", JWT_SECRET, true));
    if (!hash_equals($expected, $signature)) return null;

    $data = json_decode(base64url_decode($payload), true);
    if (!$data || empty($data['uid'])) return null;
    if (isset($data['exp']) && $data['exp'] < time()) return null;

    return $data;
}

// ---- 麻将子系统专属表名 ----
define('TABLE_USERS', 'game_mj_users');
define('TABLE_ROOMS', 'game_mj_rooms');
define('TABLE_PLAYERS', 'game_mj_players');
define('TABLE_GAMES', 'game_mj_games');
define('TABLE_FRIENDS', 'game_mj_friends');
define('TABLE_INVITES', 'game_mj_invites');

// ---- 麻将子系统专属函数 ----

/** 麻将子系统鉴权：优先 JWT Bearer，fallback Session */
function auth() {
    // 1. 优先从 Authorization Bearer 头部验证 JWT
    $headers = function_exists('getallheaders') ? getallheaders() : [];
    $authHeader = $headers['Authorization'] ?? '';
    if (preg_match('/^Bearer\s+(.+)$/i', $authHeader, $m)) {
        $payload = verifyJWT($m[1]);
        if ($payload && isset($payload['uid'])) {
            return (int)$payload['uid'];
        }
    }

    // 2. Fallback：Session 登录态
    if (empty($_SESSION['user_id'])) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => '请先登录']);
        exit;
    }
    return (int)$_SESSION['user_id'];
}

/** 简化 JSON 输出（兼容旧有 mj 子模块代码） */
function json($data) {
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/** 简化 POST 取值（兼容旧有 mj 子模块代码，优先 JSON body） */
function post($key, $default = null) {
    static $jsonBody = null;
    if ($jsonBody === null) {
        $raw = file_get_contents('php://input');
        $jsonBody = json_decode($raw, true) ?: [];
    }
    return $jsonBody[$key] ?? $_POST[$key] ?? $default;
}

/** 随机房间号生成 */
function randStr($len = 6) {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $s = '';
    for ($i = 0; $i < $len; $i++) $s .= $chars[random_int(0, strlen($chars) - 1)];
    return $s;
}

/**
 * P1a: 过滤 state 中的手牌数据
 * 非当前玩家的手牌替换为 {count: N, tiles: []}，防止前端泄露对手牌面
 * @param array &$state  游戏状态（引用传递，原地修改）
 * @param array $players 玩家列表（含 uid/position）
 * @param int   $currentUid 当前请求用户的 uid
 */
function filterHands(&$state, $players, $currentUid) {
    if (!isset($state['hands']) || !is_array($state['hands'])) return;
    $posToUid = [];
    foreach ($players as $p) {
        $posToUid[(int)$p['position']] = (int)$p['uid'];
    }
    foreach ($state['hands'] as $pos => &$hand) {
        if (!is_array($hand)) continue;
        $handUid = $posToUid[$pos] ?? null;
        if ($handUid !== $currentUid) {
            // 保留张数，用占位牌替换真实牌面，确保前端仍按数组渲染背面
            $count = count($hand);
            $hand = array_fill(0, $count, 0);
        }
    }
    unset($hand);
}

/**
 * P1b: 规范化游戏状态，确保核心字段类型符合前后端契约
 * 在序列化/广播前调用，防止手牌、副露、弃牌等数组被意外转成对象
 * @param array $state 游戏状态（值传递，返回新数组）
 * @return array 规范化后的状态
 */
function normalizeGameState(array $state): array {
    $playerCount = 4;

    // 核心数组字段：必须是数组，且每个玩家位置都是数组
    $arrayFields = ['hands', 'melds', 'discards'];
    foreach ($arrayFields as $field) {
        if (!isset($state[$field]) || !is_array($state[$field])) {
            $state[$field] = [];
        }
        for ($i = 0; $i < $playerCount; $i++) {
            if (!isset($state[$field][$i]) || !is_array($state[$field][$i])) {
                $state[$field][$i] = [];
            }
        }
    }

    // 其他应为数组的字段
    $state['tingPlayers'] = isset($state['tingPlayers']) && is_array($state['tingPlayers']) ? $state['tingPlayers'] : [];
    $state['tingTiles']   = isset($state['tingTiles']) && is_array($state['tingTiles']) ? $state['tingTiles'] : [];
    $state['lockedHands'] = isset($state['lockedHands']) && is_array($state['lockedHands']) ? $state['lockedHands'] : [];
    $state['rushChickens'] = isset($state['rushChickens']) && is_array($state['rushChickens']) ? $state['rushChickens'] : array_fill(0, $playerCount, []);
    $state['gangChickens'] = isset($state['gangChickens']) && is_array($state['gangChickens']) ? $state['gangChickens'] : array_fill(0, $playerCount, []);
    $state['firstDiscardTracked'] = isset($state['firstDiscardTracked']) && is_array($state['firstDiscardTracked']) ? $state['firstDiscardTracked'] : array_fill(0, $playerCount, false);
    $state['invalidGangs'] = isset($state['invalidGangs']) && is_array($state['invalidGangs']) ? $state['invalidGangs'] : [];

    // 标量字段兜底
    $state['currentPlayer'] = isset($state['currentPlayer']) ? (int)$state['currentPlayer'] : 0;
    $state['dealerIndex']   = isset($state['dealerIndex']) ? (int)$state['dealerIndex'] : 0;
    $state['drawIndex']     = isset($state['drawIndex']) ? (int)$state['drawIndex'] : 0;
    $state['turnCount']     = isset($state['turnCount']) ? (int)$state['turnCount'] : 0;
    $state['roundNo']       = isset($state['roundNo']) ? (int)$state['roundNo'] : 1;
    $state['turnDrawn']     = !empty($state['turnDrawn']);
    $state['settled']       = !empty($state['settled']);

    // 对象字段保持原样或置空
    if (!isset($state['lastDiscard']) || !is_array($state['lastDiscard'])) {
        $state['lastDiscard'] = null;
    }
    if (!isset($state['lastDrawnTile']) || !is_array($state['lastDrawnTile'])) {
        $state['lastDrawnTile'] = null;
    }
    if (!isset($state['lastGang']) || !is_array($state['lastGang'])) {
        $state['lastGang'] = null;
    }
    if (!isset($state['canSelfDrawHu']) || !is_array($state['canSelfDrawHu'])) {
        $state['canSelfDrawHu'] = null;
    }
    if (!isset($state['mustDiscardTile']) || !is_array($state['mustDiscardTile'])) {
        $state['mustDiscardTile'] = null;
    }
    if (!isset($state['activeActions']) || !is_array($state['activeActions'])) {
        $state['activeActions'] = null;
    }

    return $state;
}
