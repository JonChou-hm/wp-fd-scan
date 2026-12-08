<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- this file
// is never executed directly; WordPress's own core template loader always includes it from inside
// a function (via the template_include filter), so every variable below is local to that function's
// scope, not a true global, despite appearing at this file's top level.
/**
 * Default archive template for the "Name" post type. There is exactly
 * ONE results area on this page (#wpned-archive-results): it starts out
 * server-rendered (real pagination, works with no JS and is fully
 * crawlable), and once a visitor types a search, changes a filter, or
 * clicks a letter, the same area is updated in place via AJAX - so
 * there is never a separate "search results" panel duplicating what
 * the main listing already shows. A theme can override this file with
 * its own archive-wpned_name.php.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

WPNED_Templates::render_header();

$preserved_args = array();
if ( ! empty( $_GET['wpned_letter'] ) ) {
	$preserved_args['wpned_letter'] = rawurlencode( sanitize_text_field( wp_unslash( $_GET['wpned_letter'] ) ) ); // add_args() does not encode, and the letter may be multi-byte
}
if ( ! empty( $_GET['wpned_orderby'] ) ) {
	$preserved_args['wpned_orderby'] = sanitize_key( wp_unslash( $_GET['wpned_orderby'] ) );
}
?>

<main id="wpned-archive-names" class="wpned-archive wpned-page-shell">
	<header class="wpned-archive-header">
		<?php echo wp_kses( WPNED_Breadcrumbs::render( WPNED_Breadcrumbs::trail() ), WPNED_Kses::allowed_html() ); ?>
		<h1 class="wpned-archive-title"><?php esc_html_e( 'Browse Names', 'estasoft-name-catalog' ); ?></h1>
	</header>

	<?php echo do_shortcode( '[wpned_search target="#wpned-archive-results"]' ); ?>
	<?php echo do_shortcode( '[wpned_az target="#wpned-archive-results"]' ); ?>

	<?php $wpned_total = isset( $GLOBALS['wp_query'] ) ? (int) $GLOBALS['wp_query']->found_posts : 0; ?>
	<div id="wpned-archive-results" class="wpned-archive-results"<?php echo $wpned_total > 0 ? ' data-total="' . esc_attr( $wpned_total ) . '"' : ''; ?>>
		<?php if ( have_posts() ) : ?>
			<?php
			$rows = array();
			while ( have_posts() ) :
				the_post();
				$rows[] = array(
					'id'    => get_the_ID(),
					'title' => get_the_title(),
					'link'  => get_permalink(),
				);
			endwhile;

			echo wp_kses( WPNED_Shortcodes::render_ranked_grid( $rows, WPNED_Settings::get( 'default_columns', 3 ) ), WPNED_Kses::allowed_html() );
			?>

			<nav class="wpned-pagination" aria-label="<?php esc_attr_e( 'Names pagination', 'estasoft-name-catalog' ); ?>">
				<?php
				echo wp_kses_post(
					paginate_links(
						array(
							'prev_text' => __( '&laquo; Previous', 'estasoft-name-catalog' ),
							'next_text' => __( 'Next &raquo;', 'estasoft-name-catalog' ),
							'add_args'  => $preserved_args,
						)
					)
				);
				?>
			</nav>
		<?php else : ?>
			<p class="wpned-no-results"><?php esc_html_e( 'No names found.', 'estasoft-name-catalog' ); ?></p>
		<?php endif; ?>
	</div>
</main>

<?php
WPNED_Templates::render_footer();
