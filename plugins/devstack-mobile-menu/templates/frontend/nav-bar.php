<?php
/**
 * Template: Frontend Navigation Bar
 *
 * This template can be overridden by placing a file at:
 * {your-theme}/devstack-mobile-menu/frontend/nav-bar.php
 *
 * Variables available:
 *   @var array<int, array<string, mixed>>  $items    Prepared menu items.
 *   @var string                            $layout   Active layout slug.
 *   @var DSMobileMenu\Core\Renderer        $renderer Renderer helper instance.
 *
 * @package DSMobileMenu
 * @since   1.0.0
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template-scoped variables, not globals.

if ( empty( $items ) || ! is_array( $items ) ) {
	return;
}

$nav_classes = $renderer->get_nav_classes( $layout );

/**
 * Fires before the navigation bar wrapper is output.
 *
 * @since 1.0.0
 * @param array  $items  The menu items.
 * @param string $layout The active layout.
 */
do_action( 'dsmm_before_nav_bar', $items, $layout );
?>
<nav
	id="dsmm-nav"
	class="<?php echo esc_attr( $nav_classes ); ?>"
	role="navigation"
	aria-label="<?php esc_attr_e( 'Mobile Bottom Navigation', 'devstack-mobile-menu' ); ?>"
	data-layout="<?php echo esc_attr( $layout ); ?>"
>
	<?php
	/**
	 * Fires inside the navigation bar, before the unordered list.
	 *
	 * @since 1.0.0
	 */
	do_action( 'dsmm_nav_bar_start' );
	?>
	<ul class="dsmm-nav__list" role="list">
		<?php foreach ( $items as $item ) :
			$is_active = $renderer->is_current_url( $item['url'] ?? '' );
			$renderer->render_item( $item, $is_active );
		endforeach; ?>
	</ul>
	<?php
	/**
	 * Fires inside the navigation bar, after the unordered list.
	 *
	 * @since 1.0.0
	 */
	do_action( 'dsmm_nav_bar_end' );
	?>
</nav>
<?php
/**
 * Fires after the navigation bar wrapper is output.
 *
 * @since 1.0.0
 * @param array  $items  The menu items.
 * @param string $layout The active layout.
 */
do_action( 'dsmm_after_nav_bar', $items, $layout );
?>

