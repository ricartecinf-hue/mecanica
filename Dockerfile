# Imagem de produção do Mecanica (fork do Map-OS) para o Easypanel.
# Dados que precisam sobreviver ao deploy ficam no volume /var/mapos-data
# (.env, anexos, logo, fotos de perfil); o entrypoint liga tudo no lugar.
FROM php:8.5-apache-bookworm

COPY --from=ghcr.io/mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN apt-get update \
 && apt-get install -y --no-install-recommends git unzip cron \
 && install-php-extensions mysqli pdo_mysql gd intl zip bcmath curl mbstring exif opcache \
 && a2enmod rewrite headers \
 && rm -rf /var/lib/apt/lists/*

RUN printf 'upload_max_filesize=64M\npost_max_size=64M\nmemory_limit=512M\nmax_execution_time=300\ndate.timezone=America/Sao_Paulo\n' > /usr/local/etc/php/conf.d/mapos.ini \
 && sed -ri 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf \
 && echo 'SetEnvIf X-Forwarded-Proto https HTTPS=on' > /etc/apache2/conf-enabled/forwarded-https.conf \
 && echo 'ServerName localhost' > /etc/apache2/conf-enabled/servername.conf

WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install --no-dev --optimize-autoloader --no-interaction --no-scripts

COPY . .
# assets/build.txt: marca do build na URL dos assets (assetsVersao()), para o
# navegador baixar o JS e o CSS novos a cada deploy.
RUN composer dump-autoload --no-dev --optimize \
 && find assets/js assets/dist -type f -print0 | sort -z | xargs -0 md5sum | md5sum | cut -c1-12 > assets/build.txt \
 && rm -rf install docker tests .git \
 && chown -R www-data:www-data /var/www/html

COPY docker/easypanel/cron /etc/cron.d/mecanica
COPY docker/easypanel/entrypoint.sh /usr/local/bin/mecanica-entrypoint
RUN chmod 0644 /etc/cron.d/mecanica && chmod +x /usr/local/bin/mecanica-entrypoint

ENTRYPOINT ["mecanica-entrypoint"]
CMD ["apache2-foreground"]
