<?php

defined('ABSPATH') || exit;

/**
 * Cartella dati del plugin (log, cache, export).
 *
 * Vive in wp-content/uploads/cassasync ed e' protetta da accessi diretti (.htaccess e index.php).
 */
class CassaSync_Storage
{
    private static $base = null;

    /** Elimina una cartella vuota (WP_Filesystem richiederebbe credenziali FTP su alcuni hosting). */
    public static function remove_dir(string $dir): void
    {
        @rmdir($dir); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.PHP.NoSilencedErrors.Discouraged -- cartella vuota del plugin: se non si puo' rimuovere non e' un errore
    }

    public static function base(): string
    {
        if (self::$base === null) {
            $upload = wp_upload_dir(null, false);
            self::$base = trailingslashit($upload['basedir']) . 'cassasync';
        }

        return self::$base;
    }

    public static function dir(string $sub = ''): string
    {
        $path = $sub === '' ? self::base() : self::base() . '/' . trim($sub, '/');
        self::ensure($path);

        return $path;
    }

    private static function ensure(string $path): void
    {
        if (is_dir($path)) return;

        wp_mkdir_p($path);

        $base = self::base();
        if (!file_exists($base . '/.htaccess')) {
            @file_put_contents($base . '/.htaccess', "Require all denied\nDeny from all\n"); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.NoSilencedErrors.Discouraged -- protezione della cartella dati; se non si puo' scrivere resta index.php
        }
        if (!file_exists($base . '/index.php')) {
            @file_put_contents($base . '/index.php', "<?php\n// Silence is golden.\n"); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.NoSilencedErrors.Discouraged -- file vuoto contro l'elenco del contenuto della cartella
        }
    }
}
