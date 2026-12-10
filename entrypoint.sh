#!/bin/bash
set -euo pipefail

PORT="${PORT:-8080}"
DATA_ROOT="/var/www/data"
WP_PATH="${DATA_ROOT}/public"

echo "[bcai] Configuring Apache on port ${PORT} with DocumentRoot ${WP_PATH}..."
sed -ri "s/Listen [0-9]+/Listen ${PORT}/g" /etc/apache2/ports.conf
cat > /etc/apache2/sites-available/000-default.conf <<EOF
<VirtualHost *:${PORT}>
    ServerAdmin webmaster@localhost
    DocumentRoot ${WP_PATH}

    <Directory ${WP_PATH}>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    ErrorLog \${APACHE_LOG_DIR}/error.log
    CustomLog \${APACHE_LOG_DIR}/access.log combined
</VirtualHost>
EOF

mkdir -p "${WP_PATH}/wp-content/plugins" "${WP_PATH}/wp-content/uploads" \
         "${DATA_ROOT}/bcai-private-artwork" "${DATA_ROOT}/bcai-private-references"

# Sync latest WordPress core cleanly into /var/www/data/public without touching uploads/
if ! cmp -s /usr/src/wordpress/wp-includes/version.php "${WP_PATH}/wp-includes/version.php" 2>/dev/null; then
    echo "[bcai] Syncing latest WordPress core into ${WP_PATH}..."
    cp -a /usr/src/wordpress/. "${WP_PATH}/"
fi

# Always sync latest Brand Compliance AI plugin & Yoast SEO plugin + wp-config + .htaccess
rm -rf "${WP_PATH}/wp-content/plugins/brand-compliance-ai"
cp -a /usr/src/bcai-plugins/brand-compliance-ai "${WP_PATH}/wp-content/plugins/"
if [ -d /usr/src/bcai-plugins/wordpress-seo ]; then
    rm -rf "${WP_PATH}/wp-content/plugins/wordpress-seo"
    cp -a /usr/src/bcai-plugins/wordpress-seo "${WP_PATH}/wp-content/plugins/"
fi
cp -f /usr/src/bcai-wp-config.php "${WP_PATH}/wp-config.php"
cp -f /usr/src/bcai-htaccess "${WP_PATH}/.htaccess"

# Seed uploads and private storage on first boot only (preserves persistent volume files)
if [ ! -f "${DATA_ROOT}/.bcai-files-seeded" ]; then
    echo "[bcai] Seeding initial uploads and private compliance directories..."
    cp -an /usr/src/bcai-seed/uploads/. "${WP_PATH}/wp-content/uploads/" 2>/dev/null || true
    cp -an /usr/src/bcai-seed/bcai-private-artwork/. "${DATA_ROOT}/bcai-private-artwork/" 2>/dev/null || true
    cp -an /usr/src/bcai-seed/bcai-private-references/. "${DATA_ROOT}/bcai-private-references/" 2>/dev/null || true
    touch "${DATA_ROOT}/.bcai-files-seeded"
fi

chown -R www-data:www-data "${DATA_ROOT}"

# Resolve MySQL host/port/user/pass/db
DB_HOST="${MYSQLHOST:-${WORDPRESS_DB_HOST:-127.0.0.1}}"
DB_PORT="${MYSQLPORT:-3306}"
DB_USER="${MYSQLUSER:-${WORDPRESS_DB_USER:-root}}"
DB_PASS="${MYSQLPASSWORD:-${WORDPRESS_DB_PASSWORD:-}}"
DB_NAME="${MYSQLDATABASE:-${WORDPRESS_DB_NAME:-railway}}"

echo "[bcai] Waiting for MySQL at ${DB_HOST}:${DB_PORT} (${DB_NAME})..."
DB_READY=0
for i in $(seq 1 30); do
    if mariadb --ssl=0 -h "${DB_HOST}" -P "${DB_PORT}" -u "${DB_USER}" -p"${DB_PASS}" -e "SELECT 1" "${DB_NAME}" >/dev/null 2>&1; then
        DB_READY=1
        break
    fi
    sleep 2
done

if [ "${DB_READY}" = "1" ]; then
    if [ -n "${WP_HOME:-}" ]; then
        SITE_URL="${WP_HOME%/}"
    elif [ -n "${RAILWAY_PUBLIC_DOMAIN:-}" ]; then
        SITE_URL="https://${RAILWAY_PUBLIC_DOMAIN}"
    else
        SITE_URL="http://localhost:${PORT}"
    fi
    echo "[bcai] Database connected. Target SITE_URL=${SITE_URL}"

    TABLE_EXISTS=$(mariadb --ssl=0 -N -s -h "${DB_HOST}" -P "${DB_PORT}" -u "${DB_USER}" -p"${DB_PASS}" "${DB_NAME}" \
        -e "SHOW TABLES LIKE 'wp_bcai_campaigns';" 2>/dev/null || true)

    if [ -z "${TABLE_EXISTS}" ] && [ -f /usr/src/bcai-seed/local-seed.sql ]; then
        echo "[bcai] Importing initial Brand Compliance AI database seed..."
        mariadb --ssl=0 -h "${DB_HOST}" -P "${DB_PORT}" -u "${DB_USER}" -p"${DB_PASS}" "${DB_NAME}" < /usr/src/bcai-seed/local-seed.sql
        echo "[bcai] Running URL search-replace for ${SITE_URL}..."
        wp search-replace 'http://brand-compliance-ai.local' "${SITE_URL}" --all-tables --skip-columns=guid --allow-root --path="${WP_PATH}" || true
        wp search-replace 'https://brand-compliance-ai.local' "${SITE_URL}" --all-tables --skip-columns=guid --allow-root --path="${WP_PATH}" || true
    fi

    # Sync site identity & public indexing
    wp option update home "${SITE_URL}" --allow-root --path="${WP_PATH}" || true
    wp option update siteurl "${SITE_URL}" --allow-root --path="${WP_PATH}" || true
    wp option update blog_public 1 --allow-root --path="${WP_PATH}" || true
    wp option update blogname "Brand Compliance AI" --allow-root --path="${WP_PATH}" || true
    wp option update blogdescription "Enterprise Marketing Asset Governance & MAS AI Pre-Screening Platform" --allow-root --path="${WP_PATH}" || true

    # Rename legacy maker_test / checker_test logins to maker / checker (preserves user IDs & all FK data)
    mariadb --ssl=0 -h "${DB_HOST}" -P "${DB_PORT}" -u "${DB_USER}" -p"${DB_PASS}" "${DB_NAME}" \
        -e "UPDATE wp_users SET user_login='maker', user_nicename='maker' WHERE user_login='maker_test'; UPDATE wp_users SET user_login='checker', user_nicename='checker' WHERE user_login='checker_test';" || true

    # Ensure demo credentials match documented team passwords
    wp user update ADMIN --user_pass='7vd5689pnnuy' --allow-root --path="${WP_PATH}" || true
    wp user update maker --user_pass='1234456GGGLLL' --allow-root --path="${WP_PATH}" || true
    wp user update checker --user_pass='nnnnyugdrtyik' --allow-root --path="${WP_PATH}" || true

    # Activate core plugin + Yoast SEO
    wp plugin activate brand-compliance-ai --allow-root --path="${WP_PATH}" || true
    wp plugin activate wordpress-seo --allow-root --path="${WP_PATH}" || true

    # Clean up placeholder posts/pages, set static SEO Home page, and configure Yoast SEO
    wp eval '
        // Trash legacy placeholder blog posts so frontend & sitemap stay spotless
        $posts = get_posts(array("post_type" => "post", "post_status" => array("publish", "draft"), "numberposts" => -1));
        foreach ($posts as $p) {
            wp_trash_post($p->ID);
        }

        // Keep only Campaign Reference Documents and our static Home page
        $ref_page = get_page_by_path("campaign-reference-documents");
        $ref_id   = $ref_page ? (int) $ref_page->ID : 0;

        $home_page = get_page_by_path("home");
        if (!$home_page) {
            $home_id = wp_insert_post(array(
                "post_type"    => "page",
                "post_status"  => "publish",
                "post_name"    => "home",
                "post_title"   => "Brand Compliance AI",
                "post_content" => "",
            ));
        } else {
            $home_id = (int) $home_page->ID;
            if ($home_page->post_status !== "publish") {
                wp_update_post(array("ID" => $home_id, "post_status" => "publish"));
            }
        }

        $pages = get_posts(array("post_type" => "page", "post_status" => array("publish", "draft"), "numberposts" => -1));
        foreach ($pages as $pg) {
            if ((int) $pg->ID !== $home_id && (int) $pg->ID !== $ref_id) {
                wp_trash_post($pg->ID);
            }
        }

        update_option("show_on_front", "page");
        update_option("page_on_front", $home_id);
        update_option("page_for_posts", 0);

        if (class_exists("BCAI_SEO_Security", false)) {
            delete_option(BCAI_SEO_Security::HOMEPAGE_OPT_VER);
            BCAI_SEO_Security::maybe_upgrade_seo_homepage();
        }

        // Configure Yoast SEO metadata & XML sitemaps
        $wpseo = get_option("wpseo", array());
        if (is_array($wpseo)) {
            $wpseo["enable_xml_sitemap"] = true;
            update_option("wpseo", $wpseo);
        }
        $wpseo_titles = get_option("wpseo_titles", array());
        if (is_array($wpseo_titles)) {
            $wpseo_titles["title-home-wpseo"]    = "Brand Compliance AI | Enterprise Marketing Asset Governance & MAS Pre-Screening";
            $wpseo_titles["metadesc-home-wpseo"] = "Enterprise WordPress CMS compliance platform with Maker-Checker workflow, Google Gemini multimodal AI pre-screening, MAS advertising rules, SHA-256 release receipts, and immutable audit trails.";
            update_option("wpseo_titles", $wpseo_titles);
        }

        if ($home_id > 0) {
            update_post_meta($home_id, "_yoast_wpseo_title", "Brand Compliance AI | Enterprise Marketing Asset Governance & MAS Pre-Screening");
            update_post_meta($home_id, "_yoast_wpseo_metadesc", "Enterprise WordPress CMS compliance platform with Maker-Checker workflow, Google Gemini multimodal AI pre-screening, MAS advertising rules, SHA-256 release receipts, and immutable audit trails.");
            update_post_meta($home_id, "_yoast_wpseo_focuskw", "Brand Compliance AI");
            $logo = home_url("/wp-content/plugins/brand-compliance-ai/assets/images/vnuis-logo-full.png");
            update_post_meta($home_id, "_yoast_wpseo_opengraph-image", $logo);
            update_post_meta($home_id, "_yoast_wpseo_twitter-image", $logo);
        }
        if ($ref_id > 0) {
            update_post_meta($ref_id, "_yoast_wpseo_meta-robots-noindex", "1");
            update_post_meta($ref_id, "_yoast_wpseo_meta-robots-nofollow", "1");
        }
        echo "SEO & Homepage configured: home_id=" . $home_id . ", ref_id=" . $ref_id . "\n";
    ' --allow-root --path="${WP_PATH}" || true

    wp rewrite structure '/%postname%/' --hard --allow-root --path="${WP_PATH}" || true
    wp rewrite flush --hard --allow-root --path="${WP_PATH}" || true
    chown -R www-data:www-data "${DATA_ROOT}"
    echo "[bcai] WordPress + Yoast SEO + Brand Compliance AI boot complete."
else
    echo "[bcai] WARNING: MySQL not reachable within timeout; starting Apache anyway."
fi

# Background WP-Cron loop so async Gemini AI scoring jobs execute reliably
(
    sleep 10
    while true; do
        php "${WP_PATH}/wp-cron.php" >/dev/null 2>&1 || true
        sleep 15
    done
) &

rm -f /etc/apache2/mods-enabled/mpm_*.load /etc/apache2/mods-enabled/mpm_*.conf
a2enmod mpm_prefork >/dev/null 2>&1 || true
echo "ServerName localhost" > /etc/apache2/conf-available/servername.conf
a2enconf servername >/dev/null 2>&1 || true

exec apache2-foreground
