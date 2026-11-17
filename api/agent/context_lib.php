<?php
/**
 * api/agent/context_lib.php —— 小筒多轮规划的上下文处理（Q4）
 *
 * 历史只用于「理解追问」，不进入回答事实来源：
 *   - 最多保留最近 2 轮（4 条消息），每条截断 150 字；
 *   - 只接受 user / assistant，忽略 system 等未知角色，防止客户端注入指令；
 *   - 追问缺主题时从上一条用户消息继承关键词，当前目标里的比例/数量优先。
 */

/** 历史单条最大字符数 */
const AGENT_HISTORY_ITEM_CHARS = 150;

/** 历史最多保留的条数（2 轮 = 用户 + 助手各两条） */
const AGENT_HISTORY_MAX_ITEMS = 4;

/**
 * 清洗客户端提交的历史：丢弃非法角色与空内容，只留最近 4 条并逐条截断。
 *
 * @param mixed $history 客户端 JSON 的 history 字段
 * @return array<int,array{role:string,content:string}>
 */
function agent_history_sanitize($history): array
{
    if (!is_array($history)) {
        return [];
    }

    $out = [];
    foreach ($history as $item) {
        if (!is_array($item)) continue;
        $role = isset($item['role']) && is_string($item['role']) ? strtolower(trim($item['role'])) : '';
        if ($role !== 'user' && $role !== 'assistant') continue;
        $content = isset($item['content']) && is_string($item['content']) ? trim($item['content']) : '';
        if ($content === '') continue;
        $out[] = [
            'role'    => $role,
            'content' => mb_substr($content, 0, AGENT_HISTORY_ITEM_CHARS, 'UTF-8'),
        ];
    }

    return array_slice($out, -AGENT_HISTORY_MAX_ITEMS);
}

/**
 * 把「上一条用户消息里的主题词」并入当前目标，供规划器理解追问。
 *
 * 只补主题，不继承历史里的比例/数量等修饰词：例如历史是「国风 16:9」，
 * 当前是「换成 4:3」，合并后必须是「国风」+「4:3」，不能带出 16:9。
 */
function agent_goal_with_history(string $goal, array $history): string
{
    $theme = '';
    foreach (array_reverse($history) as $item) {
        if (($item['role'] ?? '') !== 'user') continue;
        $theme = agent_goal_keywords((string)($item['content'] ?? ''));
        if ($theme !== '') break;
    }

    if ($theme === '' || str_contains($goal, $theme)) {
        return $goal;
    }

    return '上文主题：' . $theme . '；本次要求：' . $goal;
}

/**
 * 把来源列表编号成「【1】…」清单，供回答模型引用。
 *
 * 编号严格等于 done.sources 的下标 + 1，前端按同一顺序渲染，两边不会错位；
 * 没有标题的条目也保留占位，避免跳号导致引用指向错误来源。
 */
function agent_sources_numbered(array $sources): string
{
    $kindLabels = [
        'artwork'      => '素材',
        'announcement' => '公告',
        'faq'          => '问答',
        'page'         => '页面',
    ];

    $lines = [];
    $i = 0;
    foreach (array_values($sources) as $s) {
        $i++;
        if ($i > 30) break;   // 控制提示词长度；来源本身仍全部回传前端
        if (!is_array($s)) continue;
        $title = trim((string)($s['title'] ?? ''));
        $kind = $kindLabels[(string)($s['kind'] ?? '')] ?? '来源';
        $id = isset($s['id']) && (string)$s['id'] !== '' ? ' #' . (string)$s['id'] : '';
        $lines[] = '【' . $i . '】' . $kind . $id . '：' . ($title !== '' ? $title : '未命名来源');
    }

    return implode("\n", $lines);
}

/**
 * 清理正文里超出 sources 范围的引用编号。
 *
 * 模型偶尔会编造【9】这类不存在的编号；留着会让用户点到空处，
 * 因此在返回给前端前直接删除越界标记（有效的【n】原样保留）。
 */
function agent_answer_cite_cleanup(string $text, int $sourceCount): string
{
    return preg_replace_callback(
        '/【(\d{1,2})】/u',
        static function (array $m) use ($sourceCount): string {
            $n = (int)$m[1];
            return ($n >= 1 && $n <= $sourceCount) ? $m[0] : '';
        },
        $text
    ) ?? $text;
}

/**
 * 从目标里抽取检索关键词：去掉数量、比例、可商用等修饰词。
 */
function agent_goal_keywords(string $goal): string
{
    $s = preg_replace('/\d+\s*张/u', ' ', $goal) ?? $goal;
    $s = preg_replace('/\d+\s*[:：]\s*\d+/u', ' ', $s) ?? $s;
    $s = preg_replace('/(帮我|请|想要|我要|需要|找|搜索|搜|一些|几张|能商用|可商用|商用|免费|的)/u', ' ', $s) ?? $s;
    // 用途词不构成检索条件：库里标题不会写「背景图」「配图」
    $s = preg_replace('/(背景图|配图|图片|素材|壁纸|海报|背景)/u', ' ', $s) ?? $s;
    $s = trim(preg_replace('/\s+/u', ' ', $s) ?? $s);
    return mb_substr($s, 0, 40, 'UTF-8');
}
