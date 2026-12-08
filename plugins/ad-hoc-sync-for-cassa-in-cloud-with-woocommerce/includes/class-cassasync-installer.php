<?php

defined('ABSPATH') || exit;

/**
 * Ciclo di vita del plugin: attivazione, aggiornamenti dello schema, disinstallazione.
 *
 * La disattivazione ferma solo le attivita' pianificate: opzioni e tabelle restano. La pulizia completa avviene in
 * uninstall.php, cioe' quando il plugin viene eliminato.
 */
class CassaSync_Installer
{
    const DB_VERSION = '1.0.0';

    /** Tabelle del plugin (senza il prefisso di WordPress). */
    const TABLES = ['cassasync_articolo_variante', 'cassasync_articolo', 'cassasync_reparto', 'cassasync_modalita_vendita', 'cassasync_punto_vendita'];

    public static function activate(): void
    {
        self::install_defaults();
        self::create_tables();
        update_option('cassasync_db_version', self::DB_VERSION);
        CassaSync_Cron::reschedule_maintenance();
    }

    public static function deactivate(): void
    {
        CassaSync_Cron::clear_all();
        delete_transient('cassasync_import_running');
        update_option('cassasync_import_in_progress', 0);
    }

    /** Aggiorna schema e opzioni quando cambia la versione, senza toccare i dati esistenti. */
    public static function maybe_upgrade(): void
    {
        if (get_option('cassasync_db_version') === self::DB_VERSION) return;

        self::activate();
    }

    private static function install_defaults(): void
    {
        add_option(CassaSync_Settings::OPT_MAIN, CassaSync_Settings::defaults(CassaSync_Settings::OPT_MAIN));
        add_option(CassaSync_Settings::OPT_SCHEDULER, CassaSync_Settings::defaults(CassaSync_Settings::OPT_SCHEDULER));

        add_option('cassasync_api_version', '1.0.0');
        add_option('cassasync_import_first_run', false);
        add_option('cassasync_import_start_time', time());
        add_option('cassasync_import_start_dt', gmdate('Y-m-d H:i:s'));

    }

    public static function create_tables(): void
    {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $p = $wpdb->prefix;

        // Gli indici su id_articolo / id_wp / id_variante servono alle ricerche fatte per ogni articolo
        // durante l'importazione e a ogni invio ordine.
        dbDelta([
            "CREATE TABLE {$p}cassasync_punto_vendita (
                id int NOT NULL AUTO_INCREMENT,
                nome varchar(255) NOT NULL,
                descrizione varchar(255) DEFAULT NULL,
                id_punto_vendita varchar(255) DEFAULT NULL,
                is_attivo tinyint(1) NOT NULL DEFAULT 0,
                is_cancellato tinyint(1) NOT NULL DEFAULT 0,
                PRIMARY KEY  (id)
            ) $charset;",
            "CREATE TABLE {$p}cassasync_modalita_vendita (
                id int NOT NULL AUTO_INCREMENT,
                nome varchar(255) NOT NULL,
                descrizione varchar(255) DEFAULT NULL,
                id_punto_vendita varchar(255) DEFAULT NULL,
                id_modalita_vendita varchar(255) DEFAULT NULL,
                is_attiva tinyint(1) NOT NULL DEFAULT 0,
                is_attiva_base tinyint(1) NOT NULL DEFAULT 0,
                is_cancellata tinyint(1) NOT NULL DEFAULT 0,
                PRIMARY KEY  (id)
            ) $charset;",
            "CREATE TABLE {$p}cassasync_articolo (
                id int NOT NULL AUTO_INCREMENT,
                nome varchar(255) NOT NULL,
                descrizione LONGTEXT DEFAULT NULL,
                id_punto_vendita varchar(255) DEFAULT NULL,
                id_articolo varchar(255) DEFAULT NULL,
                id_wp int DEFAULT NULL,
                ean varchar(255) DEFAULT NULL,
                categoria varchar(255) DEFAULT NULL,
                prezzo decimal(10,2) DEFAULT NULL,
                prezzo_scontato decimal(10,2) DEFAULT NULL,
                stock int DEFAULT NULL,
                is_cancellato tinyint(1) NOT NULL DEFAULT 0,
                PRIMARY KEY  (id),
                KEY id_articolo (id_articolo(64)),
                KEY id_wp (id_wp)
            ) $charset;",
            "CREATE TABLE {$p}cassasync_articolo_variante (
                id int NOT NULL AUTO_INCREMENT,
                id_articolo int NOT NULL,
                nome varchar(255) NOT NULL,
                descrizione LONGTEXT DEFAULT NULL,
                id_variante varchar(255) DEFAULT NULL,
                id_wp int DEFAULT NULL,
                ean varchar(255) DEFAULT NULL,
                attributi LONGTEXT DEFAULT NULL,
                prezzo decimal(10,2) DEFAULT NULL,
                prezzo_scontato decimal(10,2) DEFAULT NULL,
                stock int DEFAULT NULL,
                is_cancellato tinyint(1) NOT NULL DEFAULT 0,
                PRIMARY KEY  (id),
                KEY id_articolo (id_articolo),
                KEY id_variante (id_variante(64)),
                KEY id_wp (id_wp)
            ) $charset;",
            "CREATE TABLE {$p}cassasync_reparto (
                id int NOT NULL AUTO_INCREMENT,
                nome varchar(255) NOT NULL,
                descrizione varchar(255) DEFAULT NULL,
                tipo varchar(255) DEFAULT NULL,
                id_punto_vendita varchar(255) DEFAULT NULL,
                id_reparto varchar(255) DEFAULT NULL,
                is_attivo tinyint(1) NOT NULL DEFAULT 0,
                is_cancellato tinyint(1) NOT NULL DEFAULT 0,
                PRIMARY KEY  (id)
            ) $charset;",
        ]);
    }

    /**
     * Riflette sulle tabelle locali le scelte fatte nel form (punto vendita, modalita' di vendita, reparto).
     * Le scelte sono id di riga, quindi vanno sempre passate da prepare().
     */
    public static function apply_selection($old_value, $value): void
    {
        global $wpdb;
        $p = $wpdb->prefix;
        $value = is_array($value) ? $value : [];

        $wpdb->query("UPDATE {$p}cassasync_punto_vendita SET is_attivo = 0");
        $wpdb->query("UPDATE {$p}cassasync_modalita_vendita SET is_attiva = 0, is_attiva_base = 0");
        $wpdb->query("UPDATE {$p}cassasync_reparto SET is_attivo = 0");

        $map = [
            'all_cic_cic_punti_vendita_key'          => ['cassasync_punto_vendita', 'is_attivo'],
            'all_cic_cic_modalita_vendita_key'       => ['cassasync_modalita_vendita', 'is_attiva'],
            'all_cic_cic_modalita_vendita_base_key'  => ['cassasync_modalita_vendita', 'is_attiva_base'],
            'all_cic_cic_reparto_spedizione_key'     => ['cassasync_reparto', 'is_attivo'],
        ];
        foreach ($map as $key => [$table, $column]) {
            $id = isset($value[$key]) ? absint($value[$key]) : 0;
            if ($id) $wpdb->query($wpdb->prepare("UPDATE {$p}{$table} SET {$column} = 1 WHERE id = %d", $id));
        }

        $old_key = is_array($old_value) ? ($old_value['all_cic_wc_cic_api_key'] ?? '') : '';
        $new_key = $value['all_cic_wc_cic_api_key'] ?? '';
        if ($new_key !== '' && $old_key !== $new_key) self::on_api_key_changed($new_key);
    }

    private static function on_api_key_changed(string $key): void
    {
        delete_transient('cassasync_cic_token');

        $api = new CassaSync_Cic_Api($GLOBALS['wpdb']);
        $api->getSalesPoints();
        $api->getSalesModes();
        $api->syncDepartments();

        if (!(int) get_option('cassasync_import_first_run')) do_action('cassasync_import_started', $api);
    }

    /** Rimuove ogni traccia del plugin. Chiamata solo da uninstall.php. */
    public static function uninstall(): void
    {
        global $wpdb;

        CassaSync_Cron::clear_all();

        $like = static function (string $prefix) use ($wpdb): string {
            return $wpdb->esc_like($prefix) . '%';
        };
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s", $like('cassasync_'), $like('_transient_cassasync_'), $like('_transient_timeout_cassasync_'))); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- disinstallazione
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $like('cassasync_'))); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- disinstallazione

        // Firma delle immagini importate, salvata sui prodotti.
        delete_post_meta_by_key('cassasync_images');

        foreach (self::TABLES as $table) {
            $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}{$table}"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- disinstallazione, nomi fissi del plugin
        }

        $dir = CassaSync_Storage::base();
        if (is_dir($dir)) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($it as $file) $file->isDir() ? CassaSync_Storage::remove_dir($file->getPathname()) : wp_delete_file($file->getPathname());
            CassaSync_Storage::remove_dir($dir);
        }
    }
}
