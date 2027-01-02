#!/bin/sh
set -eu

# Fail closed if the public staging origin or the WordPress database is absent.
: "${GEF_PUBLIC_ORIGIN:?Set to the gateway HTTPS origin, with no path or trailing slash}"
: "${WORDPRESS_DB_HOST:?WordPress MariaDB host missing}"
: "${WORDPRESS_DB_NAME:?WordPress MariaDB database missing}"
: "${WORDPRESS_DB_USER:?WordPress MariaDB username missing}"
: "${WORDPRESS_DB_PASSWORD:?WordPress MariaDB password missing}"

case "$GEF_PUBLIC_ORIGIN" in
    https://*/*) echo 'GEF_PUBLIC_ORIGIN must be an HTTPS origin, without a URL path' >&2; exit 1 ;;
    https://*) ;;
    *) echo 'GEF_PUBLIC_ORIGIN must start with https://' >&2; exit 1 ;;
esac

# Official WordPress Docker config evaluates this snippet at request time.
# Do not inject PHP from the Railway dashboard or an untrusted environment.
WORDPRESS_CONFIG_EXTRA="$(cat /usr/local/share/gef/wp-extra-config.php)"
export WORDPRESS_CONFIG_EXTRA

# Railway's volume is mounted only at wp-content/uploads, not the full WP tree.
# This makes theme and MU-plugin changes reproducible from Git on each deploy.
mkdir -p /var/www/html/wp-content/uploads
chown -R www-data:www-data /var/www/html/wp-content/uploads

exec /usr/local/bin/docker-entrypoint.sh "$@"
