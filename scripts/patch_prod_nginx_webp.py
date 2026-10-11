#!/usr/bin/env python3
# 就地给生产 luoteng.top.conf 的 /uploads/ location 增加 WebP 内容协商
# 适配生产既有结构：通用静态 location 已存在，需在其前插入 jpg/png 协商规则
# （正则 location 按出现顺序匹配，先命中者生效）
import sys, io

PATH = "/www/server/panel/vhost/nginx/luoteng.top.conf"
with io.open(PATH, "r", encoding="utf-8") as f:
    content = f.read()

OLD = '''        # uploads/ 下静态资源同样走缓存（图片/字体 1 年）
        # 单条 Cache-Control：原先 expires + add_header 会发出两条同名头
        # （max-age 一条、public/immutable 一条），语义靠浏览器合并兜底。
        location ~* \\.(jpg|jpeg|png|gif|webp|svg|ico|woff|woff2|ttf|eot|otf)$ {
            add_header Cache-Control "public, max-age=31536000, immutable";
            access_log off;
        }'''

NEW = '''        # WebP 内容协商：浏览器 Accept 含 image/webp 且存在同名 .webp 时返回 webp（体积更小）
        # 必须置于通用静态规则之前——正则 location 按出现顺序匹配，先命中者生效。
        location ~* \\.(jpe?g|png)$ {
            add_header Cache-Control "public, max-age=31536000, immutable";
            add_header Vary Accept;
            access_log off;
            set $want_webp "";
            if ($http_accept ~* "image/webp") { set $want_webp A; }
            if (-f $document_root$uri.webp) { set $want_webp "${want_webp}B"; }
            if ($want_webp = AB) { rewrite ^ $uri.webp last; }
            try_files $uri =404;
        }

        # uploads/ 下其余静态资源同样走缓存（图片/字体 1 年）
        # 单条 Cache-Control：原先 expires + add_header 会发出两条同名头
        # （max-age 一条、public/immutable 一条），语义靠浏览器合并兜底。
        location ~* \\.(gif|webp|svg|ico|woff|woff2|ttf|eot|otf)$ {
            add_header Cache-Control "public, max-age=31536000, immutable";
            add_header Vary Accept;
            access_log off;
            try_files $uri =404;
        }'''

if NEW in content:
    print("ALREADY_PATCHED"); sys.exit(0)
if OLD not in content:
    print("PATCH_TARGET_NOT_FOUND"); sys.exit(2)

content = content.replace(OLD, NEW, 1)
with io.open(PATH, "w", encoding="utf-8") as f:
    f.write(content)
print("PATCHED_OK")
