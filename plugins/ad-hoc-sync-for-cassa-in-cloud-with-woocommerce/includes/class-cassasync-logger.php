<?php

defined('ABSPATH') || exit;

/**
 * Logger a file, un file per minuto di esecuzione come nelle versioni precedenti
 * (canale / YYYYMMDD / HHmm.log) cosi' la pagina "Stato" resta compatibile.
 *
 * Canali di questo plugin: importazione e debug. Un'estensione puo' aggiungerne con il filtro cassasync_log_channels
 * (e decidere se sono attivi con cassasync_log_enabled), poi scriverci con log().
 */
class CassaSync_Logger
{
    const CHANNEL_IMPORT = 'logs';
    const CHANNEL_DEBUG  = 'debug';

    private static $enabled = [];

    private static $run_id = [];

    /** @return array<string,string> canale => etichetta */
    public static function channels(): array
    {
        return (array) apply_filters('cassasync_log_channels', [
            self::CHANNEL_IMPORT => __('Importazione', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
            self::CHANNEL_DEBUG  => __('Debug', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
        ]);
    }

    public static function is_enabled(string $channel): bool
    {
        if (!isset(self::$enabled[$channel])) {
            if ($channel === self::CHANNEL_DEBUG) {
                $on = true;
            } elseif ($channel === self::CHANNEL_IMPORT) {
                $opts = get_option(CassaSync_Settings::OPT_MAIN, []);
                $on = !isset($opts['active_log']) || (int) $opts['active_log'] === 1;
            } else {
                $on = isset(self::channels()[$channel]) && (bool) apply_filters('cassasync_log_enabled', true, $channel);
            }
            self::$enabled[$channel] = $on;
        }

        return self::$enabled[$channel];
    }

    public static function start_run(string $channel): int
    {
        return self::$run_id[$channel] = time();
    }

    public static function import(string $message): void
    {
        self::log(self::CHANNEL_IMPORT, $message);
    }

    public static function debug(string $message): void
    {
        self::log(self::CHANNEL_DEBUG, $message);
    }

    public static function file_path(string $channel, ?string $day = null, ?string $hm = null): string
    {
        $day = $day ?: gmdate('Ymd');
        $hm  = $hm ?: gmdate('Hi');

        return CassaSync_Storage::dir($channel . '/' . $day) . '/' . $hm . '.log';
    }

    /** Scrive una riga sul canale indicato, se il canale esiste ed e' attivo. */
    public static function log(string $channel, string $message): void
    {
        if (!self::is_enabled($channel)) return;

        // Gli errori di importazione e debug alimentano lo stato di salute.
        if (in_array($channel, [self::CHANNEL_IMPORT, self::CHANNEL_DEBUG], true) && CassaSync_Health::looks_like_error($message)) CassaSync_Health::record_error($channel, $message);

        $line = (self::$run_id[$channel] ?? '') . ' - ' . wp_date('d/m/Y H:i:s') . ' - ' . $message . "\n";
        @file_put_contents(self::file_path($channel), $line, FILE_APPEND | LOCK_EX); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.NoSilencedErrors.Discouraged -- una riga per volta in append: WP_Filesystem non lo permette e su alcuni hosting chiede le credenziali FTP; un log non scritto non deve interrompere l'importazione
    }

    /**
     * Cancella i log piu' vecchi di $days giorni.
     */
    public static function purge(int $days = 14): int
    {
        $removed = 0;
        $limit = gmdate('Ymd', time() - $days * DAY_IN_SECONDS);

        foreach (array_keys(self::channels()) as $channel) {
            $root = CassaSync_Storage::dir($channel);
            foreach (glob($root . '/*', GLOB_ONLYDIR) ?: [] as $dayDir) {
                if (basename($dayDir) >= $limit) continue;
                foreach (glob($dayDir . '/*') ?: [] as $file) {
                    wp_delete_file($file);
                    if (!file_exists($file)) $removed++;
                }
                CassaSync_Storage::remove_dir($dayDir);
            }
        }

        return $removed;
    }
}
