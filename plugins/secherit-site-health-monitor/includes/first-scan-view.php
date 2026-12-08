<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The redirect notice only selects display text.
$sitepilot_first_scan_notice = sanitize_key( wp_unslash( $_GET['notice'] ?? '' ) );
?>
<section class="sp-panel sp-first-scan">
    <span class="sp-first-scan__kicker"><?php esc_html_e( 'Get started', 'secherit-site-health-monitor' ); ?></span>
    <h2><?php esc_html_e( 'Run your first scan', 'secherit-site-health-monitor' ); ?></h2>
    <p class="sp-first-scan__intro"><?php esc_html_e( 'Choose the pages that matter most, such as your home page, contact page and checkout. The first check takes less than a minute.', 'secherit-site-health-monitor' ); ?></p>
    <?php if ( 'first_scan_invalid' === $sitepilot_first_scan_notice ) : ?>
        <p class="sp-first-scan__error" role="alert"><?php esc_html_e( 'Enter at least one supported URL on this website.', 'secherit-site-health-monitor' ); ?></p>
    <?php elseif ( 'first_scan_failed' === $sitepilot_first_scan_notice ) : ?>
        <p class="sp-first-scan__error" role="alert"><?php esc_html_e( 'The scan could not finish. Try again in a moment.', 'secherit-site-health-monitor' ); ?></p>
    <?php endif; ?>
    <form class="sp-first-scan__form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <input type="hidden" name="action" value="sitepilot_first_scan">
        <?php wp_nonce_field( 'sitepilot_first_scan' ); ?>
        <label for="sp-first-watch"><?php esc_html_e( 'Pages to monitor', 'secherit-site-health-monitor' ); ?></label>
        <textarea id="sp-first-watch" name="watch_urls" rows="3" required aria-describedby="sp-first-watch-help"><?php echo esc_textarea( implode( "\n", $watch ) ); ?></textarea>
        <p id="sp-first-watch-help" class="sp-first-scan__help"><?php
            echo esc_html( sprintf(
                /* translators: %d: Maximum number of pages that can be monitored. */
                __( 'Enter up to %d URLs on this website, one per line. These pages are saved for future scans.', 'secherit-site-health-monitor' ),
                $this->page_limit()
            ) );
        ?></p>
        <button class="sp-btn sp-btn--primary sp-first-scan__submit" type="submit"><span class="dashicons dashicons-controls-play" aria-hidden="true"></span> <?php esc_html_e( 'Save pages and run checks', 'secherit-site-health-monitor' ); ?></button>
    </form>
</section>
