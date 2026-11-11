<?php
/**
 * crawler/sources/iconpark.php —— IconPark 适配器（零外呼风险：走 npm 包，不打官方站点）
 *
 * 事实基线（2026-11-11 核对）：
 *  - 包 @icon-park/svg@1.4.2，Apache-2.0，约 787KB / 解包后 5MB
 *  - 元数据：package/icons.json（name / title / category / categoryCN / author / tag[]）
 *  - SVG：package/es/icons/{PascalCase}.js，模块里是**字符串拼接**，
 *    形如 '<svg width="' + props.size + '" ...>'，必须把 props.* 占位替换成默认值
 *  - 首周只存一份原始 SVG（48×48），不做四主题派生
 */

const ICONPARK_TGZ_URL = 'https://registry.npmjs.org/@icon-park/svg/-/svg-1.4.2.tgz';
const ICONPARK_WEB     = 'https://iconpark.oceanengine.com/official';
const ICONPARK_LICENSE = 'https://www.apache.org/licenses/LICENSE-2.0';
const ICONPARK_SIZE    = 48;

/** 源内许可映射 */
function src_license_map(): array {
    return ['*' => 'apache-2'];
}

/** 解压 tgz：优先 PharData，失败回退系统 tar */
function iconpark_untar(string $tgz, string $dir): bool {
    if (class_exists('PharData')) {
        try {
            (new PharData($tgz))->extractTo($dir);
            return true;
        } catch (Throwable $e) {
            error_log('[iconpark] PharData 解包失败，回退 tar：' . $e->getMessage());
        }
    }
    if (function_exists('exec')) {
        $out = [];
        $rc  = 1;
        @exec('tar -xzf ' . escapeshellarg($tgz) . ' -C ' . escapeshellarg($dir) . ' 2>&1', $out, $rc);
        return $rc === 0;
    }
    return false;
}

/** 下载并解包一次，进程内复用 */
function iconpark_pkg(): array {
    static $pkg = null;
    if ($pkg !== null) return $pkg;

    $dir  = sys_get_temp_dir() . '/iconpark_svg_142';
    $json = $dir . '/package/icons.json';

    if (!is_file($json)) {
        $tgz = sys_get_temp_dir() . '/iconpark_svg_142.tgz';
        if (!is_file($tgz) || filesize($tgz) < 100000) {
            $res = http_get(ICONPARK_TGZ_URL, ['raw' => true, 'timeout' => 60, 'retries' => 2]);
            if (!$res['ok'] || strlen($res['body']) < 100000) {
                throw new RuntimeException('iconpark_download_failed: ' . ($res['error'] ?? 'empty_body'));
            }
            if (file_put_contents($tgz, $res['body']) === false) {
                throw new RuntimeException('iconpark_tmp_write_failed');
            }
        }
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('iconpark_mkdir_failed');
        }
        if (!iconpark_untar($tgz, $dir)) {
            throw new RuntimeException('iconpark_untar_failed');
        }
    }

    $icons = json_decode((string)file_get_contents($json), true);
    if (!is_array($icons)) {
        throw new RuntimeException('iconpark_icons_json_invalid');
    }

    $index = [];
    foreach ($icons as $row) {
        if (!is_array($row)) continue;
        $name = (string)($row['name'] ?? '');
        if ($name !== '') $index[$name] = $row;
    }
    if ($index === []) {
        throw new RuntimeException('iconpark_icons_empty');
    }

    $pkg = ['dir' => $dir, 'icons' => array_values($index), 'index' => $index];
    return $pkg;
}

/**
 * 把 props.* 占位替换成 IconPark 默认主题值。
 * 未识别的 props 键替换为空串，避免留下非法 JS 片段。
 */
function iconpark_fill_props(string $svg): string {
    $map = [
        'size'            => (string)ICONPARK_SIZE,
        'colors[0]'       => '#333333',
        'colors[1]'       => '#2F88FF',
        'strokeColors[0]' => '#333333',
        'strokeColors[1]' => '#2F88FF',
        'strokeWidth'     => '4',
        'strokeLinecap'   => 'round',
        'strokeLinejoin'  => 'round',
    ];

    $out = preg_replace_callback(
        '/\'\s*\+\s*props\.([A-Za-z0-9_\[\]]+)\s*\+\s*\'/',
        function (array $m) use ($map): string {
            return $map[$m[1]] ?? '';
        },
        $svg
    );
    if ($out === null) $out = $svg;

    // ES 模块里标签之间是字符串拼接（'...>' + '<...'），抽出来后要清掉连接符
    $out = preg_replace('/\'\s*\+\s*\'/', '', $out);

    return $out ?? '';
}

/** kebab-case 图标名 → 包内 PascalCase 文件名 */
function iconpark_pascal(string $name): string {
    $parts = array_filter(explode('-', $name), fn($p) => $p !== '');
    return implode('', array_map(fn($p) => ucfirst($p), $parts));
}

/** 从 es/icons 模块里抽 SVG 并填默认值；失败返回空串 */
function iconpark_read_svg(string $dir, string $name): string {
    $file = $dir . '/package/es/icons/' . iconpark_pascal($name) . '.js';
    if (!is_file($file)) return '';

    $js = (string)file_get_contents($file);
    if (!preg_match('/<svg[\s\S]*?<\/svg>/', $js, $m)) return '';

    return iconpark_fill_props($m[0]);
}

/**
 * 发现：按 icons.json 顺序返回全部图标名。
 * cursor 用图标名，恢复时从该名之后继续。
 */
function src_discover(array $ctx): array {
    $pkg    = iconpark_pkg();
    $limit  = max(1, (int)($ctx['limit'] ?? 200));
    $cursor = (string)($ctx['cursor'] ?? '');

    $out     = [];
    $started = ($cursor === '');
    foreach ($pkg['icons'] as $icon) {
        $name = (string)($icon['name'] ?? '');
        if ($name === '') continue;

        if (!$started) {
            if ($name === $cursor) $started = true;
            continue;
        }

        $out[] = ['source_asset_id' => $name, 'cursor' => $name];
        if (count($out) >= $limit) break;
    }
    return $out;
}

/** 详情：元数据 + 抽好的 SVG 字符串 */
function src_detail(string $id): array {
    $pkg  = iconpark_pkg();
    $meta = $pkg['index'][$id] ?? null;
    if (!is_array($meta)) return [];

    $svg = iconpark_read_svg($pkg['dir'], $id);
    if ($svg === '') return [];

    return ['meta' => $meta, 'svg' => $svg];
}

/**
 * 映射为 assets 行，并把 SVG 落到 uploads/share/iconpark/。
 * 落盘失败或缺少作者（Apache-2.0 必须署名）→ blocked。
 */
function src_normalize(array $raw, int $sourceId): array {
    $meta = $raw['meta'] ?? [];
    $svg  = (string)($raw['svg'] ?? '');
    $name = (string)($meta['name'] ?? '');

    $title  = norm_text($meta['title'] ?? '', 255, $name !== '' ? $name : 'Untitled');
    $author = norm_text($meta['author'] ?? '', 128);

    $row = [
        'source_id'       => $sourceId,
        'source_asset_id' => $name,
        'kind'            => 'icon',
        'title'           => $title,
        'author'          => $author,
        'license_code'    => 'apache-2',
        'license_url'     => ICONPARK_LICENSE,
        'source_url'      => ICONPARK_WEB,
        'original_url'    => null,
        'thumb_path'      => null,
        'width'           => ICONPARK_SIZE,
        'height'          => ICONPARK_SIZE,
        'bytes'           => strlen($svg),
        'mime'            => 'image/svg+xml',
    ];

    $safe = preg_replace('/[^a-z0-9\-]/', '', strtolower($name)) ?? '';
    if ($safe === '' || $svg === '') {
        return $row + ['status' => 'blocked', 'reject_reason' => 'parse_failed'];
    }

    $relPath = '/uploads/share/iconpark/' . $safe . '.svg';
    $root    = dirname(__DIR__, 2);   // crawler/sources → 项目根
    $absPath = $root . $relPath;

    if ($author === '') {
        return $row + ['status' => 'blocked', 'reject_reason' => 'missing_author'];
    }

    $dir = dirname($absPath);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        return $row + ['status' => 'blocked', 'reject_reason' => 'file_write_failed'];
    }
    if (file_put_contents($absPath, $svg) === false) {
        return $row + ['status' => 'blocked', 'reject_reason' => 'file_write_failed'];
    }
    $row['thumb_path'] = $relPath;

    $tags = array_merge(
        norm_list($meta['categoryCN'] ?? ''),
        norm_list($meta['category'] ?? ''),
        norm_list($meta['tag'] ?? '')
    );

    $row['tags']  = array_values(array_unique($tags));
    $row['files'] = [[
        'variant' => 'original',
        'format'  => 'svg',
        'width'   => ICONPARK_SIZE,
        'height'  => ICONPARK_SIZE,
        'bytes'   => strlen($svg),
        'path'    => $relPath,
    ]];

    return $row;
}
