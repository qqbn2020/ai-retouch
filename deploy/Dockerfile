FROM php:8.3-fpm-alpine

LABEL maintainer="ai-retouch" description="商业 AI 修图系统 Laravel 服务端"

# 系统依赖：GD 图像处理（显式水印）、zip（批量打包）、intl、Redis
RUN apk add --no-cache \
        bash coreutils curl git unzip \
        freetype freetype-dev libjpeg-turbo libjpeg-turbo-dev libpng libpng-dev \
        libzip libzip-dev oniguruma-dev icu-dev libxml2-dev \
        mysql-client tzdata \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql gd zip bcmath intl opcache \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && cp /usr/share/zoneinfo/Asia/Shanghai /etc/localtime \
    && echo "Asia/Shanghai" > /etc/timezone

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www

COPY . .

RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader \
    && mkdir -p storage/app/tmp storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache

COPY deploy/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

USER www-data
EXPOSE 9000

ENTRYPOINT ["entrypoint.sh"]
CMD ["php-fpm"]
