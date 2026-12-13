# CampusStock canlı yayın imajı (Render ücretsiz web servisi veya herhangi bir Docker sunucusu).
#
# Apache kullanılır; böylece proje kökündeki .htaccess (gizli dosya engeli, statik dosya izin listesi,
# her şeyin index.php'ye gitmesi) yerelde router.php'nin yaptığı işi canlıda da yapar.
# Gizli ayarlar (SUPABASE_URL, SUPABASE_SERVICE_KEY, APP_KEY) imaja girmez; ortam değişkeni olarak verilir.

# 1. aşama: yalnızca üretim bağımlılıklarıyla Composer autoload dosyaları
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
COPY app/Helpers/functions.php app/Helpers/functions.php
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader --prefer-dist
COPY app/ app/
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative

# 2. aşama: çalışan sunucu
FROM php:8.2-apache

# mod_rewrite (.htaccess kuralları), mod_headers; php.ini üretim ayarları (hata ekrana basılmaz)
RUN a2enmod rewrite headers \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && { \
        echo 'expose_php = Off'; \
        echo 'upload_max_filesize = 3M'; \
        echo 'post_max_size = 4M'; \
        echo 'session.use_strict_mode = 1'; \
    } > "$PHP_INI_DIR/conf.d/campusstock.ini"

# Render dinlenecek portu PORT ortam değişkeniyle verir; Apache o porttan dinler.
# Proje kökü web köküdür ve .htaccess'in çalışması için AllowOverride açıktır.
ENV PORT=8080
RUN sed -ri 's/^Listen 80$/Listen ${PORT}/' /etc/apache2/ports.conf \
    && sed -ri 's/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/' /etc/apache2/sites-available/000-default.conf \
    && printf '<Directory /var/www/html>\n    AllowOverride All\n    Require all granted\n</Directory>\nServerTokens Prod\nServerSignature Off\n' \
        > /etc/apache2/conf-available/campusstock.conf \
    && a2enconf campusstock

WORKDIR /var/www/html
COPY --chown=www-data:www-data . .
COPY --from=vendor --chown=www-data:www-data /app/vendor/ vendor/

# Uygulamanın yazdığı klasörler: loglar, önbellek, oturumlar, geçici başvurular, giriş denemesi sayaçları.
# Render ücretsiz katmanında disk kalıcı değildir; ürün görselleri Supabase Storage'da tutulur.
RUN mkdir -p storage/logs storage/cache storage/sessions storage/applications storage/login-attempts \
    && chown -R www-data:www-data storage

EXPOSE 8080
