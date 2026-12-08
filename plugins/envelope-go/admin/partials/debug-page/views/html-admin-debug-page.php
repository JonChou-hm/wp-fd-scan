<?php defined( 'WPINC' ) || exit;

/**
 * Debug page.
 * 
 * @version    0.1.0 (10-04-2026)
 * @package    ENGO
 * @subpackage ENGO/admin/partials/debug_page/
 * 
 * @param $view_arr['tab_name']
 */
?>
<div id="engo_wrap" class="wrap">

	<div id="icon-options-general" class="icon32"></div>
	<h1><?php printf( '%s - %s (v. %s)',
		'Envelope Go',
		esc_html__( 'Debug page', 'envelope-go' ),
		esc_html( ENGO_Options::get( 'engo_version' ) )
	); ?></h1>

	<div id="poststuff">

		<div id="post-body" class="metabox-holder columns-2">

			<!-- main content -->
			<div id="post-body-content">
				<?php include_once __DIR__ . '/html-admin-debug-page-tabs.php'; ?>

				<div class="meta-box-sortables ui-sortable">
					<?php
					switch ( $view_arr['tab_name'] ) {
						case 'debug_options': ?>
							<form action="<?php echo esc_url( sanitize_text_field( $_SERVER['REQUEST_URI'] ) ); ?>" method="post"
								enctype="multipart/form-data">
								<?php
								include_once __DIR__ . '/html-admin-debug-page-tab-settings.php';
								include_once __DIR__ . '/html-admin-debug-page-btns.php';
								?>
							</form><?php
							break;
						case 'simulation': ?>
							<form action="<?php echo esc_url( sanitize_text_field( $_SERVER['REQUEST_URI'] ) ); ?>" method="post"
								enctype="multipart/form-data">
								<?php
								include_once __DIR__ . '/html-admin-debug-page-tab-simulation.php';
								include_once __DIR__ . '/html-admin-debug-page-btns.php';
								?>
							</form><?php
							break;
						case 'sandbox':
							include_once __DIR__ . '/html-admin-debug-page-tab-sandbox.php';
							break;
						case 'premium':
							include_once __DIR__ . '/html-admin-debug-page-tab-premium.php';
							break;
						case 'status':
							include_once __DIR__ . '/html-admin-debug-page-tab-status.php';
							break;
					}
					?>
				</div>
				<!-- .meta-box-sortables .ui-sortable -->

			</div>
			<!-- post-body-content -->

			<!-- sidebar -->
			<div id="postbox-container-1" class="postbox-container">

				<div class="meta-box-sortables">

					<?php do_action( 'engo_feedback_block' ); ?>

					<!-- .postbox -->

				</div>
				<!-- .meta-box-sortables -->

			</div>
			<!-- #postbox-container-1 .postbox-container -->

		</div>
		<!-- #post-body .metabox-holder .columns-2 -->

		<br class="clear" />
	</div>
	<!-- #poststuff -->

</div> <!-- .wrap -->