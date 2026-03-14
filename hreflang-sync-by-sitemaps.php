<?php
/**
 * Plugin Name: Hreflang Sync by Sitemaps
 * Plugin URI:  https://rekkor.ru/plugins/hreflang-sync-by-sitemaps/
 * Description: Generates hreflang tags for a network of sites by syncing URL slugs from sitemaps. Designed for large multi-domain clusters.
 * Version:     1.0.5
 * Author:      Vladimir Rekowski
 * Author URI:  https://rekkor.ru/
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: hreflang-sync-by-sitemaps
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

define('HCS_VERSION', '1.0.5');
define('HCS_OPTION_SETTINGS', 'hcs_settings_v1');
define('HCS_OPTION_CACHE', 'hcs_cache_v1');
define('HCS_CRON_HOOK', 'hcs_daily_sync');

require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/sync.php';
require_once __DIR__ . '/includes/admin.php';

/**
 * Activation: schedule daily sync.
 */
register_activation_hook(__FILE__, function () {
    if (!wp_next_scheduled(HCS_CRON_HOOK)) {
        // Run first sync shortly after activation.
        wp_schedule_single_event(time() + 60, HCS_CRON_HOOK);
        wp_schedule_event(time() + 6 * HOUR_IN_SECONDS, 'daily', HCS_CRON_HOOK);
    }
});

/**
 * Deactivation: unschedule.
 */
register_deactivation_hook(__FILE__, function () {
    $timestamp = wp_next_scheduled(HCS_CRON_HOOK);
    while ($timestamp) {
        wp_unschedule_event($timestamp, HCS_CRON_HOOK);
        $timestamp = wp_next_scheduled(HCS_CRON_HOOK);
    }
});

/**
 * Cron handler.
 */
add_action(HCS_CRON_HOOK, function () {
    hcs_sync_all_domains();
});

/**
 * Output hreflang tags.
 */
add_action('wp_head', function () {
    // Avoid output in admin, feeds, previews, etc.
    if (is_admin() || is_feed() || is_preview()) {
        return;
    }

    $settings = hcs_get_settings();
    if (empty($settings['domains']) || !is_array($settings['domains'])) {
        return;
    }

    $current = hcs_get_current_request_context($settings);
    if (!$current || empty($current['slug'])) {
        return;
    }

    $cache = hcs_get_cache();
    $tags = hcs_build_hreflang_tags($settings, $cache, $current);
    if (!$tags) {
        return;
    }

    echo "\n<!-- Hreflang Sync by Sitemaps -->\n";
    foreach ($tags as $tag_html) {
        echo $tag_html . "\n";
    }
    echo "<!-- /Hreflang Sync by Sitemaps -->\n";
}, 5);
