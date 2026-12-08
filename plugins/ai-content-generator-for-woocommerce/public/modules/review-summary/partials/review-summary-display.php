<?php
/**
 * AI Review Summary – public-facing display partial.
 *
 * Variables provided by WTOFE_Review_Summary_Public::render_summary():
 *
 * @var array  $summary_data  Keys: summary, pros, cons, overall_sentiment.
 * @var string $review_count  Number of reviews the summary is based on.
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$wtofe_sentiment       = isset( $summary_data['overall_sentiment'] ) ? $summary_data['overall_sentiment'] : 'Neutral';
$wtofe_sentiment_class = 'wtofe-rs-' . strtolower( $wtofe_sentiment );
$wtofe_icon_gradient   = wp_unique_id( 'wtofe-rs-icon-gradient-' );
?>
<div class="wtofe-rs-summary-wrap <?php echo esc_attr( $wtofe_sentiment_class ); ?>" aria-label="<?php esc_attr_e( 'AI Review Summary', 'ai-content-generator-for-woocommerce' ); ?>">

    <div class="wtofe-rs-header">
        <span class="wtofe-rs-icon" aria-hidden="true">
            <?php // The plugin icon's two sparkles, in the icon's indigo to violet (the settings header shows them lavender to white). ?>
            <svg width="16" height="16" viewBox="0 0 140 140" focusable="false" xmlns="http://www.w3.org/2000/svg">
                <defs>
                    <linearGradient id="<?php echo esc_attr( $wtofe_icon_gradient ); ?>" x1="0" y1="0" x2="1" y2="1">
                        <stop offset="0.25" stop-color="#26158f"/>
                        <stop offset="0.75" stop-color="#452efa"/>
                    </linearGradient>
                </defs>
                <g fill="url(#<?php echo esc_attr( $wtofe_icon_gradient ); ?>)">
                    <path d="M45.73 37.85A8.32 8.32 0 0 1 61.27 37.85L72.46 67.04L101.65 78.23A8.32 8.32 0 0 1 101.65 93.77L72.46 104.96L61.27 134.15A8.32 8.32 0 0 1 45.73 134.15L34.54 104.96L5.35 93.77A8.32 8.32 0 0 1 5.35 78.23L34.54 67.04Z"/>
                    <path d="M109.08 3.2A4.2 4.2 0 0 1 116.92 3.2L122.57 17.93L137.3 23.58A4.2 4.2 0 0 1 137.3 31.42L122.57 37.07L116.92 51.8A4.2 4.2 0 0 1 109.08 51.8L103.43 37.07L88.7 31.42A4.2 4.2 0 0 1 88.7 23.58L103.43 17.93Z"/>
                </g>
            </svg>
        </span>
        <h3 class="wtofe-rs-title"><?php esc_html_e( 'Review Summary', 'ai-content-generator-for-woocommerce' ); ?></h3>
        <span class="wtofe-rs-sentiment-pill wtofe-rs-pill--<?php echo esc_attr( strtolower( $wtofe_sentiment ) ); ?>">
            <?php echo esc_html( $wtofe_sentiment ); ?>
        </span>
    </div><p class="wtofe-rs-body"><?php echo esc_html( $summary_data['summary'] ); ?></p>

    <?php if ( ! empty( $summary_data['pros'] ) || ! empty( $summary_data['cons'] ) ) : ?>
    <div class="wtofe-rs-lists">

        <?php if ( ! empty( $summary_data['pros'] ) ) : ?>
        <div class="wtofe-rs-list-col wtofe-rs-pros-col">
            <h4 class="wtofe-rs-list-label wtofe-rs-list-label--pros">
                <span class="wtofe-rs-list-icon" aria-hidden="true">&#10003;</span>
                <?php esc_html_e( 'Customers Love', 'ai-content-generator-for-woocommerce' ); ?>
            </h4>
            <ul class="wtofe-rs-list wtofe-rs-pros">
                <?php foreach ( (array) $summary_data['pros'] as $wtofe_pro ) : ?>
                    <li><?php echo esc_html( $wtofe_pro ); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>

        <?php if ( ! empty( $summary_data['cons'] ) ) : ?>
        <div class="wtofe-rs-list-col wtofe-rs-cons-col">
            <h4 class="wtofe-rs-list-label wtofe-rs-list-label--cons">
                <span class="wtofe-rs-list-icon" aria-hidden="true">&#x26A0;</span>
                <?php esc_html_e( 'Common Complaints', 'ai-content-generator-for-woocommerce' ); ?>
            </h4>
            <ul class="wtofe-rs-list wtofe-rs-cons">
                <?php foreach ( (array) $summary_data['cons'] as $wtofe_con ) : ?>
                    <li><?php echo esc_html( $wtofe_con ); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>

    </div><?php endif; ?>

    <?php if ( $review_count ) : ?>
    <p class="wtofe-rs-footer">
        <?php esc_html_e( 'Generated from user reviews.', 'ai-content-generator-for-woocommerce' ); ?>
    </p>
    <?php endif; ?>

</div><!-- /.wtofe-rs-summary-wrap -->
