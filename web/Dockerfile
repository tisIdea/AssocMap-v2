# Build locked browser assets (including the locally served OCR assets).
FROM node:22-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
ENV VITE_APP_NAME=AssocMap
RUN npm run build

# Apache serves only Laravel's public directory.
FROM php:8.4-apache-bookworm
RUN apt-get update && apt-get install -y --no-install-recommends libpq-dev unzip ca-certificates \
    && docker-php-ext-install -j2 pdo_pgsql \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod rewrite
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
WORKDIR /var/www/html
COPY . .
RUN composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader \
    && composer check-platform-reqs --no-dev
COPY --from=assets /app/public/build ./public/build
COPY --from=assets /app/public/vendor/id-processing ./public/vendor/id-processing
COPY scripts/render-apache.conf /etc/apache2/sites-available/000-default.conf
RUN printf '%s\n' 'upload_max_filesize=10M' 'post_max_size=12M' 'memory_limit=128M' 'display_errors=Off' 'log_errors=On' > /usr/local/etc/php/conf.d/assocmap.ini \
    && printf '%s\n' '<IfModule mpm_prefork_module>' 'StartServers 1' 'MinSpareServers 1' 'MaxSpareServers 2' 'MaxRequestWorkers 3' 'MaxConnectionsPerChild 500' '</IfModule>' > /etc/apache2/mods-available/mpm_prefork.conf \
    && mkdir -p storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod 755 scripts/render-start.sh
EXPOSE 10000
CMD ["./scripts/render-start.sh"]
