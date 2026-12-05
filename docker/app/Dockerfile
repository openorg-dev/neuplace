# =========================
# 1️⃣ Composer
# =========================
FROM php:8.4-cli AS composer

WORKDIR /app

RUN apt-get update && apt-get install -y \
    git unzip libzip-dev \
 && docker-php-ext-install zip pcntl

COPY composer.json composer.lock ./

RUN php -r "copy('https://getcomposer.org/installer', 'composer-setup.php');" \
 && php composer-setup.php --install-dir=/usr/local/bin --filename=composer \
 && rm composer-setup.php

RUN composer install \
  --no-dev \
  --no-interaction \
  --prefer-dist \
  --optimize-autoloader \
  --no-scripts

# =========================
# 2️⃣ Node / Vite
# =========================
FROM node:24-alpine AS node

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

COPY . .
COPY --from=composer /app/vendor ./vendor

ARG VITE_REVERB_APP_KEY
ARG VITE_REVERB_HOST
ARG VITE_REVERB_PORT
ARG VITE_REVERB_SCHEME

ENV VITE_REVERB_APP_KEY=${VITE_REVERB_APP_KEY}
ENV VITE_REVERB_HOST=${VITE_REVERB_HOST}
ENV VITE_REVERB_PORT=${VITE_REVERB_PORT}
ENV VITE_REVERB_SCHEME=${VITE_REVERB_SCHEME}

RUN npm run build

# =========================
# 3️⃣ Runtime Base
# =========================
FROM php:8.4-fpm AS runtime-base

# Build metadata (injected by CI/CD)
ARG APP_VERSION=dev
ARG APP_COMMIT=unknown
ARG BUILD_DATE=unknown

LABEL org.opencontainers.image.version="${APP_VERSION}" \
      org.opencontainers.image.revision="${APP_COMMIT}" \
      org.opencontainers.image.created="${BUILD_DATE}"

ENV APP_VERSION=${APP_VERSION} \
    APP_COMMIT=${APP_COMMIT} \
    BUILD_DATE=${BUILD_DATE}

RUN apt-get update && apt-get install -y \
    nginx supervisor bash default-mysql-client curl \
    libicu-dev libzip-dev unzip \
 && docker-php-ext-install intl pdo pdo_mysql zip opcache pcntl \
 && pecl install redis \
 && docker-php-ext-enable redis \
 && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

COPY docker/entrypoint.sh /entrypoint.sh
COPY docker/supervisor.conf /etc/supervisor/conf.d/supervisord.conf
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf

RUN rm -f /etc/nginx/sites-enabled/default \
 && sed -i 's/\r$//' /entrypoint.sh \
 && chmod +x /entrypoint.sh

# =========================
# PHP-FPM / runtime paths
# =========================
RUN mkdir -p /var/log/php-fpm /run/php \
 && chown -R www-data:www-data /var/log/php-fpm /run/php \
 && cp /usr/local/etc/php/php.ini-production /usr/local/etc/php/php.ini \
 && echo "memory_limit = 512M" >> /usr/local/etc/php/php.ini \
 && echo "upload_max_filesize = 50M" >> /usr/local/etc/php/php.ini \
 && echo "post_max_size = 50M" >> /usr/local/etc/php/php.ini \
 && echo "expose_php = Off" >> /usr/local/etc/php/php.ini

COPY docker/php-fpm/www.conf /usr/local/etc/php-fpm.d/www.conf

EXPOSE 80
ENTRYPOINT ["/entrypoint.sh"]

# =========================
# 4️⃣ CE clean source stage (strip dev/seed/ops files from image layers)
# =========================
FROM busybox:1.37 AS src-ce

WORKDIR /src
COPY . .

RUN rm -rf \
    /src/database/seeders/ExtractedEmailSeeder.php \
    /src/database/seeders/GoogleTokenSeeder.php \
    /src/database/seeders/SourceSeeder.php \
    /src/database/seeders/UserSourceSettingSeeder.php \
    /src/docker \
    /src/ce \
    /src/scripts

# =========================
# 5️⃣ Community Edition (CE) target
# =========================
FROM runtime-base AS ce

LABEL org.opencontainers.image.title="Neuplace CE" \
      org.opencontainers.image.source="https://github.com/openorg-dev/neuplace"

COPY --from=src-ce /src .
COPY --from=composer /app/vendor ./vendor
COPY --from=node /app/public/build ./public/build

RUN mkdir -p \
    storage/logs \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/app/public/source-icons \
    storage/app/private \
    storage/app/purifier \
    storage/app/updater-requests \
    bootstrap/cache \
 && chown -R www-data:www-data \
    storage \
    bootstrap/cache \
    resources \
    app \
 && find storage bootstrap/cache app -type d -exec chmod 755 {} \; \
 && find storage bootstrap/cache app -type f -exec chmod 644 {} \; \
 && ln -sfn /var/www/html/storage/app/public \
             /var/www/html/public/storage \
 && ln -sfn /var/www/html/storage/app/public/source-icons \
             /var/www/html/public/source-icons
