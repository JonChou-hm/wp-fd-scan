<?php
/**
 * Class used to implement the back-end functionalities of the "Maintenance" menu.
 *
 * @package restricted-blocks
 */

/**
 * Class used to implement the back-end functionalities of the "Maintenance" menu.
 */
class Daextrebl_Maintenance_Menu_Elements extends Daextrebl_Menu_Elements {

	/**
	 * Constructor.
	 *
	 * @param object $shared The shared class.
	 * @param string $page_query_param The page query parameter.
	 * @param string $config The config parameter.
	 */
	public function __construct( $shared, $page_query_param, $config ) {

		parent::__construct( $shared, $page_query_param, $config );

		$this->menu_slug      = 'maintenance';
		$this->slug_plural    = 'maintenance';
		$this->label_singular = __( 'Maintenance', 'restricted-blocks');
		$this->label_plural   = __( 'Maintenance', 'restricted-blocks');
	}

	/**
	 * Process the add/edit form submission of the menu. Specifically the following tasks are performed:
	 *
	 * 1. Sanitization
	 * 2. Validation
	 * 3. Database update
	 *
	 * @return void
	 */
	public function process_form() {

		// Preliminary operations ---------------------------------------------------------------------------------------------.
		global $wpdb;

		if ( isset( $_POST['form_submitted'] ) ) {

			// Nonce verification.
			check_admin_referer( 'daextrebl_execute_task', 'daextrebl_execute_task_nonce' );

			// Sanitization ---------------------------------------------------------------------------------------------------.
			$data['task'] = isset( $_POST['task'] ) ? intval( $_POST['task'], 10 ) : null;

			// Validation -----------------------------------------------------------------------------------------------------.

			$invalid_data_message = '';
			$invalid_data         = false;

			if ( false === $invalid_data ) {

				switch ( $data['task'] ) {

					// Delete Data.
					case 0:
						// Delete data in the 'restriction' table.
						global $wpdb;

						// phpcs:ignore WordPress.DB.DirectDatabaseQuery
						$query_result_feedback = $wpdb->query( "DELETE FROM {$wpdb->prefix}daextrebl_restriction" );

						if ( false !== $query_result_feedback ) {

							if ( $query_result_feedback > 0 ) {

								$this->shared->save_dismissible_notice(
									intval(
										$query_result_feedback,
										10
									) . ' ' . __( 'records have been successfully deleted.', 'restricted-blocks'),
									'updated'
								);

							} else {

								$this->shared->save_dismissible_notice(
									__( 'There are no restriction data.', 'restricted-blocks'),
									'error'
								);

							}
						}

						break;

					// Reset Options.
					case 1:
						// Set the default values of the options.
						$this->shared->reset_plugin_options();

						// Regenerate the plugin public CSS.
						if ( $this->shared->write_custom_css() === false ) {

							$this->shared->save_dismissible_notice(
								__( "The plugin can't write files in the upload directory.", 'restricted-blocks'),
								'error'
							);

						}

						$this->shared->save_dismissible_notice(
							__( 'The plugin options have been successfully set to their default values.', 'restricted-blocks'),
							'updated'
						);

						break;

				}
			}
		}
	}

	/**
	 * Display the form.
	 *
	 * @return void
	 */
	public function display_custom_content() {

		?>

		<div class="daextrebl-admin-body">

			<?php

			// Display the dismissible notices.
			$this->shared->display_dismissible_notices();

			?>

			<div class="daextrebl-main-form">

				<form id="form-maintenance" method="POST"
						action="admin.php?page=<?php echo esc_attr( $this->shared->get( 'slug' ) ); ?>-maintenance"
						autocomplete="off">

					<div class="daextrebl-main-form__daext-form-section">

						<div class="daextrebl-main-form__daext-form-section-body">

							<input type="hidden" value="1" name="form_submitted">

							<?php wp_nonce_field( 'daextrebl_execute_task', 'daextrebl_execute_task_nonce' ); ?>

							<?php

							// Task.
							$this->select_field(
								'task',
								'Task',
								__( 'The task that should be performed.', 'restricted-blocks'),
								array(
									'0' => __( 'Delete Restrictions Data', 'restricted-blocks'),
									'1' => __( 'Reset Plugin Options', 'restricted-blocks'),
								),
								null,
								'main'
							);

							?>

							<!-- submit button -->
							<div class="daext-form-action">
								<input id="execute-task" class="daextrebl-btn daextrebl-btn-primary" type="submit"
										value="<?php esc_attr_e( 'Execute Task', 'restricted-blocks'); ?>">
							</div>

						</div>

					</div>

				</form>

			</div>

		</div>

		<!-- Dialog Confirm -->
		<div id="dialog-confirm" title="<?php esc_attr_e( 'Maintenance Task', 'restricted-blocks'); ?>" class="daext-display-none">
			<p><?php esc_html_e( 'Do you really want to proceed?', 'restricted-blocks'); ?></p>
		</div>

		<?php
	}
}
