<?php

namespace EAEE\Frontend;

if (! defined('ABSPATH')) {
    exit;
}

class TrackingShortcode
{
    public static function register()
    {
        add_shortcode('eafatura_shipping_tracking', [__CLASS__, 'render']);
        add_action('wp_enqueue_scripts', [__CLASS__, 'register_assets']);
        add_action('wp_ajax_eaee_track_shipment', [__CLASS__, 'handle_request']);
        add_action('wp_ajax_nopriv_eaee_track_shipment', [__CLASS__, 'handle_request']);
    }

    public static function register_assets()
    {
        $base_version = defined('EAEE_VERSION') ? EAEE_VERSION : '1.0.0';
        $css_version = $base_version;
        $js_version  = $base_version;

        if (defined('EAEE_PATH')) {
            $css_file = EAEE_PATH . 'assets/frontend/css/tracking.css';
            if (file_exists($css_file)) {
                $css_version = $base_version . '.' . filemtime($css_file);
            }

            $js_file = EAEE_PATH . 'assets/frontend/js/tracking.js';
            if (file_exists($js_file)) {
                $js_version = $base_version . '.' . filemtime($js_file);
            }
        }

        wp_register_style(
            'eaee-tracking',
            EAEE_URL . 'assets/frontend/css/tracking.css',
            [],
            $css_version
        );

        wp_register_script(
            'eaee-tracking',
            EAEE_URL . 'assets/frontend/js/tracking.js',
            ['jquery'],
            $js_version,
            true
        );

        wp_localize_script(
            'eaee-tracking',
            'EAEE_TRACKING',
            [
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce'    => wp_create_nonce('eaee_track_shipment'),
                'i18n'     => [
                    'placeholder' => __('Sipariş numarası veya barkod', 'eafatura-e-arsiv-entegrasyon'),
                    'button'      => __('Kargo Takip', 'eafatura-e-arsiv-entegrasyon'),
                    'loading'     => __('Sorgulanıyor…', 'eafatura-e-arsiv-entegrasyon'),
                    'not_found'   => __('Bu bilgiyle eşleşen bir gönderi bulunamadı.', 'eafatura-e-arsiv-entegrasyon'),
                    'invalid_order' => __('Sipariş numarası geçersiz. Yalnızca harf, rakam ve - _ / . karakterleri kullanılabilir.', 'eafatura-e-arsiv-entegrasyon'),
                    'invalid_phone' => __('Lütfen telefon numaranızı en az 10 haneli olarak girin.', 'eafatura-e-arsiv-entegrasyon'),
                    'invalid_name'  => __('Lütfen adınızı ve soyadınızı birlikte girin.', 'eafatura-e-arsiv-entegrasyon'),
                    'error'       => __('İşlem başarısız. Lütfen daha sonra tekrar deneyin.', 'eafatura-e-arsiv-entegrasyon'),
                    'help_select'      => __('Lütfen sorgulama yöntemini seçin.', 'eafatura-e-arsiv-entegrasyon'),
                    'help_order_email' => __('Sipariş numaranız ve siparişi verirken kullandığınız e-posta adresi ile kargo durumunu görüntüleyebilirsiniz.', 'eafatura-e-arsiv-entegrasyon'),
                    'help_order_phone' => __('Sipariş numaranız ve siparişi verirken kullandığınız telefon numarası ile kargo durumunu görüntüleyebilirsiniz.', 'eafatura-e-arsiv-entegrasyon'),
                    'help_name_email'  => __('Ad-soyad ve siparişi verirken kullandığınız e-posta adresi ile kargo durumunu görüntüleyebilirsiniz.', 'eafatura-e-arsiv-entegrasyon'),
                    'help_name_phone'  => __('Ad-soyad ve siparişi verirken kullandığınız telefon numarası ile kargo durumunu görüntüleyebilirsiniz.', 'eafatura-e-arsiv-entegrasyon'),
                    'help_name_order'  => __('Ad-soyad ve sipariş numarası ile kargo durumunu görüntüleyebilirsiniz.', 'eafatura-e-arsiv-entegrasyon'),
                    'help_email_phone' => __('E-posta adresiniz ve telefon numaranız ile kargo durumunu görüntüleyebilirsiniz.', 'eafatura-e-arsiv-entegrasyon'),
                ],
            ]
        );
    }

    public static function render($atts = [], $content = null)
    {
        self::register_assets();
        wp_enqueue_style('eaee-tracking');
        wp_enqueue_script('eaee-tracking');

        $defaults = [
            'show_order'   => 'yes',
            'show_status'  => 'yes',
            'show_company' => 'yes',
        ];
        $atts = shortcode_atts($defaults, $atts, 'eafatura_shipping_tracking');

        ob_start();
?>
        <div class="eaee-tracking">
            <form class="eaee-tracking__form" novalidate>
                <label class="eaee-tracking__label">
                    <?php esc_html_e('Hangi Bilgilere Göre Sorgulama Yapmak İstersiniz?', 'eafatura-e-arsiv-entegrasyon'); ?>
                </label>
                <div class="eaee-tracking__field">
                    <select name="search_type" class="eaee-tracking__select" required>
                        <option value=""><?php echo esc_html__('Hangi Bilgilere Göre Sorgulama Yapmak İstersiniz?', 'eafatura-e-arsiv-entegrasyon'); ?></option>
                        <option value="order_email"><?php echo esc_html__('Sipariş numarası ve e-posta adresi ile sorgula', 'eafatura-e-arsiv-entegrasyon'); ?></option>
                        <option value="order_phone"><?php echo esc_html__('Sipariş numarası ve telefon numarası ile sorgula', 'eafatura-e-arsiv-entegrasyon'); ?></option>
                        <option value="name_email"><?php echo esc_html__('Ad-soyad ve e-posta adresi ile sorgula', 'eafatura-e-arsiv-entegrasyon'); ?></option>
                        <option value="name_phone"><?php echo esc_html__('Ad-soyad ve telefon numarası ile sorgula', 'eafatura-e-arsiv-entegrasyon'); ?></option>
                        <option value="name_order"><?php echo esc_html__('Ad-soyad ve sipariş numarası ile sorgula', 'eafatura-e-arsiv-entegrasyon'); ?></option>
                        <option value="email_phone"><?php echo esc_html__('E-posta adresi ve telefon numarası ile sorgula', 'eafatura-e-arsiv-entegrasyon'); ?></option>
                    </select>
                </div>
                <div class="eaee-tracking__groups">
                    <div class="eaee-tracking__group eaee-tracking__group--order_email" aria-hidden="true">
                        <label class="eaee-tracking__label">
                            <?php esc_html_e('Sipariş Numarası', 'eafatura-e-arsiv-entegrasyon'); ?>
                        </label>
                        <div class="eaee-tracking__field">
                            <input
                                type="text"
                                name="order_id"
                                class="eaee-tracking__input"
                                placeholder="<?php echo esc_attr(__('Sipariş numarası', 'eafatura-e-arsiv-entegrasyon')); ?>"
                                required />
                        </div>
                        <label class="eaee-tracking__label">
                            <?php esc_html_e('Sipariş E-Posta Adresi', 'eafatura-e-arsiv-entegrasyon'); ?>
                        </label>
                        <div class="eaee-tracking__field">
                            <input
                                type="email"
                                name="email"
                                class="eaee-tracking__input"
                                placeholder="<?php echo esc_attr(__('Siparişi verdiğiniz e-posta adresinizi giriniz...', 'eafatura-e-arsiv-entegrasyon')); ?>"
                                required />
                        </div>
                    </div>

                    <div class="eaee-tracking__group eaee-tracking__group--order_phone" aria-hidden="true">
                        <label class="eaee-tracking__label">
                            <?php esc_html_e('Sipariş Numarası', 'eafatura-e-arsiv-entegrasyon'); ?>
                        </label>
                        <div class="eaee-tracking__field">
                            <input
                                type="text"
                                name="order_id"
                                class="eaee-tracking__input"
                                placeholder="<?php echo esc_attr(__('Sipariş numarası', 'eafatura-e-arsiv-entegrasyon')); ?>"
                                required />
                        </div>
                        <label class="eaee-tracking__label">
                            <?php esc_html_e('Telefon Numarası', 'eafatura-e-arsiv-entegrasyon'); ?>
                        </label>
                        <div class="eaee-tracking__field">
                            <input
                                type="tel"
                                name="phone"
                                class="eaee-tracking__input"
                                placeholder="0 5xx xxx xx xx"
                                required />
                        </div>
                    </div>

                    <div class="eaee-tracking__group eaee-tracking__group--name_email" aria-hidden="true">
                        <label class="eaee-tracking__label">
                            <?php esc_html_e('Ad-Soyad', 'eafatura-e-arsiv-entegrasyon'); ?>
                        </label>
                        <div class="eaee-tracking__field">
                            <input
                                type="text"
                                name="name"
                                class="eaee-tracking__input"
                                placeholder="<?php echo esc_attr(__('Adınız ve soyadınız', 'eafatura-e-arsiv-entegrasyon')); ?>"
                                required />
                        </div>
                        <label class="eaee-tracking__label">
                            <?php esc_html_e('E-Posta Adresi', 'eafatura-e-arsiv-entegrasyon'); ?>
                        </label>
                        <div class="eaee-tracking__field">
                            <input
                                type="email"
                                name="email"
                                class="eaee-tracking__input"
                                placeholder="<?php echo esc_attr(__('Siparişi verdiğiniz e-posta adresinizi giriniz...', 'eafatura-e-arsiv-entegrasyon')); ?>"
                                required />
                        </div>
                    </div>

                    <div class="eaee-tracking__group eaee-tracking__group--name_phone" aria-hidden="true">
                        <label class="eaee-tracking__label">
                            <?php esc_html_e('Ad-Soyad', 'eafatura-e-arsiv-entegrasyon'); ?>
                        </label>
                        <div class="eaee-tracking__field">
                            <input
                                type="text"
                                name="name"
                                class="eaee-tracking__input"
                                placeholder="<?php echo esc_attr(__('Adınız ve soyadınız', 'eafatura-e-arsiv-entegrasyon')); ?>"
                                required />
                        </div>
                        <label class="eaee-tracking__label">
                            <?php esc_html_e('Telefon Numarası', 'eafatura-e-arsiv-entegrasyon'); ?>
                        </label>
                        <div class="eaee-tracking__field">
                            <input
                                type="tel"
                                name="phone"
                                class="eaee-tracking__input"
                                placeholder="0 5xx xxx xx xx"
                                required />
                        </div>
                    </div>

                    <div class="eaee-tracking__group eaee-tracking__group--name_order" aria-hidden="true">
                        <label class="eaee-tracking__label">
                            <?php esc_html_e('Ad-Soyad', 'eafatura-e-arsiv-entegrasyon'); ?>
                        </label>
                        <div class="eaee-tracking__field">
                            <input
                                type="text"
                                name="name"
                                class="eaee-tracking__input"
                                placeholder="<?php echo esc_attr(__('Adınız ve soyadınız', 'eafatura-e-arsiv-entegrasyon')); ?>"
                                required />
                        </div>
                        <label class="eaee-tracking__label">
                            <?php esc_html_e('Sipariş Numarası', 'eafatura-e-arsiv-entegrasyon'); ?>
                        </label>
                        <div class="eaee-tracking__field">
                            <input
                                type="text"
                                name="order_id"
                                class="eaee-tracking__input"
                                placeholder="<?php echo esc_attr(__('Sipariş numarası', 'eafatura-e-arsiv-entegrasyon')); ?>"
                                required />
                        </div>
                    </div>

                    <div class="eaee-tracking__group eaee-tracking__group--email_phone" aria-hidden="true">
                        <label class="eaee-tracking__label">
                            <?php esc_html_e('E-Posta Adresi', 'eafatura-e-arsiv-entegrasyon'); ?>
                        </label>
                        <div class="eaee-tracking__field">
                            <input
                                type="email"
                                name="email"
                                class="eaee-tracking__input"
                                placeholder="<?php echo esc_attr(__('Siparişi verdiğiniz e-posta adresinizi giriniz...', 'eafatura-e-arsiv-entegrasyon')); ?>"
                                required />
                        </div>
                        <label class="eaee-tracking__label">
                            <?php esc_html_e('Telefon Numarası', 'eafatura-e-arsiv-entegrasyon'); ?>
                        </label>
                        <div class="eaee-tracking__field">
                            <input
                                type="tel"
                                name="phone"
                                class="eaee-tracking__input"
                                placeholder="0 5xx xxx xx xx"
                                required />
                        </div>
                    </div>
                </div>
                <div class="eaee-tracking__actions">
                    <button type="submit" class="eaee-tracking__submit button primary"> <span class="eaee-tracking__submit-text">
                            <?php esc_html_e('Gönderi Sorgula', 'eafatura-e-arsiv-entegrasyon'); ?>
                        </span>
                        <span class="eaee-tracking__spinner" aria-hidden="true"></span>
                    </button>
                </div>
                <p class="eaee-tracking__help" data-eaee-tracking-help>
                    <?php esc_html_e('Lütfen sorgulama yöntemini seçin.', 'eafatura-e-arsiv-entegrasyon'); ?>
                </p>
            </form>

            <div class="eaee-tracking__result" aria-live="polite"></div>
        </div>
<?php
        return ob_get_clean();
    }

    private static function rate_limits(): array
    {
        $defaults = [
            'ip_max'        => 20,
            'ip_window'     => 15 * MINUTE_IN_SECONDS,
            'target_max'    => 10,
            'target_window' => HOUR_IN_SECONDS,
        ];

        $limits = apply_filters('eaee_tracking_rate_limits', $defaults);

        return is_array($limits) ? array_merge($defaults, $limits) : $defaults;
    }

    private static function client_ip(): string
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';

        return (string) apply_filters('eaee_tracking_client_ip', $ip);
    }

    private static function limit_key(string $scope, string $value): string
    {
        return 'eaee_trk_' . $scope . '_' . md5($value);
    }

    private static function is_limited(string $key, int $max): bool
    {
        return (int) get_transient($key) >= $max;
    }

    private static function record_failure(string $key, int $window): void
    {
        set_transient($key, (int) get_transient($key) + 1, $window);
    }

    private static function normalize_name($value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        $value = strtr($value, ['İ' => 'i', 'I' => 'i', 'Ç' => 'c', 'Ğ' => 'g', 'Ö' => 'o', 'Ş' => 's', 'Ü' => 'u']);
        $value = function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
        $value = strtr($value, ['ç' => 'c', 'ğ' => 'g', 'ı' => 'i', 'ö' => 'o', 'ş' => 's', 'ü' => 'u', 'â' => 'a', 'î' => 'i', 'û' => 'u', 'ê' => 'e', 'ô' => 'o']);
        $value = (string) preg_replace('/\p{Mn}+/u', '', $value);
        $value = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $value);

        return trim($value);
    }

    private static function names_match(string $stored_name, string $input_name): bool
    {
        $stored = array_values(array_filter(explode(' ', self::normalize_name($stored_name)), 'strlen'));
        $input  = array_values(array_unique(array_filter(explode(' ', self::normalize_name($input_name)), 'strlen')));

        if (count($input) < 2 || count($stored) < 1) {
            return false;
        }

        foreach ($input as $token) {
            $length = function_exists('mb_strlen') ? mb_strlen($token, 'UTF-8') : strlen($token);
            if ($length < 2 || !in_array($token, $stored, true)) {
                return false;
            }
        }

        return true;
    }

    private static function normalize_order_number($raw): string
    {
        $value  = trim(ltrim(trim((string) $raw), '#'));
        $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);

        if ($value === '' || $length > 40 || !preg_match('/^[\p{L}\p{N}][\p{L}\p{N}\-_\/.]*$/u', $value)) {
            return '';
        }

        return $value;
    }

    private static function order_number_key($number): string
    {
        $number = trim(ltrim(trim((string) $number), '#'));

        if ($number !== '' && ctype_digit($number)) {
            $trimmed = ltrim($number, '0');

            return $trimmed === '' ? '0' : $trimmed;
        }

        return function_exists('mb_strtolower') ? mb_strtolower($number, 'UTF-8') : strtolower($number);
    }

    private static function order_number_matches($order, string $number): bool
    {
        return self::order_number_key($order->get_order_number()) === self::order_number_key($number);
    }

    private static function find_order_by_number(string $number): ?\WC_Order
    {
        $custom = apply_filters('eaee_tracking_find_order_by_number', null, $number);
        if ($custom instanceof \WC_Order) {
            return $custom;
        }

        if (ctype_digit($number)) {
            $order = wc_get_order((int) $number);
            if ($order instanceof \WC_Order && self::order_number_matches($order, $number)) {
                return $order;
            }
        }

        if (!has_filter('woocommerce_order_number')) {
            return null;
        }

        $meta_keys = array_filter((array) apply_filters('eaee_tracking_order_number_meta_keys', [
            '_order_number',
            '_order_number_formatted',
            '_alg_wc_custom_order_number',
            '_alg_wc_full_custom_order_number',
            '_wcj_order_number',
        ]), 'is_string');

        $values = array_values(array_unique([self::order_number_key($number), $number]));
        $query  = ['relation' => 'OR'];
        foreach ($meta_keys as $key) {
            foreach ($values as $value) {
                $query[] = ['key' => $key, 'value' => $value, 'compare' => '='];
            }
        }

        if (count($query) < 2) {
            return null;
        }

        $orders = wc_get_orders([
            'limit'      => 10,
            'orderby'    => 'date',
            'order'      => 'DESC',
            'return'     => 'objects',
            'meta_query' => $query,
        ]);

        foreach ((array) $orders as $candidate) {
            if ($candidate instanceof \WC_Order && self::order_number_matches($candidate, $number)) {
                return $candidate;
            }
        }

        return null;
    }

    private static function normalize_phone($value): string
    {
        $digits = preg_replace('/\D+/', '', (string) $value);
        if ($digits === '' || $digits === null) {
            return '';
        }

        return strlen($digits) > 10 ? substr($digits, -10) : $digits;
    }

    private static function phones_match(string $input_phone, string $stored_phone): bool
    {
        $input  = self::normalize_phone($input_phone);
        $stored = self::normalize_phone($stored_phone);

        return strlen($input) === 10 && strlen($stored) === 10 && hash_equals($stored, $input);
    }

    public static function handle_request()
    {
        check_ajax_referer('eaee_track_shipment', 'nonce');

        $not_found_msg = __('Bu bilgiyle eşleşen bir gönderi bulunamadı.', 'eafatura-e-arsiv-entegrasyon');
        $limited_msg   = __('Çok fazla hatalı deneme yapıldı. Lütfen bir süre sonra tekrar deneyin.', 'eafatura-e-arsiv-entegrasyon');
        $limits        = self::rate_limits();

        $ip_key = self::limit_key('ip', self::client_ip());
        if (self::is_limited($ip_key, (int) $limits['ip_max'])) {
            wp_send_json_error(['message' => $limited_msg], 429);
        }

        $search_type_raw = isset($_POST['search_type']) ? wp_unslash($_POST['search_type']) : '';
        $search_type     = sanitize_text_field($search_type_raw);

        $order_id_raw = isset($_POST['order_id']) ? sanitize_text_field(wp_unslash($_POST['order_id'])) : '';
        $order_number = self::normalize_order_number($order_id_raw);
        $email_raw    = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        $phone_raw    = isset($_POST['phone']) ? sanitize_text_field(wp_unslash($_POST['phone'])) : '';
        $name_raw     = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';

        if (empty($search_type)) {
            $search_type = 'order_email';
        }

        $target = '';
        switch ($search_type) {
            case 'order_email':
            case 'order_phone':
            case 'name_order':
                $target = $order_number !== '' ? 'order:' . self::order_number_key($order_number) : '';
                break;
            case 'name_email':
            case 'email_phone':
                $target = $email_raw !== '' ? 'email:' . strtolower($email_raw) : '';
                break;
            case 'name_phone':
                $target = self::normalize_phone($phone_raw) !== '' ? 'phone:' . self::normalize_phone($phone_raw) : '';
                break;
        }
        $target_key = $target !== '' ? self::limit_key('target', $target) : '';

        if ($target_key !== '' && self::is_limited($target_key, (int) $limits['target_max'])) {
            wp_send_json_error(['message' => $limited_msg], 429);
        }

        $fail = static function () use ($ip_key, $target_key, $limits, $not_found_msg) {
            self::record_failure($ip_key, (int) $limits['ip_window']);
            if ($target_key !== '') {
                self::record_failure($target_key, (int) $limits['target_window']);
            }
            wp_send_json_error(['message' => $not_found_msg]);
        };

        $order = null;

        switch ($search_type) {
            case 'order_email':
                if ($order_number === '' || $email_raw === '' || !is_email($email_raw)) {
                    $fail();
                }
                $order = self::find_order_by_number($order_number);
                if (!$order) {
                    $fail();
                }
                $billing_email = (string) $order->get_billing_email();
                if ($billing_email === '' || strtolower(trim($billing_email)) !== strtolower(trim($email_raw))) {
                    $fail();
                }
                break;

            case 'order_phone':
                if ($order_number === '' || $phone_raw === '') {
                    $fail();
                }
                $order = self::find_order_by_number($order_number);
                if (!$order || !self::phones_match($phone_raw, (string) $order->get_billing_phone())) {
                    $fail();
                }
                break;

            case 'name_order':
                if ($name_raw === '' || $order_number === '') {
                    $fail();
                }
                $order = self::find_order_by_number($order_number);
                if (!$order) {
                    $fail();
                }
                if (!self::names_match(trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name()), $name_raw)) {
                    $fail();
                }
                break;

            case 'name_email':
                if ($name_raw === '' || $email_raw === '' || !is_email($email_raw)) {
                    $fail();
                }
                $orders = wc_get_orders([
                    'limit'         => 1,
                    'orderby'       => 'date',
                    'order'         => 'DESC',
                    'billing_email' => $email_raw,
                ]);
                $order = !empty($orders) ? $orders[0] : null;
                if (!($order instanceof \WC_Order)) {
                    $fail();
                }
                if (strtolower(trim((string) $order->get_billing_email())) !== strtolower(trim($email_raw))) {
                    $fail();
                }
                if (!self::names_match(trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name()), $name_raw)) {
                    $fail();
                }
                break;

            case 'name_phone':
                if ($name_raw === '' || $phone_raw === '' || strlen(self::normalize_phone($phone_raw)) !== 10) {
                    $fail();
                }

                $orders = wc_get_orders([
                    'limit'   => 50,
                    'orderby' => 'date',
                    'order'   => 'DESC',
                ]);

                $matched = null;

                foreach ((array) $orders as $candidate) {
                    if (!($candidate instanceof \WC_Order)) {
                        continue;
                    }
                    if (!self::phones_match($phone_raw, (string) $candidate->get_billing_phone())) {
                        continue;
                    }
                    if (self::names_match(trim($candidate->get_billing_first_name() . ' ' . $candidate->get_billing_last_name()), $name_raw)) {
                        $matched = $candidate;
                        break;
                    }
                }

                if (!$matched) {
                    $fail();
                }

                $order = $matched;
                break;

            case 'email_phone':
                if ($email_raw === '' || $phone_raw === '' || !is_email($email_raw) || strlen(self::normalize_phone($phone_raw)) !== 10) {
                    $fail();
                }

                $email_norm = strtolower(trim($email_raw));

                $orders = wc_get_orders([
                    'limit'         => 20,
                    'orderby'       => 'date',
                    'order'         => 'DESC',
                    'billing_email' => $email_raw,
                ]);

                $matched = null;

                foreach ((array) $orders as $candidate) {
                    if (!($candidate instanceof \WC_Order)) {
                        continue;
                    }
                    if (strtolower(trim((string) $candidate->get_billing_email())) !== $email_norm) {
                        continue;
                    }
                    if (self::phones_match($phone_raw, (string) $candidate->get_billing_phone())) {
                        $matched = $candidate;
                        break;
                    }
                }

                if (!$matched) {
                    $fail();
                }

                $order = $matched;
                break;

            default:
                $fail();
        }

        $company       = (string) $order->get_meta('eafatura_shipping_company');
        $tracking_code = (string) $order->get_meta('eafatura_shipping_tracking_code');
        $tracking_url  = (string) $order->get_meta('eafatura_shipping_tracking_url');

        $last_status   = (string) $order->get_meta('eafatura_shipping_last_status');
        $last_date     = (string) $order->get_meta('eafatura_shipping_last_status_at');

        $data = [
            'order_id'      => $order->get_id(),
            'order_number'  => $order->get_order_number(),
            'order_status'  => $order->get_status(),
            'company'       => $company,
            'tracking_code' => $tracking_code,
            'tracking_url'  => $tracking_url,
            'last_status'   => $last_status,
            'last_date'     => $last_date,
        ];

        wp_send_json_success($data);
    }
}
