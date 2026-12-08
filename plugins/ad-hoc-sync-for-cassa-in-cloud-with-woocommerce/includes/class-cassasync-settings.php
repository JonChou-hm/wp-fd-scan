<?php

defined('ABSPATH') || exit;

/**
 * Accesso tipizzato alle opzioni del plugin.
 *
 * Opzioni: cassasync_options e cassasync_scheduler_settings. Un'estensione puo' leggere con all() anche le proprie
 * opzioni, dichiarandone i valori predefiniti con il filtro cassasync_option_defaults.
 */
class CassaSync_Settings
{
    const OPT_MAIN      = 'cassasync_options';
    const OPT_SCHEDULER = 'cassasync_scheduler_settings';

    private static $cache = [];

    public static function defaults(string $option): array
    {
        switch ($option) {
            case self::OPT_MAIN:
                $defaults = [
                    'all_cic_wc_articoli_presenti_wc_no_cic' => 1,
                    'all_cic_wc_articoli_terminati'          => 1,
                    'all_cic_wc_articoli_nuovi'              => 2,
                    'all_cic_wc_cic_api_key'                 => '',
                    'all_cic_wc_campo_sync'                  => 1,
                    'all_cic_wc_campo_sync_wc'               => 1,
                    'active_log'                             => 1,
                ];
                break;
            case self::OPT_SCHEDULER:
                $defaults = [
                    'active_cron'    => 0,
                    'frequency_cron' => 'eight_hours',
                ];
                break;
            default:
                $defaults = [];
        }

        return (array) apply_filters('cassasync_option_defaults', $defaults, $option);
    }

    public static function all(string $option = self::OPT_MAIN): array
    {
        if (!isset(self::$cache[$option])) {
            $stored = get_option($option, []);
            self::$cache[$option] = array_merge(self::defaults($option), is_array($stored) ? $stored : []);
        }

        return self::$cache[$option];
    }

    public static function get(string $key, $default = null, string $option = self::OPT_MAIN)
    {
        $all = self::all($option);

        return array_key_exists($key, $all) && $all[$key] !== '' ? $all[$key] : $default;
    }

    public static function int(string $key, int $default = 0, string $option = self::OPT_MAIN): int
    {
        return (int) self::get($key, $default, $option);
    }

    public static function flush(): void
    {
        self::$cache = [];
    }

    public static function api_key(): string
    {
        return trim((string) self::get('all_cic_wc_cic_api_key', ''));
    }

    /**
     * Campi di abbinamento (1 = EAN / SKU, 2 = ID interno / GTIN, 3 = ID WC).
     *
     * @return array{0:int,1:int} [campo CiC, campo WooCommerce]
     */
    public static function sync_fields(): array
    {
        return [
            max(1, self::int('all_cic_wc_campo_sync', 1)),
            max(1, self::int('all_cic_wc_campo_sync_wc', 1)),
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  Sanitizzazione (register_setting)                                  */
    /* ------------------------------------------------------------------ */

    public static function sanitize_main($input): array
    {
        $old = self::all(self::OPT_MAIN);
        // Le pagine rendono solo una parte dei campi: quelli assenti restano invariati.
        $in = is_array($input) ? $input : [];
        $out = $old;

        $enum = [
            'all_cic_wc_articoli_presenti_wc_no_cic' => [1, 2, 3],
            'all_cic_wc_articoli_terminati'          => [1, 2],
            'all_cic_wc_articoli_nuovi'              => [1, 2],
            'all_cic_wc_campo_sync'                  => [1, 2],
            'all_cic_wc_campo_sync_wc'               => [1, 2, 3],
            'active_log'                             => [0, 1],
        ];
        foreach ($enum as $key => $allowed) {
            if (isset($in[$key]) && in_array((int) $in[$key], $allowed, true)) $out[$key] = (int) $in[$key];
        }

        if (isset($in['all_cic_wc_cic_api_key'])) $out['all_cic_wc_cic_api_key'] = sanitize_text_field($in['all_cic_wc_cic_api_key']);

        // Selezioni gestite da CassaSync_Installer::apply_selection(): sono id di righe delle tabelle locali.
        foreach (['all_cic_cic_punti_vendita_key', 'all_cic_cic_modalita_vendita_key', 'all_cic_cic_modalita_vendita_base_key'] as $key) {
            if (array_key_exists($key, $in)) $out[$key] = absint($in[$key]);
        }

        // Le estensioni sanificano le proprie impostazioni.
        $out = (array) apply_filters('cassasync_sanitize_main', $out, $in, $old);

        self::flush();

        return $out;
    }

    public static function sanitize_scheduler($input): array
    {
        $old = self::all(self::OPT_SCHEDULER);
        $in = is_array($input) ? $input : [];
        $out = $old;

        if (isset($in['active_cron'])) $out['active_cron'] = (int) (bool) $in['active_cron'];
        if (isset($in['frequency_cron'])) $out['frequency_cron'] = sanitize_key($in['frequency_cron']);

        // La frequenza deve essere tra quelle consentite.
        $allowed = CassaSync_Features::allowed_frequencies();
        if (!isset($allowed[$out['frequency_cron']])) $out['frequency_cron'] = array_key_first($allowed);

        self::flush();

        return $out;
    }
}
