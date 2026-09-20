<?php
/**
 * RAG 一期 · 关键词检索库（BM25）
 * ==================================================================
 * 目标（传智杯优化方案 P0-5 / P0-6）：
 *   把站点公开内容切分成语义段落 → 建关键词索引 → 检索 TOP-K → 重排取 TOP-N
 *   → 注入 AI 客服提示词，并保留「来源」字段供前端做检索溯源（P0-7，W4）。
 *
 * 一期为什么是「纯关键词」：
 *   DeepSeek 官方接口不提供 Embeddings（W3-1~W3-4 实测：/models 无嵌入模型，
 *   /embeddings 与 /v1/embeddings 均 404）。因此一期不引入向量，改用
 *   CJK 二元组（bigram）+ BM25 的等价能力做召回；二期若接入第三方
 *   OpenAI 兼容嵌入端点，直接填充本文件预留的 `vector` 字段即可，
 *   检索链路与语料切分逻辑无需重写（详见文末「预留：嵌入向量层」）。
 *
 * 数据边界（与 site_digest_lib.php 同口径，硬约束）：
 *   只读「访客未登录即可见」的内容——站点配置/导航/已发布作品/启用的小页面/
 *   轮播/启用公告/启用更新日志/小游戏清单/FAQ。
 *   禁止读取 users 隐私字段、submissions、comments 正文、confessions、moods、
 *   notifications、密钥与任何后台配置中的敏感项。
 *
 * 容错约定（与 site_digest_lib.php / ai_cache_lib.php 保持一致）：
 *   - 任何单个数据源失败都不影响整体，错误收集进 errors，绝不抛异常；
 *   - 缓存失败或降级（errors 非空）时不写盘；
 *   - 缓存目录 0700、文件 0600、写时 LOCK_EX、尝试失败静默降级。
 *
 * 本文件不产生任何输出，不做任何写库操作，可安全被 require。
 */

require_once __DIR__ . '/site_digest_lib.php';    // 语料主源（含 config.php / ai_guard_lib.php）
require_once __DIR__ . '/chatbot_prompt_lib.php'; // faq_groups()：FAQ 文案唯一来源

/* ------------------------------------------------------------------ */
/* 常量                                                                */
/* ------------------------------------------------------------------ */

/** 索引缓存有效期（秒）。与 SITE_DIGEST_TTL 同量级：内容变更由 cache_delete_prefix('artworks:') 即时失效 */
define('RAG_INDEX_TTL', 300);

/** 检索结果缓存有效期（秒）。缓存键与查询串 + 过滤条件相关 */
define('RAG_HITS_TTL', 300);

/** 切分：目标段落长度（字符）。方案 P0-5 口径 = 300~500 字 */
define('RAG_CHUNK_MIN', 300);
define('RAG_CHUNK_MAX', 500);

/** 切分：相邻段落的重叠长度（字符），避免答案正好被切断 */
define('RAG_CHUNK_OVERLAP', 80);

/** BM25 参数（k1 控制词频饱和，b 控制长度归一化） */
define('RAG_BM25_K1', 1.2);
define('RAG_BM25_B', 0.75);

/** 标题命中权重：标题里的词对相关性贡献更大 */
define('RAG_TITLE_BOOST', 2.0);

/** 召回条数（候选池）与最终注入条数（P0-6 的 TOP-K / TOP-N） */
define('RAG_TOP_K', 30);
define('RAG_TOP_N', 5);

/** 注入提示词的检索文本预算（字符），与 AI_TOOL_MAX_CHARS(2200) 同量级 */
define('RAG_MAX_CHARS', 2200);

/** 单条作品正文的收录上限（字符），避免个别长文独占索引 */
define('RAG_DOC_BODY_MAX', 1500);

/* ------------------------------------------------------------------ */
/* 缓存：目录式文件缓存（范式沿用 ai_cache_lib.php）                    */
/* ------------------------------------------------------------------ */

/**
 * 缓存目录。
 * 命名空间带 DB_NAME：测试站与生产站可能同机部署，共用临时目录会互相读到对方索引。
 *
 * LUOTENG_RAG_CACHE_DIR 可覆盖目录，仅供自测/压测把缓存隔离到临时路径使用
 * （由运维在 CLI/环境变量中设置，不来自任何用户输入）。
 */
function rag_cache_dir(): string {
    $override = getenv('LUOTENG_RAG_CACHE_DIR');
    if ($override !== false && trim((string)$override) !== '') {
        return rtrim(trim((string)$override), '/\\');
    }
    $ns = defined('DB_NAME') ? DB_NAME : 'default';
    return rtrim(sys_get_temp_dir(), '/\\') . '/rag_cache_' . md5($ns);
}

/** 缓存是否启用（可用 LUOTENG_RAG_CACHE=0 关闭，便于压测真实计算耗时） */
function rag_cache_enabled(): bool {
    $v = getenv('LUOTENG_RAG_CACHE');
    if ($v === false || $v === '') return true;
    return !in_array(strtolower((string)$v), ['0', 'false', 'off', 'no'], true);
}

/** 读缓存：结构损坏则删除文件并返回 null，任何异常都静默降级 */
function rag_cache_read(string $file) {
    if (!rag_cache_enabled() || !is_file($file)) return null;
    try {
        $raw = @file_get_contents($file);
        if ($raw === false || $raw === '') return null;
        $data = json_decode($raw, true);
        if (!is_array($data)) { @unlink($file); return null; }
        return $data;
    } catch (Throwable $e) {
        return null;
    }
}

/** 写缓存：目录 0700 / 文件 0600 / LOCK_EX，失败静默 */
function rag_cache_write(string $file, array $data): void {
    if (!rag_cache_enabled()) return;
    try {
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) return;
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) return;
        if (@file_put_contents($file, $json, LOCK_EX) === false) return;
        @chmod($file, 0600);
    } catch (Throwable $e) {
        // 缓存是加速手段，失败不影响检索
    }
}

/** 清空本库的检索缓存（后台改动内容后可调用；返回删除的文件数） */
function rag_cache_flush(): int {
    $n = 0;
    try {
        $dir = rag_cache_dir();
        if (!is_dir($dir)) return 0;
        $files = @scandir($dir) ?: [];
        foreach ($files as $f) {
            if ($f === '.' || $f === '..') continue;
            if (@unlink($dir . '/' . $f)) $n++;
        }
    } catch (Throwable $e) {
        // 忽略
    }
    return $n;
}

/* ------------------------------------------------------------------ */
/* 文本处理                                                            */
/* ------------------------------------------------------------------ */

/** 安全截断（避免 mb_strimwidth，缺 mbstring 的环境会致命错误） */
function rag_cut(string $text, int $max): string {
    if ($max <= 0) return $text;
    if (mb_strlen($text) <= $max) return $text;
    return rtrim(mb_substr($text, 0, $max - 1)) . '…';
}

/** 压缩空白（保留段落分隔） */
function rag_squeeze(string $text): string {
    $t = preg_replace("/[ \t]+/u", ' ', $text) ?? $text;
    $t = preg_replace("/\n{3,}/u", "\n\n", $t) ?? $t;
    return trim($t);
}

/**
 * 把富文本 / Markdown 正文转成纯文本。
 * 作品正文与公告正文由用户或后台撰写，可能带 HTML 标签或 Markdown 标记，
 * 直接入索引会把「标签符号」变成高频噪声词，也会污染注入提示词。
 */
function rag_plain_text(string $text, int $max = 0): string {
    if (trim($text) === '') return '';
    // 脚本/样式整块去掉
    $t = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', ' ', $text) ?? $text;
    // 换行类标签先转换成换行，保持段落语义
    $t = preg_replace('/<(br|\/p|\/div|\/li|\/h[1-6])\b[^>]*>/i', "\n", $t) ?? $t;
    $t = strip_tags($t);
    $t = html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    // Markdown：图片整块丢弃，链接只留文字，行首 # / > / - 标记去掉
    $t = preg_replace('/!\[[^\]]*\]\([^)]*\)/u', ' ', $t) ?? $t;
    $t = preg_replace('/\[([^\]]*)\]\([^)]*\)/u', '$1', $t) ?? $t;
    $t = preg_replace('/^[ \t]*(#{1,6}|>|[-*+])\s*/mu', '', $t) ?? $t;
    $t = rag_squeeze($t);
    if ($max > 0) $t = rag_cut($t, $max);
    return $t;
}

/**
 * 不可信内容中和（防提示注入，OWASP LLM01）。
 *
 * 语料里作品标题/标签/作者昵称、小页面名称与描述、公告与作品正文都可能由用户撰写，
 * 因此**任何进入索引与提示词的文本都必须先过这一层**。
 * 注意：只在拼装完文本后统一调用一次，避免逐字段调用导致截断点被反复迁移。
 */
function rag_clean(string $text): string {
    if ($text === '') return '';
    return ai_guard_neutralize($text, 0);
}

/* ------------------------------------------------------------------ */
/* 分词（一期关键词方案的核心）                                         */
/* ------------------------------------------------------------------ */

/**
 * 停用词：单字层面的功能词，作为独立 token 会拉高噪声（二元组一般不受影响）。
 * 只影响「单字成词」与长度 1 的字母词，不做 aggressive 过滤，避免漏召回。
 */
function rag_stopwords(): array {
    return ['的', '了', '是', '在', '我', '你', '他', '她', '它', '们', '和', '与', '及',
            '就', '都', '也', '很', '吗', '呢', '吧', '啊', '呀', '哦', '嗯', '把', '被',
            '这', '那', '个', '有', '没', '不', '要', '会', '能', '对', '从', '到', '为'];
}

/**
 * 中文场景下的轻量分词（不引入词典与扩展）。
 *
 * 策略：
 *   1) CJK 连续段 → **二元组（bigram）**；单字段落退化为该单字。
 *      例：「作品集」→ 作品 / 品集。查询「作品在哪」→ 作品 / 品在 / 在哪，
 *      与文档的「作品」命中，无需词典即可获得可用的中文召回。
 *   2) 拉丁字母 / 数字连续段 → 整词（长度 ≥ 2），小写化。
 *      例：「2048」「mahjong」「gallery」。
 *
 * 全角字母数字先转半角，保证「ＱＱ」与「qq」等价。
 *
 * @return string[] 有序（未去重）的 token 列表
 */
function rag_tokenize(string $text): array {
    $text = trim($text);
    if ($text === '') return [];

    // 全角 → 半角（仅字母数字，避免影响中文标点判断）
    $half = @mb_convert_kana($text, 'as', 'UTF-8');
    if (is_string($half) && $half !== '') $text = $half;
    $text = mb_strtolower($text);

    $stop = rag_stopwords();
    $tokens = [];

    // 1) CJK 连续段 → bigram
    if (preg_match_all('/[\x{3400}-\x{4dbf}\x{4e00}-\x{9fff}\x{f900}-\x{faff}]+/u', $text, $m)) {
        foreach ($m[0] as $run) {
            $len = mb_strlen($run);
            if ($len <= 1) {
                if (!in_array($run, $stop, true)) $tokens[] = $run;
                continue;
            }
            for ($i = 0; $i + 1 < $len; $i++) {
                $tokens[] = mb_substr($run, $i, 2);
            }
        }
    }

    // 2) 拉丁 / 数字词
    if (preg_match_all('/[a-z0-9]+/', $text, $m2)) {
        foreach ($m2[0] as $w) {
            if (mb_strlen($w) >= 2) $tokens[] = $w;
        }
    }

    return $tokens;
}

/* ------------------------------------------------------------------ */
/* 切分（语义段落 300~500 字 + 重叠）                                  */
/* ------------------------------------------------------------------ */

/**
 * 把长文本切成 300~500 字的段落，相邻段落保留 RAG_CHUNK_OVERLAP 字重叠。
 *
 * 实现：先按句末标点/换行切成「句单元」，再贪心合并到目标长度；
 * 单句超长时按上限硬切，并同样保留重叠，保证切口处的答案仍可被完整召回。
 *
 * @return string[] 切分结果（已去空白，可能为空数组）
 */
function rag_chunk_text(string $text, ?int $min = null, ?int $max = null, ?int $overlap = null): array {
    $min     = $min     ?? RAG_CHUNK_MIN;
    $max     = $max     ?? RAG_CHUNK_MAX;
    $overlap = $overlap ?? RAG_CHUNK_OVERLAP;
    $max     = max(1, $max);
    $overlap = max(0, min($overlap, (int)floor($max / 2)));

    $text = rag_squeeze($text);
    if ($text === '') return [];
    if (mb_strlen($text) <= $max) return [$text];

    // 句单元：句末标点后切一刀，换行也算边界
    $units = preg_split('/(?<=[。！？!?；;：:\n])/u', $text) ?: [$text];

    $chunks = [];
    $buf    = '';
    $dirty  = false; // 标记 buf 是否包含「新内容」（避免只把重叠尾巴当独立段落输出）

    $flush = function () use (&$buf, &$chunks, &$dirty, $overlap) {
        $t = trim($buf);
        if ($t !== '') $chunks[] = $t;
        $buf   = $overlap > 0 ? mb_substr($t, -$overlap) : '';
        $dirty = false;
    };

    foreach ($units as $unit) {
        $unit = (string)$unit;
        if (trim($unit) === '') continue;

        while ($unit !== '') {
            $bufLen  = mb_strlen($buf);
            $unitLen = mb_strlen($unit);

            // 放得下：直接追加，达到下限就输出一段
            if ($bufLen + $unitLen <= $max) {
                $buf  .= $unit;
                $dirty = true;
                $unit  = '';
                if (mb_strlen($buf) >= $min) $flush();
                break;
            }

            // 放不下：先用当前 unit 的一部分把 buf 补到上限，再切段
            $space = $max - $bufLen;
            if ($space > 0) {
                $buf  .= mb_substr($unit, 0, $space);
                $dirty = true;
                $unit  = mb_substr($unit, $space);
                $flush();
                continue;
            }

            // buf 已满（理论上 flush 后不会发生），兜底切段
            $flush();
        }
    }

    // 收尾：只剩重叠尾巴且没有新内容时不重复输出
    if ($dirty && trim($buf) !== '') $chunks[] = trim($buf);

    return $chunks;
}

/* ------------------------------------------------------------------ */
/* 语料构建                                                            */
/* ------------------------------------------------------------------ */

/**
 * 组装检索语料（**不含缓存**，每次都真实读取；缓存发生在 rag_index() 层）。
 *
 * 主源复用 site_digest()（已含各数据源的独立容错）；在其基础上**加取正文**：
 *   作品 description/content、公告 content、更新日志 content
 * ——这三处此前只被摘要当作标题用，正文对问答价值更高。
 *
 * @return array{docs:array<int,array>, errors:string[], generated_at:string}
 */
function rag_corpus(): array {
    $errors = [];
    $docs   = [];

    $digest = [];
    try {
        $digest = site_digest();
    } catch (Throwable $e) {
        $errors[] = 'digest: ' . $e->getMessage();
    }
    foreach (($digest['errors'] ?? []) as $e) {
        $errors[] = 'digest/' . $e;
    }

    $pdo = null;
    try {
        $pdo = db();
    } catch (Throwable $e) {
        $errors[] = 'db: ' . $e->getMessage();
    }

    // 1) 站点信息
    try {
        $site = $digest['site'] ?? [];
        $parts = [];
        if (!empty($site['site_name'])) $parts[] = '站点名称：' . $site['site_name'];
        if (!empty($site['sub_title'])) $parts[] = '站点简介：' . $site['sub_title'];
        if (!empty($site['domain']))    $parts[] = '站点域名：' . $site['domain'];
        if (!empty($site['owner']))     $parts[] = '站长：' . $site['owner'];
        if (!empty($site['contact_email'])) $parts[] = '联系邮箱：' . $site['contact_email'];
        if (!empty($site['contact_qq']))    $parts[] = 'QQ 群：' . $site['contact_qq'];
        if (!empty($site['icp']))       $parts[] = 'ICP 备案：' . $site['icp'];
        $st = $digest['status'] ?? [];
        if (!empty($st['closed'])) {
            $parts[] = '当前站点处于维护状态' . (!empty($st['announcement']) ? '：' . $st['announcement'] : '');
        }
        if ($parts) {
            $docs[] = rag_doc('site', 'site', '站点信息', '/', '', [], '', 'public', implode("\n", $parts));
        }
    } catch (Throwable $e) {
        $errors[] = 'site: ' . $e->getMessage();
    }

    // 2) 导航栏目（逐项一条，便于「作品集在哪」这类问法直接命中）
    try {
        foreach (($digest['nav'] ?? []) as $nav) {
            $label = (string)($nav['label'] ?? '');
            $path  = (string)($nav['path'] ?? ($nav['url'] ?? ''));
            if ($label === '') continue;
            $docs[] = rag_doc(
                'nav:' . $label, 'nav', '导航：' . $label, $path, '', [], '', 'active',
                "导航栏目「{$label}」的地址是 {$path}，可从站点顶部导航进入。"
            );
        }
    } catch (Throwable $e) {
        $errors[] = 'nav: ' . $e->getMessage();
    }

    // 3) FAQ（唯一来源 faq_groups()，与兜底回复共用同一份文案）
    try {
        foreach (faq_groups() as $i => $g) {
            $kw = array_map('strval', (array)($g['kw'] ?? []));
            $docs[] = rag_doc(
                'faq:' . $i, 'faq', '常见问题：' . ($kw[0] ?? '提问'),
                rag_faq_url((int)$i), '', $kw, '', 'active',
                (string)($g['answer'] ?? '') . "\n关键词：" . implode('、', $kw)
            );
        }
    } catch (Throwable $e) {
        $errors[] = 'faq: ' . $e->getMessage();
    }

    // 4) 小游戏清单
    try {
        foreach (($digest['games'] ?? []) as $g) {
            $name = (string)($g['name'] ?? '');
            if ($name === '') continue;
            $docs[] = rag_doc(
                'game:' . $name, 'game', '小游戏：' . $name, (string)($g['path'] ?? '/games'), '', [], '', 'active',
                "小游戏「{$name}」：" . (string)($g['desc'] ?? '') . '，入口在 ' . (string)($g['path'] ?? '/games') . '。'
            );
        }
    } catch (Throwable $e) {
        $errors[] = 'game: ' . $e->getMessage();
    }

    // 5) 小页面卡片
    try {
        foreach (($digest['extras'] ?? []) as $x) {
            $name = (string)($x['name'] ?? '');
            if ($name === '') continue;
            $isExt = (($x['type'] ?? 'internal') === 'external');
            $url   = (string)($x['url'] ?? '');
            $docs[] = rag_doc(
                'extra:' . (string)($x['key'] ?? $name), 'extra', '小页面：' . $name, $url, '', [], '', 'active',
                "互动小页面「{$name}」：" . (string)($x['desc'] ?? '')
                . ($url !== '' ? "，入口：" . $url : '')
                . ($isExt ? '（外部链接）' : '')
            );
        }
    } catch (Throwable $e) {
        $errors[] = 'extra: ' . $e->getMessage();
    }

    // 6) 作品（标题/分类/标签/作者 + 正文；正文需额外查询）
    try {
        $bodies = rag_artwork_bodies($pdo);
        foreach (($digest['artworks'] ?? []) as $a) {
            $id    = (int)($a['id'] ?? 0);
            $title = (string)($a['title'] ?? '');
            if ($title === '') continue;
            $cat  = (string)($a['category'] ?? '');
            $tags = array_values(array_filter(array_map('strval', (array)($a['tags'] ?? []))));
            $line = [];
            $line[] = "作品《{$title}》";
            if ($cat !== '')   $line[] = '分类：' . $cat;
            if ($tags)         $line[] = '标签：' . implode('、', $tags);
            if (!empty($a['author'])) $line[] = '作者：' . $a['author'];
            $body = (string)($bodies[$id] ?? '');
            $text = implode('；', $line) . ($body !== '' ? "\n" . $body : '');
            $docs[] = rag_doc(
                'artwork:' . $id, 'artwork', '作品：' . $title,
                $id > 0 ? '/artwork/' . $id : '/gallery',
                $cat, $tags, (string)($a['date'] ?? ''), 'published', $text
            );
        }
        if ($bodies === [] && ($digest['artworks'] ?? []) !== []) {
            $errors[] = 'artwork_body: 正文未取到，已降级为标题/标签语料';
        }
    } catch (Throwable $e) {
        $errors[] = 'artwork: ' . $e->getMessage();
    }

    // 7) 轮播主题
    try {
        $i = 0;
        foreach (($digest['banners'] ?? []) as $b) {
            $title = (string)($b['title'] ?? '');
            if ($title === '') continue;
            $i++;
            $docs[] = rag_doc(
                'banner:' . $i, 'banner', '首页轮播：' . $title, '/', '', [], '', 'active',
                trim($title . ' ' . (string)($b['subtitle'] ?? '') . ' ' . (string)($b['desc'] ?? ''))
            );
        }
    } catch (Throwable $e) {
        $errors[] = 'banner: ' . $e->getMessage();
    }

    // 8) 更新日志（标题 + 正文）
    try {
        foreach (rag_table_bodies($pdo, 'changelog', 'version', 10) as $row) {
            $ver = $row['version'] !== '' ? 'v' . ltrim($row['version'], 'v') : '';
            $title = (string)$row['title'];
            $docs[] = rag_doc(
                'changelog:' . ($ver !== '' ? $ver : md5($title . $row['date'])), 'changelog',
                '更新日志：' . $title, '/changelog', '', [], (string)$row['date'], 'active',
                trim("版本 {$ver} {$title}\n" . (string)$row['body'])
            );
        }
    } catch (Throwable $e) {
        $errors[] = 'changelog: ' . $e->getMessage();
    }

    // 9) 站内公告（标题 + 正文）
    try {
        foreach (rag_table_bodies($pdo, 'announcements', '', 5) as $row) {
            $title = (string)$row['title'];
            $docs[] = rag_doc(
                'announcement:' . md5($title . $row['date']), 'announcement', '公告：' . $title,
                '/', '', [], (string)$row['date'], 'active',
                trim($title . "\n" . (string)$row['body'])
            );
        }
    } catch (Throwable $e) {
        $errors[] = 'announcement: ' . $e->getMessage();
    }

    // 统一中和：所有 doc 文本都可能是用户可控内容
    foreach ($docs as &$d) {
        $d['text']  = rag_clean((string)$d['text']);
        $d['title'] = rag_clean((string)$d['title']);
    }
    unset($d);

    return [
        'docs'         => $docs,
        'errors'       => $errors,
        'generated_at' => date('Y-m-d H:i:s'),
    ];
}

/** 构造一条语料文档（统一字段，便于检索与溯源） */
function rag_doc(
    string $docId, string $source, string $title, string $url,
    string $category, array $tags, string $date, string $status, string $text
): array {
    return [
        'doc_id'   => $docId,
        'source'   => $source,
        'title'    => $title,
        'url'      => $url,
        'category' => $category,
        'tags'     => array_slice(array_values($tags), 0, 12),
        'date'     => $date,
        'status'   => $status,
        'text'     => $text,
    ];
}

/** FAQ 序号 → 对应页面（与 chatbot_prompt_lib.php 的答案文案保持一致） */
function rag_faq_url(int $idx): string {
    $map = [0 => '/gallery', 1 => '/games', 2 => '/games/mahjong', 3 => '/', 4 => '/contact', 5 => '/extras', 6 => '/'];
    return $map[$idx] ?? '/';
}

/**
 * 取已发布作品的正文（description + content）。
 * 只读 published 记录的公开正文，不触碰任何用户隐私表。
 *
 * @return array<int,string> 作品 id → 纯文本正文
 */
function rag_artwork_bodies(?PDO $pdo): array {
    if (!$pdo instanceof PDO) return [];
    $sql = "SELECT id, description, content FROM artworks WHERE status = 'published'
            ORDER BY sort_order ASC, created_at DESC LIMIT 200";
    try {
        $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        try {
            $rows = $pdo->query("SELECT id, description, content FROM artworks WHERE status = 'published' LIMIT 200")
                ->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e2) {
            return [];
        }
    }

    $out = [];
    foreach ($rows as $r) {
        $desc = rag_plain_text((string)($r['description'] ?? ''), 600);
        $body = rag_plain_text((string)($r['content'] ?? ''), RAG_DOC_BODY_MAX);
        $text = trim($desc . ($desc !== '' && $body !== '' ? "\n" : '') . $body);
        if ($text !== '') $out[(int)$r['id']] = $text;
    }
    return $out;
}

/**
 * 取启用记录的标题 + 正文（公告 / 更新日志）。
 * 表名走白名单，避免拼接任意表名。
 *
 * @return array<int, array{title:string, version:string, date:string, body:string}>
 */
function rag_table_bodies(?PDO $pdo, string $table, string $versionCol = '', int $limit = 5): array {
    if (!$pdo instanceof PDO) return [];
    if (!in_array($table, ['announcements', 'changelog'], true)) return [];
    if ($versionCol !== '' && !in_array($versionCol, ['version'], true)) return [];
    $limit = max(1, min(20, $limit));
    $cols  = 'title, content, created_at' . ($versionCol !== '' ? ", {$versionCol}" : '');

    try {
        $rows = $pdo->query("SELECT {$cols} FROM {$table} WHERE is_active = 1 ORDER BY created_at DESC LIMIT {$limit}")
            ->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return [];
    }

    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'title'   => (string)($r['title'] ?? ''),
            'version' => $versionCol !== '' ? (string)($r[$versionCol] ?? '') : '',
            'date'    => substr((string)($r['created_at'] ?? ''), 0, 10),
            'body'    => rag_plain_text((string)($r['content'] ?? ''), 800),
        ];
    }
    return $out;
}

/* ------------------------------------------------------------------ */
/* 索引（切分 + 词频统计 + BM25 所需统计量）                            */
/* ------------------------------------------------------------------ */

/**
 * 构建/读取检索索引（带文件缓存）。
 *
 * 缓存里保存 chunk 原文与 df / avgdl（体积可控）；查询时的词频 tf 现算，
 * 换取缓存文件不因「每 chunk 一份 tf 字典」而膨胀数倍。
 *
 * @param bool $force true 时跳过缓存重建（后台预览与排查用）
 * @return array{chunks:array, df:array, avg_dl:float, doc_total:int, chunk_total:int,
 *               docs:int, generated_at:string, errors:string[]}
 */
function rag_index(bool $force = false): array {
    $file = rag_cache_dir() . '/index.json';

    if (!$force) {
        $cached = rag_cache_read($file);
        if (is_array($cached) && isset($cached['generated_at'], $cached['_ts'], $cached['chunks'])
            && (time() - (int)$cached['_ts']) < RAG_INDEX_TTL) {
            unset($cached['_ts']);
            return $cached;
        }
    }

    $corpus = rag_corpus();
    $index  = rag_index_build($corpus['docs'], $corpus['errors'], (string)$corpus['generated_at']);

    // 降级（有错误）时不写盘，避免把不完整索引固化 5 分钟
    if (empty($corpus['errors'])) {
        $toSave = $index;
        $toSave['_ts'] = time();
        rag_cache_write($file, $toSave);
    }

    return $index;
}

/**
 * 由「语料文档数组」构建索引（切分 + 词频统计 + BM25 统计量）。
 *
 * 与 rag_index() 拆开的原因：rag_index() 的语料来自数据库与站点配置（必须在线），
 * 离线自测无法复现。本函数只吃数组，因此 `scripts/rag_selftest.php` 可以注入
 * 合成语料，对切分/召回/排序做确定性断言（唯一可测缝隙）。
 *
 * @param array  $docs        语料文档（结构见 rag_doc()）
 * @param array  $errors      语料侧已收集的降级信息，原样透传进索引
 * @param string $generatedAt 语料生成时间
 * @return array{chunks:array,df:array,avg_dl:float,doc_total:int,chunk_total:int,docs:int,generated_at:string,errors:string[]}
 */
function rag_index_build(array $docs, array $errors = [], string $generatedAt = ''): array {
    $chunks   = [];
    $docTotal = 0;

    foreach ($docs as $doc) {
        if (!is_array($doc)) continue;
        $docId  = (string)($doc['doc_id'] ?? '');
        $pieces = rag_chunk_text((string)($doc['text'] ?? ''));
        if ($pieces === []) continue;
        $docTotal++;
        $total = count($pieces);
        foreach ($pieces as $i => $piece) {
            $chunks[] = [
                'cid'         => $docId . '#' . $i,
                'doc_id'      => $docId,
                'source'      => (string)($doc['source'] ?? 'unknown'),
                'title'       => (string)($doc['title'] ?? ''),
                'url'         => (string)($doc['url'] ?? ''),
                'category'    => (string)($doc['category'] ?? ''),
                'tags'        => array_values(array_map('strval', (array)($doc['tags'] ?? []))),
                'date'        => (string)($doc['date'] ?? ''),
                'status'      => (string)($doc['status'] ?? ''),
                'chunk_index' => $i,
                'chunk_total' => $total,
                'len'         => mb_strlen($piece),
                'text'        => $piece,
                // ---- 预留：二期嵌入向量层（一期恒为 null / 空串）----
                'embedding'      => null,
                'vector'         => null,
                'vector_model'   => '',
            ];
        }
    }

    // df（文档频率）与平均长度
    $df = [];
    $sumLen = 0;
    foreach ($chunks as $c) {
        $tokens = rag_tokenize((string)$c['text']);
        $sumLen += count($tokens);
        foreach (array_unique(array_merge($tokens, rag_tokenize((string)$c['title']))) as $t) {
            $df[$t] = ($df[$t] ?? 0) + 1;
        }
    }

    return [
        'chunks'       => $chunks,
        'df'           => $df,
        'avg_dl'       => $chunks ? $sumLen / count($chunks) : 0.0,
        'doc_total'    => $docTotal,
        'chunk_total'  => count($chunks),
        'docs'         => count($docs),
        'generated_at' => $generatedAt !== '' ? $generatedAt : date('Y-m-d H:i:s'),
        'errors'       => array_values(array_map('strval', $errors)),
    ];
}

/* ------------------------------------------------------------------ */
/* 检索（BM25 + 元数据过滤）                                           */
/* ------------------------------------------------------------------ */

/**
 * BM25 打分。
 *
 * 标题命中额外加权（RAG_TITLE_BOOST）：FAQ 与作品标题往往是问题的直接答案来源。
 */
function rag_bm25_score(array $queryTokens, array $textTf, array $titleTf, int $len, array $df, int $chunkTotal, float $avgDl): float {
    if ($queryTokens === [] || $chunkTotal <= 0) return 0.0;
    $k1 = RAG_BM25_K1;
    $b  = RAG_BM25_B;
    $avg = $avgDl > 0 ? $avgDl : 1.0;
    $norm = $k1 * (1 - $b + $b * ($len / $avg));

    $score = 0.0;
    foreach (array_count_values($queryTokens) as $token => $qCount) {
        if (!isset($df[$token])) continue;
        $f = (float)($textTf[$token] ?? 0) + RAG_TITLE_BOOST * (float)($titleTf[$token] ?? 0);
        if ($f <= 0) continue;
        $idf = log(1 + ($chunkTotal - (int)$df[$token] + 0.5) / ((int)$df[$token] + 0.5));
        if ($idf <= 0) continue;
        $score += $idf * ($f * ($k1 + 1)) / ($f + $norm) * min(2, $qCount);
    }
    return $score;
}

/** 元数据过滤（分类 / 时间 / 状态 / 来源 / 标签），P0-6 的口径落地 */
function rag_meta_match(array $chunk, array $filters): bool {
    if (!empty($filters['source'])) {
        $src = array_map('strval', (array)$filters['source']);
        if (!in_array((string)$chunk['source'], $src, true)) return false;
    }
    if (!empty($filters['status'])) {
        $st = array_map('strval', (array)$filters['status']);
        if (!in_array((string)$chunk['status'], $st, true)) return false;
    }
    if (!empty($filters['category']) && (string)$chunk['category'] !== (string)$filters['category']) {
        return false;
    }
    if (!empty($filters['tags'])) {
        $want = array_map('strval', (array)$filters['tags']);
        if (!array_intersect($want, array_map('strval', (array)$chunk['tags']))) return false;
    }
    $date = (string)$chunk['date'];
    if ($date !== '') {
        if (!empty($filters['date_from']) && $date < (string)$filters['date_from']) return false;
        if (!empty($filters['date_to'])   && $date > (string)$filters['date_to'])   return false;
    }
    return true;
}

/** 命中片段：优先从查询词首次出现的位置起截取，便于前端展示「为什么命中」 */
function rag_snippet(string $text, array $queryTokens, int $max = 140): string {
    $text = rag_squeeze($text);
    if ($text === '') return '';
    $pos = null;
    foreach ($queryTokens as $t) {
        if (mb_strlen($t) < 2) continue;
        $p = mb_strpos($text, $t);
        if ($p !== false && ($pos === null || $p < $pos)) $pos = $p;
    }
    $start = 0;
    if ($pos !== null && $pos > 40) {
        $start = $pos - 40;
        $head  = mb_substr($text, $start, $max);
        return '…' . (mb_strlen($text) > $start + $max ? rag_cut($head, $max) : $head);
    }
    return rag_cut($text, $max);
}

/**
 * 检索主接口。
 *
 * @param string $query   用户问题原文
 * @param array  $filters 元数据过滤：source/status/category/tags/date_from/date_to
 * @param int    $topN    最终返回条数（注入用）
 * @param int    $topK    候选池大小（召回用）
 * @return array{query:string, tokens:string[], total:int, matched:int, hits:array<int,array>,
 *               context:string, embedding_used:bool, degraded:bool, errors:string[]}
 */
function rag_search(string $query, array $filters = [], ?int $topN = null, ?int $topK = null): array {
    return rag_search_in(rag_index(), $query, $filters, $topN, $topK);
}

/**
 * 在**给定索引**上检索（纯函数，便于自测注入合成索引）。
 *
 * 与 rag_search() 拆开的原因同 rag_index_build()：检索算法不该被「语料怎么来的」绑住，
 * 否则离线自测只能连库跑，断言不可复现。
 *
 * @param array $index 索引结构（rag_index() / rag_index_build() 的返回）
 */
function rag_search_in(array $index, string $query, array $filters = [], ?int $topN = null, ?int $topK = null): array {
    $topN = $topN ?? RAG_TOP_N;
    $topK = $topK ?? RAG_TOP_K;
    $topN = max(1, min(20, $topN));
    $topK = max($topN, min(200, $topK));

    $tokens = rag_tokenize($query);
    $errors = array_map('strval', (array)($index['errors'] ?? []));

    $out = [
        'query'          => $query,
        'tokens'         => array_values(array_unique($tokens)),
        'total'          => (int)($index['chunk_total'] ?? 0),
        'matched'        => 0,
        'hits'           => [],
        'context'        => '',
        'embedding_used' => false,
        'degraded'       => $errors !== [],
        'errors'         => $errors,
    ];
    if ($tokens === []) {
        $out['errors'][] = 'query: 未解析出有效检索词';
        return $out;
    }

    $chunkTotal = (int)($index['chunk_total'] ?? 0);
    $avgDl      = (float)($index['avg_dl'] ?? 0.0);
    $df         = (array)($index['df'] ?? []);

    $scored = [];
    foreach ((array)($index['chunks'] ?? []) as $c) {
        if (!rag_meta_match($c, $filters)) continue;
        $out['matched']++;
        $textTf  = array_count_values(rag_tokenize((string)$c['text']));
        $titleTf = array_count_values(rag_tokenize((string)$c['title']));
        $score   = rag_bm25_score(
            $tokens, $textTf, $titleTf, (int)($c['len'] ?? 0),
            $df, $chunkTotal, $avgDl
        );
        if ($score <= 0) continue;
        $c['score']   = round($score, 4);
        $c['snippet'] = rag_snippet((string)$c['text'], $tokens);
        $scored[] = $c;
    }

    usort($scored, function ($a, $b) {
        if ($a['score'] === $b['score']) return strcmp((string)$a['cid'], (string)$b['cid']);
        return $a['score'] < $b['score'] ? 1 : -1;
    });
    $pool = array_slice($scored, 0, $topK);

    // 去重：同一文档多段命中时先每篇取最高分，保证来源多样性；不足 topN 再用次高分补齐
    $picked = [];
    $seen   = [];
    foreach ($pool as $c) {
        if (isset($seen[$c['doc_id']])) continue;
        $seen[$c['doc_id']] = true;
        $picked[] = $c;
        if (count($picked) >= $topN) break;
    }
    if (count($picked) < $topN) {
        $pickedIds = [];
        foreach ($picked as $p) $pickedIds[(string)$p['cid']] = true;
        foreach ($pool as $c) {
            if (count($picked) >= $topN) break;
            if (isset($pickedIds[(string)$c['cid']])) continue; // 同一 chunk 不重复注入
            $pickedIds[(string)$c['cid']] = true;
            $picked[] = $c;
        }
    }

    foreach ($picked as $c) {
        unset($c['embedding'], $c['vector']);
        $out['hits'][] = $c;
    }
    $out['context'] = rag_format_context($out['hits']);
    return $out;
}

/**
 * 把命中结果渲染为可注入提示词的文本。
 *
 * 重要：返回值是**未包裹的原始数据文本**。调用方必须用 `ai_guard_wrap()`
 * 包裹后放入独立消息，不得直接拼进 system prompt（OWASP LLM01）。
 */
function rag_format_context(array $hits, ?int $maxChars = null): string {
    $maxChars = $maxChars ?? RAG_MAX_CHARS;
    if ($hits === []) return '';

    $blocks = [];
    $used   = 0;
    $cut    = false;
    foreach (array_values($hits) as $i => $h) {
        $no    = $i + 1;
        $src   = (string)($h['title'] ?? '');
        $url   = (string)($h['url'] ?? '');
        $text  = (string)($h['text'] ?? '');
        $head  = "【{$no}】{$src}" . ($url !== '' ? "（{$url}）" : '');
        $block = $head . "\n" . $text;
        $len   = mb_strlen($block);
        if ($used + $len > $maxChars) {
            $rest = $maxChars - $used - mb_strlen($head) - 1;
            if ($rest >= 80) {
                $blocks[] = $head . "\n" . rag_cut($text, $rest);
            }
            $cut = true;
            break;
        }
        $blocks[] = $block;
        $used += $len + 2;
    }
    if ($cut) $blocks[] = '（更多相关内容未全部列出…）';
    return implode("\n\n", $blocks);
}

/**
 * 便捷封装：检索 + 拼注入文本 + 溯源字段一次返回。
 * 供 W3-7 的客服链路直接调用。
 *
 * @return array{context:string, hits:array, query:string, tokens:string[], degraded:bool, errors:string[]}
 */
function rag_context_for(string $query, array $filters = [], ?int $topN = null, ?int $maxChars = null): array {
    $r = rag_search($query, $filters, $topN);
    return [
        'context'  => rag_format_context($r['hits'], $maxChars),
        'hits'     => $r['hits'],
        'query'    => $r['query'],
        'tokens'   => $r['tokens'],
        'degraded' => $r['degraded'],
        'errors'   => $r['errors'],
    ];
}

/** 统计信息（自测与排查用，也可供后台「AI 知识库」面板展示） */
function rag_stats(bool $force = false): array {
    $idx = rag_index($force);
    $bySource = [];
    foreach ((array)($idx['chunks'] ?? []) as $c) {
        $s = (string)($c['source'] ?? 'unknown');
        $bySource[$s] = ($bySource[$s] ?? 0) + 1;
    }
    arsort($bySource);
    return [
        'generated_at' => (string)($idx['generated_at'] ?? ''),
        'docs'         => (int)($idx['docs'] ?? 0),
        'doc_total'    => (int)($idx['doc_total'] ?? 0),
        'chunk_total'  => (int)($idx['chunk_total'] ?? 0),
        'chunks_by_source' => $bySource,
        'terms'        => count((array)($idx['df'] ?? [])),
        'avg_dl'       => round((float)($idx['avg_dl'] ?? 0), 2),
        'cache_dir'    => rag_cache_dir(),
        'cache_enabled'=> rag_cache_enabled(),
        'errors'       => array_map('strval', (array)($idx['errors'] ?? [])),
    ];
}

/* ------------------------------------------------------------------ */
/* 预留：嵌入向量层（二期，接入第三方 OpenAI 兼容端点后启用）            */
/* ------------------------------------------------------------------ */

/**
 * 嵌入配置。一期恒为 enabled=false；二期只需提供 config/rag_embedding.json
 * （或环境变量 LUOTENG_RAG_EMBED_BASE / _MODEL / _DIM），无需改动检索主流程。
 *
 * 为什么不做成「读 ai-keys.local.php」：密钥文件属部署态，本函数只负责描述
 * "用哪个端点与模型、维度多少"，实际鉴权由二期生产者脚本自行读取密钥。
 *
 * @return array{enabled:bool, base:string, model:string, dim:int, note:string}
 */
function rag_embedding_config(): array {
    $cfg = ['enabled' => false, 'base' => '', 'model' => '', 'dim' => 0, 'note' => '一期未启用（DeepSeek 无嵌入接口）'];

    $file = __DIR__ . '/../config/rag_embedding.json';
    if (is_file($file)) {
        $j = json_decode((string)@file_get_contents($file), true);
        if (is_array($j)) {
            $cfg['enabled'] = !empty($j['enabled']);
            $cfg['base']    = (string)($j['base'] ?? '');
            $cfg['model']   = (string)($j['model'] ?? '');
            $cfg['dim']     = (int)($j['dim'] ?? 0);
            $cfg['note']    = '由 config/rag_embedding.json 配置';
        }
    }
    // 环境变量优先级更高，便于测试站临时验证
    $envBase = getenv('LUOTENG_RAG_EMBED_BASE');
    if ($envBase !== false && $envBase !== '') {
        $cfg['base']    = (string)$envBase;
        $cfg['model']   = (string)(getenv('LUOTENG_RAG_EMBED_MODEL') ?: $cfg['model']);
        $dimEnv         = (int)(getenv('LUOTENG_RAG_EMBED_DIM') ?: 0);
        if ($dimEnv > 0) $cfg['dim'] = $dimEnv;
        $cfg['enabled'] = true;
        $cfg['note']    = '由环境变量配置';
    }
    return $cfg;
}

/** 嵌入是否已就绪（二期的检索分支开关） */
function rag_embedding_enabled(): bool {
    $cfg = rag_embedding_config();
    return !empty($cfg['enabled']) && $cfg['base'] !== '' && $cfg['model'] !== '';
}

/** 索引中是否还有未填充向量的 chunk（二期增量回填的判据） */
function rag_embedding_pending(): bool {
    $idx = rag_index();
    foreach ((array)($idx['chunks'] ?? []) as $c) {
        if (empty($c['vector'])) return true;
    }
    return false;
}

/** 余弦相似度（二期向量召回使用；维度不等或空向量返回 0） */
function rag_cosine(array $a, array $b): float {
    $n = min(count($a), count($b));
    if ($n === 0) return 0.0;
    $dot = 0.0; $na = 0.0; $nb = 0.0;
    for ($i = 0; $i < $n; $i++) {
        $x = (float)$a[$i]; $y = (float)$b[$i];
        $dot += $x * $y; $na += $x * $x; $nb += $y * $y;
    }
    if ($na <= 0 || $nb <= 0) return 0.0;
    return $dot / (sqrt($na) * sqrt($nb));
}

/**
 * 向量召回（预留）。一期所有 chunk 的 vector 均为 null，故返回空数组。
 *
 * @return array<int,array> 按余弦相似度降序的候选 chunk（附 score）
 */
function rag_vector_search(array $queryVec, array $filters = [], int $topK = 30): array {
    if ($queryVec === []) return [];
    $idx = rag_index();
    $out = [];
    foreach ((array)($idx['chunks'] ?? []) as $c) {
        if (empty($c['vector']) || !is_array($c['vector'])) continue;
        if (!rag_meta_match($c, $filters)) continue;
        $c['score'] = round(rag_cosine($queryVec, $c['vector']), 4);
        if ($c['score'] <= 0) continue;
        $out[] = $c;
    }
    usort($out, fn($a, $b) => $b['score'] <=> $a['score']);
    return array_slice($out, 0, max(1, $topK));
}

/**
 * 关键词与向量结果融合（预留）。alpha = 关键词侧权重，分数各自归一化后加权求和。
 * 一期不调用；二期启用向量后，由 rag_search() 增加一个分支合并两侧候选。
 */
function rag_hybrid_merge(array $keywordHits, array $vectorHits, float $alpha = 0.5): array {
    $alpha = max(0.0, min(1.0, $alpha));
    $maxA = 0.0; foreach ($keywordHits as $h) $maxA = max($maxA, (float)($h['score'] ?? 0));
    $maxB = 0.0; foreach ($vectorHits as $h) $maxB = max($maxB, (float)($h['score'] ?? 0));

    $merged = [];
    foreach ($keywordHits as $h) {
        $merged[$h['cid']] = $h;
        $merged[$h['cid']]['score'] = $maxA > 0 ? $alpha * ((float)$h['score'] / $maxA) : 0.0;
    }
    foreach ($vectorHits as $h) {
        $s = $maxB > 0 ? (1 - $alpha) * ((float)$h['score'] / $maxB) : 0.0;
        if (isset($merged[$h['cid']])) {
            $merged[$h['cid']]['score'] = round((float)$merged[$h['cid']]['score'] + $s, 4);
        } else {
            $h['score'] = round($s, 4);
            $merged[$h['cid']] = $h;
        }
    }
    $out = array_values($merged);
    usort($out, fn($a, $b) => ($b['score'] ?? 0) <=> ($a['score'] ?? 0));
    return $out;
}
