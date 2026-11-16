<?php
/**
 * crawler/run.php —— 采集 CLI 入口（发现 → 详情 → 落库）
 *
 * 用法：
 *   php crawler/run.php --source=met --limit=200 [--dry-run] [--mode=seed|detail|incremental]
 *   php crawler/run.php --queued          # 取最早一条 status=queued 的任务执行
 *
 * 退出码：0 全成功 / 1 部分失败（failed>0 且 accepted>0）/ 2 硬失败
 * 输出：单行 JSON，便于日志采集
 *
 * 适配器契约（crawler/sources/{code}.php，一次只加载一个源）：
 *   src_discover(array $ctx): array            返回 [['source_asset_id'=>..,'cursor'=>..], ...]
 *   src_detail(string $id): array              返回该条目的原始字段
 *   src_normalize(array $raw, int $sourceId): array  返回 assets 行（可含 tags 数组）
 *   src_license_map(): array                   源内许可映射（供审计，可选实现）
 *
 * 说明：--queued 每轮只处理一条任务，避免同一进程内 require 多个适配器导致
 *       函数重名（四件套函数名是全局的）。计划任务每分钟调一次即可。
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("仅允许 CLI 执行\n"); }

$ROOT = dirname(__DIR__);
require_once $ROOT . '/api/license_lib.php';   // 内含 api/config.php → db()
require_once __DIR__ . '/lib/http.php';
require_once __DIR__ . '/lib/normalize.php';
require_once __DIR__ . '/quality.php';
require_once __DIR__ . '/lib/asset_topics.php';

// config.php 会把 error_reporting 关掉（Web 端兜底口径），CLI 采集需要看到真实报错
error_reporting(E_ALL);
ini_set('display_errors', '1');

/** 允许写入 assets 的列（防止适配器塞入未定义字段） */
const CRAWLER_ASSET_COLUMNS = [
    'source_id', 'source_asset_id', 'kind', 'title', 'author', 'license_code', 'license_url',
    'source_url', 'original_url', 'thumb_path', 'width', 'height', 'bytes', 'mime',
    'phash', 'status', 'reject_reason', 'quality_score',
];

/** 单 job 的 info 日志上限（超出只记 warn / error） */
const CRAWLER_INFO_LOG_LIMIT = 200;

/** 断点写回间隔（条） */
const CRAWLER_CURSOR_EVERY = 50;

/** 解析 --key=value / --flag */
function crawler_args(array $argv): array {
    $out = [];
    foreach (array_slice($argv, 1) as $arg) {
        if (!str_starts_with($arg, '--')) continue;
        $arg = substr($arg, 2);
        if (str_contains($arg, '=')) {
            [$k, $v] = explode('=', $arg, 2);
            $out[$k] = $v;
        } else {
            $out[$arg] = true;
        }
    }
    return $out;
}

/** 输出并退出 */
function crawler_out(array $payload, int $code): void {
    echo json_encode($payload, JSON_UNESCAPED_UNICODE), "\n";
    exit($code);
}

/** 写一条采集日志（dry-run 时静默跳过） */
function crawler_log(int $jobId, string $level, string $code, string $message, $payload = null, bool $dryRun = false, int &$infoCount = 0): void {
    if ($dryRun || $jobId <= 0) return;
    if ($level === 'info') {
        if ($infoCount >= CRAWLER_INFO_LOG_LIMIT) return;
        $infoCount++;
    }
    try {
        $stmt = db()->prepare('INSERT INTO ingest_logs (job_id, level, code, message, payload) VALUES (?,?,?,?,?)');
        $stmt->execute([
            $jobId,
            $level,
            norm_text($code, 64),
            norm_text($message, 512, '-'),
            $payload === null ? null : json_encode($payload, JSON_UNESCAPED_UNICODE),
        ]);
    } catch (Throwable $e) {
        error_log('[crawler] 写 ingest_logs 失败：' . $e->getMessage());
    }
}

/** 该素材是否已入库 */
function crawler_asset_exists(int $sourceId, string $sourceAssetId): bool {
    $stmt = db()->prepare('SELECT id FROM assets WHERE source_id = ? AND source_asset_id = ? LIMIT 1');
    $stmt->execute([$sourceId, $sourceAssetId]);
    return $stmt->fetch() !== false;
}

/**
 * 插入一条素材；唯一键冲突视为「已存在」返回 0。
 * @return int 新素材 id，0 表示已存在/被跳过
 */
function crawler_insert_asset(array $row): int {
    $cols = [];
    $vals = [];
    foreach (CRAWLER_ASSET_COLUMNS as $col) {
        if (!array_key_exists($col, $row)) continue;
        $cols[] = '`' . $col . '`';
        $vals[] = $row[$col];
    }
    if ($cols === []) return 0;

    $sql = 'INSERT INTO assets (' . implode(',', $cols) . ') VALUES (' . rtrim(str_repeat('?,', count($cols)), ',') . ')';
    try {
        $stmt = db()->prepare($sql);
        $stmt->execute($vals);
        return (int)db()->lastInsertId();
    } catch (PDOException $e) {
        // 1062 = 唯一键冲突（并发或预检后被插入），按已存在处理
        if ((string)$e->getCode() === '23000') return 0;
        throw $e;
    }
}

/** 标签 slug：保留字母/数字/中文，其余压成 -（mbstring 缺失时按字节降级） */
function crawler_tag_slug(string $name): string {
    $lower = function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name);
    $slug  = preg_replace('/[^\p{L}\p{N}]+/u', '-', $lower) ?? '';
    $slug  = trim($slug, '-');
    if ($slug === '') return substr(md5($name), 0, 12);
    return function_exists('mb_substr') ? mb_substr($slug, 0, 32, 'UTF-8') : substr($slug, 0, 32);
}

/** 写入标签并关联素材（幂等） */
function crawler_attach_tags(int $assetId, array $tags): void {
    if ($assetId <= 0 || $tags === []) return;
    $insTag = db()->prepare('INSERT INTO tags (name, slug, origin) VALUES (?,?,?) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)');
    $getTag = db()->prepare('SELECT id FROM tags WHERE slug = ? LIMIT 1');
    $link   = db()->prepare('INSERT IGNORE INTO asset_tags (asset_id, tag_id) VALUES (?,?)');

    foreach ($tags as $name) {
        $name = norm_text($name, 32);
        if ($name === '') continue;
        $slug = crawler_tag_slug($name);
        try {
            $getTag->execute([$slug]);
            $tagId = (int)($getTag->fetchColumn() ?: 0);
            if ($tagId === 0) {
                $insTag->execute([$name, $slug, 'pool']);
                $tagId = (int)db()->lastInsertId();
            }
            if ($tagId > 0) $link->execute([$assetId, $tagId]);
        } catch (Throwable $e) {
            error_log('[crawler] 写标签失败（' . $name . '）：' . $e->getMessage());
        }
    }
}

/** 写入素材文件记录（幂等；width 必须非空，否则唯一键对 NULL 不去重） */
function crawler_attach_files(int $assetId, array $files): void {
    if ($assetId <= 0 || $files === []) return;
    $stmt = db()->prepare('INSERT IGNORE INTO asset_files (`asset_id`,`variant`,`format`,`width`,`height`,`bytes`,`path`) VALUES (?,?,?,?,?,?,?)');
    foreach ($files as $f) {
        if (!is_array($f) || empty($f['path'])) continue;
        try {
            $stmt->execute([
                $assetId,
                (string)($f['variant'] ?? 'original'),
                (string)($f['format'] ?? 'bin'),
                norm_int($f['width'] ?? null),
                norm_int($f['height'] ?? null),
                norm_int($f['bytes'] ?? null),
                (string)$f['path'],
            ]);
        } catch (Throwable $e) {
            error_log('[crawler] 写 asset_files 失败（' . $f['path'] . '）：' . $e->getMessage());
        }
    }
}

/* ============================ 主流程 ============================ */

try {
    $args   = crawler_args($argv);
    $queued = !empty($args['queued']);
    $dryRun = !empty($args['dry-run']);
    $limit  = max(1, (int)($args['limit'] ?? 200));
    $mode   = (string)($args['mode'] ?? 'seed');
    $sourceCode = trim((string)($args['source'] ?? ''));

    if (!$queued && $sourceCode === '') {
        crawler_out(['error' => 'missing_source', 'hint' => '需要 --source=xxx 或 --queued'], 2);
    }

    /* ---------- 1. 定位 source 与 job ---------- */
    $job = null;
    if ($queued) {
        $job = db()->query("SELECT * FROM ingest_jobs WHERE status = 'queued' ORDER BY id ASC LIMIT 1")->fetch();
        if (!$job) crawler_out(['queued' => 0, 'hint' => '没有排队中的任务'], 0);
        $stmt = db()->prepare('SELECT * FROM sources WHERE id = ? LIMIT 1');
        $stmt->execute([(int)$job['source_id']]);
        $source = $stmt->fetch();
        if (!$source) crawler_out(['error' => 'source_not_registered', 'job_id' => (int)$job['id']], 2);
        $sourceCode = (string)$source['code'];
        $limit      = max(1, (int)$job['target_limit']);
        $mode       = (string)$job['mode'];
    } else {
        $stmt = db()->prepare('SELECT * FROM sources WHERE code = ? LIMIT 1');
        $stmt->execute([$sourceCode]);
        $source = $stmt->fetch();
        if (!$source) crawler_out(['source' => $sourceCode, 'error' => 'source_not_registered'], 2);
    }

    // 限速以源注册表为准（sources.rate_per_sec）。
    // 此前 http_get 内部无参调用 crawler_throttle()，实际一直按全局 1 req/s 跑，
    // 与 NASA（官方 1000 次/小时）等源的配额不一致。
    crawler_set_rate(isset($source['rate_per_sec']) ? (float)$source['rate_per_sec'] : null);

    if ((int)$source['enabled'] !== 1) {
        crawler_out(['source' => $sourceCode, 'error' => 'source_disabled'], 2);
    }

    $adapterFile = __DIR__ . '/sources/' . $sourceCode . '.php';
    if (!is_file($adapterFile)) {
        crawler_out(['source' => $sourceCode, 'error' => 'source_not_registered', 'missing' => 'crawler/sources/' . $sourceCode . '.php'], 2);
    }
    require_once $adapterFile;
    foreach (['src_discover', 'src_detail', 'src_normalize'] as $fn) {
        if (!function_exists($fn)) {
            crawler_out(['source' => $sourceCode, 'error' => 'adapter_incomplete', 'missing' => $fn], 2);
        }
    }

    $sourceId = (int)$source['id'];
    $cursor   = $job['cursor'] ?? ($source['last_cursor'] ?? null);

    /* ---------- 2. 发现 ---------- */
    $ctx = [
        'source' => $source,
        'mode'   => $mode,
        'limit'  => $limit,
        'cursor' => $cursor,
    ];
    $ids = src_discover($ctx);
    if (!is_array($ids)) $ids = [];
    $ids = array_slice($ids, 0, $limit);

    /* ---------- 3. dry-run：只发现 + 打印前 5 条 ---------- */
    if ($dryRun) {
        $sample = [];
        foreach (array_slice($ids, 0, 5) as $item) {
            $sid = (string)($item['source_asset_id'] ?? '');
            if ($sid === '') continue;
            $raw  = src_detail($sid);
            $row  = is_array($raw) ? src_normalize($raw, $sourceId) : [];
            $check = $row ? license_check_asset($row) : ['ok' => false, 'code' => 'detail_failed'];
            $sample[] = [
                'source_asset_id' => $sid,
                'fields' => array_map(fn($v) => is_array($v) ? count($v) : strlen((string)$v), $row),
                'license_ok' => (bool)($check['ok'] ?? false),
                'license_code' => $check['code'],
            ];
        }
        crawler_out([
            'source'   => $sourceCode,
            'mode'     => $mode,
            'dry_run'  => true,
            'discovered' => count($ids),
            'sample'   => $sample,
        ], 0);
    }

    /* ---------- 4. 建/复用 job ---------- */
    if ($job !== null) {
        $jobId = (int)$job['id'];
        db()->prepare("UPDATE ingest_jobs SET status='running', started_at=NOW(), ended_at=NULL WHERE id=?")->execute([$jobId]);
    } else {
        $ins = db()->prepare("INSERT INTO ingest_jobs (`source_id`, `mode`, `cursor`, `target_limit`, `status`, `started_at`) VALUES (?,?,?,?, 'running', NOW())");
        $ins->execute([$sourceId, $mode, $cursor, $limit]);
        $jobId = (int)db()->lastInsertId();
    }

    $startedAt = microtime(true);
    $infoCount = 0;
    $fetched = $accepted = $blocked = $failed = 0;
    $lastCursor = $cursor;

    crawler_log($jobId, 'info', 'run_start', "source={$sourceCode} mode={$mode} limit={$limit} resume_from=" . ($cursor ?? '-'), null, false, $infoCount);

    /* ---------- 5. 逐条处理 ---------- */
    foreach ($ids as $item) {
        $fetched++;
        $sid = (string)($item['source_asset_id'] ?? '');
        if (isset($item['cursor']) && $item['cursor'] !== '') $lastCursor = (string)$item['cursor'];

        if ($sid === '') {
            $failed++;
            crawler_log($jobId, 'warn', 'empty_id', '发现结果缺少 source_asset_id', $item, false, $infoCount);
            continue;
        }

        // 幂等预检：已入库直接跳过
        if (crawler_asset_exists($sourceId, $sid)) {
            crawler_log($jobId, 'info', 'skip_exists', "已存在 {$sid}", null, false, $infoCount);
            continue;
        }

        try {
            $raw = src_detail($sid);
            if (!is_array($raw) || $raw === []) {
                $failed++;
                crawler_log($jobId, 'warn', 'detail_empty', "详情为空 {$sid}", null, false, $infoCount);
                continue;
            }

            $row = src_normalize($raw, $sourceId);
            if (!is_array($row) || $row === []) {
                $failed++;
                crawler_log($jobId, 'warn', 'normalize_empty', "规范化结果为空 {$sid}", null, false, $infoCount);
                continue;
            }
            $row['source_id']       = $sourceId;
            $row['source_asset_id'] = $sid;

            // 许可前置闸：不过即 blocked，不进入下一状态
            // 适配器可自行判定 blocked（如 not_pd / no_image），这类原因码不属许可错误码
            if (($row['status'] ?? '') === 'blocked') {
                $row['reject_reason'] = norm_text($row['reject_reason'] ?? '', 64, 'blocked');
                $blocked++;
                crawler_log($jobId, 'warn', (string)$row['reject_reason'], "源侧判定拦截 {$sid}", null, false, $infoCount);
            } else {
                $check = license_check_asset($row);
                if (!$check['ok']) {
                    $row['status']        = 'blocked';
                    $row['reject_reason'] = $check['code'];
                    $blocked++;
                    crawler_log($jobId, 'warn', (string)$check['code'], "许可校验未通过 {$sid}", ['missing' => $check['missing']], false, $infoCount);
                } else {
                    $row['status'] = 'license_checked';
                    $accepted++;
                }
            }

            // 质量分：0–5，发布门槛 3.0（口径见 crawler/quality.php）
            $row['quality_score'] = crawler_quality_score($row + [
                'source_tier' => (int)($source['tier'] ?? 2),
            ]);

            $assetId = crawler_insert_asset($row);
            if ($assetId > 0 && !empty($row['tags']) && is_array($row['tags'])) {
                crawler_attach_tags($assetId, $row['tags']);
            }
            if ($assetId > 0) {
                // 题材归类与普通标签独立：即使没有普通标签，也要写入唯一题材（兜底 other）
                try {
                    $topic = asset_topic_infer(
                        ['title' => (string)($row['title'] ?? '')],
                        is_array($row['tags'] ?? null) ? $row['tags'] : []
                    );
                    asset_topic_assign(db(), $assetId, $topic);
                } catch (Throwable $e) {
                    error_log('[crawler] 写题材失败（asset ' . $assetId . '）：' . $e->getMessage());
                }
            }
            if ($assetId > 0 && !empty($row['files']) && is_array($row['files'])) {
                crawler_attach_files($assetId, $row['files']);
            }
            if ($assetId === 0) {
                // 预检后被并发插入，按已存在处理，不计 accepted
                crawler_log($jobId, 'info', 'skip_race', "唯一键冲突，跳过 {$sid}", null, false, $infoCount);
            }
        } catch (Throwable $e) {
            $failed++;
            crawler_log($jobId, 'error', 'item_failed', "处理失败 {$sid}：" . $e->getMessage(), null, false, $infoCount);
        }

        // 断点写回
        if ($fetched % CRAWLER_CURSOR_EVERY === 0) {
            db()->prepare('UPDATE ingest_jobs SET `cursor` = ?, `fetched` = ?, `accepted` = ?, `blocked` = ?, `failed` = ? WHERE `id` = ?')
                ->execute([$lastCursor, $fetched, $accepted, $blocked, $failed, $jobId]);
            db()->prepare('UPDATE sources SET `last_cursor` = ? WHERE `id` = ?')
                ->execute([$lastCursor, $sourceId]);
        }
    }

    /* ---------- 6. 收尾：job 统计 + 源健康 ---------- */
    $allFailed = ($failed > 0 && $accepted === 0);
    $jobStatus = $allFailed ? 'failed' : 'done';

    db()->prepare('UPDATE ingest_jobs SET `fetched`=?, `accepted`=?, `blocked`=?, `failed`=?, `status`=?, `cursor`=?, `ended_at`=NOW() WHERE `id`=?')
        ->execute([$fetched, $accepted, $blocked, $failed, $jobStatus, $lastCursor, $jobId]);

    // 整轮无成功且有条目失败 → 视为该源本轮不可用，fail_streak +1；成功则清零
    if ($allFailed) {
        db()->prepare('UPDATE sources SET `fail_streak` = `fail_streak` + 1, `last_run_at` = NOW(), `last_cursor` = ? WHERE `id` = ?')
            ->execute([$lastCursor, $sourceId]);
        $streak = (int)db()->query('SELECT `fail_streak` FROM sources WHERE `id` = ' . $sourceId)->fetchColumn();
        if ($streak >= 3) {
            db()->prepare('UPDATE sources SET `enabled` = 0 WHERE `id` = ?')->execute([$sourceId]);
            crawler_log($jobId, 'error', 'source_auto_disabled', "连续失败 {$streak} 轮，已自动停用该源", null, false, $infoCount);
        }
    } else {
        db()->prepare('UPDATE sources SET `fail_streak` = 0, `last_run_at` = NOW(), `last_cursor` = ? WHERE `id` = ?')
            ->execute([$lastCursor, $sourceId]);
    }

    crawler_log($jobId, 'info', 'run_end', "fetched={$fetched} accepted={$accepted} blocked={$blocked} failed={$failed}", null, false, $infoCount);

    $code = 0;
    if ($allFailed) $code = 2;
    elseif ($failed > 0) $code = 1;

    crawler_out([
        'source'     => $sourceCode,
        'mode'       => $mode,
        'fetched'    => $fetched,
        'accepted'   => $accepted,
        'blocked'    => $blocked,
        'failed'     => $failed,
        'duration_s' => (int)round(microtime(true) - $startedAt),
        'job_id'     => $jobId,
    ], $code);

} catch (Throwable $e) {
    crawler_out([
        'error'   => 'fatal',
        'message' => $e->getMessage(),
        'at'      => basename($e->getFile()) . ':' . $e->getLine(),
    ], 2);
}
