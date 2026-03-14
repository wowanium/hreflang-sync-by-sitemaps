<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Sync all configured domains.
 */
function hcs_sync_all_domains(): array {
    $settings = hcs_get_settings();
    $domains = $settings['domains'] ?? [];

    if (!$domains) {
        return ['ok' => false, 'message' => 'No domains configured'];
    }

    $cache = hcs_get_cache();
    $results = [];

    foreach ($domains as $d) {
        if (empty($d['enabled'])) {
            continue;
        }

        $r = hcs_sync_domain($d, $settings);
        $results[] = $r;

        $key = hcs_domain_key($d['domain'], $d['path_prefix'] ?? '');
        $cache[$key] = [
            'last_sync' => current_time('mysql'),
            'status' => $r['ok'] ? 'ok' : 'error',
            'message' => $r['message'] ?? '',
            'slug_count' => $r['count'] ?? 0,
            'slugs' => $r['slugs'] ?? [],
        ];
    }

    hcs_update_cache($cache);

    return ['ok' => true, 'results' => $results];
}

/**
 * Sync one domain.
 */
function hcs_sync_domain(array $domain_row, array $settings): array {
    $domain = $domain_row['domain'] ?? '';
    $sitemap = $domain_row['sitemap'] ?? '';
    $prefix = $domain_row['path_prefix'] ?? '/store/';

    if (!$domain) {
        return ['ok' => false, 'message' => 'Empty domain'];
    }

    if (!$sitemap) {
        // Best-effort guess.
        $sitemap = rtrim($domain, '/') . '/coupon_store-sitemap.xml';
    }

    $timeout = (int)($settings['timeout'] ?? 20);
    $ua = (string)($settings['user_agent'] ?? ('Hreflang-Cluster-Sync/' . HCS_VERSION));

    $resp = wp_remote_get($sitemap, [
        'timeout' => max(5, min(60, $timeout)),
        'headers' => [
            'User-Agent' => $ua,
            'Accept' => 'application/xml,text/xml,*/*',
        ],
    ]);

    if (is_wp_error($resp)) {
        return ['ok' => false, 'message' => $resp->get_error_message()];
    }

    $code = (int)wp_remote_retrieve_response_code($resp);
    $body = (string)wp_remote_retrieve_body($resp);
    if ($code < 200 || $code >= 300 || $body === '') {
        return ['ok' => false, 'message' => 'Failed to fetch sitemap (HTTP ' . $code . ')'];
    }

    // Handle gz.
    if (substr($sitemap, -3) === '.gz') {
        $decoded = function_exists('gzdecode') ? @gzdecode($body) : false;
        if ($decoded) {
            $body = $decoded;
        }
    }

    $urls = hcs_parse_sitemap_urls($body);
    if (!$urls) {
        return ['ok' => false, 'message' => 'No URLs found in sitemap'];
    }

    $slugs = [];
    foreach ($urls as $url) {
        $path = parse_url($url, PHP_URL_PATH);
        if (!$path) {
            continue;
        }
        $slug = hcs_extract_slug_from_path($path, $prefix);
        if (!$slug) {
            continue;
        }
        $slugs[$slug] = true;
    }

    return [
        'ok' => true,
        'message' => 'Synced',
        'count' => count($slugs),
        'slugs' => $slugs,
    ];
}

/**
 * Parse sitemap XML (urlset or sitemapindex). Returns a flat list of URL strings.
 */
function hcs_parse_sitemap_urls(string $xml): array {
    $xml = trim($xml);
    if ($xml === '') {
        return [];
    }

    libxml_use_internal_errors(true);

    try {
        $sx = simplexml_load_string($xml);
    } catch (Exception $e) {
        return [];
    }

    if (!$sx) {
        return [];
    }

    $root = $sx->getName();

    // urlset.
    if ($root === 'urlset') {
        $out = [];
        foreach ($sx->url as $u) {
            if (!empty($u->loc)) {
                $out[] = (string)$u->loc;
            }
        }
        return $out;
    }

    // sitemapindex.
    if ($root === 'sitemapindex') {
        $out = [];
        foreach ($sx->sitemap as $sm) {
            if (empty($sm->loc)) { continue; }
            $loc = (string)$sm->loc;
            $out = array_merge($out, hcs_fetch_and_parse_nested_sitemap($loc));
        }
        return $out;
    }

    return [];
}

function hcs_fetch_and_parse_nested_sitemap(string $url): array {
    $resp = wp_remote_get($url, [
        'timeout' => 20,
        'headers' => [
            'User-Agent' => 'Hreflang-Cluster-Sync/' . HCS_VERSION,
            'Accept' => 'application/xml,text/xml,*/*',
        ],
    ]);

    if (is_wp_error($resp)) {
        return [];
    }

    $code = (int)wp_remote_retrieve_response_code($resp);
    $body = (string)wp_remote_retrieve_body($resp);
    if ($code < 200 || $code >= 300 || $body === '') {
        return [];
    }

    if (substr($url, -3) === '.gz') {
        $decoded = function_exists('gzdecode') ? @gzdecode($body) : false;
        if ($decoded) {
            $body = $decoded;
        }
    }

    return hcs_parse_sitemap_urls($body);
}
