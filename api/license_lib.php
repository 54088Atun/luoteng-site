<?php
/**
 * api/license_lib.php —— 许可判定唯一实现（L0–L4）
 *
 * 设计要点：
 *  - 许可规则一律来自 licenses 表，业务代码里不写死任何具体许可的判断
 *  - 仅进程内静态数组缓存，不落 Redis / 文件；长驻进程下连接被 MySQL 回收
 *    （2006 gone away）时自动重连重读一次
 *  - licenses 表尚未迁移时平滑降级为 unknown，不抛异常、不影响主流程
 *  - 返回结构固定，详情页、导出清单与 Agent 工具都按同一份结构读
 *
 * 调用约定：
 *  - license_check_asset($asset) 支持可选键 intent：
 *      intent = 'download' → 校验能否提供下载（tier >= 2 返回 license_not_redistributable）
 *      intent = 'paid'     → 校验能否进付费包（commercial_ok = 0 返回 license_not_commercial）
 *    不传 intent 时只校验四要素是否齐全。
 *
 * 依赖：api/config.php（db() / db_connect()）
 */
require_once __DIR__ . '/config.php';

/** 未知许可兜底行的排序权重（与 sql 种子里 unknown 的 sort_order 对齐） */
const LICENSE_UNKNOWN_SORT = 100;

/**
 * 一次读出 licenses 全表并按 code 建索引。
 * 单独抽出：重连重试时需要换用新连接再读一次。
 */
function license_fetch_rows(?PDO $pdo = null): array {
    $pdo  = $pdo ?: db();
    $rows = [];
    $stmt = $pdo->query('SELECT code,name,commercial_ok,attribution_required,share_alike,redistribute_ok,tier,template,sort_order FROM licenses');
    foreach ($stmt as $r) {
        $code = (string)$r['code'];
        $rows[$code] = [
            'code'                 => $code,
            'name'                 => (string)$r['name'],
            'commercial_ok'        => (int)$r['commercial_ok'],
            'attribution_required' => (int)$r['attribution_required'],
            'share_alike'          => (int)$r['share_alike'],
            'redistribute_ok'      => (int)$r['redistribute_ok'],
            'tier'                 => (int)$r['tier'],
            'template'             => ($r['template'] === null) ? null : (string)$r['template'],
            'sort_order'           => (int)$r['sort_order'],
        ];
    }
    return $rows;
}

/**
 * 表不可用时的兜底行：结构完整、一切从严（不可商用 / 不可下载 / 需逐条核定）。
 * 只保证调用方拿到形状一致的对象，不代表任何真实许可条款。
 */
function license_unknown_row(): array {
    return [
        'code'                 => 'unknown',
        'name'                 => '许可不明',
        'commercial_ok'        => 0,
        'attribution_required' => 0,
        'share_alike'          => 0,
        'redistribute_ok'      => 0,
        'tier'                 => 4,
        'template'             => null,
        'sort_order'           => LICENSE_UNKNOWN_SORT,
    ];
}

/**
 * 许可字典（进程内缓存）。
 * 读失败时先用 db_connect() 重连重读一次，仍失败才退回只含 unknown 的最小字典。
 */
function license_table(): array {
    static $rows = null;
    if ($rows !== null) return $rows;

    try {
        $rows = license_fetch_rows();
    } catch (Throwable $e) {
        // 长驻进程（Workerman / CLI 批量）里 PDO 可能已被 MySQL 按 wait_timeout 回收，
        // 表现为 2006 "MySQL server has gone away"；与 config.php db() 的探活同思路。
        try {
            $rows = license_fetch_rows(db_connect());
        } catch (Throwable $e2) {
            error_log('[license_lib] 读取 licenses 失败：' . $e->getMessage() . ' / retry: ' . $e2->getMessage());
            $rows = [];
        }
    }

    // 表未迁移、被清空或读失败：至少让 unknown 可用
    if (!isset($rows['unknown'])) {
        $rows['unknown'] = license_unknown_row();
    }
    return $rows;
}

/** 取一行许可；未知 code 退回 unknown，不抛异常 */
function license_row(string $code): array {
    $table = license_table();
    $code  = trim($code);
    return $table[$code] ?? $table['unknown'];
}

/** 许可分层 0..4 */
function license_tier(string $code): int {
    return (int)license_row($code)['tier'];
}

/** 能否提供站内单张下载（tier <= 1） */
function license_allows_download(string $code): bool {
    return license_tier($code) <= 1;
}

/**
 * 能否打包导出。比单张下载更严：仅 tier=0 且可商用
 * （CC0 / 公有领域 / Apache-2.0），CC BY 及以下只能单张下载与外链。
 */
function license_allows_export(string $code): bool {
    $row = license_row($code);
    return (int)$row['tier'] === 0 && (int)$row['commercial_ok'] === 1;
}

/** 能否进付费链路（commercial_ok = 1 且 tier <= 1） */
function license_allows_paid(string $code): bool {
    return (int)license_row($code)['commercial_ok'] === 1 && license_tier($code) <= 1;
}

/** 是否必须署名 */
function license_requires_attribution(string $code): bool {
    return (int)license_row($code)['attribution_required'] === 1;
}

/** 是否允许再分发 */
function license_can_redistribute(string $code): bool {
    return (int)license_row($code)['redistribute_ok'] === 1;
}

/**
 * 三道合规闸的前置校验：四要素是否齐全 + 场景许可是否成立。
 *
 * @param array $asset 至少含 license_code / source_url；署名型许可还需 author
 *                     可选 intent = 'download' | 'paid'
 * @return array{ok:bool, code:?string, missing:string[]}
 */
function license_check_asset(array $asset): array {
    $code = trim((string)($asset['license_code'] ?? ''));
    if ($code === '') {
        return ['ok' => false, 'code' => 'license_missing', 'missing' => ['license_code']];
    }

    $table = license_table();
    if (!isset($table[$code])) {
        return ['ok' => false, 'code' => 'license_unknown_code', 'missing' => []];
    }

    $missing = [];
    if (trim((string)($asset['source_url'] ?? '')) === '') {
        $missing[] = 'source_url';
    }
    if (license_requires_attribution($code) && trim((string)($asset['author'] ?? '')) === '') {
        $missing[] = 'author';
    }
    if ($missing) {
        $err = ($missing[0] === 'source_url') ? 'license_missing_source_url' : 'license_missing_author';
        return ['ok' => false, 'code' => $err, 'missing' => $missing];
    }

    $intent = (string)($asset['intent'] ?? '');
    if ($intent === 'download' && !license_allows_download($code)) {
        return ['ok' => false, 'code' => 'license_not_redistributable', 'missing' => []];
    }
    if ($intent === 'paid' && !license_allows_paid($code)) {
        return ['ok' => false, 'code' => 'license_not_commercial', 'missing' => []];
    }

    return ['ok' => true, 'code' => null, 'missing' => []];
}

/**
 * 生成署名文本。
 *  - 许可不要求署名（cc0 / pd / unknown 等）→ 返回空串，绝不输出空模板产物
 *  - 有模板 → 按 {title}/{author}/{source} 渲染，{source} 取 source_url
 *  - 无模板但要求署名 → 退化为「来源：{source_url}」
 */
function license_attribution(array $asset): string {
    $code = trim((string)($asset['license_code'] ?? ''));
    $row  = license_row($code);

    if ((int)$row['attribution_required'] !== 1) return '';

    $source = trim((string)($asset['source_url'] ?? ''));
    $tpl    = $row['template'];
    if ($tpl === null || trim($tpl) === '') {
        return $source !== '' ? '来源：' . $source : '';
    }

    return strtr($tpl, [
        '{title}'  => (string)($asset['title'] ?? ''),
        '{author}' => (string)($asset['author'] ?? ''),
        '{source}' => $source,
    ]);
}

/**
 * 许可卡：详情页与 Agent 工具共用的扁平结构。
 */
function license_view(array $asset): array {
    $row = license_row(trim((string)($asset['license_code'] ?? '')));

    return [
        'code'             => $row['code'],
        'name'             => $row['name'],
        'commercial'       => (int)$row['commercial_ok'] === 1,
        'attribution'      => (int)$row['attribution_required'] === 1,
        'download'         => license_allows_download($row['code']),
        'exportable'       => license_allows_export($row['code']),
        'attribution_text' => license_attribution($asset),
        'license_url'      => (string)($asset['license_url'] ?? ''),
    ];
}
