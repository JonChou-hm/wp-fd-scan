<?php defined( 'WPINC' ) || exit;

/**
 * Settings page.
 * 
 * @since      0.1.0
 * @version    0.4.3 (12-08-2026
 * @subpackage ENGO/admin/partials/mailing_page/views
 * 
 * @param $view_arr['mailing_id']
 * @param $view_arr['tab_name']
 */
?>
<!-- This file should primarily consist of HTML with a little bit of PHP. -->
<div id="engo_wrap" class="wrap">

	<div id="icon-options-general" class="icon32"></div>
	<h1>
		<?php
		$mailing_assignment = ENGO_Options::settings_get(
			'engo_assignment',
			'',
			$view_arr['mailing_id'],
			'engo'
		);
		if ( ! empty( $mailing_assignment ) ) {
			$mailing_assignment = ' (' . $mailing_assignment . ')';
		}

		printf( 'Envelope Go - %s: %s%s',
			esc_html__( 'Mailing', 'envelope-go' ),
			esc_html( $view_arr['mailing_id'] ),
			esc_html( $mailing_assignment )
		);
		?>
	</h1>

	<div id="poststuff">

		<div id="post-body" class="metabox-holder columns-2">

			<!-- main content -->
			<div id="post-body-content">
				<?php include_once __DIR__ . '/html-admin-settings-mailing-tabs.php'; ?>

				<div class="meta-box-sortables ui-sortable">

					<form action="<?php echo esc_url( sanitize_text_field( $_SERVER['REQUEST_URI'] ) ); ?>"
						method="post" enctype="multipart/form-data">
						<input type="hidden" name="engo_mailing_id_for_save"
							value="<?php echo esc_attr( $view_arr['mailing_id'] ); ?>">
						<?php
						switch ( $view_arr['tab_name'] ) {
							case 'mailing_rules_tab':

								// выпадающие блоки настроек с тегами
								include_once __DIR__ . '/html-admin-settings-mailing-tab-drop-down-blocks.php';

								break;
							default:

								$html_template = __DIR__ . '/html-admin-settings-mailing-tab-standart.php';
								$html_template = apply_filters( 'engo_f_html_template_tab',
									$html_template,
									[
										'tab_name' => $view_arr['tab_name'],
										'view_arr' => $view_arr
									]
								);
								include_once $html_template;
						}

						include_once __DIR__ . '/html-admin-settings-mailing-save-btn.php';
						?>
					</form>

				</div>
				<!-- .meta-box-sortables .ui-sortable -->

			</div>
			<!-- post-body-content -->

			<!-- sidebar -->
			<div id="postbox-container-1" class="postbox-container">

				<div class="meta-box-sortables">

					<?php do_action( 'engo_mailingback_block' ); ?>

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