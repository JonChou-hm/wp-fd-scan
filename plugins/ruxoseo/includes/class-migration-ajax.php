<?php
/**
 * Migration AJAX Handler
 *
 * @package RuxoSEO\Includes
 * @since 16.1.0
 */

namespace RuxoSEO\Includes;

use RuxoSEO\Includes\Migration\Migration_Manager;

if (!defined('ABSPATH')) {
    exit;
}

class Migration_AJAX
{
    private $manager;

    public function __construct()
    {
        $this->manager = new Migration_Manager();
        add_action('wp_ajax_ruxoseo_migration_scan', [$this, 'scan']);
        add_action('wp_ajax_ruxoseo_migration_run',  [$this, 'run']);
    }

    /**
     * AJAX: Scanează baza de date și returnează statistici detaliate
     */
    public function scan()
    {
        check_ajax_referer('ruxoseo_migration', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions.');
        }

        $source = isset($_POST['source']) ? sanitize_text_field(wp_unslash($_POST['source'])) : '';

        if (empty($source)) {
            wp_send_json_error(__('Invalid source.', 'ruxoseo'));
        }

        $stats = $this->manager->scan_stats($source);

        if (empty($stats)) {
            wp_send_json_error('Sursa "' . esc_html($source) . '" nu a fost găsită sau nu există date.');
        }

        wp_send_json_success($stats);
    }

    /**
     * AJAX: Rulează un batch de migrare
     */
    public function run()
    {
        check_ajax_referer('ruxoseo_migration', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions.');
        }

        $source    = isset($_POST['source'])    ? sanitize_text_field(wp_unslash($_POST['source'])) : '';
        $offset    = isset($_POST['offset'])    ? (int) $_POST['offset']    : 0;
        $limit     = isset($_POST['limit'])     ? (int) $_POST['limit']     : 25;
        $overwrite = isset($_POST['overwrite']) ? (bool) (int) $_POST['overwrite'] : false;

        // Limite de securitate
        $limit = max(1, min(100, $limit));

        $importer = $this->manager->get_importer($source);
        if (!$importer) {
            wp_send_json_error('Importatorul pentru "' . esc_html($source) . '" nu există.');
        }

        // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
        if (function_exists('set_time_limit')) set_time_limit(120);
        // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged

        try {
            $stats = $importer->run_batch($offset, $limit, $overwrite);

            wp_send_json_success([
                'processed_count' => $stats['processed'],
                'imported'        => $stats['imported'],
                'skipped'         => $stats['skipped'],
                'errors'          => $stats['errors'],
                'log'             => $stats['log'],
            ]);
        } catch (\Exception $e) {
            wp_send_json_error(__('Error during migration: ', 'ruxoseo') . $e->getMessage());
        }
    }
}
