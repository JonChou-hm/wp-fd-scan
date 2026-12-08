<?php
/**
 * Plugin settings management, stored as WordPress options.
 */

defined('ABSPATH') || exit;

class LFLISTER_Settings
{
    /**
     * Default option values.
     */
    const DEFAULTS = [
        'listing_mode'        => 'S',
        'site_id'             => 0,
        'token'               => '',
        'sandbox_token'       => '',
        'dev_id'              => '',
        'app_id'              => '',
        'cert_id'             => '',
        'sandbox_dev_id'      => '',
        'sandbox_app_id'      => '',
        'sandbox_cert_id'     => '',
        'ru_name'             => '',
        'sandbox_ru_name'     => '',
        // Pricing
        'default_currency'    => 'USD',
        'price_markup_type'   => 'none',
        'price_markup_value'  => '0',
        'price_rounding'      => 'none',
        // Sync
        'sync_interval'       => 'disabled',
        'sync_inventory'      => 'Y',
        'sync_orders_cron'    => 'Y',
        'orders_import_days'  => '30',
        // Default 'end': an eBay listing costs money, and an out-of-stock
        // product has no business being online. 'zero_qty' is still accepted
        // but is routed to EndItem (see LFLISTER_Sync::check_low_stock).
        'oos_action'          => 'end',
        'low_stock_threshold' => '0',
        // Retention of the template trash, in days. '0' = never purge, for
        // the merchant who wants to empty the trash by hand.
        'template_trash_days' => '30',
        'ebay_postal_code'    => '',
        // v2 sync settings (Settings > Sync card: Cadence, Direction,
        // Conflict resolution, Retry policy). They must be in DEFAULTS:
        // save_from_post() only keeps the keys listed here.
        'cadence'             => 'disabled',
        'direction'           => 'bidirectional',
        'conflict'            => 'manual',
        'retry_attempts'      => '3',
        'retry_backoff'       => '30',
        'legacy_fallback'     => 'N',
        // Listed for the same reason: the allow list of save_from_post() is
        // DEFAULTS.
        'debug_log_level'     => 'events',
        // v2 personalization settings (Settings > Personalization card).
        'density'             => 'comfortable',
        'show_badge_counts'   => 'Y',
        'digest_cadence'      => 'weekly',
        // AI
        // Import
        'import_default_category_id' => '0',
        'import_default_status'      => 'draft',
        'import_images'              => 'Y',
        'import_only_unique'         => 'Y',
        'import_use_ebay_sku'        => 'N',
        'import_batch_size'          => '50',
        // Storefront links to eBay (LFLISTER_Frontend). 'on' applies when the
        // option was never written, so an existing install keeps its badge;
        // a fresh install writes both off at activation (LFLISTER_DB::activate).
        'frontend_badge'             => 'on',
        'frontend_buy_button'        => 'off',
    ];

    /**
     * Get a setting value.
     */
    public static function get(string $key, $default = null)
    {
        $fallback = $default ?? (self::DEFAULTS[$key] ?? '');
        return get_option('lflister_' . $key, $fallback);
    }

    /**
     * Update a setting.
     */
    public static function set(string $key, $value): bool
    {
        return update_option('lflister_' . $key, $value);
    }

    /**
     * Get all settings as array.
     */
    public static function all(): array
    {
        $result = [];
        foreach (self::DEFAULTS as $key => $default) {
            $result[$key] = self::get($key);
        }
        return $result;
    }

    /**
     * v2 form field name -> v2 option name. Bridges the legacy
     * `?page=lflister-settings&lflister_action=save_settings` POST handler to the
     * options the v2 sync form reads back, because the form
     * name (`retry_attempts`) differs from the option key
     * (`lflister_sync_retry_attempts`).
     */
    const V2_BRIDGE = [
        'cadence'        => 'lflister_sync_interval',
        'direction'      => 'lflister_sync_direction',
        'conflict'       => 'lflister_sync_conflict',
        'retry_attempts' => 'lflister_sync_retry_attempts',
        'retry_backoff'  => 'lflister_sync_retry_backoff',
        // ApiClient::debugLogLevel() reads the `lflister_debug_log_level` option,
        // so the legacy screen must write under that name.
        'debug_log_level' => 'lflister_debug_log_level',
    ];

    /**
     * WRITE-ONLY settings.
     *
     * These values are secrets: an API key can spend on the merchant's
     * account, an eBay token can act on their shop. The form never prints them
     * back in the `value=` of a field, because `type="password"` only hides a
     * value from the eye: it stays in the page source, the DOM, the browser
     * cache and any session recording.
     *
     * Two consequences, both handled here:
     *
     * 1. The POST arrives with an EMPTY string while the secret exists in the
     *    database. An empty value on those keys is ignored, so "Save Settings"
     *    does not erase the stored secret.
     * 2. Clearing the field does not delete a secret. Deletion is explicit:
     *    the "Remove key" button posts `lflister_remove_secret=<key>`, the only
     *    path that resets the value.
     */
    const SECRET_KEYS = [
        'token',
        'sandbox_token',
        'dev_id',
        'app_id',
        'cert_id',
        'sandbox_dev_id',
        'sandbox_app_id',
        'sandbox_cert_id',
    ];

    /** Whether a setting holds a write-only secret. */
    public static function is_secret(string $key): bool
    {
        return in_array($key, self::SECRET_KEYS, true);
    }

    /**
     * The closed list of the eBay sites served. Mirrors the keys of
     * LFLISTER_Categories::get_marketplace_id().
     *
     * @return int[]
     */
    public static function valid_site_ids(): array
    {
        return [0, 2, 3, 15, 16, 23, 71, 77, 100, 101, 123, 146, 186, 193,
                201, 203, 205, 207, 210, 211, 212, 216];
    }

    /**
     * The sync cadences that own a WP-Cron schedule, keyed by the value stored
     * in `lflister_sync_interval`. The schedules are declared by
     * LFLISTER_Plugin::add_cron_intervals().
     */
    const SYNC_INTERVAL_SCHEDULES = [
        '30min' => 'lflister_30min',
        '1h'    => 'lflister_1h',
        '2h'    => 'lflister_2h',
        '4h'    => 'lflister_4h',
        '6h'    => 'lflister_6h',
        '12h'   => 'lflister_12h',
        'daily' => 'lflister_daily',
    ];

    /**
     * Other spellings of the same cadences. `15m` is what the v2 Settings page
     * and the REST sync patch store, and it has always run on `lflister_30min`;
     * `hourly` and `twicedaily` are what the setup wizard posts.
     */
    const SYNC_INTERVAL_ALIASES = [
        '15m'        => '30min',
        'hourly'     => '1h',
        'twicedaily' => '12h',
    ];

    /**
     * A stored cadence in the vocabulary of the Settings page, or 'disabled'
     * when it names no schedule at all.
     */
    public static function canonical_sync_interval($interval): string
    {
        $value = sanitize_key((string) $interval);
        $value = self::SYNC_INTERVAL_ALIASES[$value] ?? $value;
        return isset(self::SYNC_INTERVAL_SCHEDULES[$value]) ? $value : 'disabled';
    }

    /**
     * The single place a stored cadence becomes a WP-Cron schedule name.
     * Empty when the sync is disabled or the value names nothing.
     *
     * Concatenating 'lflister_' . $interval is not enough: for `15m` it names
     * `lflister_15m`, a schedule that does not exist, and wp_schedule_event()
     * refuses it, so a lost sync event would never be recreated.
     */
    public static function cron_schedule_for_interval($interval): string
    {
        return self::SYNC_INTERVAL_SCHEDULES[self::canonical_sync_interval($interval)] ?? '';
    }

    /**
     * Translated label of a stored sync cadence, aliases included.
     */
    public static function sync_interval_label($interval): string
    {
        $labels = [
            'disabled' => __('Disabled', 'lafactory-lister-for-ebay'),
            '30min'    => __('Every 30 minutes', 'lafactory-lister-for-ebay'),
            '1h'       => __('Every hour', 'lafactory-lister-for-ebay'),
            '2h'       => __('Every 2 hours', 'lafactory-lister-for-ebay'),
            '4h'       => __('Every 4 hours', 'lafactory-lister-for-ebay'),
            '6h'       => __('Every 6 hours', 'lafactory-lister-for-ebay'),
            '12h'      => __('Every 12 hours', 'lafactory-lister-for-ebay'),
            'daily'    => __('Once a day', 'lafactory-lister-for-ebay'),
        ];
        return $labels[self::canonical_sync_interval($interval)];
    }

    /**
     * Sanitises a setting value according to its kind. A non numeric value
     * does not belong in a numeric field.
     *
     * @param  string $key
     * @param  string $value
     * @return string
     */
    public static function sanitize_value(string $key, string $value): string
    {
        $raw = trim($value);

        if ($key === 'site_id') {
            if ($raw === '' || !preg_match('/^\d+$/', $raw)
                || !in_array((int) $raw, self::valid_site_ids(), true)
            ) {
                return '0'; // fallback: eBay US
            }
            return (string) (int) $raw;
        }

        static $int_keys = [
            'orders_import_days', 'low_stock_threshold', 'template_trash_days',
            'retry_attempts', 'retry_backoff',
        ];
        if (in_array($key, $int_keys, true)) {
            return ($raw === '' || preg_match('/^\d+$/', $raw)) ? $raw : (string) (int) $raw;
        }

        if ($key === 'price_markup_value') {
            return ($raw === '' || preg_match('/^-?\d+(\.\d+)?$/', $raw)) ? $raw : (string) (float) $raw;
        }

        // Allow list. `full` copies buyer names and addresses into a log file,
        // so a value forged in the POST must not be able to enable it, nor to
        // store an unknown value that debugLogLevel() would have to interpret.
        if ($key === 'debug_log_level') {
            return in_array($raw, ['off', 'events', 'full'], true) ? $raw : 'events';
        }

        // The storefront switches are read as 'on' or anything else.
        if ($key === 'frontend_badge' || $key === 'frontend_buy_button') {
            return $raw === 'on' ? 'on' : 'off';
        }

        // A cadence is stored in the vocabulary that has a schedule.
        if ($key === 'sync_interval' || $key === 'cadence') {
            return self::canonical_sync_interval($raw);
        }


        return $value;
    }

    /**
     * Every request key save_from_post() reads, so the form handler passes
     * these and nothing else from the request.
     *
     * @return string[]
     */
    public static function posted_keys(): array
    {
        return array_values(array_unique(array_merge(
            array_keys(self::DEFAULTS),
            array_keys(self::V2_BRIDGE),
            ['lflister_remove_secret', 'sync_interval', 'cadence']
        )));
    }

    /**
     * Save settings from POST data (admin form).
     */
    public static function save_from_post(array $data): void
    {
        $allowed = array_keys(self::DEFAULTS);
        foreach ($allowed as $key) {
            if (!isset($data[$key])) {
                continue;
            }
            $value = sanitize_text_field($data[$key]);
            // A write-only field left empty means "I am not touching it".
            // The secret already stored survives the save.
            if ($value === '' && self::is_secret($key)) {
                continue;
            }
            // A numeric setting does not accept text, and sanitize_text_field()
            // lets any word through.
            $value = self::sanitize_value($key, $value);
            self::set($key, $value);
        }

        // EXPLICIT deletion of a secret. It runs after the loop so that the
        // named intent wins, even if the same POST carried a value for that
        // field.
        $remove = sanitize_key((string) ($data['lflister_remove_secret'] ?? ''));
        if ($remove !== '' && self::is_secret($remove)) {
            self::set($remove, '');
        }

        // v2 bridge: also persist v2 sync fields to their prefixed option
        // names, so a classic form POST without JS still lands, with the
        // same clamping as the v2 sync writer.
        foreach (self::V2_BRIDGE as $form_key => $option_name) {
            if (!isset($data[$form_key])) continue;
            $val = $data[$form_key];
            if ($form_key === 'retry_attempts') {
                $val = max(0, min(10, (int) $val));
            } elseif ($form_key === 'retry_backoff') {
                $val = max(1, min(3600, (int) $val));
            } else {
                // Bridged fields go through the same allow list as the loop
                // above, so a forged POST cannot store a value outside the
                // permitted ones.
                $val = self::sanitize_value($form_key, sanitize_key((string) $val));
            }
            update_option($option_name, $val, false);
        }

        // Only reschedule if the POST really carried a cadence. The Settings
        // form is split by tab, and saving a tab without `sync_interval` must
        // not clear the sync cron: rescheduling restarts the countdown, so a
        // merchant who saves several times a day on a daily cadence would never
        // synchronise.
        $posted_interval = $data['sync_interval'] ?? ($data['cadence'] ?? null);
        if ($posted_interval === null) return;

        $schedule = self::cron_schedule_for_interval($posted_interval);
        wp_clear_scheduled_hook('lflister_cron_sync');
        if ($schedule === '') return;

        wp_schedule_event(time(), $schedule, 'lflister_cron_sync');
    }

    /**
     * Check if we have a valid token.
     */
    public static function has_token(): bool
    {
        $account = LFLISTER_OAuth::get_default_account();
        if ($account && !empty($account['access_token'])) {
            return true;
        }
        $sandbox = LFLISTER_Plugin::is_sandbox();
        $token = self::get($sandbox ? 'sandbox_token' : 'token');
        return !empty($token);
    }

    /**
     * Get eBay site list from DB.
     */
    public static function get_sites(): array
    {
        global $wpdb;
        return $wpdb->get_results(
            "SELECT site_id, site FROM {$wpdb->prefix}lflister_sites ORDER BY site",
            ARRAY_A
        ) ?: [];
    }

    /**
     * Get currency for a site.
     */
    public static function site_currency(int $site_id): string
    {
        $map = LFLISTER_SITE_CURRENCIES;
        return $map[$site_id] ?? 'USD';
    }

    /**
     * Supported currencies list.
     */
    public static function currencies(): array
    {
        return ['USD','EUR','GBP','CAD','AUD','CHF','CNY','JPY','HKD','SGD',
                'NZD','MXN','BRL','INR','PLN','SEK','NOK','DKK','CZK','TRY',
                'ZAR','MYR','PHP','IDR','THB','TWD','AED','SAR','ILS'];
    }
}
