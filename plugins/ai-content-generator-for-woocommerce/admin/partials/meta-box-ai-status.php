<?php
/**
 * AI-generated status meta box.
 *
 * @var int $post_id  Set by ai_status_meta_box_callback().
 */
if ( ! defined( 'ABSPATH' ) ) exit;

$wtofe_is_ai_generated = (bool) get_post_meta( $post_id, '_wtofe_ai_generated', true );
$wtofe_badge_enabled   = AI_Content_Generator_For_WooCommerce_Helper::is_badge_enabled();
?>

<div class="wtofe-ai-status-wrap">
    <div class="wtofe-toggle-wrap" style="margin-bottom:8px;">
        <label class="wtofe-toggle-switch">
            <input type="checkbox"
                   id="wtofe_ai_generated_toggle"
                   data-post-id="<?php echo esc_attr( $post_id ); ?>"
                   <?php checked( $wtofe_is_ai_generated ); ?>>
            <span class="wtofe-toggle-slider"></span>
        </label>
        <span class="wtofe-toggle-label">
            <?php esc_html_e( 'Mark as AI Generated', 'ai-content-generator-for-woocommerce' ); ?>
        </span>
    </div>

    <p class="description" id="wtofe-ai-status-desc" style="margin:0;">
        <?php if ( $wtofe_is_ai_generated ) : ?>
            <?php if ( $wtofe_badge_enabled ) : ?>
                <?php esc_html_e( 'AI badge is shown on the product page.', 'ai-content-generator-for-woocommerce' ); ?>
            <?php else : ?>
                <?php esc_html_e( 'Marked as AI generated. Enable the badge in settings to show it publicly.', 'ai-content-generator-for-woocommerce' ); ?>
            <?php endif; ?>
        <?php else : ?>
            <?php esc_html_e( 'Not marked as AI generated.', 'ai-content-generator-for-woocommerce' ); ?>
        <?php endif; ?>
    </p>

    <div id="wtofe-ai-status-feedback" style="margin-top:6px; display:none; font-size:12px;"></div>
</div>

<script type="text/javascript">
jQuery( function( $ ) {
    var $toggle   = $( '#wtofe_ai_generated_toggle' );
    var $desc     = $( '#wtofe-ai-status-desc' );
    var $feedback = $( '#wtofe-ai-status-feedback' );
    var postId    = $toggle.data( 'post-id' );
    var badgeEnabled = <?php echo $wtofe_badge_enabled ? 'true' : 'false'; ?>;

    var labels = {
        marked:       '<?php echo esc_js( $wtofe_badge_enabled
            ? __( 'AI badge is shown on the product page.', 'ai-content-generator-for-woocommerce' )
            : __( 'Marked as AI generated. Enable the badge in settings to show it publicly.', 'ai-content-generator-for-woocommerce' )
        ); ?>',
        unmarked:     '<?php echo esc_js( __( 'Not marked as AI generated.', 'ai-content-generator-for-woocommerce' ) ); ?>',
        saving:       '<?php echo esc_js( __( 'Saving…', 'ai-content-generator-for-woocommerce' ) ); ?>',
        saved:        '<?php echo esc_js( __( 'Saved.', 'ai-content-generator-for-woocommerce' ) ); ?>',
        error:        '<?php echo esc_js( __( 'Could not save. Please try again.', 'ai-content-generator-for-woocommerce' ) ); ?>',
    };

    $toggle.on( 'change', function() {
        var isChecked = $( this ).is( ':checked' );
        var action    = isChecked ? 'wtofe_mark_ai_generated' : 'wtofe_unmark_ai_generated';

        $feedback.text( labels.saving ).show();
        $toggle.prop( 'disabled', true );

        $.post( wcProdDescGen.ajaxurl, {
            action:   action,
            post_id:  postId,
            nonce:    wcProdDescGen.nonce
        } )
        .done( function( response ) {
            if ( response.success ) {
                $desc.text( isChecked ? labels.marked : labels.unmarked );
                $feedback.text( labels.saved );
            } else {
                $toggle.prop( 'checked', ! isChecked );
                $feedback.text( labels.error );
            }
        } )
        .fail( function() {
            $toggle.prop( 'checked', ! isChecked );
            $feedback.text( labels.error );
        } )
        .always( function() {
            $toggle.prop( 'disabled', false );
            setTimeout( function() { $feedback.fadeOut(); }, 2000 );
        } );
    } );
} );
</script>