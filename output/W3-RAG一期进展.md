# W3 · RAG 一期进展

> 对应《传智杯AIWeb赛道优化方案》P0-5（RAG 知识库）与 P0-6（检索增强客服）。
> 赛道 id=10037「AI WEB 网页开发挑战赛」第九届传智杯，省赛提交截止 2026-11-18。
> 本文随 W3 推进滚动更新；结论均标注证据来源与复现命令。

---

## 1. 进度总览

| 编号 | 事项 | 状态 | 产出 |
| --- | --- | --- | --- |
| W3-1 | 摸清 AI 端点装配方式与密钥配置 | 已完成 | 本文 §2 |
| W3-2 | 收集 DeepSeek `/embeddings` 官方口径 | 已完成 | 本文 §3 |
| W3-3 | 编写嵌入可用性探测脚本 | 已完成 | `scripts/embeddings_probe.php` |
| W3-4 | 测试站真实探测并产出结论 | 已完成 | 本文 §4 |
| W3-5 | 向量生产者选型 | **已完成** | 本文 §5（决策：路径 C 先行） |
| W3-6 | 语料切分 → 索引 → 检索 | **已完成** | `api/rag_lib.php`、`scripts/rag_selftest.php`（本文 §6） |
| W3-7 | 客服切换检索增强（保留 FAQ 兜底） | 未开始 | — |

---

## 2. W3-1 端点装配与密钥现状

### 2.1 装配方式

全站 AI 调用共用同一份密钥文件 `api/ai-keys.local.php`，由调用方各自 `require`：

- `api/ai-proxy.php:46`、`api/chatbot.php:72`、`api/chatbot_stream.php:405`、`api/moderation_lib.php:181` 四处独立加载，无统一封装。
- 结构（脱敏）：

  ```php
  [
    'default'  => 'deepseek',
    'timeout'  => 10,
    'deepseek' => [
      'apiKey'    => '<读取 api/deepseek.key 或内联>',
      'endpoint'  => 'https://api.deepseek.com/chat/completions',
      'model'     => 'deepseek-chat',
      'sslVerify' => false,
    ],
  ]
  ```

- 只有 Chat Completions 一个端点被使用，**全站无任何嵌入相关代码**（`Select-String` 扫 `api/*.php` + `scripts/*.php` 命中 0 条）。

### 2.2 运行环境（关键差异）

| 项 | 本机 | 测试站 |
| --- | --- | --- |
| PHP 路径 | `php`（CLI） | **`/www/server/php/82/bin/php`** |
| 版本 | 8.5.9 | 8.2.31 |
| 扩展 | 齐全 | curl / json / mbstring / openssl / pdo_mysql |
| 密钥 | 有（len 35） | 有（len 35，可用） |

> **硬约束**：服务器 `/usr/bin/php` 缺 `mbstring`，调用 `mb_strimwidth()` 会致命错误并静默 `EXIT=255`。
> 服务器上一律用 `/www/server/php/82/bin/php`。

---

## 3. W3-2 官方口径（文档面证据）

| 来源 | 结论 |
| --- | --- |
| Models & Pricing 能力矩阵 | 列 `Json Output` / `Tool Calls` / `Responses API` / `Anthropic API` / `Chat Prefix Completion` / `FIM` / `Vision`，**无 Embeddings** |
| 模型清单 | 仅 `deepseek-flash`、`deepseek-v4-pro` 两个对话模型，无嵌入模型 |
| `api-docs.deepseek.com/api/create-embeddings` | **Page Not Found** |
| `api-docs.deepseek.com/api/deepseek-api` | 仅列 Chat（`POST /chat/completions`）与 Auth（Bearer） |

**文档结论：不提供嵌入接口。** 但「文档缺失」≠「接口不存在」（可能灰度或未公开），属依赖方能力边界，必须实测。

---

## 4. W3-4 实测结论（决定性证据）

### 4.1 复现命令

```bash
cd /www/wwwroot/luoteng.top.test
LUOTENG_SMOKE_ALLOW_LIVE=1 /www/server/php/82/bin/php scripts/embeddings_probe.php --live
```

### 4.2 原始证据

**`GET https://api.deepseek.com/models` → HTTP 200（76ms）**

```json
{"object":"list","data":[
  {"id":"deepseek-flash","object":"model","owned_by":"deepseek"},
  {"id":"deepseek-v4-pro","object":"model","owned_by":"deepseek"}]}
```

识别到模型数 **2**，其中疑似嵌入模型 **0**。

**`POST /embeddings` 逐条试探：**

| 模型名 | 分组 | HTTP | 耗时 |
| --- | --- | --- | --- |
| `deepseek-embedding` | 候选 | 404 | 184ms |
| `deepseek-embedding-v1` | 候选 | 404 | 112ms |
| `deepseek-embeddings` | 候选 | 404 | 79ms |
| `deepseek_chat` | 对照 | 404 | 98ms |
| `deepseek-chat` | 对照 | 404 | 89ms |

**`POST https://api.deepseek.com/v1/embeddings` → HTTP 404（126ms）**

### 4.3 为什么「对照组」是必要的

若只测候选模型名，全 404 时无法区分两种可能：

- 端点存在、但候选模型名写错；
- 端点根本不存在。

对照组（故意填必然不是嵌入模型的 `deepseek-chat`）给出答案：**它也是 404**，而不是「400 不是嵌入模型」。
配合 `/models` 的权威清单（无任何嵌入模型），三者互相印证——

> **结论：上游在网关层就没有 `/embeddings` 路由，非模型名问题。**

### 4.4 结论

**DeepSeek 当前不提供可用的嵌入接口。** 证据链三条互不依赖，全部指向同一结论。
探测脚本 11 项断言全过、`RC=0`，结论与证据自洽。

---

## 5. W3-5 选型结论（已决策）

原方案 A「向量 JSON/BLOB 存 MySQL + PHP 侧余弦相似度」的**存储与检索设计不受影响**——
变的只是「谁来生产向量」。三个可选路径：

### 路径 A：第三方 OpenAI 兼容嵌入端点

- 例：硅基流动 `BAAI/bge-m3`（1024 维）、阿里 DashScope `text-embedding-v3`、智谱 `embedding-3`。
- 优点：改动最小，探测脚本已支持 `--base=` 直接复用复测；嵌入单价极低（小语料近乎免费）。
- 代价：新增一个外部依赖与一份密钥（沿用 `ai-keys.local.php` 增加 provider 段），多一处可用性风险。

### 路径 B：本地 ONNX 小模型（如 `bge-small-zh-v1.5`，512 维）

- 优点：零外部依赖、零调用成本、数据不出站，顺带呼应方案 P1-3「端侧嵌入」叙事（可作为答辩亮点）。
- 代价：服务器 2 核 2G 且 PHP 侧调用 ONNX 需 FFI/扩展，**运行时不可行**；
  只能「构建期预计算 + 随 dist 发布」，而语料含动态内容（作品、公告），会立刻陈旧。
- 折中：**双轨**——静态语料（FAQ、导航、分类、表结构说明）构建期预计算，动态语料走关键词检索。

### 路径 C：不引入向量，改做关键词/BM25 检索

- 优点：零新依赖、零新增密钥，2 核 2G 完全够用；实现与调试成本最低。
- 代价：语义泛化弱（问「怎么退钱」召不回「退款规则」），需靠同义词表补。
- 适用判断：本站在线语料规模小（FAQ + 站内内容说明，量级在数百片段），
  关键词召回 + 现有 LLM 重排，效果大概率够用。

### 决策记录

**用户已确认：路径 C 先行。**

1. **路径 C 作为一期主体**（快速闭环、零依赖风险，先把「检索增强 + 溯源」的链路和 UI 跑通）；
2. 同结构预留 `embedding` 接口层与 `vector` 存储字段，**路径 A 作为二期可选增强**（探测脚本已就绪，切过去只换生产者）；
3. 路径 B 只用于静态语料的构建期预计算，作为「端侧嵌入」叙事的加分项。

> 该决策已落地到 W3-6 实现：`api/rag_lib.php` 中的 `rag_embedding_*` / `rag_cosine` / `rag_vector_search` / `rag_hybrid_merge` 即为二期向量层的占位入口，一期恒不启用（`rag_embedding_enabled()` 返回 `false`）。

---

## 6. W3-6 RAG 一期实现（关键词 / BM25）

### 6.1 检索流水线

```
语料采集 rag_corpus()
  → 清洗/分词 rag_clean() / rag_tokenize()
  → 切分 rag_chunk_text()
  → 索引构建 rag_index_build()   （df / avg_dl / chunks，带 300s 文件缓存）
  → 检索 rag_search_in()         （BM25 打分 + 标题加权 + 元数据过滤）
  → 片段 rag_snippet() / 注入渲染 rag_format_context()
```

### 6.2 关键参数

| 常量 | 值 | 作用 |
| --- | --- | --- |
| `RAG_CHUNK_MIN` / `RAG_CHUNK_MAX` | 300 / 500 | 切分目标区间（字） |
| `RAG_CHUNK_OVERLAP` | 80 | 相邻段重叠，防答案被切断；上限受 `max/2` 夹取 |
| `RAG_BM25_K1` / `RAG_BM25_B` | 1.2 / 0.75 | BM25 词频饱和与长度归一化 |
| `RAG_TITLE_BOOST` | 2.0 | 标题命中加权（FAQ / 作品标题常是答案直接来源） |
| `RAG_TOP_K` / `RAG_TOP_N` | 30 / 5 | 候选池 / 注入上限；`topN` 夹取到 `[1,20]`，`topK` 不足时抬到 `topN` |
| `RAG_INDEX_TTL` / `RAG_HITS_TTL` | 300 | 索引 / 命中缓存 TTL（秒） |
| `RAG_MAX_CHARS` | 2200 | 注入上下文预算 |

### 6.3 设计取舍

- **中文分词用 CJK bigram**：不引入分词依赖，`作品集` → `作品/品集`，全半角归一（`１２３４` → `1234`），停用词过滤（`的` → `[]`）。
- **FAQ 文案单一来源**：`faq_groups()` 同时供兜底回复与检索语料，杜绝「检索答案」与「兜底答案」长期漂移（重构见 §6.5）。
- **注入即包裹**：`rag_format_context()` 只负责渲染，返回**未包裹**原文；调用方必须先过 `ai_guard_wrap()` 再作为独立消息注入，复用 W1 的提示注入防护。
- **降级可观测**：语料侧错误经 `errors[]` 原样上抛，`degraded` 标记透传，上层据此判断是否可注入。
- **缓存可关可重定向**：`LUOTENG_RAG_CACHE=0` 关闭缓存，`LUOTENG_RAG_CACHE_DIR` 覆盖目录（自测用临时目录，不污染真实缓存）。

### 6.4 自测证据

```powershell
D:\php82\php.exe scripts\rag_selftest.php
```

- 结果：**通过 165 项，失败 0 项**（`RC=0`），9 节覆盖缓存层 / 分词 / 切分 / 索引构建 / 检索排序 / 元数据过滤 / 片段与注入渲染 / 边界与降级 / 预留向量层。
- 交叉验证：`D:\php\php.exe`（**PHP 8.5.9**）同样 165 项全绿，与 `D:\php82\php.exe`（**8.2.31**，对齐线上）行为一致 → 实现不依赖小版本特性。
- 自测只用纯函数 + 合成语料，**不连库、不发网络请求**，可在任意环境复跑。

### 6.5 本轮修订

| 项 | 内容 |
| --- | --- |
| 断言修正 | `df` 标题词断言原用 token `上宣`——该 bigram 在测试语料中并不存在（标题「作品集上传说明」切分为 `作品/品集/集上/上传/传说/说明`），改用标题独占词 `说明` 并补 `df = 1` 断言 |
| 浮点修正 | 新增 `check_close()` 容差断言：`rag_cosine([1,2],[1,2])` 实得 `0.9999999999999998`，IEEE754 下不应按逐位相等判定 |
| FAQ 重构 | `faq_groups()` 抽出（`api/chatbot_prompt_lib.php`），下标即答案序号，**不得重排/插入，只能在末尾追加**（`faqEnrich()` 依赖该下标） |

---

## 7. 交付物

| 文件 | 说明 |
| --- | --- |
| `scripts/embeddings_probe.php` | 嵌入接口可用性探测（默认干跑；`--live` 需 `LUOTENG_SMOKE_ALLOW_LIVE=1`；不打印密钥） |
| `api/rag_lib.php` | RAG 一期检索库（语料 / 切分 / 索引 / BM25 检索 / 注入渲染 / 二期向量层预留） |
| `scripts/rag_selftest.php` | RAG 一期自测（9 节 165 项断言，CLI-only，纯函数不连库） |
| `output/W3-RAG一期进展.md` | 本文 |

### 探测脚本设计要点

- **三重交叉**：`GET /models` 权威清单 + `POST /embeddings` 逐模型试探 + 对照组区分「端点缺失」与「模型名错误」。
- **双闸门**：默认干跑不发网络；即便 `--live`，仍要求环境变量显式表态（与 `moderation_json_live_smoke.php` 同款）。
- **不泄密**：apiKey 仅打印 `len + 首尾各 2 位` 掩码；响应正文不落任何文件。
- **不连库**：自带极小密钥加载，全程只读，不写任何表（探测的是上游能力，与本站数据无关）。
- **自洽断言**：401/403 显式点名（鉴权失败会伪装成「端点不存在」）。
- **可复用**：支持 `--base=` 覆盖，未来复测第三方嵌入端点无需改脚本。
