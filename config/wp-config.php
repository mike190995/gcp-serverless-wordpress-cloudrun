<?php
/**
 * WordPress configuration for Production Enterprise WordPress on Google Cloud Run + Cloud SQL + GCS.
 */

// Trust Cloud Run reverse proxy HTTPS headers
if (
    (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strpos($_SERVER['HTTP_X_FORWARDED_PROTO'], 'https') !== false) ||
    (isset($_SERVER['HTTP_X_FORWARDED_SSL']) && $_SERVER['HTTP_X_FORWARDED_SSL'] === 'on')
) {
    $_SERVER['HTTPS'] = 'on';
}

// Preserve original host if forwarded
if (!empty($_SERVER['HTTP_X_FORWARDED_HOST'])) {
    $_SERVER['HTTP_HOST'] = $_SERVER['HTTP_X_FORWARDED_HOST'];
}

// Database settings (Cloud SQL Auth Proxy Unix socket or TCP)
define('DB_NAME',     getenv('WORDPRESS_DB_NAME') ?: 'bitnami_wordpress');
define('DB_USER',     getenv('WORDPRESS_DB_USER') ?: 'wp_user');
define('DB_PASSWORD', getenv('WORDPRESS_DB_PASSWORD') ?: '');

$cloudSqlInstance = getenv('CLOUD_SQL_CONNECTION_NAME');
if ($cloudSqlInstance) {
    define('DB_HOST', ':/cloudsql/' . $cloudSqlInstance);
} else {
    define('DB_HOST', getenv('WORDPRESS_DB_HOST') ?: '127.0.0.1:3306');
}

define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');

// Authentication unique keys and salts (injected via Secret Manager)
define('AUTH_KEY',         getenv('WORDPRESS_AUTH_KEY')         ?: 'change-me-auth-key');
define('SECURE_AUTH_KEY',  getenv('WORDPRESS_SECURE_AUTH_KEY')  ?: 'change-me-secure-auth-key');
define('LOGGED_IN_KEY',    getenv('WORDPRESS_LOGGED_IN_KEY')    ?: 'change-me-logged-in-key');
define('NONCE_KEY',        getenv('WORDPRESS_NONCE_KEY')        ?: 'change-me-nonce-key');
define('AUTH_SALT',        getenv('WORDPRESS_AUTH_SALT')        ?: 'change-me-auth-salt');
define('SECURE_AUTH_SALT', getenv('WORDPRESS_SECURE_AUTH_SALT') ?: 'change-me-secure-auth-salt');
define('LOGGED_IN_SALT',   getenv('WORDPRESS_LOGGED_IN_SALT')   ?: 'change-me-logged-in-salt');
define('NONCE_SALT',       getenv('WORDPRESS_NONCE_SALT')       ?: 'change-me-nonce-salt');

// WordPress database table prefix (matches migrated database)
$table_prefix = 'wp_';

// Dynamic site URL: works seamlessly on both *.run.app preview and Production Enterprise WordPress.com
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host   = !empty($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : (getenv('WORDPRESS_CANONICAL_HOST') ?: 'Production Enterprise WordPress.com');
define('WP_HOME',    $scheme . '://' . $host);
define('WP_SITEURL', $scheme . '://' . $host);

// Media CDN base URL (Google Cloud Storage)
define('JPETERS_GCS_MEDIA_URL', getenv('GCS_MEDIA_URL') ?: 'https://storage.googleapis.com/jpeters-wp-media');

// Cloud Run filesystem & runtime settings
define('FS_METHOD', 'direct');
define('WP_MEMORY_LIMIT', '256M');
define('WP_MAX_MEMORY_LIMIT', '512M');
define('WP_AUTO_UPDATE_CORE', false);
define('DISALLOW_FILE_EDIT', true);
define('WP_DEBUG', filter_var(getenv('WORDPRESS_DEBUG') ?: 'false', FILTER_VALIDATE_BOOLEAN));
define('FORCE_SSL_ADMIN', $scheme === 'https');

if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/');
}

require_once ABSPATH . 'wp-settings.php';

