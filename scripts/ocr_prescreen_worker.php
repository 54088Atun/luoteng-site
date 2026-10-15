<?php
/**
 * 投稿图片预筛（P2-2）· OCR 异步回填 worker（仅 CLI 运行）
 *
 * 为什么必须是 CLI worker
 *   web 请求（php-fpm）的 disable_functions 已禁用 exec/system/proc_open 系列，
 *   请求内**无法**调用 tesseract。因此链路拆成两段：
 *     ① web 端同步写本地预筛结果（哈希黑名单 + 内嵌文本），ocr.status = 'pending'；
 *     ② 本脚本（CLI + cron）异步识别图片文字，回填 ocr / 重新合并判定。
 *   这样即使 OCR 从未运行过，审核端也只是「未回填」提示，不影响任何投稿流程。
 *
 * 本脚本做什么
 *   - 找出「有图且 ocr 仍为 pending」的投稿；
 *   - 用 GD 把图统一转成 PNG（顺带放大过小的图，提升识别率），再交给 tesseract；
 *   - 识别文本与站内敏感词表比对，把命中词写进 ai_result.image_prescreen.ocr；
 *   - 重新调用 image_prescreen_verdict() 合并判定；
 *   - 顺带清理历史记录里残留的**自引用线索行**（投稿自己的驳回记录被重扫成「历史
 *     违规图命中」，旧版 merge 会把它当新线索留下）；这类记录已不是 pending，
 *     只剔线索、不重跑 OCR。
 *
 * 安全约束
 *   - **只增加线索，绝不降低既有风险结论**：若上次扫描已有命中而本次复扫没命中
 *     （图被替换/删除），保留原线索并标注，不静默降级为 normal。
 *     唯一例外是「自引用线索」——它只是本投稿自己的驳回记录被重扫，不是新证据，
 *     留着会让人误以为又发现了另一张违规图，故剔除（该图的驳回历史另有 note 说明）。
 *   - 默认**预览模式**，加 --apply 才写库；
 *   - 单实例锁，避免 cron 重叠；
 *   - 只处理 uploads/images/ 下白名单命名的图片（复用库里的路径校验）；
 *   - 落库只存识别文本摘要（IMG_PRESCREEN_OCR_SAVE 字符），不存全文。
 *
 * 依赖：tesseract-ocr（建议同时装中文包）
 *   apt-get install -y tesseract-ocr tesseract-ocr-chi-sim
 *
 * 用法：
 *   php scripts/ocr_prescreen_worker.php --selftest      # 纯逻辑自测，不连库
 *   php scripts/ocr_prescreen_worker.php                 # 预览：只列出待处理项
 *   php scripts/ocr_prescreen_worker.php --apply         # 实际识别并回填
 *   php scripts/ocr_prescreen_worker.php --apply --limit=50 --days=60 --verbose
 *
 * 建议 cron（每 10 分钟）：
 *   *\/10 * * * * /www/server/php/82/bin/php /www/wwwroot/<站点>/scripts/ocr_prescreen_worker.php --apply >/dev/null 2>&1
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("仅允许 CLI 执行\n");
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../api/image_prescreen_lib.php';

/* ================= 参数 ================= */

function ocr_worker_opt(string $name, ?string $default = null): ?string {
    foreach ($GLOBALS['argv'] as $a) {
        if (str_starts_with($a, '--' . $name . '=')) {
            return substr($a, strlen($name) + 3);
        }
    }
    return in_array('--' . $name, $GLOBALS['argv'], true) ? '' : $default;
}

$APPLY   = in_array('--apply', $argv, true);
$VERBOSE = in_array('--verbose', $argv, true) || in_array('-v', $argv, true);
$LIMIT   = max(1, (int)(ocr_worker_opt('limit', '20') ?: 20));
$DAYS    = max(1, (int)(ocr_worker_opt('days', '30') ?: 30));
$TIMEOUT = max(5, (int)(ocr_worker_opt('timeout', '25') ?: 25));
$LANGS   = (string)(ocr_worker_opt('langs', '') ?? '');

function ocr_worker_out(string $s = ''): void { echo $s, "\n"; }

/* ================= 1. 纯逻辑（可自测） ================= */

/**
 * 线索去重键。
 *
 * 为什么不能直接用 detail 原文：黑名单线索的 detail 里带相似度百分比
 * （「相似度约 96%」），同一张图两次复扫的数值必然不同，直接比对会把
 * **同一条线索算成两条**，审核端看起来像「问题变多了」。
 * 另外被保留的旧线索会追加「（来自上次扫描，本次未复现）」后缀，也要剥掉，
 * 否则重复合并会不断堆叠。数字与后缀都不参与身份判定。
 */
function ocr_worker_hit_key(array $h): string {
    $detail = (string)($h['detail'] ?? '');
    $detail = str_replace('（来自上次扫描，本次未复现）', '', $detail);
    $detail = (string)(preg_replace('/\d+(?:\.\d+)?%?/u', '#', $detail) ?? $detail);
    return (string)($h['source'] ?? '') . '|' . (string)($h['file'] ?? '') . '|' . $detail;
}

/**
 * 一条「历史命中线索」是否属于**本投稿自己的收录条目**（自引用）。
 *
 * 为什么需要它：投稿被人工驳回时，其图片指纹会连同 submission_id 一起写进黑名单；
 * 旧版本的 merge 只看「本次是否复现」，于是把自己条目产生的那条线索当成历史线索
 * 保留下来，界面上出现「与历史违规图片 <本投稿自己的图> 相似度约 100%（来自上次
 * 扫描，本次未复现）」——读起来像是又发现了另一张违规图，实为自引用。
 *
 * 判别依据：线索行的 detail 由 image_prescreen_verdict() 生成，格式固定为
 * 「与历史违规图片 <匹配到的黑名单文件名> 相似度约 N%…」，因此用本投稿自己的
 * 黑名单文件名去比对 detail 即可。**不能拿 $h['file'] 比**——那是投稿自己的图名，
 * 人人都有，会把别人的线索也误判成自引用。
 *
 * @param array $selfFiles 本投稿自己的黑名单文件名集合（值为 true）
 */
function ocr_worker_hit_is_self_ref(array $h, array $selfFiles): bool {
    if ($selfFiles === [] || (string)($h['source'] ?? '') !== 'blocklist') return false;
    $detail = (string)($h['detail'] ?? '');
    if ($detail === '') return false;
    foreach (array_keys($selfFiles) as $f) {
        if ($f !== '' && strpos($detail, $f) !== false) return true;
    }
    return false;
}

/**
 * 合并「本次复扫结果」与「上次已存结果」。
 *
 * 关键语义：**不降级**。审核辅助工具最危险的失效方式是悄悄把风险标记拿掉
 * （图被换掉、或黑名单被清空后再跑一次），审核员看到「正常」就放松了。
 * 因此上次命中的线索若本次未复现，仍然保留并显式标注来源。
 *
 * 唯一的例外是**自引用线索**（见 ocr_worker_hit_is_self_ref）：它不是「证据」，
 * 只是投稿自己的驳回记录被重扫了一遍，留着只会误导审核员，故直接剔除；
 * 相关信息仍由扫描阶段的 note（「该图曾因 X 被驳回」）如实保留。
 *
 * @param array      $fresh     本次 image_prescreen_verdict() 的结果
 * @param array|null $prev      上次落库的 image_prescreen（无则 null）
 * @param array      $selfFiles 本投稿自己的黑名单文件名集合（用于剔自引用，空数组=不剔）
 */
function ocr_worker_merge(array $fresh, ?array $prev, array $selfFiles = []): array {
    if ($prev === null || !is_array($prev)) return $fresh;

    $seen = [];
    foreach ((array)($fresh['hits'] ?? []) as $h) {
        $seen[ocr_worker_hit_key($h)] = true;
    }

    $kept = [];
    foreach ((array)($prev['hits'] ?? []) as $h) {
        if (isset($seen[ocr_worker_hit_key($h)])) continue;
        if (ocr_worker_hit_is_self_ref((array)$h, $selfFiles)) continue;
        $kept[] = [
            'source' => (string)($h['source'] ?? 'prev'),
            'file'   => (string)($h['file'] ?? ''),
            // 先剥掉可能已存在的后缀，避免多次回填后堆成「（来自上次扫描）（）（…」
            'detail' => str_replace('（来自上次扫描，本次未复现）', '', (string)($h['detail'] ?? ''))
                . '（来自上次扫描，本次未复现）',
        ];
    }

    if ($kept === []) return $fresh;

    $fresh['hits'] = array_values(array_merge((array)($fresh['hits'] ?? []), $kept));
    if (($fresh['verdict'] ?? '') !== 'suspicious') {
        // 复现不了的旧线索只能给到 low：它可能是历史误报，也可能图已被替换，
        // 都不足以断言「与历史违规图高度相似」。
        $fresh['verdict'] = 'suspicious';
        $fresh['level']   = 'low';
        // summary 必须同步改写：image_prescreen_verdict() 在「本次无命中」时给的是
        // 「正常：未发现可疑特征」，原样留着会让界面出现「可疑」配「正常」的自相矛盾
        // （2026-10-15：排除黑名单自匹配后，这条路径在投稿 #14 上被真实触发）。
        $fresh['summary'] = '可疑：保留了上次扫描的线索但本次未复现（' . count($kept) . ' 项），请以人工看图为准';
    }
    $fresh['notes'] = array_values(array_unique(array_merge(
        (array)($fresh['notes'] ?? []),
        ['保留了上次扫描的命中线索：本次复扫未再命中，请人工确认图片是否已被替换。']
    )));
    return $fresh;
}

/** 组装写入 ai_result.image_prescreen.ocr 的结构 */
function ocr_worker_ocr_block(string $status, array $hits, array $notes, string $text, string $engine): array {
    $text = trim($text);
    return [
        'status'  => $status,                                                    // done | failed | skipped
        'engine'  => $engine,
        'hits'    => array_values(array_unique($hits)),
        'notes'   => array_values(array_unique($notes)),
        'chars'   => mb_strlen($text),
        'summary' => mb_strlen($text) > IMG_PRESCREEN_OCR_SAVE
            ? mb_substr($text, 0, IMG_PRESCREEN_OCR_SAVE)
            : $text,                                                             // 只存摘要，不落全文
        'ran_at'  => date('Y-m-d H:i:s'),
    ];
}

/* ================= 2. tesseract 调用 ================= */

function ocr_worker_tesseract_bin(): string {
    foreach (['/usr/bin/tesseract', '/usr/local/bin/tesseract'] as $p) {
        if (is_file($p) && is_executable($p)) return $p;
    }
    $found = trim((string)@shell_exec('command -v tesseract 2>/dev/null'));
    return $found !== '' ? $found : '';
}

function ocr_worker_langs(string $bin): array {
    $raw = (string)@shell_exec(escapeshellarg($bin) . ' --list-langs 2>/dev/null');
    $out = [];
    foreach (preg_split('/\R/', $raw) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || stripos($line, 'List of available') !== false) continue;
        $out[] = $line;
    }
    return $out;
}

/** 选择语言包：优先中英混排，缺中文包时退回英文并如实记录 */
function ocr_worker_pick_langs(array $available, string $forced): array {
    if ($forced !== '') {
        return ['arg' => $forced, 'note' => ''];
    }
    $has = static fn(string $l): bool => in_array($l, $available, true);
    if ($has('chi_sim') && $has('eng')) return ['arg' => 'chi_sim+eng', 'note' => ''];
    if ($has('chi_sim'))              return ['arg' => 'chi_sim', 'note' => '未安装英文语言包，仅识别中文'];
    if ($has('eng'))                  return ['arg' => 'eng', 'note' => '未安装中文语言包（tesseract-ocr-chi-sim），中文违禁词可能漏检'];
    return ['arg' => '', 'note' => 'tesseract 无可用语言包'];
}

/**
 * 统一转 PNG 再识别。
 * 直接喂原图的风险：tesseract 依赖 Leptonica，对 GIF / WebP / 异常 JPEG
 * 可能直接报错或静默返回空；GD 重编码可吃掉这些差异，并能放大过小的图。
 */
function ocr_worker_prepare_png(string $path, string $tmpDir): ?string {
    if (!function_exists('imagecreatefromstring')) return null;
    $bytes = @file_get_contents($path);
    if ($bytes === false || $bytes === '' || strlen($bytes) > IMG_PRESCREEN_MAX_BYTES) return null;
    $img = @imagecreatefromstring($bytes);
    if (!$img) return null;

    $w = imagesx($img);
    $h = imagesy($img);
    if ($w < 1 || $h < 1) { imagedestroy($img); return null; }

    // 长边目标区间 [1000, 2200]；放大倍数上限 4×：过小的缩略图本身就没有可读文字，
    // 再往上放大只是变糊，白白拖慢识别；过大则缩小以控制单张耗时。
    $long = max($w, $h);
    $scale = 1.0;
    if ($long < 1000)     $scale = min(4.0, 1000 / $long);
    elseif ($long > 2200) $scale = 2200 / $long;

    $dst = $img;
    if (abs($scale - 1.0) > 0.01) {
        $nw = max(1, (int)round($w * $scale));
        $nh = max(1, (int)round($h * $scale));
        $resized = @imagescale($img, $nw, $nh, IMG_BICUBIC);
        if ($resized) { $dst = $resized; imagedestroy($img); }
    }

    $out = rtrim($tmpDir, '/') . '/' . md5($path . microtime(true)) . '.png';
    $okSave = @imagepng($dst, $out, 6);
    imagedestroy($dst);
    if (!$okSave || !is_file($out)) { @unlink($out); return null; }
    return $out;
}

/**
 * 运行 tesseract（proc_open 传数组，不经过 shell），带墙钟超时。
 * @return array{ok:bool, text:string, error:string}
 */
function ocr_worker_run(string $bin, string $png, string $langs, int $timeoutSec): array {
    $cmd = [$bin, $png, 'stdout', '--dpi', '300'];
    if ($langs !== '') { $cmd[] = '-l'; $cmd[] = $langs; }

    $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = @proc_open($cmd, $descriptors, $pipes);
    if (!is_resource($proc)) {
        return ['ok' => false, 'text' => '', 'error' => 'proc_open 失败'];
    }
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);

    $out = '';
    $err = '';
    $exitCode = null;
    $deadline = microtime(true) + $timeoutSec;
    while (true) {
        $out .= (string)stream_get_contents($pipes[1]);
        $err .= (string)stream_get_contents($pipes[2]);
        $status = proc_get_status($proc);
        if (!$status['running']) {
            // 退出码必须在这里取。进程结束后 proc_get_status() 已经回收了子进程，
            // 之后 proc_close() 只会拿到 -1；旧实现拿 -1 当「非 0」判失败，
            // 于是把「这张图本来就没有机器可读文字」误判成「识别失败」（2026-10-15 修正）。
            $exitCode = (isset($status['exitcode']) && is_int($status['exitcode']) && $status['exitcode'] >= 0)
                ? $status['exitcode'] : null;
            break;
        }
        if (microtime(true) > $deadline) {
            proc_terminate($proc, 9);
            while (proc_get_status($proc)['running']) { usleep(20000); }
            $out .= (string)stream_get_contents($pipes[1]);
            fclose($pipes[1]); fclose($pipes[2]);
            proc_close($proc);
            return ['ok' => false, 'text' => '', 'error' => '识别超时 ' . $timeoutSec . 's'];
        }
        usleep(50000);
        if (strlen($out) > 4 * IMG_PRESCREEN_OCR_MAX) { // 异常长输出保护
            proc_terminate($proc, 9);
            break;
        }
    }
    fclose($pipes[1]);
    fclose($pipes[2]);
    $closeCode = proc_close($proc); // 兜底，通常为 -1（原因见上）

    $text   = trim(preg_replace('/[ \t]+/u', ' ', $out) ?? $out);
    $errTxt = trim($err);
    $real   = $exitCode ?? ($closeCode >= 0 ? $closeCode : null);

    // 判定口径：有文字即成功；没文字时只有「有明确错误证据」才算失败。
    // 「退出码 0、stderr 干净、就是没文字」= 这张图确实没有机器可读文字，属正常结果，不该报失败。
    if ($text === '' && (($real !== null && $real !== 0) || $errTxt !== '')) {
        return ['ok' => false, 'text' => '', 'error' => $errTxt !== '' ? $errTxt : ('tesseract 退出码 ' . (string)$real)];
    }
    if (mb_strlen($text) > IMG_PRESCREEN_OCR_MAX) $text = mb_substr($text, 0, IMG_PRESCREEN_OCR_MAX);
    return ['ok' => true, 'text' => $text, 'error' => ''];
}

/* ================= 3. 自测（不连库） ================= */

if (isset($argv) && in_array('--selftest', $argv, true)) {
    $pass = 0; $fail = 0; $fails = [];
    $check = function (bool $cond, string $label, string $detail = '') use (&$pass, &$fail, &$fails) {
        if ($cond) { $pass++; ocr_worker_out('  PASS  ' . $label); return; }
        $fail++; $fails[] = $label . ($detail !== '' ? ' :: ' . $detail : '');
        ocr_worker_out('  FAIL  ' . $label . ($detail !== '' ? '  → ' . $detail : ''));
    };

    ocr_worker_out('S. OCR worker 纯逻辑自测');
    $baseLocal = ['files' => 1, 'hashes' => ['a.png' => '0f1e2d3c4b5a6978'], 'hash_hits' => [], 'meta_hits' => [], 'unreadable' => [], 'notes' => [], 'scanned_at' => date('Y-m-d H:i:s')];

    // S1 无历史结果时原样返回，不伪造线索
    $fresh = image_prescreen_verdict($baseLocal, null);
    $m = ocr_worker_merge($fresh, null);
    $check($m['verdict'] === 'normal' && $m['hits'] === [], 'S1 无历史结果 → 原样返回（不凭空造线索）');

    // S2 旧线索本次未复现 → 不降级
    $prev = ['verdict' => 'suspicious', 'level' => 'high', 'hits' => [['source' => 'blocklist', 'file' => 'a.png', 'detail' => '与历史违规图片 sub_bad.png 相似度约 92%']], 'notes' => []];
    $m2 = ocr_worker_merge(image_prescreen_verdict($baseLocal, null), $prev);
    $check($m2['verdict'] === 'suspicious', 'S2a 旧线索未复现 → 仍为可疑（不静默降级）');
    $check(($m2['hits'][0]['detail'] ?? '') !== '' && str_contains($m2['hits'][0]['detail'], '本次未复现'), 'S2b 保留线索并标注来源');
    $check($m2['level'] === 'low', 'S2c 不可复现的旧线索降为 low（不冒充 high）');
    $check(count($m2['notes']) >= 1 && str_contains(implode(' ', $m2['notes']), '请人工确认'), 'S2d 追加人工确认提示');
    $check(str_contains((string)($m2['summary'] ?? ''), '可疑') && !str_contains((string)($m2['summary'] ?? ''), '正常'),
        'S2f 降级时 summary 同步改写（避免「可疑」配「正常」自相矛盾）', (string)($m2['summary'] ?? ''));
    $m2b = ocr_worker_merge(image_prescreen_verdict($baseLocal, null), $m2);
    $check(substr_count((string)($m2b['hits'][0]['detail'] ?? ''), '本次未复现') === 1,
        'S2e 多次回填不叠加「未复现」后缀', 'detail=' . ($m2b['hits'][0]['detail'] ?? ''));

    // S3 旧线索本次仍命中 → 不重复
    // 注意 prev 里存的是 92%、本次复扫算出 96%：百分比每次都不同，
    // 若拿 detail 原文当身份，同一条线索会被算成两条。
    $hitLocal = $baseLocal;
    $hitLocal['hash_hits'] = [['file' => 'a.png', 'match' => 'sub_bad.png', 'distance' => 2]];
    $m3 = ocr_worker_merge(image_prescreen_verdict($hitLocal, null), $prev);
    $check(count($m3['hits']) === 1, 'S3 同类线索不重复计入（相似度百分比不算身份）', 'hits=' . count($m3['hits']));
    $check($m3['level'] === 'high', 'S3b 本次仍命中 → 保持 high');
    $m3b = ocr_worker_merge($m3, $prev);
    $check(count($m3b['hits']) === 1, 'S3c 重复合并不堆叠（幂等）', 'hits=' . count($m3b['hits']));

    // S9 自引用线索行剔除（2026-10-15）
    // 旧版 merge 把自己黑名单条目产生的那条线索当历史线索保留，界面上出现
    // 「与历史违规图片 <自己的图> 相似度约 100%（来自上次扫描，本次未复现）」——
    // 读起来像又发现了另一张违规图。判别用 detail 里内嵌的匹配文件名。
    $selfPrev = ['verdict' => 'suspicious', 'level' => 'low', 'notes' => [], 'hits' => [
        ['source' => 'blocklist', 'file' => 'sub_14_mine.png', 'detail' => '与历史违规图片 sub_14_mine.png 相似度约 100%'],
    ]];
    $m6 = ocr_worker_merge(image_prescreen_verdict($baseLocal, null), $selfPrev, ['sub_14_mine.png' => true]);
    $check($m6['hits'] === [], 'S9a 自引用线索行被剔除（不再出现在 hits 里）', 'hits=' . count((array)$m6['hits']));
    $check($m6['verdict'] === 'normal', 'S9b 剔除后按本次复扫结论走（不残留「可疑」）', (string)$m6['verdict']);
    $check(!str_contains(implode(' ', (array)($m6['notes'] ?? [])), '保留了上次扫描'),
        'S9c 不追加「保留了上次线索」提示（已无保留项）', implode(' | ', (array)($m6['notes'] ?? [])));

    // S9d 别人的条目必须继续保留：detail 里是他人文件名，与本投稿自己的名单不匹配
    $otherPrev = ['verdict' => 'suspicious', 'level' => 'high', 'notes' => [], 'hits' => [
        ['source' => 'blocklist', 'file' => 'sub_14_mine.png', 'detail' => '与历史违规图片 sub_9_other.png 相似度约 96%（收录原因：冒充他人）'],
    ]];
    $m6d = ocr_worker_merge(image_prescreen_verdict($baseLocal, null), $otherPrev, ['sub_14_mine.png' => true]);
    $check(count((array)$m6d['hits']) === 1 && $m6d['verdict'] === 'suspicious',
        'S9d 非自引用的旧线索仍保留（不误伤他人命中）', 'hits=' . count((array)$m6d['hits']));

    // S9e 未传 selfFiles（默认空数组）→ 保持旧行为，避免影响其他调用方
    $m6e = ocr_worker_merge(image_prescreen_verdict($baseLocal, null), $selfPrev);
    $check(count((array)$m6e['hits']) === 1, 'S9e 未传 selfFiles → 保持原行为（向后兼容）', 'hits=' . count((array)$m6e['hits']));

    // S4 OCR 命中词进入判定（low + ocr 来源）
    $ocrHit = ocr_worker_ocr_block('done', ['色情', '赌博'], [], '这是一段文字 色情 赌博', 'tesseract 5.3.4 (chi_sim+eng)');
    $m4 = image_prescreen_verdict($baseLocal, $ocrHit);
    $ocrSrc = false;
    foreach ($m4['hits'] as $h) { if (($h['source'] ?? '') === 'ocr') $ocrSrc = true; }
    $check($m4['verdict'] === 'suspicious' && $ocrSrc, 'S4 OCR 命中违禁词 → 可疑（source=ocr）');
    $check($m4['level'] === 'low', 'S4b OCR 线索为 low');
    $check(($m4['ocr']['status'] ?? '') === 'done' && ($m4['ocr']['chars'] ?? 0) > 0, 'S4c ocr 块状态与字数被保留');
    $check(mb_strlen((string)($m4['ocr']['summary'] ?? '')) <= IMG_PRESCREEN_OCR_SAVE, 'S4d 只存摘要，不落全文');

    // S5 识别失败要如实标注，不能写成「正常」
    $ocrFail = ocr_worker_ocr_block('failed', [], ['OCR 执行失败，请人工看图'], '', 'tesseract 5.3.4');
    $m5 = image_prescreen_verdict($baseLocal, $ocrFail);
    $check(($m5['ocr']['status'] ?? '') === 'failed', 'S5a 失败状态如实落库');
    $check($m5['verdict'] === 'normal' && str_contains($m5['summary'], '不代表安全'), 'S5b 失败不改变判定口径，文案仍含免责说明');

    // S6 语言包选择（缺中文包必须显式提示，不能装作已识别中文）
    $pickZh = ocr_worker_pick_langs(['eng', 'chi_sim', 'osd'], '');
    $check($pickZh['arg'] === 'chi_sim+eng', 'S6a 中英包齐备 → chi_sim+eng');
    $pickEn = ocr_worker_pick_langs(['eng', 'osd'], '');
    $check($pickEn['arg'] === 'eng' && $pickEn['note'] !== '' && str_contains($pickEn['note'], 'chi-sim'), 'S6b 缺中文包 → 退回 eng 并显式提示');
    $pickNone = ocr_worker_pick_langs([], '');
    $check($pickNone['arg'] === '' && $pickNone['note'] !== '', 'S6c 无语言包 → 显式提示');
    $check(ocr_worker_pick_langs([], 'chi_sim+eng')['arg'] === 'chi_sim+eng', 'S6d --langs 强制值优先');

    // S7 图片归一化（GD 重编码为 PNG；这是「静默失败」高发点）
    if (function_exists('imagecreatetruecolor')) {
        $tmp = sys_get_temp_dir() . '/ocr_worker_selftest_' . getmypid();
        @mkdir($tmp, 0775, true);

        $mk = function (int $w, int $h, string $file) use ($tmp): string {
            $im = imagecreatetruecolor($w, $h);
            imagefilledrectangle($im, 0, 0, $w - 1, $h - 1, imagecolorallocate($im, 255, 255, 255));
            $path = $tmp . '/' . $file;
            imagejpeg($im, $path, 80);
            imagedestroy($im);
            return $path;
        };

        // 极小图：会放大，但受 4× 上限保护（只验证「确实放大过」，不假装能到 1000）
        $png = ocr_worker_prepare_png($mk(30, 20, 'tiny.jpg'), $tmp);
        $check(is_string($png) && is_file($png), 'S7a JPEG 可归一化为 PNG');
        if (is_string($png)) {
            $info = @getimagesize($png);
            $check(is_array($info) && ($info[2] ?? 0) === IMAGETYPE_PNG, 'S7b 产物确为 PNG');
            $check(is_array($info) && $info[0] > 30 && $info[0] <= 120,
                'S7c 极小图被放大且受 4× 上限约束', 'w=' . ($info[0] ?? 0));
        }
        // 中等偏小图：能真正放大到长边 ≥1000（OCR 收益最明显的一档）
        $pngMid = ocr_worker_prepare_png($mk(400, 300, 'mid.jpg'), $tmp);
        $infoMid = is_string($pngMid) ? @getimagesize($pngMid) : null;
        $check(is_array($infoMid) && $infoMid[0] >= 1000,
            'S7e 偏小的图放大到长边≥1000', 'w=' . ($infoMid[0] ?? 0));
        // 超大图：缩小以控制耗时
        $pngBig = ocr_worker_prepare_png($mk(3000, 2000, 'big.jpg'), $tmp);
        $infoBig = is_string($pngBig) ? @getimagesize($pngBig) : null;
        $check(is_array($infoBig) && max($infoBig[0], $infoBig[1]) <= 2200,
            'S7f 过大的图被缩小到长边≤2200', 'w=' . ($infoBig[0] ?? 0));

        $check(ocr_worker_prepare_png($tmp . '/nope.jpg', $tmp) === null, 'S7d 不存在/非法文件 → null（不抛错）');
        foreach (glob($tmp . '/*') ?: [] as $f) { @unlink($f); }
        @rmdir($tmp);
    } else {
        $check(false, 'S7* GD 不可用，无法验证图片归一化');
    }

    // S8 子进程退出码语义（2026-10-15 修正的回归锁）
    // 旧实现用 proc_close() 的返回值判失败，而子进程已被 proc_get_status() 回收、那里恒为 -1
    // → 把「这张图本来就没有文字」误判成「识别失败」，还配上误导性的「检查 tesseract 安装」。
    // 这里用 /bin/true 与 /bin/false 做**无输出**的对照：前者必须判成功，后者必须判失败。
    $trueBin  = @is_executable('/bin/true')  ? '/bin/true'  : '';
    $falseBin = @is_executable('/bin/false') ? '/bin/false' : '';
    if ($trueBin !== '' && $falseBin !== '') {
        $rOk = ocr_worker_run($trueBin, '/dev/null', 'eng', 5);
        $check($rOk['ok'] === true && $rOk['text'] === '',
            'S8a 无输出但退出码 0 → 成功（只是没识别到文字）', json_encode($rOk, JSON_UNESCAPED_UNICODE));
        $rNg = ocr_worker_run($falseBin, '/dev/null', 'eng', 5);
        $check($rNg['ok'] === false, 'S8b 无输出且退出码非 0 → 判失败', json_encode($rNg, JSON_UNESCAPED_UNICODE));
        $check($rNg['error'] !== '' && strpos($rNg['error'], '退出码') !== false,
            'S8c 失败原因带真实退出码（不再误导为语言包缺失）', (string)($rNg['error'] ?? ''));
    } else {
        ocr_worker_out('  SKIP  S8* 无 /bin/true 或 /bin/false（非 Linux），跳过退出码语义验证');
    }

    $total = $pass + $fail;
    ocr_worker_out('');
    ocr_worker_out('结果: ' . $pass . '/' . $total . ' 通过，' . $fail . ' 失败');
    foreach ($fails as $f) ocr_worker_out('  - ' . $f);
    exit($fail > 0 ? 1 : 0);
}

/* ================= 4. 主流程 ================= */

$tess = ocr_worker_tesseract_bin();
if ($tess === '') {
    ocr_worker_out('未找到 tesseract，未做任何修改。');
    ocr_worker_out('安装：apt-get install -y tesseract-ocr tesseract-ocr-chi-sim');
    ocr_worker_out('（安装前 pending 状态会一直保留，审核端只显示「OCR 尚未回填」。）');
    exit(2);
}
$langsAvail = ocr_worker_langs($tess);
$picked     = ocr_worker_pick_langs($langsAvail, $LANGS);
$engineName = 'tesseract (' . ($picked['arg'] !== '' ? $picked['arg'] : 'no-lang') . ')';

// 单实例锁：cron 每 10 分钟一次，单张图可能耗时数十秒，必须防重叠
$lockPath = sys_get_temp_dir() . '/luoteng_ocr_prescreen.lock';
$lockFp = @fopen($lockPath, 'c');
if (!$lockFp || !flock($lockFp, LOCK_EX | LOCK_NB)) {
    ocr_worker_out('已有实例在运行，本次退出。');
    exit(0);
}

try {
    // 复用根 config.php 的 db() 单例，不要自行拼接 DSN：
    // 各站点的 config/db_config.php 只保证定义 DB_HOST/DB_NAME/DB_USER/DB_PASS/DB_CHARSET，
    // 并不保证定义 DB_PORT，自行拼接会在缺少该常量的机器上直接致命报错。
    $pdo = db();
} catch (Throwable $e) {
    ocr_worker_out('数据库连接失败：' . $e->getMessage());
    exit(1);
}

image_prescreen_ensure_schema($pdo);
$blocklist = image_prescreen_blocklist_load($pdo);

// 每条投稿「自己的」黑名单文件名（按 submission_id 归组）。
// 用途有二：① 复扫时排除自匹配（image_prescreen_scan 已按 id 排）；② 剔除历史记录里
// 残留的自引用线索行（旧版 merge 的产物，见 ocr_worker_hit_is_self_ref）。
$selfRefBySub = [];
foreach ($blocklist as $e) {
    $sid = (int)($e['submission_id'] ?? 0);
    $sf  = trim((string)($e['file'] ?? ''));
    if ($sid > 0 && $sf !== '') $selfRefBySub[$sid][$sf] = true;
}

$since = date('Y-m-d H:i:s', time() - $DAYS * 86400);
$stmt = $pdo->prepare(
    'SELECT id, payload, ai_result FROM submissions
      WHERE ai_result IS NOT NULL AND ai_result LIKE ? AND payload IS NOT NULL AND created_at >= ?
      ORDER BY id DESC LIMIT 500'
);
$stmt->execute(['%image_prescreen%', $since]);

$candidates = [];
foreach ($stmt as $row) {
    $ar = json_decode((string)$row['ai_result'], true);
    if (!is_array($ar)) continue;
    $pre = $ar['image_prescreen'] ?? null;
    if (!is_array($pre)) continue;
    if ((int)($pre['files'] ?? 0) <= 0) continue;               // 无图，无需 OCR
    $st = (string)($pre['ocr']['status'] ?? 'pending');
    if ($st !== 'pending') {
        // 已处理过的记录一般跳过。唯一例外：旧版 merge 把「本投稿自己」的黑名单条目
        // 当成新线索留下来（自引用线索行），这种记录要再收一次、把那一行剔掉，
        // 否则它会一直挂在审核界面上；剔线索不需要重跑 OCR（见循环内的 $pruneOnly）。
        $selfFiles = $selfRefBySub[(int)$row['id']] ?? [];
        $leftover  = false;
        foreach ((array)($pre['hits'] ?? []) as $ph) {
            if (ocr_worker_hit_is_self_ref((array)$ph, $selfFiles)) { $leftover = true; break; }
        }
        if (!$leftover) continue;
    }
    $candidates[] = ['id' => (int)$row['id'], 'payload' => (string)$row['payload'], 'ai_result' => $ar, 'pre' => $pre];
    if (count($candidates) >= $LIMIT) break;
}

ocr_worker_out('=== OCR 回填' . ($APPLY ? '（执行模式）' : '（预览模式）') . ' ===');
ocr_worker_out('tesseract : ' . $tess);
ocr_worker_out('语言      : ' . ($picked['arg'] !== '' ? $picked['arg'] : '（无）') . '  可选=' . implode(',', $langsAvail));
if ($picked['note'] !== '') ocr_worker_out('提示      : ' . $picked['note']);
ocr_worker_out('时间窗    : 近 ' . $DAYS . ' 天   上限 ' . $LIMIT . ' 条   单张超时 ' . $TIMEOUT . 's');
ocr_worker_out('待处理    : ' . count($candidates) . " 条\n");

$tmpDir = sys_get_temp_dir() . '/ocr_prescreen_' . getmypid();
@mkdir($tmpDir, 0775, true);

$done = 0; $failed = 0; $skipped = 0;
foreach ($candidates as $c) {
    $payload = json_decode($c['payload'], true);
    if (!is_array($payload)) $payload = [];

    // 复扫：拿到 latest 的 hash_hits / meta_hits（OCR 只补文字线索，不重算指纹）
    // 传本投稿 ID：排除「自己」的黑名单条目 —— 否则重扫必然自匹配，报出「与历史违规图片相似度 100%」
    $local  = image_prescreen_scan($payload, $blocklist, (int)$c['id']);
    $fileN  = (int)($local['files'] ?? 0);

    $notes = [];
    if ($picked['note'] !== '') $notes[] = $picked['note'];
    $textAll = '';
    $hitsAll = [];
    $status = 'done';

    // 只剔自引用线索、不重跑 OCR：该记录此前已识别过（ocr 非 pending），
    // 本次是它残留了旧版 merge 留下来的自引用线索行。
    $pruneOnly = (string)($c['pre']['ocr']['status'] ?? 'pending') !== 'pending';
    $ocrBlock  = null;
    if ($pruneOnly) {
        $ocrBlock = is_array($c['pre']['ocr'] ?? null) ? $c['pre']['ocr'] : ['status' => 'skipped'];
        $status   = (string)($ocrBlock['status'] ?? 'skipped');
    } elseif ($fileN === 0) {
        // 图被删除/替换：清掉 pending，否则会永远重复排队
        $status = 'skipped';
        $notes[] = '未找到可识别的图片文件（可能已被删除或替换）。';
    } else {
        $errs = 0;
        $errDetail = [];
        foreach (array_keys((array)($local['hashes'] ?? [])) as $file) {
            $path = __DIR__ . '/../uploads/images/' . $file;
            if (!is_file($path)) { $errs++; $errDetail[] = $file . ' 文件缺失'; continue; }
            $png = ocr_worker_prepare_png($path, $tmpDir);
            if ($png === null) { $errs++; $errDetail[] = $file . ' 图片转码失败'; continue; }
            $r = ocr_worker_run($tess, $png, (string)$picked['arg'], $TIMEOUT);
            @unlink($png);
            if (!$r['ok']) {
                $errs++;
                $errDetail[] = $file . ' ' . $r['error'];
                if ($VERBOSE) ocr_worker_out('    · ' . $file . ' 识别失败：' . $r['error']);
                continue;
            }
            if ($VERBOSE) ocr_worker_out('    · ' . $file . ' 识别 ' . mb_strlen($r['text']) . ' 字');
            $textAll .= "\n" . $r['text'];
            foreach (image_prescreen_text_hits($r['text']) as $w) $hitsAll[] = $w;
        }
        if ($errs > 0) {
            $notes[] = '有 ' . $errs . ' 张图片识别失败，请人工看图。';
            // 2026-10-15：不再硬编码「检查 tesseract 安装与语言包」——那句话把排查带偏过
            // （真实原因是 proc_close 恒返回 -1，与 tesseract 无关）。一律带出实际原因，截断防超长。
            $detail = mb_substr(implode('；', array_slice($errDetail, 0, 2)), 0, 120);
            if ($errs === count((array)($local['hashes'] ?? []))) {
                $status = 'failed';
                $notes[] = 'OCR 全部失败：' . $detail;
            } else {
                $notes[] = '失败原因：' . $detail;
            }
        }
    }

    if (!$pruneOnly) {
        if (mb_strlen(trim($textAll)) > IMG_PRESCREEN_OCR_MAX) $textAll = mb_substr(trim($textAll), 0, IMG_PRESCREEN_OCR_MAX);
        $ocrBlock = ocr_worker_ocr_block($status, $hitsAll, $notes, $textAll, $engineName);
    }

    $merged = ocr_worker_merge(image_prescreen_verdict($local, $ocrBlock), $c['pre'], $selfRefBySub[(int)$c['id']] ?? []);

    $line = sprintf(
        '[#%d] %s  图 %d  判定 %s(%s)  OCR %s%s',
        $c['id'],
        $APPLY ? '已回填' : '待回填',
        $fileN,
        (string)($merged['verdict'] ?? '?'),
        (string)($merged['level'] ?? '?'),
        $status,
        $hitsAll !== [] ? '  命中词: ' . implode('、', array_slice(array_unique($hitsAll), 0, 5)) : ''
    );
    if ($pruneOnly) $line .= '  [仅剔除自引用线索，未重跑 OCR]';
    ocr_worker_out($line);
    if ($VERBOSE && ($ocrBlock['summary'] ?? '') !== '') {
        ocr_worker_out('    摘要: ' . mb_substr((string)$ocrBlock['summary'], 0, 60));
    }

    $status === 'done' ? $done++ : ($status === 'failed' ? $failed++ : $skipped++);

    if ($APPLY) {
        $ar = $c['ai_result'];
        $ar['image_prescreen'] = $merged;
        try {
            $up = $pdo->prepare('UPDATE submissions SET ai_result = ? WHERE id = ?');
            $up->execute([json_encode($ar, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $c['id']]);
            error_log('[OCR_PRESCREEN] ' . date('Y-m-d H:i:s') . ' id=' . $c['id'] . ' verdict=' . ($merged['verdict'] ?? '') . ' ocr=' . $status . ' hits=' . count($hitsAll));
        } catch (Throwable $e) {
            ocr_worker_out('    ! 写库失败：' . $e->getMessage());
            error_log('[OCR_PRESCREEN_ERR] id=' . $c['id'] . ' ' . $e->getMessage());
        }
    }
}

foreach (glob($tmpDir . '/*') ?: [] as $f) { @unlink($f); }
@rmdir($tmpDir);

ocr_worker_out("\n=== 汇总 ===");
ocr_worker_out('成功回填: ' . $done);
ocr_worker_out('识别失败: ' . $failed);
ocr_worker_out('跳过(无图): ' . $skipped);
if (!$APPLY) {
    ocr_worker_out('');
    ocr_worker_out('当前为预览模式，未写库。确认无误后执行：');
    ocr_worker_out('  php scripts/ocr_prescreen_worker.php --apply');
}

flock($lockFp, LOCK_UN);
fclose($lockFp);
exit(0);
