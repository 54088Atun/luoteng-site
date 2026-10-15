<?php
/**
 * api/image_prescreen_lib.php - 投稿图片预筛（AI 优化清单 P2-2）
 *
 * 要解决的问题
 *   投稿审核链路对**文本**是完整闭环（敏感词 + AI 判定），但图片一直是盲区：
 *   带图片的投稿被「一律强制转人工」（moderation_requires_manual），
 *   审核员只能看到缩略图，没有任何机器给出的线索。
 *
 * 本库做什么
 *   在强制转人工的既有硬保障之上，**只增加参考标记**，不改变放行决策。
 *   三类可本地复现的信号：
 *     ① 感知哈希黑名单：曾被人工判定违规的图（或近似图）再次投稿；
 *     ② 图片内嵌文本：PNG tEXt/iTXt/zTXt、JPEG COM/EXIF/XMP、GIF 注释块、
 *        WebP EXIF/XMP 中的文字，与站内共用敏感词表比对；
 *     ③ OCR 文本：由 CLI worker（scripts/ocr_prescreen_worker.php）异步产出后回填。
 *
 * 能力边界（务必如实告知审核员，勿高估）
 *   - **不做视觉理解**：画面本身是否露骨/违法，本库判不出来，仍需人工看图；
 *   - 图片在上传时会经 GD 重新压缩（lib/image_utils.php），绝大多数元数据会被剥离，
 *     因此信号②命中率天然很低——它是低成本兜底，不是主力；
 *   - 黑名单只在「人工已判定违规」时增长，冷启动期必然为空。
 *
 * 设计约束
 *   - 纯函数为主（无 DB、无副作用），便于 scripts/image_prescreen_selftest.php 直接单测；
 *   - 只读 uploads/images/ 下白名单命名（sub_/u_）的文件，不接受任意路径；
 *   - web 请求内**不得**调用外部进程（FPM 的 disable_functions 已禁 exec 系列），
 *     OCR 必须走 CLI worker，本库只负责消费其产出。
 */

/* ---------------- 参数 ---------------- */
const IMG_PRESCREEN_VERSION   = 1;
const IMG_PRESCREEN_HAMMING   = 4;          // dHash 汉明距离阈值：≤4 视为同一张/近似图
const IMG_PRESCREEN_MAX_BYTES = 12582912;   // 单文件读取上限 12MB（站内图已压到 ≤1600 宽，远超此值说明异常）
const IMG_PRESCREEN_META_MAX  = 2000;       // 元数据文本送检截断
const IMG_PRESCREEN_OCR_MAX   = 4000;       // OCR 文本送检截断
const IMG_PRESCREEN_OCR_SAVE  = 120;        // OCR 摘要落库长度（不落全文）

/* ================= 1. 待检文件收集 ================= */

/**
 * 从投稿 payload 中收集「图片」URL（不含 zip 附件）。
 *
 * 与 moderation_cleanup_payload_images() 保持同一套字段来源，
 * 避免出现「清理认得的字段、预筛不认得」的口径不一致。
 */
function image_prescreen_collect_urls(array $payload): array {
    $urls = [];
    if (!empty($payload['image_urls']) && is_array($payload['image_urls'])) {
        foreach ($payload['image_urls'] as $u) {
            if (is_string($u)) $urls[] = $u;
        }
    }
    foreach (['icon', 'image_url', 'cover'] as $k) {
        if (!empty($payload[$k]) && is_string($payload[$k])) $urls[] = $payload[$k];
    }
    return array_values(array_unique($urls));
}

/** 是否存在「图片之外的附件」（zip）：预筛不展开其内容，只作提示 */
function image_prescreen_has_zip(array $payload): bool {
    return !empty($payload['file_url']) && is_string($payload['file_url']);
}

/**
 * URL → 本地绝对路径。
 * 仅接受 uploads/images/ 下 sub_/u_ 前缀的图片名（正则内已排除目录分隔符，天然防路径穿越）；
 * 非法或文件不存在时返回 null。
 */
function image_prescreen_local_path(string $url): ?string {
    if (!preg_match('#^/uploads/images/((?:sub_|u_)[A-Za-z0-9_]+\.(?:jpg|jpeg|png|gif|webp))$#i', $url, $m)) {
        return null;
    }
    $path = __DIR__ . '/../uploads/images/' . $m[1];
    return is_file($path) ? $path : null;
}

/* ================= 2. 感知哈希 ================= */

/** 单个像素的灰度（ITU-R BT.601 亮度权重） */
function image_prescreen_luma($img, int $x, int $y): int {
    $c = imagecolorat($img, $x, $y);
    return (int)round(0.299 * (($c >> 16) & 0xFF) + 0.587 * (($c >> 8) & 0xFF) + 0.114 * ($c & 0xFF));
}

/**
 * 计算 dHash（差异哈希）：缩到 9×8 灰度，逐行比较相邻像素明暗，得 64 bit。
 *
 * 选 dHash 而非 aHash/pHash 的原因：对亮度/对比度整体变化不敏感，
 * 重新压缩、轻微缩放、加轻度水印后仍稳定，而实现只需 GD（服务器已装，imagick 未装）。
 *
 * @return string|null 16 位十六进制；无法解码时返回 null
 */
function image_prescreen_dhash(string $path): ?string {
    if (!function_exists('imagecreatefromstring')) return null;
    $bytes = @file_get_contents($path);
    if ($bytes === false || $bytes === '' || strlen($bytes) > IMG_PRESCREEN_MAX_BYTES) return null;
    $img = @imagecreatefromstring($bytes);
    if (!$img) return null;

    $w = imagesx($img);
    $h = imagesy($img);
    if ($w < 9 || $h < 8) { // 过小图无法做差分比较
        imagedestroy($img);
        return null;
    }
    $sample = imagecreatetruecolor(9, 8);
    imagecopyresampled($sample, $img, 0, 0, 0, 0, 9, 8, $w, $h);
    imagedestroy($img);

    $bits = '';
    for ($y = 0; $y < 8; $y++) {
        for ($x = 0; $x < 8; $x++) {
            $bits .= image_prescreen_luma($sample, $x, $y) > image_prescreen_luma($sample, $x + 1, $y) ? '1' : '0';
        }
    }
    imagedestroy($sample);

    $hex = '';
    for ($i = 0; $i < 64; $i += 4) {
        $hex .= dechex(bindec(substr($bits, $i, 4)));
    }
    return $hex;
}

/** 两个等长十六进制哈希的汉明距离（位数不同则返回 64 = 完全不相似） */
function image_prescreen_hamming(string $a, string $b): int {
    if ($a === '' || $b === '' || strlen($a) !== strlen($b)) return 64;
    static $nibble = null;
    if ($nibble === null) {
        for ($i = 0; $i < 16; $i++) {
            for ($j = 0; $j < 16; $j++) {
                $nibble[$i][$j] = substr_count(decbin($i ^ $j), '1');
            }
        }
    }
    $d = 0;
    for ($i = 0, $n = strlen($a); $i < $n; $i++) {
        $d += $nibble[hexdec($a[$i])][hexdec($b[$i])];
    }
    return $d;
}

/** 文件内容 SHA-256（黑名单精确命中用；与 dHash 互补：一个防「同文件重传」，一个防「改过再传」） */
function image_prescreen_sha256(string $path): string {
    $h = @hash_file('sha256', $path);
    return is_string($h) ? $h : '';
}

/* ================= 3. 内嵌文本提取 ================= */

/**
 * 清洗候选文本串：去控制字符、去掉非 UTF-8 噪声、限长限条数。
 * 目的：元数据解析常带出二进制残渣，直接送敏感词比对会产生大量无意义命中。
 */
function image_prescreen_clean_strings(array $items): array {
    $out = [];
    foreach ($items as $s) {
        if (!is_string($s) || $s === '') continue;
        if (!mb_check_encoding($s, 'UTF-8')) {
            $s = (string)@mb_convert_encoding($s, 'UTF-8', 'ISO-8859-1');
        }
        $s = (string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', ' ', $s);
        $s = trim((string)preg_replace('/\s{2,}/u', ' ', $s));
        // 下限取 mb_strlen >= 2：站内词表含大量两字词（色情/裸聊/约炮/冰毒…），
        // 若按 3 字起算，恰好只写了两字词的注释块会被整段丢弃。
        if ($s === '' || mb_strlen($s) < 2) continue;
        if (mb_strlen($s) > 200) $s = mb_substr($s, 0, 200);
        $out[$s] = true;
        if (count($out) >= 40) break;
    }
    return array_keys($out);
}

/**
 * 在二进制块中提取可打印串，三种编码：
 *   ASCII / UTF-8 混合串（含中文）、UTF-16LE 串。
 *
 * 关键点：**不能只扫 `[\x20-\x7E]`**。XMP/EXIF 里的中文是 UTF-8 多字节（≥0x80），
 * 会被 ASCII 字符集切断，导致「中文违禁词明明写在元数据里却扫不到」。
 * 因此这里把「ASCII 单字节 + 合法 UTF-8 多字节序列」合并为一个字符类。
 *
 * 仅用于**已知文本段**（EXIF/XMP/IPTC/注释块等）内部，不对整个文件扫描——
 * 压缩数据里的随机字节会产生大量假命中。
 */
function image_prescreen_scan_strings(string $bin, int $minLen = 4): array {
    $out = [];
    // ASCII 可打印字符 或 合法 UTF-8 多字节序列（\xC2-\xF4 后跟若干 \x80-\xBF）
    $unit = '(?:[\x20-\x7E]|[\xC2-\xF4][\x80-\xBF]+)';
    if (preg_match_all('/' . $unit . '{' . $minLen . ',}/', $bin, $m)) {
        foreach ($m[0] as $s) {
            // 过滤纯数字/符号碎片：至少要含一个字母（含 CJK）
            if (preg_match('/[A-Za-z\x{4E00}-\x{9FFF}]/u', $s)) $out[] = $s;
        }
    }
    if (preg_match_all('/(?:[\x20-\x7E]\x00){' . $minLen . ',}/', $bin, $m2)) {
        foreach ($m2[0] as $s) {
            $out[] = str_replace("\x00", '', $s);
        }
    }
    return $out;
}

/** PNG：tEXt / iTXt / zTXt 三个文本块 */
function image_prescreen_png_text(string $bin): array {
    $out = [];
    $len = strlen($bin);
    $off = 8; // 跳过 8 字节签名
    while ($off + 12 <= $len) {
        $hdr = unpack('Nlen/a4type', substr($bin, $off, 8));
        if (!is_array($hdr)) break;
        $clen = (int)$hdr['len'];
        $type = (string)$hdr['type'];
        if ($type === 'IEND' || $clen < 0 || $off + 12 + $clen > $len) break;
        $data = substr($bin, $off + 8, $clen);
        if ($type === 'tEXt') {
            $p = strpos($data, "\0");
            if ($p !== false) $out[] = substr($data, $p + 1);
        } elseif ($type === 'zTXt') {
            $p = strpos($data, "\0");
            if ($p !== false && strlen($data) > $p + 2) {
                $inf = @gzuncompress(substr($data, $p + 2));
                if (is_string($inf)) $out[] = $inf;
            }
        } elseif ($type === 'iTXt') {
            // keyword \0 flag(1) method(1) lang \0 translated \0 text
            $p = strpos($data, "\0");
            if ($p !== false && strlen($data) > $p + 3) {
                $rest = substr($data, $p + 3);
                $q = strpos($rest, "\0");
                $txt = $rest;
                if ($q !== false) {
                    $r = strpos($rest, "\0", $q + 1);
                    $txt = $r !== false ? substr($rest, $r + 1) : substr($rest, $q + 1);
                }
                if (substr($data, $p + 1, 1) === "\x01") { // 压缩标志
                    $inf = @gzuncompress($txt);
                    $txt = is_string($inf) ? $inf : '';
                }
                if ($txt !== '') $out[] = $txt;
            }
        }
        $off += 12 + $clen;
    }
    return image_prescreen_clean_strings($out);
}

/**
 * JPEG：只取有文本语义的段——COM 注释、APP1(EXIF/XMP)、APP13(IPTC/Photoshop)。
 * 遇到 SOS(0xDA) 即停止：其后是压缩图像数据，不含元数据段。
 */
function image_prescreen_jpeg_text(string $bin): array {
    $out = [];
    $len = strlen($bin);
    $off = 2; // 跳过 SOI(FFD8)
    while ($off + 4 <= $len) {
        if (ord($bin[$off]) !== 0xFF) { $off++; continue; }
        $marker = ord($bin[$off + 1]);
        if ($marker === 0xFF) { $off++; continue; }
        if ($marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD7)) { $off += 2; continue; }
        if ($marker === 0xDA) break;
        $segHdr = unpack('n', substr($bin, $off + 2, 2));
        $segLen = is_array($segHdr) ? (int)($segHdr[1] ?? 0) : 0;
        if ($segLen < 2 || $off + 2 + $segLen > $len) break;
        $data = substr($bin, $off + 4, $segLen - 2);
        if ($marker === 0xFE) {
            $out[] = $data; // 注释段本身就是文本
        } elseif ($marker === 0xE1 || $marker === 0xED) {
            $body = $data;
            if ($marker === 0xE1 && str_starts_with($data, "Exif\0\0")) {
                $body = substr($data, 6);
            } elseif ($marker === 0xE1 && str_starts_with($data, 'http://ns.adobe.com/xap/')) {
                $nul = strpos($data, "\0");
                $body = $nul !== false ? substr($data, $nul + 1) : $data;
            }
            foreach (image_prescreen_scan_strings($body, 4) as $s) $out[] = $s;
        }
        $off += 2 + $segLen;
    }
    return image_prescreen_clean_strings($out);
}

/** GIF：注释扩展块（0x21 0xFE + 子块），网络上流传的「图片藏文本」常见载体 */
function image_prescreen_gif_text(string $bin): array {
    $out = [];
    $len = strlen($bin);
    $off = 0;
    while (($p = strpos($bin, "\x21\xFE", $off)) !== false) {
        $i = $p + 2;
        $buf = '';
        while ($i < $len) {
            $sz = ord($bin[$i]);
            if ($sz === 0) break;
            $buf .= substr($bin, $i + 1, $sz);
            $i += 1 + $sz;
            if (strlen($buf) > 4000) break;
        }
        if ($buf !== '') $out[] = $buf;
        $off = $p + 2;
    }
    return image_prescreen_clean_strings($out);
}

/** WebP：RIFF 容器里的 EXIF / XMP chunk */
function image_prescreen_webp_text(string $bin): array {
    $out = [];
    $len = strlen($bin);
    $off = 12; // RIFF(4) size(4) WEBP(4)
    while ($off + 8 <= $len) {
        // RIFF 的 chunk size 是**小端**（V）；写成大端（N）会把尺寸读成天文数字，
        // 于是第一个 chunk 就越界 break，EXIF/XMP 永远扫不到。
        $hdr = unpack('a4four/Vsize', substr($bin, $off, 8));
        if (!is_array($hdr)) break;
        $size = (int)$hdr['size'];
        if ($off + 8 + $size > $len) break;
        $four = (string)$hdr['four'];
        if ($four === 'EXIF' || $four === 'XMP ') {
            foreach (image_prescreen_scan_strings(substr($bin, $off + 8, $size), 4) as $s) $out[] = $s;
        }
        $off += 8 + $size + ($size % 2); // chunk 按偶数边界对齐
    }
    return image_prescreen_clean_strings($out);
}

/**
 * 判定图片类型：优先 getimagesize()，失败时按 magic 头兜底。
 *
 * 为什么要兜底：getimagesize() 会校验容器合法性（例如 WebP 的首个 chunk 必须是
 * VP8/VP8L/VP8X，EXIF/XMP 放在容器最前面会让它直接返回 false）。若只认
 * getimagesize() 的结论，这类文件的元数据文本会被静默漏扫——而「静默漏扫」
 * 恰恰是本功能最危险的失效模式（指标上看不出来，审核员却以为已经扫过）。
 *
 * @return int IMAGETYPE_* 常量；无法识别返回 0
 */
function image_prescreen_image_type(string $bytes, string $path): int {
    $size = @getimagesize($path);
    $type = is_array($size) ? (int)($size[2] ?? 0) : 0;
    if ($type !== 0) return $type;

    if (str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) return IMAGETYPE_PNG;
    if (str_starts_with($bytes, "\xFF\xD8\xFF")) return IMAGETYPE_JPEG;
    if (str_starts_with($bytes, 'GIF87a') || str_starts_with($bytes, 'GIF89a')) return IMAGETYPE_GIF;
    if (str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP') return IMAGETYPE_WEBP;
    return 0;
}

/**
 * 提取图片内嵌文本（按容器类型分派）。
 * 返回空串 = 无可读文本（重压后的图大多如此，属正常情况，不代表可疑）。
 */
function image_prescreen_extract_text(string $path): string {
    $bytes = @file_get_contents($path);
    if ($bytes === false || $bytes === '' || strlen($bytes) > IMG_PRESCREEN_MAX_BYTES) return '';
    $type = image_prescreen_image_type($bytes, $path);
    $parts = match ($type) {
        IMAGETYPE_PNG  => image_prescreen_png_text($bytes),
        IMAGETYPE_JPEG => image_prescreen_jpeg_text($bytes),
        IMAGETYPE_GIF  => image_prescreen_gif_text($bytes),
        IMAGETYPE_WEBP => image_prescreen_webp_text($bytes),
        default        => [],
    };
    $text = trim(implode("\n", $parts));
    if (mb_strlen($text) > IMG_PRESCREEN_META_MAX) $text = mb_substr($text, 0, IMG_PRESCREEN_META_MAX);
    return $text;
}

/* ================= 4. 文本 → 命中词 ================= */

/**
 * 用站内共用敏感词表判定一段文本的命中词。
 * 词表来自 config.php（sensitive_word_hits），此处只做可用性兜底，便于本库被单测时独立加载。
 */
function image_prescreen_text_hits(string $text): array {
    if (trim($text) === '') return [];
    if (function_exists('sensitive_word_hits')) return sensitive_word_hits($text);
    if (function_exists('sensitive_words') && sensitive_words($text)) return ['（命中违禁词表）'];
    return [];
}

/* ================= 5. 扫描与判定 ================= */

/**
 * 本地扫描（读文件、算指纹、查黑名单、抽内嵌文本）。
 *
 * 不产出最终结论——结论由 image_prescreen_verdict() 合并 OCR 结果后给出，
 * 这样 worker 回填 OCR 时无需重扫文件。
 *
 * @param array $payload   投稿 payload
 * @param array $blocklist 黑名单条目 [['file'=>,'dhash'=>,'sha256'=>,'submission_id'=>,'reason'=>], ...]
 * @param int   $selfSubmissionId 当前投稿 ID；>0 时**排除黑名单里属于该投稿自己的条目**（见下方注释）
 * @return array{
 *   files:int, hashes:array<string,string>, hash_hits:array, meta_hits:array,
 *   unreadable:array, notes:array, scanned_at:string
 * }
 */
function image_prescreen_scan(array $payload, array $blocklist = [], int $selfSubmissionId = 0): array {
    $result = [
        'files' => 0,
        'hashes' => [],
        'hash_hits' => [],
        'meta_hits' => [],
        'unreadable' => [],
        'notes' => [],
        'scanned_at' => date('Y-m-d H:i:s'),
    ];

    if (image_prescreen_has_zip($payload)) {
        $result['notes'][] = '压缩包内容未展开检查（仍由人工核验）';
    }

    $selfTracked = []; // 本投稿自己的黑名单条目（收录原因），用于跳过自匹配但保留信息

    foreach (image_prescreen_collect_urls($payload) as $url) {
        $path = image_prescreen_local_path($url);
        if ($path === null) {
            // 待审图理论上都在 uploads/images/；命中说明 payload 指向异常（含已上架 u_ 图被复用的历史投稿）
            continue;
        }
        $result['files']++;
        $file = basename($path);

        $sha = image_prescreen_sha256($path);
        $dh  = image_prescreen_dhash($path);
        if ($dh === null) {
            $result['unreadable'][] = $file;
            continue;
        }
        $result['hashes'][$file] = $dh;

        foreach ($blocklist as $entry) {
            // 排除「本投稿自己」的收录条目（2026-10-15 修正）。
            // 背景：图片被驳回时其指纹会写进黑名单（条目里记着 submission_id），此后同一投稿
            // 再被重扫（worker 回填 / 重新打开）必然命中自己，产出「与历史违规图片相似度约 100%」
            // 这种自引用结论——判定结果虽不算错（本来就已驳回），但表述会让人误以为发现了另一张违规图。
            // 处理：不计为可疑线索，但**保留信息**，改以 note 说明「该图曾因 X 被驳回」。
            // 注意：只在传入了自己的 id 时才排除；**他人重投同一张图必须继续被拦住**。
            if ($selfSubmissionId > 0 && (int)($entry['submission_id'] ?? 0) === $selfSubmissionId) {
                $selfTracked[] = trim((string)($entry['reason'] ?? ''));
                continue;
            }
            $esha = (string)($entry['sha256'] ?? '');
            $edh  = (string)($entry['dhash'] ?? '');
            if ($esha !== '' && $sha !== '' && hash_equals($esha, $sha)) {
                $result['hash_hits'][] = [
                    'file' => $file, 'match' => (string)($entry['file'] ?? ''),
                    'distance' => 0, 'reason' => (string)($entry['reason'] ?? ''),
                ];
                break;
            }
            if ($edh !== '') {
                $d = image_prescreen_hamming($dh, $edh);
                if ($d <= IMG_PRESCREEN_HAMMING) {
                    $result['hash_hits'][] = [
                        'file' => $file, 'match' => (string)($entry['file'] ?? ''),
                        'distance' => $d, 'reason' => (string)($entry['reason'] ?? ''),
                    ];
                    break;
                }
            }
        }

        $words = image_prescreen_text_hits(image_prescreen_extract_text($path));
        if ($words !== []) {
            $result['meta_hits'][] = ['file' => $file, 'words' => $words];
        }
    }

    // 本投稿自己的历史收录（见上面循环里的排除逻辑）：不计为可疑线索，但要如实告知
    if ($selfTracked !== []) {
        $why = trim(implode('、', array_unique(array_filter($selfTracked))));
        $result['notes'][] = '该图曾因' . ($why !== '' ? '「' . $why . '」' : '') . '被驳回（本投稿自身的历史记录，不计为新的可疑线索）。';
    }

    return $result;
}

/**
 * 合并本地信号与 OCR 结果，产出写入 submissions.ai_result.image_prescreen 的结构。
 *
 * 等级语义（供审核员判断先看哪条）：
 *   high    - 与历史违规图高度相似，建议优先看
 *   low     - 文字线索命中（元数据/OCR），噪音较多，作为辅助
 *   none    - 实际检查过图片且未发现可疑特征（**不等于安全**：画面违法特征本库判不出来）
 *   unknown - 压根没有可解析的图片（如仅有 zip、或图片全部解码失败）。
 *            这一档必须与 none 分开：把「没看」显示成「正常」会让审核员放松警惕，
 *            是本功能最容易造成的安全倒退，故单独表示为「未检查」。
 *
 * @param array      $local image_prescreen_scan() 的产出
 * @param array|null $ocr   worker 回填的 OCR 结果，null 表示尚未处理
 */
function image_prescreen_verdict(array $local, ?array $ocr = null): array {
    $hits = [];
    $level = 'none';

    foreach ((array)($local['hash_hits'] ?? []) as $h) {
        $level = 'high';
        $dist = (int)($h['distance'] ?? 0);
        $pct  = max(50, 100 - $dist * 2);
        // 带上收录原因（即当时人工驳回的结论），让审核员知道「像」的是哪一类问题
        $why  = trim((string)($h['reason'] ?? ''));
        $hits[] = [
            'source' => 'blocklist',
            'file'   => (string)($h['file'] ?? ''),
            'detail' => '与历史违规图片 ' . (string)($h['match'] ?? '') . ' 相似度约 ' . $pct . '%'
                . ($why !== '' ? '（收录原因：' . $why . '）' : ''),
        ];
    }

    foreach ((array)($local['meta_hits'] ?? []) as $m) {
        if ($level === 'none') $level = 'low';
        $hits[] = [
            'source' => 'metadata',
            'file'   => (string)($m['file'] ?? ''),
            'detail' => '图片内嵌文本命中违禁词：' . implode('、', (array)($m['words'] ?? [])),
        ];
    }

    if ($ocr === null) {
        $ocr = ['status' => ((int)($local['files'] ?? 0) > 0 ? 'pending' : 'skipped')];
    }
    $ocrWords = array_values(array_unique((array)($ocr['hits'] ?? [])));
    if ($ocrWords !== []) {
        if ($level === 'none') $level = 'low';
        $hits[] = [
            'source' => 'ocr',
            'file'   => '',
            'detail' => '图片识别文本命中违禁词：' . implode('、', array_slice($ocrWords, 0, 8)),
        ];
    }

    // 「实际看过几张图」= 收集到的图数 - 解不开的图数。
    // 只有 >0 才有资格说「正常」；否则是「未检查」（unknown）。
    $analyzed = max(0, (int)($local['files'] ?? 0) - count((array)($local['unreadable'] ?? [])));

    if ($hits !== []) {
        $verdict = 'suspicious';
    } elseif ($analyzed > 0) {
        $verdict = 'normal';
    } else {
        $verdict = 'unknown';
        $level   = 'unknown';
    }

    $summary = match ($level) {
        'high'    => '可疑：与历史违规图片高度相似（' . count($hits) . ' 项线索）',
        'low'     => '可疑：图片文字线索命中违禁词（' . count($hits) . ' 项线索）',
        'unknown' => '未检查：没有可解析的图片，请以人工看图为准',
        default   => '正常：未发现可疑特征（不代表安全，仍需人工看图）',
    };

    return [
        'version'    => IMG_PRESCREEN_VERSION,
        'verdict'    => $verdict,
        'level'      => $level,
        'summary'    => $summary,
        'hits'       => $hits,
        'files'      => (int)($local['files'] ?? 0),
        'hashes'     => (array)($local['hashes'] ?? []),
        'unreadable' => (array)($local['unreadable'] ?? []),
        'notes'      => array_values(array_unique(array_merge((array)($local['notes'] ?? []), (array)($ocr['notes'] ?? [])))),
        'ocr'        => $ocr,
        'checked_at' => (string)($local['scanned_at'] ?? date('Y-m-d H:i:s')),
    ];
}

/** 便捷组合：扫描 + 判定（无 OCR 结果时 ocr.status = pending）。
 *  $selfSubmissionId 见 image_prescreen_scan()：>0 时排除黑名单里属于该投稿自己的条目。 */
function image_prescreen_run(array $payload, array $blocklist = [], ?array $ocr = null, int $selfSubmissionId = 0): array {
    return image_prescreen_verdict(image_prescreen_scan($payload, $blocklist, $selfSubmissionId), $ocr);
}

/* ================= 6. 黑名单（DB） ================= */

/**
 * 建黑名单表（幂等）。放在本库而非 moderation_lib.php，便于 CLI worker 单独引用。
 */
function image_prescreen_ensure_schema(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS image_prescreen_blocklist (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                file VARCHAR(120) NOT NULL DEFAULT '' COMMENT '收录时文件名（仅作溯源与展示）',
                dhash CHAR(16) NOT NULL COMMENT '64bit 感知哈希（16 位十六进制）',
                sha256 CHAR(64) NOT NULL DEFAULT '' COMMENT '文件内容哈希（精确重传命中更快）',
                submission_id INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '来源投稿 ID',
                reason VARCHAR(200) NOT NULL DEFAULT '' COMMENT '收录原因（人工判定结论）',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_dhash (dhash),
                KEY idx_sha (sha256)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='违规图片感知哈希黑名单（P2-2）'");
    } catch (Throwable $e) {
        error_log('[IMG_PRESCREEN_SCHEMA] ' . $e->getMessage());
    }
}

/**
 * 载入黑名单。查不到（表未建/DB 异常）时返回空数组——预筛是「加分项」，
 * 绝不能因为黑名单不可用而影响审核主流程。
 */
function image_prescreen_blocklist_load(PDO $pdo): array {
    try {
        // 必须带上 submission_id 与 reason：
        //   · submission_id —— image_prescreen_scan() 靠它排除「本投稿自己」的条目，缺了会静默失效
        //   · reason        —— 命中详情里要展示「收录原因」，让审核员知道像的是哪类问题
        // （2026-10-15 踩过：只查 file/dhash/sha256 时，排除自匹配的逻辑恒不成立）
        $rows = $pdo->query('SELECT file, dhash, sha256, submission_id, reason FROM image_prescreen_blocklist ORDER BY id DESC LIMIT 2000')->fetchAll();
        return is_array($rows) ? $rows : [];
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * 收录一张图片的指纹（人工判定违规后调用）。
 * 同 dhash 已存在则跳过，避免重复膨胀。
 */
function image_prescreen_blocklist_add(PDO $pdo, string $dhash, string $sha256, string $file, int $submissionId, string $reason): bool {
    if ($dhash === '' || !preg_match('/^[0-9a-f]{16}$/', $dhash)) return false;
    try {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM image_prescreen_blocklist WHERE dhash = ?');
        $stmt->execute([$dhash]);
        if ((int)$stmt->fetchColumn() > 0) return false;
        $ins = $pdo->prepare('INSERT INTO image_prescreen_blocklist (file, dhash, sha256, submission_id, reason) VALUES (?, ?, ?, ?, ?)');
        $ins->execute([mb_substr($file, 0, 120), $dhash, $sha256, $submissionId, mb_substr($reason, 0, 200)]);
        return true;
    } catch (Throwable $e) {
        error_log('[IMG_PRESCREEN_BLOCK] ' . $e->getMessage());
        return false;
    }
}

/**
 * 把一条投稿的图片指纹收录进黑名单（供后台「驳回」动作调用）。
 * 只收录子集：图片必须可读、且投稿确实带图。
 *
 * @return int 新增条数
 */
function image_prescreen_blocklist_add_from_payload(PDO $pdo, array $payload, int $submissionId, string $reason): int {
    $added = 0;
    foreach (image_prescreen_collect_urls($payload) as $url) {
        $path = image_prescreen_local_path($url);
        if ($path === null) continue;
        $dh = image_prescreen_dhash($path);
        if ($dh === null) continue;
        if (image_prescreen_blocklist_add($pdo, $dh, image_prescreen_sha256($path), basename($path), $submissionId, $reason)) {
            $added++;
        }
    }
    return $added;
}
