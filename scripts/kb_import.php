<?php
/**
 * W7 · 知识库批量导入
 *
 * 用法（站点根目录）：
 *   php scripts/kb_import.php --source=openalex --limit=150 --dry-run
 *   php scripts/kb_import.php --source=seed --file=data/kb_seed.json --dry-run
 *   php scripts/kb_import.php --source=openalex --limit=150 --yes
 *
 * 合规：每条必须有 title / author / license_code / source_url；缺一即跳过并打印原因。
 * 幂等：kb_entries 按 title、kb_docs 按 entry_id 复用，重复执行只更新内容并重建切片。
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../api/kb_chunk_lib.php';

error_reporting(E_ALL);
ini_set('display_errors', '1');

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("本脚本仅允许 CLI 执行\n");
}

$source  = '';
$file    = '';
$limit   = 50;
$dryRun  = false;
$doYes   = false;

foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--source=')) {
        $source = strtolower(substr($arg, 9));
    } elseif (str_starts_with($arg, '--file=')) {
        $file = substr($arg, 7);
    } elseif (str_starts_with($arg, '--limit=')) {
        $limit = max(1, (int)substr($arg, 8));
    } elseif ($arg === '--dry-run') {
        $dryRun = true;
    } elseif ($arg === '--yes' || $arg === '-y') {
        $doYes = true;
    } elseif ($arg === '--help' || $arg === '-h') {
        echo "用法: php scripts/kb_import.php --source=openalex|seed [--limit=N] [--file=路径] [--dry-run|--yes]\n";
        exit(0);
    } else {
        echo "未知参数: {$arg}\n";
        exit(1);
    }
}

if (!in_array($source, ['openalex', 'seed'], true)) {
    echo "--source 必须是 openalex 或 seed\n";
    exit(1);
}
if ($dryRun && $doYes) {
    echo "--dry-run 与 --yes 不能同时使用\n";
    exit(1);
}

$items = $source === 'openalex'
    ? kb_openalex_items($limit)
    : kb_seed_items($file, $limit);

if ($items === []) {
    echo "没有取到可导入的条目\n";
    exit(1);
}

$pdo = $doYes ? db() : null;
$stat = ['ok' => 0, 'updated' => 0, 'skipped' => 0, 'chunks' => 0];

foreach ($items as $item) {
    $missing = kb_item_missing_fields($item);
    if ($missing !== []) {
        echo '跳过「' . ($item['title'] ?? '(无标题)') . '」：缺 ' . implode('/', $missing) . "\n";
        $stat['skipped']++;
        continue;
    }

    $chunks = kb_chunk_split((string)$item['content']);
    $stat['chunks'] += count($chunks);
    echo '· ' . $item['title'] . ' → ' . count($chunks) . " 片\n";

    if (!$doYes) {
        $stat['ok']++;
        continue;
    }

    try {
        $pdo->beginTransaction();
        $entryId = kb_upsert_entry($pdo, $item);
        $docId   = kb_upsert_doc($pdo, $entryId, $item);
        kb_replace_chunks($pdo, $docId, $chunks);
        $pdo->commit();
        $stat['ok']++;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo '  导入失败：' . $e->getMessage() . "\n";
        $stat['skipped']++;
    }
}

echo str_repeat('-', 56) . "\n";
echo "可导入 {$stat['ok']} 条 / 跳过 {$stat['skipped']} 条 / 切片 {$stat['chunks']} 片";
echo ($dryRun || !$doYes) ? "（预览，未写库）\n" : "\n";
exit($stat['skipped'] > 0 && $stat['ok'] === 0 ? 1 : 0);

/* ============================================================
 * 数据源：OpenAlex 论文元数据（CC0）
 * ============================================================ */
function kb_openalex_items(int $limit): array
{
    // 按主题取，避免默认排序全是医学/生物高被引论文，和素材/许可/设计/AI 的知识库定位无关
    $topics = [
        'open access licensing',
        'creative commons',
        'copyright law',
        'digital image retrieval',
        'design creativity',
        'generative artificial intelligence',
        'retrieval augmented generation',
        'knowledge graph',
        'vector search',
        'font licensing',
    ];

    $items = [];
    $seen = [];
    $perPage = 50;

    foreach ($topics as $topic) {
        if (count($items) >= $limit) break;

        $url = 'https://api.openalex.org/works?'
            . http_build_query([
                'filter'   => 'has_abstract:true,is_oa:true',
                'search'   => $topic,
                'per-page' => $perPage,
                'select'   => 'id,doi,title,publication_year,authorships,primary_location,abstract_inverted_index,open_access',
            ]);

        $json = kb_http_json($url);
        if ($json === null || empty($json['results'])) continue;

        foreach ($json['results'] as $work) {
            $workId = (string)($work['id'] ?? '');
            if ($workId !== '' && isset($seen[$workId])) continue;

            $item = kb_openalex_normalize($work);
            if ($item === null) continue;
            if (isset($seen[$item['source_url']])) continue;

            if ($workId !== '') $seen[$workId] = true;
            $seen[$item['source_url']] = true;
            $items[] = $item;

            if (count($items) >= $limit) break;
        }

        usleep(250000);
    }

    return $items;
}

function kb_openalex_normalize(array $work): ?array
{
    $title = trim((string)($work['title'] ?? ''));
    if ($title === '') return null;

    $authors = [];
    foreach (($work['authorships'] ?? []) as $ship) {
        $name = trim((string)($ship['author']['display_name'] ?? ''));
        if ($name !== '') $authors[] = $name;
    }
    $author = $authors === []
        ? 'OpenAlex'
        : implode(', ', array_slice($authors, 0, 4)) . (count($authors) > 4 ? ' 等' : '');

    $abstract = kb_openalex_abstract($work['abstract_inverted_index'] ?? []);
    $year     = (int)($work['publication_year'] ?? 0);
    $doi      = (string)($work['doi'] ?? '');
    $workUrl  = (string)($work['id'] ?? '');
    $sourceUrl = $doi !== '' ? $doi : $workUrl;
    if ($sourceUrl === '') return null;

    $journal = (string)($work['primary_location']['source']['display_name'] ?? '');
    $licenseRaw = (string)($work['primary_location']['license'] ?? '');
    $licenseCode = kb_map_license($licenseRaw);

    $summary = $abstract !== ''
        ? mb_substr($abstract, 0, 180, 'UTF-8') . (mb_strlen($abstract, 'UTF-8') > 180 ? '…' : '')
        : '论文元数据条目：' . $title;

    $lines = ['## 基本信息', ''];
    $lines[] = '- 作者：' . $author;
    if ($year > 0) $lines[] = '- 发表年份：' . $year;
    if ($journal !== '') $lines[] = '- 期刊 / 来源：' . $journal;
    if ($doi !== '') $lines[] = '- DOI：' . $doi;
    if ($workUrl !== '') $lines[] = '- OpenAlex：' . $workUrl;
    if ($abstract !== '') {
        $lines[] = '';
        $lines[] = '## 摘要（来源原文）';
        $lines[] = '';
        $lines[] = $abstract;
    }
    $lines[] = '';
    $lines[] = '## 许可与引用';
    $lines[] = '';
    $lines[] = '- 元数据许可：CC0（OpenAlex）';
    $lines[] = '- 原文许可：' . ($licenseRaw !== '' ? $licenseRaw : '以来源页为准');
    $lines[] = '- 引用格式：' . $author . '. ' . $title . '[J]. '
        . ($journal !== '' ? $journal . ', ' : '') . ($year > 0 ? $year . '. ' : '')
        . ($doi !== '' ? $doi : $sourceUrl);

    return [
        'type'         => 'knowledge',
        'title'        => $title,
        'summary'      => $summary,
        'content'      => implode("\n", $lines),
        'author'       => $author,
        'license_code' => $licenseCode,
        'tags'         => ['论文', '开放获取'],
        'doc_type'     => 'paper',
        'publisher'    => 'OpenAlex',
        'language'     => 'en',
        'source_url'   => $sourceUrl,
    ];
}

/** OpenAlex 的摘要以「词 → 位置数组」存储，按位置还原为原顺序。 */
function kb_openalex_abstract($inverted): string
{
    if (!is_array($inverted) || $inverted === []) return '';
    $words = [];
    foreach ($inverted as $word => $positions) {
        if (!is_array($positions)) continue;
        foreach ($positions as $pos) {
            $words[(int)$pos] = (string)$word;
        }
    }
    if ($words === []) return '';
    ksort($words);
    return trim(implode(' ', $words));
}

function kb_map_license(string $raw): string
{
    $raw = strtolower(trim($raw));
    $map = [
        'cc0'       => 'cc0',
        'cc-by'     => 'by',
        'cc-by-sa'  => 'by-sa',
        'cc-by-nc'  => 'by-nc',
        'cc-by-nd'  => 'by-nd',
        'public-domain' => 'pd',
    ];
    return $map[$raw] ?? 'cc0';
}

/* ============================================================
 * 数据源：本地种子 JSON
 * ============================================================ */
function kb_seed_items(string $file, int $limit): array
{
    if ($file === '') {
        echo "--source=seed 需要 --file=路径\n";
        return [];
    }
    $path = str_starts_with($file, '/') || preg_match('/^[A-Za-z]:[\\\\\\/]/', $file)
        ? $file
        : dirname(__DIR__) . '/' . ltrim($file, '/');
    if (!is_file($path)) {
        echo "种子文件不存在：{$path}\n";
        return [];
    }
    $raw = json_decode((string)file_get_contents($path), true);
    if (!is_array($raw)) {
        echo "种子文件不是合法 JSON 数组\n";
        return [];
    }
    $items = [];
    foreach (array_slice($raw, 0, $limit) as $row) {
        if (!is_array($row)) continue;
        // kb_entries.type 只有四种；classic 等来源类型只用于 kb_docs.doc_type
        $entryType = (string)($row['type'] ?? 'knowledge');
        if (!in_array($entryType, ['knowledge', 'tutorial', 'case', 'faq'], true)) {
            $entryType = 'knowledge';
        }
        $items[] = [
            'type'         => $entryType,
            'title'        => trim((string)($row['title'] ?? '')),
            'summary'      => trim((string)($row['summary'] ?? '')),
            'content'      => (string)($row['content'] ?? ''),
            'author'       => trim((string)($row['author'] ?? '陆筒')),
            'license_code' => trim((string)($row['license_code'] ?? 'by')),
            'tags'         => is_array($row['tags'] ?? null) ? $row['tags'] : [],
            'doc_type'     => (string)($row['doc_type'] ?? 'entry'),
            'publisher'    => trim((string)($row['publisher'] ?? '陆筒分享')),
            'language'     => trim((string)($row['language'] ?? 'zh')),
            'source_url'   => trim((string)($row['source_url'] ?? '')),
        ];
    }
    return $items;
}

/* ============================================================
 * 校验与写库
 * ============================================================ */
function kb_item_missing_fields(array $item): array
{
    $required = ['title', 'author', 'license_code', 'source_url'];
    $missing = [];
    foreach ($required as $field) {
        if (!isset($item[$field]) || trim((string)$item[$field]) === '') {
            $missing[] = $field;
        }
    }
    return $missing;
}

function kb_upsert_entry(PDO $pdo, array $item): int
{
    $find = $pdo->prepare('SELECT id FROM kb_entries WHERE title = ? LIMIT 1');
    $find->execute([$item['title']]);
    $id = (int)$find->fetchColumn();
    $tags = json_encode($item['tags'] ?? [], JSON_UNESCAPED_UNICODE);

    if ($id > 0) {
        $up = $pdo->prepare(
            'UPDATE kb_entries SET type = ?, summary = ?, content = ?, author = ?, license_code = ?, tags = ?,
                    status = \'published\', published_at = COALESCE(published_at, NOW())
             WHERE id = ?'
        );
        $up->execute([
            $item['type'], $item['summary'], $item['content'], $item['author'],
            $item['license_code'], $tags, $id,
        ]);
        return $id;
    }

    $ins = $pdo->prepare(
        'INSERT INTO kb_entries (type, title, summary, content, author, license_code, tags, status, published_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, \'published\', NOW())'
    );
    $ins->execute([
        $item['type'], $item['title'], $item['summary'], $item['content'],
        $item['author'], $item['license_code'], $tags,
    ]);
    return (int)$pdo->lastInsertId();
}

function kb_upsert_doc(PDO $pdo, int $entryId, array $item): int
{
    $up = $pdo->prepare(
        'INSERT INTO kb_docs
            (entry_id, doc_type, title, author, publisher, language, license_code, license_url,
             source_url, content, content_hash, status, fetched_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, SHA2(?, 256), \'active\', NOW())
         ON DUPLICATE KEY UPDATE
            doc_type = VALUES(doc_type), title = VALUES(title), author = VALUES(author),
            publisher = VALUES(publisher), language = VALUES(language),
            license_code = VALUES(license_code), content = VALUES(content),
            content_hash = VALUES(content_hash)'
    );
    $up->execute([
        $entryId, $item['doc_type'], $item['title'], $item['author'], $item['publisher'],
        $item['language'], $item['license_code'], '', $item['source_url'],
        $item['content'], $item['content'],
    ]);

    $find = $pdo->prepare('SELECT id FROM kb_docs WHERE entry_id = ? LIMIT 1');
    $find->execute([$entryId]);
    return (int)$find->fetchColumn();
}

function kb_replace_chunks(PDO $pdo, int $docId, array $chunks): void
{
    $pdo->prepare('DELETE FROM kb_chunks WHERE doc_id = ?')->execute([$docId]);
    $ins = $pdo->prepare(
        'INSERT INTO kb_chunks (doc_id, seq, heading, anchor, content, char_count)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    foreach ($chunks as $i => $chunk) {
        $ins->execute([
            $docId, $i + 1, $chunk['heading'], $chunk['anchor'], $chunk['content'], $chunk['char_count'],
        ]);
    }
}

/* ============================================================
 * HTTP
 * ============================================================ */
function kb_http_json(string $url): ?array
{
    $headers = ['Accept: application/json'];
    $ua = 'LutoShareBot/0.1 (+https://luoteng.top/about; contact: 3232762850@qq.com)';
    // 本机 PHP 常缺 CA 包；优先用环境变量指定，其次 php.ini 的 openssl.cafile
    $cafile = (string)(getenv('KB_IMPORT_CAFILE') ?: ini_get('openssl.cafile'));

    // 本机 PHP 可能未启用 curl，退化为 stream 包装（allow_url_fopen 默认开启）
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT      => $ua,
            CURLOPT_HTTPHEADER     => $headers,
        ];
        if ($cafile !== '' && is_file($cafile)) {
            $options[CURLOPT_CAINFO] = $cafile;
        }
        curl_setopt_array($ch, $options);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        if (!is_string($body) || $code !== 200) {
            echo 'OpenAlex 请求失败：HTTP ' . $code . ($err !== '' ? ' / ' . $err : '') . "\n";
            return null;
        }
    } else {
        $ssl = ['verify_peer' => true, 'verify_peer_name' => true];
        if ($cafile !== '' && is_file($cafile)) {
            $ssl['cafile'] = $cafile;
        }
        $ctx = stream_context_create([
            'http' => [
                'method'        => 'GET',
                'timeout'       => 30,
                'header'        => implode("\r\n", array_merge($headers, ['User-Agent: ' . $ua])),
                'ignore_errors' => true,
            ],
            'ssl' => $ssl,
        ]);
        $body = @file_get_contents($url, false, $ctx);
        if (!is_string($body)) {
            echo "OpenAlex 请求失败：stream 读取为空\n";
            return null;
        }
    }

    $json = json_decode($body, true);
    return is_array($json) ? $json : null;
}
