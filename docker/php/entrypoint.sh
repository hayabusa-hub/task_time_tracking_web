#!/bin/sh
set -e

# Bind-mounted Laravel directories must be writable by php-fpm (www-data).
for dir in storage bootstrap/cache database; do
  if [ -d "/var/www/${dir}" ]; then
    chown -R www-data:www-data "/var/www/${dir}"
    chmod -R ug+rwX "/var/www/${dir}"
  fi
done

exec docker-php-entrypoint "$@"
