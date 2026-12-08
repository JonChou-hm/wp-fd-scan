<?php
/**
 * AI Review Summary – product edit meta box.
 *
 * Variables provided by WTOFE_Review_Summary_Admin::render_meta_box():
 *
 * @var int        $product_id
 * @var array      $meta         Keys: summary (array|null), generated_at, review_count, model.
 * @var bool       $is_enabled
 * @var int        $min_reviews  Minimum reviews required before generation.
 * @var int        $review_count Current approved review count for this product.
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$wtofe_summary_data = $meta['summary'];
$wtofe_generated_at = $meta['generated_at'];
$wtofe_stored_count = $meta['review_count'];
$wtofe_model_used   = $meta['model'];

$wtofe_has_summary        = ! empty( $wtofe_summary_data['summary'] );
$wtofe_has_enough_reviews = $review_count >= $min_reviews;
// No auto-generate without an AI provider; the button explains why instead.
$wtofe_auto_generate      = $is_enabled && ! $wtofe_has_summary && $wtofe_has_enough_reviews
    && AI_Content_Generator_For_WooCommerce_Helper::has_active_connector();

/**
 * Renders the formatted summary block (used in initial PHP render).
 *
 * @param array $data
 */
$wtofe_rs_render_summary = function ( array $data ) {
    $sentiment       = $data['overall_sentiment'] ?? 'Neutral';
    $sentiment_class = 'wtofe-rs-sentiment-' . strtolower( $sentiment );
    ?>
    <div class="wtofe-rs-summary-block">
        <span class="wtofe-rs-sentiment-badge <?php echo esc_attr( $sentiment_class ); ?>">
            <?php echo esc_html( $sentiment ); ?>
        </span>
        <p class="wtofe-rs-summary-text"><?php echo esc_html( $data['summary'] ?? '' ); ?></p>

        <?php if ( ! empty( $data['pros'] ) ) : ?>
        <div class="wtofe-rs-list-group">
            <strong><?php esc_html_e( 'Customers Love', 'ai-content-generator-for-woocommerce' ); ?></strong>
            <ul class="wtofe-rs-pros-list">
                <?php foreach ( (array) $data['pros'] as $pro ) : ?>
                    <li><?php echo esc_html( $pro ); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>

        <?php if ( ! empty( $data['cons'] ) ) : ?>
        <div class="wtofe-rs-list-group">
            <strong><?php esc_html_e( 'Common Complaints', 'ai-content-generator-for-woocommerce' ); ?></strong>
            <ul class="wtofe-rs-cons-list">
                <?php foreach ( (array) $data['cons'] as $con ) : ?>
                    <li><?php echo esc_html( $con ); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>
    </div>
    <?php
};
?>

<div class="wtofe-rs-metabox" id="wtofe-rs-metabox"
     data-post-id="<?php echo esc_attr( $product_id ); ?>"
     data-auto-generate="<?php echo $wtofe_auto_generate ? '1' : '0'; ?>">

    <?php if ( ! $is_enabled ) : ?>

        <p class="wtofe-rs-notice wtofe-rs-notice--disabled">
            <?php
            printf(
                /* translators: %s: link to settings page */
                esc_html__( 'AI Review Summary is disabled. Enable it under %s.', 'ai-content-generator-for-woocommerce' ),
                '<a href="' . esc_url( admin_url( 'admin.php?page=wc-ai-content-generator' ) ) . '">'
                    . esc_html__( 'Advanced Generation Settings', 'ai-content-generator-for-woocommerce' )
                . '</a>'
            );
            ?>
        </p>

    <?php elseif ( ! $wtofe_has_enough_reviews && ! $wtofe_has_summary ) : ?>

        <p class="wtofe-rs-notice wtofe-rs-notice--waiting">
            <?php
            printf(
                /* translators: 1: current count, 2: required minimum */
                esc_html__( 'Summary will be generated automatically once this product reaches %2$d approved reviews (currently %1$d).', 'ai-content-generator-for-woocommerce' ),
                (int) $review_count,
                (int) $min_reviews
            );
            ?>
        </p>

    <?php else : ?>

        <div class="wtofe-rs-meta-bar" id="wtofe-rs-meta-bar"
             style="<?php echo ! $wtofe_has_summary ? 'display:none;' : ''; ?>">
            <span class="wtofe-rs-meta-item" id="wtofe-rs-meta-date">
                <?php if ( $wtofe_generated_at ) : ?>
                <strong><?php esc_html_e( 'Generated:', 'ai-content-generator-for-woocommerce' ); ?></strong>
                <?php echo esc_html( date_i18n(
                    get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
                    strtotime( $wtofe_generated_at )
                ) ); ?>
                <?php endif; ?>
            </span>
            <span class="wtofe-rs-meta-item" id="wtofe-rs-meta-count">
                <?php if ( $wtofe_stored_count ) :
                    printf(
                        /* translators: %d: number of reviews */
                        esc_html( _n( 'Based on %d review', 'Based on %d reviews', (int) $wtofe_stored_count, 'ai-content-generator-for-woocommerce' ) ),
                        (int) $wtofe_stored_count
                    );
                endif; ?>
            </span>
            <?php if ( $wtofe_model_used ) : ?>
            <span class="wtofe-rs-meta-item" id="wtofe-rs-meta-model">
                <strong><?php esc_html_e( 'Model:', 'ai-content-generator-for-woocommerce' ); ?></strong>
                <?php echo esc_html( $wtofe_model_used ); ?>
            </span>
            <?php endif; ?>
        </div><div class="wtofe-rs-content" id="wtofe-rs-content">
            <?php if ( $wtofe_has_summary ) : ?>
                <?php $wtofe_rs_render_summary( $wtofe_summary_data ); ?>
            <?php endif; ?>
        </div><div class="wtofe-rs-loading" id="wtofe-rs-loading"
             style="display:<?php echo $wtofe_auto_generate ? 'flex' : 'none'; ?>;">
            <span class="wtofe-rs-spinner"></span>
            <span><?php esc_html_e( 'Generating summary…', 'ai-content-generator-for-woocommerce' ); ?></span>
        </div>

        <p class="wtofe-rs-error" id="wtofe-rs-error" style="display:none;"></p>

        <div class="wtofe-rs-actions">
            <button type="button"
                    class="button wtofe-rs-generate-btn wtofe-ai-action"
                    id="wtofe-rs-generate-btn"
                    data-post-id="<?php echo esc_attr( $product_id ); ?>">
                <?php esc_html_e( 'Generate Now', 'ai-content-generator-for-woocommerce' ); ?>
            </button>
            <span class="wtofe-rs-review-count-label description">
                <?php
                printf(
                    esc_html(
                        /* translators: %d: current approved review count */
                        _n(
                            '%d approved review',
                            '%d approved reviews',
                            (int) $review_count,
                            'ai-content-generator-for-woocommerce'
                        )
                    ),
                    (int) $review_count
                );
                ?>
            </span>
        </div><?php endif; ?>

</div>