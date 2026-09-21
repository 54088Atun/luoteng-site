<?php
/**
 * AI 供应商配置示例（可入库）
 *
 * 复制为 api/ai-keys.local.php 并填入真实密钥后使用。
 * api/ai-keys.local.php 已在 .gitignore 中忽略，不会入库。
 */
return [
    'default' => 'deepseek',
    'timeout' => 30,
    // 生产环境建议删除或设为 true
    'sslVerify' => false,

    // P0-1：连续失败 N 次后熔断该供应商，并自动尝试下一备用供应商
    'failover' => [
        'threshold' => 3,               // 连续失败次数阈值
        'cooldown'  => 60,              // 熔断冷却（秒）：冷却后放行一次探测，成功即自动回切；
                                        // 设为 0 关闭自动恢复（达阈值后永久熔断，直到清理状态文件）
        'providers' => ['zhipu', 'qwen'], // 备用供应商顺序
    ],

    'deepseek' => [
        'apiKey'    => 'sk-xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx',
        'endpoint'  => 'https://api.deepseek.com/chat/completions',
        'model'     => 'deepseek-chat',
        'sslVerify' => false,
    ],
    'zhipu' => [
        'apiKey'    => 'sk-xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx',
        'endpoint'  => 'https://open.bigmodel.cn/api/paas/v4/chat/completions',
        'model'     => 'glm-4',
        'sslVerify' => false,
    ],
    'qwen' => [
        'apiKey'    => 'sk-xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx',
        'endpoint'  => 'https://dashscope.aliyuncs.com/compatible-mode/v1/chat/completions',
        'model'     => 'qwen-plus',
        'sslVerify' => false,
    ],
];
