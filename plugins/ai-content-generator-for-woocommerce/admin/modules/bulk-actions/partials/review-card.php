<?php
/**
 * One product in the bulk review window.
 *
 * @var string $task     featured_image or description.
 * @var array  $item     From WTOFE_Bulk_Actions_Runner::get_review_items().
 * @var bool   $settled  True once the batch is over; actions are hidden.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

$wtofe_product_id = (int) $item['product_id'];
$wtofe_status     = $item['status'];
$wtofe_name       = get_the_title( $wtofe_product_id );
$wtofe_draft      = 'review' === $wtofe_status ? $item['draft'] : null;
$wtofe_labels     = array(
    'review'      => __( 'Ready for review', 'ai-content-generator-for-woocommerce' ),
    'generating'  => __( 'Generating…', 'ai-content-generator-for-woocommerce' ),
    'done'        => __( 'Approved', 'ai-content-generator-for-woocommerce' ),
    'rejected'    => __( 'Rejected', 'ai-content-generator-for-woocommerce' ),
    'failed'      => __( 'Failed', 'ai-content-generator-for-woocommerce' ),
    'cancelled'   => __( 'Not generated', 'ai-content-generator-for-woocommerce' ),
    'interrupted' => __( 'Not generated', 'ai-content-generator-for-woocommerce' ),
);
$wtofe_fields     = array(
    'description'       => __( 'Description', 'ai-content-generator-for-woocommerce' ),
    'short_description' => __( 'Short description', 'ai-content-generator-for-woocommerce' ),
);
$wtofe_can_decide     = ! $settled && $wtofe_draft;
$wtofe_can_regenerate = ! $settled && in_array( $wtofe_status, array( 'review', 'rejected', 'failed', 'cancelled', 'interrupted' ), true );
?>
<article class="wtofe-review-card wtofe-review-card--<?php echo esc_attr( $wtofe_status ); ?>" data-product-id="<?php echo (int) $wtofe_product_id; ?>">
    <header class="wtofe-review-card__header">
        <a class="wtofe-review-card__name" href="<?php echo esc_url( (string) get_edit_post_link( $wtofe_product_id ) ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $wtofe_name ); ?></a>
        <span class="wtofe-review-card__status"><?php echo esc_html( $wtofe_labels[ $wtofe_status ] ?? '' ); ?></span>
    </header>

    <?php if ( $wtofe_draft && 'featured_image' === $task ) : ?>
        <div class="wtofe-review-card__compare wtofe-review-card__compare--images">
            <figure>
                <figcaption><?php esc_html_e( 'Current', 'ai-content-generator-for-woocommerce' ); ?></figcaption>
                <?php if ( $item['current']['image_id'] ) : ?>
                    <?php echo wp_get_attachment_image( $item['current']['image_id'], 'medium', false, array( 'loading' => 'lazy' ) ); ?>
                <?php else : ?>
                    <div class="wtofe-review-card__empty"><?php esc_html_e( 'No featured image', 'ai-content-generator-for-woocommerce' ); ?></div>
                <?php endif; ?>
            </figure>
            <figure>
                <figcaption><?php esc_html_e( 'New', 'ai-content-generator-for-woocommerce' ); ?></figcaption>
                <img src="<?php echo esc_url( $wtofe_draft['image_url'] ); ?>" loading="lazy"
                     alt="<?php /* translators: %s: product name */ echo esc_attr( sprintf( __( 'Generated image for %s', 'ai-content-generator-for-woocommerce' ), $wtofe_name ) ); ?>">
            </figure>
        </div>
    <?php elseif ( $wtofe_draft ) : ?>
        <?php foreach ( (array) ( $wtofe_draft['values'] ?? array() ) as $wtofe_field => $wtofe_value ) : ?>
            <?php
            if ( ! isset( $wtofe_fields[ $wtofe_field ] ) ) {
                continue;
            }
            $wtofe_current = (string) $item['current'][ $wtofe_field ];
            ?>
            <section class="wtofe-review-card__field">
                <h3><?php echo esc_html( $wtofe_fields[ $wtofe_field ] ); ?></h3>
                <div class="wtofe-review-card__compare">
                    <div>
                        <span class="wtofe-review-card__caption"><?php esc_html_e( 'Current', 'ai-content-generator-for-woocommerce' ); ?></span>
                        <div class="wtofe-review-card__text">
                            <?php if ( '' !== trim( wp_strip_all_tags( $wtofe_current ) ) ) : ?>
                                <?php echo wp_kses_post( wpautop( $wtofe_current ) ); ?>
                            <?php else : ?>
                                <span class="wtofe-review-card__empty"><?php esc_html_e( 'Empty', 'ai-content-generator-for-woocommerce' ); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div>
                        <span class="wtofe-review-card__caption"><?php esc_html_e( 'New', 'ai-content-generator-for-woocommerce' ); ?></span>
                        <div class="wtofe-review-card__text"><?php echo wp_kses_post( $wtofe_value ); ?></div>
                    </div>
                </div>
            </section>
        <?php endforeach; ?>
    <?php elseif ( 'generating' === $wtofe_status ) : ?>
        <p class="wtofe-review-card__message">
            <span class="spinner is-active"></span>
            <?php echo esc_html( '' !== $item['message'] ? $item['message'] : __( 'Generating…', 'ai-content-generator-for-woocommerce' ) ); ?>
        </p>
    <?php elseif ( in_array( $wtofe_status, array( 'failed', 'cancelled' ), true ) && '' !== $item['message'] ) : ?>
        <p class="wtofe-review-card__message"><?php echo esc_html( $item['message'] ); ?></p>
    <?php endif; ?>

    <p class="wtofe-review-card__error" role="alert" hidden></p>

    <?php if ( $wtofe_can_decide || $wtofe_can_regenerate ) : ?>
        <div class="wtofe-review-card__actions">
            <?php if ( $wtofe_can_decide ) : ?>
                <button type="button" class="button button-primary wtofe-review-action" data-op="approve"
                        aria-label="<?php /* translators: %s: product name */ echo esc_attr( sprintf( __( 'Approve for %s', 'ai-content-generator-for-woocommerce' ), $wtofe_name ) ); ?>">
                    <?php esc_html_e( 'Approve', 'ai-content-generator-for-woocommerce' ); ?>
                </button>
                <button type="button" class="button wtofe-review-action" data-op="reject"
                        aria-label="<?php /* translators: %s: product name */ echo esc_attr( sprintf( __( 'Reject for %s', 'ai-content-generator-for-woocommerce' ), $wtofe_name ) ); ?>">
                    <?php esc_html_e( 'Reject', 'ai-content-generator-for-woocommerce' ); ?>
                </button>
            <?php endif; ?>
            <?php if ( $wtofe_can_regenerate ) : ?>
                <button type="button" class="button wtofe-review-action" data-op="regenerate"
                        aria-label="<?php /* translators: %s: product name */ echo esc_attr( sprintf( __( 'Regenerate for %s', 'ai-content-generator-for-woocommerce' ), $wtofe_name ) ); ?>">
                    <?php esc_html_e( 'Regenerate', 'ai-content-generator-for-woocommerce' ); ?>
                </button>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</article>
