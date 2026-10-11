#!/usr/bin/env python3
# 就地给 test.luoteng.top.conf 的 /uploads/ location 增加 WebP 内容协商 + 长缓存
import sys, io

PATH = "/www/server/panel/vhost/nginx/test.luoteng.top.conf"
with io.open(PATH, "r", encoding="utf-8") as f:
    content = f.read()

OLD = '''    location ^~ /uploads/ {
        root /www/wwwroot/luoteng.top.test;
        location ~ \\.(php|php5|phtml|phps|php7|php8|pl|py|sh|cgi)$ {
            deny all;
            return 403;
        }
        # 图片等静态资源仍可正常访问
        try_files $uri =404;
    }'''

NEW = '''    location ^~ /uploads/ {
        root /www/wwwroot/luoteng.top.test;
        location ~ \\.(php|php5|phtml|phps|php7|php8|pl|py|sh|cgi)$ {
            deny all;
            return 403;
        }

        # WebP 内容协商：浏览器 Accept 含 image/webp 且存在同名 .webp 时返回 webp（更小）
        location ~* \\.(jpe?g|png)$ {
            expires 365d;
            add_header Cache-Control "public, immutable";
            add_header Vary Accept;
            access_log off;
            set $want_webp "";
            if ($http_accept ~* "image/webp") { set $want_webp A; }
            if (-f $document_root$uri.webp) { set $want_webp "${want_webp}B"; }
            if ($want_webp = AB) { rewrite ^ $uri.webp last; }
            try_files $uri =404;
        }

        location ~* \\.(gif|webp|svg|ico|bmp)$ {
            expires 365d;
            add_header Cache-Control "public, immutable";
            access_log off;
            try_files $uri =404;
        }

        try_files $uri =404;
    }'''

if OLD not in content:
    # 容错：若 root 行不存在也尝试匹配无 root 版本
    OLD2 = OLD.replace("        root /www/wwwroot/luoteng.top.test;\n", "")
    if OLD2 in content:
        OLD = OLD2
    else:
        print("PATCH_TARGET_NOT_FOUND"); sys.exit(2)

if NEW in content:
    print("ALREADY_PATCHED"); sys.exit(0)

content = content.replace(OLD, NEW, 1)
with io.open(PATH, "w", encoding="utf-8") as f:
    f.write(content)
print("PATCHED_OK")
