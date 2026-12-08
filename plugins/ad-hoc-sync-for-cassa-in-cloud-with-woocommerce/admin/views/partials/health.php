<?php
/** Stato di salute: collegamento, ultima sincronizzazione, errori e chiamate API. */
defined('ABSPATH') || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- vista inclusa dentro un metodo: le variabili sono locali, non globali.

$health = CassaSync_Health::snapshot();
$labels = ['ok' => __('Tutto regolare', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 'warn' => __('Da controllare', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'), 'ko' => __('Richiede attenzione', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce')];
?>
<section class="cassasync-card cassasync-health">
    <div class="cassasync-card-head">
        <h2><?php esc_html_e('Stato di salute', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></h2>
        <span class="cassasync-health-state is-<?php echo esc_attr($health['state']); ?>"><span class="cassasync-dot is-<?php echo esc_attr($health['state']); ?>"></span><?php echo esc_html($labels[$health['state']]); ?></span>
    </div>
    <ul class="cassasync-health-list">
        <?php foreach ($health['items'] as $item) : ?>
            <li>
                <span class="cassasync-dot is-<?php echo esc_attr($item['level']); ?>"></span>
                <strong><?php echo esc_html($item['label']); ?></strong>
                <span><?php echo esc_html($item['text']); ?></span>
                <?php if (isset($item['percent'])) : ?><span class="cassasync-meter"><span class="is-<?php echo esc_attr($item['level']); ?>" style="width:<?php echo (int) $item['percent']; ?>%"></span></span><?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php if ($health['errors']) : ?>
        <div class="cassasync-health-errors">
            <div class="cassasync-card-head">
                <h3><?php esc_html_e('Ultimi errori', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></h3>
                <button type="button" class="cassasync-btn cassasync-btn-ghost" id="cassasync_clear_errors"><?php esc_html_e('Cancella', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></button>
            </div>
            <ul>
                <?php foreach (array_slice($health['errors'], 0, 5) as $error) : ?>
                    <li><time><?php echo esc_html(wp_date('d/m H:i', $error['time'])); ?></time> <?php echo esc_html($error['message']); ?></li>
                <?php endforeach; ?>
            </ul>
            <a href="<?php echo esc_url(admin_url('admin.php?page=cassasync_status')); ?>"><?php esc_html_e('Apri il registro attività', 'ad-hoc-sync-for-cassa-in-cloud-with-woocommerce'); ?></a>
        </div>
    <?php endif; ?>
</section>
