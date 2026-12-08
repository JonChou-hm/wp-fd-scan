<?php
/**
 * Single listing, laid out like the PremiumPress Directory theme's listing page:
 * a top bar (where you are, Save / Review / Share / Report), the main photo and
 * title on the left with numbered sections under them, a contact card on the
 * right (map, address, Send a message, Get directions), then related listings.
 *
 * On block themes the plugin's own template leaves the title and main photo to
 * this file ($args['full']); on classic themes the theme shows them itself.
 *
 * Override by copying to yourtheme/ppclassifieds/single-listing.php.
 *
 * @package PremiumPress
 *
 * @var array{post_id:int, content:string, full?:bool} $args
 */

defined( 'ABSPATH' ) || exit;

$ppclassifieds_id      = (int) $args['post_id'];
$ppclassifieds_full    = ! empty( $args['full'] );
$ppclassifieds_p       = PPClassifieds_Profiles::current();
$ppclassifieds_images  = PPClassifieds_Listing::image_ids( $ppclassifieds_id );
$ppclassifieds_address = PPClassifieds_Profiles::has_section( 'location' ) ? PPClassifieds_Listing::address( $ppclassifieds_id ) : '';
$ppclassifieds_contact = PPClassifieds_Profiles::has_section( 'contact' );
$ppclassifieds_phone   = $ppclassifieds_contact ? (string) get_post_meta( $ppclassifieds_id, 'phone', true ) : '';
$ppclassifieds_email   = $ppclassifieds_contact ? (string) get_post_meta( $ppclassifieds_id, 'email', true ) : '';
$ppclassifieds_website = $ppclassifieds_contact ? (string) get_post_meta( $ppclassifieds_id, 'website', true ) : '';
$ppclassifieds_canmsg  = $ppclassifieds_contact && '' !== PPClassifieds_Engage::contact_email( $ppclassifieds_id ) && (int) get_post_field( 'post_author', $ppclassifieds_id ) !== get_current_user_id();

// The active profile's own fields that have a value, e.g. Price range, Parking.
$ppclassifieds_details = array();
$ppclassifieds_catids  = wp_get_object_terms( $ppclassifieds_id, PPClassifieds_Post_Types::TAX_CATEGORY, array( 'fields' => 'ids' ) );
$ppclassifieds_catids  = is_array( $ppclassifieds_catids ) ? array_map( 'intval', $ppclassifieds_catids ) : array();
foreach ( PPClassifieds_Profiles::fields() as $ppclassifieds_key => $ppclassifieds_field ) {
	if ( ! PPClassifieds_Fields::applies( (array) $ppclassifieds_field, $ppclassifieds_catids ) ) {
		continue;
	}
	$ppclassifieds_value = PPClassifieds_Profiles::display( (int) $ppclassifieds_id, $ppclassifieds_key, $ppclassifieds_field );
	if ( '' !== $ppclassifieds_value ) {
		$ppclassifieds_details[ (string) $ppclassifieds_field['label'] ] = $ppclassifieds_value;
	}
}
$ppclassifieds_hours  = PPClassifieds_Profiles::has_section( 'hours' ) ? PPClassifieds_Meta::hours( $ppclassifieds_id ) : array();
$ppclassifieds_open   = PPClassifieds_Listing::open_now( $ppclassifieds_id );
$ppclassifieds_cats   = get_the_terms( $ppclassifieds_id, PPClassifieds_Post_Types::TAX_CATEGORY );
$ppclassifieds_cats   = is_array( $ppclassifieds_cats ) ? $ppclassifieds_cats : array();
$ppclassifieds_locs   = get_the_terms( $ppclassifieds_id, PPClassifieds_Post_Types::TAX_LOCATION );
$ppclassifieds_locs   = is_array( $ppclassifieds_locs ) ? $ppclassifieds_locs : array();
$ppclassifieds_point  = PPClassifieds_Profiles::has_section( 'location' ) ? PPClassifieds_Map::point( $ppclassifieds_id ) : null;
$ppclassifieds_rating = PPClassifieds_Engage::stats( $ppclassifieds_id );
$ppclassifieds_place  = PPClassifieds_Listing::place( $ppclassifieds_id );
$ppclassifieds_dir    = PPClassifieds_Pages::url( 'directory' );

// Main photo: on block themes this page shows it; on classic themes the theme does.
$ppclassifieds_featured = (int) get_post_thumbnail_id( $ppclassifieds_id );
$ppclassifieds_hero     = $ppclassifieds_full ? ( $ppclassifieds_featured ? $ppclassifieds_featured : (int) ( $ppclassifieds_images[0] ?? 0 ) ) : $ppclassifieds_featured;
$ppclassifieds_gallery  = array_values(
	array_filter(
		$ppclassifieds_images,
		static function ( $id ) use ( $ppclassifieds_hero ) {
			return (int) $id !== $ppclassifieds_hero;
		}
	)
);

// Related: others in the same category, newest first.
$ppclassifieds_related = array();
if ( $ppclassifieds_catids ) {
	$ppclassifieds_related = get_posts(
		array(
			'post_type'           => PPClassifieds_Post_Types::TYPE,
			'post_status'         => 'publish',
			'posts_per_page'      => 4,
			'post__not_in'        => array( $ppclassifieds_id ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- one id, four rows.
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
			'tax_query'           => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => PPClassifieds_Post_Types::TAX_CATEGORY,
					'terms'    => $ppclassifieds_catids,
				),
			),
		)
	);
}

$ppclassifieds_icon = static function ( string $name ): string {
	$paths = array(
		'pin'    => 'M12 2a7 7 0 0 0-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 0 0-7-7Zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5Z',
		'phone'  => 'M6.6 10.8a15.1 15.1 0 0 0 6.6 6.6l2.2-2.2a1 1 0 0 1 1-.25 11.4 11.4 0 0 0 3.6.57 1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.25.2 2.45.57 3.57a1 1 0 0 1-.25 1L6.6 10.8Z',
		'mail'   => 'M4 5h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2Zm0 2v.5l8 5 8-5V7H4Zm16 2.85-7.47 4.67a1 1 0 0 1-1.06 0L4 9.85V17h16V9.85Z',
		'globe'  => 'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm6.93 6h-2.95a15.6 15.6 0 0 0-1.38-3.56A8.03 8.03 0 0 1 18.93 8ZM12 4.04c.83 1.2 1.48 2.53 1.91 3.96h-3.82c.43-1.43 1.08-2.76 1.91-3.96ZM4.26 14a8.2 8.2 0 0 1 0-4h3.38a16.5 16.5 0 0 0 0 4H4.26Zm.81 2h2.95c.32 1.25.78 2.45 1.38 3.56A8 8 0 0 1 5.07 16Zm2.95-8H5.07a8 8 0 0 1 4.33-3.56A15.6 15.6 0 0 0 8.02 8ZM12 19.96A14.1 14.1 0 0 1 10.09 16h3.82A14.1 14.1 0 0 1 12 19.96ZM14.34 14H9.66a14.7 14.7 0 0 1 0-4h4.68a14.7 14.7 0 0 1 0 4Zm.26 5.56c.6-1.11 1.06-2.31 1.38-3.56h2.95a8.03 8.03 0 0 1-4.33 3.56ZM16.36 14a16.5 16.5 0 0 0 0-4h3.38a8.2 8.2 0 0 1 0 4h-3.38Z',
		'chat'   => 'M4 4h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H8l-4 4V6a2 2 0 0 1 2-2Zm0 2v11.17L7.17 16H20V6H4Z',
		'nav'    => 'M21 3 3 10.53v.98l6.84 2.65L12.48 21h.98L21 3Z',
		'star'   => 'M12 17.27 18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21 12 17.27Z',
		'share'  => 'M18 16.08c-.76 0-1.44.3-1.96.77L8.91 12.7a3.3 3.3 0 0 0 0-1.39l7.05-4.11A3 3 0 1 0 15 5c0 .24.04.47.09.7L8.04 9.81a3 3 0 1 0 0 4.38l7.12 4.16c-.05.21-.08.43-.08.65A2.92 2.92 0 1 0 18 16.08Z',
		'flag'   => 'M14.4 6 14 4H5v17h2v-7h5.6l.4 2h7V6h-5.6Z',
		'pencil' => 'M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25Zm17.71-10.21a1 1 0 0 0 0-1.41l-2.34-2.34a1 1 0 0 0-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83Z',
	);
	return '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path fill="currentColor" d="' . esc_attr( $paths[ $name ] ?? '' ) . '"/></svg>';
};
$ppclassifieds_svg = array(
	'svg'  => array(
		'viewbox'     => true,
		'width'       => true,
		'height'      => true,
		'aria-hidden' => true,
		'focusable'   => true,
	),
	'path' => array(
		'fill' => true,
		'd'    => true,
	),
);
?>
<div class="ppd ppd-single<?php echo $ppclassifieds_full ? ' is-full' : ''; ?>">
	<?php echo PPClassifieds_Engage::flash(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in flash(). ?>

	<div class="ppd-single__top">
		<nav class="ppd-crumbs" aria-label="<?php esc_attr_e( 'You are here', 'premiumpress-classifieds' ); ?>">
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Home', 'premiumpress-classifieds' ); ?></a>
			<?php if ( '' !== $ppclassifieds_dir ) : ?>
				<span aria-hidden="true">&rsaquo;</span><a href="<?php echo esc_url( $ppclassifieds_dir ); ?>"><?php echo esc_html( (string) $ppclassifieds_p['menu'] ); ?></a>
			<?php endif; ?>
			<?php if ( $ppclassifieds_cats ) : ?>
				<span aria-hidden="true">&rsaquo;</span><a href="<?php echo esc_url( (string) get_term_link( $ppclassifieds_cats[0] ) ); ?>"><?php echo esc_html( $ppclassifieds_cats[0]->name ); ?></a>
			<?php endif; ?>
			<span aria-hidden="true">&rsaquo;</span><span aria-current="page"><?php echo esc_html( get_the_title( $ppclassifieds_id ) ); ?></span>
		</nav>
		<div class="ppd-actions">
			<?php echo PPClassifieds_Engage::fav_button( $ppclassifieds_id, 'ppd-fav-form--single' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in fav_button(). ?>
			<?php if ( PPClassifieds_Engage::reviews_on() ) : ?>
				<a class="ppd-action" href="#ppd-reviews"><?php echo wp_kses( $ppclassifieds_icon( 'pencil' ), $ppclassifieds_svg ); ?><span><?php esc_html_e( 'Review', 'premiumpress-classifieds' ); ?></span></a>
			<?php endif; ?>
			<button type="button" class="ppd-action" data-ppd-share data-url="<?php echo esc_url( (string) get_permalink( $ppclassifieds_id ) ); ?>" data-title="<?php echo esc_attr( get_the_title( $ppclassifieds_id ) ); ?>" data-done="<?php esc_attr_e( 'Link copied', 'premiumpress-classifieds' ); ?>"><?php echo wp_kses( $ppclassifieds_icon( 'share' ), $ppclassifieds_svg ); ?><span><?php esc_html_e( 'Share', 'premiumpress-classifieds' ); ?></span></button>
			<a class="ppd-action" href="#ppd-report" data-ppd-open-report><?php echo wp_kses( $ppclassifieds_icon( 'flag' ), $ppclassifieds_svg ); ?><span><?php esc_html_e( 'Report', 'premiumpress-classifieds' ); ?></span></a>
		</div>
	</div>

	<div class="ppd-single__layout">
		<?php if ( $ppclassifieds_hero && $ppclassifieds_full ) : ?>
			<figure class="ppd-single__hero">
				<?php echo wp_get_attachment_image( $ppclassifieds_hero, 'large', false, array( 'fetchpriority' => 'high' ) ); ?>
			</figure>
		<?php endif; ?>

		<div class="ppd-single__head">
			<?php if ( $ppclassifieds_gallery ) : ?>
				<div class="ppd-gallery">
					<?php foreach ( $ppclassifieds_gallery as $ppclassifieds_img ) : ?>
						<a class="ppd-gallery__item" href="<?php echo esc_url( (string) wp_get_attachment_image_url( $ppclassifieds_img, 'large' ) ); ?>">
							<?php echo wp_get_attachment_image( $ppclassifieds_img, 'medium_large', false, array( 'loading' => 'lazy' ) ); ?>
						</a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<?php if ( $ppclassifieds_full ) : ?>
				<h1 class="ppd-single__title"><?php echo esc_html( get_the_title( $ppclassifieds_id ) ); ?></h1>
			<?php endif; ?>
			<?php
			// The price (or salary) under the title, for site types that have one on their cards.
			$ppclassifieds_price = '';
			foreach ( PPClassifieds_Profiles::fields() as $ppclassifieds_key => $ppclassifieds_field ) {
				if ( ! empty( $ppclassifieds_field['money'] ) && ! empty( $ppclassifieds_field['card'] ) ) {
					$ppclassifieds_price = PPClassifieds_Profiles::display( (int) $ppclassifieds_id, (string) $ppclassifieds_key, (array) $ppclassifieds_field );
					break;
				}
			}
			?>
			<?php if ( '' !== $ppclassifieds_price ) : ?>
				<p class="ppd-single__price"><?php echo esc_html( $ppclassifieds_price ); ?></p>
			<?php endif; ?>
			<ul class="ppd-single__meta">
				<?php $ppclassifieds_badge = (string) apply_filters( 'ppclassifieds_card_badge', '', $ppclassifieds_id ); ?>
				<?php if ( '' !== $ppclassifieds_badge ) : ?>
					<li><span class="ppd-chip ppd-chip--status"><?php echo esc_html( $ppclassifieds_badge ); ?></span></li>
				<?php endif; ?>
				<?php if ( PPClassifieds_Lifecycle::is_featured( $ppclassifieds_id ) ) : ?>
					<li><span class="ppd-chip ppd-chip--featured"><?php esc_html_e( 'Featured', 'premiumpress-classifieds' ); ?></span></li>
				<?php endif; ?>
				<?php if ( $ppclassifieds_rating['count'] ) : ?>
					<li><a class="ppd-single__rating" href="#ppd-reviews"><?php echo wp_kses( $ppclassifieds_icon( 'star' ), $ppclassifieds_svg ); ?> <strong><?php echo esc_html( number_format_i18n( $ppclassifieds_rating['avg'], 1 ) ); ?></strong> (<?php echo esc_html( number_format_i18n( $ppclassifieds_rating['count'] ) ); ?>)</a></li>
				<?php endif; ?>
				<?php foreach ( $ppclassifieds_cats as $ppclassifieds_term ) : ?>
					<li><a href="<?php echo esc_url( (string) get_term_link( $ppclassifieds_term ) ); ?>"><?php echo esc_html( $ppclassifieds_term->name ); ?></a></li>
				<?php endforeach; ?>
				<?php foreach ( $ppclassifieds_locs as $ppclassifieds_term ) : ?>
					<li><a href="<?php echo esc_url( (string) get_term_link( $ppclassifieds_term ) ); ?>"><?php echo wp_kses( $ppclassifieds_icon( 'pin' ), $ppclassifieds_svg ); ?> <?php echo esc_html( $ppclassifieds_term->name ); ?></a></li>
				<?php endforeach; ?>
				<?php if ( null !== $ppclassifieds_open ) : ?>
					<li><span class="ppd-badge <?php echo $ppclassifieds_open ? 'is-open' : 'is-closed'; ?>"><?php echo $ppclassifieds_open ? esc_html__( 'Open now', 'premiumpress-classifieds' ) : esc_html__( 'Closed now', 'premiumpress-classifieds' ); ?></span></li>
				<?php endif; ?>
				<?php /* translators: %s: date */ ?>
				<li class="ppd-single__date"><?php echo esc_html( sprintf( __( 'Listed %s', 'premiumpress-classifieds' ), get_the_date( '', $ppclassifieds_id ) ) ); ?></li>
			</ul>
		</div>

		<aside class="ppd-single__side">
			<div class="ppd-sidecard">
				<?php if ( $ppclassifieds_point ) : ?>
					<?php echo PPClassifieds_Map::markup( array( $ppclassifieds_point ), 'ppd-map--single', __( 'Location map', 'premiumpress-classifieds' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in markup(). ?>
				<?php endif; ?>
				<?php if ( $ppclassifieds_address || $ppclassifieds_phone || $ppclassifieds_email || $ppclassifieds_website || '' !== $ppclassifieds_place ) : ?>
					<ul class="ppd-sidecard__rows">
						<?php if ( $ppclassifieds_address || '' !== $ppclassifieds_place ) : ?>
							<li><?php echo wp_kses( $ppclassifieds_icon( 'pin' ), $ppclassifieds_svg ); ?><span><?php echo esc_html( $ppclassifieds_address ? $ppclassifieds_address : $ppclassifieds_place ); ?></span></li>
						<?php endif; ?>
						<?php if ( $ppclassifieds_phone ) : ?>
							<li><?php echo wp_kses( $ppclassifieds_icon( 'phone' ), $ppclassifieds_svg ); ?><a href="<?php echo esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $ppclassifieds_phone ) ); ?>"><?php echo esc_html( $ppclassifieds_phone ); ?></a></li>
						<?php endif; ?>
						<?php if ( $ppclassifieds_email ) : ?>
							<li><?php echo wp_kses( $ppclassifieds_icon( 'mail' ), $ppclassifieds_svg ); ?><a href="<?php echo esc_url( 'mailto:' . antispambot( sanitize_email( $ppclassifieds_email ) ) ); ?>"><?php echo esc_html( antispambot( sanitize_email( $ppclassifieds_email ) ) ); ?></a></li>
						<?php endif; ?>
						<?php if ( $ppclassifieds_website ) : ?>
							<li><?php echo wp_kses( $ppclassifieds_icon( 'globe' ), $ppclassifieds_svg ); ?><a href="<?php echo esc_url( $ppclassifieds_website ); ?>" rel="nofollow ugc noopener" target="_blank"><?php echo esc_html( (string) preg_replace( '#^https?://(www\.)?#', '', untrailingslashit( $ppclassifieds_website ) ) ); ?></a></li>
						<?php endif; ?>
					</ul>
				<?php endif; ?>
				<div class="ppd-sidecard__buttons">
					<?php if ( $ppclassifieds_canmsg ) : ?>
						<a class="ppd-button wp-element-button ppd-button--block" href="#ppd-contact"><?php echo wp_kses( $ppclassifieds_icon( 'chat' ), $ppclassifieds_svg ); ?> <?php esc_html_e( 'Send a message', 'premiumpress-classifieds' ); ?></a>
					<?php endif; ?>
					<?php if ( $ppclassifieds_point || $ppclassifieds_address ) : ?>
						<?php $ppclassifieds_to = $ppclassifieds_point ? $ppclassifieds_point['lat'] . ',' . $ppclassifieds_point['lng'] : $ppclassifieds_address; ?>
						<a class="ppd-button ppd-button--ghost ppd-button--block" href="<?php echo esc_url( 'https://www.openstreetmap.org/directions?to=' . rawurlencode( (string) $ppclassifieds_to ) ); ?>" target="_blank" rel="noopener nofollow"><?php echo wp_kses( $ppclassifieds_icon( 'nav' ), $ppclassifieds_svg ); ?> <?php esc_html_e( 'Get directions', 'premiumpress-classifieds' ); ?></a>
					<?php endif; ?>
				</div>
			</div>
		</aside>

		<div class="ppd-single__body">
			<section class="ppd-sec">
				<h2 class="ppd-sec__title"><?php esc_html_e( 'Overview', 'premiumpress-classifieds' ); ?></h2>
				<div class="ppd-sec__box ppd-single__content">
					<?php echo $args['content']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already-filtered post content. ?>
				</div>
			</section>

			<?php if ( $ppclassifieds_details ) : ?>
				<section class="ppd-sec">
					<h2 class="ppd-sec__title"><?php esc_html_e( 'Details', 'premiumpress-classifieds' ); ?></h2>
					<dl class="ppd-facts">
						<?php foreach ( $ppclassifieds_details as $ppclassifieds_label => $ppclassifieds_value ) : ?>
							<div class="ppd-fact"><dt><?php echo esc_html( $ppclassifieds_label ); ?></dt><dd><?php echo esc_html( $ppclassifieds_value ); ?></dd></div>
						<?php endforeach; ?>
					</dl>
				</section>
			<?php endif; ?>

			<?php if ( $ppclassifieds_hours ) : ?>
				<section class="ppd-sec">
					<h2 class="ppd-sec__title"><?php esc_html_e( 'Opening hours', 'premiumpress-classifieds' ); ?></h2>
					<div class="ppd-sec__box">
						<table class="ppd-hours-table">
							<tbody>
								<?php
								$ppclassifieds_today = strtolower( current_datetime()->format( 'D' ) );
								foreach ( PPClassifieds_Meta::days() as $ppclassifieds_day => $ppclassifieds_label ) :
									$ppclassifieds_d = $ppclassifieds_hours[ $ppclassifieds_day ] ?? array();
									?>
									<tr<?php echo $ppclassifieds_day === $ppclassifieds_today ? ' class="is-today"' : ''; ?>>
										<th scope="row"><?php echo esc_html( $ppclassifieds_label ); ?></th>
										<td>
											<?php
											if ( empty( $ppclassifieds_d['open'] ) ) {
												esc_html_e( 'Closed', 'premiumpress-classifieds' );
											} elseif ( ! empty( $ppclassifieds_d['h24'] ) ) {
												esc_html_e( 'Open 24 hours', 'premiumpress-classifieds' );
											} else {
												echo esc_html( implode( ', ', array_map( array( 'PPClassifieds_Listing', 'format_range' ), $ppclassifieds_d['ranges'] ) ) );
											}
											?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</section>
			<?php endif; ?>

			<?php echo PPClassifieds_Engage::reviews_html( $ppclassifieds_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template escapes. ?>

			<?php do_action( 'ppclassifieds_single_after_content', $ppclassifieds_id ); ?>

			<?php echo PPClassifieds_Frontend::template( 'listing-forms', array( 'post_id' => $ppclassifieds_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template escapes. ?>
		</div>
	</div>

	<?php if ( $ppclassifieds_related ) : ?>
		<section class="ppd-related">
			<?php /* translators: %s: plural item name, lowercase */ ?>
			<h2 class="ppd-related__title"><?php echo esc_html( sprintf( __( 'Related %s', 'premiumpress-classifieds' ), mb_strtolower( (string) $ppclassifieds_p['plural'] ) ) ); ?></h2>
			<div class="ppd-grid-list" style="--ppd-cols:4">
				<?php foreach ( $ppclassifieds_related as $ppclassifieds_rel ) : ?>
					<?php
					echo PPClassifieds_Frontend::template( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template escapes.
						'card',
						array(
							'post_id' => (int) $ppclassifieds_rel->ID,
							'excerpt' => true,
						)
					);
					?>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endif; ?>
</div>
