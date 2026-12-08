<?php
namespace PBGGL;

defined('ABSPATH') || exit;

final class Catalog_Health {
    private const JOB_OPTION = 'pbggl_catalog_health_job';
    private const BATCH_SIZE = 100;

    private $settings;
    private $database;
    private $table;

    public function __construct(Settings $settings, Database $database) {
        $this->settings = $settings;
        $this->database = $database;
        $this->table = $database->table('catalog_health');
    }

    public function register_hooks(): void {
        add_action('admin_post_pbggl_scan_catalog', [$this, 'handle_scan']);
        add_action('pbggl_catalog_scan_batch', [$this, 'process_batch']);
    }

    public function handle_scan(): void {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You are not allowed to scan products.', 'ggl-suite'));
        }
        check_admin_referer('pbggl_scan_catalog');
        update_option(self::JOB_OPTION, [
            'offset' => 0,
            'last_id' => 0,
            'processed' => 0,
            'started_at' => time(),
            'status' => 'running',
        ], false);
        $this->schedule_batch();
        wp_safe_redirect(add_query_arg(['page' => 'pbggl', 'tab' => 'feed', 'catalog' => 'started'], admin_url('admin.php')));
        exit;
    }

    public function process_batch(): void {
        $job = get_option(self::JOB_OPTION, []);
        if (!is_array($job) || ($job['status'] ?? '') !== 'running') {
            return;
        }
        if (!add_option('pbggl_catalog_scan_lock', time(), '', 'no')) {
            $lock = (int)get_option('pbggl_catalog_scan_lock', 0);
            if ($lock <= 0 || $lock >= time() - 10 * MINUTE_IN_SECONDS) {
                return;
            }
            delete_option('pbggl_catalog_scan_lock');
            if (!add_option('pbggl_catalog_scan_lock', time(), '', 'no')) {
                return;
            }
        }
        try {
        global $wpdb;
        $last_id = max(0, (int)($job['last_id'] ?? 0));
        $ids = array_map('absint', (array)$wpdb->get_col($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type = 'product' AND ID > %d ORDER BY ID ASC LIMIT %d",
            $last_id,
            self::BATCH_SIZE
        )));
        foreach ($ids as $product_id) {
            $product = function_exists('wc_get_product') ? wc_get_product($product_id) : null;
            if ($product instanceof \WC_Product) {
                $this->store_result($product);
            }
        }
        $job['last_id'] = !empty($ids) ? max($ids) : $last_id;
        $job['offset'] = (int)($job['processed'] ?? 0) + count($ids);
        $job['processed'] = (int)($job['processed'] ?? 0) + count($ids);
        $job['updated_at'] = time();
        if (count($ids) < self::BATCH_SIZE) {
            $job['status'] = 'complete';
            $job['completed_at'] = time();
            do_action('pbggl_value_counter', 'catalog_products_checked', (int)$job['processed']);
            do_action('pbggl_catalog_scan_completed', $job, $this->summary());
        }
        update_option(self::JOB_OPTION, $job, false);
        if ($job['status'] === 'running') {
            $this->schedule_batch();
        }
        } finally {
            delete_option('pbggl_catalog_scan_lock');
        }
    }

    public function summary(): array {
        global $wpdb;
        $rows = $wpdb->get_results(
            "SELECT status, COUNT(*) AS total, AVG(score) AS average_score
             FROM {$this->table} GROUP BY status",
            ARRAY_A
        );
        $summary = ['total' => 0, 'ready' => 0, 'warning' => 0, 'error' => 0, 'score' => 0, 'critical' => 0, 'warnings' => 0, 'suggestions' => 0];
        $weighted = 0.0;
        foreach ((array)$rows as $row) {
            $status = sanitize_key((string)$row['status']);
            $count = (int)$row['total'];
            $summary['total'] += $count;
            if (isset($summary[$status])) {
                $summary[$status] += $count;
            }
            $weighted += (float)$row['average_score'] * $count;
        }
        $summary['score'] = $summary['total'] > 0 ? (int)round($weighted / $summary['total']) : 0;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed validated plugin table name.
        $issue_rows = (array)$wpdb->get_col("SELECT issue_codes FROM {$this->table} WHERE issue_codes != ''");
        foreach ($issue_rows as $issue_row) {
            foreach (array_filter(explode(',', (string)$issue_row)) as $code) {
                $severity = $this->issue_severity(sanitize_key($code));
                $key = $severity === 'critical' ? 'critical' : ($severity === 'suggestion' ? 'suggestions' : 'warnings');
                $summary[$key]++;
            }
        }
        return $summary;
    }

    public function issues(int $limit = 50): array {
        global $wpdb;
        $limit = max(1, min(200, $limit));
        return (array)$wpdb->get_results(
            $wpdb->prepare(
                "SELECT product_id,status,issue_codes,score,checked_at
                 FROM {$this->table} WHERE status != 'ready'
                 ORDER BY score ASC, product_id ASC LIMIT %d",
                $limit
            ),
            ARRAY_A
        );
    }

    public function render_admin(): void {
        $summary = $this->summary();
        $job = get_option(self::JOB_OPTION, []);
        echo '<hr><h2>' . esc_html__('Catalog Health', 'ggl-suite') . '</h2>';
        echo '<p>' . esc_html(sprintf(
            __('Google Shopping Readiness: %1$d%% across %2$d checked products. Critical: %3$d, warnings: %4$d, suggestions: %5$d.', 'ggl-suite'),
            $summary['score'],
            $summary['total'],
            $summary['critical'],
            $summary['warnings'],
            $summary['suggestions']
        )) . '</p>';
        if (is_array($job) && ($job['status'] ?? '') === 'running') {
            echo '<p><strong>' . esc_html(sprintf(__('Scan in progress: %d products checked.', 'ggl-suite'), (int)($job['processed'] ?? 0))) . '</strong></p>';
        }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="pbggl_scan_catalog">';
        wp_nonce_field('pbggl_scan_catalog');
        submit_button(__('Scan Catalog', 'ggl-suite'), 'secondary', 'submit', false);
        echo '</form>';
        $issues = $this->issues();
        if (!empty($issues)) {
            echo '<table class="widefat striped" style="margin-top:12px"><thead><tr><th>' . esc_html__('Product', 'ggl-suite') . '</th><th>' . esc_html__('Score', 'ggl-suite') . '</th><th>' . esc_html__('Issues', 'ggl-suite') . '</th></tr></thead><tbody>';
            foreach ($issues as $row) {
                $edit = get_edit_post_link((int)$row['product_id']);
                $title = get_the_title((int)$row['product_id']);
                echo '<tr><td><a href="' . esc_url($edit ?: '#') . '">' . esc_html($title ?: '#' . (int)$row['product_id']) . '</a></td>';
                echo '<td>' . esc_html((string)(int)$row['score']) . '</td><td>' . esc_html(implode(', ', array_map([$this, 'issue_label'], explode(',', (string)$row['issue_codes'])))) . '</td></tr>';
            }
            echo '</tbody></table>';
        }
    }

    private function store_result(\WC_Product $product): void {
        global $wpdb;
        $issues = [];
        $id = (int)$product->get_id();
        if (trim((string)$product->get_name()) === '') {
            $issues[] = 'missing_title';
        }
        $description = wp_strip_all_tags((string)$product->get_description());
        if ($description === '') {
            $issues[] = 'missing_description';
        } elseif (mb_strlen($description) < 70) {
            $issues[] = 'short_description';
        }
        if ((int)$product->get_image_id() <= 0) {
            $issues[] = 'missing_image';
        }
        if (trim((string)$product->get_sku()) === '') {
            $issues[] = 'missing_sku';
        }
        if (!is_numeric($product->get_price()) || (float)$product->get_price() <= 0) {
            $issues[] = 'invalid_price';
        }
        if (!in_array($product->get_stock_status(), ['instock', 'outofstock', 'onbackorder'], true)) {
            $issues[] = 'invalid_availability';
        }
        $brand = $this->read_brand($product);
        if ($brand === '') {
            $issues[] = 'missing_brand';
        }
        $gtin = $this->read_first_meta($id, array_values(array_unique(array_filter([
            (string)$this->settings->get('feed_gtin_meta_key', '_gtin'),
            '_gtin', 'gtin', '_wpm_gtin_code', '_alg_ean', 'ean',
        ]))));
        $mpn = $this->read_first_meta($id, array_values(array_unique(array_filter([
            (string)$this->settings->get('feed_mpn_meta_key', '_mpn'), '_mpn', 'mpn',
        ]))));
        if ($gtin === '') {
            $issues[] = 'missing_gtin';
        }
        if ($mpn === '') {
            $issues[] = 'missing_mpn';
        }
        if ($gtin !== '' && !preg_match('/^\d{8}(\d{4,6})?$/', preg_replace('/\D/', '', $gtin))) {
            $issues[] = 'invalid_gtin';
        }
        $issues = (array)apply_filters('pbggl_catalog_product_issues', $issues, $product, $this->settings);
        $issues = array_values(array_unique(array_filter(array_map('sanitize_key', $issues))));
        $deduction = 0;
        $has_critical = false;
        $has_warning = false;
        foreach ($issues as $issue) {
            $severity = $this->issue_severity($issue);
            $deduction += $severity === 'critical' ? 25 : ($severity === 'warning' ? 10 : 3);
            $has_critical = $has_critical || $severity === 'critical';
            $has_warning = $has_warning || $severity === 'warning';
        }
        $score = max(0, 100 - $deduction);
        $status = $has_critical ? 'error' : ($has_warning ? 'warning' : 'ready');
        $wpdb->replace($this->table, [
            'product_id' => $id,
            'status' => $status,
            'issue_codes' => implode(',', $issues),
            'score' => $score,
            'checked_at' => current_time('mysql', true),
        ], ['%d', '%s', '%s', '%d', '%s']);
    }

    private function read_brand(\WC_Product $product): string {
        $id = $product->is_type('variation') ? (int)$product->get_parent_id() : (int)$product->get_id();
        if ((string)$this->settings->get('brand_source', 'taxonomy') === 'meta') {
            $key = trim((string)$this->settings->get('brand_meta_key', ''));
            return $key !== '' ? trim((string)get_post_meta($id, $key, true)) : '';
        }
        $taxonomy = trim((string)$this->settings->get('brand_taxonomy', 'product_brand'));
        if ($taxonomy !== '' && taxonomy_exists($taxonomy)) {
            $terms = get_the_terms($id, $taxonomy);
            return is_array($terms) && !empty($terms) ? (string)$terms[0]->name : '';
        }
        return '';
    }

    private function read_first_meta(int $id, array $keys): string {
        foreach ($keys as $key) {
            $value = trim((string)get_post_meta($id, $key, true));
            if ($value !== '') {
                return $value;
            }
        }
        return '';
    }

    private function issue_label(string $code): string {
        $code = sanitize_key($code);
        $severity = ucfirst($this->issue_severity($code));
        return '[' . $severity . '] ' . ucwords(str_replace('_', ' ', $code));
    }

    private function issue_severity(string $code): string {
        if (in_array($code, ['missing_title', 'missing_description', 'missing_image', 'invalid_price', 'invalid_availability'], true)) {
            return 'critical';
        }
        if (in_array($code, ['short_description', 'missing_sku'], true)) {
            return 'suggestion';
        }
        return 'warning';
    }

    private function schedule_batch(): void {
        if (function_exists('as_enqueue_async_action')) {
            as_enqueue_async_action('pbggl_catalog_scan_batch', [], 'ggl-suite');
            return;
        }
        if (!wp_next_scheduled('pbggl_catalog_scan_batch')) {
            wp_schedule_single_event(time() + 5, 'pbggl_catalog_scan_batch');
        }
    }
}
