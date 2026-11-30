# 只构建运行环境：博客代码由宿主机目录挂载到 /var/www/html（见 docker-compose.yml）
# 基础镜像地址可用 --build-arg BASE_IMAGE 覆盖（国内网络用镜像加速器）
ARG BASE_IMAGE=php:8.2-apache
FROM ${BASE_IMAGE}

ENV TZ=Asia/Shanghai

# 系统依赖 + PHP 扩展（gd 需 jpeg/webp/freetype，zip 用于备份打包，mbstring 需 libonig）
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libpng-dev \
        libjpeg62-turbo-dev \
        libfreetype6-dev \
        libwebp-dev \
        libzip-dev \
        libonig-dev \
        unzip \
        tzdata \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" gd pdo_mysql mbstring zip opcache \
    && a2enmod rewrite headers expires \
    && rm -rf /var/lib/apt/lists/*

# Apache 站点配置：站点根目录指向 public/，启用 .htaccess 重写
RUN echo 'ServerName localhost' >> /etc/apache2/apache2.conf
COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-blog.ini

# 启动脚本：生成 .env、创建运行时目录、修正挂载目录权限
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
# 镜像内不包含任何博客代码，只保留一个空的站点根目录（实际内容由宿主机挂载）
RUN chmod +x /usr/local/bin/entrypoint.sh \
    && mkdir -p /var/www/html \
    && chown www-data:www-data /var/www/html

WORKDIR /var/www/html

EXPOSE 80

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["apache2-foreground"]
