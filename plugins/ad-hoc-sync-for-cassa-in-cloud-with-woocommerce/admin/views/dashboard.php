<?php
defined('ABSPATH') || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- vista inclusa dentro un metodo: le variabili sono locali, non globali.

$import = CassaSync_Admin::import_status();
$pv = CassaSync_Importer::active_sales_point();
$has_key = CassaSync_Settings::api_key() !== '';
$last_import = (int) get_option('cassasync_last_import');
$next = CassaSync_Cron::next_run_label(CassaSync_Cron::HOOK_IMPORT_WORKER, CassaSync_Cron::HOOK_IMPORT_PERIOD);
$scheduler = CassaSync_Settings::all(CassaSync_Settings::OPT_SCHEDULER);

global $wpdb;
$imported = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cassasync_articolo WHERE is_cancellato = 0");
$out_of_stock = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cassasync_articolo WHERE is_cancellato = 0 AND stock <= 0");

$steps = CassaSync_Admin::setup_steps();
$setup_done = count(array_filter(array_column($steps, 'done')));
$show_wizard = (bool) get_option('cassasync_setup_open') || (!get_option('cassasync_setup_dismissed') && !(int) get_option('cassasync_import_first_run'));
?>
<?php if ($show_wizard) include CASSASYNC_DIR . 'admin/views/partials/setup.php'; ?>

<div class="cassasync-grid cassasync-grid-4">
    <div class="cassasync-stat">
        <span class="cassasync-stat-label"><?php esc_html_e('Articoli sincronizzati', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></span>
        <span class="cassasync-stat-value" id="cassasync-stat-imported"><?php echo esc_html(number_format_i18n($imported)); ?></span>
    </div>
    <div class="cassasync-stat">
        <span class="cassasync-stat-label"><?php esc_html_e('Esauriti', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></span>
        <span class="cassasync-stat-value" id="cassasync-stat-out"><?php echo esc_html(number_format_i18n($out_of_stock)); ?></span>
    </div>
    <div class="cassasync-stat">
        <span class="cassasync-stat-label"><?php esc_html_e('Ultima importazione', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></span>
        <span class="cassasync-stat-value cassasync-stat-small" id="cassasync-stat-last"><?php echo $last_import ? esc_html(wp_date('d/m/Y H:i', $last_import)) : '—'; ?></span>
    </div>
    <div class="cassasync-stat">
        <span class="cassasync-stat-label"><?php esc_html_e('Prossima esecuzione', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></span>
        <span class="cassasync-stat-value cassasync-stat-small" id="cassasync-next"><?php echo esc_html($next); ?></span>
    </div>
</div>

<div class="cassasync-grid cassasync-grid-2">
    <section class="cassasync-card">
        <div class="cassasync-card-head">
            <h2><?php esc_html_e('Importazione da Cassa in Cloud', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></h2>
            <button type="button" class="cassasync-btn cassasync-btn-primary" id="cassasync_run_import" <?php disabled(!$has_key || !$pv); ?>>
                <?php esc_html_e('Importa ora', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?>
            </button>
        </div>
        <?php CassaSync_Admin::progress_bar($import, 'cassasync-import-progress'); ?>
        <div class="cassasync-actions">
            <button type="button" class="cassasync-btn cassasync-btn-ghost" id="cassasync_preview" <?php disabled(!$has_key || !$pv); ?>>👁 <?php esc_html_e('Anteprima importazione', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></button>
        </div>
        <div class="cassasync-preview" id="cassasync_preview_result" hidden></div>
        <p class="cassasync-feedback" id="cassasync-feedback" role="status"></p>
        <p class="cassasync-muted">
            <?php echo $pv ? sprintf(/* translators: %s: store name */ esc_html__('Negozio: %s', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), '<strong>' . esc_html($pv->nome) . '</strong>') : esc_html__('Nessun negozio selezionato.', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?>
        </p>
    </section>

    <section class="cassasync-card">
        <div class="cassasync-card-head">
            <h2><?php esc_html_e('Per iniziare', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></h2>
            <span class="cassasync-pill" id="cassasync-checklist-count"><?php echo esc_html($setup_done . '/' . count($steps)); ?></span>
        </div>
        <ul class="cassasync-checklist" id="cassasync-checklist">
            <?php foreach ($steps as $i => $step) : ?>
                <li class="<?php echo $step['done'] ? 'is-done' : ''; ?>" data-i="<?php echo (int) $i; ?>">
                    <span class="cassasync-check"><?php echo $step['done'] ? '✓' : ''; ?></span>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=' . $step['link'])); ?>"><?php echo esc_html($step['label']); ?></a>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if (!$show_wizard) : ?>
            <button type="button" class="cassasync-btn cassasync-btn-ghost" id="cassasync_setup_reopen">🧭 <?php esc_html_e('Apri la configurazione guidata', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></button>
        <?php endif; ?>
    </section>
</div>

<?php include CASSASYNC_DIR . 'admin/views/partials/health.php'; ?>

<section class="cassasync-card">
    <div class="cassasync-card-head">
        <h2><?php esc_html_e('Cosa include AD HOC Sync for Cassa in Cloud for WooCommerce', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></h2>
    </div>
    <div class="cassasync-features">
        <?php foreach (CassaSync_Features::free_features() as $label) : ?>
            <div class="cassasync-feature is-on">
                <span class="cassasync-feature-icon">✓</span>
                <div><strong><?php echo esc_html($label); ?></strong></div>
            </div>
        <?php endforeach; ?>
    </div>
</section>
