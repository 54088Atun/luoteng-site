<?php
/**
 * api/export_pack.php —— 素材打包导出（ZIP + 授权清单）（W6）
 *
 * POST { asset_ids: [1,2,3] }
 *
 * 门禁与额度（口径见 tasks/2026-11-14-w6-export-quota.md）：
 * - 未登录 401；邮箱未验证 403 email_unverified；CSRF 缺失 403 csrf
 * - 免费档：1 包/自然日、单包 ≤ 6 张、展示档（本地 preview/thumb/original，
 *   缺失时取来源展示图）、仅 tier=0 许可
 * - 超张数 422 too_many_items；许可不允许 422 license_not_exportable
 * - 超体积 413 pack_too_large；当日超额 429 quota_exceeded（带 retry_after）
 * - 距上次导出不足 min_interval 秒 429 too_frequent
 *
 * 清单给三份：licenses.pdf（GD 渲染，可直接交付）、licenses.html（浏览器可打印）、
 * licenses.txt（可复制检索）；PDF 生成失败时自动降级为后两份，不阻断导出。
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/export_lib.php';

/** 远端展示图下载（仅 http/https，限时限额；失败返回 false 由调用方跳过） */
function export_fetch_remote(string $url, string $dest, int $maxBytes, int $timeout): bool
{
    if (!preg_match('#^https?://#i', $url)) return false;
    $fp = @fopen($dest, 'wb');
    if (!$fp) return false;

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_FILE            => $fp,
        CURLOPT_FOLLOWLOCATION  => true,
        CURLOPT_MAXREDIRS       => 2,
        CURLOPT_CONNECTTIMEOUT  => 4,
        CURLOPT_TIMEOUT         => $timeout,
        CURLOPT_FAILONERROR     => true,
        CURLOPT_PROTOCOLS       => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_USERAGENT       => 'LutoShare/1.0 (+https://luoteng.top)',
        CURLOPT_SSL_VERIFYPEER  => true,
        CURLOPT_NOPROGRESS      => false,
        CURLOPT_PROGRESSFUNCTION => static function ($res, $dlTotal, $dlNow) use ($maxBytes) {
            return $dlNow > $maxBytes ? 1 : 0; // 超限中断，避免大文件打满临时盘
        },
    ]);
    $ok   = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    fclose($fp);

    $size = (int)@filesize($dest);
    return $ok !== false && $code >= 200 && $code < 300 && $size > 0 && $size <= $maxBytes;
}

/** 从 URL 猜扩展名（无扩展名时按 jpg 处理，来源展示图基本都是图片） */
function export_ext_from_url(string $url): string
{
    $path = (string)parse_url($url, PHP_URL_PATH);
    $ext  = strtolower((string)pathinfo($path, PATHINFO_EXTENSION));
    return in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'], true) ? $ext : 'jpg';
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_out(['ok' => false, 'code' => 'method_not_allowed', 'msg' => '仅支持 POST'], 405);
}

$pdo = db();
$uid = (int)($_SESSION['user_id'] ?? 0);
if ($uid <= 0) {
    json_out(['ok' => false, 'code' => 'login_required', 'msg' => '请先登录后再导出'], 401);
}

// 邮箱验证门禁：老库未加列时跳过，避免误伤（与 require_verified_email 的灰度开关一致）
if (users_has_email_verified() && !current_user_email_verified()) {
    json_out(['ok' => false, 'code' => 'email_unverified', 'msg' => '请先完成邮箱验证后再导出'], 403);
}

verify_csrf();

$body = get_post();
$rawIds = $body['asset_ids'] ?? [];
if (is_string($rawIds)) {
    $rawIds = explode(',', $rawIds);
}
if (!is_array($rawIds)) {
    json_out(['ok' => false, 'code' => 'invalid_items', 'msg' => '素材参数格式不正确'], 422);
}

$ids = [];
foreach ($rawIds as $raw) {
    $id = (int)$raw;
    if ($id > 0 && !in_array($id, $ids, true)) $ids[] = $id;
}

$plan  = export_plan_for_user($pdo, $uid);
$quota = export_quota_for($pdo, $plan);
$unlimited = !empty($quota['unlimited']);

if (!$ids) {
    json_out(['ok' => false, 'code' => 'no_items', 'msg' => '请至少选择 1 件素材'], 422);
}
if (count($ids) > (int)$quota['items_per_pack']) {
    json_out([
        'ok'    => false,
        'code'  => 'too_many_items',
        'msg'   => '单次最多打包 ' . (int)$quota['items_per_pack'] . ' 件素材',
        'limit' => (int)$quota['items_per_pack'],
    ], 422);
}

// 频率与日额度：按用户而非 IP，避免同一出口下的多人互相误伤
// 管理员永久豁免、限免用户在有效期内同样不限包数，只保留一个很小的防连点间隔
$lastTs = export_pack_last_ts($pdo, $uid);
$interval = (int)$quota['min_interval'];
if ($lastTs > 0 && (time() - $lastTs) < $interval) {
    json_out([
        'ok'          => false,
        'code'        => 'too_frequent',
        'msg'         => '操作太频繁，请稍后再试',
        'retry_after' => max(1, $interval - (time() - $lastTs)),
    ], 429);
}

if (!$unlimited) {
    $used = export_pack_day_count($pdo, $uid);
    if ($used >= (int)$quota['packs_per_day']) {
        json_out([
            'ok'          => false,
            'code'        => 'quota_exceeded',
            'msg'         => '今日导出额度 ' . (int)$quota['packs_per_day'] . ' 个包已用完，明天 00:00 重置',
            'retry_after' => export_retry_after(),
            'limit'       => (int)$quota['packs_per_day'],
            'used'        => $used,
        ], 429);
    }
}

$placeholders = implode(',', array_fill(0, count($ids), '?'));
$stmt = $pdo->prepare(
    "SELECT a.id, a.title, a.author, a.kind, a.source_url, a.license_url, a.mime,
            a.thumb_path, a.original_url,
            s.name AS source_name, s.code AS source_code,
            l.code AS license_code, l.name AS license_name, l.tier, l.commercial_ok,
            l.attribution_required
     FROM assets a
     JOIN sources s ON s.id = a.source_id
     JOIN licenses l ON l.code = a.license_code
     WHERE a.id IN ($placeholders) AND a.status IN ('license_checked','published')"
);
$stmt->execute($ids);
$rows = $stmt->fetchAll();

if (count($rows) !== count($ids)) {
    $found = array_map(static fn($r) => (int)$r['id'], $rows);
    $missing = array_values(array_diff($ids, $found));
    json_out([
        'ok'      => false,
        'code'    => 'asset_unavailable',
        'msg'     => '部分素材不存在或未公开，请刷新后重试',
        'missing' => $missing,
    ], 422);
}

// 许可先判：不合格的素材不进入下载环节
foreach ($rows as $row) {
    if (!export_license_exportable($row)) {
        json_out([
            'ok'       => false,
            'code'     => 'license_not_exportable',
            'msg'      => '该许可不允许站内打包导出：' . (string)($row['license_name'] ?? $row['license_code'] ?? '未知许可'),
            'asset_id' => (int)$row['id'],
        ], 422);
    }
}

// 取本地文件（同一素材多档时按 preview → thumb → original 取第一个真实存在的）
$stmt = $pdo->prepare(
    "SELECT asset_id, variant, path FROM asset_files
     WHERE asset_id IN ($placeholders)
     ORDER BY FIELD(variant, 'preview', 'thumb', 'original'), width DESC"
);
$stmt->execute($ids);
$localFiles = [];
foreach ($stmt->fetchAll() as $f) {
    $aid = (int)$f['asset_id'];
    $localFiles[$aid][] = $f;
}

$root     = dirname(__DIR__);
$tmpFiles = [];   // 远端下载的临时文件，收尾或异常时统一清理
$filled   = 0;

foreach ($rows as &$row) {
    $aid = (int)$row['id'];
    $row['pack_file']  = '';
    $row['file_abs']   = '';
    $row['file_ext']   = '';
    $row['file_bytes'] = 0;

    foreach ($localFiles[$aid] ?? [] as $f) {
        $abs = $root . '/' . ltrim((string)$f['path'], '/');
        if (is_file($abs)) {
            $row['file_abs']   = $abs;
            $row['file_ext']   = pathinfo($abs, PATHINFO_EXTENSION) ?: 'bin';
            $row['file_bytes'] = (int)filesize($abs);
            break;
        }
    }
    if ($row['file_abs'] !== '') {
        $filled++;
        continue;
    }

    // 库里没有落盘文件时，取来源展示图（Cleveland / Poly Haven 可直连；Met 图床常被重置则跳过）
    foreach ([$row['thumb_path'] ?? '', $row['original_url'] ?? ''] as $url) {
        $url = trim((string)$url);
        if ($url === '') continue;
        $tmpImg = tempnam(sys_get_temp_dir(), 'ltoimg_');
        if (export_fetch_remote($url, $tmpImg, 8 * 1024 * 1024, 6)) {
            $row['file_abs']   = $tmpImg;
            $row['file_ext']   = export_ext_from_url($url);
            $row['file_bytes'] = (int)filesize($tmpImg);
            $tmpFiles[]        = $tmpImg;
            $filled++;
            break;
        }
        @unlink($tmpImg);
    }
}
unset($row);

if ($filled === 0) {
    json_out([
        'ok'    => false,
        'code'  => 'remote_unavailable',
        'msg'   => '所选素材暂无可下载文件，请改选其他素材',
        'count' => count($rows),
    ], 502);
}

$invalid = export_validate_pack($rows, $quota);
if ($invalid !== null) {
    foreach ($tmpFiles as $f) @unlink($f);
    json_out($invalid['body'], $invalid['status']);
}

$generatedAt = date('Y-m-d H:i:s');
$tmp = tempnam(sys_get_temp_dir(), 'ltoexp_');
$zip = new ZipArchive();
if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
    @unlink($tmp);
    foreach ($tmpFiles as $f) @unlink($f);
    safe_error('export_pack: 无法创建 ZIP 临时文件', '打包服务暂时不可用，请稍后重试');
}

foreach ($rows as &$row) {
    if ($row['file_abs'] === '') continue; // 来源仅外链且取不到图：清单里注明，不塞空文件
    $name = export_safe_filename((string)$row['title'], (int)$row['id'], (string)$row['file_ext']);
    $row['pack_file'] = 'assets/' . $name;
    $zip->addFile((string)$row['file_abs'], $row['pack_file']);
}
unset($row);

$zip->addFromString('licenses.html', export_manifest_html($rows, $generatedAt, $plan));
$zip->addFromString('licenses.txt', export_manifest_text($rows, $generatedAt, $plan));

// PDF 版清单：GD 或中文字体缺失时返回 null，此时保留 HTML/TXT 两份不阻断导出
$pdfManifest = export_manifest_pdf($rows, $generatedAt, $plan);
if ($pdfManifest !== null) {
    $zip->addFromString('licenses.pdf', $pdfManifest);
}

$zip->close();

$zipBytes = (int)@filesize($tmp);
if ($zipBytes <= 0) {
    @unlink($tmp);
    safe_error('export_pack: ZIP 生成结果为空', '打包失败，请稍后重试');
}

$stmt = $pdo->prepare(
    "INSERT INTO export_packs (user_id, plan, item_count, bytes, status) VALUES (?, ?, ?, ?, 'done')"
);
$stmt->execute([$uid, $plan, count($rows), $zipBytes]);

$filename = 'luto-assets-' . date('Ymd-His') . '.zip';
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . $zipBytes);
header('Cache-Control: no-store');
readfile($tmp);
@unlink($tmp);
foreach ($tmpFiles as $f) @unlink($f);
exit;
