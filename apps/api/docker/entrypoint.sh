#!/bin/sh
set -eu

port="${PORT:-10000}"
case "$port" in
    ''|*[!0-9]*)
        printf '%s\n' 'PORT must contain only digits.' >&2
        exit 1
        ;;
esac

sed "s/{{PORT}}/$port/g" /etc/apache2/ports.conf.template > /etc/apache2/ports.conf
sed "s/{{PORT}}/$port/g" /etc/apache2/sites-available/000-default.conf.template \
    > /etc/apache2/sites-available/000-default.conf

su -s /bin/sh www-data -c 'php artisan migrate --force'

if [ "${MARKETHUB_SEED_CATALOG:-false}" = "true" ]; then
    su -s /bin/sh www-data -c 'php artisan db:seed --class=CatalogSeeder --force'
fi

if [ "${MARKETHUB_BOOTSTRAP_ADMIN_ON_START:-false}" = "true" ]; then
    su -s /bin/sh www-data -c 'php artisan db:seed --class=AccessControlSeeder --force'
    su -s /bin/sh www-data -c 'php artisan markethub:admin:create --bootstrap'
fi

exec apache2-foreground
