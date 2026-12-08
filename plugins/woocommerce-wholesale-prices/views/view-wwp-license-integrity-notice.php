<?php
/**
 * Notice for a stored WWPP licence key that is cracked or not valid.
 *
 * Expects from WWP_License_Integrity_Notice::render_notice():
 *
 * @var string $notice       WWP_License_Integrity_Notice::NOTICE_CRACKED or ::NOTICE_INVALID.
 * @var string $license_url  WWPP tab of the licence settings page.
 * @var string $dismiss_url  Nonced admin-post URL that dismisses this notice.
 * @var string $primary_url  Official version URL (cracked notice only).
 * @var string $find_key_url Account page URL (invalid notice only).
 *
 * @package WooCommerceWholeSalePrices
 * @since   2.4.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<div class="notice notice-warning wwp-license-integrity-notice" data-notice="<?php echo esc_attr( $notice ); ?>">
    <?php if ( WWP_License_Integrity_Notice::NOTICE_CRACKED === $notice ) : ?>
        <p><strong><?php esc_html_e( 'Your copy of Wholesale Prices Premium isn\'t from us', 'woocommerce-wholesale-prices' ); ?></strong></p>
        <p><?php esc_html_e( 'The licence key on this site wasn\'t issued by Wholesale Suite. That usually means the plugin came from a third-party download site, sometimes installed by a developer without the store owner knowing.', 'woocommerce-wholesale-prices' ); ?></p>
        <p><?php esc_html_e( 'Unofficial copies can be modified, often carry hidden code, and never receive our security updates or support. Your wholesale pricing runs through your checkout, so that\'s a risk worth fixing.', 'woocommerce-wholesale-prices' ); ?></p>
        <p><?php esc_html_e( 'Switch to the official version and keep every setting, price and customer role exactly as it is.', 'woocommerce-wholesale-prices' ); ?></p>
        <p>
            <a class="button button-primary" href="<?php echo esc_url( $primary_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get the official version', 'woocommerce-wholesale-prices' ); ?></a>
            <a class="button" href="<?php echo esc_url( $license_url ); ?>"><?php esc_html_e( 'Already bought it? Enter your licence key', 'woocommerce-wholesale-prices' ); ?></a>
            <a class="button-link" href="<?php echo esc_url( $dismiss_url ); ?>"><?php esc_html_e( 'Dismiss', 'woocommerce-wholesale-prices' ); ?></a>
        </p>
    <?php else : ?>
        <p><strong><?php esc_html_e( 'Your Wholesale Prices Premium licence key isn\'t valid', 'woocommerce-wholesale-prices' ); ?></strong></p>
        <p><?php esc_html_e( 'The licence key saved on this site doesn\'t match a key we issue, so this site isn\'t receiving updates or support. This can happen when a browser autofills a password into the key field, or when only part of the key was pasted.', 'woocommerce-wholesale-prices' ); ?></p>
        <p><?php esc_html_e( 'Copy your key from your account page and enter it again.', 'woocommerce-wholesale-prices' ); ?></p>
        <p>
            <a class="button button-primary" href="<?php echo esc_url( $license_url ); ?>"><?php esc_html_e( 'Enter your licence key', 'woocommerce-wholesale-prices' ); ?></a>
            <a class="button" href="<?php echo esc_url( $find_key_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Find my key', 'woocommerce-wholesale-prices' ); ?></a>
            <a class="button-link" href="<?php echo esc_url( $dismiss_url ); ?>"><?php esc_html_e( 'Dismiss', 'woocommerce-wholesale-prices' ); ?></a>
        </p>
    <?php endif; ?>
</div>
