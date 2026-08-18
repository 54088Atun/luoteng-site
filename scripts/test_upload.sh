#!/usr/bin/env bash
# ============================================================
# 上传接口回归验证脚本（第 13 步）
#
# 覆盖用例：
#   1. 正常图片上传 → 成功
#   2. 伪造扩展名 exe 改名 .jpg → 拒绝（MIME 校验）
#   3. 16MB 假图片 → 「图片不能超过 15MB」（大小校验）
#   4. 文本文件改名 .zip → 拒绝（ZIP 魔数校验）
#
# 用法（方式 A：环境变量传参，不落盘密码）：
#   LT_ADMIN_USER='你的账号' LT_ADMIN_PASS='你的密码' \
#     bash scripts/test_upload.sh https://www.luoteng.top
#
# 用法（方式 B：直接编辑下方变量）：
#   修改 USER / PASS / BASE_URL 后执行 bash scripts/test_upload.sh
#
# 前置：上传接口已部署第 13 步加固代码 + Nginx client_max_body_size 已生效
# ============================================================
set -u

# === 配置（可被环境变量覆盖） ===
BASE_URL="${1:-https://www.luoteng.top}"
USER="${LT_ADMIN_USER:-}"
PASS="${LT_ADMIN_PASS:-}"

if [ -z "$USER" ] || [ -z "$PASS" ]; then
    echo "[错误] 请提供管理员账号密码："
    echo "  LT_ADMIN_USER='账号' LT_ADMIN_PASS='密码' bash $0 $BASE_URL"
    exit 1
fi

COOKIE="$(mktemp)"
TMPDIR="$(mktemp -d)"
PASS_COUNT=0
FAIL_COUNT=0

cleanup() {
    rm -f "$COOKIE"
    rm -rf "$TMPDIR"
}
trap cleanup EXIT

# === 1. 管理员登录（保存 session cookie） ===
echo "=== [1/5] 管理员登录 ==="
LOGIN_RESP=$(curl -s -c "$COOKIE" -b "$COOKIE" \
    -X POST "$BASE_URL/api/login.php" \
    -H 'Content-Type: application/json' \
    -d "{\"account\":\"$USER\",\"password\":\"$PASS\"}")

if echo "$LOGIN_RESP" | grep -q '登录成功'; then
    echo "  ✅ 登录成功"
elif echo "$LOGIN_RESP" | grep -q '登录尝试次数过多\|操作过于频繁'; then
    echo "  ❌ 登录被限流/锁定（IP 可能被第 4 步的防爆破锁定），请稍后重试"
    echo "    响应：$LOGIN_RESP"
    exit 1
else
    echo "  ❌ 登录失败（账号密码错误？）"
    echo "    响应：$LOGIN_RESP"
    exit 1
fi

# === 2. 从后台页面提取 CSRF Token ===
echo "=== [2/5] 获取 CSRF Token ==="
ADMIN_HTML=$(curl -s -b "$COOKIE" "$BASE_URL/pages/admin.php")
TOKEN=$(echo "$ADMIN_HTML" | grep -oP "window\.CSRF_TOKEN\s*=\s*'\K[^']+" | head -1)

if [ -z "$TOKEN" ]; then
    echo "  ❌ 无法从后台页面提取 CSRF Token"
    echo "     后台页响应前 300 字符：$(echo "$ADMIN_HTML" | head -c 300)"
    echo "     可能原因：站点闭站返回维护页 / 未登录 / admin.php 被 Nginx 403 拦截"
    exit 1
fi
echo "  ✅ Token 获取成功（${#TOKEN} 字符）"

# 会话自检：校验 token 是否被服务端接受（直接请求 admin 鉴权接口，不应 403 CSRF）
AUTH_CHECK=$(curl -s -b "$COOKIE" -H "X-CSRF-Token: $TOKEN" -X POST "$BASE_URL/api/admin/check.php" -H 'Content-Type: application/json' -d '{}')
echo "  会话自检响应：$AUTH_CHECK"

# === 构造测试文件 ===
# 1x1 像素合法 JPEG（base64 解码）
printf '%s' '/9j/4AAQSkZJRgABAQEAYABgAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/wAALCAABAAEBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AVN//2Q==' \
    | base64 -d > "$TMPDIR/valid.jpg"

# 伪造扩展名：MZ 头（exe）改名 .jpg
printf 'MZ\x90\x00\x03\x00\x00\x00\x04\x00\x00\x00\xff\xff\x00\x00' > "$TMPDIR/fake.jpg"

# 16MB 假图片（超过 15MB 上限，且非有效图片）
dd if=/dev/zero of="$TMPDIR/big.jpg" bs=1M count=16 2>/dev/null

# 文本内容改名 .zip
printf '这不是压缩包，只是普通文本' > "$TMPDIR/fake.zip"

# === 测试辅助函数 ===
# 上传并断言：$1=文件 $2=期望 HTTP 码 $3=期望响应关键字 $4=用例名
# CSRF 通过 X-CSRF-Token Header 传递（与前端 api-utils.js 一致，已验证有效）
run_test() {
    local file="$1" expect_code="$2" expect_msg="$3" name="$4"
    local resp code
    resp=$(curl -s -w '\n%{http_code}' -b "$COOKIE" \
        -X POST "$BASE_URL/api/admin/upload.php" \
        -H "X-CSRF-Token: $TOKEN" \
        -F "file=@$file")
    code=$(echo "$resp" | tail -1)
    body=$(echo "$resp" | sed '$d')

    if [ "$code" = "$expect_code" ] && echo "$body" | grep -q "$expect_msg"; then
        echo "  ✅ $name"
        PASS_COUNT=$((PASS_COUNT + 1))
    else
        echo "  ❌ $name"
        echo "     期望：HTTP $expect_code + 含「$expect_msg」"
        echo "     实际：HTTP $code，响应：$body"
        FAIL_COUNT=$((FAIL_COUNT + 1))
    fi
}

# === 3-6. 四项上传用例 ===
echo "=== [3/6] 用例 1：正常图片上传 ==="
run_test "$TMPDIR/valid.jpg" 200 '"ok":true' '正常图片上传成功'

echo "=== [4/6] 用例 2：伪造扩展名 exe.jpg ==="
run_test "$TMPDIR/fake.jpg" 400 '文件内容不是有效图片' '伪造扩展名被 MIME 校验拒绝'

echo "=== [5/6] 用例 3：16MB 大图 ==="
run_test "$TMPDIR/big.jpg" 400 '图片不能超过 15MB' '超大图片被大小校验拒绝'

echo "=== [6/6] 用例 4：文本改名 .zip ==="
run_test "$TMPDIR/fake.zip" 400 '文件内容不是有效 ZIP' '伪 zip 被魔数校验拒绝'

# === 汇总 ===
echo ""
echo "=== 汇总：通过 $PASS_COUNT / 4 ==="
if [ "$FAIL_COUNT" -eq 0 ]; then
    echo "🎉 全部用例通过，上传加固验证完成"
else
    echo "有 $FAIL_COUNT 个用例失败，请检查部署是否完整（upload.php 是否已同步）"
    exit 1
fi
