<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Academy\Helper;


foreach ( $menu_lists as $academy_endpoint => $menu ) : // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	if ( ! $menu['public'] ) { // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		continue;
	}
	?>
	<li class="academy-dashboard-menu__item-<?php echo esc_attr( $academy_endpoint ); ?> <?php echo get_query_var( 'academy_dashboard_page' ) === $academy_endpoint || ( get_query_var( 'academy_dashboard_page' ) === '' && 'index' === $academy_endpoint ) ? 'academy-dashboard-menu__item-current' : ''; ?>">
		<a href="<?php echo esc_url( isset( $menu['permalink'] ) ? $menu['permalink'] : Helper::get_frontend_dashboard_endpoint_url( $academy_endpoint ) ); ?>">
			<i class="<?php echo esc_attr( $menu['icon'] ); ?>"></i>
				<span class="academy-dashboard-menu__item-label"><?php echo esc_html( $menu['label'] ); ?></span>
			<?php
			if ( isset( $menu['child_items'] ) ) :
				?>
				<?php
				endif;
			?>
		</a>
		<?php
		if ( isset( $menu['child_items'] ) ) :
			?>
		<span class="academy-icon academy-icon--angle-right menu-icon"></span>
		<ul class="academy-dashboard-submenu" id="academy-<?php echo esc_attr( $academy_endpoint ); ?>-submenu">
			<li class="academy-dashboard-menu__child-item-<?php echo esc_attr( $academy_endpoint ); ?> <?php echo get_query_var( 'academy_dashboard_page' ) === $academy_endpoint && get_query_var( 'academy_dashboard_sub_page' ) === '' ? 'academy-dashboard-menu__item-current' : ''; ?>">
				<a href="<?php echo esc_url( Helper::get_frontend_dashboard_endpoint_url( $academy_endpoint ) ); ?>">
				<span>
				<?php
				// A parent can name this link itself; "All Campus" is not English.
				echo isset( $menu['all_label'] )
					? esc_html( $menu['all_label'] )
					: sprintf( /* translators: %s: dashboard menu label. */ esc_html__( 'All %s', 'academy' ), esc_html( $menu['label'] ) );
				?>
				</span>
				</a>
			</li>
			<?php
			foreach ( $menu['child_items'] as $academy_child_endpoint => $academy_child_menu ) :
				?>
			<li class="academy-dashboard-menu__child-item<?php echo esc_attr( $academy_endpoint . '-' . $academy_child_endpoint ); ?> <?php echo get_query_var( 'academy_dashboard_sub_page' ) === $academy_child_endpoint ? 'academy-dashboard-menu__item-current' : ''; ?>">
				<a href="<?php echo esc_url( Helper::get_frontend_dashboard_endpoint_url( $academy_endpoint . '/' . $academy_child_endpoint ) ); ?>"> 
					<span><?php echo esc_html( $academy_child_menu['label'] ); ?></span>    
				</a>
			</li>
					<?php
				endforeach;
			?>
		</ul>
		<?php endif; ?>
	</li>
	<?php
endforeach;

