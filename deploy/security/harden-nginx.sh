#!/usr/bin/env bash
# ============================================================
# 陆筒工作室 · Nginx 安全加固（测试站 + 生产站）
#
# 解决两个已实测确认的问题（2026-09-19）：
#   1. 测试站 /api/deepseek.key 可被公网下载（HTTP 200 + 明文）。
#      成因：location /api/ 的 try_files 会把该目录下的「非 .php 文件」当静态文件
#      原样输出，因此落在 web 目录里的纯文本密钥天然可下载。
#   2. 测试站 /.well-known/acme-challenge/ 被 SPA fallback 吃掉（返回 200 HTML），
#      ACME 服务端取不到校验串，证书 HTTP-01 自动续期会失败。
#
# 做法：
#   - 在两站宝塔 extension 目录写入「敏感文件后缀拦截」规则
#   - 为缺少 ACME 放行的站点补 /.well-known/acme-challenge/ 放行段
#   - 改动前备份 → nginx -t 通过才 reload；失败自动撤销本次新增文件
#
# 用法：
#   bash deploy/security/harden-nginx.sh                     # 执行加固 + 校验
#   bash deploy/security/harden-nginx.sh --dry-run           # 只打印将写入的内容
#   bash deploy/security/harden-nginx.sh --verify            # 只校验，不改动
#   bash deploy/security/harden-nginx.sh --check-acme-dir    # 实测 ACME 校验文件的落盘目录
#                                                            # （会在 <站点根>/.well-known/acme-challenge/
#                                                            #   放置临时探针文件并立即删除）
#
# 前置条件：站点主配置必须 include 自己那份 extension 目录，例如
#   include /www/server/panel/vhost/nginx/extension/test.luoteng.top/*.conf;
#   缺这一行时本脚本写入的规则不生效，且 HTTP 状态码会与「规则已生效」无法区分。
#   注意必须按域名分别 include；写成 extension/*/*.conf 会把另一站点的规则
#   （其中 ACME location 的 root 指向另一站点）拉进本 server 块，导致 duplicate location。
#
# 设计约束：
#   - 本脚本不修改任何站点主配置（include 那一行需手工补，脚本会检测并给出确切内容），
#     因此「宝塔重存站点配置」不会影响加固结果。
#   - 幂等：重复执行只覆盖自己写入的两个文件，不产生重复 location。
#   - 站点主配置未 include 对应 extension 目录时，会明确提示且校验判为失败（规则实际不生效）。
# ============================================================
set -euo pipefail

NGINX_BIN="${NGINX_BIN:-/www/server/nginx/sbin/nginx}"
NGX_DIR="${NGX_DIR:-/www/server/panel/vhost/nginx}"
EXT_DIR="$NGX_DIR/extension"
BACKUP_DIR="${BACKUP_DIR:-/root/nginx-hardening-backup-$(date +%Y%m%d-%H%M%S)}"

# 站点清单：域名|站点根目录|主配置文件名
SITES=(
    "luoteng.top|/www/wwwroot/luoteng.top|luoteng.top.conf"
    "test.luoteng.top|/www/wwwroot/luoteng.top.test|test.luoteng.top.conf"
)

DENY_FILE="zz-deny-secret.conf"
ACME_FILE="zz-acme-challenge.conf"

MODE="apply"
for arg in "$@"; do
    case "$arg" in
        --verify)         MODE="verify" ;;
        --dry-run)        MODE="dry-run" ;;
        --check-acme-dir) MODE="check-acme-dir" ;;
        -h|--help) sed -n '2,30p' "$0"; exit 0 ;;
        *) echo "未知参数：$arg（可用：--verify / --dry-run / --check-acme-dir）" >&2; exit 2 ;;
    esac
done

info() { printf '%s\n' "$*"; }
step() { printf '\n==> %s\n' "$*"; }

# ---------- 待写入的规则体 ----------

deny_body() {
    cat <<'NGINX'
# 敏感文件后缀拦截（凭据 / 备份 / 日志 / 文档）
#
# 为什么需要：location /api/ 的 try_files 会把该目录下的「非 .php 文件」当静态文件
#   原样输出，所以落在 web 目录里的纯文本密钥（*.key）会被直接下载。
#   2026-09-19 测试站 /api/deepseek.key 曾返回 HTTP 200 + 35 字节明文。
# 为什么放 extension 目录：宝塔重存站点主配置会覆盖手改内容，extension 目录不受影响。
# 匹配优先级：regex location 优先于 location /api/ 这类前缀匹配，故 /api/xxx.key 同样被拦。
location ~ \.(local\.php|key|pem|crt|cer|p12|pfx|env|sql|md|log|bak|old|swp)$ {
    deny all;
    return 403;
}
NGINX
}

acme_body() {
    local site_root="$1"
    cat <<NGINX
# ACME HTTP-01 证书续期放行
#
# 为什么需要：站点根由 location / 的 try_files 回退到 index.html，若 /.well-known/
#   acme-challenge/ 没有独立 location，校验请求会被 SPA 吃掉并返回 200 HTML，
#   ACME 服务端拿不到校验串即判定失败，证书无法自动续期。
# ^~ 保证前缀匹配优先于正则；try_files 的 =404 保证文件不存在时返回 404 而非落回 SPA，
#   这也是判断规则是否生效的探针（应 404，不应 200）。
# root 指向校验文件实际落盘目录（宝塔写在站点根，而非 frontend/dist）。
location ^~ /.well-known/acme-challenge/ {
    root $site_root;
    default_type "text/plain";
    try_files \$uri =404;
    allow all;
    access_log off;
}
NGINX
}

# ---------- 校验 ----------

http_code() {
    local url="$1"
    curl -s -o /dev/null -w '%{http_code}' --max-time 20 "$url" 2>/dev/null || echo 000
}

verify_all() {
    local fail=0 domain site_root site_conf code

    # 前置：规则文件写对了但没被 include 时，一切「403/404」都来自旧规则，会给出误导性的通过结论。
    # 所以先确认 include 是否存在——这是最容易漏、也最难从 HTTP 状态码反推的一环。
    step "校验 0/3：站点主配置已 include 自己的 extension 目录"
    for entry in "${SITES[@]}"; do
        IFS='|' read -r domain site_root site_conf <<< "$entry"
        if [ ! -f "$NGX_DIR/$site_conf" ]; then
            info "  WARN 未找到 $NGX_DIR/$site_conf，跳过该项"
            continue
        fi
        if grep -qs "include[[:space:]]*$EXT_DIR/$domain/" "$NGX_DIR/$site_conf"; then
            info "  OK   $site_conf 已 include extension/$domain"
        else
            info "  FAIL $site_conf 未 include extension/$domain —— 本目录下的规则不会生效"
            info "       修法：在 $site_conf 的 HTTPS server{} 块内加一行"
            info "         include $EXT_DIR/$domain/*.conf;"
            info "       注意不要写成 $EXT_DIR/*/*.conf（会把另一站点的规则与 ACME root 拉进本块）"
            fail=1
        fi
    done

    step "校验 1/3：密钥类文件不可下载（期望 403）"
    for entry in "${SITES[@]}"; do
        IFS='|' read -r domain site_root site_conf <<< "$entry"
        for path in "/api/deepseek.key" "/api/ai-keys.local.php"; do
            code="$(http_code "https://$domain$path")"
            if [ "$code" = "403" ]; then
                info "  OK   https://$domain$path → 403"
            else
                info "  FAIL https://$domain$path → $code（期望 403）"
                fail=1
            fi
        done
        # 对照：不存在的路径应 404。两站返回 200 说明命中了 SPA 回退，
        # 此时「403」才可信（不能只看状态码是不是「拒绝」，要能和回退页区分开）。
        code="$(http_code "https://$domain/api/definitely-not-here-xyz.php")"
        if [ "$code" = "404" ]; then
            info "  OK   对照 https://$domain/api/definitely-not-here-xyz.php → 404"
        else
            info "  WARN 对照 https://$domain/api/definitely-not-here-xyz.php → $code（期望 404；非 404 时上面的 403 结论需按响应体再确认）"
        fi
    done

    step "校验 2/3：ACME 校验路径不得被 SPA 回退（期望 404，200 即续期会失败）"
    for entry in "${SITES[@]}"; do
        IFS='|' read -r domain site_root site_conf <<< "$entry"
        code="$(http_code "https://$domain/.well-known/acme-challenge/luoteng-probe")"
        if [ "$code" = "404" ]; then
            info "  OK   https://$domain/.well-known/acme-challenge/… → 404"
        else
            info "  FAIL https://$domain/.well-known/acme-challenge/… → $code（期望 404）"
            info "       200 通常有两种成因：① extension 未被 include（见校验 0/3）；"
            info "       ② 已 include 但 $site_root 与 ACME 校验文件的实际落盘目录不一致"
            fail=1
        fi
    done

    printf '\n'
    if [ "$fail" -eq 0 ]; then
        info "校验结果：全部通过"
    else
        info "校验结果：存在失败项，需按上面的 FAIL 行处理"
    fi
    return "$fail"
}

# ---------- ACME 落盘目录实测（需要写权限，故仅在显式指定时执行） ----------

check_acme_dir() {
    local fail=0 domain site_root site_conf rel body
    step "校验 3/3：ACME 校验文件的落盘目录是否与 location root 一致"
    info "  做法：在 <站点根>/.well-known/acme-challenge/ 放一个探针文件并回读，"
    info "        回读到探针内容才算 root 正确；这能区分「规则没生效」与「root 指错了」。"
    for entry in "${SITES[@]}"; do
        IFS='|' read -r domain site_root site_conf <<< "$entry"
        rel="/.well-known/acme-challenge/zz-probe-$$"
        if ! mkdir -p "$site_root/.well-known/acme-challenge" 2>/dev/null; then
            info "  WARN 无法写入 $site_root/.well-known/acme-challenge，跳过 $domain"
            continue
        fi
        printf 'luoteng-acme-probe\n' > "$site_root$rel" 2>/dev/null
        body="$(curl -s --max-time 20 "https://$domain$rel" 2>/dev/null)"
        rm -f "$site_root$rel" 2>/dev/null

        if [ "$body" = "luoteng-acme-probe" ]; then
            info "  OK   https://$domain$rel → 探针内容正确（root $site_root 可用）"
        elif printf '%s' "$body" | grep -qi '<div id="app"'; then
            info "  FAIL https://$domain$rel → 返回 SPA 页面：extension 未被 include（见校验 0/3）"
            fail=1
        else
            info "  FAIL https://$domain$rel → 未回读到探针内容：校验文件实际不在 $site_root"
            info "       请确认宝塔把 ACME 校验文件写到哪个目录（常见为 frontend/dist/.well-known/），"
            info "       再相应修改 $EXT_DIR/$domain/$ACME_FILE 里的 root"
            fail=1
        fi
    done
    return "$fail"
}

# ---------- dry-run ----------

if [ "$MODE" = "dry-run" ]; then
    info "dry-run：以下内容将被写入（不会真正落盘）"
    for entry in "${SITES[@]}"; do
        IFS='|' read -r domain site_root site_conf <<< "$entry"
        printf '\n---------- %s/%s/%s ----------\n' "$EXT_DIR" "$domain" "$DENY_FILE"
        deny_body
        printf '\n---------- %s/%s/%s ----------\n' "$EXT_DIR" "$domain" "$ACME_FILE"
        acme_body "$site_root"
    done
    exit 0
fi

# ---------- verify-only ----------

if [ "$MODE" = "verify" ]; then
    if verify_all; then exit 0; else exit 1; fi
fi

# ---------- ACME 落盘目录实测 ----------

if [ "$MODE" = "check-acme-dir" ]; then
    if check_acme_dir; then exit 0; else exit 1; fi
fi

# ---------- 执行加固 ----------

info "Nginx 安全加固"
info "  nginx    : $NGINX_BIN"
info "  配置根    : $NGX_DIR"
info "  备份目录  : $BACKUP_DIR"

if [ ! -x "$NGINX_BIN" ]; then
    echo "错误：找不到可执行的 nginx（$NGINX_BIN）。可用 NGINX_BIN=/path/to/nginx 覆盖。" >&2
    exit 1
fi

# 0) 基线：改动前 nginx -t 必须通过，否则后续任何判断都不可靠
step "基线检查：nginx -t"
if ! "$NGINX_BIN" -t; then
    echo "错误：当前 nginx 配置本身未通过 nginx -t，请先修复再运行本脚本。" >&2
    exit 1
fi

# 1) 备份
step "备份现有配置"
mkdir -p "$BACKUP_DIR"
for entry in "${SITES[@]}"; do
    IFS='|' read -r domain site_root site_conf <<< "$entry"
    if [ -f "$NGX_DIR/$site_conf" ]; then
        cp -p "$NGX_DIR/$site_conf" "$BACKUP_DIR/" && info "  已备份 $site_conf"
    else
        info "  ⚠️  未找到 $NGX_DIR/$site_conf"
    fi
    if [ -d "$EXT_DIR/$domain" ]; then
        cp -rp "$EXT_DIR/$domain" "$BACKUP_DIR/ext-$domain" && info "  已备份 extension/$domain"
    fi
done

# 2) 写入规则
CREATED=()
INCLUDE_MISSING=()
step "写入敏感文件拦截与 ACME 放行规则"
for entry in "${SITES[@]}"; do
    IFS='|' read -r domain site_root site_conf <<< "$entry"
    site_ext="$EXT_DIR/$domain"
    mkdir -p "$site_ext"

    deny_path="$site_ext/$DENY_FILE"
    deny_body > "$deny_path"
    CREATED+=("$deny_path")
    info "  已写入 $deny_path"

    acme_path="$site_ext/$ACME_FILE"
    # 已有 acme-challenge 规则时不再添加：同一 server 块内重复的 location 会让 nginx -t 失败
    if grep -rsq "acme-challenge" "$NGX_DIR/$site_conf" "$site_ext" 2>/dev/null \
       || grep -rsq "acme-challenge" "$NGX_DIR/rewrite/$domain.conf" 2>/dev/null; then
        info "  跳过 ACME：$domain 已有 acme-challenge 规则"
    else
        acme_body "$site_root" > "$acme_path"
        CREATED+=("$acme_path")
        info "  已写入 $acme_path"
    fi

    # 规则要生效，站点主配置必须 include「自己那份」extension 目录。
    # 必须按域名分别 include，绝不能用 extension/*/*.conf：那会把另一个站点的规则
    # 一起拉进本 server 块，其中 ACME location 的 root 指向另一个站点，
    # 轻则校验目录取错，重则同块内出现重复 location 使 nginx -t 失败。
    if ! grep -qs "extension/$domain" "$NGX_DIR/$site_conf" 2>/dev/null; then
        info "  ⚠️  $site_conf 未 include extension/$domain，本次写入的规则不会生效"
        INCLUDE_MISSING+=("$domain|$site_conf")
    fi
done

# 3) nginx -t 闸门：不通过就撤销本次新增，绝不 reload
step "校验：nginx -t"
if ! "$NGINX_BIN" -t; then
    echo "错误：nginx -t 未通过，正在撤销本次新增文件（原配置未改动）…" >&2
    if [ "${#CREATED[@]}" -gt 0 ]; then
        for f in "${CREATED[@]}"; do
            rm -f "$f" && echo "  已删除 $f"
        done
    fi
    echo "回滚完成。运行中的 nginx 未受影响。备份保留在 $BACKUP_DIR" >&2
    exit 1
fi
info "  nginx -t 通过"

# 4) reload
step "reload nginx"
"$NGINX_BIN" -s reload
info "  已 reload"

# 5) 校验
if verify_all; then
    VERIFY_OK=1
else
    VERIFY_OK=0
fi

printf '\n'
if [ "$VERIFY_OK" = "1" ]; then
    info "加固完成，校验全部通过。"
else
    info "已 reload，但校验存在失败项（见上方 FAIL 行），请先处理再视为完成。"
fi

# 规则文件写对了但没被 include 时，规则完全不生效。这是最容易漏的一步，单独提示。
if [ "${#INCLUDE_MISSING[@]}" -gt 0 ]; then
    printf '\n'
    info "❗ 需要手工补 include（否则上面的规则全部不生效）："
    for item in "${INCLUDE_MISSING[@]}"; do
        IFS='|' read -r domain site_conf <<< "$item"
        info "  文件：$site_conf"
        info "  在其中的 HTTPS server{} 块内加一行："
        info "      include $EXT_DIR/$domain/*.conf;"
        info "  加完执行：$NGINX_BIN -t && $NGINX_BIN -s reload"
        info "  再复核：bash $0 --verify"
        info ""
    done
    info "  提示：不要写成 $EXT_DIR/*/*.conf —— 那会把另一站点的规则（含指向另一站点的"
    info "        ACME location root）拉进本 server 块，造成 duplicate location 或校验目录取错。"
fi

info "备份目录：$BACKUP_DIR"
info "如需回滚："
for entry in "${SITES[@]}"; do
    IFS='|' read -r domain site_root site_conf <<< "$entry"
    info "  rm -f $EXT_DIR/$domain/$DENY_FILE $EXT_DIR/$domain/$ACME_FILE"
done
info "  $NGINX_BIN -t && $NGINX_BIN -s reload"
info ""
info "注意：本次只处理 Nginx 层。密钥文件仍在 web 目录内，建议再执行："
info "  php deploy/security/inline-ai-key.php <站点>/api/ai-keys.local.php          # 预检"
info "  php deploy/security/inline-ai-key.php <站点>/api/ai-keys.local.php --apply  # 执行"

if [ "$VERIFY_OK" = "1" ]; then exit 0; else exit 1; fi
