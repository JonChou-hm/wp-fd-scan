<?php

/**
 * Fired when the plugin is uninstalled.
 *
 * @package Nestero\Fakturownia
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Uprawnień nie sprawdzamy tutaj: WordPress uruchamia ten plik wyłącznie z
// `delete_plugins()` / `uninstall_plugin()`, które same wymagają `delete_plugins`.
// Dodatkowy `current_user_can()` blokował deinstalację z WP-CLI, gdzie nie ma
// zalogowanego użytkownika — `wp plugin uninstall` kończył się sukcesem, nie
// usuwając niczego.

$nestero_fakt_settings = get_option('nestero_fakt_settings', []);

// Powiązania faktur i logi zostają, dopóki właściciel sklepu sam nie zaznaczy
// ich usunięcia (Ustawienia → Zaawansowane). Tabela `nestero_fakt_invoices` to
// często jedyne miejsce, w którym sklep pamięta, do którego zamówienia
// wystawiono dany dokument — odinstalowanie wtyczki nie może tego kasować
// mimochodem. Konfiguracja i token znikają zawsze.
$nestero_fakt_delete_data = is_array($nestero_fakt_settings)
    && !empty($nestero_fakt_settings['advanced']['delete_data_on_uninstall']);

global $wpdb;

if ($nestero_fakt_delete_data) {
    require_once __DIR__ . '/src/Database/Schema.php';

    Nestero\Fakturownia\Database\Schema::uninstall();

    // Techniczne meta wtyczki: identyfikator klienta w Fakturowni, znacznik
    // wysyłki maila, wyłączenie maila dla zamówienia oraz pola PKWiU/GTU/jednostki
    // produktów. NIP-u i prośby o fakturę NIE kasujemy — to dane zamówienia,
    // które WooCommerce pokazuje dalej, a klucz `_billing_nip` bywa wspólny z
    // innymi wtyczkami.
    $nestero_fakt_meta_keys = [
        '_nestero_fakt_client_id',
        '_nestero_fakt_no_email',
        '_fakturownia_email_sent_at',
        '_nestero_fakt_pkwiu',
        '_nestero_fakt_gtu_code',
        '_nestero_fakt_quantity_unit',
        '_nestero_fakt_skip_legacy_oid',
    ];
    $nestero_fakt_placeholders = implode(',', array_fill(0, count($nestero_fakt_meta_keys), '%s'));

    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->postmeta} WHERE meta_key IN ($nestero_fakt_placeholders)", $nestero_fakt_meta_keys));
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->usermeta} WHERE meta_key IN ($nestero_fakt_placeholders)", $nestero_fakt_meta_keys));

    $nestero_fakt_orders_meta = $wpdb->prefix . 'wc_orders_meta';

    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($nestero_fakt_orders_meta))) === $nestero_fakt_orders_meta) {
        $wpdb->query($wpdb->prepare("DELETE FROM %i WHERE meta_key IN ($nestero_fakt_placeholders)", array_merge([$nestero_fakt_orders_meta], $nestero_fakt_meta_keys)));
    }
    // phpcs:enable
}

// Katalog zapasowy na tymczasowe PDF-y (gdy katalog tymczasowy serwera leży
// w katalogu strony). Pliki kasujemy po wysyłce, zostają tylko zabezpieczenia.
$nestero_fakt_uploads = wp_upload_dir(null, false);
$nestero_fakt_tmp_dir = trailingslashit((string) $nestero_fakt_uploads['basedir']) . 'nestero-fakt-tmp';

if (is_dir($nestero_fakt_tmp_dir)) {
    // Podkatalogi na pojedyncze PDF-y zostają po nieudanej wysyłce — kasujemy
    // je razem z plikami, żeby faktury nie leżały w uploads po odinstalowaniu.
    foreach ((array) glob($nestero_fakt_tmp_dir . '/nestero-fakt-*', GLOB_ONLYDIR) as $nestero_fakt_pdf_dir) {
        foreach ((array) glob($nestero_fakt_pdf_dir . '/*') as $nestero_fakt_pdf) {
            wp_delete_file($nestero_fakt_pdf);
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- directory created by the plugin.
        rmdir($nestero_fakt_pdf_dir);
    }

    foreach (['index.php', '.htaccess'] as $nestero_fakt_guard) {
        wp_delete_file($nestero_fakt_tmp_dir . '/' . $nestero_fakt_guard);
    }

    $nestero_fakt_left = scandir($nestero_fakt_tmp_dir);

    if (is_array($nestero_fakt_left) && count(array_diff($nestero_fakt_left, ['.', '..'])) === 0) {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- empty directory created by the plugin.
        rmdir($nestero_fakt_tmp_dir);
    }
}

// Zadania w tle: dezaktywacja powinna je już anulować, ale deinstalacja nie
// może zakładać, że poprzedziła ją dezaktywacja tej wersji wtyczki.
if (function_exists('as_unschedule_all_actions')) {
    as_unschedule_all_actions('', [], 'nestero_fakt');
}

$nestero_fakt_option_names = [
    'nestero_fakt_settings',
    'nestero_fakt_credentials',
    'nestero_fakt_webhook_secret',
    'nestero_fakt_db_version',
    'nestero_fakt_activation_date',
    'nestero_fakt_wizard_completed',
    'nestero_fakt_connection_failures',
    'nestero_fakt_native_integration_ack',
    'nestero_fakt_token_unreadable',
    'nestero_fakt_connected_site',
];

foreach ($nestero_fakt_option_names as $nestero_fakt_option_name) {
    delete_option($nestero_fakt_option_name);
    delete_site_option($nestero_fakt_option_name);
}

// Blokady wystawiania i transienty żyją pod generowanymi nazwami, więc nie da
// się ich wyliczyć z góry. Zostawione po sobie i tak wygasają, ale nie ma
// powodu, żeby zaśmiecały tabelę opcji po odinstalowaniu.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
        $wpdb->esc_like('nestero_fakt_lock_') . '%',
        $wpdb->esc_like('_transient_nestero_fakt_') . '%',
        $wpdb->esc_like('_transient_timeout_nestero_fakt_') . '%'
    )
);
