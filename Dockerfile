FROM wordpress:php8.2-apache

# Install WP-CLI, MariaDB client, unzip, and enable Apache modules for SEO/Security/Performance
RUN apt-get update && apt-get install -y --no-install-recommends \
    curl \
    less \
    mariadb-client \
    unzip \
    && rm -rf /var/lib/apt/lists/* \
    && curl -fsSL https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar -o /usr/local/bin/wp \
    && chmod +x /usr/local/bin/wp \
    && rm -f /etc/apache2/mods-enabled/mpm_*.load /etc/apache2/mods-enabled/mpm_*.conf \
    && a2enmod mpm_prefork rewrite expires deflate headers

# Raise PHP upload & execution limits for multimodal PDF/artwork compliance assets
RUN { \
    echo 'upload_max_filesize = 32M'; \
    echo 'post_max_size = 36M'; \
    echo 'max_execution_time = 120'; \
    echo 'memory_limit = 256M'; \
} > /usr/local/etc/php/conf.d/bcai-uploads.ini

# Stage plugin + Yoast SEO (INS3281 Lecture 08 SEO plugin) in /usr/src/bcai-plugins
RUN mkdir -p /usr/src/bcai-plugins /usr/src/bcai-seed /var/www/data/public \
    && curl -fsSL "https://downloads.wordpress.org/plugin/wordpress-seo.latest-stable.zip" -o /tmp/yoast.zip \
    && unzip -q /tmp/yoast.zip -d /usr/src/bcai-plugins/ \
    && rm -f /tmp/yoast.zip

COPY plugins/brand-compliance-ai/ /usr/src/bcai-plugins/brand-compliance-ai/
COPY seed/ /usr/src/bcai-seed/
COPY wp-config.php /usr/src/bcai-wp-config.php
COPY htaccess /usr/src/bcai-htaccess
COPY entrypoint.sh /usr/local/bin/bcai-entrypoint.sh

# Normalize line endings on entrypoint just in case built from Windows
RUN sed -i 's/\r$//' /usr/local/bin/bcai-entrypoint.sh /usr/src/bcai-htaccess \
    && chmod +x /usr/local/bin/bcai-entrypoint.sh

EXPOSE 8080
ENTRYPOINT ["/usr/local/bin/bcai-entrypoint.sh"]
