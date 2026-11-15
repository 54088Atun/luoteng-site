<?php
/**
 * W7 · 知识库切片纯函数
 *
 * 目标：把 Markdown 正文按标题层级切成 500–800 字的片，片间保留约 15% 重叠，
 * 每片带稳定的顺序锚点。只做字符串处理，不连库、不调用外部服务。
 *
 * 设计取舍：
 *   - 标题行本身不进正文，避免与 kb_chunks.heading 重复计入全文索引；
 *   - 代码围栏内的空行不当作段落分隔，否则代码块会被切成碎片；
 *   - 超长段落按句末标点二次切分；仍超长则按字符硬切，保证单片不超过上限；
 *   - 重叠只取上一片末尾，不改变原文顺序。
 */

/**
 * 切分 Markdown。
 *
 * @return array<int, array{heading: string, anchor: string, content: string, char_count: int}>
 */
function kb_chunk_split(string $markdown, int $minChars = 500, int $maxChars = 800, float $overlapRatio = 0.15): array
{
    if ($minChars < 1) $minChars = 1;
    if ($maxChars < $minChars) $maxChars = $minChars;
    if ($overlapRatio < 0) $overlapRatio = 0.0;
    if ($overlapRatio > 0.5) $overlapRatio = 0.5;

    $markdown = str_replace(["\r\n", "\r"], "\n", $markdown);
    $markdown = trim($markdown);
    if ($markdown === '') return [];

    $blocks = kb_chunk_collect_blocks($markdown);
    if ($blocks === []) return [];

    $overlapChars = max(1, (int)floor($maxChars * $overlapRatio));
    $chunks = [];
    $chunkText = '';
    $chunkHeading = '';
    $hasFresh = false;

    // 收片：记录当前片，并把末尾 overlapChars 字作为下一片的重叠上下文。
    $emit = static function () use (&$chunks, &$chunkText, &$chunkHeading, &$hasFresh, $overlapChars): void {
        $text = trim($chunkText);
        if ($text === '') {
            $chunkText = '';
            $chunkHeading = '';
            $hasFresh = false;
            return;
        }
        $chunks[] = [
            'heading'    => $chunkHeading,
            'anchor'     => sprintf('c-%04d', count($chunks) + 1),
            'content'    => $text,
            'char_count' => kb_chunk_len($text),
        ];
        $chunkText = kb_chunk_len($text) > $overlapChars
            ? mb_substr($text, -$overlapChars, null, 'UTF-8')
            : $text;
        $chunkHeading = '';
        $hasFresh = false;
    };

    foreach ($blocks as $block) {
        foreach (kb_chunk_split_long_block($block['text'], $maxChars) as $piece) {
            $pieceLen = kb_chunk_len($piece);

            if ($chunkText !== '' && $hasFresh && kb_chunk_len($chunkText) + 2 + $pieceLen > $maxChars) {
                $emit();
            }
            // emit 后会留下重叠尾巴；若尾巴加本片仍超上限，直接放弃重叠
            if ($chunkText !== '' && !$hasFresh && kb_chunk_len($chunkText) + 2 + $pieceLen > $maxChars) {
                $chunkText = '';
            }
            if ($chunkText !== '') {
                $chunkText .= "\n\n";
            }
            $chunkText .= $piece;
            if ($chunkHeading === '') {
                $chunkHeading = $block['heading'];
            }
            $hasFresh = true;
        }
    }

    // 只剩重叠尾巴、没有新内容时不单独成片；
    // 末尾残片低于下限时优先并回上一片（受上限约束），避免产生几十字的碎片。
    if ($hasFresh) {
        $pending = trim($chunkText);
        if ($pending !== '' && $chunks !== [] && kb_chunk_len($pending) < $minChars) {
            $last = count($chunks) - 1;
            $combined = $chunks[$last]['content'] . "\n\n" . $pending;
            if (kb_chunk_len($combined) <= $maxChars) {
                $chunks[$last]['content'] = $combined;
                $chunks[$last]['char_count'] = kb_chunk_len($combined);
                $hasFresh = false;
            }
        }
        if ($hasFresh) {
            $emit();
        }
    }

    return $chunks;
}

/** 按行收集段落块，维护标题路径；代码围栏内的空行不切段。 */
function kb_chunk_collect_blocks(string $markdown): array
{
    $lines = explode("\n", $markdown);
    $blocks = [];
    $stack = [];
    $heading = '';
    $buffer = [];
    $inFence = false;

    $flushBuffer = static function () use (&$blocks, &$buffer, &$heading): void {
        $text = trim(implode("\n", $buffer));
        if ($text !== '') {
            $blocks[] = ['heading' => $heading, 'text' => $text];
        }
        $buffer = [];
    };

    foreach ($lines as $line) {
        if (preg_match('/^\s*(```|~~~)/', $line) === 1) {
            $inFence = !$inFence;
            $buffer[] = $line;
            continue;
        }

        if (!$inFence && preg_match('/^(#{1,6})(?:\s+(.*))?$/', $line, $m) === 1) {
            $flushBuffer();
            $level = strlen($m[1]);
            $title = trim($m[2] ?? '');
            $stack = array_slice($stack, 0, $level - 1);
            $stack[$level - 1] = $title;
            $stack = array_values($stack);
            $heading = implode(' / ', array_filter($stack, static fn($v) => $v !== ''));
            continue;
        }

        if (!$inFence && trim($line) === '') {
            $flushBuffer();
            continue;
        }

        $buffer[] = $line;
    }

    $flushBuffer();
    return $blocks;
}

/** 单块超过上限时按句末标点切；仍超长则按字符硬切。 */
function kb_chunk_split_long_block(string $text, int $maxChars): array
{
    if (kb_chunk_len($text) <= $maxChars) return [$text];

    $sentences = preg_split('/(?<=[。！？；!?;])/u', $text) ?: [$text];
    $pieces = [];
    $buffer = '';

    foreach ($sentences as $sentence) {
        if ($sentence === '') continue;
        if ($buffer !== '' && kb_chunk_len($buffer) + kb_chunk_len($sentence) > $maxChars) {
            $pieces[] = $buffer;
            $buffer = '';
        }
        if (kb_chunk_len($sentence) > $maxChars) {
            if ($buffer !== '') {
                $pieces[] = $buffer;
                $buffer = '';
            }
            foreach (mb_str_split($sentence, $maxChars, 'UTF-8') as $part) {
                $pieces[] = $part;
            }
            continue;
        }
        $buffer .= $sentence;
    }

    if ($buffer !== '') $pieces[] = $buffer;
    return $pieces === [] ? [$text] : $pieces;
}

/** 统一按字符计长；mbstring 缺失时退化为字节长度（仅极端环境）。 */
function kb_chunk_len(string $text): int
{
    return function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
}
