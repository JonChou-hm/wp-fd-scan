<?php
/** Procedura guidata: collegamento, punto vendita e prezzi, comportamento, anteprima e prima importazione. */
defined('ABSPATH') || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- vista inclusa dentro un metodo: le variabili sono locali, non globali.

global $wpdb;
$p = $wpdb->prefix;

$has_key = CassaSync_Settings::api_key() !== '';
$pv = CassaSync_Importer::active_sales_point();
$step = !$has_key ? 1 : (!$pv ? 2 : 3);
$titles = [
    1 => __('Collega Cassa in Cloud', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
    2 => __('Negozio e prezzi', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
    3 => __('Regole di importazione', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
    4 => __('Anteprima e avvio', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
];

?>
<section class="cassasync-card cassasync-wizard" id="cassasync-wizard" data-step="<?php echo (int) $step; ?>">
    <div class="cassasync-card-head">
        <div>
            <h2><?php esc_html_e('Configurazione guidata', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></h2>
            <p class="cassasync-muted"><?php esc_html_e('Quattro passaggi: prima imposti tutto, poi decidi se vedere un\'anteprima o avviare subito l\'importazione.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></p>
        </div>
        <button type="button" class="cassasync-btn cassasync-btn-ghost" id="cassasync_setup_dismiss"><?php esc_html_e('Configuro a mano', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></button>
    </div>

    <ol class="cassasync-steps">
        <?php foreach ($titles as $n => $title) : ?>
            <li class="<?php echo $n < $step ? 'is-done' : ($n === $step ? 'is-current' : ''); ?>" data-step="<?php echo (int) $n; ?>"><span><?php echo $n < $step ? '✓' : (int) $n; ?></span><?php echo esc_html($title); ?></li>
        <?php endforeach; ?>
    </ol>

    <div class="cassasync-step" data-step="1">
        <p><?php esc_html_e('Incolla la chiave di collegamento (API): la trovi nell\'Area Riservata di Cassa in Cloud, in Impostazioni account › API. A questo plugin basta il permesso "Lettura".', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></p>
        <div class="cassasync-inline">
            <input type="password" id="cassasync_setup_key" class="regular-text" placeholder="<?php esc_attr_e('Chiave di collegamento (API)', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?>" autocomplete="off">
            <button type="button" class="cassasync-btn cassasync-btn-primary" id="cassasync_setup_connect"><?php esc_html_e('Verifica e continua', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></button>
        </div>
    </div>

    <div class="cassasync-step" data-step="2">
        <?php
        $defs = CassaSync_Admin::definitions();
        foreach ([
            'cassasync_setup_pv'   => 'all_cic_cic_punti_vendita_key',
            'cassasync_setup_base' => 'all_cic_cic_modalita_vendita_base_key',
            'cassasync_setup_sale' => 'all_cic_cic_modalita_vendita_key',
        ] as $id => $setting) : ?>
            <div class="cassasync-field">
                <div class="cassasync-field-label"><label for="<?php echo esc_attr($id); ?>"><?php echo esc_html($defs[$setting]['label']); ?></label></div>
                <div class="cassasync-field-control">
                    <select id="<?php echo esc_attr($id); ?>"></select>
                    <p class="description"><?php echo esc_html($defs[$setting]['help']); ?></p>
                </div>
            </div>
        <?php endforeach; ?>

        <h3 class="cassasync-subhead"><?php esc_html_e('Come riconoscere gli stessi prodotti', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></h3>
        <?php
        CassaSync_Admin::setting('all_cic_wc_campo_sync_wc');
        CassaSync_Admin::setting('all_cic_wc_campo_sync');
        ?>
        <button type="button" class="cassasync-btn cassasync-btn-primary" id="cassasync_setup_select"><?php esc_html_e('Salva e continua', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></button>
    </div>

    <div class="cassasync-step" data-step="3">
        <h3 class="cassasync-subhead"><?php esc_html_e('Cosa fare con i prodotti', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></h3>
        <?php
        CassaSync_Admin::setting('all_cic_wc_articoli_presenti_wc_no_cic');
        CassaSync_Admin::setting('all_cic_wc_articoli_terminati');
        CassaSync_Admin::setting('all_cic_wc_articoli_nuovi');
        ?>

        <h3 class="cassasync-subhead"><?php esc_html_e('Aggiornamento automatico', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></h3>
        <?php
        CassaSync_Admin::setting('active_cron', ['option' => CassaSync_Settings::OPT_SCHEDULER, 'value' => 1]);
        CassaSync_Admin::setting('frequency_cron', ['option' => CassaSync_Settings::OPT_SCHEDULER, 'options' => CassaSync_Features::allowed_frequencies()]);
        CassaSync_Admin::setting('active_log');
        ?>

        <?php do_action('cassasync_wizard_options'); // Punto di aggancio per le opzioni di un'estensione. ?>
        <button type="button" class="cassasync-btn cassasync-btn-primary" id="cassasync_setup_settings"><?php esc_html_e('Salva e continua', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></button>
    </div>

    <div class="cassasync-step" data-step="4">
        <p><?php esc_html_e('Tutto è pronto. L\'anteprima mostra cosa cambierebbe sul sito senza modificare nessun prodotto; "Avvia importazione" invece crea e aggiorna i prodotti.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></p>
        <div class="cassasync-actions">
            <button type="button" class="cassasync-btn cassasync-btn-ghost" id="cassasync_setup_preview"><?php esc_html_e('Vedi l\'anteprima (non modifica nulla)', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></button>
            <button type="button" class="cassasync-btn cassasync-btn-primary" id="cassasync_setup_start"><?php esc_html_e('Avvia importazione', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></button>
        </div>
        <div class="cassasync-preview" id="cassasync_preview_result" hidden></div>
    </div>

    <p class="cassasync-feedback" id="cassasync-feedback" role="status"></p>
</section>
