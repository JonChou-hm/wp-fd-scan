<?php
namespace ChatmanDesign\JustAskWP;

use ChatmanDesign\JustAskWP\Admin\Settings;

class LicenseManager {
	private static string $activate_action;
	private static string $deactivate_action;

	public static function init(): void {
		Core::config_defaults(
			[
				'JUSTASK_POLAR_ORG_ID'       => '26d1654d-b3c7-4bd9-8766-84b6156e4322',
				'JUSTASK_POLAR_ACCOUNT_URL'  => 'https://polar.sh/justaskwp/portal/request',
				'JUSTASK_POLAR_API_URL'      => 'https://api.polar.sh',
				'JUSTASK_POLAR_CHECKOUT_URL' => 'https://buy.polar.sh/polar_cl_BgRk4Z5eH2FrxiMsZQ7LEzC2J4DC6wrFdj5u41dX6JX',
			]
		);

		self::$activate_action = Core::prefix( 'activate_license' );

		\add_option( Core::prefix( 'customer_id' ) );
		\add_option( Core::prefix( 'proxy_secret' ) );
		\add_option( Core::prefix( 'license_activation_id' ) );
		\add_option( Core::prefix( 'license_display_key' ) );
		\add_option( Core::prefix( 'license_name' ) );

		\add_action( 'admin_menu', [ __CLASS__, 'add_admin_menu' ] );
		\add_action( 'admin_post_' . self::$activate_action, [ __CLASS__, 'handle_form_submission' ] );
	}

	/**
	 * Check whether the plugin has an activated license.
	 *
	 * @return bool
	 */
	public static function is_activated(): bool {
		$customer_id = Admin::get_option( 'customer_id' );
		$license_key = Admin::get_option( 'proxy_secret' );

		return ! empty( $customer_id ) && ! empty( $license_key );
	}

	/**
	 * Add activation menu if license has not been activated.
	 *
	 * @return void
	 */
	public static function add_admin_menu(): void {
		if ( self::is_activated() ) {
			return;
		}

		$icon_base64 = Settings::get_menu_icon();

		$hook = add_menu_page(
			Core::$name . ' Activation',              // Page title
			Core::$name,                              // Menu title
			'manage_options',                         // Capability
			Core::prefix( 'activate' ),               // Menu slug
			[ __CLASS__, 'render_activation_page' ],  // Callback
			$icon_base64
		);
	} // add_admin_menu

	/**
	 * Render license activation page.
	 *
	 * @return void
	 */
	public static function render_activation_page(): void {
		// Get any notices from a failed activation
		$error = get_transient( Core::prefix( 'activation_error' ) );
		if ( $error ) {
			delete_transient( Core::prefix( 'activation_error' ) );
		}
		?>
		<div class="wrap">
			<h1><?php echo \esc_html( Core::$name ); ?></h1>

			<h2>Activate License</h2>

			<?php if ( $error ) : ?>
				<div class="notice notice-error">
					<p><?php echo esc_html( $error ); ?></p>
				</div>
			<?php endif; ?>

			<p style="font-size: larger;">
				If you don't have a license key yet, <a href="https://buy.polar.sh/polar_cl_BgRk4Z5eH2FrxiMsZQ7LEzC2J4DC6wrFdj5u41dX6JX">click here to purchase</a>.
				If you already have one, enter your license key below to activate <?php echo esc_html( Core::$name ); ?>.
			</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( self::$activate_action, '_wpnonce' ); ?>
				<input type="hidden" name="action" value="<?php echo esc_attr( self::$activate_action ); ?>">

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="license_key_input">License Key</label>
						</th>
						<td>
							<input
								type="text"
								id="license_key_input"
								name="license_key"
								class="regular-text"
								placeholder="XXXXXXXX-XXXX-XXXX-XXXX-XXXXXXXXXXXX"
								autocomplete="off"
								spellcheck="false">
							<?php submit_button( text: 'Activate', wrap: false ); ?>
						</td>
					</tr>
				</table>
			</form>
		</div>
		<?php
	}

	/**
	 * Render the license details block.
	 *
	 * @return string | void
	 */
	public static function render_license_details() {
		$license_name = Admin::get_option( 'license_name' );
		$display_key  = Admin::get_option( 'license_display_key' );
		?>
		<table class="form-table" role="presentation" style="margin-bottom: 0;">
			<tbody>
				<tr>
					<th scope="row"><?php \esc_html_e( 'Owner', 'justask-ai' ); ?></th>
					<td>
						<span><?php echo \esc_html( $license_name ?: '—' ); ?></span>
					</td>
				</tr>
				<tr>
					<th scope="row">Key</th>
					<td>
						<code style="font-size: 1em; letter-spacing: 0.05em;"><?php echo esc_html( $display_key ); ?></code>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline; margin-left: 0.75em;">
							<?php wp_nonce_field( self::$deactivate_action, '_wpnonce' ); ?>
							<input type="hidden" name="action" value="<?php echo esc_attr( self::$deactivate_action ); ?>">
							<input
								type="submit"
								name="submit"
								id="submit"
								class="button delete"
								value="Deactivate"
								onclick="return confirm(<?php \esc_attr_e( 'Are you sure you want to deactivate this license? The plugin will stop working until a new license key is activated.', 'justask-ai' ); ?>)"
							>
						</form>
					</td>
				</tr>
				<tr>
					<th></th>
					<td><a href="<?php echo \esc_attr( \JUSTASK_POLAR_ACCOUNT_URL ); ?>" target="_blank"><?php \esc_html_e( 'Manage Account', 'justask-ai' ); ?></a></td>
				</tr>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Handle activation form submission.
	 *
	 * @return void
	 */
	public static function handle_form_submission(): void {
		// Verify permissions and nonce
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( \esc_html__( 'You do not have permission to perform this action.', 'justask-ai' ) );
		}
		check_admin_referer( self::$activate_action );

		$license_key = sanitize_text_field( wp_unslash( $_POST['license_key'] ?? '' ) );

		if ( empty( $license_key ) ) {
			self::redirect_with_error( 'Please enter a license key.' );
			return;
		}

		// Activate license
		$result = self::request_activation( $license_key );

		if ( is_wp_error( $result ) ) {
			self::redirect_with_error( $result->get_error_message() );
			return;
		}

		// Persist the values we care about
		Admin::set_option( 'customer_id', $result['customer_id'] );
		Admin::set_option( 'proxy_secret', $result['license_key'] );
		Admin::set_option( 'license_activation_id', $result['license_activation_id'] );
		Admin::set_option( 'license_display_key', $result['license_display_key'] );
		Admin::set_option( 'license_name', $result['license_name'] );

		// Redirect to the settings page with a success notice
		wp_safe_redirect(
			add_query_arg(
				[
					'page'                      => Core::prefix( 'admin' ),
					Core::prefix( 'activated' ) => '1',
				],
				admin_url( 'admin.php' )
			) . '#justask_license'
		);
		exit;
	}

	/**
	 * Call the Polar customer-portal license activation endpoint.
	 *
	 * @param  string          $key  The license key supplied by the user.
	 * @return array|\WP_Error On success, array of customer_id, license_key,
	 *                         license_display_key, license_name. On fail, WP_Error.
	 */
	private static function request_activation( string $key ): array|\WP_Error {
		$body = wp_json_encode(
			[
				'key'             => $key,
				'organization_id' => \JUSTASK_POLAR_ORG_ID,
				'label'           => self::get_activation_label(),
			]
		);

		$response = wp_remote_post(
			\JUSTASK_POLAR_API_URL . '/v1/customer-portal/license-keys/activate',
			[
				'headers' => [
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				],
				'body'    => $body,
				'timeout' => 15,
			]
		);

		if ( is_wp_error( $response ) ) {
			Core::log( 'Polar API request failed: ' . $response->get_error_message() );
			return new \WP_Error(
				'polar_request_failed',
				'Could not reach the license server. Please try again later.'
			);
		}

		$status = wp_remote_retrieve_response_code( $response );
		$raw    = wp_remote_retrieve_body( $response );
		$data   = json_decode( $raw, true );

		$try_again_or_support = 'Please try again later. If this issue persists, please contact support.';

		if ( $status === 403 ) {
			return new \WP_Error( 'polar_forbidden', 'This license key has already been activated.' );
		}

		if ( $status === 404 ) {
			return new \WP_Error( 'polar_not_found', 'License key not found. Please check the key and try again.' );
		}

		if ( $status === 422 ) {
			// Polar returns a validation error
			$detail = $data['detail'][0]['msg'] ?? 'The license server refused this request. ' . $try_again_or_support;
			return new \WP_Error( 'polar_validation', $detail );
		}

		if ( $status !== 200 || ! is_array( $data ) ) {
			Core::log( "Polar API unexpected response (HTTP $status): $raw" );
			return new \WP_Error( 'polar_unexpected', 'An unexpected error occurred. ' . $try_again_or_support );
		}

		// Extract the values we need from the response.
		$customer       = $data['license_key']['customer'];
		$customer_id    = $customer['id'];
		$customer_name  = $customer['name'];
		$customer_email = $customer['email'];
		$key            = $data['license_key']['key'];
		$display_key    = $data['license_key']['display_key'];

		if ( empty( $customer_id ) || empty( $key ) ) {
			Core::log( 'Polar activation response missing customer ID: ' . $raw );
			return new \WP_Error( 'polar_bad_response', 'The license server returned an unexpected response. ' . $try_again_or_support );
		}

		return [
			'customer_id'           => $customer_id,
			'license_key'           => $key,
			'license_activation_id' => $data['id'],
			'license_display_key'   => $display_key,
			'license_name'          => "$customer_name ($customer_email)",
		];
	}

	/**
	 * Deactivate the license
	 *
	 * @return void
	 */
	public static function deactivate_license() {
		$license_key   = Admin::get_option( 'proxy_secret' );
		$activation_id = Admin::get_option( 'license_activation_id' );

		if ( ! empty( $license_key ) && ! empty( $activation_id ) ) {
			$result = self::request_deactivation( $license_key, $activation_id );

			// Log but don't block on API errors — the admin chose to deactivate locally.
			if ( is_wp_error( $result ) ) {
				Core::log( 'Polar deactivation API error: ' . $result->get_error_message() );
			}
		}

		// Clear all stored license data regardless of API outcome.
		Admin::set_option( 'customer_id', '' );
		Admin::set_option( 'proxy_secret', '' );
		Admin::set_option( 'license_activation_id', '' );
		Admin::set_option( 'license_display_key', '' );
		Admin::set_option( 'license_name', '' );
	}

	/**
	 * Call the Polar customer-portal license deactivation endpoint.
	 *
	 * @param  string          $key           The stored license key.
	 * @param  string          $activation_id The stored activation ID.
	 * @return true|\WP_Error  True on success, WP_Error on failure.
	 */
	private static function request_deactivation( string $key, string $activation_id ): true|\WP_Error {
		$body = wp_json_encode(
			[
				'key'             => $key,
				'organization_id' => \JUSTASK_POLAR_ORG_ID,
				'activation_id'   => $activation_id,
			]
		);

		$response = wp_remote_post(
			\JUSTASK_POLAR_API_URL . '/v1/customer-portal/license-keys/deactivate',
			[
				'headers' => [
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				],
				'body'    => $body,
				'timeout' => 15,
			]
		);

		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'polar_request_failed', $response->get_error_message() );
		}

		$status = wp_remote_retrieve_response_code( $response );

		// Polar returns 204 No Content on success.
		if ( $status !== 204 ) {
			$raw = wp_remote_retrieve_body( $response );
			Core::log( "Polar deactivation unexpected response (HTTP $status): $raw" );
			return new \WP_Error( 'polar_unexpected', "Unexpected response from license server (HTTP $status)." );
		}

		return true;
	}

	/**
	 * Build a human-readable label identifying this WordPress installation.
	 * Used as the `label` field required by the Polar activation endpoint.
	 *
	 * @return string
	 */
	private static function get_activation_label(): string {
		$site_name = get_bloginfo( 'name' );
		$site_url  = get_site_url();

		return sanitize_text_field( "$site_name — $site_url" );
	}

	/**
	 * Store an error message in a transient and redirect back to the activation page.
	 *
	 * @param  string $message
	 * @return void
	 */
	private static function redirect_with_error( string $message ): void {
		set_transient( Core::prefix( 'activation_error' ), $message, 60 );
		wp_safe_redirect(
			add_query_arg(
				[ 'page' => Core::prefix( 'activate' ) ],
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
} // LicenseManager
