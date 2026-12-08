<?php
/**
 * Review window for bulk-generated featured images and descriptions.
 *
 * The product cards are loaded over AJAX (see review-card.php) into the
 * scrollable list.
 */
if ( ! defined( 'ABSPATH' ) ) exit;
?>
<div id="wtofe-bulk-review" class="wtofe-bulk-modal wtofe-bulk-review" hidden>
    <div class="wtofe-bulk-modal__backdrop"></div>
    <div class="wtofe-bulk-modal__dialog wtofe-bulk-review__dialog" role="dialog" aria-modal="true" aria-labelledby="wtofe-bulk-review-title" tabindex="-1">
        <div class="wtofe-bulk-review__header">
            <h2 id="wtofe-bulk-review-title" class="wtofe-bulk-modal__title"></h2>
            <p class="wtofe-bulk-review__summary" aria-live="polite"></p>
        </div>

        <div class="wtofe-bulk-review__list" tabindex="0" aria-label="<?php esc_attr_e( 'Generated results', 'ai-content-generator-for-woocommerce' ); ?>"></div>

        <div class="wtofe-bulk-modal__footer">
            <button type="button" class="button wtofe-bulk-review__close"><?php esc_html_e( 'Close', 'ai-content-generator-for-woocommerce' ); ?></button>
            <span class="wtofe-bulk-review__spacer"></span>
            <button type="button" class="button wtofe-bulk-review__all" data-op="reject"><?php esc_html_e( 'Reject all', 'ai-content-generator-for-woocommerce' ); ?></button>
            <button type="button" class="button button-primary wtofe-bulk-review__all" data-op="approve"><?php esc_html_e( 'Approve all', 'ai-content-generator-for-woocommerce' ); ?></button>
        </div>
    </div>
</div>
