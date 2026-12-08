<?php
defined('ABSPATH') || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- vista inclusa dentro un metodo: le variabili sono locali, non globali.

$import = CassaSync_Admin::import_status();
$next = CassaSync_Cron::next_run_label(CassaSync_Cron::HOOK_IMPORT_WORKER, CassaSync_Cron::HOOK_IMPORT_PERIOD);
?>
<form action="options.php" method="post" class="cassasync-form">
    <?php settings_fields('cassasync_scheduler'); ?>
    <section class="cassasync-card">
        <div class="cassasync-card-head">
            <div>
                <h2><?php esc_html_e('Sincronizzazione automatica', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></h2>
                <p class="cassasync-muted"><?php printf(/* translators: %s: date and time of the next run */ esc_html__('Prossima esecuzione: %s', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), '<strong id="cassasync-next">' . esc_html($next) . '</strong>'); ?></p>
            </div>
        </div>
        <?php CassaSync_Admin::progress_bar($import, 'cassasync-import-progress'); ?>

        <?php
        CassaSync_Admin::setting('active_cron', ['option' => CassaSync_Settings::OPT_SCHEDULER]);
        CassaSync_Admin::setting('frequency_cron', [
            'option'  => CassaSync_Settings::OPT_SCHEDULER,
            'options' => CassaSync_Features::allowed_frequencies(),
            'help'    => __('"Ogni giorno" fa partire il controllo alle 4 di notte.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'),
        ]);
        ?>
    </section>
    <?php submit_button(__('Salva impostazioni', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 'primary cassasync-btn cassasync-btn-primary'); ?>
</form>
