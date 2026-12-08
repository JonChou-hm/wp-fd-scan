<?php

/**
 * Bulk label printing for WooCommerce order list.
 *
 * @link       https://wildrobot.no
 * @since      1.1.0
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handles the "Download shipping labels" bulk action on the WooCommerce order list.
 * Supports both HPOS and legacy post-based order storage.
 *
 * @package    Wildrobot
 * @subpackage Wildrobot/includes
 */
class Wildrobot_Bulk_Labels
{
    /**
     * Register "Download shipping labels" in the bulk actions dropdown.
     *
     * @param array $actions Existing bulk actions.
     * @return array Modified bulk actions.
     */
    public function add_bulk_action($actions)
    {
        $actions['wildrobot_print_labels'] = __('Download shipping labels (WildRobot)', 'wildrobot');
        return $actions;
    }

    /**
     * Process the bulk action: collect PDF URLs, store in transient, redirect to download.
     *
     * @param string $redirect_url  URL to redirect to after handling.
     * @param string $action        The bulk action slug.
     * @param int[]  $order_ids     IDs of the selected orders.
     * @return string Redirect URL.
     */
    public function handle_bulk_action($redirect_url, $action, $order_ids)
    {
        if ($action !== 'wildrobot_print_labels') {
            return $redirect_url;
        }

        $pdf_data = [];
        $skipped  = 0;

        foreach ($order_ids as $order_id) {
            $order = wc_get_order(absint($order_id));
            if (!$order) {
                continue;
            }

            $pdf_url = $order->get_meta('_wildrobot_consignment_pdf');
            if (empty($pdf_url)) {
                $skipped++;
                continue;
            }

            $consignment_number = $order->get_meta('_wildrobot_consignment_number');
            $pdf_data[] = [
                'order_id' => absint($order_id),
                'pdf_url'  => $pdf_url,
                'label'    => $consignment_number ?: strval($order_id),
            ];
        }

        if (empty($pdf_data)) {
            return add_query_arg(
                [
                    'wildrobot_bulk_labels' => 'no_labels',
                    'wildrobot_skipped'     => $skipped,
                ],
                $redirect_url
            );
        }

        $key = wp_generate_password(16, false);
        set_transient(
            'wildrobot_bulk_labels_' . $key,
            [
                'pdf_data' => $pdf_data,
                'skipped'  => $skipped,
            ],
            5 * MINUTE_IN_SECONDS
        );

        return add_query_arg('wildrobot_bulk_labels_download', $key, admin_url('admin.php'));
    }

    /**
     * Intercept the download request in admin_init and stream the ZIP (or redirect for a single PDF).
     * Hooked to 'admin_init'.
     */
    public function maybe_download_labels()
    {
        if (empty($_GET['wildrobot_bulk_labels_download'])) {
            return;
        }

        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You do not have permission to download shipping labels.', 'wildrobot'));
        }

        $key = sanitize_key($_GET['wildrobot_bulk_labels_download']);
        if (empty($key)) {
            return;
        }

        $data = get_transient('wildrobot_bulk_labels_' . $key);
        if (false === $data) {
            wp_die(esc_html__('This label download has expired. Please run the bulk action again.', 'wildrobot'));
        }

        delete_transient('wildrobot_bulk_labels_' . $key);

        $pdf_data = $data['pdf_data'];
        $logger   = wc_get_logger();

        // Single label: redirect directly to the PDF URL.
        if (count($pdf_data) === 1) {
            $logger->info('Bulk label: single-order redirect', [
                'source'   => 'wildrobot-order',
                'order_id' => $pdf_data[0]['order_id'],
            ]);
            wp_redirect($pdf_data[0]['pdf_url']);
            exit;
        }

        // Multiple labels: bundle into a ZIP.
        if (!class_exists('ZipArchive')) {
            wp_die(esc_html__('ZIP support is not available on this server. Ask your host to enable the zip PHP extension.', 'wildrobot'));
        }

        $zip_path = tempnam(sys_get_temp_dir(), 'wildrobot_labels_');
        $zip      = new ZipArchive();

        if ($zip->open($zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($zip_path);
            wp_die(esc_html__('Could not create label archive. Please try again.', 'wildrobot'));
        }

        $downloaded = 0;
        foreach ($pdf_data as $index => $item) {
            $response = wp_remote_get($item['pdf_url'], [
                'timeout'   => 30,
                'sslverify' => wildrobot_should_verify_ssl(),
            ]);

            if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
                $logger->warning('Bulk label: PDF download failed', [
                    'source'   => 'wildrobot-order',
                    'order_id' => $item['order_id'],
                    'error'    => is_wp_error($response)
                        ? $response->get_error_message()
                        : wp_remote_retrieve_response_code($response),
                ]);
                continue;
            }

            // Prefix with the loop index so two orders sharing a consignment
            // number (or the id fallback) can't collide and silently overwrite
            // each other inside the archive.
            $filename = sanitize_file_name($index . '-order-' . $item['order_id'] . '-' . $item['label'] . '.pdf');
            $zip->addFromString($filename, wp_remote_retrieve_body($response));
            $downloaded++;
        }

        $zip->close();

        if ($downloaded === 0) {
            @unlink($zip_path);
            wp_die(esc_html__('Could not download any labels. Check WooCommerce logs and try again.', 'wildrobot'));
        }

        $logger->info('Bulk labels: ZIP served', [
            'source'     => 'wildrobot-order',
            'downloaded' => $downloaded,
            'total'      => count($pdf_data),
        ]);

        $zip_name = 'wildrobot-labels-' . gmdate('Y-m-d') . '.zip';

        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $zip_name . '"');
        header('Content-Length: ' . filesize($zip_path));
        header('Cache-Control: private, no-cache, no-store, must-revalidate');
        header('Pragma: no-cache');

        while (ob_get_level()) {
            ob_end_clean();
        }

        readfile($zip_path);
        @unlink($zip_path);
        exit;
    }

    /**
     * Show an admin notice when no labels were found for the selected orders.
     * Hooked to 'admin_notices'.
     */
    public function show_admin_notice()
    {
        if (empty($_GET['wildrobot_bulk_labels'])) {
            return;
        }

        if (sanitize_key($_GET['wildrobot_bulk_labels']) !== 'no_labels') {
            return;
        }

        $skipped = absint($_GET['wildrobot_skipped'] ?? 0);

        $msg = $skipped > 0
            ? sprintf(
                _n(
                    'WildRobot: %d selected order had no shipping label. Create a consignment first.',
                    'WildRobot: %d selected orders had no shipping label. Create consignments first.',
                    $skipped,
                    'wildrobot'
                ),
                $skipped
            )
            : esc_html__('WildRobot: No shipping labels found for the selected orders. Create consignments first.', 'wildrobot');

        echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html($msg) . '</p></div>';
    }
}
