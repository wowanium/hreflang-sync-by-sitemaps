<?php
if (!defined('ABSPATH')) { exit; }

add_action('admin_menu', function () {
    add_management_page(
        __('Hreflang Sync', 'hreflang-sync-by-sitemaps'),
        __('Hreflang Sync', 'hreflang-sync-by-sitemaps'),
        'manage_options',
        'hreflang-sync-by-sitemaps',
        'hcs_render_admin_page'
    );
});

add_action('admin_init', function () {
    if (!current_user_can('manage_options')) {
        return;
    }

    if (!isset($_POST['hcs_action'])) {
        return;
    }

    check_admin_referer('hcs_admin_action', 'hcs_nonce');

    $action = sanitize_text_field(wp_unslash($_POST['hcs_action']));

    if ($action === 'save_settings') {
        hcs_handle_save_settings();
    }

    if ($action === 'run_sync') {
        hcs_sync_all_domains();
        wp_safe_redirect(add_query_arg(['page' => 'hreflang-sync-by-sitemaps', 'hcs_msg' => 'synced'], admin_url('tools.php')));
        exit;
    }
});

function hcs_handle_save_settings(): void {
    $settings = hcs_get_settings();

    $x_default = !empty($_POST['hcs_x_default']);
    $primary = isset($_POST['hcs_primary_domain']) ? esc_url_raw(wp_unslash($_POST['hcs_primary_domain'])) : '';

    $domains_raw = isset($_POST['hcs_domains']) && is_array($_POST['hcs_domains']) ? $_POST['hcs_domains'] : [];

    $domains = [];
    foreach ($domains_raw as $row) {
        if (!is_array($row)) { continue; }

        $domain = isset($row['domain']) ? esc_url_raw(wp_unslash($row['domain'])) : '';
        $hreflang = isset($row['hreflang']) ? hcs_sanitize_hreflang(wp_unslash($row['hreflang'])) : '';
        $sitemap = isset($row['sitemap']) ? esc_url_raw(wp_unslash($row['sitemap'])) : '';
        $prefix = isset($row['path_prefix']) ? hcs_sanitize_path_prefix(wp_unslash($row['path_prefix'])) : '/store/';
        $enabled = !empty($row['enabled']);

        if (!$domain || !$hreflang) {
            continue;
        }

        $domains[] = [
            'domain' => rtrim($domain, '/'),
            'hreflang' => $hreflang,
            'sitemap' => $sitemap,
            'path_prefix' => $prefix,
            'enabled' => $enabled,
        ];
    }

    $new = [
        'x_default' => $x_default,
        'primary_domain' => rtrim($primary, '/'),
        'domains' => $domains,
        'user_agent' => $settings['user_agent'],
        'timeout' => $settings['timeout'],
    ];

    hcs_update_settings($new);

    wp_safe_redirect(add_query_arg(['page' => 'hreflang-sync-by-sitemaps', 'hcs_msg' => 'saved'], admin_url('tools.php')));
    exit;
}

function hcs_render_admin_page(): void {
    if (!current_user_can('manage_options')) {
        return;
    }

    $settings = hcs_get_settings();
    $cache = hcs_get_cache();

    $msg = isset($_GET['hcs_msg']) ? sanitize_text_field(wp_unslash($_GET['hcs_msg'])) : '';

    echo '<div class="wrap">';
    echo '<h1>Hreflang Sync by Sitemaps</h1>';

    if ($msg === 'saved') {
        echo '<div class="notice notice-success is-dismissible"><p><strong>Settings saved.</strong></p></div>';
    } elseif ($msg === 'synced') {
        echo '<div class="notice notice-success is-dismissible"><p><strong>Sync completed.</strong> Tip: open a target page and check page source for <code>rel="alternate"</code> links.</p></div>';
    }

    echo '<p>This plugin syncs slugs from each configured sitemap and outputs hreflang tags only when the matching slug exists on the target domain.</p>';

    echo '<form method="post" action="">';
    wp_nonce_field('hcs_admin_action', 'hcs_nonce');
    echo '<input type="hidden" name="hcs_action" value="save_settings" />';

    echo '<h2>Domains</h2>';
    echo '<table class="widefat striped">';
    echo '<thead><tr>';
    echo '<th>Domain</th>';
    echo '<th>Hreflang</th>';
    echo '<th>Sitemap URL</th>';
    echo '<th>Path prefix</th>';
    echo '<th>Last sync</th>';
    echo '<th>Slug count</th>';
    echo '<th>Status</th>';
    echo '<th>Enabled</th>';
    echo '<th></th>';
    echo '</tr></thead><tbody id="hcs-domains-tbody">';

    $rows = $settings['domains'];
    if (!$rows) {
        $rows = [[
            'domain' => hcs_current_site_url_no_trailing(),
            'hreflang' => 'en-US',
            'sitemap' => hcs_current_site_url_no_trailing() . '/coupon_store-sitemap.xml',
            'path_prefix' => '/store/',
            'enabled' => true,
        ]];
    }

    $count_rows = count($rows);
    // Show only saved rows (no phantom empty rows).
    // If no rows yet, show one empty row to guide the user.
    $display_rows = $count_rows > 0 ? $count_rows : 1;

    for ($i = 0; $i < $display_rows; $i++) {
        $row = $rows[$i] ?? [
            'domain' => '',
            'hreflang' => '',
            'sitemap' => '',
            'path_prefix' => '/store/',
            'enabled' => false, // default unchecked for empty rows
        ];

        $domain = $row['domain'];
        $key = $domain ? hcs_domain_key($domain, $row['path_prefix'] ?? '') : '';
        $c = $key && !empty($cache[$key]) ? $cache[$key] : [];

        $status = $c['status'] ?? '';
        $status_color = $status === 'ok' ? 'green' : ($status === 'error' ? 'red' : '');
        $status_html = $status_color
            ? '<span style="color:' . esc_attr($status_color) . ';font-weight:bold">' . esc_html($status) . '</span>'
            : esc_html($status);

        echo '<tr class="hcs-domain-row">';
        printf(
            '<td><input style="width:100%%" type="url" name="hcs_domains[%d][domain]" value="%s" placeholder="https://example.com" /></td>',
            (int)$i,
            esc_attr($domain)
        );
        printf(
            '<td><input style="width:100%%" type="text" name="hcs_domains[%d][hreflang]" value="%s" placeholder="en-GB" /></td>',
            (int)$i,
            esc_attr($row['hreflang'] ?? '')
        );
        printf(
            '<td><input style="width:100%%" type="url" name="hcs_domains[%d][sitemap]" value="%s" placeholder="https://example.com/page-sitemap.xml" /></td>',
            (int)$i,
            esc_attr($row['sitemap'] ?? '')
        );
        printf(
            '<td><input style="width:100%%" type="text" name="hcs_domains[%d][path_prefix]" value="%s" placeholder="/uk/stores/amazon/" /></td>',
            (int)$i,
            esc_attr($row['path_prefix'] ?? '/store/')
        );

        echo '<td>' . esc_html($c['last_sync'] ?? '') . '</td>';
        echo '<td>' . esc_html((string)($c['slug_count'] ?? '')) . '</td>';
        echo '<td>' . $status_html . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput

        $enabled_checked = !empty($row['enabled']) ? 'checked' : '';
        printf(
            '<td style="text-align:center"><input type="checkbox" name="hcs_domains[%d][enabled]" value="1" %s /></td>',
            (int)$i,
            $enabled_checked
        );
        echo '<td style="text-align:center"><button type="button" class="button hcs-remove-row" title="Remove row">✕</button></td>';
        echo '</tr>';
    }

    echo '</tbody></table>';

    echo '<p style="margin-top:8px">';
    echo '<button type="button" class="button" id="hcs-add-row">+ Add domain row</button>';
    echo '</p>';

    // JS for Add/Remove row
    ?>
    <script>
    (function(){
        function reindex() {
            document.querySelectorAll('#hcs-domains-tbody tr.hcs-domain-row').forEach(function(tr, i) {
                tr.querySelectorAll('[name]').forEach(function(el) {
                    el.name = el.name.replace(/hcs_domains\[\d+\]/, 'hcs_domains[' + i + ']');
                });
            });
        }

        document.getElementById('hcs-add-row').addEventListener('click', function() {
            var tbody = document.getElementById('hcs-domains-tbody');
            var idx = tbody.querySelectorAll('tr.hcs-domain-row').length;
            var tr = document.createElement('tr');
            tr.className = 'hcs-domain-row';
            tr.innerHTML =
                '<td><input style="width:100%" type="url" name="hcs_domains[' + idx + '][domain]" value="" placeholder="https://example.com" /></td>' +
                '<td><input style="width:100%" type="text" name="hcs_domains[' + idx + '][hreflang]" value="" placeholder="en-GB" /></td>' +
                '<td><input style="width:100%" type="url" name="hcs_domains[' + idx + '][sitemap]" value="" placeholder="https://example.com/page-sitemap.xml" /></td>' +
                '<td><input style="width:100%" type="text" name="hcs_domains[' + idx + '][path_prefix]" value="" placeholder="/uk/stores/amazon/" /></td>' +
                '<td></td><td></td><td></td>' +
                '<td style="text-align:center"><input type="checkbox" name="hcs_domains[' + idx + '][enabled]" value="1" checked /></td>' +
                '<td style="text-align:center"><button type="button" class="button hcs-remove-row" title="Remove row">✕</button></td>';
            tbody.appendChild(tr);
        });

        document.addEventListener('click', function(e) {
            if (e.target.classList.contains('hcs-remove-row')) {
                if (confirm('Remove this row?')) {
                    e.target.closest('tr').remove();
                    reindex();
                }
            }
        });
    })();
    </script>
    <?php

    echo '<p style="margin-top:12px;">';
    echo '<label><input type="checkbox" name="hcs_x_default" value="1" ' . (!empty($settings['x_default']) ? 'checked' : '') . ' /> Output <code>x-default</code> tag</label>';
    echo '</p>';

    echo '<p>'; 
    echo '<label><strong>Primary domain (used for x-default):</strong><br />';
    printf('<input style="width:420px" type="url" name="hcs_primary_domain" value="%s" placeholder="https://example.com" /></label>', esc_attr($settings['primary_domain'] ?? ''));
    echo '</p>';

    submit_button('Save Settings');

    echo '</form>';

    echo '<hr />';
    echo '<form method="post" action="">';
    wp_nonce_field('hcs_admin_action', 'hcs_nonce');
    echo '<input type="hidden" name="hcs_action" value="run_sync" />';
    submit_button('Run Sync Now', 'primary', 'submit', false);
    echo '</form>';

    echo '<p><strong>Tip:</strong> After sync, open a target page and check View Source for <code>rel="alternate"</code> links.</p>';

    echo '</div>';
}
