<?php
/**
 * Category, location and tag pages on classic themes: the theme's header and
 * footer around the directory's own search and card grid, already filtered to
 * that term. Block themes use templates/block/archive-listing.html instead.
 *
 * Override by copying to yourtheme/ppclassifieds/archive-listing.php, or give
 * the theme its own taxonomy-listing_category.php (that one always wins).
 *
 * @package PremiumPress
 */

defined( 'ABSPATH' ) || exit;

get_header();
$ppclassifieds_term = PPClassifieds_Search::archive_term();
?>
<main id="primary" class="ppd-archive">
	<?php if ( $ppclassifieds_term ) : ?>
		<header class="ppd-archive__head">
			<h1 class="ppd-archive__title"><?php echo esc_html( $ppclassifieds_term->name ); ?></h1>
			<?php if ( '' !== trim( $ppclassifieds_term->description ) ) : ?>
				<div class="ppd-archive__desc"><?php echo wp_kses_post( wpautop( $ppclassifieds_term->description ) ); ?></div>
			<?php endif; ?>
		</header>
	<?php endif; ?>
	<?php echo PPClassifieds_Search::render( array() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render(). ?>
</main>
<?php
get_footer();
