FROM php:8.2-apache

WORKDIR /var/www

RUN apt-get update && apt-get install -y --no-install-recommends \
    build-essential \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    libzip-dev \
    libonig-dev \
    libpq-dev \
    libxml2-dev \
    libicu-dev \
    zlib1g-dev \
    locales \
    zip \
    unzip \
    git \
    curl \
    nano \
    jpegoptim optipng pngquant gifsicle \
    && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-configure gd --with-freetype=/usr/include/ --with-jpeg=/usr/include/ \
    && docker-php-ext-install mysqli pdo pdo_mysql pdo_pgsql pgsql intl zip mbstring exif gd

RUN pecl install redis && docker-php-ext-enable redis

# Node (para build do Vite, se precisar)
RUN curl -fsSL https://deb.nodesource.com/setup_22.x | bash - \
    && apt-get install -y nodejs && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

# Apache servindo a pasta public do Laravel
ENV APACHE_DOCUMENT_ROOT=/var/www/public
RUN rm -rf /var/www/html \
    && sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri 's!/var/www/!${APACHE_DOCUMENT_ROOT}/!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
    && sed -ri 's!AllowOverride None!AllowOverride All!g' /etc/apache2/apache2.conf \
    && a2enmod rewrite headers

# Apache roda com o mesmo UID 1000 do usuário do host (evita problema de permissão no volume)
RUN groupadd -g 1000 laravel && useradd -u 1000 -ms /bin/bash -g laravel user
ENV APACHE_RUN_USER=user \
    APACHE_RUN_GROUP=laravel

COPY entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 80

ENTRYPOINT ["entrypoint.sh"]
CMD ["apache2-foreground"]
