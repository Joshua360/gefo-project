# GEF WordPress staging image. Build root: /wordpress-poc.
# The site theme and MU features ship with the image; ONLY uploads are on a volume.
FROM wordpress:7.2-php8.4-apache

COPY --chown=www-data:www-data themes/gef-portal/ /usr/src/wordpress/wp-content/themes/gef-portal/
COPY --chown=www-data:www-data mu-plugins/ /usr/src/wordpress/wp-content/mu-plugins/
COPY config/gef-uploads.ini /usr/local/etc/php/conf.d/gef-uploads.ini
COPY deploy/railway/wordpress-entrypoint.sh /usr/local/bin/gef-wordpress-entrypoint
COPY deploy/railway/wp-extra-config.php /usr/local/share/gef/wp-extra-config.php

RUN chmod 0755 /usr/local/bin/gef-wordpress-entrypoint

EXPOSE 80
ENTRYPOINT ["gef-wordpress-entrypoint"]
CMD ["apache2-foreground"]
