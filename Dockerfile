# Enterprise WordPress on Google Cloud Run Gen2
# Uses wordpress:6.6-php8.2-apache for prebuilt PHP 8.2 + WP extensions (gd, imagick, intl, zip, opcache)
# Installs app into /var/www/wordpress to bypass upstream image's `VOLUME /var/www/html` layer-discard trap.
FROM wordpress:6.6-php8.2-apache

# Install additional extensions and clean apt cache
RUN apt-get update && apt-get install -y --no-install-recommends libxml2-dev \
    && docker-php-ext-install -j$(nproc) soap \
    && rm -rf /var/lib/apt/lists/*

# Enable required Apache modules
RUN a2enmod rewrite headers expires deflate

# Configure Apache to listen on port 8080 (Cloud Run container contract)
RUN sed -i 's/Listen 80/Listen 8080/g' /etc/apache2/ports.conf
COPY config/apache-vhost.conf /etc/apache2/sites-available/000-default.conf

# Production PHP tuning (OPcache, memory limits, upload caps)
COPY config/php-cloudrun.ini /usr/local/etc/php/conf.d/zz-cloudrun.ini

# Build clean WordPress installation in /var/www/wordpress
RUN mkdir -p /var/www/wordpress \
    && cp -a /usr/src/wordpress/. /var/www/wordpress/ \
    && rm -rf /var/www/wordpress/wp-content/plugins/* /var/www/wordpress/wp-content/themes/*

# Optional: Extract application code/themes/plugins staged from Cloud Build
# COPY staging/wp-content-code.tar.gz /tmp/wp-content-code.tar.gz
# RUN tar -xzf /tmp/wp-content-code.tar.gz -C /var/www/wordpress/wp-content/ && rm -f /tmp/wp-content-code.tar.gz

# Install Cloud Run wp-config.php, .htaccess, and GCS media mu-plugin
COPY config/wp-config.php /var/www/wordpress/wp-config.php
COPY config/htaccess /var/www/wordpress/.htaccess
RUN mkdir -p /var/www/wordpress/wp-content/mu-plugins /var/www/wordpress/wp-content/uploads
COPY mu-plugins/cloudrun-gcs-media.php /var/www/wordpress/wp-content/mu-plugins/cloudrun-gcs-media.php

# Enforce least-privilege ownership (www-data: UID 33 / GID 33)
RUN chown -R www-data:www-data /var/www/wordpress \
    && chmod 640 /var/www/wordpress/wp-config.php

WORKDIR /var/www/wordpress
EXPOSE 8080

# Run Apache directly in foreground (zero runtime file-copy overhead on cold start)
CMD ["apache2-foreground"]
