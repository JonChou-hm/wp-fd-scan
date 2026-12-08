<?php
/**
 * A seller's public store page: banner, logo, badges, follow / message, where to find them, then Products (search,
 * category, sort), Reviews and About tabs. Works with classic themes (get_header / get_footer) and block themes (the
 * theme's own header and footer parts).
 *
 * @package JoyvoMarketplace
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$jvmk_vendor = JVMK_Store::current_vendor();
$jvmk_store  = JVMK_Vendor::store( $jvmk_vendor );
$jvmk_page   = max( 1, (int) get_query_var( 'paged' ) );
$jvmk_query  = JVMK_Store::products( $jvmk_vendor, $jvmk_page );
$jvmk_name   = JVMK_Vendor::store_name( $jvmk_vendor );
$jvmk_block  = function_exists( 'wp_is_block_theme' ) && wp_is_block_theme();
$jvmk_url    = JVMK_Vendor::store_url( $jvmk_vendor );
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- public, read-only page filters.
$jvmk_view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'products';
$jvmk_view = in_array( $jvmk_view, array( 'products', 'reviews', 'about' ), true ) ? $jvmk_view : 'products';
$jvmk_sq   = isset( $_GET['sq'] ) ? sanitize_text_field( wp_unslash( $_GET['sq'] ) ) : '';
$jvmk_scat = isset( $_GET['scat'] ) ? sanitize_title( wp_unslash( $_GET['scat'] ) ) : '';
$jvmk_sort = isset( $_GET['sort'] ) ? sanitize_key( wp_unslash( $_GET['sort'] ) ) : '';
// phpcs:enable WordPress.Security.NonceVerification.Recommended
$jvmk_rating  = JVMK_More::store_rating( $jvmk_vendor );
$jvmk_reviews = 'reviews' === $jvmk_view ? JVMK_Pro::store_reviews( $jvmk_vendor ) : array();

if ( $jvmk_block ) {
	?><!doctype html>
<html <?php language_attributes(); ?>>
<head><meta charset="<?php bloginfo( 'charset' ); ?>" /><meta name="viewport" content="width=device-width, initial-scale=1" /><?php wp_head(); ?></head>
<body <?php body_class( 'jvmk-store-body' ); ?>>
	<?php
	wp_body_open();
	echo '<header class="wp-block-template-part">';
	block_template_part( 'header' );
	echo '</header>';
} else {
	get_header();
}
?>
<main class="jvmk-store jvmk-sf">
	<header class="jvmk-sf-hero">
		<div class="jvmk-sf-banner">
			<?php
			if ( $jvmk_store['banner'] ) {
				echo wp_get_attachment_image( $jvmk_store['banner'], 'full', false, array( 'alt' => '' ) );
			}
			?>
		</div>
		<div class="jvmk-sf-id">
			<?php
			if ( $jvmk_store['logo'] ) {
				echo wp_get_attachment_image( $jvmk_store['logo'], 'thumbnail', false, array( 'class' => 'jvmk-sf-logo', 'alt' => '' ) );
			} else {
				echo '<span class="jvmk-sf-logo jvmk-initial">' . esc_html( mb_substr( $jvmk_name, 0, 1 ) ) . '</span>';
			}
			?>
			<div class="jvmk-sf-title">
				<h1><?php echo esc_html( $jvmk_name ); ?></h1>
				<?php do_action( 'jvmk_store_header', $jvmk_vendor ); ?>
			</div>
		</div>
		<?php if ( ! empty( $jvmk_store['vacation'] ) ) : ?>
			<p class="jvmk-vacation"><?php esc_html_e( 'This store is on a break - you can browse, but orders are paused.', 'joyvo-marketplace' ); ?></p>
		<?php endif; ?>
	</header>

	<nav class="jvmk-sf-tabs" aria-label="<?php esc_attr_e( 'Store', 'joyvo-marketplace' ); ?>">
		<?php
		$jvmk_tabs = array(
			'products' => __( 'Products', 'joyvo-marketplace' ),
			/* translators: %d: reviews */
			'reviews'  => sprintf( __( 'Reviews (%d)', 'joyvo-marketplace' ), (int) $jvmk_rating['count'] ),
			'about'    => __( 'About', 'joyvo-marketplace' ),
		);
		foreach ( $jvmk_tabs as $jvmk_k => $jvmk_label ) {
			printf(
				'<a class="%s" href="%s"%s>%s</a>',
				esc_attr( $jvmk_k === $jvmk_view ? 'is-on' : '' ),
				esc_url( 'products' === $jvmk_k ? $jvmk_url : add_query_arg( 'view', $jvmk_k, $jvmk_url ) ),
				$jvmk_k === $jvmk_view ? ' aria-current="page"' : '',
				esc_html( $jvmk_label )
			);
		}
		?>
	</nav>

	<?php if ( 'products' === $jvmk_view ) : ?>
		<form class="jvmk-sf-bar" method="get" action="<?php echo esc_url( $jvmk_url ); ?>">
			<input type="search" name="sq" value="<?php echo esc_attr( $jvmk_sq ); ?>" placeholder="<?php esc_attr_e( 'Search this store', 'joyvo-marketplace' ); ?>" />
			<?php
			$jvmk_cats = JVMK_Pro::store_categories( $jvmk_vendor );
			if ( $jvmk_cats ) :
				?>
				<select name="scat" onchange="this.form.submit()">
					<option value=""><?php esc_html_e( 'All categories', 'joyvo-marketplace' ); ?></option>
					<?php foreach ( $jvmk_cats as $jvmk_cat ) : ?>
						<option value="<?php echo esc_attr( $jvmk_cat->slug ); ?>" <?php selected( $jvmk_scat, $jvmk_cat->slug ); ?>><?php echo esc_html( $jvmk_cat->name ); ?></option>
					<?php endforeach; ?>
				</select>
			<?php endif; ?>
			<select name="sort" onchange="this.form.submit()">
				<option value=""><?php esc_html_e( 'Newest', 'joyvo-marketplace' ); ?></option>
				<option value="popular" <?php selected( $jvmk_sort, 'popular' ); ?>><?php esc_html_e( 'Best selling', 'joyvo-marketplace' ); ?></option>
				<option value="price" <?php selected( $jvmk_sort, 'price' ); ?>><?php esc_html_e( 'Price: low to high', 'joyvo-marketplace' ); ?></option>
				<option value="price-desc" <?php selected( $jvmk_sort, 'price-desc' ); ?>><?php esc_html_e( 'Price: high to low', 'joyvo-marketplace' ); ?></option>
			</select>
			<button type="submit" class="jvmk-btn"><?php esc_html_e( 'Search', 'joyvo-marketplace' ); ?></button>
		</form>
		<?php if ( $jvmk_query->have_posts() ) : ?>
			<h2 class="jvmk-sf-h2">
				<?php
				/* translators: %d: products */
				echo esc_html( sprintf( _n( '%d product', '%d products', (int) $jvmk_query->found_posts, 'joyvo-marketplace' ), (int) $jvmk_query->found_posts ) );
				?>
			</h2>
			<ul class="jvmk-sf-grid">
				<?php
				while ( $jvmk_query->have_posts() ) {
					$jvmk_query->the_post();
					$jvmk_p = wc_get_product( get_the_ID() );
					if ( ! $jvmk_p ) {
						continue;
					}
					echo wp_kses( '<li class="jvmk-sf-card"><a href="' . esc_url( get_permalink() ) . '"><span class="jvmk-sf-img">' . $jvmk_p->get_image( 'woocommerce_thumbnail' ) . ( $jvmk_p->is_on_sale() ? '<em class="jvmk-sf-sale">' . esc_html__( 'Sale', 'joyvo-marketplace' ) . '</em>' : '' ) . '</span>', JVMK_Dashboard::kses_ui() );
					echo '<span class="jvmk-sf-name">' . esc_html( $jvmk_p->get_name() ) . '</span><span class="jvmk-sf-price">' . wp_kses_post( $jvmk_p->get_price_html() ) . '</span>';
					if ( $jvmk_p->get_average_rating() > 0 ) {
						echo '<span class="jvmk-sf-stars">&#9733; ' . esc_html( number_format_i18n( (float) $jvmk_p->get_average_rating(), 1 ) ) . '</span>';
					}
					echo '</a></li>';
				}
				?>
			</ul>
			<nav class="jvmk-pages">
				<?php
				echo wp_kses_post(
					paginate_links(
						array(
							'base'     => trailingslashit( $jvmk_url ) . 'page/%#%/',
							'format'   => '',
							'current'  => $jvmk_page,
							'total'    => (int) $jvmk_query->max_num_pages,
							'add_args' => array_filter( array( 'sq' => $jvmk_sq, 'scat' => $jvmk_scat, 'sort' => $jvmk_sort ) ),
						)
					)
				);
				?>
			</nav>
			<?php wp_reset_postdata(); ?>
		<?php else : ?>
			<p class="jvmk-empty"><?php echo esc_html( '' !== $jvmk_sq || '' !== $jvmk_scat ? __( 'Nothing here matches - try another search.', 'joyvo-marketplace' ) : __( 'No products here yet.', 'joyvo-marketplace' ) ); ?></p>
		<?php endif; ?>

	<?php elseif ( 'reviews' === $jvmk_view ) : ?>
		<section class="jvmk-sf-reviews">
			<?php if ( $jvmk_rating['count'] ) : ?>
				<div class="jvmk-sf-score"><strong><?php echo esc_html( number_format_i18n( (float) $jvmk_rating['avg'], 1 ) ); ?></strong><?php echo wp_kses( JVMK_Pro::stars( $jvmk_rating['avg'] ), JVMK_Dashboard::kses_ui() ); ?><span>
				<?php
				/* translators: %d: reviews */
				echo esc_html( sprintf( _n( 'from %d review', 'from %d reviews', (int) $jvmk_rating['count'], 'joyvo-marketplace' ), (int) $jvmk_rating['count'] ) );
				?>
				</span></div>
			<?php endif; ?>
			<?php foreach ( $jvmk_reviews as $jvmk_c ) : ?>
				<article class="jvmk-sf-review">
					<header><strong><?php echo esc_html( $jvmk_c->comment_author ); ?></strong><?php echo wp_kses( JVMK_Pro::stars( (int) get_comment_meta( $jvmk_c->comment_ID, 'rating', true ) ), JVMK_Dashboard::kses_ui() ); ?><time><?php echo esc_html( get_comment_date( '', $jvmk_c ) ); ?></time></header>
					<p><?php echo esc_html( wp_strip_all_tags( $jvmk_c->comment_content ) ); ?></p>
					<a href="<?php echo esc_url( get_permalink( $jvmk_c->comment_post_ID ) ); ?>"><?php echo esc_html( get_the_title( $jvmk_c->comment_post_ID ) ); ?></a>
				</article>
			<?php endforeach; ?>
			<?php if ( ! $jvmk_reviews ) : ?>
				<p class="jvmk-empty"><?php esc_html_e( 'No reviews yet.', 'joyvo-marketplace' ); ?></p>
			<?php endif; ?>
		</section>

	<?php else : ?>
		<section class="jvmk-sf-about-tab">
			<?php if ( $jvmk_store['about'] ) : ?>
				<div class="jvmk-sf-about"><h2 class="jvmk-sf-h2"><?php esc_html_e( 'About us', 'joyvo-marketplace' ); ?></h2><?php echo wp_kses_post( wpautop( $jvmk_store['about'] ) ); ?></div>
			<?php endif; ?>
			<?php
			$jvmk_extra = JVMK_Pro::extra( $jvmk_vendor );
			if ( $jvmk_extra['address'] || $jvmk_extra['city'] || $jvmk_extra['hours'] ) :
				?>
				<div class="jvmk-sf-policies"><h2 class="jvmk-sf-h2"><?php esc_html_e( 'Visit or contact', 'joyvo-marketplace' ); ?></h2>
					<p><?php echo esc_html( trim( $jvmk_extra['address'] . ( $jvmk_extra['address'] && $jvmk_extra['city'] ? ', ' : '' ) . $jvmk_extra['city'] ) ); ?></p>
					<?php if ( $jvmk_extra['hours'] ) : ?>
						<p><?php echo esc_html( $jvmk_extra['hours'] ); ?></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<?php if ( $jvmk_store['policies'] ) : ?>
				<section class="jvmk-sf-policies">
					<h2 class="jvmk-sf-h2"><?php esc_html_e( 'Store policies', 'joyvo-marketplace' ); ?></h2>
					<?php echo wp_kses_post( wpautop( $jvmk_store['policies'] ) ); ?>
				</section>
			<?php endif; ?>
		</section>
	<?php endif; ?>
</main>
<?php
if ( $jvmk_block ) {
	echo '<footer class="wp-block-template-part">';
	block_template_part( 'footer' );
	echo '</footer>';
	wp_footer();
	echo '</body></html>';
} else {
	get_footer();
}
