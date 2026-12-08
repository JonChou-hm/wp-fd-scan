<?php

defined('ABSPATH') || exit;

/**
 * Cache JSON su file (prodotti e giacenze scaricati da CiC).
 */
class CassaSync_Cache
{
    const IMPORT_CATALOG  = 'import_catalog';
    const IMPORT_STOCKS   = 'import_stocks';

    public static function path(string $key): string
    {
        return CassaSync_Storage::dir('cache') . '/' . $key . '.json';
    }

    /**
     * @return array|null null se assente, scaduta o corrotta
     */
    public static function get(string $key, int $ttl)
    {
        $file = self::path($key);
        if (!is_readable($file)) return null;

        $raw = json_decode((string) file_get_contents($file)); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- file locale nella cartella dati del plugin
        if (!$raw || !isset($raw->cache_time, $raw->data) || $raw->cache_time + $ttl < time()) return null;

        return is_array($raw->data) ? $raw->data : (array) $raw->data;
    }

    public static function set(string $key, $data): void
    {
        file_put_contents(self::path($key), wp_json_encode(['cache_time' => time(), 'data' => $data]), LOCK_EX); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- cache locale nella cartella dati del plugin (WP_Filesystem su alcuni hosting chiede le credenziali FTP)
    }

    public static function clear(string $key): void
    {
        $file = self::path($key);
        if (file_exists($file)) wp_delete_file($file);
    }

    /** Svuota tutta la cartella della cache (anche i file messi da un'estensione con set()). */
    public static function clear_all(): void
    {
        foreach (glob(CassaSync_Storage::dir('cache') . '/*.json') ?: [] as $file) {
            wp_delete_file($file);
        }
    }
}
