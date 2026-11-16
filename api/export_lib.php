<?php
/**
 * api/export_lib.php —— 素材打包导出的额度、许可判定与授权清单（W6）
 *
 * 设计约束：
 * 1. 额度数字只写在本文件，接口与服务端渲染都从这里取，避免前后端各记一套；
 * 2. 本文件不连库、不读配置、不依赖会话，纯函数 + 接受 PDO 的查询helper，
 *    便于 scripts/export_quota_selftest.php 离线断言；
 * 3. 可打包许可比「单张下载」更严：只有 tier=0（CC0 / PD / Apache-2.0）且
 *    commercial_ok=1 才进 ZIP，CC BY 及以下一律只允许单张下载与外链。
 */

require_once __DIR__ . '/billing_lib.php';

/** 各档位额度。W10 起订阅档（creator / pro / team）由 plans.limits_json 覆盖 */
function export_quota(string $plan = 'free'): array
{
    $plans = [
        'free' => [
            'packs_per_day'  => 1,
            'items_per_pack' => 6,
            'variants'       => ['preview', 'thumb'],
            'max_bytes'      => 20 * 1024 * 1024,
            'min_interval'   => 60,
            'unlimited'      => false,
        ],
        // 管理员档：角色即永久豁免，包数不限
        'admin' => [
            'packs_per_day'  => 0,
            'items_per_pack' => 50,
            'variants'       => ['preview', 'thumb', 'original'],
            'max_bytes'      => 200 * 1024 * 1024,
            'min_interval'   => 10,
            'unlimited'      => true,
        ],
        // 限免档：后台授权有效期内适用，按订阅档 20 包/日
        'granted' => [
            'packs_per_day'  => 20,
            'items_per_pack' => 50,
            'variants'       => ['preview', 'thumb', 'original'],
            'max_bytes'      => 200 * 1024 * 1024,
            'min_interval'   => 10,
            'unlimited'      => false,
        ],
        'creator' => [
            'packs_per_day'  => 20,
            'items_per_pack' => 50,
            'variants'       => ['preview', 'thumb', 'original'],
            'max_bytes'      => 200 * 1024 * 1024,
            'min_interval'   => 30,
        ],
        'pro' => [
            'packs_per_day'  => 50,
            'items_per_pack' => 100,
            'variants'       => ['preview', 'thumb', 'original'],
            'max_bytes'      => 400 * 1024 * 1024,
            'min_interval'   => 15,
        ],
        'team' => [
            'packs_per_day'  => 200,
            'items_per_pack' => 200,
            'variants'       => ['preview', 'thumb', 'original'],
            'max_bytes'      => 500 * 1024 * 1024,
            'min_interval'   => 10,
        ],
    ];
    return $plans[$plan] ?? $plans['free'];
}

/** 角色 → 额度档位：管理员（含超管）永久不限，其余按 free */
function export_role_plan(string $role): string
{
    return in_array($role, ['admin', 'super_admin'], true) ? 'admin' : 'free';
}

/** 当前生效的限免授权（无则 null；表未迁移时按无授权处理） */
function export_active_grant(PDO $pdo, int $uid): ?array
{
    $now = (new DateTime('now', new DateTimeZone('Asia/Shanghai')))->format('Y-m-d H:i:s');
    try {
        $stmt = $pdo->prepare(
            'SELECT id, starts_at, expires_at, note FROM export_quota_grants
             WHERE user_id = ? AND starts_at <= ? AND expires_at >= ?
             ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute([$uid, $now, $now]);
        $row = $stmt->fetch();
        return $row ?: null;
    } catch (Throwable $e) {
        error_log('[EXPORT_GRANT] ' . $e->getMessage());
        return null;
    }
}

/**
 * 解析用户档位：管理员永久不限 → 限免期内按订阅档 → 生效订阅 → free。
 * 会员体系（W10）的数字来自 plans.limits_json，接口层不用改。
 */
function export_plan_for_user(PDO $pdo, int $uid): string
{
    if ($uid <= 0) return 'free';
    $stmt = $pdo->prepare('SELECT role FROM users WHERE id = ?');
    $stmt->execute([$uid]);
    $role = (string)($stmt->fetchColumn() ?: '');

    if (export_role_plan($role) === 'admin') return 'admin';
    if (export_active_grant($pdo, $uid)) return 'granted';
    return billing_plan_code_for_user($pdo, $uid);
}

/**
 * 用户实际生效的导出额度：内置档位 + plans.limits_json 覆盖。
 * 管理员 / 限免档不受订阅影响，仍走内置常量。
 */
function export_quota_for(PDO $pdo, string $plan): array
{
    $quota = export_quota($plan);
    if (!in_array($plan, ['free', 'creator', 'pro', 'team'], true)) return $quota;

    $row = billing_plan($pdo, $plan);
    if (!$row) return $quota;

    $limits = billing_plan_limits($row)['export'];
    if (!$limits) return $quota;

    $quota = array_merge($quota, $limits);
    if (!is_array($quota['variants'] ?? null) || !$quota['variants']) {
        $quota['variants'] = ['preview', 'thumb'];
    }
    return $quota;
}

/** 距次日 00:00（Asia/Shanghai）的秒数，用于 429 的 retry_after */
function export_retry_after(): int
{
    $tz   = new DateTimeZone('Asia/Shanghai');
    $now  = new DateTime('now', $tz);
    $next = new DateTime('tomorrow', $tz);
    return max(1, $next->getTimestamp() - $now->getTimestamp());
}

/** 当日 00:00（Asia/Shanghai）的 MySQL DATETIME 字符串 */
function export_day_start(): string
{
    $tz = new DateTimeZone('Asia/Shanghai');
    return (new DateTime('today', $tz))->format('Y-m-d H:i:s');
}

/**
 * 是否允许打包。$row 需含 tier / commercial_ok（来自 licenses 表）。
 * Apache-2.0 也在此放行，由清单里的 NOTICE 段满足其保留声明要求。
 */
function export_license_exportable(array $row): bool
{
    return (int)($row['tier'] ?? 9) === 0 && (int)($row['commercial_ok'] ?? 0) === 1;
}

/** 清单里是否需要 Apache NOTICE 段 */
function export_needs_notice(array $rows): bool
{
    foreach ($rows as $row) {
        if (($row['license_code'] ?? '') === 'apache-2') return true;
    }
    return false;
}

/**
 * 打包前的校验。返回 null 表示通过；否则返回可直接 json_out 的结构。
 * 顺序：数量 → 许可 → 体积。
 */
function export_validate_pack(array $rows, array $quota): ?array
{
    $count = count($rows);
    if ($count === 0) {
        return ['status' => 422, 'body' => ['ok' => false, 'code' => 'no_items', 'msg' => '请至少选择 1 件素材']];
    }
    if ($count > (int)$quota['items_per_pack']) {
        return ['status' => 422, 'body' => [
            'ok' => false,
            'code' => 'too_many_items',
            'msg' => '单次最多打包 ' . (int)$quota['items_per_pack'] . ' 件素材',
            'limit' => (int)$quota['items_per_pack'],
        ]];
    }
    foreach ($rows as $row) {
        if (!export_license_exportable($row)) {
            return ['status' => 422, 'body' => [
                'ok' => false,
                'code' => 'license_not_exportable',
                'msg' => '该许可不允许站内打包导出：' . (string)($row['license_name'] ?? $row['license_code'] ?? '未知许可'),
                'asset_id' => (int)($row['id'] ?? 0),
            ]];
        }
    }
    $bytes = 0;
    foreach ($rows as $row) {
        $bytes += (int)($row['file_bytes'] ?? 0);
    }
    if ($bytes > (int)$quota['max_bytes']) {
        return ['status' => 413, 'body' => [
            'ok' => false,
            'code' => 'pack_too_large',
            'msg' => '打包体积超出上限，请减少素材数量',
            'limit_bytes' => (int)$quota['max_bytes'],
        ]];
    }
    return null;
}

/** 当日已用导出次数 */
function export_pack_day_count(PDO $pdo, int $uid): int
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM export_packs WHERE user_id = ? AND status = 'done' AND created_at >= ?");
    $stmt->execute([$uid, export_day_start()]);
    return (int)$stmt->fetchColumn();
}

/** 最近一次成功导出的时间戳（无记录返回 0） */
function export_pack_last_ts(PDO $pdo, int $uid): int
{
    $stmt = $pdo->prepare("SELECT created_at FROM export_packs WHERE user_id = ? AND status = 'done' ORDER BY id DESC LIMIT 1");
    $stmt->execute([$uid]);
    $raw = $stmt->fetchColumn();
    if (!$raw) return 0;
    $ts = strtotime((string)$raw);
    return $ts === false ? 0 : $ts;
}

function export_h(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** 压缩包内的文件名：保留中英文与数字，其余替换为下划线 */
function export_safe_filename(string $title, int $id, string $ext): string
{
    $name = preg_replace('/[^\p{Han}\p{L}\p{N}_-]+/u', '_', $title) ?? '';
    $name = trim($name, '_');
    if ($name === '') $name = 'asset';
    $name = mb_substr($name, 0, 40, 'UTF-8');
    $ext  = preg_replace('/[^a-z0-9]/i', '', $ext) ?: 'bin';
    return $id . '-' . $name . '.' . $ext;
}

/** 清单公共字段，HTML 与 TXT 共用，避免两处口径漂移 */
function export_manifest_rows(array $rows): array
{
    $out = [];
    foreach ($rows as $row) {
        $out[] = [
            'title'       => (string)($row['title'] ?? ''),
            'author'      => (string)($row['author'] ?? ''),
            'source'      => (string)($row['source_name'] ?? ''),
            'source_url'  => (string)($row['source_url'] ?? ''),
            'license'     => (string)($row['license_name'] ?? $row['license_code'] ?? ''),
            'license_url' => (string)($row['license_url'] ?? ''),
            'attribution' => (int)($row['attribution_required'] ?? 0) === 1,
            'file'        => (string)($row['pack_file'] ?? ''),
        ];
    }
    return $out;
}

const EXPORT_MANIFEST_DISCLAIMER = '本清单由系统根据来源元数据生成，不构成法律意见。';

/**
 * 授权清单（HTML）：可直接在浏览器里打印成 PDF。
 *
 * 为什么不是直接生成 PDF：零依赖写含中文的 PDF 需要内嵌 CJK 字体，
 * 成本与风险都超过本期收益；HTML 带打印样式可得到同等交付物，且文本可复制。
 */
function export_manifest_html(array $rows, string $generatedAt, string $plan): string
{
    $items = export_manifest_rows($rows);
    $rowsHtml = '';
    foreach ($items as $i => $item) {
        $attr = $item['attribution'] ? '需署名' : '无需署名';
        $source = $item['source_url'] !== ''
            ? '<a href="' . export_h($item['source_url']) . '">' . export_h($item['source_url']) . '</a>'
            : '—';
        $rowsHtml .= '<tr>'
            . '<td>' . ($i + 1) . '</td>'
            . '<td>' . export_h($item['title'])
            . ($item['file'] === '' ? '<br><span class="sub">未包含文件（来源仅提供外链）</span>' : '')
            . '</td>'
            . '<td>' . export_h($item['author']) . '</td>'
            . '<td>' . export_h($item['source']) . '</td>'
            . '<td>' . export_h($item['license']) . '<br><span class="sub">' . $attr . '</span></td>'
            . '<td class="url">' . $source . '</td>'
            . '</tr>';
    }

    $notice = '';
    if (export_needs_notice($rows)) {
        $notice = '<section class="notice"><h2>Apache License 2.0 NOTICE</h2>'
            . '<p>本包内含以 Apache License 2.0 授权的素材。再分发时请保留本清单、原许可声明与来源链接；'
            . '如原项目自带 NOTICE 文件，请一并保留。</p></section>';
    }

    return '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8">'
        . '<title>素材授权清单</title><style>'
        . 'body{font-family:"PingFang SC","Microsoft YaHei",sans-serif;margin:32px;color:#1c1c1c}'
        . 'h1{font-size:20px;margin:0 0 6px}'
        . '.meta{color:#666;font-size:12px;margin:0 0 18px}'
        . 'table{border-collapse:collapse;width:100%;font-size:12px}'
        . 'th,td{border:1px solid #ccc;padding:6px 8px;text-align:left;vertical-align:top}'
        . 'th{background:#f4f4f4}'
        . '.sub{color:#777}.url{word-break:break-all}'
        . '.notice{margin-top:18px;font-size:12px}'
        . 'footer{margin-top:20px;color:#666;font-size:11px}'
        . '@media print{body{margin:12mm}thead{display:table-header-group}}'
        . '</style></head><body>'
        . '<h1>素材授权清单</h1>'
        . '<p class="meta">生成时间：' . export_h($generatedAt) . '　素材数量：' . count($items)
        . '　额度档位：' . export_h($plan) . '</p>'
        . '<table><thead><tr><th>#</th><th>标题</th><th>作者</th><th>来源</th><th>许可</th><th>来源链接</th></tr></thead>'
        . '<tbody>' . $rowsHtml . '</tbody></table>'
        . $notice
        . '<footer>' . export_h(EXPORT_MANIFEST_DISCLAIMER) . '　陆筒分享</footer>'
        . '</body></html>';
}

/** 授权清单（纯文本）：给法务/表格工具复制用 */
function export_manifest_text(array $rows, string $generatedAt, string $plan): string
{
    $items = export_manifest_rows($rows);
    $lines = [
        '素材授权清单',
        '生成时间：' . $generatedAt,
        '素材数量：' . count($items),
        '额度档位：' . $plan,
        str_repeat('-', 60),
    ];
    foreach ($items as $i => $item) {
        $lines[] = ($i + 1) . '. ' . $item['title'];
        $lines[] = '   作者：' . ($item['author'] !== '' ? $item['author'] : '—');
        $lines[] = '   来源：' . ($item['source'] !== '' ? $item['source'] : '—');
        $lines[] = '   许可：' . $item['license'] . ($item['attribution'] ? '（需署名）' : '（无需署名）');
        $lines[] = '   链接：' . ($item['source_url'] !== '' ? $item['source_url'] : '—');
        $lines[] = '   许可原文：' . ($item['license_url'] !== '' ? $item['license_url'] : '—');
        $lines[] = '   包内文件：' . ($item['file'] !== '' ? $item['file'] : '未包含（来源仅提供外链）');
    }
    if (export_needs_notice($rows)) {
        $lines[] = str_repeat('-', 60);
        $lines[] = 'Apache License 2.0 NOTICE：再分发时请保留本清单、原许可声明与来源链接。';
    }
    $lines[] = str_repeat('-', 60);
    $lines[] = EXPORT_MANIFEST_DISCLAIMER;
    return implode("\n", $lines) . "\n";
}

/* ============================================================
   授权清单 PDF（零依赖）
   ------------------------------------------------------------
   为什么用「GD 渲染整页 → JPEG → PDF」而不是内嵌 CJK 字体：
   纯 PHP 子集化 TrueType 要自写字体解析，风险与体积都不划算。
   服务器已有 GD + Noto Sans CJK，把每页按 150dpi 画成位图再封装，
   PDF 在任何阅读器都能开、中文不会变方块；代价是文字不可复制，
   同一份清单仍提供 licenses.html / licenses.txt 供复制与检索。
   ============================================================ */

const EXPORT_PDF_FONT_CANDIDATES = [
    '/usr/share/fonts/opentype/noto/NotoSansCJK-Regular.ttc',
    '/usr/share/fonts/opentype/noto/NotoSansCJK-Bold.ttc',
    '/usr/share/fonts/truetype/noto/NotoSansCJK-Regular.ttc',
    'C:\\Windows\\Fonts\\msyh.ttc',
    'C:\\Windows\\Fonts\\simhei.ttf',
    '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
];

function export_pdf_font_path(): ?string
{
    static $found = false;
    if ($found !== false) return $found;
    foreach (EXPORT_PDF_FONT_CANDIDATES as $path) {
        if (is_file($path)) {
            $found = $path;
            return $found;
        }
    }
    $found = null;
    return null;
}

/** GD 与中文字体任一缺失时 PDF 不可用，调用方回退到 HTML/TXT */
function export_pdf_available(): bool
{
    return extension_loaded('gd') && function_exists('imagettftext') && export_pdf_font_path() !== null;
}

/**
 * 一页 A4 画布（1240×1754 ≈ 150dpi），负责换行、分页与页脚。
 * 颜色统一走调色板，避免每页重复 allocate。
 */
final class ExportPdfCanvas
{
    public const W = 1240;
    public const H = 1754;
    private const MARGIN = 96;
    private const FOOTER = 70;

    private string $font;
    private array $pages = [];
    private $img = null;
    private int $y = 0;
    private int $pageNo = 0;
    private $cBlack = null;
    private $cDim = null;
    private $cLine = null;
    private $cWarn = null;

    public function __construct(string $font)
    {
        $this->font = $font;
    }

    private static function lineHeight(int $size): int
    {
        return (int)round($size * 1.62);
    }

    private function newPage(): void
    {
        $this->flushPage();
        $this->pageNo++;
        $this->img = imagecreatetruecolor(self::W, self::H);
        $white = imagecolorallocate($this->img, 255, 255, 255);
        imagefill($this->img, 0, 0, $white);
        $this->cBlack = imagecolorallocate($this->img, 28, 30, 38);
        $this->cDim = imagecolorallocate($this->img, 106, 110, 124);
        $this->cLine = imagecolorallocate($this->img, 206, 210, 222);
        $this->cWarn = imagecolorallocate($this->img, 158, 92, 32);
        $this->y = self::MARGIN;
    }

    private function flushPage(): void
    {
        if ($this->img === null) return;
        imagettftext($this->img, 14, 0, (int)(self::W / 2) - 24, self::H - 38, $this->cDim, $this->font, '第 ' . $this->pageNo . ' 页');
        ob_start();
        imagejpeg($this->img, null, 78);
        $data = (string)ob_get_clean();
        $this->pages[] = ['data' => $data, 'w' => self::W, 'h' => self::H];
        imagedestroy($this->img);
        $this->img = null;
    }

    /** 按像素宽度逐字换行；CJK 没有空格，必须按字符累积测量 */
    private function wrap(string $text, int $size, int $maxWidth): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\n|\r/', $text) as $para) {
            if ($para === '') {
                $out[] = '';
                continue;
            }
            $chars = preg_split('//u', $para, -1, PREG_SPLIT_NO_EMPTY);
            if (!is_array($chars)) $chars = [$para];
            $line = '';
            foreach ($chars as $ch) {
                $try = $line . $ch;
                $box = imagettfbbox($size, 0, $this->font, $try);
                $width = $box === false ? 0 : abs($box[2] - $box[0]);
                if ($line !== '' && $width > $maxWidth) {
                    $out[] = $line;
                    $line = $ch;
                } else {
                    $line = $try;
                }
            }
            $out[] = $line;
        }
        return $out;
    }

    private function text(string $text, int $size, string $tone, int $gap = 10): void
    {
        if ($this->img === null) $this->newPage();
        $color = $this->tone($tone);
        $lh = self::lineHeight($size);
        $bottom = self::H - self::MARGIN - self::FOOTER;
        foreach ($this->wrap($text, $size, self::W - self::MARGIN * 2) as $line) {
            if ($this->y + $lh > $bottom) $this->newPage();
            $this->y += $lh;
            if ($line !== '') {
                imagettftext($this->img, $size, 0, self::MARGIN, $this->y, $color, $this->font, $line);
            }
        }
        $this->y += $gap;
    }

    /** 颜色必须在 newPage() 之后取，否则首次调用会拿到 null */
    private function tone(string $tone): int
    {
        if ($tone === 'dim') return (int)$this->cDim;
        if ($tone === 'warn') return (int)$this->cWarn;
        return (int)$this->cBlack;
    }

    public function title(string $text): void
    {
        $this->text($text, 34, 'black', 18);
    }

    public function item(string $text): void
    {
        $this->text($text, 22, 'black', 8);
    }

    public function meta(string $text): void
    {
        $this->text($text, 17, 'dim', 6);
    }

    public function url(string $text): void
    {
        $this->text($text, 15, 'dim', 4);
    }

    public function warn(string $text): void
    {
        $this->text($text, 15, 'warn', 4);
    }

    public function rule(): void
    {
        if ($this->img === null) $this->newPage();
        $this->y += 12;
        imageline($this->img, self::MARGIN, $this->y, self::W - self::MARGIN, $this->y, $this->cLine);
        $this->y += 16;
    }

    /** @return array<int, array{data:string,w:int,h:int}> */
    public function finish(): array
    {
        $this->flushPage();
        return $this->pages;
    }
}

/** 把逐页 JPEG 封装成最小 PDF（每页整幅绘制，DCTDecode 直接嵌入） */
function export_pdf_from_jpegs(array $pages): string
{
    $pageW = 595.28;
    $pageH = 841.89;
    $objects = [];
    $pageIds = [];
    $id = 3;

    foreach ($pages as $page) {
        $pageId = $id++;
        $imgId = $id++;
        $contentId = $id++;
        $objects[$pageId] = sprintf(
            '<</Type/Page/Parent 2 0 R/MediaBox[0 0 %.2F %.2F]/Resources<</XObject<</Im0 %d 0 R>>>>/Contents %d 0 R>>',
            $pageW,
            $pageH,
            $imgId,
            $contentId
        );
        $objects[$imgId] = '<< /Type /XObject /Subtype /Image /Width ' . (int)$page['w']
            . ' /Height ' . (int)$page['h']
            . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '
            . strlen($page['data']) . " >>\nstream\n" . $page['data'] . "\nendstream";
        $content = "q\n" . sprintf('%.2F 0 0 %.2F 0 0 cm', $pageW, $pageH) . "\n/Im0 Do\nQ";
        $objects[$contentId] = "<< /Length " . strlen($content) . " >>\nstream\n" . $content . "\nendstream";
        $pageIds[] = $pageId;
    }

    $objects[1] = '<</Type/Catalog/Pages 2 0 R>>';
    $objects[2] = '<</Type/Pages/Kids[' . implode(' ', array_map(static fn (int $i): string => $i . ' 0 R', $pageIds))
        . ']/Count ' . count($pageIds) . '>>';
    ksort($objects);

    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offsets = [];
    foreach ($objects as $objId => $body) {
        $offsets[$objId] = strlen($pdf);
        $pdf .= $objId . " 0 obj\n" . $body . "\nendobj\n";
    }

    $maxId = (int)max(array_keys($objects));
    $xrefPos = strlen($pdf);
    $pdf .= 'xref' . "\n0 " . ($maxId + 1) . "\n0000000000 65535 f \n";
    for ($i = 1; $i <= $maxId; $i++) {
        $pdf .= isset($offsets[$i])
            ? sprintf("%010d 00000 n \n", $offsets[$i])
            : "0000000000 65535 f \n";
    }
    $pdf .= "trailer\n<</Size " . ($maxId + 1) . "/Root 1 0 R>>\nstartxref\n" . $xrefPos . "\n%%EOF";

    return $pdf;
}

/**
 * 授权清单 PDF；GD 或中文字体不可用时返回 null，调用方跳过该文件。
 */
function export_manifest_pdf(array $rows, string $generatedAt, string $plan): ?string
{
    if (!export_pdf_available()) return null;

    $items = export_manifest_rows($rows);
    $canvas = new ExportPdfCanvas((string)export_pdf_font_path());

    $canvas->title('素材授权清单');
    $canvas->meta('生成时间：' . $generatedAt . '　素材数量：' . count($items) . '　额度档位：' . $plan);
    $canvas->rule();

    foreach ($items as $i => $item) {
        $canvas->item(($i + 1) . '. ' . ($item['title'] !== '' ? $item['title'] : '（无标题）'));
        $canvas->meta('作者：' . ($item['author'] !== '' ? $item['author'] : '—')
            . '　来源：' . ($item['source'] !== '' ? $item['source'] : '—'));
        $canvas->meta('许可：' . ($item['license'] !== '' ? $item['license'] : '—')
            . ($item['attribution'] ? '（需署名）' : '（无需署名）'));
        if ($item['source_url'] !== '') $canvas->url('来源链接：' . $item['source_url']);
        if ($item['license_url'] !== '') $canvas->url('许可原文：' . $item['license_url']);
        if ($item['file'] !== '') {
            $canvas->url('包内文件：' . $item['file']);
        } else {
            $canvas->warn('未包含文件（来源仅提供外链）');
        }
        $canvas->rule();
    }

    if (export_needs_notice($rows)) {
        $canvas->item('Apache License 2.0 NOTICE');
        $canvas->meta('本包内含以 Apache License 2.0 授权的素材。再分发时请保留本清单、原许可声明与来源链接；'
            . '如原项目自带 NOTICE 文件，请一并保留。');
        $canvas->rule();
    }

    $canvas->meta(EXPORT_MANIFEST_DISCLAIMER);

    return export_pdf_from_jpegs($canvas->finish());
}

