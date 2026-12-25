FROM node:22-bookworm-slim AS avatar-assets
COPY deployment/runtime/install-avatar-assets.sh /tmp/install-avatar-assets.sh
RUN bash /tmp/install-avatar-assets.sh /avatar-assets

FROM php:8.4-apache-bookworm
RUN apt-get update && apt-get install -y --no-install-recommends libpng-dev libjpeg62-turbo-dev libfreetype6-dev libonig-dev libcurl4-openssl-dev libzip-dev ffmpeg espeak-ng ca-certificates fonts-dejavu-core util-linux poppler-utils python3 python3-venv && docker-php-ext-configure gd --with-freetype --with-jpeg && docker-php-ext-install -j2 gd mbstring curl pdo_mysql pcntl zip && a2enmod headers && rm -rf /var/lib/apt/lists/*
COPY --from=avatar-assets /usr/local/bin/node /usr/local/bin/node
# Pinned upstream release; updates are reviewed and rebuilt, never performed by web requests.
RUN python3 -m venv /opt/studio-ytdlp && /opt/studio-ytdlp/bin/pip install --no-cache-dir 'yt-dlp[default]==2026.12.12' && /opt/studio-ytdlp/bin/yt-dlp --version
COPY deployment/runtime/studio.conf /etc/apache2/sites-available/000-default.conf
COPY deployment/runtime/php.ini /usr/local/etc/php/conf.d/zz-studio.ini
WORKDIR /app
COPY . /app
COPY --from=avatar-assets /avatar-assets /app/public/vendor/avatar-live
# Fail the image build instead of starting with an incomplete database schema.
RUN test -s /app/schema.sql
# Deployed build identity for /version.php (Coolify supplies these build arguments).
ARG SOURCE_COMMIT=""
ARG COOLIFY_BRANCH=""
RUN php -r '$c=strtolower((string)getenv("SOURCE_COMMIT"));$b=(string)getenv("COOLIFY_BRANCH");file_put_contents("/app/build-info.json",json_encode(["commit"=>preg_match("/^[a-f0-9]{7,40}$/D",$c)?$c:"","branch"=>preg_match("#^[A-Za-z0-9._/-]{1,100}$#D",$b)?$b:"","built_at"=>gmdate("c")]));'
# Build shared editorial sample videos on CPU; no network or billable generation.
RUN php bin/starter-media.php
RUN mkdir -p /state/assets /state/voices /state/locks && chown -R www-data:www-data /state
ENV STUDIO_CONFIG=/config/config.php
