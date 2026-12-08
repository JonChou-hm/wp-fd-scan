<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- this file
// is never executed directly; WordPress's own core template loader always includes it from inside
// a function (via the template_include filter), so every variable below is local to that function's
// scope, not a true global, despite appearing at this file's top level.
/**
 * Default taxonomy template, used for both the Gender and Origin
 * taxonomies. Same one-results-area design as archive-name.php - see
 * that file's docblock for why. On a gender page the gender dropdown
 * is hidden (you're already filtered to it) and every AJAX request is
 * locked to that term server-side; same for origin. A theme can
 * override this with its own taxonomy-wpned_gender.php /
 * taxonomy-wpned_origin.php / taxonomy-name.php.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

WPNED_Templates::render_header();

$term      = get_queried_object();
$term_name = ( $term instanceof WP_Term ) ? $term->name : '';
$term_slug = ( $term instanceof WP_Term ) ? $term->slug : '';
$taxonomy  = ( $term instanceof WP_Term ) ? $term->taxonomy : '';

if ( 'wpned_gender' === $taxonomy ) {
	/* translators: %s: term name, e.g. "Boy" */
	$heading     = sprintf( __( '%s Names', 'estasoft-name-catalog' ), $term_name );
	$search_atts = sprintf( 'fixed_gender="%s"', esc_attr( $term_slug ) );
} elseif ( 'wpned_root' === $taxonomy ) {
	/* translators: %s: root name, e.g. "Roj" */
	$heading     = sprintf( __( 'Names Built from the Root "%s"', 'estasoft-name-catalog' ), $term_name );
	$search_atts = sprintf( 'fixed_root="%s"', esc_attr( $term_slug ) );
} else {
	/* translators: %s: origin name, e.g. "Kurdish" */
	$heading     = sprintf( __( 'Names of %s Origin', 'estasoft-name-catalog' ), $term_name );
	$search_atts = sprintf( 'fixed_origin="%s"', esc_attr( $term_slug ) );
}

// Preserve our custom filters (letter, popularity sort) across pagination links.
$preserved_args = array();
if ( ! empty( $_GET['wpned_letter'] ) ) {
	$preserved_args['wpned_letter'] = rawurlencode( sanitize_text_field( wp_unslash( $_GET['wpned_letter'] ) ) ); // add_args() does not encode, and the letter may be multi-byte
}
if ( ! empty( $_GET['wpned_orderby'] ) ) {
	$preserved_args['wpned_orderby'] = sanitize_key( wp_unslash( $_GET['wpned_orderby'] ) );
}
?>

<main id="wpned-taxonomy-names" class="wpned-archive wpned-page-shell">
	<nav class="wpned-breadcrumbs" aria-label="<?php esc_attr_e( 'Breadcrumb', 'estasoft-name-catalog' ); ?>">
		<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Home', 'estasoft-name-catalog' ); ?></a>
		<span aria-hidden="true"> / </span>
		<span class="wpned-breadcrumb-current"><?php echo esc_html( $heading ); ?></span>
	</nav>

	<header class="wpned-archive-header">
		<?php echo wp_kses( WPNED_Breadcrumbs::render( WPNED_Breadcrumbs::trail() ), WPNED_Kses::allowed_html() ); ?>
		<h1 class="wpned-archive-title"><?php echo esc_html( $heading ); ?></h1>
	</header>

	<?php echo do_shortcode( '[wpned_search target="#wpned-archive-results" ' . $search_atts . ']' ); ?>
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
