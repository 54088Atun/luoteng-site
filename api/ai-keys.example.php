<?php
/**
 * AI 供应商配置示例（可入库）
 *
 * 复制为 api/ai-keys.local.php 并填入真实密钥后使用。
 * api/ai-keys.local.php 已在 .gitignore 中忽略，不会入库。
 *
 * 【安全约束 · 勿删改】不要添加 sslVerify 键。不设置即为严格证书校验
 * （CURLOPT_SSL_VERIFYPEER=true / VERIFYHOST=2）；显式设为 false 会关闭 HTTPS 证书校验、
 * 等于允许中间人。deploy/security/inline-ai-key.php 与 rotate-ai-key.php 在写入配置时
 * 都会剥离该键并告警 —— 本模板曾长期写着 sslVerify=false，与这条规则自相矛盾，2026-10-15 已移除。
 * 仅本地联调遇到自签代理时可临时设 false，**绝不可带到服务器**。
 */
return [
    'default' => 'deepseek',
    'timeout' => 30,

    // P0-1：连续失败 N 次后熔断该供应商，并自动尝试下一备用供应商
    'failover' => [
        'threshold' => 3,               // 连续失败次数阈值
        'cooldown'  => 60,              // 熔断冷却（秒）：冷却后放行一次探测，成功即自动回切；
                                        // 设为 0 关闭自动恢复（达阈值后永久熔断，直到清理状态文件）
        'providers' => ['zhipu', 'qwen'], // 备用供应商顺序
    ],

    // P0-8：**识图（多模态）专用候选顺序**。与上面的 failover 是两件事：
    //   - failover = 同一个文本任务在主供应商失败后换谁；
    //   - vision   = 「看图」这个任务优先用谁（往往要用同家的另一个视觉模型，见 visionModel）。
    // 这里没列进来的供应商**不会被用来识图**（避免把纯文本模型拿去收 image_url）。
    // 全部未配密钥时，图片理解会自动退回「OCR 摘要 + 投稿元数据」的纯文本兜底，不会整体报错。
    'vision' => [
        'providers' => ['qwen', 'deepseek'],
    ],

    'deepseek' => [
        'apiKey'    => 'sk-xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx',
        'endpoint'  => 'https://api.deepseek.com/chat/completions',
        'model'     => 'deepseek-chat',
        // 说明：deepseek 通道本身支持多模态输入（2026-10-15 实测可读图），故无需单列 visionModel
    ],
    'zhipu' => [
        'apiKey'    => 'sk-xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx',
        'endpoint'  => 'https://open.bigmodel.cn/api/paas/v4/chat/completions',
        'model'     => 'glm-4',
        // 如需用智谱识图，填视觉模型名（如 glm-4v），并把 'zhipu' 加进上面的 vision.providers
        // 'visionModel' => 'glm-4v',
    ],
    'qwen' => [
        'apiKey'    => 'sk-xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx',
        'endpoint'  => 'https://dashscope.aliyuncs.com/compatible-mode/v1/chat/completions',
        'model'     => 'qwen-plus',
        // 文本任务用 model；识图任务用 visionModel（同一密钥、同一 endpoint）
        // ⚠ 模型名必须先用 GET <endpoint 基址>/models 核对你账号实际可用的清单：
        //   2026-10-15 实测阿里云百炼账号下有 qwen3-vl-plus / qwen-vl-ocr，**没有** qwen-vl-plus
        //   （填错不会报错给用户，只会静默回落到下一个候选）。
        'visionModel' => 'qwen3-vl-plus',
    ],
];
