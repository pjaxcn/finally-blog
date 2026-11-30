#!/bin/sh
set -e

cd /var/www/html

# 代码目录由宿主机挂载，缺失时直接给出提示，便于排查挂载配置
if [ ! -f public/index.php ]; then
    echo "[entrypoint] 未检测到博客代码，请检查 docker-compose.yml 是否把宿主机目录挂载到 /var/www/html" >&2
    exec "$@"
fi

: "${DB_HOST:=db}"
: "${DB_PORT:=3306}"
: "${DB_NAME:=blog}"
: "${DB_USER:=blog}"
: "${DB_PASS:=}"
: "${DB_PREFIX:=pjax_}"
: "${APP_DEBUG:=false}"

# 转义为 ThinkPHP .env 可识别的双引号字符串
dq() {
    printf '"%s"' "$(printf '%s' "$1" | sed -e 's/\\/\\\\/g' -e 's/"/\\"/g')"
}

# .env 只在缺失或为空时生成；安装向导写入的配置会被保留
if [ ! -s .env ]; then
    cat > .env <<EOF
APP_DEBUG = ${APP_DEBUG}

DB_TYPE = mysql
DB_HOST = $(dq "$DB_HOST")
DB_NAME = $(dq "$DB_NAME")
DB_USER = $(dq "$DB_USER")
DB_PASS = $(dq "$DB_PASS")
DB_PORT = $(dq "$DB_PORT")
DB_CHARSET = utf8mb4
DB_PREFIX = $(dq "$DB_PREFIX")

DEFAULT_LANG = zh-cn
EOF
fi

mkdir -p runtime/cache runtime/temp runtime/log runtime/session \
         public/storage/uploads public/storage/tools

if [ "$(id -u)" = "0" ]; then
    chown -R www-data:www-data runtime public/storage 2>/dev/null || true
fi
chmod -R 775 runtime public/storage 2>/dev/null || true
# 安装向导需要在根目录写 install.lock、在 public 写 robots.txt
chmod 777 . public 2>/dev/null || true
chmod 666 .env 2>/dev/null || true
[ -f install.lock ] && chmod 666 install.lock 2>/dev/null || true

exec "$@"
