<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Return plugin settings with defaults.
 */
function hcs_get_settings(): array {
    $defaults = [
        'x_default' => true,
        'primary_domain' => '',
        'domains' => [],
        'user_agent' => 'Hreflang-Cluster-Sync/' . HCS_VERSION . ' (WordPress)',
        'timeout' => 20,
    ];

    $settings = get_option(HCS_OPTION_SETTINGS, []);
    if (!is_array($settings)) {
        $settings = [];
    }
    $settings = array_merge($defaults, $settings);

    // Normalize domains.
    $domains = [];
    if (!empty($settings['domains']) && is_array($settings['domains'])) {
        foreach ($settings['domains'] as $row) {
            if (!is_array($row)) { continue; }
            $domain = isset($row['domain']) ? esc_url_raw($row['domain']) : '';
            if (!$domain) { continue; }

            $domains[] = [
                'domain' => rtrim($domain, '/'),
                'hreflang' => isset($row['hreflang']) ? hcs_sanitize_hreflang($row['hreflang']) : '',
                'sitemap' => isset($row['sitemap']) ? esc_url_raw($row['sitemap']) : '',
                'path_prefix' => isset($row['path_prefix']) ? hcs_sanitize_path_prefix($row['path_prefix']) : '/store/',
                'enabled' => isset($row['enabled']) ? (bool)$row['enabled'] : true,
            ];
        }
    }
    $settings['domains'] = $domains;

    // If primary domain not set, use first enabled.
    if (empty($settings['primary_domain'])) {
        foreach ($domains as $d) {
            if (!empty($d['enabled'])) {
                $settings['primary_domain'] = $d['domain'];
                break;
            }
        }
    }

    return $settings;
}

function hcs_update_settings(array $settings): void {
    update_option(HCS_OPTION_SETTINGS, $settings, false);
}

function hcs_get_cache(): array {
    $cache = get_option(HCS_OPTION_CACHE, []);
    return is_array($cache) ? $cache : [];
}

function hcs_update_cache(array $cache): void {
    update_option(HCS_OPTION_CACHE, $cache, false);
}

function hcs_sanitize_hreflang(string $value): string {
    $value = trim($value);
    // Allow patterns like en, en-US, zh-Hans, zh-Hans-CN.
    $value = preg_replace('/[^A-Za-z0-9\-]/', '', $value);
    return $value;
}

function hcs_sanitize_path_prefix(string $value): string {
    $value = trim($value);
    if ($value === '') {
        return '/store/';
    }
    if ($value[0] !== '/') {
        $value = '/' . $value;
    }
    if (substr($value, -1) !== '/') {
        $value .= '/';
    }
    // Collapse multiple slashes.
    $value = preg_replace('#/+#', '/', $value);
    return $value;
}

function hcs_current_site_url_no_trailing(): string {
    return rtrim(home_url('/'), '/');
}

function hcs_current_host(): string {
    $home = home_url('/');
    $host = parse_url($home, PHP_URL_HOST);
    return $host ? strtolower($host) : '';
}

/**
 * Detect current slug and which config row matches the current site.
 *
 * Supports single-domain setups where different locales live under different
 * path prefixes (e.g. /uk/stores/amazon/ and /de/stores/amazon/).
 * The row whose path_prefix is the longest match against the current URI wins.
 * Falls back to hostname matching for true multi-domain setups.
 */
function hcs_get_current_request_context(array $settings): ?array {
    $host = hcs_current_host();

    $uri_path = isset($_SERVER['REQUEST_URI']) ? (string)$_SERVER['REQUEST_URI'] : '';
    $uri_path = parse_url($uri_path, PHP_URL_PATH);
    $uri_path = $uri_path ? $uri_path : '/';

    $match           = null;
    $best_prefix_len = 0;

    foreach ($settings['domains'] as $d) {
        if (empty($d['enabled'])) {
            continue;
        }

        $prefix = hcs_sanitize_path_prefix($d['path_prefix'] ?? '/store/');

        // Path-prefix match (works for single-domain multi-locale setups).
        if (strpos($uri_path, $prefix) === 0 && strlen($prefix) > $best_prefix_len) {
            $match           = $d;
            $best_prefix_len = strlen($prefix);
        }
    }

    // Fallback: hostname match (classic multi-domain setup).
    if (!$match && $host) {
        foreach ($settings['domains'] as $d) {
            if (empty($d['enabled'])) {
                continue;
            }
            $d_host = parse_url($d['domain'], PHP_URL_HOST);
            if ($d_host && strtolower($d_host) === $host) {
                $match = $d;
                break;
            }
        }
    }

    // Last resort: first enabled row.
    if (!$match) {
        foreach ($settings['domains'] as $d) {
            if (!empty($d['enabled'])) {
                $match = $d;
                break;
            }
        }
    }

    if (!$match) {
        return null;
    }

    $prefix = $match['path_prefix'] ?? '/store/';
    $slug   = hcs_extract_slug_from_path($uri_path, $prefix);
    if (!$slug) {
        return null;
    }

    return [
        'host'           => $host,
        'slug'           => $slug,
        'prefix'         => $prefix,
        'current_domain' => $match['domain'],
    ];
}

function hcs_extract_slug_from_path(string $path, string $prefix): string {
    $path = '/' . ltrim($path, '/');
    $prefix = hcs_sanitize_path_prefix($prefix);

    if (strpos($path, $prefix) !== 0) {
        return '';
    }

    $rest = substr($path, strlen($prefix));
    $rest = trim($rest, '/');
    if ($rest === '') {
        return '';
    }

    // Only first segment after prefix.
    $parts = explode('/', $rest);
    return sanitize_title($parts[0]);
}

function hcs_join_url(string $domain, string $prefix, string $slug): string {
    $domain = rtrim($domain, '/');
    $prefix = hcs_sanitize_path_prefix($prefix);
    return $domain . $prefix . rawurlencode($slug) . '/';
}

/**
 * Build hreflang tags HTML lines.
 */
function hcs_build_hreflang_tags(array $settings, array $cache, array $current): array {
    $slug = $current['slug'];
    $tags = [];

    $enabled_domains = array_values(array_filter($settings['domains'], function ($d) {
        return !empty($d['enabled']) && !empty($d['domain']) && !empty($d['hreflang']);
    }));

    if (!$enabled_domains) {
        return [];
    }

    // Determine primary domain.
    $primary_domain = !empty($settings['primary_domain']) ? rtrim($settings['primary_domain'], '/') : $enabled_domains[0]['domain'];

    foreach ($enabled_domains as $d) {
        $d_key = hcs_domain_key($d['domain'], $d['path_prefix'] ?? '');
        $slugs = $cache[$d_key]['slugs'] ?? [];
        if (!is_array($slugs) || empty($slugs)) {
            continue;
        }

        if (!isset($slugs[$slug])) {
            continue;
        }

        $href = hcs_join_url($d['domain'], $d['path_prefix'], $slug);
        $tags[] = sprintf(
            '<link rel="alternate" hreflang="%s" href="%s" />',
            esc_attr($d['hreflang']),
            esc_url($href)
        );
    }

    // x-default (points to primary domain if that slug exists there; otherwise to first available).
    if (!empty($settings['x_default']) && $tags) {
        $x_url = '';
        $primary_row = null;
        foreach ($enabled_domains as $d) {
            if (rtrim($d['domain'], '/') === $primary_domain) {
                $primary_row = $d;
                break;
            }
        }
        if ($primary_row) {
            $k = hcs_domain_key($primary_row['domain'], $primary_row['path_prefix'] ?? '');
            if (!empty($cache[$k]['slugs'][$slug])) {
                $x_url = hcs_join_url($primary_row['domain'], $primary_row['path_prefix'], $slug);
            }
        }
        if (!$x_url) {
            // fall back to first tag's href
            if (preg_match('/href="([^"]+)"/', $tags[0], $m)) {
                $x_url = $m[1];
            }
        }
        if ($x_url) {
            $tags[] = sprintf('<link rel="alternate" hreflang="x-default" href="%s" />', esc_url($x_url));
        }
    }

    // De-duplicate.
    $tags = array_values(array_unique($tags));

    return $tags;
}

/**
 * Unique cache key for a domain+prefix pair.
 * Including path_prefix allows multiple locale rows on the same domain
 * (e.g. /uk/stores/amazon/ and /de/stores/amazon/) to have separate cache entries.
 */
function hcs_domain_key(string $domain, string $path_prefix = ''): string {
    $host = parse_url($domain, PHP_URL_HOST);
    $host = $host ? strtolower($host) : strtolower($domain);
    $key  = $host . '|' . trim($path_prefix, '/');
    return md5($key);
}
