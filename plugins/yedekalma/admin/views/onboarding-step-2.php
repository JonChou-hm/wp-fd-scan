<?php
/**
 * Token girilmiş ama henüz handshake yapılmamış → "Bağlan" CTA göster.
 *
 * @package Yedekalma
 */
if ( ! defined( 'ABSPATH' ) ) exit;
?>
<div class="wrap yedekalma-wrap">
    <div class="yedekalma-noaccount">
        <div class="ya-logo-container" style="margin-bottom: 20px;">
            <img src="<?php echo esc_url( plugins_url( 'admin/images/logo.svg', YEDEKALMA_PLUGIN_FILE ) ); ?>" alt="Yedekalma" style="width: 72px; height: 72px; display: inline-block; vertical-align: middle;" />
        </div>
        <h1><?php esc_html_e( 'Son Adım: Site\'yi Bağla', 'yedekalma' ); ?></h1>
        <p class="ya-lead">
            <?php esc_html_e( 'Token kaydedildi. Şimdi bu WordPress sitesini Yedekalma hesabınızla eşleştirin.', 'yedekalma' ); ?>
        </p>

        <div class="ya-cta-buttons">
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=yedekalma-pro' ) ); ?>" class="button button-primary button-hero">
                <?php esc_html_e( 'Yedekalma Pro — Bağlan', 'yedekalma' ); ?>
            </a>
        </div>
        <p style="margin-top:14px;color:#64748b;font-size:13px;">
            <?php esc_html_e( 'Bağlanma işlemi yalnızca "Yedekalma Pro" sekmesinden yapılır.', 'yedekalma' ); ?>
        </p>

        <div id="ya-handshake-result" style="margin-top: 20px;"></div>
    </div>
</div>
