<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Affiliate edit page markup.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Affiliate_Edit_Page
 */
class NXTAF_Affiliate_Edit_Page {

	/**
	 * Render the affiliate edit page.
	 *
	 * @param array $view_data View data.
	 * @return void
	 */
	public static function render( $view_data ) {
		$affiliate       = isset( $view_data['affiliate'] ) && is_array( $view_data['affiliate'] ) ? $view_data['affiliate'] : array();
		$values          = isset( $view_data['values'] ) && is_array( $view_data['values'] ) ? $view_data['values'] : array();
		$errors          = isset( $view_data['errors'] ) && is_array( $view_data['errors'] ) ? $view_data['errors'] : array();
		$statuses        = isset( $view_data['statuses'] ) && is_array( $view_data['statuses'] ) ? $view_data['statuses'] : array();
		$portal_statuses = isset( $view_data['portal_statuses'] ) && is_array( $view_data['portal_statuses'] ) ? $view_data['portal_statuses'] : array();
		$page_slug       = isset( $view_data['page_slug'] ) ? $view_data['page_slug'] : NXTAF_Config::get_affiliates_page_slug();
		$page_title      = isset( $view_data['page_title'] ) ? $view_data['page_title'] : __( 'Edit Affiliate', 'nxt-affiliate' );
		$updated         = ! empty( $view_data['updated'] );
		$affiliate_id    = isset( $affiliate['id'] ) ? absint( $affiliate['id'] ) : 0;
		$is_trashed      = ! empty( $affiliate['is_trashed'] );
		$back_args       = array( 'page' => $page_slug );

		if ( $is_trashed ) {
			$back_args['affiliate_status'] = 'trash';
		}

		$back_url        = add_query_arg( $back_args, admin_url( 'admin.php' ) );
		$view_url        = add_query_arg(
			array(
				'page'         => $page_slug,
				'action'       => 'view',
				'affiliate_id' => $affiliate_id,
			),
			admin_url( 'admin.php' )
		);
		$form_action_url = add_query_arg(
			array(
				'page'         => $page_slug,
				'action'       => 'edit',
				'affiliate_id' => $affiliate_id,
			),
			admin_url( 'admin.php' )
		);
		$general_error   = isset( $errors['form'] ) ? $errors['form'] : '';
		$trash_list_url  = add_query_arg(
			array(
				'page'             => $page_slug,
				'affiliate_status' => 'trash',
			),
			admin_url( 'admin.php' )
		);
		?>
		<div class="wrap nxtaf-affiliate-shell">
			<div id="nxtaf-affiliates-notice" class="notice" hidden>
				<p class="nxtaf-admin-notice__message"></p>
			</div>

			<div class="nxtaf-affiliate-page__header">
				<div>
					<h1 class="wp-heading-inline"><?php echo esc_html( $page_title ); ?></h1>
					<p class="description">
						<?php
						printf(
							/* translators: %s: affiliate number */
							esc_html__( 'Update the affiliate profile details for %s.', 'nxt-affiliate' ),
							esc_html( isset( $affiliate['affiliate_number'] ) ? $affiliate['affiliate_number'] : '' )
						);
						?>
					</p>
				</div>
				<div class="nxtaf-affiliate-page__actions">
					<a class="button" href="<?php echo esc_url( $back_url ); ?>"><?php esc_html_e( 'Back to Affiliates', 'nxt-affiliate' ); ?></a>
					<a class="button" href="<?php echo esc_url( $view_url ); ?>"><?php esc_html_e( 'View Affiliate', 'nxt-affiliate' ); ?></a>
					<?php if ( $is_trashed ) : ?>
						<button type="button" class="button nxtaf-run-affiliate-action" data-action="restore" data-id="<?php echo esc_attr( (string) $affiliate_id ); ?>" data-redirect-url="<?php echo esc_url( $view_url ); ?>"><?php esc_html_e( 'Restore', 'nxt-affiliate' ); ?></button>
						<button type="button" class="button button-link-delete nxtaf-run-affiliate-action" data-action="delete_permanently" data-id="<?php echo esc_attr( (string) $affiliate_id ); ?>" data-redirect-url="<?php echo esc_url( $trash_list_url ); ?>"><?php esc_html_e( 'Delete Permanently', 'nxt-affiliate' ); ?></button>
					<?php else : ?>
						<button type="button" class="button-link-delete nxtaf-run-affiliate-action nxtaf-affiliate-page__trash-action" data-action="move_to_trash" data-id="<?php echo esc_attr( (string) $affiliate_id ); ?>" data-redirect-url="<?php echo esc_url( $trash_list_url ); ?>"><?php esc_html_e( 'Move to Trash', 'nxt-affiliate' ); ?></button>
					<?php endif; ?>
				</div>
			</div>

			<?php if ( $updated ) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e( 'Affiliate updated successfully.', 'nxt-affiliate' ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( '' !== $general_error ) : ?>
				<div class="notice notice-error">
					<p><?php echo esc_html( $general_error ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( $is_trashed ) : ?>
				<div class="notice notice-warning">
					<p><?php esc_html_e( 'This affiliate is currently in Trash. Restore it before making routine profile changes.', 'nxt-affiliate' ); ?></p>
					<p>
						<?php
						printf(
							/* translators: 1: previous affiliate status, 2: previous portal status */
							esc_html__( 'Stored status before trash: %1$s. Stored portal status before trash: %2$s.', 'nxt-affiliate' ),
							esc_html( isset( $affiliate['previous_affiliate_status_label'] ) ? $affiliate['previous_affiliate_status_label'] : __( 'Unknown', 'nxt-affiliate' ) ),
							esc_html( isset( $affiliate['previous_portal_status_label'] ) ? $affiliate['previous_portal_status_label'] : __( 'Unknown', 'nxt-affiliate' ) )
						);
						?>
					</p>
				</div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( $form_action_url ); ?>" class="nxtaf-affiliate-form">
				<?php wp_nonce_field( 'nxtaf_save_affiliate', 'nxtaf_affiliate_nonce' ); ?>
				<input type="hidden" name="affiliate_id" value="<?php echo esc_attr( (string) $affiliate_id ); ?>" />
				<input type="hidden" name="nxtaf_affiliate_form_action" value="save" />

				<div class="nxtaf-affiliate-sections">
					<section class="nxtaf-affiliate-section">
						<h2><?php esc_html_e( 'Profile', 'nxt-affiliate' ); ?></h2>
						<div class="nxtaf-affiliate-form__grid">
							<?php self::render_input_field( 'full_name', __( 'Full Name', 'nxt-affiliate' ), $values, $errors, true ); ?>
							<?php self::render_input_field( 'email', __( 'Email', 'nxt-affiliate' ), $values, $errors, true, 'email' ); ?>
							<?php self::render_input_field( 'username', __( 'Username', 'nxt-affiliate' ), $values, $errors ); ?>
							<?php self::render_input_field( 'website_profile_url', __( 'Website / Profile URL', 'nxt-affiliate' ), $values, $errors ); ?>
							<?php self::render_input_field( 'phone_number', __( 'Phone Number', 'nxt-affiliate' ), $values, $errors ); ?>
							<?php self::render_input_field( 'whatsapp_number', __( 'WhatsApp Number', 'nxt-affiliate' ), $values, $errors ); ?>
							<?php self::render_input_field( 'referral_code', __( 'Referral Code', 'nxt-affiliate' ), $values, $errors, true ); ?>
						</div>
					</section>

					<section class="nxtaf-affiliate-section">
						<h2><?php esc_html_e( 'Address', 'nxt-affiliate' ); ?></h2>
						<div class="nxtaf-affiliate-form__grid">
							<?php self::render_input_field( 'address_line_1', __( 'Address Line 1', 'nxt-affiliate' ), $values, $errors ); ?>
							<?php self::render_input_field( 'address_line_2', __( 'Address Line 2', 'nxt-affiliate' ), $values, $errors ); ?>
							<?php self::render_input_field( 'town_city', __( 'Town / City', 'nxt-affiliate' ), $values, $errors ); ?>
							<?php self::render_input_field( 'state_county', __( 'State / County', 'nxt-affiliate' ), $values, $errors ); ?>
							<?php self::render_input_field( 'country_region', __( 'Country / Region', 'nxt-affiliate' ), $values, $errors ); ?>
							<?php self::render_input_field( 'postcode_zip', __( 'Postcode / ZIP', 'nxt-affiliate' ), $values, $errors ); ?>
						</div>
					</section>

					<section class="nxtaf-affiliate-section">
						<h2><?php esc_html_e( 'Status & Access', 'nxt-affiliate' ); ?></h2>
						<div class="nxtaf-affiliate-form__grid">
							<?php self::render_select_field( 'affiliate_status', __( 'Affiliate Status', 'nxt-affiliate' ), $values, $errors, $statuses ); ?>
							<?php self::render_select_field( 'portal_status', __( 'Portal Status', 'nxt-affiliate' ), $values, $errors, $portal_statuses ); ?>
						</div>
					</section>

					<section class="nxtaf-affiliate-section">
						<h2><?php esc_html_e( 'Notes', 'nxt-affiliate' ); ?></h2>
						<?php self::render_textarea_field( 'notes', __( 'Internal Notes', 'nxt-affiliate' ), $values, $errors ); ?>
					</section>
				</div>

				<div class="nxtaf-affiliate-form__actions">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Save Affiliate', 'nxt-affiliate' ); ?></button>
					<a class="button" href="<?php echo esc_url( $back_url ); ?>"><?php esc_html_e( 'Cancel', 'nxt-affiliate' ); ?></a>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Render a text input field.
	 *
	 * @param string $key Field key.
	 * @param string $label Field label.
	 * @param array  $values Form values.
	 * @param array  $errors Validation errors.
	 * @param bool   $required Whether required.
	 * @param string $type Input type.
	 * @return void
	 */
	protected static function render_input_field( $key, $label, $values, $errors, $required = false, $type = 'text' ) {
		$value           = isset( $values[ $key ] ) ? $values[ $key ] : '';
		$error           = isset( $errors[ $key ] ) ? $errors[ $key ] : '';
		$extra_attributes = '';

		if ( 'referral_code' === $key ) {
			$extra_attributes = sprintf(
				' minlength="%1$d" maxlength="%2$d"',
				(int) NXTAF_Config::get_referral_code_min_length(),
				(int) NXTAF_Config::get_referral_code_max_length()
			);
		}
		?>
		<label class="nxtaf-affiliate-field">
			<span><?php echo esc_html( $label ); ?><?php echo $required ? ' *' : ''; ?></span>
			<input
				type="<?php echo esc_attr( $type ); ?>"
				name="nxtaf_affiliate[<?php echo esc_attr( $key ); ?>]"
				value="<?php echo esc_attr( $value ); ?>"
				<?php echo $required ? 'required' : ''; ?>
				<?php echo $extra_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static numeric attributes built from config values. ?>
			/>
			<?php if ( '' !== $error ) : ?>
				<small class="nxtaf-field-error"><?php echo esc_html( $error ); ?></small>
			<?php endif; ?>
		</label>
		<?php
	}

	/**
	 * Render a select field.
	 *
	 * @param string $key Field key.
	 * @param string $label Field label.
	 * @param array  $values Form values.
	 * @param array  $errors Validation errors.
	 * @param array  $options Select options.
	 * @return void
	 */
	protected static function render_select_field( $key, $label, $values, $errors, $options ) {
		$value = isset( $values[ $key ] ) ? $values[ $key ] : '';
		$error = isset( $errors[ $key ] ) ? $errors[ $key ] : '';
		?>
		<label class="nxtaf-affiliate-field">
			<span><?php echo esc_html( $label ); ?> *</span>
			<select name="nxtaf_affiliate[<?php echo esc_attr( $key ); ?>]" required>
				<option value=""><?php esc_html_e( 'Select', 'nxt-affiliate' ); ?></option>
				<?php foreach ( $options as $option_key => $option_label ) : ?>
					<option value="<?php echo esc_attr( $option_key ); ?>" <?php selected( $value, $option_key ); ?>>
						<?php echo esc_html( $option_label ); ?>
					</option>
				<?php endforeach; ?>
			</select>
			<?php if ( '' !== $error ) : ?>
				<small class="nxtaf-field-error"><?php echo esc_html( $error ); ?></small>
			<?php endif; ?>
		</label>
		<?php
	}

	/**
	 * Render a textarea field.
	 *
	 * @param string $key Field key.
	 * @param string $label Field label.
	 * @param array  $values Form values.
	 * @param array  $errors Validation errors.
	 * @return void
	 */
	protected static function render_textarea_field( $key, $label, $values, $errors ) {
		$value = isset( $values[ $key ] ) ? $values[ $key ] : '';
		$error = isset( $errors[ $key ] ) ? $errors[ $key ] : '';
		?>
		<label class="nxtaf-affiliate-field nxtaf-affiliate-field--full">
			<span><?php echo esc_html( $label ); ?></span>
			<textarea name="nxtaf_affiliate[<?php echo esc_attr( $key ); ?>]" rows="6"><?php echo esc_textarea( $value ); ?></textarea>
			<?php if ( '' !== $error ) : ?>
				<small class="nxtaf-field-error"><?php echo esc_html( $error ); ?></small>
			<?php endif; ?>
		</label>
		<?php
	}
}
