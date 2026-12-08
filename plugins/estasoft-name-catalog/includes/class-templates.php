<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Supplies templates for single names, the names archive, and the
 * gender/origin taxonomy pages - always letting the active theme
 * override any of them first.
 */
class WPNED_Templates {

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_filter( 'single_template', array( $this, 'load_single_template' ) );
		add_filter( 'archive_template', array( $this, 'load_archive_template' ) );
		add_filter( 'taxonomy_template', array( $this, 'load_taxonomy_template' ) );
	}

	/**
	 * Whether plugin pages should render a block theme's real header and
	 * footer. Templates that call get_header()/get_footer() on a BLOCK
	 * theme get WordPress's legacy fallback header/footer instead (which
	 * is why content could not line up with the site's actual logo/menu
	 * header). Filterable, and switchable off in Settings.
	 *
	 * @return bool
	 */
	public static function use_block_layout() {
		$use = function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() && function_exists( 'block_template_part' );

		if ( $use && class_exists( 'WPNED_Settings' ) ) {
			$use = (bool) WPNED_Settings::get( 'use_block_layout', true );
		}

		return (bool) apply_filters( 'wpned_use_block_layout', $use );
	}

	/**
	 * Drop-in replacement for get_header() in this plugin's templates.
	 */
	public static function render_header() {
		if ( ! self::use_block_layout() ) {
			get_header();
			return;
		}
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<div class="wp-site-blocks">
<?php block_template_part( 'header' ); ?>
<?php
	}

	/**
	 * Drop-in replacement for get_footer() in this plugin's templates.
	 */
	public static function render_footer() {
		if ( ! self::use_block_layout() ) {
			get_footer();
			return;
		}
		block_template_part( 'footer' );
		?>
</div>
<?php wp_footer(); ?>
</body>
</html>
<?php
	}

	public function load_single_template( $template ) {
		$post = get_queried_object();

		if ( ! $post instanceof WP_Post || 'wpned_name' !== $post->post_type ) {
			return $template;
		}

		return $this->resolve_template( 'single-wpned_name.php', 'single-name.php', $template );
	}

	public function load_archive_template( $template ) {
		if ( ! is_post_type_archive( 'wpned_name' ) ) {
			return $template;
		}

		return $this->resolve_template( 'archive-wpned_name.php', 'archive-name.php', $template );
	}

	public function load_taxonomy_template( $template ) {
		if ( ! is_tax( WPNED_Taxonomies::browse_taxonomies() ) ) {
			return $template;
		}

		$term          = get_queried_object();
		$taxonomy_slug = ( $term instanceof WP_Term ) ? $term->taxonomy : '';

		return $this->resolve_template(
			array( 'taxonomy-' . $taxonomy_slug . '.php', 'taxonomy-name.php' ),
			'taxonomy-name.php',
			$template
		);
	}

	/**
	 * Shared resolution logic: theme override(s) first, then the
	 * plugin's own bundled template, then whatever WordPress already
	 * decided (final fallback).
	 *
	 * @param string|array $theme_files One or more theme filenames to look for, in priority order.
	 * @param string       $plugin_file Filename inside the plugin's templates/ directory.
	 * @param string       $default     The template WordPress would otherwise use.
	 * @return string
	 */
	private function resolve_template( $theme_files, $plugin_file, $default ) {
		$theme_override = locate_template( (array) $theme_files );
		if ( $theme_override ) {
			return $theme_override;
		}

		$plugin_template = WPNED_PLUGIN_DIR . 'templates/' . $plugin_file;
		if ( file_exists( $plugin_template ) ) {
			return $plugin_template;
		}

		return $default;
	}
}
