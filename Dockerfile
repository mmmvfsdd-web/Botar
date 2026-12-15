FROM php:8.4-cli

RUN apt-get update \
    && apt-get install -y --no-install-recommends libcurl4-openssl-dev libjpeg62-turbo-dev libpng-dev libwebp-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install curl gd \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app
COPY . .

# Runtime state is ephemeral on Railway unless a volume is attached.
RUN mkdir -p Logs && chmod 0775 Logs

EXPOSE 8080
CMD ["sh", "-c", "php -S 0.0.0.0:${PORT:-8080} index.php"]
