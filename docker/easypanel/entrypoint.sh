#!/bin/sh
# Liga os dados persistentes (volume /var/mapos-data) no código da imagem
# e roda as migrations pendentes antes de subir o Apache.
set -e

DADOS=/var/mapos-data
APP=/var/www/html

mkdir -p "$DADOS/storage" "$DADOS/uploads" "$DADOS/userImage"

# Primeira vez com o volume novo: traz o que a imagem já tem (index.html etc.).
for pasta in uploads userImage; do
  if [ -d "$APP/assets/$pasta" ] && [ ! -L "$APP/assets/$pasta" ]; then
    cp -rn "$APP/assets/$pasta/." "$DADOS/$pasta/" 2>/dev/null || true
    rm -rf "$APP/assets/$pasta"
  fi
  ln -sfn "$DADOS/$pasta" "$APP/assets/$pasta"
done

# O .env mora no volume (o painel do Map-OS grava nele pela tela de configurações).
if [ -f "$DADOS/.env" ]; then
  ln -sfn "$DADOS/.env" "$APP/application/.env"
fi

chown -R www-data:www-data "$DADOS"

if [ -f "$DADOS/.env" ]; then
  su -s /bin/sh www-data -c "php $APP/index.php tools migrate" || echo "AVISO: migrations falharam, veja application/logs"
fi

cron
exec "$@"
