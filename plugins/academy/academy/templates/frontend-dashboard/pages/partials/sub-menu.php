<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<div class="academy_dashboard-tabs">
	<?php
	foreach ( $menu as $academy_menu_slug => $academy_menu_label ) :
		$academy_current_url = get_site_url() . ( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '' );
		$academy_endpoint_url = \Academy\Helper::get_frontend_dashboard_endpoint_url( $academy_menu_slug );
		$academy_class = ( $academy_current_url === $academy_endpoint_url ) ? 'academy_dashboard-tabs__selected' : '';
		?>
	<a 
		class="academy_dashboard-tabs__tab <?php echo esc_html( $academy_class ); ?>" 
		role="presentation"
		href="<?php echo esc_url( $academy_endpoint_url ); ?>"
	><?php echo esc_html( $academy_menu_label ); ?></a>
		<?php
		endforeach;
	?>
</div>
