<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

if ( 0 === count( $tabs_nav ) ) {
	return;
}
?>
<div class="academy-single-course__content-item academy-single-course__content-item--additional-info">
	<ul class="academy-tabs-nav">
		<?php
			$academy_nav_count = 0;
		foreach ( $tabs_nav as $academy_nav_key => $academy_nav_name ) {
			$academy_class_name = '';
			if ( 0 === $academy_nav_count ) {
				$academy_class_name = 'active';
				++$academy_nav_count;
			} ?>
				<li class="<?php echo esc_attr( $academy_class_name ); ?>"><a href="<?php echo esc_url( '#' . $academy_nav_key ); ?>"><?php echo esc_html( $academy_nav_name ); ?></a></li>
				<?php
		}
		?>
	</ul>
	<div class="academy-tabs-content">
		<?php
		foreach ( $tabs_content as $academy_tab_id => $academy_tab_contents ) {
			?>
			<div id="<?php echo esc_attr( $academy_tab_id ); ?>">
				<ul class="academy-lists">
				<?php
				if ( is_array( $academy_tab_contents ) ) {
					foreach ( $academy_tab_contents as $academy_tab_content ) {
						?>
						<li>
							<i class="academy-icon academy-icon--check"></i>
							<span> <?php echo esc_html( $academy_tab_content ); ?></span>
						</li>
						<?php
					}
				} ?>
				</ul>
			</div>
			<?php
		}
		?>
	</div>
</div>
