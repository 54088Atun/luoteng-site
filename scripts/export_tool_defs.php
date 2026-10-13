<?php
/**
 * P1-9 双形态工具层：把 **PHP 侧的唯一工具定义** 导出给 MCP 形态使用
 *
 * 为什么需要它：工具定义只应存在一处。站内形态直接读 `ai_tools_definitions()`，
 * MCP 形态（Node）无法 require PHP，故由本脚本导出为 JSON 快照；并提供 `--check`
 * 做**漂移校验**（CI/自测可用），避免"改了 PHP 忘记更新 MCP 侧"导致两套行为分叉。
 *
 * 用法：
 *   php scripts/export_tool_defs.php            # 打印 JSON（stdout）
 *   php scripts/export_tool_defs.php --write    # 写入 mcp/tools.generated.json
 *   php scripts/export_tool_defs.php --check    # 校验快照是否最新；有漂移则退出码 1
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../api/ai_tools_lib.php';

/** OpenAI 风格定义 → MCP 的 {name, description, inputSchema} */
function tool_defs_to_mcp(): array {
    $out = [];
    foreach (ai_tools_definitions() as $d) {
        $f = $d['function'] ?? [];
        if (empty($f['name'])) continue;
        $out[] = [
            'name'        => (string)$f['name'],
            'description' => (string)($f['description'] ?? ''),
            'inputSchema' => $f['parameters'] ?? ['type' => 'object', 'properties' => []],
        ];
    }
    return $out;
}

$json = json_encode(tool_defs_to_mcp(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
$file = __DIR__ . '/../mcp/tools.generated.json';

$args = $argv ?? [];
if (in_array('--check', $args, true)) {
    $cur = is_file($file) ? (string)file_get_contents($file) : '';
    if ($cur === $json) {
        echo "OK: mcp/tools.generated.json 与 ai_tools_definitions() 一致\n";
        exit(0);
    }
    fwrite(STDERR, "DRIFT: mcp/tools.generated.json 与 PHP 侧定义不一致，请执行 php scripts/export_tool_defs.php --write\n");
    exit(1);
}

if (in_array('--write', $args, true)) {
    if (!is_dir(dirname($file))) mkdir(dirname($file), 0755, true);
    file_put_contents($file, $json);
    echo "已写入 {$file}\n";
    exit(0);
}

echo $json;
