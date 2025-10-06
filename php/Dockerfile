# =====================================
# DOCKERFILE PHP-FPM HELIOS - VERSION MINIMALE
# =====================================

FROM php:8.2-fpm-alpine

# Installer les dépendances système nécessaires
RUN apk add --no-cache \
    bash \
    curl \
    mysql-client \
    freetype-dev \
    libjpeg-turbo-dev \
    libpng-dev \
    libzip-dev \
    icu-dev \
    oniguruma-dev \
    autoconf \
    g++ \
    make \
    linux-headers

# Installer les extensions PHP essentielles + sockets
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) \
        pdo \
        pdo_mysql \
        mysqli \
        gd \
        mbstring \
        intl \
        zip \
        bcmath \
        opcache \
        calendar \
        sockets

# Installer Composer
COPY --from=composer:2.6 /usr/bin/composer /usr/bin/composer

# Copier configuration PHP
COPY php.ini /usr/local/etc/php/conf.d/99-helios.ini

# Copier script de démarrage
COPY start-services.sh /usr/local/bin/start-services.sh
RUN chmod +x /usr/local/bin/start-services.sh

# Créer utilisateur et dossiers
RUN addgroup -g 1000 helios \
    && adduser -u 1000 -G helios -s /bin/bash -D helios \
    && mkdir -p /var/www/html /var/log/php \
    && chown -R helios:helios /var/www/html /var/log/php

# Nettoyer
RUN apk del autoconf g++ make \
    && rm -rf /var/cache/apk/*

WORKDIR /var/www/html
USER helios
EXPOSE 9000 8080

CMD ["/usr/local/bin/start-services.sh"]