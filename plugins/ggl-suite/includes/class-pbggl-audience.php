<?php
namespace PBGGL;

defined('ABSPATH') || exit;

/**
 * Free Customer Match engine: one daily all-eligible-customer audience.
 */
final class Audience_Engine {
    private const JOB_OPTION = 'pbggl_audience_free_job';
    private const TOKEN_OPTION = 'pbggl_audience_free_token';
    private const BATCH_SIZE = 100;

    /** @var Settings */
    private $settings;

    public function __construct(Settings $settings) {
        $this->settings = $settings;
        add_action('admin_post_pbggl_generate_free_audience', [$this, 'handle_generate']);
        add_action('pbggl_free_audience_batch', [$this, 'process_batch']);
        add_filter('woocommerce_checkout_fields', [$this, 'add_consent_checkout_field']);
        add_action('woocommerce_checkout_update_order_meta', [$this, 'save_checkout_consent']);
        add_action('woocommerce_init', [$this, 'register_blocks_consent_field']);
        add_action('woocommerce_store_api_checkout_update_order_from_request', [$this, 'save_blocks_checkout_consent'], 10, 2);
    }

    public function register_rewrite(): void {
        add_rewrite_tag('%pbggl_audience%', '([^&]+)');
        add_rewrite_rule('^ggl-suite/audience/customers\.csv$', 'index.php?pbggl_audience=customers', 'top');
    }

    public function maybe_serve_audience_file(): void {
        if ((string)get_query_var('pbggl_audience') !== 'customers') {
            return;
        }
        if ((int)$this->settings->get('audience_enabled', 0) !== 1) {
            status_header(404);
            exit;
        }
        $token = isset($_GET['token']) ? sanitize_text_field(wp_unslash($_GET['token'])) : '';
        if ($token === '' || !hash_equals($this->token(), $token)) {
            status_header(403);
            nocache_headers();
            exit;
        }
        $file = $this->file_path();
        if (!is_file($file)) {
            status_header(404);
            exit;
        }
        nocache_headers();
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="ggl-suite-customer-match.csv"');
        header('X-Content-Type-Options: nosniff');
        $contents = pbggl_get_file_contents($file);
        if (is_string($contents)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Generated CSV is the response body.
            echo $contents;
        }
        exit;
    }

    public function cron(): void {
        if ((int)$this->settings->get('audience_enabled', 0) !== 1 || !$this->settings->has_legal_basis()) {
            return;
        }
        $job = get_option(self::JOB_OPTION, []);
        if (is_array($job) && ($job['status'] ?? '') === 'running') {
            $this->schedule_batch();
            return;
        }
        $last = is_array($job) ? (int)($job['completed_at'] ?? 0) : 0;
        if ($last <= time() - DAY_IN_SECONDS) {
            $this->start_job();
        }
    }

    public function handle_generate(): void {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You are not allowed to generate this audience.', 'ggl-suite'));
        }
        check_admin_referer('pbggl_generate_free_audience');
        if (!$this->settings->has_legal_basis()) {
            wp_safe_redirect(add_query_arg(['page' => 'pbggl', 'tab' => 'audiences', 'audience_job' => 'legal_basis_required'], admin_url('admin.php')));
            exit;
        }
        $this->start_job();
        wp_safe_redirect(add_query_arg(['page' => 'pbggl', 'tab' => 'audiences', 'audience_job' => 'started'], admin_url('admin.php')));
        exit;
    }

    public function process_batch(): void {
        $job = get_option(self::JOB_OPTION, []);
        if (!is_array($job) || ($job['status'] ?? '') !== 'running' || !function_exists('wc_get_orders')) {
            return;
        }
        if (!$this->acquire_lock()) {
            return;
        }
        try {
            $phase = (string)($job['phase'] ?? 'collect');
            if ($phase === 'collect') {
                $this->collect_batch($job);
            } else {
                $this->export_batch($job);
            }
        } finally {
            delete_option('pbggl_free_audience_lock');
        }
    }

    public function add_consent_checkout_field(array $fields): array {
        if ((int)$this->settings->get('audience_enabled', 0) !== 1 || (int)$this->settings->get('audience_checkout_consent', 0) !== 1) {
            return $fields;
        }
        if (!isset($fields['order']) || !is_array($fields['order'])) {
            $fields['order'] = [];
        }
        $fields['order']['pbggl_audience_consent'] = [
            'type' => 'checkbox',
            'label' => (string)$this->settings->get('audience_consent_label', __('I agree to receive marketing communications.', 'ggl-suite')),
            'required' => false,
            'class' => ['form-row-wide'],
            'priority' => 990,
        ];
        return $fields;
    }

    public function save_checkout_consent(int $order_id): void {
        $value = isset($_POST['pbggl_audience_consent']) ? 1 : 0;
        $order = function_exists('wc_get_order') ? wc_get_order($order_id) : null;
        if ($order instanceof \WC_Order) {
            $order->update_meta_data('_pbggl_audience_consent', $value);
            $order->save();
        }
    }

    public function register_blocks_consent_field(): void {
        if (
            (int)$this->settings->get('audience_enabled', 0) !== 1
            || (int)$this->settings->get('audience_checkout_consent', 0) !== 1
            || !function_exists('woocommerce_register_additional_checkout_field')
        ) {
            return;
        }
        woocommerce_register_additional_checkout_field([
            'id' => 'ggl-suite/audience-consent',
            'label' => (string)$this->settings->get(
                'audience_consent_label',
                __('I agree to receive marketing communications.', 'ggl-suite')
            ),
            'location' => 'order',
            'type' => 'checkbox',
            'required' => false,
        ]);
    }

    public function save_blocks_checkout_consent($order, $request): void {
        if (!$order instanceof \WC_Order) {
            return;
        }
        if (is_object($request) && method_exists($request, 'get_param')) {
            $extensions = $request->get_param('extensions');
            if (is_array($extensions) && isset($extensions['ggl-suite']['audience_consent'])) {
                $order->update_meta_data(
                    '_pbggl_audience_consent',
                    (int)(bool)$extensions['ggl-suite']['audience_consent']
                );
            }
        }
    }

    public function render_admin(): void {
        $job = get_option(self::JOB_OPTION, []);
        $url = add_query_arg('token', $this->token(), home_url('/ggl-suite/audience/customers.csv'));
        echo '<h2>' . esc_html__('Customer Match Audience', 'ggl-suite') . '</h2>';
        echo '<p>' . esc_html__('The Free edition creates one daily audience from every eligible customer, including guest orders. Contact identifiers are normalized and SHA-256 hashed before export; country and postal code remain plaintext as required by Google.', 'ggl-suite') . '</p>';
        echo '<p><label><strong>' . esc_html__('Secure audience URL', 'ggl-suite') . '</strong><br><input type="text" readonly class="large-text code" value="' . esc_attr($url) . '"></label></p>';
        if (is_array($job) && !empty($job['status'])) {
            echo '<p>' . esc_html(sprintf(
                __('Status: %1$s. Orders inspected: %2$d. Unique eligible customers: %3$d.', 'ggl-suite'),
                (string)$job['status'],
                (int)($job['processed_orders'] ?? 0),
                (int)($job['eligible_customers'] ?? 0)
            )) . '</p>';
        }
        if (is_file($this->file_path())) {
            echo '<p><a class="button" href="' . esc_url($url) . '">' . esc_html__('Download Customer Match CSV', 'ggl-suite') . '</a> ';
            echo '<span class="description">' . esc_html(size_format((int)filesize($this->file_path()))) . '</span></p>';
        }
        if (!$this->settings->has_legal_basis()) {
            echo '<div class="notice notice-warning inline"><p>' . esc_html__('Confirm a legal basis in Consent & Privacy before generating Customer Match data.', 'ggl-suite') . '</p></div>';
        }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="pbggl_generate_free_audience">';
        wp_nonce_field('pbggl_generate_free_audience');
        submit_button(__('Generate Audience Now', 'ggl-suite'), 'secondary', 'submit', false, !$this->settings->has_legal_basis() ? ['disabled' => 'disabled'] : []);
        echo '</form>';
    }

    private function start_job(): void {
        $existing = get_option(self::JOB_OPTION, []);
        if (is_array($existing) && ($existing['status'] ?? '') === 'running') {
            $this->schedule_batch();
            return;
        }
        global $wpdb;
        $database = new Database();
        $table = $database->table('audience_rows');
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table is derived from the validated WordPress prefix.
        $wpdb->query("TRUNCATE TABLE {$table}");
        $dir = $this->directory();
        wp_mkdir_p($dir);
        $this->protect_directory($dir);
        $legacy_file = trailingslashit($dir) . 'customers.csv';
        if (is_file($legacy_file)) {
            pbggl_delete_file($legacy_file);
        }
        update_option(self::JOB_OPTION, [
            'status' => 'running',
            'phase' => 'collect',
            'page' => 1,
            'processed_orders' => 0,
            'eligible_customers' => 0,
            'export_offset' => 0,
            'started_at' => time(),
        ], false);
        $this->schedule_batch();
    }

    private function collect_batch(array $job): void {
        $page = max(1, (int)($job['page'] ?? 1));
        $orders = wc_get_orders([
            'limit' => self::BATCH_SIZE,
            'paged' => $page,
            'paginate' => false,
            'orderby' => 'ID',
            'order' => 'ASC',
            'status' => ['wc-processing', 'wc-completed'],
            'return' => 'objects',
        ]);
        $orders = is_array($orders) ? $orders : [];
        foreach ($orders as $order) {
            if ($order instanceof \WC_Order && $this->is_order_eligible($order)) {
                $this->upsert_customer($order);
            }
        }
        $job['processed_orders'] = (int)($job['processed_orders'] ?? 0) + count($orders);
        $job['page'] = $page + 1;
        $job['updated_at'] = time();
        if (count($orders) < self::BATCH_SIZE) {
            global $wpdb;
            $database = new Database();
            $job['eligible_customers'] = (int)$wpdb->get_var('SELECT COUNT(*) FROM ' . $database->table('audience_rows'));
            $job['phase'] = 'export';
            $job['export_offset'] = 0;
            $temp = trailingslashit($this->directory()) . 'customers-' . wp_generate_password(12, false, false) . '.tmp';
            $job['temp_file'] = $temp;
            pbggl_put_file_contents($temp, pbggl_csv_line(['Email', 'Phone', 'First Name', 'Last Name', 'Country', 'Zip']));
        }
        update_option(self::JOB_OPTION, $job, false);
        $this->schedule_batch();
    }

    private function export_batch(array $job): void {
        global $wpdb;
        $database = new Database();
        $table = $database->table('audience_rows');
        $offset = max(0, (int)($job['export_offset'] ?? 0));
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT email_hash,phone_hash,first_name_hash,last_name_hash,country,postal_code
                 FROM {$table} ORDER BY customer_hash ASC LIMIT %d OFFSET %d",
                self::BATCH_SIZE,
                $offset
            ),
            ARRAY_A
        );
        $rows = is_array($rows) ? $rows : [];
        $csv = '';
        foreach ($rows as $row) {
            $csv .= pbggl_csv_line([
                (string)$row['email_hash'],
                (string)$row['phone_hash'],
                (string)$row['first_name_hash'],
                (string)$row['last_name_hash'],
                (string)$row['country'],
                (string)$row['postal_code'],
            ]);
        }
        if ($csv !== '' && !pbggl_append_file_contents((string)$job['temp_file'], $csv)) {
            $job['status'] = 'failed';
            $job['error'] = 'write_failed';
            update_option(self::JOB_OPTION, $job, false);
            return;
        }
        $job['export_offset'] = $offset + count($rows);
        $job['updated_at'] = time();
        if (count($rows) < self::BATCH_SIZE) {
            if (!pbggl_move_file((string)$job['temp_file'], $this->file_path())) {
                $job['status'] = 'failed';
                $job['error'] = 'publish_failed';
            } else {
                $job['status'] = 'complete';
                $job['completed_at'] = time();
                do_action('pbggl_value_counter', 'audience_records_processed', (int)($job['eligible_customers'] ?? 0));
            }
        }
        update_option(self::JOB_OPTION, $job, false);
        if ($job['status'] === 'running') {
            $this->schedule_batch();
        }
    }

    private function is_order_eligible(\WC_Order $order): bool {
        if ((int)$this->settings->get('audience_consent_required', 1) !== 1) {
            return true;
        }
        $known = [
            '_pbggl_audience_consent',
            '_wc_other/ggl-suite/audience-consent',
            'ggl-suite/audience-consent',
            'marketing_optin',
            '_marketing_optin',
            'mailchimp_woocommerce_is_subscribed',
            '_wc_other/marketing',
        ];
        foreach ($known as $key) {
            $value = $order->get_meta($key, true);
            if (in_array($value, [1, '1', true, 'yes', 'on'], true)) {
                return true;
            }
        }
        return (bool)apply_filters('pbggl_customer_match_order_is_eligible', false, $order);
    }

    private function upsert_customer(\WC_Order $order): void {
        global $wpdb;
        $email = $this->normalize_email((string)$order->get_billing_email());
        $phone = $this->normalize_phone((string)$order->get_billing_phone(), (string)$order->get_billing_country());
        if ($email === '' && $phone === '') {
            return;
        }
        $first = $this->normalize_name((string)$order->get_billing_first_name());
        $last = $this->normalize_name((string)$order->get_billing_last_name());
        $country = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', (string)$order->get_billing_country()), 0, 2));
        $postal = strtoupper(trim((string)$order->get_billing_postcode()));
        $customer_hash = hash('sha256', $email . '|' . $phone);
        $database = new Database();
        $wpdb->replace($database->table('audience_rows'), [
            'customer_hash' => $customer_hash,
            'email_hash' => $email !== '' ? hash('sha256', $email) : null,
            'phone_hash' => $phone !== '' ? hash('sha256', $phone) : null,
            'first_name_hash' => $first !== '' ? hash('sha256', $first) : null,
            'last_name_hash' => $last !== '' ? hash('sha256', $last) : null,
            'country' => $country ?: null,
            'postal_code' => $postal ?: null,
            'source_order_id' => (int)$order->get_id(),
            'updated_at' => current_time('mysql', true),
        ], ['%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s']);
    }

    private function normalize_email(string $email): string {
        $email = strtolower(trim($email));
        if (!is_email($email)) {
            return '';
        }
        $parts = explode('@', $email);
        if (count($parts) === 2 && in_array($parts[1], ['gmail.com', 'googlemail.com'], true)) {
            $parts[0] = str_replace('.', '', explode('+', $parts[0])[0]);
            $parts[1] = 'gmail.com';
            $email = implode('@', $parts);
        }
        return $email;
    }

    private function normalize_phone(string $phone, string $country): string {
        $phone = trim($phone);
        if ($phone === '') {
            return '';
        }
        $digits = preg_replace('/\D/', '', $phone);
        if (strpos($phone, '+') === 0) {
            return $digits ? '+' . $digits : '';
        }
        $prefixes = [
            'US' => '1', 'CA' => '1', 'GB' => '44', 'BE' => '32', 'NL' => '31',
            'DE' => '49', 'FR' => '33', 'ES' => '34', 'IT' => '39', 'AT' => '43',
            'CH' => '41', 'IE' => '353', 'DK' => '45', 'SE' => '46', 'NO' => '47',
            'FI' => '358', 'AU' => '61', 'NZ' => '64',
        ];
        $country = strtoupper($country);
        if (!isset($prefixes[$country]) || !$digits) {
            return '';
        }
        $digits = ltrim($digits, '0');
        return $digits ? '+' . $prefixes[$country] . $digits : '';
    }

    private function normalize_name(string $name): string {
        return strtolower(trim(preg_replace('/\s+/', ' ', remove_accents($name))));
    }

    private function token(): string {
        $token = (string)get_option(self::TOKEN_OPTION, '');
        if (strlen($token) < 32) {
            $token = wp_generate_password(48, false, false);
            update_option(self::TOKEN_OPTION, $token, false);
        }
        return $token;
    }

    private function directory(): string {
        $upload = wp_upload_dir(null, false);
        return trailingslashit((string)$upload['basedir']) . 'pluginbros-audiences';
    }

    private function file_path(): string {
        return trailingslashit($this->directory()) . 'customers-' . substr(hash('sha256', $this->token()), 0, 24) . '.csv';
    }

    private function schedule_batch(): void {
        if (function_exists('as_enqueue_async_action')) {
            as_enqueue_async_action('pbggl_free_audience_batch', [], 'ggl-suite');
        } elseif (!wp_next_scheduled('pbggl_free_audience_batch')) {
            wp_schedule_single_event(time() + 5, 'pbggl_free_audience_batch');
        }
    }

    private function acquire_lock(): bool {
        $key = 'pbggl_free_audience_lock';
        if (add_option($key, time(), '', 'no')) {
            return true;
        }
        $created = (int)get_option($key, 0);
        if ($created > 0 && $created < time() - 10 * MINUTE_IN_SECONDS) {
            delete_option($key);
            return add_option($key, time(), '', 'no');
        }
        return false;
    }

    private function protect_directory(string $directory): void {
        if (!is_dir($directory)) {
            return;
        }
        if (!is_file(trailingslashit($directory) . 'index.html')) {
            pbggl_put_file_contents(trailingslashit($directory) . 'index.html', '');
        }
        if (!is_file(trailingslashit($directory) . '.htaccess')) {
            pbggl_put_file_contents(
                trailingslashit($directory) . '.htaccess',
                "Require all denied\nDeny from all\n"
            );
        }
    }
}
