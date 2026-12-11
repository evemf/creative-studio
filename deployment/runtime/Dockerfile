FROM php:8.4-apache-bookworm
RUN apt-get update && apt-get install -y --no-install-recommends libpng-dev libjpeg62-turbo-dev libfreetype6-dev libonig-dev libcurl4-openssl-dev libzip-dev ffmpeg espeak-ng ca-certificates fonts-dejavu-core util-linux poppler-utils && docker-php-ext-configure gd --with-freetype --with-jpeg && docker-php-ext-install -j2 gd mbstring curl pdo_mysql pcntl zip && a2enmod headers && rm -rf /var/lib/apt/lists/*
COPY deployment/runtime/studio.conf /etc/apache2/sites-available/000-default.conf
COPY deployment/runtime/php.ini /usr/local/etc/php/conf.d/zz-studio.ini
WORKDIR /app
COPY . /app
# Build shared editorial sample videos on CPU; no network or billable generation.
RUN php bin/starter-media.php
RUN mkdir -p /state/assets /state/voices /state/locks && chown -R www-data:www-data /state
ENV STUDIO_CONFIG=/config/config.php
