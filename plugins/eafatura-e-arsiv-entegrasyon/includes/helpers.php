<?php
if (!defined('ABSPATH')) exit;

/**
 * Eafatura Şehir Normalizer
 *
 * @param string $str Woo state code, kısaltma veya şehir adı
 * @return string Canonical şehir adı (bulunamazsa 'Not Set' döner)
 */
if (!function_exists('eaee_woo_state_function')) {
    function eaee_woo_state_function($str)
    {
        $iller = array(
            'TR01' => 'Adana',
            'TR02' => 'Adıyaman',
            'TR03' => 'Afyonkarahisar',
            'TR04' => 'Ağrı',
            'TR05' => 'Amasya',
            'TR06' => 'Ankara',
            'TR07' => 'Antalya',
            'TR08' => 'Artvin',
            'TR09' => 'Aydın',
            'TR10' => 'Balıkesir',
            'TR11' => 'Bilecik',
            'TR12' => 'Bingöl',
            'TR13' => 'Bitlis',
            'TR14' => 'Bolu',
            'TR15' => 'Burdur',
            'TR16' => 'Bursa',
            'TR17' => 'Çanakkale',
            'TR18' => 'Çankırı',
            'TR19' => 'Çorum',
            'TR20' => 'Denizli',
            'TR21' => 'Diyarbakır',
            'TR22' => 'Edirne',
            'TR23' => 'Elazığ',
            'TR24' => 'Erzincan',
            'TR25' => 'Erzurum',
            'TR26' => 'Eskişehir',
            'TR27' => 'Gaziantep',
            'TR28' => 'Giresun',
            'TR29' => 'Gümüşhane',
            'TR30' => 'Hakkari',
            'TR31' => 'Hatay',
            'TR32' => 'Isparta',
            'TR33' => 'Mersin',
            'TR34' => 'İstanbul',
            'TR35' => 'İzmir',
            'TR36' => 'Kars',
            'TR37' => 'Kastamonu',
            'TR38' => 'Kayseri',
            'TR39' => 'Kırklareli',
            'TR40' => 'Kırşehir',
            'TR41' => 'Kocaeli',
            'TR42' => 'Konya',
            'TR43' => 'Kütahya',
            'TR44' => 'Malatya',
            'TR45' => 'Manisa',
            'TR46' => 'Kahramanmaraş',
            'TR47' => 'Mardin',
            'TR48' => 'Muğla',
            'TR49' => 'Muş',
            'TR50' => 'Nevşehir',
            'TR51' => 'Niğde',
            'TR52' => 'Ordu',
            'TR53' => 'Rize',
            'TR54' => 'Sakarya',
            'TR55' => 'Samsun',
            'TR56' => 'Siirt',
            'TR57' => 'Sinop',
            'TR58' => 'Sivas',
            'TR59' => 'Tekirdağ',
            'TR60' => 'Tokat',
            'TR61' => 'Trabzon',
            'TR62' => 'Tunceli',
            'TR63' => 'Şanlıurfa',
            'TR64' => 'Uşak',
            'TR65' => 'Van',
            'TR66' => 'Yozgat',
            'TR67' => 'Zonguldak',
            'TR68' => 'Aksaray',
            'TR69' => 'Bayburt',
            'TR70' => 'Karaman',
            'TR71' => 'Kırıkkale',
            'TR72' => 'Batman',
            'TR73' => 'Şırnak',
            'TR74' => 'Bartın',
            'TR75' => 'Ardahan',
            'TR76' => 'Iğdır',
            'TR77' => 'Yalova',
            'TR78' => 'Karabük',
            'TR79' => 'Kilis',
            'TR80' => 'Osmaniye',
            'TR81' => 'Düzce',
            'TR043' => 'Kütahya'
        );

        // Şehir adı -> Woo code (case-insens.)
        $nameToCode = [];
        foreach ($iller as $code => $name) {
            $nameToCode[mb_strtoupper($name, 'UTF-8')] = $code;
        }

        $abbrToName = array(
            'ADA' => 'Adana',
            'ADI' => 'Adıyaman',
            'AFY' => 'Afyonkarahisar',
            'AGR' => 'Ağrı',
            'AMS' => 'Amasya',
            'ANK' => 'Ankara',
            'ANT' => 'Antalya',
            'ART' => 'Artvin',
            'AYD' => 'Aydın',
            'BAL' => 'Balıkesir',
            'BIL' => 'Bilecik',
            'BIN' => 'Bingöl',
            'BIT' => 'Bitlis',
            'BOL' => 'Bolu',
            'BUR' => 'Burdur',
            'BRS' => 'Bursa',
            'CNA' => 'Çanakkale',
            'CNK' => 'Çankırı',
            'COR' => 'Çorum',
            'DNZ' => 'Denizli',
            'DIY' => 'Diyarbakır',
            'EDR' => 'Edirne',
            'ELZ' => 'Elazığ',
            'ERZ' => 'Erzincan',
            'ERU' => 'Erzurum',
            'ESK' => 'Eskişehir',
            'GAZ' => 'Gaziantep',
            'GIR' => 'Giresun',
            'GMS' => 'Gümüşhane',
            'HAK' => 'Hakkari',
            'HTY' => 'Hatay',
            'ISP' => 'Isparta',
            'MER' => 'Mersin',
            'IST' => 'İstanbul',
            'IZM' => 'İzmir',
            'KRS' => 'Kars',
            'KAS' => 'Kastamonu',
            'KAY' => 'Kayseri',
            'KRK' => 'Kırklareli',
            'KIR' => 'Kırşehir',
            'KOC' => 'Kocaeli',
            'KON' => 'Konya',
            'KUT' => 'Kütahya',
            'MAL' => 'Malatya',
            'MAN' => 'Manisa',
            'KAH' => 'Kahramanmaraş',
            'MAR' => 'Mardin',
            'MUG' => 'Muğla',
            'MUS' => 'Muş',
            'NEV' => 'Nevşehir',
            'NIG' => 'Niğde',
            'ORD' => 'Ordu',
            'RIZ' => 'Rize',
            'SAK' => 'Sakarya',
            'SAM' => 'Samsun',
            'SII' => 'Siirt',
            'SNO' => 'Sinop',
            'SIV' => 'Sivas',
            'TEK' => 'Tekirdağ',
            'TOK' => 'Tokat',
            'TRA' => 'Trabzon',
            'TUN' => 'Tunceli',
            'URF' => 'Şanlıurfa',
            'USA' => 'Uşak',
            'VAN' => 'Van',
            'YOZ' => 'Yozgat',
            'ZON' => 'Zonguldak',
            'AKS' => 'Aksaray',
            'BAY' => 'Bayburt',
            'KRM' => 'Karaman',
            'KRI' => 'Kırıkkale',
            'BAT' => 'Batman',
            'SIR' => 'Şırnak',
            'BAR' => 'Bartın',
            'ARD' => 'Ardahan',
            'IGD' => 'Iğdır',
            'YAL' => 'Yalova',
            'KRB' => 'Karabük',
            'KIL' => 'Kilis',
            'OSM' => 'Osmaniye',
            'DUZ' => 'Düzce',
            'ICEL' => 'Mersin',
            'SANLIURFA' => 'Şanlıurfa',
            'SIRNAK' => 'Şırnak'
        );

        $nameAlias = array(
            'AFYON' => 'Afyonkarahisar',
            'SANLIURFA' => 'Şanlıurfa',
            'SIRNAK' => 'Şırnak',
            'ICEL' => 'Mersin'
        );

        $raw = trim((string)$str);
        if ($raw === '') return '';

        $upper = mb_strtoupper($raw, 'UTF-8');
        $keyAscii = strtr($upper, [
            'İ' => 'I',
            'İ' => 'I',
            'Ş' => 'S',
            'Ğ' => 'G',
            'Ü' => 'U',
            'Ö' => 'O',
            'Ç' => 'C',
            'Â' => 'A',
            'Ê' => 'E',
            'Ô' => 'O'
        ]);
        $keyAscii = preg_replace('/\s+/', '', $keyAscii);
        $keyAsciiSp = preg_replace('/\s+/', ' ', $keyAscii);

        if (isset($iller[$upper])) return $iller[$upper];

        if (preg_match('/^TR0?(\d{2})$/i', $upper, $m)) {
            $code = 'TR' . $m[1];
            return $iller[$code] ?? '';
        }

        if (isset($abbrToName[$keyAscii])) {
            return $abbrToName[$keyAscii];
        }

        if (isset($nameToCode[$upper])) {
            foreach ($iller as $code => $name) {
                if ($nameToCode[$upper] === $code) return $name;
            }
        }

        if (isset($nameAlias[$keyAsciiSp])) {
            return $nameAlias[$keyAsciiSp];
        }

        $cleanup = preg_replace('/\b(ILI|IL|MERKEZ)\b/u', '', $keyAsciiSp);
        $cleanup = preg_replace('/\s+/', '', trim($cleanup));
        if (isset($abbrToName[$cleanup])) {
            return $abbrToName[$cleanup];
        }
        if (isset($nameAlias[$cleanup])) {
            return $nameAlias[$cleanup];
        }

        foreach ($iller as $code => $name) {
            $nameKey = strtr(mb_strtoupper($name, 'UTF-8'), ['İ' => 'I', 'Ş' => 'S', 'Ğ' => 'G', 'Ü' => 'U', 'Ö' => 'O', 'Ç' => 'C']);
            $nameKey = preg_replace('/\s+/', '', $nameKey);
            if ($nameKey === $cleanup || $nameKey === $keyAscii) {
                return $name;
            }
        }

        return 'Not Set';
    }
}
if (!function_exists('eaee_has_shipping_settings')) {
    function eaee_has_shipping_settings(): bool
    {
        // Öncelik: Yeni yapı (transient)
        $customerData = get_transient('eaee_customer_data_cache');

        if (
            is_array($customerData) &&
            !empty($customerData['shipping_settings']) &&
            is_array($customerData['shipping_settings'])
        ) {
            foreach ($customerData['shipping_settings'] as $isSaved) {
                if ($isSaved) {
                    return true;
                }
            }

            return false;
        }

        // Fallback: Legacy yapı
        $shippingOptions = [
            'eaee_yurtici_normal_saved',
            'eaee_yurtici_tahsilatli_saved',
            'eaee_mng_normal_saved',
            'eaee_mng_tahsilatli_saved',
            'eaee_aras_normal_saved',
            'eaee_aras_tahsilatli_saved',
        ];

        foreach ($shippingOptions as $optionName) {
            if (get_option($optionName)) {
                return true;
            }
        }

        return false;
    }
}
if (!function_exists('eaee_sanitize_secret')) {
    function eaee_sanitize_secret($value, bool $trim = true): string
    {
        if (!is_scalar($value)) {
            return '';
        }

        $value = wp_check_invalid_utf8((string) $value);
        $value = str_replace("\0", '', $value);

        return $trim ? trim($value) : $value;
    }
}

if (!function_exists('eaee_delete_legacy_shipping_credentials')) {
    function eaee_delete_legacy_shipping_credentials(): void
    {
        $fields   = ['sender_name', 'ws_user', 'ws_pass', 'customer_no', 'api_pass', 'so_user', 'so_pass', 'send_type'];
        $prefixes = [
            '',
            'yurtici_', 'mng_', 'aras_',
            'yurtici_normal_', 'yurtici_tahsilatli_',
            'mng_normal_', 'mng_tahsilatli_',
            'aras_normal_', 'aras_tahsilatli_',
        ];

        foreach ($prefixes as $prefix) {
            foreach ($fields as $field) {
                delete_option('eaee_' . $prefix . $field);
            }
        }

        delete_option('eaee_hezarfen_key');
    }
}

if (!function_exists('eaee_backup_legacy_settings_snapshot')) {
    function eaee_backup_legacy_settings_snapshot()
    {
        $keys_to_backup = array(
            'eafatura_license_id',
            'eafatura_customer_data',
            'eafatura_efatura_status',
        );
        $snapshot = array();
        foreach ($keys_to_backup as $k) {
            $snapshot[$k] = get_option($k);
        }
        update_option('eaee_legacy_snapshot_' . EAEE_VER, wp_json_encode($snapshot));
    }
}

if (!function_exists('eaee_wipe_legacy_settings')) {
    function eaee_wipe_legacy_settings()
    {
        global $wpdb;

        $legacy_options = array(
            'eafatura_license_id',
            'eafatura_customer_data',
            'eafatura_efatura_status',
            'eaee_license_id',
            'eaee_integration',
            'eaee_customer_data_cache',
            '_transient_eaee_customer_data_cache',
            '_site_transient_eaee_customer_data_cache',
            'eaee_enable_shipped_status',
            'eaee_enable_shipped_email',
            'eaee_shipped_email_message'
        );
        foreach ($legacy_options as $opt) {
            delete_option($opt);
            delete_site_option($opt);
        }
        $like_patterns = array(
            'eafatura_%',
            'eaee_%',
            '_transient_eafatura_%',
            '_transient_timeout_eafatura_%',
            '_site_transient_eafatura_%',
            '_site_transient_timeout_eafatura_%',
            '_transient_eaee_%',
            '_transient_timeout_eaee_%',
            '_site_transient_eaee_%',
            '_site_transient_timeout_eaee_%',
        );

        foreach ($like_patterns as $pattern) {
            // Build a safe LIKE pattern (strip trailing % if present, then add our own).
            $like = $wpdb->esc_like(rtrim($pattern, '%')) . '%';
            // This is a one-off maintenance/cleanup routine. There is no benefit to object caching here since
            // the results are immediately invalidated by delete_option(); therefore we whitelist the direct query.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- wildcard delete requires direct query; options API has no wildcard getter
            $rows = $wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like));
            foreach ((array) $rows as $name) {
                delete_option($name); // This invalidates option caches internally.
            }
        }

        if (is_multisite()) {
            foreach ($like_patterns as $pattern) {
                $like = $wpdb->esc_like(rtrim($pattern, '%')) . '%';
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- wildcard cleanup in multisite requires direct query
                $rows = $wpdb->get_col($wpdb->prepare("SELECT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $like));
                foreach ((array) $rows as $name) {
                    delete_site_option($name); // Also clears caches.
                }
            }
        }

        unset($_SESSION['eafatura_error'], $_SESSION['eafatura_success'], $_SESSION['eaee_bulk_results']);
    }
}




if (!function_exists('eaee_create_logs_table')) {
    function eaee_install_logs_table()
    {
        global $wpdb;
        $table   = $wpdb->prefix . 'eaee_logs';
        $charset = $wpdb->get_charset_collate();

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta("
        CREATE TABLE {$table} (
          id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
          created_at DATETIME NOT NULL,
          level VARCHAR(20) NOT NULL,
          endpoint VARCHAR(255) DEFAULT NULL,
          message TEXT NOT NULL,
          context LONGTEXT NULL,
          site_ver VARCHAR(50) NULL,
          plugin_ver VARCHAR(50) NULL,
          wp_ver VARCHAR(20) NULL,
          wc_ver VARCHAR(20) NULL,
          PRIMARY KEY (id),
          KEY created_at (created_at),
          KEY level (level),
          KEY endpoint (endpoint(191))
        ) {$charset};
    ");
    }

    function eaee_create_logs_table()
    {
        eaee_install_logs_table();

        if (get_option('eaee_log_tracking_enabled', null) === null) {
            update_option('eaee_log_tracking_enabled', 'yes');
        }
    }

    function eaee_generate_status_css()
    {

        $upload_dir = wp_upload_dir();
        $dir        = trailingslashit($upload_dir['basedir']) . 'eafatura-e-arsiv-entegrasyon/';
        $file       = $dir . 'status-colors.css';

        if (! file_exists($dir)) {
            wp_mkdir_p($dir);
        }

        $shipped_bg   = get_option('eaee_status_shipped_bg', '#c8d7e1');
        $shipped_text = get_option('eaee_status_shipped_text', '#003d66');
        $packed_bg    = get_option('eaee_status_packed_bg', '#d9d9d9');
        $packed_text  = get_option('eaee_status_packed_text', '#333333');

        $css = "
            .column-order_status .status-ea-shipped,
            .order-status.status-ea-shipped,
            .woocommerce-orders-table__cell-order-status .woocommerce-orders-table__status-ea-shipped {
                background: {$shipped_bg} !important;
                color: {$shipped_text} !important;
            }

            .column-order_status .status-ea-packed,
            .order-status.status-ea-packed,
            .woocommerce-orders-table__cell-order-status .woocommerce-orders-table__status-ea-packed {
                background: {$packed_bg} !important;
                color: {$packed_text} !important;
            }
            ";

        file_put_contents($file, $css);
    }
}

if (!function_exists('eaee_create_rest_api_keys')) {
    function eaee_create_rest_api_keys($user_id = null)
    {
        if (!class_exists('WooCommerce')) {
            return false;
        }

        if (!$user_id) {
            $user_id = get_current_user_id();
        }

        if (!$user_id) {
            return false;
        }

        global $wpdb;

        $consumer_key    = 'ck_' . wc_rand_hash();
        $consumer_secret = 'cs_' . wc_rand_hash();

        $created = $wpdb->insert(
            $wpdb->prefix . 'woocommerce_api_keys',
            [
                'user_id'         => $user_id,
                'description'     => 'Eafatura.com',
                'permissions'     => 'read_write',
                'consumer_key'    => wc_api_hash($consumer_key),
                'consumer_secret' => $consumer_secret,
                'truncated_key'   => substr($consumer_key, -7),
            ]
        );

        if (!$created) {
            return false;
        }

        return [
            'key_id'          => (int) $wpdb->insert_id,
            'consumer_key'    => $consumer_key,
            'consumer_secret' => $consumer_secret,
        ];
    }
}
if (!function_exists('eaee_remove_created_wc_api')) {
    function eaee_remove_created_wc_api($key_id)
    {
        if (!class_exists('WooCommerce') || (int) $key_id <= 0) {
            return false;
        }
        global $wpdb;

        return (bool) $wpdb->delete(
            $wpdb->prefix . 'woocommerce_api_keys',
            ['key_id' => (int) $key_id],
            ['%d']
        );
    }
}

if (!function_exists('eaee_delete_wc_api_keys')) {
    function eaee_delete_wc_api_keys(string $description, int $keep_key_id = 0, int $user_id = 0): int
    {
        if (!class_exists('WooCommerce')) {
            return 0;
        }
        global $wpdb;

        $table = $wpdb->prefix . 'woocommerce_api_keys';
        $sql   = "SELECT key_id FROM {$table} WHERE description = %s";
        $args  = [$description];

        if ($user_id > 0) {
            $sql   .= ' AND user_id = %d';
            $args[] = $user_id;
        }

        $deleted = 0;
        foreach ((array) $wpdb->get_col($wpdb->prepare($sql, $args)) as $key_id) {
            if ((int) $key_id === $keep_key_id) {
                continue;
            }
            $deleted += $wpdb->delete($table, ['key_id' => (int) $key_id], ['%d']) ? 1 : 0;
        }

        return $deleted;
    }
}

if (!function_exists('eaee_is_eafatura_webhook_url')) {
    /** Teslim adresi bu lisansın Eafatura alıcısı mı: https://(www.)eafatura.com/api/woocommerce/webhook/{lisans}[/…] */
    function eaee_is_eafatura_webhook_url(string $url, string $license_id): bool
    {
        if ($license_id === '' || !ctype_digit($license_id)) {
            return false;
        }
        $parts = wp_parse_url(trim($url));
        if (!is_array($parts)) {
            return false;
        }
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host !== 'eafatura.com' && $host !== 'www.eafatura.com') {
            return false;
        }
        $path = rtrim((string) ($parts['path'] ?? ''), '/');
        if (strpos($path, '/index.php/') === 0) {
            $path = substr($path, strlen('/index.php'));
        }
        $base = '/api/woocommerce/webhook/' . $license_id;

        return $path === $base || strpos($path, $base . '/') === 0;
    }
}

if (!function_exists('eaee_delete_eafatura_webhooks')) {
    /**
     * "Lisansı Kaldır": bu lisansın sitedeki Eafatura webhook'larını siler (otomatik fatura bu siteden artık tetiklenmez; Eafatura'daki kayıt
     * silinemese bile). Müşterinin kendi ve başka lisansın webhook'larına dokunmaz.
     */
    function eaee_delete_eafatura_webhooks(string $license_id): int
    {
        if (!class_exists('WC_Data_Store') || !function_exists('wc_get_webhook') || !ctype_digit($license_id)) {
            return 0;
        }
        try {
            $ids = \WC_Data_Store::load('webhook')->search_webhooks(['limit' => -1]);
        } catch (\Throwable $e) {
            return 0;
        }

        $deleted = 0;
        foreach ((array) $ids as $id) {
            try {
                $webhook = wc_get_webhook((int) $id);
                if (!$webhook || !eaee_is_eafatura_webhook_url((string) $webhook->get_delivery_url(), $license_id)) {
                    continue;
                }
                $webhook->delete(true);
                $deleted++;
            } catch (\Throwable $e) {
                continue;
            }
        }

        return $deleted;
    }
}

if (!function_exists('eaee_api_response_uncertain')) {
    function eaee_api_response_uncertain($res): bool
    {
        if (!is_array($res) || !empty($res['ok'])) {
            return false;
        }

        $code = (int) ($res['code'] ?? 0);

        return $code === 0 || $code >= 500;
    }
}

if (!function_exists('eaee_api_response_rejected')) {
    function eaee_api_response_rejected($res): bool
    {
        if (!is_array($res) || !empty($res['ok'])) {
            return false;
        }

        $code = (int) ($res['code'] ?? 0);

        return $code >= 200 && $code < 500;
    }
}
function eaee_get_shipping_settings(): array
{
    $default = [
        'eaee_yurtici_normal_saved'      => false,
        'eaee_yurtici_tahsilatli_saved'  => false,
        'eaee_mng_normal_saved'          => false,
        'eaee_mng_tahsilatli_saved'      => false,
        'eaee_aras_normal_saved'         => false,
        'eaee_aras_tahsilatli_saved'     => false,
    ];

    $customerData = get_transient('eaee_customer_data_cache');

    if (
        is_array($customerData) &&
        !empty($customerData['shipping_settings']) &&
        is_array($customerData['shipping_settings'])
    ) {
        return array_replace($default, $customerData['shipping_settings']);
    }

    foreach ($default as $key => &$value) {
        $value = (bool) get_option($key);
    }

    return $default;
}
