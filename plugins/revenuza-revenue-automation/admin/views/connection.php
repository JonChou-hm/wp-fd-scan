<?php
/**
 * WhatsApp Connection admin view.
 *
 * @package Revenuza\RevenueAutomation
 *
 * @var string $page_title
 * @var string $page_slug
 */

defined( 'ABSPATH' ) || exit;

use Revenuza\RevenueAutomation\API\WhatsAppAuth;

$connection   = WhatsAppAuth::get_connection_status();
$is_test_mode = ! empty( $connection['is_test_mode'] );
$is_connected = 'connected' === $connection['status'];
$status_label = $is_connected
	? ( $is_test_mode
		? __( 'Connected (Developer/Test Mode)', 'revenuza-revenue-automation' )
		: __( 'Connected', 'revenuza-revenue-automation' ) )
	: ( 'error' === $connection['status']
		? __( 'Connection Error', 'revenuza-revenue-automation' )
		: __( 'Not Connected', 'revenuza-revenue-automation' ) );
$status_class = $is_connected ? 'revenuza-status-connected' : ( 'error' === $connection['status'] ? 'revenuza-status-error' : 'revenuza-status-disconnected' );
?>
<?php if ( $is_test_mode ) : ?>
	<div class="notice notice-warning revenuza-test-mode-banner">
		<p>
			<strong><?php esc_html_e( 'Developer/Test Mode', 'revenuza-revenue-automation' ); ?></strong><br />
			<?php esc_html_e( 'Messages are simulated and are not sent through WhatsApp.', 'revenuza-revenue-automation' ); ?>
		</p>
	</div>
<?php endif; ?>
<div class="revenuza-card">
	<h2><?php esc_html_e( 'Connection Status', 'revenuza-revenue-automation' ); ?></h2>

	<p class="revenuza-connection-status <?php echo esc_attr( $status_class ); ?>">
		<strong><?php esc_html_e( 'Status:', 'revenuza-revenue-automation' ); ?></strong>
		<?php echo esc_html( $status_label ); ?>
	</p>

	<ul class="revenuza-status-list">
		<li>
			<strong><?php esc_html_e( 'API Mode', 'revenuza-revenue-automation' ); ?>:</strong>
			<?php
			echo $is_test_mode
				? esc_html__( 'Developer/Test Mode', 'revenuza-revenue-automation' )
				: esc_html__( 'Live', 'revenuza-revenue-automation' );
			?>
		</li>
		<li>
			<strong><?php esc_html_e( 'Business Account', 'revenuza-revenue-automation' ); ?>:</strong>
			<?php
			if ( ! empty( $connection['waba_name'] ) ) {
				echo esc_html( $connection['waba_name'] );
				if ( ! empty( $connection['waba_id'] ) ) {
					echo ' <span class="description">(' . esc_html( $connection['waba_id'] ) . ')</span>';
				}
			} elseif ( ! empty( $connection['waba_id'] ) ) {
				echo esc_html( $connection['waba_id'] );
			} else {
				esc_html_e( 'Not available', 'revenuza-revenue-automation' );
			}
			?>
		</li>
		<li>
			<strong><?php esc_html_e( 'Phone Number', 'revenuza-revenue-automation' ); ?>:</strong>
			<?php
			if ( ! empty( $connection['phone_display'] ) ) {
				echo esc_html( $connection['phone_display'] );
			} elseif ( ! empty( $connection['phone_number_id'] ) ) {
				echo esc_html( $connection['phone_number_id'] );
			} else {
				esc_html_e( 'Not available', 'revenuza-revenue-automation' );
			}
			?>
		</li>
		<li>
			<strong><?php esc_html_e( 'Verified Name', 'revenuza-revenue-automation' ); ?>:</strong>
			<?php echo esc_html( ! empty( $connection['phone_verified_name'] ) ? $connection['phone_verified_name'] : __( 'Not available', 'revenuza-revenue-automation' ) ); ?>
		</li>
		<li>
			<strong><?php esc_html_e( 'Last Successful Verification', 'revenuza-revenue-automation' ); ?>:</strong>
			<?php echo esc_html( ! empty( $connection['last_verified_at'] ) ? $connection['last_verified_at'] : __( 'Never', 'revenuza-revenue-automation' ) ); ?>
		</li>
		<?php if ( ! empty( $connection['last_error'] ) ) : ?>
			<li>
				<strong><?php esc_html_e( 'Last Error', 'revenuza-revenue-automation' ); ?>:</strong>
				<span class="revenuza-status-error-text"><?php echo esc_html( $connection['last_error'] ); ?></span>
				<?php if ( ! empty( $connection['last_error_code'] ) ) : ?>
					<span class="description">(<?php echo esc_html( $connection['last_error_code'] ); ?>)</span>
				<?php endif; ?>
			</li>
		<?php endif; ?>
	</ul>
</div>

<div class="revenuza-card">
	<h2><?php esc_html_e( 'Credentials / Configuration', 'revenuza-revenue-automation' ); ?></h2>
	<p class="description">
		<?php esc_html_e( 'Enter the credentials from your Meta Developer App and WhatsApp Business Platform setup. Use a System User permanent access token with whatsapp_business_messaging and whatsapp_business_management permissions.', 'revenuza-revenue-automation' ); ?>
	</p>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="revenuza-connection-form">
		<?php wp_nonce_field( 'revenuza_save_connection', '_revenuza_connection_nonce' ); ?>
		<input type="hidden" name="action" value="revenuza_save_connection" />

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'API Mode', 'revenuza-revenue-automation' ); ?></th>
				<td>
					<fieldset>
						<label>
							<input type="radio" name="revenuza_api_mode" value="<?php echo esc_attr( WhatsAppAuth::MODE_LIVE ); ?>" <?php checked( WhatsAppAuth::MODE_LIVE, $connection['api_mode'] ); ?> />
							<?php esc_html_e( 'Live', 'revenuza-revenue-automation' ); ?>
						</label><br />
						<label>
							<input type="radio" name="revenuza_api_mode" value="<?php echo esc_attr( WhatsAppAuth::MODE_TEST ); ?>" <?php checked( WhatsAppAuth::MODE_TEST, $connection['api_mode'] ); ?> />
							<?php esc_html_e( 'Developer/Test Mode', 'revenuza-revenue-automation' ); ?>
						</label>
						<p class="description">
							<?php esc_html_e( 'Developer/Test Mode simulates WhatsApp API responses locally. No access token is required and no real messages are sent.', 'revenuza-revenue-automation' ); ?>
						</p>
					</fieldset>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="revenuza_waba_id"><?php esc_html_e( 'WhatsApp Business Account ID', 'revenuza-revenue-automation' ); ?></label>
				</th>
				<td>
					<input type="text" class="regular-text" id="revenuza_waba_id" name="revenuza_waba_id" value="<?php echo esc_attr( $connection['waba_id'] ); ?>" autocomplete="off" required />
					<p class="description"><?php esc_html_e( 'Your WABA ID from Meta Business Manager or the API Setup page.', 'revenuza-revenue-automation' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="revenuza_phone_number_id"><?php esc_html_e( 'Phone Number ID', 'revenuza-revenue-automation' ); ?></label>
				</th>
				<td>
					<input type="text" class="regular-text" id="revenuza_phone_number_id" name="revenuza_phone_number_id" value="<?php echo esc_attr( $connection['phone_number_id'] ); ?>" autocomplete="off" required />
					<p class="description"><?php esc_html_e( 'The Phone Number ID used by the Cloud API messages endpoint.', 'revenuza-revenue-automation' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="revenuza_access_token"><?php esc_html_e( 'Access Token', 'revenuza-revenue-automation' ); ?></label>
				</th>
				<td>
					<input type="password" class="regular-text" id="revenuza_access_token" name="revenuza_access_token" value="" autocomplete="new-password" <?php echo $connection['has_access_token'] ? 'data-has-token="1"' : ''; ?> <?php echo ( $is_test_mode || $connection['has_access_token'] ) ? '' : 'required'; ?> />
					<?php if ( $is_test_mode ) : ?>
						<p class="description"><?php esc_html_e( 'Not required in Developer/Test Mode. Live mode requires a valid Meta access token.', 'revenuza-revenue-automation' ); ?></p>
					<?php elseif ( $connection['has_access_token'] ) : ?>
						<p class="description">
							<?php
							printf(
								/* translators: %s: masked token */
								esc_html__( 'A token is already stored (%s). Leave blank to keep the current token.', 'revenuza-revenue-automation' ),
								esc_html( $connection['access_token_mask'] )
							);
							?>
						</p>
					<?php else : ?>
						<p class="description"><?php esc_html_e( 'Paste your permanent System User access token. It will be encrypted before storage.', 'revenuza-revenue-automation' ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
		</table>

		<?php submit_button( __( 'Save Connection', 'revenuza-revenue-automation' ), 'primary', 'submit', false ); ?>
	</form>
</div>

<div class="revenuza-card">
	<h2><?php esc_html_e( 'Actions', 'revenuza-revenue-automation' ); ?></h2>

	<div class="revenuza-action-buttons" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'revenuza_sync_templates', '_revenuza_connection_nonce' ); ?>
			<input type="hidden" name="action" value="revenuza_sync_templates" />
			<?php submit_button( __( 'Sync WhatsApp Templates', 'revenuza-revenue-automation' ), 'primary', 'submit', false ); ?>
		</form>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'revenuza_verify_connection', '_revenuza_connection_nonce' ); ?>
			<input type="hidden" name="action" value="revenuza_verify_connection" />
			<?php submit_button( __( 'Verify Connection', 'revenuza-revenue-automation' ), 'secondary', 'submit', false ); ?>
		</form>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'revenuza_refresh_connection', '_revenuza_connection_nonce' ); ?>
			<input type="hidden" name="action" value="revenuza_refresh_connection" />
			<?php submit_button( __( 'Refresh Account Information', 'revenuza-revenue-automation' ), 'secondary', 'submit', false ); ?>
		</form>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Disconnect WhatsApp and remove stored credentials?', 'revenuza-revenue-automation' ) ); ?>');">
			<?php wp_nonce_field( 'revenuza_disconnect', '_revenuza_connection_nonce' ); ?>
			<input type="hidden" name="action" value="revenuza_disconnect" />
			<?php submit_button( __( 'Disconnect', 'revenuza-revenue-automation' ), 'delete', 'submit', false ); ?>
		</form>
	</div>
</div>

<?php
$template_repo    = new \Revenuza\RevenueAutomation\Templates\TemplateRepository();
$synced_templates = $template_repo->get_all_for_select( $connection['waba_id'] );
?>

<div class="revenuza-card">
	<h2><?php esc_html_e( 'Send Test Message', 'revenuza-revenue-automation' ); ?></h2>
	<p class="description">
		<?php if ( $is_test_mode ) : ?>
			<?php esc_html_e( 'Simulate a template send without contacting Meta. Select a synchronized template to verify workflow execution.', 'revenuza-revenue-automation' ); ?>
		<?php else : ?>
			<?php esc_html_e( 'Send an approved template message from your connected account to verify delivery. Select from Meta-approved templates below.', 'revenuza-revenue-automation' ); ?>
		<?php endif; ?>
	</p>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="revenuza-connection-form">
		<?php wp_nonce_field( 'revenuza_send_test_message', '_revenuza_connection_nonce' ); ?>
		<input type="hidden" name="action" value="revenuza_send_test_message" />

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row">
					<label for="revenuza_test_recipient"><?php esc_html_e( 'Recipient Phone Number', 'revenuza-revenue-automation' ); ?></label>
				</th>
				<td>
					<input type="text" class="regular-text" id="revenuza_test_recipient" name="revenuza_test_recipient" placeholder="919876543210" autocomplete="off" required />
					<p class="description"><?php esc_html_e( 'International format without + or spaces. The number must be able to receive WhatsApp messages.', 'revenuza-revenue-automation' ); ?></p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="revenuza_test_template_id"><?php esc_html_e( 'Select Template', 'revenuza-revenue-automation' ); ?></label>
				</th>
				<td>
					<select class="regular-text" id="revenuza_test_template_id" name="revenuza_test_template_id" required>
						<option value=""><?php esc_html_e( '-- Select Synced Template --', 'revenuza-revenue-automation' ); ?></option>
						<?php foreach ( $synced_templates as $tmpl ) : ?>
							<?php
							$label = sprintf(
								'%1$s (%2$s) — %3$s [%4$s]',
								esc_html( ucwords( str_replace( '_', ' ', $tmpl['template_name'] ) ) ),
								esc_html( $tmpl['template_name'] ),
								esc_html( $tmpl['language'] ),
								esc_html( strtoupper( $tmpl['status'] ) )
							);
							?>
							<option value="<?php echo esc_attr( $tmpl['id'] ); ?>"
								data-name="<?php echo esc_attr( $tmpl['template_name'] ); ?>"
								data-language="<?php echo esc_attr( $tmpl['language'] ); ?>"
								data-status="<?php echo esc_attr( $tmpl['status'] ); ?>"
								data-components="<?php echo esc_attr( wp_json_encode( $tmpl['components'] ?? array() ) ); ?>"
								data-variables="<?php echo esc_attr( wp_json_encode( $tmpl['variables'] ?? array() ) ); ?>">
								<?php echo esc_html( $label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<?php if ( empty( $synced_templates ) ) : ?>
						<p class="description" style="color: #d32f2f;">
							<?php esc_html_e( 'No templates found for this connection. Please click "Sync WhatsApp Templates" above.', 'revenuza-revenue-automation' ); ?>
						</p>
					<?php else : ?>
						<p class="description"><?php esc_html_e( 'Choose from actual templates synchronized from Meta.', 'revenuza-revenue-automation' ); ?></p>
					<?php endif; ?>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="revenuza_test_template_display"><?php esc_html_e( 'Template Name', 'revenuza-revenue-automation' ); ?></label>
				</th>
				<td>
					<input type="text" class="regular-text" id="revenuza_test_template_display" readonly disabled style="background-color: #f0f0f1; cursor: not-allowed;" placeholder="<?php esc_attr_e( 'Select a template above', 'revenuza-revenue-automation' ); ?>" />
					<input type="hidden" id="revenuza_test_template" name="revenuza_test_template" value="" />
					<p class="description"><?php esc_html_e( 'Synchronized Meta template identifier (read-only).', 'revenuza-revenue-automation' ); ?></p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label for="revenuza_test_language_display"><?php esc_html_e( 'Language', 'revenuza-revenue-automation' ); ?></label>
				</th>
				<td>
					<input type="text" class="regular-text" id="revenuza_test_language_display" readonly disabled style="background-color: #f0f0f1; cursor: not-allowed;" placeholder="<?php esc_attr_e( 'Select a template above', 'revenuza-revenue-automation' ); ?>" />
					<input type="hidden" id="revenuza_test_language" name="revenuza_test_language" value="" />
					<p class="description"><?php esc_html_e( 'Exact Meta template language code (read-only).', 'revenuza-revenue-automation' ); ?></p>
				</td>
			</tr>

			<tr>
				<th scope="row">
					<label><?php esc_html_e( 'Template Parameters', 'revenuza-revenue-automation' ); ?></label>
				</th>
				<td>
					<div id="revenuza_test_params_container">
						<p class="description" style="margin: 0; color: #666;">
							<?php esc_html_e( 'Select a template above to configure required parameters.', 'revenuza-revenue-automation' ); ?>
						</p>
					</div>
				</td>
			</tr>
		</table>

		<?php submit_button( __( 'Send Test Message', 'revenuza-revenue-automation' ), 'primary', 'submit', false ); ?>
	</form>
</div>

