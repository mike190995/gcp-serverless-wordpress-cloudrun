<?php
/**
 * Plugin Name: Jpetersimages Cloud Run & GCS Media Bridge
 * Description: Serves wp-content/uploads directly from Google Cloud Storage, enforces HTTPS,
 *              and supports seamless preview testing on *.run.app before DNS cutover.
 */

if (!defined('ABSPATH')) {
    exit;
}

define('JPETERS_MEDIA_BASE', defined('JPETERS_GCS_MEDIA_URL') ? rtrim(JPETERS_GCS_MEDIA_URL, '/') : 'https://storage.googleapis.com/YOUR_MEDIA_BUCKET');

/**
 * 1. Point WordPress upload baseurl directly to GCS so generated <img> / <video> tags
 *    hit Google Cloud Storage directly without an extra redirect hop.
 *    Local filesystem basedir remains /var/www/jpeters/wp-content/uploads (GCS FUSE mount).
 */
add_filter('upload_dir', function ($uploads) {
    $uploads['baseurl'] = JPETERS_MEDIA_BASE;
    if (!empty($uploads['subdir'])) {
        $uploads['url'] = JPETERS_MEDIA_BASE . $uploads['subdir'];
    } else {
        $uploads['url'] = JPETERS_MEDIA_BASE;
    }
    return $uploads;
}, 99);

/**
 * 2. Rewrite attachment URLs and responsive image srcsets to GCS using fast, null-safe str_ireplace.
 */
function jpeters_rewrite_upload_url($url) {
    if (!is_string($url) || $url === '') {
        return $url;
    }
    $currentHost = $_SERVER['HTTP_HOST'] ?? '';
    $prefixes = [
        'https://example.com/wp-content/uploads/',
        'http://example.com/wp-content/uploads/',
        'https://www.example.com/wp-content/uploads/',
        'http://www.example.com/wp-content/uploads/',
        'https://34.174.34.200/wp-content/uploads/',
        'http://34.174.34.200/wp-content/uploads/',
    ];
    if ($currentHost !== '') {
        $prefixes[] = 'https://' . $currentHost . '/wp-content/uploads/';
        $prefixes[] = 'http://' . $currentHost . '/wp-content/uploads/';
    }
    return str_ireplace($prefixes, JPETERS_MEDIA_BASE . '/', $url);
}

add_filter('wp_get_attachment_url', 'jpeters_rewrite_upload_url', 99);
add_filter('wp_calculate_image_srcset', function ($sources) {
    if (is_array($sources)) {
        foreach ($sources as &$source) {
            if (!empty($source['url'])) {
                $source['url'] = jpeters_rewrite_upload_url($source['url']);
            }
        }
    }
    return $sources;
}, 99);

/**
 * 3. Frontend HTML output filter using fast, null-safe str_ireplace (no PCRE backtrack failures):
 *    - Rewrites all hardcoded Elementor / theme / postmeta /wp-content/uploads/ URLs to GCS HTTPS.
 *    - Upgrades stray http://example.com references to https:// (no mixed content).
 *    - When previewing on *.run.app, rewrites internal example.com page links to the preview host.
 *    Skipped in wp-admin / REST / AJAX so editor saves stay canonical.
 */
add_action('template_redirect', function () {
    if (is_admin() || (defined('REST_REQUEST') && REST_REQUEST) || (defined('DOING_AJAX') && DOING_AJAX)) {
        return;
    }

    $currentHost = $_SERVER['HTTP_HOST'] ?? 'example.com';
    $isPreview   = (substr(strtolower($currentHost), -8) === '.run.app');
    $gcs         = JPETERS_MEDIA_BASE;
    $gcsEscaped  = str_replace('/', '\/', $gcs);

    ob_start(function ($html) use ($currentHost, $isPreview, $gcs, $gcsEscaped) {
        if (!is_string($html) || $html === '') {
            return $html;
        }

        // 1) Rewrite all upload URLs (plain + JSON-escaped) directly to GCS HTTPS
        $uploadPrefixes = [
            'https://example.com/wp-content/uploads/',
            'http://example.com/wp-content/uploads/',
            'https://www.example.com/wp-content/uploads/',
            'http://www.example.com/wp-content/uploads/',
            'https://34.174.34.200/wp-content/uploads/',
            'http://34.174.34.200/wp-content/uploads/',
            'https://' . $currentHost . '/wp-content/uploads/',
            'http://' . $currentHost . '/wp-content/uploads/',
        ];
        $html = str_ireplace($uploadPrefixes, $gcs . '/', $html);

        $uploadEscapedPrefixes = [
            'https:\/\/example.com\/wp-content\/uploads\/',
            'http:\/\/example.com\/wp-content\/uploads\/',
            'https:\/\/www.example.com\/wp-content\/uploads\/',
            'http:\/\/www.example.com\/wp-content\/uploads\/',
            'https:\/\/34.174.34.200\/wp-content\/uploads\/',
            'http:\/\/34.174.34.200\/wp-content\/uploads\/',
            'https:\/\/' . $currentHost . '\/wp-content\/uploads\/',
            'http:\/\/' . $currentHost . '\/wp-content\/uploads\/',
        ];
        $html = str_ireplace($uploadEscapedPrefixes, $gcsEscaped . '\/', $html);

        // 2) Rewrite page/asset host URLs
        if ($isPreview) {
            $target        = 'https://' . $currentHost;
            $targetEscaped = 'https:\/\/' . $currentHost;
            $html = str_ireplace(
                [
                    'https://www.example.com',
                    'http://www.example.com',
                    'https://example.com',
                    'http://example.com',
                    'https://34.174.34.200',
                    'http://34.174.34.200',
                ],
                $target,
                $html
            );
            $html = str_ireplace(
                [
                    'https:\/\/www.example.com',
                    'http:\/\/www.example.com',
                    'https:\/\/example.com',
                    'http:\/\/example.com',
                    'https:\/\/34.174.34.200',
                    'http:\/\/34.174.34.200',
                ],
                $targetEscaped,
                $html
            );
        } else {
            $html = str_ireplace(
                [
                    'http://www.example.com',
                    'http://example.com',
                    'https://34.174.34.200',
                    'http://34.174.34.200',
                ],
                'https://example.com',
                $html
            );
            $html = str_ireplace(
                [
                    'http:\/\/www.example.com',
                    'http:\/\/example.com',
                    'https:\/\/34.174.34.200',
                    'http:\/\/34.174.34.200',
                ],
                'https:\/\/example.com',
                $html
            );
        }

        return $html;
    });
}, 1);

/**
 * 4. Disable pingbacks / X-Pingback header (matches legacy Bitnami hardening).
 */
if (!defined('WP_CLI')) {
    add_filter('wp_headers', function ($headers) {
        unset($headers['X-Pingback']);
        return $headers;
    });
    add_filter('xmlrpc_methods', function ($methods) {
        unset($methods['pingback.ping']);
        return $methods;
    });
}

