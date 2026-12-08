<?php
/**
 * Uninstall (woo-product-page-360 9; module conventions 14; DEFAULT pending
 * Carlos, README Q23): everything the plugin wrote goes - options,
 * transients, scheduled work, user meta - and the key last. The 360s
 * themselves (the frames in uploads/optimi-360-spin/ and the product meta
 * that points at them) are the store's own content: they are KEPT, unless
 * the owner ticked "Delete all Optimi 360 Spin data" on the plugin's page
 * (option optimi_360_spin_delete_on_uninstall). The product photos are the
 * store's normal attachments and are never deleted. There is no purge a
 * module may call; the site is released with `unbind` as the last call made
 * with the key. Post content is never edited (a block or shortcode stays
 * where the owner put it). One function, no globals.
 */

defined('ABSPATH') || exit;
defined('WP_UNINSTALL_PLUGIN') || exit;

require_once __DIR__ . '/includes/client.php';
require_once __DIR__ . '/includes/app-client.php';

optimi_360_spin_uninstall();

function optimi_360_spin_uninstall(): void
{
    global $wpdb;

    $settings = get_option('optimi_360_spin_settings', []);
    $settings = is_array($settings) ? $settings : [];
    $key      = isset($settings['key']) && is_string($settings['key']) ? $settings['key'] : '';
    $override = defined('OPTIMI_360_SPIN_HOST') ? rtrim(trim((string) constant('OPTIMI_360_SPIN_HOST')), '/') : '';
    $base     = $override !== '' && \Optimi\Optimi360Spin\Client::base_url_allowed($override) ? $override : 'https://apps.optimi.nl';
    $delete   = (string) get_option('optimi_360_spin_delete_on_uninstall', '0') === '1';

    // Scheduled work first: nothing may call with the key after the unbind below.
    update_option('optimi_360_spin_stopped', '1', false);
    wp_clear_scheduled_hook('optimi_360_spin_net');
    wp_clear_scheduled_hook('optimi_360_spin_daily');
    wp_clear_scheduled_hook('optimi_360_spin_poll_action');
    wp_clear_scheduled_hook('optimi_360_spin_scan_more');
    wp_clear_scheduled_hook('optimi_360_spin_sweep');
    if (function_exists('as_unschedule_all_actions')) {
        as_unschedule_all_actions('', [], 'optimi-360-spin');
    }

    // The plugin's own walker, as optimi_360_spin_folder_delete() does it: plain PHP, so it works on every host
    // (WP_Filesystem may want FTP credentials and then silently does nothing). Only inside the root, never through a
    // symlink, with a depth cap (a Windows junction is not a link to is_link(); the tree is root/<id>/<folder>/files).
    $uploads = wp_upload_dir(null, false);
    $root    = !empty($uploads['basedir']) ? trailingslashit((string) $uploads['basedir']) . 'optimi-360-spin' : '';
    $real    = $root !== '' && is_dir($root) && !is_link($root) ? (string) realpath($root) : '';
    $walk    = static function (string $dir, int $depth = 0) use (&$walk, $real): void {
        if ($real === '' || $depth > 4 || is_link($dir) || !str_starts_with((string) realpath($dir), $real)) {
            return;
        }
        foreach (array_diff((array) @scandir($dir), ['.', '..']) as $name) {
            $item = $dir . '/' . $name;
            if (is_link($item)) {
                continue;
            }
            if (is_dir($item)) {
                $walk($item, $depth + 1);
            } elseif (is_file($item)) {
                wp_delete_file($item);
            }
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- our own, now empty, folder.
        @rmdir($dir);
    };

    // Caches, not the owner's 360s: always gone (a reinstall reads the photos again and asks Optimi again).
    foreach (['_optimi_360_spin_scan', '_optimi_360_spin_ready', '_optimi_360_spin_facts'] as $meta) {
        delete_post_meta_by_key($meta);
    }
    // The folders already replaced or deleted, waiting for their sweep: gone now, whatever the choice below.
    $trash = get_option('optimi_360_spin_trash', []);
    foreach (is_array($trash) ? $trash : [] as $row) {
        $rel  = is_array($row) ? (string) ($row['path'] ?? '') : '';
        $live = preg_match('#^[0-9]{1,20}/[a-z0-9]{12}(\.partial)?$#', $rel) === 1 ? get_post_meta((int) strtok($rel, '/'), '_optimi_360_spin_spin', true) : null;
        if ($real !== '' && $live !== null && !(is_array($live) && ($live['path'] ?? '') === $rel)) {   // never a folder in use again
            $walk($root . '/' . $rel, 2);
        }
    }

    if ($delete) {
        foreach (['_optimi_360_spin_views', '_optimi_360_spin_labels', '_optimi_360_spin_job', '_optimi_360_spin_results',
                  '_optimi_360_spin_spin', '_optimi_360_spin_first'] as $meta) {
            delete_post_meta_by_key($meta);
        }
        $walk($root);
    } else {
        // The 360s stay; what only the poller needs goes (an open job can't be continued without the plugin).
        delete_post_meta_by_key('_optimi_360_spin_job');
    }
    delete_post_meta_by_key('_optimi_360_spin_submit_lock');
    delete_post_meta_by_key('_optimi_360_spin_next_poll');
    delete_post_meta_by_key('_optimi_360_spin_sent');
    delete_post_meta_by_key('_optimi_360_spin_queue');   // a batch's line can't go on without the plugin

    delete_metadata('user', 0, 'optimi_360_spin_dismissed', '', true);
    delete_metadata('user', 0, 'optimi_360_spin_admin_lang', '', true);

    $wpdb->query($wpdb->prepare(
        'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s',
        $wpdb->options,
        $wpdb->esc_like('_transient_optimi_360_spin_') . '%',
        $wpdb->esc_like('_transient_timeout_optimi_360_spin_') . '%'
    ));

    // The last call with the key: release this site (platform-api 19).
    if ($key !== '' && \Optimi\Optimi360Spin\Client::key_well_formed($key)) {
        $transport = static function (string $method, string $url, array $headers, ?string $body, float $timeout): array {
            $response = wp_remote_request($url, ['method' => $method, 'headers' => $headers, 'body' => $body,
                'timeout' => $timeout, 'redirection' => 0, 'sslverify' => true, 'user-agent' => '360-spin-wordpress']);
            if (is_wp_error($response)) {
                return ['status' => 0, 'headers' => [], 'body' => '', 'error' => $response->get_error_message()];
            }
            $h = wp_remote_retrieve_headers($response);

            return ['status' => (int) wp_remote_retrieve_response_code($response),
                'headers' => is_object($h) && method_exists($h, 'getAll') ? $h->getAll() : (array) $h,
                'body' => (string) wp_remote_retrieve_body($response), 'error' => null];
        };
        $version = (string) (get_file_data(__DIR__ . '/optimi-360-spin.php', ['Version' => 'Version'])['Version'] ?? '');
        $client  = new \Optimi\Optimi360Spin\AppClient($base, $key, '360-spin-wordpress', $version !== '' ? $version : '0.1.0',
            $transport, (string) get_option('home'));
        $client->unbind('360-spin');
    }

    // Options, the key last. Kept 360s come back with their place and look (Settings: "a reinstall shows them
    // again"), so with "Delete all Optimi 360 Spin data" off the placement, the look and the widget stay too.
    $options = ['optimi_360_spin_state', 'optimi_360_spin_version', 'optimi_360_spin_host', 'optimi_360_spin_open',
                'optimi_360_spin_lock', 'optimi_360_spin_poll_at', 'optimi_360_spin_trash', 'optimi_360_spin_delete_on_uninstall',
                'optimi_360_spin_stopped', 'optimi_360_spin_discover_at',
                'optimi_360_spin_guide', 'optimi_360_spin_store_check', 'optimi_360_spin_batch', 'optimi_360_spin_times',
                'optimi_360_spin_data_region', 'optimi_360_spin_data_region_sent',   // the EU or Global choice kept until sent (0.5.1)
                'optimi_360_spin_scan_rules', 'optimi_360_spin_scan_todo', 'optimi_360_spin_counts'];   // the scan's rules and flag, the kept counts (0.5.2)
    if ($delete) {
        array_push($options, 'optimi_360_spin_placement', 'optimi_360_spin_look', 'widget_optimi_360_spin');
    }
    foreach ($options as $option) {
        delete_option($option);
    }
    delete_option('optimi_360_spin_settings');
}
