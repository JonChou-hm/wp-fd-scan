<?php
defined('ABSPATH') || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- vista inclusa dentro un metodo: le variabili sono locali, non globali.

global $wpdb;
$p = $wpdb->prefix;

$rows_to_options = static function (array $rows, string $label_col = 'nome'): array {
    $out = [];
    foreach ($rows as $row) $out[$row->id] = $row->{$label_col};

    return $out;
};
$active_id = static function (array $rows, string $flag): int {
    foreach ($rows as $row) {
        if (!empty($row->{$flag})) return (int) $row->id;
    }

    return 0;
};

$sales_points = $wpdb->get_results("SELECT * FROM {$p}cassasync_punto_vendita WHERE is_cancellato = 0 ORDER BY nome ASC");
$modes = $wpdb->get_results("SELECT * FROM {$p}cassasync_modalita_vendita WHERE is_cancellata = 0 ORDER BY nome ASC");
$departments = $wpdb->get_results("SELECT * FROM {$p}cassasync_reparto WHERE is_cancellato = 0 ORDER BY nome ASC");
$has_key = CassaSync_Settings::api_key() !== '';

?>
<form action="options.php" method="post" class="cassasync-form">
    <?php settings_fields('cassasync_options'); ?>

    <section class="cassasync-card">
        <div class="cassasync-card-head">
            <div>
                <h2><?php esc_html_e('Collegamento a Cassa in Cloud', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></h2>
                <p class="cassasync-muted"><?php esc_html_e('Con quale account e da quale negozio leggere i dati.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></p>
            </div>
            <button type="button" class="cassasync-btn cassasync-btn-ghost" id="cassasync_refresh_registry" <?php disabled(!$has_key); ?>>↻ <?php esc_html_e('Ricarica negozi, listini e reparti', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></button>
        </div>

        <?php
        CassaSync_Admin::setting('all_cic_wc_cic_api_key');
        CassaSync_Admin::setting('all_cic_cic_punti_vendita_key', [
            'options' => [0 => __('Nessuno', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce')] + $rows_to_options($sales_points), 'value' => $active_id($sales_points, 'is_attivo'),
        ]);
        ?>
    </section>

    <section class="cassasync-card">
        <div class="cassasync-card-head">
            <div>
                <h2><?php esc_html_e('Prezzi e riconoscimento dei prodotti', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></h2>
                <p class="cassasync-muted"><?php esc_html_e('Quale prezzo mostrare e come capire che un prodotto del sito è lo stesso della cassa.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></p>
            </div>
        </div>
        <?php
        CassaSync_Admin::setting('all_cic_cic_modalita_vendita_base_key', [
            'options' => [0 => __('Prezzo standard (senza listino)', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce')] + $rows_to_options($modes), 'value' => $active_id($modes, 'is_attiva_base'),
        ]);
        CassaSync_Admin::setting('all_cic_cic_modalita_vendita_key', [
            'options' => [0 => __('Nessuna offerta', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce')] + $rows_to_options($modes), 'value' => $active_id($modes, 'is_attiva'),
        ]);
        CassaSync_Admin::setting('all_cic_wc_campo_sync_wc');
        CassaSync_Admin::setting('all_cic_wc_campo_sync');
        ?>
    </section>

    <section class="cassasync-card">
        <div class="cassasync-card-head">
            <div>
                <h2><?php esc_html_e('Cosa fare con i prodotti', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></h2>
                <p class="cassasync-muted"><?php esc_html_e('Le regole da seguire quando il sito e la cassa non coincidono.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></p>
            </div>
        </div>
        <?php
        CassaSync_Admin::setting('all_cic_wc_articoli_presenti_wc_no_cic');
        CassaSync_Admin::setting('all_cic_wc_articoli_terminati');
        CassaSync_Admin::setting('all_cic_wc_articoli_nuovi');
        CassaSync_Admin::setting('active_log');
        ?>
    </section>

    <?php
    // Punto di aggancio per le impostazioni di un'estensione.
    do_action('cassasync_settings_sections');
    ?>

    <?php submit_button(__('Salva impostazioni', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 'primary cassasync-btn cassasync-btn-primary'); ?>
</form>
