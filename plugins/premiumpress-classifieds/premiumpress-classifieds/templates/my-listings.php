<?php
/**
 * A member's own items, plus the items they have saved.
 *
 * Override by copying to yourtheme/ppclassifieds/my-listings.php.
 *
 * @package PremiumPress
 *
 * @var array{user_id:int} $args
 */

defined( 'ABSPATH' ) || exit;

$ppclassifieds_profile = PPClassifieds_Profiles::current();
$ppclassifieds_submit  = PPClassifieds_Pages::url( 'submit' );
$ppclassifieds_items   = get_posts(
	array(
		'post_type'      => PPClassifieds_Post_Types::TYPE,
		'post_status'    => array( 'publish', 'pending', 'draft' ),
		'author'         => (int) $args['user_id'],
		'posts_per_page' => 100,
		'orderby'        => 'date',
		'order'          => 'DESC',
	)
);
$ppclassifieds_saved = PPClassifieds_Engage::favourite_ids( (int) $args['user_id'] );
?>
<div class="ppd ppd-account">
	<div class="ppd-account__head">
		<?php /* translators: %s: plural item name, e.g. Listings */ ?>
		<h2 class="ppd-account__title"><?php echo esc_html( sprintf( __( 'Your %s', 'premiumpress-classifieds' ), mb_strtolower( (string) $ppclassifieds_profile['plural'] ) ) ); ?></h2>
		<?php if ( '' !== $ppclassifieds_submit ) : ?>
			<?php /* translators: %s: item name */ ?>
			<a class="ppd-button wp-element-button" href="<?php echo esc_url( $ppclassifieds_submit ); ?>"><?php echo esc_html( isset( $ppclassifieds_profile['add_title'] ) ? (string) $ppclassifieds_profile['add_title'] : sprintf( __( 'Add a %s', 'premiumpress-classifieds' ), mb_strtolower( (string) $ppclassifieds_profile['singular'] ) ) ); ?></a>
		<?php endif; ?>
	</div>

	<?php if ( ! $ppclassifieds_items ) : ?>
		<?php /* translators: %s: plural item name */ ?>
		<p class="ppd-empty"><?php echo esc_html( sprintf( __( 'You haven\'t added any %s yet.', 'premiumpress-classifieds' ), mb_strtolower( (string) $ppclassifieds_profile['plural'] ) ) ); ?></p>
	<?php else : ?>
		<ul class="ppd-account__list">
			<?php
			foreach ( $ppclassifieds_items as $ppclassifieds_item ) :
				$ppclassifieds_id      = (int) $ppclassifieds_item->ID;
				$ppclassifieds_expired = PPClassifieds_Lifecycle::is_expired( $ppclassifieds_id );
				$ppclassifieds_exp     = PPClassifieds_Lifecycle::expires( $ppclassifieds_id );
				if ( $ppclassifieds_expired ) {
					$ppclassifieds_state = array( 'expired', __( 'Expired', 'premiumpress-classifieds' ) );
				} elseif ( 'pending' === $ppclassifieds_item->post_status ) {
					$ppclassifieds_state = array( 'pending', __( 'Waiting for approval', 'premiumpress-classifieds' ) );
				} elseif ( 'draft' === $ppclassifieds_item->post_status ) {
					$ppclassifieds_state = array( 'draft', __( 'Draft', 'premiumpress-classifieds' ) );
				} else {
					$ppclassifieds_state = (array) apply_filters( 'ppclassifieds_account_state', array(), $ppclassifieds_id );
				}
				if ( ! $ppclassifieds_state ) {
					$ppclassifieds_state = array( 'live', __( 'Live', 'premiumpress-classifieds' ) );
				}
				$ppclassifieds_img = PPClassifieds_Listing::primary_image_id( $ppclassifieds_id );
				?>
				<li class="ppd-account__item">
					<span class="ppd-account__thumb"><?php echo $ppclassifieds_img ? wp_get_attachment_image( $ppclassifieds_img, 'thumbnail' ) : ''; ?></span>
					<span class="ppd-account__main">
						<strong><?php echo esc_html( get_the_title( $ppclassifieds_item ) ); ?></strong>
						<span class="ppd-account__meta">
							<span class="ppd-status ppd-status--<?php echo esc_attr( $ppclassifieds_state[0] ); ?>"><?php echo esc_html( $ppclassifieds_state[1] ); ?></span>
							<?php if ( $ppclassifieds_exp && ! $ppclassifieds_expired ) : ?>
								<?php /* translators: %s: date */ ?>
								<span><?php echo esc_html( sprintf( __( 'Expires %s', 'premiumpress-classifieds' ), wp_date( (string) get_option( 'date_format' ), $ppclassifieds_exp ) ) ); ?></span>
							<?php endif; ?>
						</span>
					</span>
					<span class="ppd-account__actions">
						<?php if ( 'publish' === $ppclassifieds_item->post_status ) : ?>
							<a href="<?php echo esc_url( (string) get_permalink( $ppclassifieds_item ) ); ?>"><?php esc_html_e( 'View', 'premiumpress-classifieds' ); ?></a>
						<?php endif; ?>
						<?php if ( '' !== $ppclassifieds_submit ) : ?>
							<a href="<?php echo esc_url( add_query_arg( 'edit', $ppclassifieds_id, $ppclassifieds_submit ) ); ?>"><?php esc_html_e( 'Edit', 'premiumpress-classifieds' ); ?></a>
						<?php endif; ?>
						<?php do_action( 'ppclassifieds_account_item_actions', $ppclassifieds_id, $ppclassifieds_item ); ?>
						<?php if ( $ppclassifieds_expired ) : ?>
							<a href="<?php echo esc_url( PPClassifieds_Submit::item_url( $ppclassifieds_id, 'renew' ) ); ?>"><?php esc_html_e( 'Renew', 'premiumpress-classifieds' ); ?></a>
						<?php endif; ?>
						<?php /* translators: %s: item title */ ?>
						<a class="ppd-account__delete" href="<?php echo esc_url( PPClassifieds_Submit::item_url( $ppclassifieds_id, 'delete' ) ); ?>" data-ppd-confirm="<?php echo esc_attr( sprintf( __( 'Delete "%s"? This can\'t be undone from here.', 'premiumpress-classifieds' ), get_the_title( $ppclassifieds_item ) ) ); ?>"><?php esc_html_e( 'Delete', 'premiumpress-classifieds' ); ?></a>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<?php do_action( 'ppclassifieds_account_after_items', (int) $args['user_id'] ); ?>

	<h2 class="ppd-account__title ppd-account__title--saved"><?php esc_html_e( 'Saved', 'premiumpress-classifieds' ); ?></h2>
	<?php
	// Saved items that are no longer published (deleted, expired, waiting for approval) are left out by the
	// query, so show the hint whenever nothing is left to list, not only when nothing was saved.
	$ppclassifieds_q = $ppclassifieds_saved
		? new WP_Query(
			array(
				'post_type'      => PPClassifieds_Post_Types::TYPE,
				'post_status'    => 'publish',
				'post__in'       => $ppclassifieds_saved,
				'orderby'        => 'post__in',
				'posts_per_page' => 48,
			)
		)
		: null;
	?>
	<?php if ( ! $ppclassifieds_q || ! $ppclassifieds_q->have_posts() ) : ?>
		<p class="ppd-empty"><?php esc_html_e( 'Tap the heart on anything you like to save it here.', 'premiumpress-classifieds' ); ?></p>
	<?php else : ?>
		<?php echo PPClassifieds_Listings_Grid::cards( $ppclassifieds_q, false, 3 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- templates escape. ?>
	<?php endif; ?>
</div>
