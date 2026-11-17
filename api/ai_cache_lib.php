<?php
/**
 * api/ai_cache_lib.php - L1 短文案的精确匹配响应缓存（P2-4）
 *
 * 目的：听雨氛围句、牌运点评、麻将祝福、隐藏页留言这类弱个性化请求，
 *       输入空间极小（如听雨只有 5 种、牌运约 16 种），同一输入在短时间内
 *       会被反复触发。每次真实调用都要付一次输入+输出费用，而这类文案本身
 *       不含任何用户信息，允许同一输入的所有访客共享同一结果。
 *
 * ---- 设计取舍（改动前必读） ----
 *
 * 1) 为什么是「精确匹配」而非语义缓存
 *    L1 输入空间本就极小（个位数到几十），精确匹配已能覆盖绝大多数重复；
 *    语义缓存需引入嵌入模型与向量存储，等于给 LLM08 开新风险面，与本站体量不匹配。
 *
 * 2) 为什么用文件缓存而不是 Redis
 *    本项目 Redis 属可选组件（lib/RedisCache.php），而当前服务器 Redis 服务
 *    并未运行（6379 未监听），且测试站根本没有 redis_config.php ——
 *    若走 Redis 优先，本功能在两站都会静默失效（cache_get/cache_set 会直接空转）。
 *    故采用与 api/site_digest_lib.php 相同的文件缓存方案，保证功能真实生效。
 *    文件位于 sys_get_temp_dir()，不在 web 目录内，不可被公网访问。
 *
 * 3) 命名空间隔离
 *    缓存目录带 md5(DB_NAME)：测试站与生产站常部署在同一台机器、共用 /tmp，
 *    若不分命名空间会互相读到对方的缓存（与 site_digest 同一问题的同一解法）。
 *
 * 4) 缓存键的构成
 *    scene + provider + temperature + prompt 四者共同决定结果，故四者都进键。
 *    provider/temperature 也入键，是为了避免「换了模型或温度却命中旧内容」。
 *
 * 5) 只缓存成功结果
 *    失败、降级（fallback）结果一律不写缓存 —— 否则会把一次偶发故障固化成
 *    接下来数分钟的稳定回应。
 *
 */

require_once __DIR__ . '/config.php';

/**
 * 默认缓存有效期（秒）。
 *
 * 取舍：TTL 越长越省成本，但「同一输入返回同一句话」的窗口也越长。
 * 对本站这类低流量站点，5 分钟已能覆盖绝大多数的重复点击（同一访客连续点击、
 * 或同一分钟内多位访客触发同一档位），同时把内容陈旧窗口控制在可接受范围。
 * 可用环境变量 LUOTENG_AI_CACHE_TTL 覆盖（便于后续按实测命中率调整）。
 */
const AI_CACHE_TTL_DEFAULT = 300;

/**
 * 小筒「规划结果」的缓存有效期：30 分钟。
 *
 * 规划只决定调哪些只读工具，不产出面向用户的文案；同一目标在半小时内复用
 * 同一份计划不会失真，还能省下一次规划调用（约 ¥0.002 + 2–5s）。
 */
const AI_CACHE_TTL_AGENT_PLAN = 1800;

/** 目录内文件数超过该值时，顺带清理过期文件（键空间很小，正常远达不到） */
const AI_CACHE_PURGE_THRESHOLD = 300;

/**
 * 允许走缓存的场景白名单。
 *
 * 【判定标准】同时满足三条才可加入：
 *   a) 输入不含用户自由文本或隐私数据（只含档位、分数、场景名这类枚举值）；
 *   b) 输入空间有界（重复输入会真实出现，缓存才可能命中）；
 *   c) 结果不要求「每次都不一样」。
 *
 * 【明确排除】
 *   - sign（写签）：语义为「AI 现写今日签文」（前端文案与 P0-5 标识均如此表述），
 *     命中缓存会让「现写」这一措辞失真，故不缓存。其输入含日期，本身也只在当天稳定。
 *   - unlock（解签）：输入里含上一次 AI 现生成的签文正文，该文本本身不确定，
 *     缓存键几乎不可能重复，缓存无收益。
 *   - chatbot / moderation / 后台文案助手：多轮对话或含用户内容，一律不缓存。
 *   - generic：未识别场景属「不确定」，按安全默认不缓存。
 *
 * 【唯一例外：agent_plan】
 *   小筒的「规划」输入是用户目标（自由文本），但它只输出工具调用计划，不含
 *   用户身份，也不作为回答事实；缓存内容里没有原文，只保存步骤 JSON，键里是
 *   目标文本的哈希。因此允许进入白名单，TTL 单独收紧到 30 分钟。
 */
function ai_cache_scenes(): array {
    return [
        'rain',       // 听雨氛围句：输入仅含场景名（5 种）
        'luck',       // 牌运点评：输入为分数/15 与档位名（约 16 种组合）
        'countdown',  // 麻将开牌祝福：输入含剩余分钟数（同一分钟内可命中）
        'secret',     // 隐藏页留言：输入为固定文本（1 种）
        'agent_plan', // 小筒规划：同一目标复用同一份只读工具计划
    ];
}

/** 有效期（秒）。集中在此便于按场景单独调整。 */
function ai_cache_ttl(string $scene): int {
    $env = getenv('LUOTENG_AI_CACHE_TTL');
    if ($env !== false && ctype_digit((string)$env) && (int)$env > 0) {
        return (int)$env;
    }
    return $scene === 'agent_plan' ? AI_CACHE_TTL_AGENT_PLAN : AI_CACHE_TTL_DEFAULT;
}

/**
 * 缓存总开关。
 * 设 LUOTENG_AI_CACHE=0 可临时关闭（排查「回答没变化」类疑问时用），无需改代码。
 */
function ai_cache_enabled(): bool {
    $v = getenv('LUOTENG_AI_CACHE');
    if ($v === false || $v === '') return true;
    $v = strtolower(trim((string)$v));
    return !in_array($v, ['0', 'false', 'off', 'no'], true);
}

/** 缓存目录（带 DB 命名空间；不在 web 目录内） */
function ai_cache_dir(): string {
    $ns = defined('DB_NAME') ? DB_NAME : 'default';
    return rtrim(sys_get_temp_dir(), '/\\') . '/ai_l1_cache_' . md5($ns);
}

/**
 * 生成缓存键；返回 null 表示该请求不参与缓存（场景不在白名单 / 已关闭 / 空提示词）。
 *
 * 调用方须把 null 当作「直接走上游」，不要当成错误。
 */
function ai_cache_make_key(string $scene, string $provider, float $temperature, string $prompt): ?string {
    if (!ai_cache_enabled()) return null;
    if ($prompt === '') return null;
    if (!in_array($scene, ai_cache_scenes(), true)) return null;

    // provider 与 temperature 一并入键：避免「换模型/改温度后命中旧内容」
    return $scene . '|' . md5($provider . "\n" . number_format($temperature, 4) . "\n" . $prompt);
}

/** 键 → 文件路径（文件名再哈希一次，避免键里的分隔符影响文件系统） */
function ai_cache_path(string $key): string {
    return ai_cache_dir() . '/' . md5($key) . '.json';
}

/**
 * 读缓存。命中返回回复文本，未命中/过期/损坏一律返回 null。
 *
 * 绝不抛异常：缓存是旁路，任何异常都应退化为「照常调用上游」。
 */
function ai_cache_get(string $key): ?string {
    try {
        $file = ai_cache_path($key);
        if (!is_file($file)) return null;

        $raw = @file_get_contents($file);
        if ($raw === false || $raw === '') return null;

        $data = json_decode($raw, true);
        if (!is_array($data) || !isset($data['ts'], $data['reply']) || !is_string($data['reply'])) {
            @unlink($file);   // 结构损坏：清掉，避免反复读到坏文件
            return null;
        }

        $scene = explode('|', $key, 2)[0] ?? '';
        if (time() - (int)$data['ts'] >= ai_cache_ttl($scene)) {
            @unlink($file);
            return null;
        }

        return $data['reply'] === '' ? null : $data['reply'];
    } catch (Throwable $e) {
        error_log('[AI_CACHE_GET] ' . $e->getMessage());
        return null;
    }
}

/**
 * 写缓存。绝不抛异常。
 *
 * @param string $key   由 ai_cache_make_key() 生成（非 null）
 * @param string $reply 仅在成功且非降级时传入
 */
function ai_cache_set(string $key, string $reply): bool {
    try {
        if ($reply === '') return false;

        $dir = ai_cache_dir();
        if (!is_dir($dir) && !@mkdir($dir, 0700, true)) {
            return false;
        }

        $scene = explode('|', $key, 2)[0] ?? '';
        $payload = json_encode(
            ['ts' => time(), 'ttl' => ai_cache_ttl($scene), 'reply' => $reply],
            JSON_UNESCAPED_UNICODE
        );
        if ($payload === false) return false;  // 含非法 UTF-8 时不写入，不猜

        $file = ai_cache_path($key);
        $ok = @file_put_contents($file, $payload, LOCK_EX) !== false;
        if ($ok) {
            // 目录 0700 + 文件 0600：/tmp 在多用户机器上可能被他人列出，
            // 虽然内容只是氛围短句，但没有对外开放的必要。
            @chmod($file, 0600);
        }
        return $ok;
    } catch (Throwable $e) {
        error_log('[AI_CACHE_SET] ' . $e->getMessage());
        return false;
    }
}

/**
 * 清理过期缓存文件。
 *
 * 为何需要：键空间虽然很小（各场景枚举值组合，通常 < 100 个文件），
 * 但 countdown 的键含剩余分钟数，长期运行仍会缓慢累积。
 * 采用「文件数超阈值才触发」的方式，避免每次请求都产生目录扫描开销。
 */
function ai_cache_purge_expired(): void {
    try {
        $dir = ai_cache_dir();
        if (!is_dir($dir)) return;

        $files = @scandir($dir);
        if (!is_array($files) || count($files) < AI_CACHE_PURGE_THRESHOLD) return;

        $now = time();
        $n = 0;
        foreach ($files as $f) {
            if ($f === '.' || $f === '..') continue;
            if (substr($f, -5) !== '.json') continue;
            if (++$n > 500) break;   // 单次清理设上限，避免长耗时
            $path = $dir . '/' . $f;
            $raw = @file_get_contents($path);
            $data = $raw !== false ? json_decode($raw, true) : null;
            $ttl = is_array($data) && isset($data['ttl']) ? (int)$data['ttl'] : AI_CACHE_TTL_DEFAULT;
            $ts  = is_array($data) ? (int)($data['ts'] ?? 0) : 0;
            if ($ts === 0 || ($now - $ts) >= $ttl) {
                @unlink($path);
            }
        }
    } catch (Throwable $e) {
        error_log('[AI_CACHE_PURGE] ' . $e->getMessage());
    }
}

/**
 * 清空本站缓存（内容/提示词变更后手动生效用；也可由命令行调用）。
 * @return int 删除的文件数
 */
function ai_cache_flush(): int {
    $dir = ai_cache_dir();
    if (!is_dir($dir)) return 0;
    $n = 0;
    foreach ((array)@scandir($dir) as $f) {
        if (substr((string)$f, -5) === '.json') {
            if (@unlink($dir . '/' . $f)) $n++;
        }
    }
    return $n;
}
