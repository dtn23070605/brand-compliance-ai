<?php
/**
 * WordPress configuration for Brand Compliance AI on Railway (Docker + MySQL + HTTPS Proxy).
 */

// Resolve Railway / Docker MySQL connection from env vars or MYSQL_URL
$db_host = getenv('MYSQLHOST') ?: getenv('WORDPRESS_DB_HOST') ?: '127.0.0.1';
$db_port = getenv('MYSQLPORT') ?: '3306';
$db_user = getenv('MYSQLUSER') ?: getenv('WORDPRESS_DB_USER') ?: 'root';
$db_pass = getenv('MYSQLPASSWORD') ?: getenv('WORDPRESS_DB_PASSWORD') ?: '';
$db_name = getenv('MYSQLDATABASE') ?: getenv('WORDPRESS_DB_NAME') ?: 'railway';

$mysql_url = getenv('MYSQL_URL') ?: getenv('DATABASE_URL') ?: '';
if ($mysql_url !== '' && strpos($mysql_url, 'mysql://') === 0) {
    $parsed = parse_url($mysql_url);
    if (is_array($parsed)) {
        if (!empty($parsed['host'])) {
            $db_host = $parsed['host'];
        }
        if (!empty($parsed['port'])) {
            $db_port = (string) $parsed['port'];
        }
        if (!empty($parsed['user'])) {
            $db_user = rawurldecode($parsed['user']);
        }
        if (isset($parsed['pass'])) {
            $db_pass = rawurldecode($parsed['pass']);
        }
        if (!empty($parsed['path'])) {
            $db_name = ltrim($parsed['path'], '/');
        }
    }
}

define('DB_NAME', $db_name);
define('DB_USER', $db_user);
define('DB_PASSWORD', $db_pass);
define('DB_HOST', strpos($db_host, ':') !== false ? $db_host : ($db_host . ':' . $db_port));
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');

// Reverse-proxy HTTPS detection for Railway edge TLS termination
if (
    (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strpos((string) $_SERVER['HTTP_X_FORWARDED_PROTO'], 'https') !== false) ||
    (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && $_SERVER['HTTP_X_FORWARDED_SSL'] === 'on')
) {
    $_SERVER['HTTPS'] = 'on';
}

// Dynamic site URL from Railway public domain (prevents stale localhost redirects)
$public_domain = getenv('RAILWAY_PUBLIC_DOMAIN') ?: '';
$explicit_home = getenv('WP_HOME') ?: '';
if ($explicit_home !== '') {
    define('WP_HOME', rtrim($explicit_home, '/'));
    define('WP_SITEURL', rtrim($explicit_home, '/'));
} elseif ($public_domain !== '') {
    define('WP_HOME', 'https://' . trim($public_domain));
    define('WP_SITEURL', 'https://' . trim($public_domain));
}

// Gemini AI configuration via Railway environment variables (never hardcoded)
$gemini_key = getenv('BCAI_GEMINI_API_KEY') ?: getenv('GEMINI_API_KEY') ?: '';
if ($gemini_key !== '' && !defined('BCAI_GEMINI_API_KEY')) {
    define('BCAI_GEMINI_API_KEY', trim($gemini_key));
}
$gemini_model = getenv('BCAI_GEMINI_MODEL') ?: 'gemini-3.5-flash-lite';
if (!defined('BCAI_GEMINI_MODEL')) {
    define('BCAI_GEMINI_MODEL', trim($gemini_model));
}

// Authentication Unique Keys and Salts (override via env in production if desired)
define('AUTH_KEY',         getenv('WP_AUTH_KEY')         ?: 'bcai-vnuis-g6-auth-key-9d8c7b6a5f4e3d2c1b0a9f8e7d6c5b4a');
define('SECURE_AUTH_KEY',  getenv('WP_SECURE_AUTH_KEY')  ?: 'bcai-vnuis-g6-sec-key-1a2b3c4d5e6f7a8b9c0d1e2f3a4b5c6d');
define('LOGGED_IN_KEY',    getenv('WP_LOGGED_IN_KEY')    ?: 'bcai-vnuis-g6-log-key-7f6e5d4c3b2a1908f7e6d5c4b3a29180');
define('NONCE_KEY',        getenv('WP_NONCE_KEY')        ?: 'bcai-vnuis-g6-non-key-3c4d5e6f708192a3b4c5d6e7f8091a2b');
define('AUTH_SALT',        getenv('WP_AUTH_SALT')        ?: 'bcai-vnuis-g6-auth-slt-8a7b6c5d4e3f2019e8d7c6b5a4938271');
define('SECURE_AUTH_SALT', getenv('WP_SECURE_AUTH_SALT') ?: 'bcai-vnuis-g6-sec-slt-2f3e4d5c6b7a8990a1b2c3d4e5f60718');
define('LOGGED_IN_SALT',   getenv('WP_LOGGED_IN_SALT')   ?: 'bcai-vnuis-g6-log-slt-6c5b4a392817f6e5d4c3b2a1908f7e6d');
define('NONCE_SALT',       getenv('WP_NONCE_SALT')       ?: 'bcai-vnuis-g6-non-slt-4e5f60718293a4b5c6d7e8f90a1b2c3d');

$table_prefix = 'wp_';

define('WP_DEBUG', false);
define('DISALLOW_FILE_EDIT', true);
define('WP_POST_REVISIONS', 5);
define('WP_MEMORY_LIMIT', '256M');

if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/');
}

require_once ABSPATH . 'wp-settings.php';
