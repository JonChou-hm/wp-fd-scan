<?php
/** @var string $current slug della pagina corrente */
defined('ABSPATH') || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- vista inclusa dentro un metodo: le variabili sono locali, non globali.

?>
<header class="cassasync-hero">
    <div class="cassasync-hero-top">
        <div class="cassasync-brand">
            <span class="cassasync-logo"><img src="<?php echo esc_url(CASSASYNC_URL . 'assets/icon.svg'); ?>" alt=""></span>
            <div>
                <h1>AD HOC Sync for Cassa in Cloud for WooCommerce</h1>
                <p><?php esc_html_e('La tua Cassa e il tuo eCommerce sempre allineati','ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></p>
            </div>
        </div>
        <div class="cassasync-hero-meta">
            <span class="cassasync-version">v<?php echo esc_html(CASSASYNC_VERSION); ?></span>
        </div>
    </div>

    <nav class="cassasync-tabs" aria-label="AD HOC Sync for Cassa in Cloud for WooCommerce">
        <?php foreach (CassaSync_Admin::pages() as $tab_slug => $tab) : ?>
            <a href="<?php echo esc_url(admin_url('admin.php?page=' . $tab_slug)); ?>" class="cassasync-tab<?php echo $tab_slug === $current ? ' is-active' : ''; ?>">
                <?php echo esc_html($tab['label']); ?>
            </a>
        <?php endforeach; ?>
    </nav>
</header>

<?php
// Punto di aggancio per gli avvisi di un'estensione.
do_action('cassasync_header_notices');
