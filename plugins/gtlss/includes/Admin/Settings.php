<?php

namespace GTLSS\Admin;

use GTLSS\Utils\Security;
use GTLSS\Utils\Sanitization;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Settings {

	/**
	 * Menu slugs.
	 */
	private const MENU_SLUG_SETTINGS = 'gtlss';
	private const MENU_SLUG_BULK     = 'gtlss-bulk';

	/**
	 * AJAX (connection test).
	 */
	private const AJAX_ACTION_TEST_CONN = 'gtlss_test_connection';

	/**
	 * Persisted connection state option.
	 */
	private const OPTION_CONNECTION_STATE = 'gtlss_connection_state';

	/**
	 * AJAX (bulk).
	 */
	private const AJAX_ACTION_BULK_START  = 'gtlss_bulk_start';
	private const AJAX_ACTION_BULK_RUN    = 'gtlss_bulk_run';
	private const AJAX_ACTION_BULK_STATUS = 'gtlss_bulk_status';
	private const AJAX_ACTION_BULK_CANCEL = 'gtlss_bulk_cancel';
	private const AJAX_ACTION_BULK_ERASE  = 'gtlss_bulk_erase';
	private const NONCE_ACTION_BULK       = 'gtlss_bulk';

	/**
	 * Persisted bulk state option.
	 */
	private const OPTION_BULK_STATE = 'gtlss_bulk_state';

	public function init(): void {
		add_action( 'admin_menu', [ $this, 'add_menu' ] );
		add_action( 'admin_init', [ $this, 'register_settings' ] );

		// If user submits masked dots, do not overwrite the real key.
		add_filter( 'pre_update_option_gtlss_api_key', [ $this, 'preserve_masked_api_key' ], 10, 2 );

		// Reset persisted connection state when enabled toggles off.
		add_filter( 'pre_update_option_gtlss_enabled', [ $this, 'maybe_reset_connection_on_disable' ], 10, 2 );

		// Assets per-page.
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );

		// AJAX endpoints.
		add_action( 'wp_ajax_' . self::AJAX_ACTION_TEST_CONN, [ $this, 'ajax_test_connection' ] );
		add_action( 'wp_ajax_' . self::AJAX_ACTION_BULK_START, [ $this, 'ajax_bulk_start' ] );
		add_action( 'wp_ajax_' . self::AJAX_ACTION_BULK_RUN, [ $this, 'ajax_bulk_run' ] );
		add_action( 'wp_ajax_' . self::AJAX_ACTION_BULK_STATUS, [ $this, 'ajax_bulk_status' ] );
		add_action( 'wp_ajax_' . self::AJAX_ACTION_BULK_CANCEL, [ $this, 'ajax_bulk_cancel' ] );
		add_action( 'wp_ajax_' . self::AJAX_ACTION_BULK_ERASE, [ $this, 'ajax_bulk_erase' ] );
	}

	/**
	 * Register top-level menu + submenu pages.
	 *
	 * @return void
	 */
	public function add_menu(): void {

		// Top-level.
		add_menu_page(
			__( 'GTLSS', 'gtlss' ),
			__( 'GTLSS', 'gtlss' ),
			'manage_options',
			self::MENU_SLUG_SETTINGS,
			[ $this, 'render_settings_page' ],
			'dashicons-editor-ul',
			65
		);

		// Settings submenu (explicit).
		add_submenu_page(
			self::MENU_SLUG_SETTINGS,
			__( 'Settings', 'gtlss' ),
			__( 'Settings', 'gtlss' ),
			'manage_options',
			self::MENU_SLUG_SETTINGS,
			[ $this, 'render_settings_page' ]
		);

		// Bulk submenu.
		add_submenu_page(
			self::MENU_SLUG_SETTINGS,
			__( 'Bulk Optimization', 'gtlss' ),
			__( 'Bulk Optimization', 'gtlss' ),
			'manage_options',
			self::MENU_SLUG_BULK,
			[ $this, 'render_bulk_page' ]
		);
	}

	public function register_settings(): void {

		register_setting(
			'gtlss_settings',
			'gtlss_enabled',
			[
				'type'              => 'boolean',
				'sanitize_callback' => 'rest_sanitize_boolean',
				'default'           => false,
			]
		);

		register_setting(
			'gtlss_settings',
			'gtlss_api_key',
			[
				'type'              => 'string',
				'sanitize_callback' => static function ( $value ) {
					$value = sanitize_text_field( (string) $value );
					return trim( $value );
				},
				'default'           => '',
			]
		);

		register_setting(
			'gtlss_settings',
			'gtlss_display_mode',
			[
				'type'              => 'string',
				'sanitize_callback' => static function ( $value ) {
					$value   = sanitize_text_field( (string) $value );
					$allowed = [ 'auto', 'shortcode' ];
					return in_array( $value, $allowed, true ) ? $value : 'auto';
				},
				'default'           => 'auto',
			]
		);

		register_setting(
			'gtlss_settings',
			'gtlss_insert_fallback',
			[
				'type'              => 'string',
				'sanitize_callback' => static function ( $value ) {
					$value   = sanitize_text_field( (string) $value );
					$allowed = [ 'before_content', 'after_content' ];
					return in_array( $value, $allowed, true ) ? $value : 'before_content';
				},
				'default'           => 'before_content',
			]
		);

		// Bulk batch size — registered in its own group so the Bulk page form
		// does not touch gtlss_api_key or gtlss_enabled.
		register_setting(
			'gtlss_bulk_settings',
			'gtlss_bulk_batch_size',
			[
				'type'              => 'integer',
				'sanitize_callback' => [ Sanitization::class, 'sanitize_batch_size' ],
				'default'           => 3,
			]
		);
	}

	/**
	 * Preserve stored API key if the submitted value is masked.
	 * Also resets persisted connection state when key changes.
	 *
	 * @param mixed $new_value New value.
	 * @param mixed $old_value Old value.
	 * @return string
	 */
	public function preserve_masked_api_key( $new_value, $old_value ): string {
		$new_value = (string) $new_value;
		$old_value = (string) $old_value;

		// Mask submitted: keep old key and keep connection state.
		if ( false !== strpos( $new_value, '•' ) ) {
			return $old_value;
		}

		$new_value = trim( $new_value );

		// If cleared, reset connection + bulk state.
		if ( '' === $new_value ) {
			$this->reset_connection_state();
			$this->reset_bulk_state();
			return '';
		}

		// If changed, reset connection + bulk state.
		if ( trim( $old_value ) !== $new_value ) {
			$this->reset_connection_state();
			$this->reset_bulk_state();
		}

		return $new_value;
	}

	/**
	 * Reset connection/bulk state when opt-in gets disabled.
	 *
	 * @param mixed $new_value New value.
	 * @param mixed $old_value Old value.
	 * @return bool
	 */
	public function maybe_reset_connection_on_disable( $new_value, $old_value ): bool {
		$new_value = (bool) $new_value;
		$old_value = (bool) $old_value;

		if ( $old_value && ! $new_value ) {
			$this->reset_connection_state();
			$this->reset_bulk_state();
		}

		return $new_value;
	}

	/**
	 * Enqueue JS/CSS per-page.
	 *
	 * @param string $hook_suffix Hook.
	 * @return void
	 */
	public function enqueue_assets( string $hook_suffix ): void {

		// Settings page hook: toplevel_page_{slug}.
		if ( 'toplevel_page_' . self::MENU_SLUG_SETTINGS === $hook_suffix ) {

			wp_enqueue_script(
				'gtlss-admin-settings',
				GTLSS_URL . 'assets/admin-settings.js',
				[ 'jquery' ],
				GTLSS_VERSION,
				true
			);

			wp_localize_script(
				'gtlss-admin-settings',
				'GTLSSSettings',
				[
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'action'  => self::AJAX_ACTION_TEST_CONN,
					'nonce'   => wp_create_nonce( self::AJAX_ACTION_TEST_CONN ),
					'i18n'    => [
						'testing'       => __( 'Testing connection…', 'gtlss' ),
						'ok'            => __( 'Connected', 'gtlss' ),
						'not_verified'  => __( 'Not verified', 'gtlss' ),
						'not_ready'     => __( 'Not ready', 'gtlss' ),
						'invalid_key'   => __( 'Invalid API Key', 'gtlss' ),
						'missing_key'   => __( 'Enter an API Key', 'gtlss' ),
						'disabled'      => __( 'Enable opt-in first', 'gtlss' ),
						'error_generic' => __( 'Connection error', 'gtlss' ),
						'last_check'    => __( 'Last check:', 'gtlss' ),
					],
				]
			);

			return;
		}

		// Bulk page hook: {parent}_page_{submenu}.
		if ( self::MENU_SLUG_SETTINGS . '_page_' . self::MENU_SLUG_BULK === $hook_suffix ) {

			wp_enqueue_script(
				'gtlss-admin-bulk',
				GTLSS_URL . 'assets/admin-bulk.js',
				[ 'jquery' ],
				GTLSS_VERSION,
				true
			);

			wp_localize_script(
				'gtlss-admin-bulk',
				'GTLSSBulk',
				[
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( self::NONCE_ACTION_BULK ),
					'actions' => [
						'start'  => self::AJAX_ACTION_BULK_START,
						'run'    => self::AJAX_ACTION_BULK_RUN,
						'status' => self::AJAX_ACTION_BULK_STATUS,
						'cancel' => self::AJAX_ACTION_BULK_CANCEL,
						'erase'  => self::AJAX_ACTION_BULK_ERASE,
					],
					'i18n'    => [
						'starting'        => __( 'Starting bulk…', 'gtlss' ),
						'running'         => __( 'Processing…', 'gtlss' ),
						'done'            => __( 'Bulk completed.', 'gtlss' ),
						'cancelled'       => __( 'Bulk cancelled.', 'gtlss' ),
						'nothing'         => __( 'No articles to optimize.', 'gtlss' ),
						'disabled'        => __( 'Enable opt-in first in settings.', 'gtlss' ),
						'missing_key'     => __( 'Enter an API Key in settings.', 'gtlss' ),
						'error_generic'   => __( 'Error during bulk.', 'gtlss' ),
						'erase_confirm'   => __( 'This will permanently delete all AI summaries from all articles. Continue?', 'gtlss' ),
						'erasing'         => __( 'Erasing all summaries…', 'gtlss' ),
						'erase_done'      => __( 'All summaries deleted. You can now run a new bulk optimization.', 'gtlss' ),
						'erase_error'     => __( 'Error during erase.', 'gtlss' ),
						'rate_limited'    => __( 'Rate limit reached. Retrying in 60 seconds…', 'gtlss' ),
					],
				]
			);

			return;
		}
	}

	/* ==========================================================
	 * Render: Settings page (no bulk here anymore)
	 * ======================================================= */

	public function render_settings_page(): void {
		if ( ! Security::can_manage_settings() ) {
			return;
		}

		$enabled         = (bool) get_option( 'gtlss_enabled', false );
		$api_key         = (string) get_option( 'gtlss_api_key', '' );
		$display_mode    = (string) get_option( 'gtlss_display_mode', 'auto' );
		$masked_key      = '' !== trim( $api_key ) ? '••••••••••' : '';
		$insert_fallback = (string) get_option( 'gtlss_insert_fallback', 'before_content' );

		$state = $this->get_connection_state();

		$badge_state  = 'unknown';
		$badge_label  = esc_html__( 'Not verified', 'gtlss' );
		$details_text = '';
		$details_show = false;

		$current_fp = $this->fingerprint_key( $api_key );

		if ( $enabled && '' !== trim( $api_key ) && is_array( $state ) ) {
			$state_ok   = isset( $state['status'] ) && 'ok' === $state['status'];
			$state_fp   = isset( $state['key_fp'] ) ? (string) $state['key_fp'] : '';
			$checked_at = isset( $state['checked_at'] ) ? (int) $state['checked_at'] : 0;

			if ( $state_ok && '' !== $state_fp && hash_equals( $state_fp, $current_fp ) ) {
				$badge_state = 'ok';
				$badge_label = esc_html__( 'Connected', 'gtlss' );

				if ( $checked_at > 0 ) {
					$details_text = sprintf(
						/* translators: %s date time */
						esc_html__( 'Last check: %s', 'gtlss' ),
						esc_html( wp_date( 'Y-m-d H:i', $checked_at ) )
					);
					$details_show = true;
				}
			}
		}

		// Badge style server-side.
		$badge_style = 'display:inline-block;margin-left:10px;padding:2px 8px;border-radius:999px;font-size:12px;line-height:18px;border:1px solid #ccd0d4;background:#f6f7f7;color:#2c3338;';
		if ( 'ok' === $badge_state ) {
			$badge_style = 'display:inline-block;margin-left:10px;padding:2px 8px;border-radius:999px;font-size:12px;line-height:18px;border:1px solid #46b450;background:#edfaef;color:#1e1e1e;';
		} elseif ( 'error' === $badge_state ) {
			$badge_style = 'display:inline-block;margin-left:10px;padding:2px 8px;border-radius:999px;font-size:12px;line-height:18px;border:1px solid #dc3232;background:#fcf0f1;color:#1e1e1e;';
		}

		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'GTLSS — Settings', 'gtlss' ); ?></h1>

			<p>
				<?php echo esc_html__( 'Disclosure: When you generate a summary, the plugin sends the full content of the article to an AI provider.', 'gtlss' ); ?>
			</p>

			<form method="post" action="options.php">
				<?php settings_fields( 'gtlss_settings' ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html__( 'Enable AI Generation (opt-in)', 'gtlss' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="gtlss_enabled" value="1" <?php checked( $enabled ); ?> />
								<?php echo esc_html__( 'I consent to the use of external AI services.', 'gtlss' ); ?>
							</label>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php echo esc_html__( 'API Key', 'gtlss' ); ?></th>
						<td>
							<input
								type="password"
								id="gtlss_api_key"
								name="gtlss_api_key"
								value="<?php echo esc_attr( $masked_key ); ?>"
								autocomplete="new-password"
								class="regular-text"
							/>
							<p class="description">
								<?php echo esc_html__( 'The key is never shown in clear text. To update it, paste the new key and save.', 'gtlss' ); ?>
							</p>

							<div style="margin-top: 8px;">
								<button type="button" class="button" id="gtlss-test-connection">
									<?php echo esc_html__( 'Test connection', 'gtlss' ); ?>
								</button>

								<span
									id="gtlss-connection-badge"
									data-state="<?php echo esc_attr( $badge_state ); ?>"
									style="<?php echo esc_attr( $badge_style ); ?>"
								>
									<?php echo esc_html( $badge_label ); ?>
								</span>
							</div>

							<p
								class="description"
								id="gtlss-connection-details"
								style="margin-top:6px;<?php echo $details_show ? '' : 'display:none;'; ?>"
							><?php echo esc_html( $details_text ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="gtlss_display_mode">
								<?php echo esc_html__( 'Box Injection Mode', 'gtlss' ); ?>
							</label>
						</th>
						<td>
							<select name="gtlss_display_mode" id="gtlss_display_mode">
								<option value="auto" <?php selected( $display_mode, 'auto' ); ?>>
									<?php echo esc_html__( 'Automatic (before first H2)', 'gtlss' ); ?>
								</option>
								<option value="shortcode" <?php selected( $display_mode, 'shortcode' ); ?>>
									<?php echo esc_html__( 'Manual (via shortcode)', 'gtlss' ); ?>
								</option>
							</select>

							<p class="description">
								<?php echo esc_html__( 'If you choose "Manual", the box will only be shown where you insert the [gtlss] shortcode.', 'gtlss' ); ?>
							</p>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="gtlss_insert_fallback">
								<?php echo esc_html__( 'Fallback Injection Position', 'gtlss' ); ?>
							</label>
						</th>
						<td>
							<select name="gtlss_insert_fallback" id="gtlss_insert_fallback">
								<option value="before_content" <?php selected( $insert_fallback, 'before_content' ); ?>>
									<?php echo esc_html__( 'Before content (when no H2 is found)', 'gtlss' ); ?>
								</option>
								<option value="after_content" <?php selected( $insert_fallback, 'after_content' ); ?>>
									<?php echo esc_html__( 'After content (when no H2 is found)', 'gtlss' ); ?>
								</option>
							</select>
							<p class="description">
								<?php echo esc_html__( 'Only applies in Automatic mode when the article has no H2 heading.', 'gtlss' ); ?>
							</p>
						</td>
					</tr>

				</table>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/* ==========================================================
	 * Render: Bulk page
	 * ======================================================= */

	public function render_bulk_page(): void {
		if ( ! Security::can_manage_settings() ) {
			return;
		}

		$batch_size = (int) get_option( 'gtlss_bulk_batch_size', 3 );

		$bulk = $this->get_bulk_state();

		$bulk_status = isset( $bulk['status'] ) ? (string) $bulk['status'] : 'idle';

		// On page load, only resume if the bulk is actively in progress.
		// For any other status (error, done, cancelled…) show a clean idle page.
		$active_statuses = [ 'running', 'rate_limited' ];
		$display_status  = in_array( $bulk_status, $active_statuses, true ) ? $bulk_status : 'idle';
		$display_total   = 'idle' !== $display_status ? (int) ( $bulk['total'] ?? 0 ) : 0;
		$display_processed = 'idle' !== $display_status ? (int) ( $bulk['processed'] ?? 0 ) : 0;

		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'GTLSS — Bulk Optimization', 'gtlss' ); ?></h1>

			<p class="description">
				<?php echo esc_html__( 'Generate summaries for articles that have not yet been optimized.', 'gtlss' ); ?>
			</p>

			<form method="post" action="options.php" style="margin-top: 16px;">
				<?php settings_fields( 'gtlss_bulk_settings' ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html__( 'Bulk batch size', 'gtlss' ); ?></th>
						<td>
							<input
								type="number"
								name="gtlss_bulk_batch_size"
								min="1"
								max="10"
								value="<?php echo esc_attr( (string) $batch_size ); ?>"
							/>
							<p class="description">
								<?php echo esc_html__( 'Recommended values: 1–3 to avoid timeouts and rate limits.', 'gtlss' ); ?>
							</p>
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Save Bulk Settings', 'gtlss' ) ); ?>
			</form>

			<hr />

			<div id="gtlss-bulk"
				data-initial-status="<?php echo esc_attr( $display_status ); ?>"
				data-initial-total="<?php echo esc_attr( (string) $display_total ); ?>"
				data-initial-processed="<?php echo esc_attr( (string) $display_processed ); ?>"
			>
				<p style="margin:0 0 10px;">
					<button type="button" class="button button-primary" id="gtlss-bulk-start">
						<?php echo esc_html__( 'Start Bulk Optimization', 'gtlss' ); ?>
					</button>

					<button type="button" class="button" id="gtlss-bulk-cancel" style="display:none;margin-left:6px;">
						<?php echo esc_html__( 'Cancel', 'gtlss' ); ?>
					</button>
				</p>

				<div id="gtlss-bulk-progress-wrap" style="display:none;max-width:520px;">
					<progress id="gtlss-bulk-progress" max="100" value="0" style="width:100%;"></progress>
					<div style="margin-top:6px;">
						<span id="gtlss-bulk-progress-text" style="color:#646970;"></span>
					</div>
				</div>

				<div id="gtlss-bulk-message" style="display:none;margin-top:10px;"></div>

				</div>

			<hr style="margin-top:24px;" />

			<h2 style="color:#b32d2e;"><?php echo esc_html__( 'Danger Zone', 'gtlss' ); ?></h2>
			<p class="description">
				<?php echo esc_html__( 'Permanently delete all AI summaries from all articles. This cannot be undone.', 'gtlss' ); ?>
			</p>

			<p style="margin-top:10px;">
				<button type="button" class="button" id="gtlss-bulk-erase"
					style="border-color:#b32d2e;color:#b32d2e;">
					<?php echo esc_html__( 'Erase All Summaries', 'gtlss' ); ?>
				</button>
			</p>

			<div id="gtlss-erase-progress-wrap" style="display:none;max-width:520px;margin-top:10px;">
				<progress id="gtlss-erase-progress" max="100" value="0" style="width:100%;"></progress>
				<div style="margin-top:6px;">
					<span id="gtlss-erase-progress-text" style="color:#646970;"></span>
				</div>
			</div>

			<div id="gtlss-erase-message" style="display:none;margin-top:10px;"></div>
		</div>
		<?php
	}

	/* ==========================================================
	 * AJAX: Connection test
	 * ======================================================= */

	public function ajax_test_connection(): void {
		check_ajax_referer( self::AJAX_ACTION_TEST_CONN, 'nonce' );

		if ( ! Security::can_manage_settings() ) {
			wp_send_json_error(
				[
					'code'    => 'forbidden',
					'message' => __( 'Insufficient permissions.', 'gtlss' ),
				],
				403
			);
		}

		$enabled = (bool) get_option( 'gtlss_enabled', false );
		if ( ! $enabled ) {
			$this->reset_connection_state();
			wp_send_json_error(
				[
					'code'    => 'disabled',
					'message' => __( 'Enable opt-in first in settings.', 'gtlss' ),
				],
				400
			);
		}

		$posted_key = isset( $_POST['api_key'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['api_key'] ) ) : '';
		$posted_key = trim( $posted_key );

		if ( '' !== $posted_key && false !== strpos( $posted_key, '•' ) ) {
			$posted_key = '';
		}

		$api_key = '' !== $posted_key ? $posted_key : (string) get_option( 'gtlss_api_key', '' );
		$api_key = trim( (string) $api_key );

		if ( '' === $api_key ) {
			$this->reset_connection_state();
			wp_send_json_error(
				[
					'code'    => 'missing_key',
					'message' => __( 'Enter a valid API Key.', 'gtlss' ),
				],
				400
			);
		}

		$endpoint = (string) apply_filters( 'gtlss_provider_test_endpoint', 'https://api.openai.com/v1/models' );

		$headers = [
			'Authorization' => 'Bearer ' . $api_key,
		];

		$headers = (array) apply_filters( 'gtlss_provider_test_headers', $headers, $api_key );

		$args = [
			'timeout' => 15,
			'headers' => $headers,
		];

		$args = (array) apply_filters( 'gtlss_provider_test_request_args', $args, $api_key );

		$response = wp_remote_get( $endpoint, $args );

		if ( is_wp_error( $response ) ) {
			$this->set_connection_state( 'error', $api_key, time() );
			wp_send_json_error(
				[
					'code'    => 'request_error',
					'message' => $response->get_error_message(),
				],
				500
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );

		if ( 200 === $status ) {
			$checked_at = time();
			$this->set_connection_state( 'ok', $api_key, $checked_at );

			wp_send_json_success(
				[
					'code'       => 'ok',
					'message'    => __( 'Connection successful.', 'gtlss' ),
					'checked_at' => $checked_at,
				],
				200
			);
		}

		$this->set_connection_state( 'error', $api_key, time() );

		if ( 401 === $status || 403 === $status ) {
			wp_send_json_error(
				[
					'code'    => 'invalid_key',
					'message' => __( 'Invalid API Key or insufficient permissions.', 'gtlss' ),
				],
				401
			);
		}

		wp_send_json_error(
			[
				'code'    => 'bad_status',
				'message' => sprintf(
					/* translators: %d HTTP status code */
					__( 'Unexpected provider response (HTTP %d).', 'gtlss' ),
					$status
				),
			],
			$status > 0 ? $status : 500
		);
	}

	/* ==========================================================
	 * AJAX: Bulk
	 * ======================================================= */

	public function ajax_bulk_start(): void {
		check_ajax_referer( self::NONCE_ACTION_BULK, 'nonce' );

		if ( ! Security::can_manage_settings() ) {
			wp_send_json_error(
				[
					'code'    => 'forbidden',
					'message' => __( 'Insufficient permissions.', 'gtlss' ),
				],
				403
			);
		}

		$enabled = (bool) get_option( 'gtlss_enabled', false );
		if ( ! $enabled ) {
			wp_send_json_error(
				[
					'code'    => 'disabled',
					'message' => __( 'Enable opt-in first in settings.', 'gtlss' ),
				],
				400
			);
		}

		$api_key = trim( (string) get_option( 'gtlss_api_key', '' ) );
		if ( '' === $api_key ) {
			wp_send_json_error(
				[
					'code'    => 'missing_key',
					'message' => __( 'Enter an API Key in settings.', 'gtlss' ),
				],
				400
			);
		}

		$post_types = (array) get_option( 'gtlss_post_types', [ 'post' ] );

		$query = new \WP_Query(
			[
				'post_type'      => $post_types,
				'post_status'    => [ 'publish' ], // MVP: publish only.
				'fields'         => 'ids',
				'posts_per_page' => 500, // Safety cap.
				'meta_query'     => [
					'relation' => 'OR',
					[
						'key'     => '_gtlss_ai_bullets',
						'compare' => 'NOT EXISTS',
					],
					[
						'key'     => '_gtlss_ai_bullets',
						'value'   => '',
						'compare' => '=',
					],
				],
			]
		);

		$ids = array_map( 'intval', (array) $query->posts );

		if ( empty( $ids ) ) {
			$this->reset_bulk_state();
			wp_send_json_success(
				[
					'status'    => 'done',
					'total'     => 0,
					'processed' => 0,
					'message'   => __( 'No articles to optimize.', 'gtlss' ),
				],
				200
			);
		}

		$state = [
			'status'      => 'running',
			'started_at'  => time(),
			'finished_at' => 0,
			'total'       => count( $ids ),
			'processed'   => 0,
			'ids'         => array_values( $ids ),
			'last_error'  => '',
			'last_post'   => 0,
		];

		$this->set_bulk_state( $state );

		wp_send_json_success(
			[
				'status'    => 'running',
				'total'     => (int) $state['total'],
				'processed' => 0,
				'message'   => __( 'Bulk started.', 'gtlss' ),
			],
			200
		);
	}

	public function ajax_bulk_run(): void {
		check_ajax_referer( self::NONCE_ACTION_BULK, 'nonce' );

		if ( ! Security::can_manage_settings() ) {
			wp_send_json_error(
				[
					'code'    => 'forbidden',
					'message' => __( 'Insufficient permissions.', 'gtlss' ),
				],
				403
			);
		}

		$state = $this->get_bulk_state();

		if ( empty( $state ) || ! isset( $state['status'] ) ) {
			wp_send_json_success(
				[
					'status'    => 'idle',
					'total'     => 0,
					'processed' => 0,
					'message'   => __( 'No active bulk.', 'gtlss' ),
				],
				200
			);
		}

		if ( 'cancelled' === (string) $state['status'] ) {
			wp_send_json_success(
				[
					'status'    => 'cancelled',
					'total'     => (int) ( $state['total'] ?? 0 ),
					'processed' => (int) ( $state['processed'] ?? 0 ),
					'message'   => __( 'Bulk cancelled.', 'gtlss' ),
				],
				200
			);
		}

		if ( 'done' === (string) $state['status'] ) {
			wp_send_json_success(
				[
					'status'    => 'done',
					'total'     => (int) ( $state['total'] ?? 0 ),
					'processed' => (int) ( $state['processed'] ?? 0 ),
					'message'   => __( 'Bulk completed.', 'gtlss' ),
				],
				200
			);
		}

		$enabled = (bool) get_option( 'gtlss_enabled', false );
		if ( ! $enabled ) {
			$state['status']     = 'error';
			$state['last_error'] = __( 'Opt-in disabled.', 'gtlss' );
			$this->set_bulk_state( $state );

			wp_send_json_error(
				[
					'code'    => 'disabled',
					'message' => __( 'Enable opt-in first in settings.', 'gtlss' ),
				],
				400
			);
		}

		$api_key = trim( (string) get_option( 'gtlss_api_key', '' ) );
		if ( '' === $api_key ) {
			$state['status']     = 'error';
			$state['last_error'] = __( 'Missing API Key.', 'gtlss' );
			$this->set_bulk_state( $state );

			wp_send_json_error(
				[
					'code'    => 'missing_key',
					'message' => __( 'Enter an API Key in settings.', 'gtlss' ),
				],
				400
			);
		}

		$batch_size = Sanitization::sanitize_batch_size( get_option( 'gtlss_bulk_batch_size', 3 ) );

		$ids = isset( $state['ids'] ) && is_array( $state['ids'] ) ? array_values( $state['ids'] ) : [];

		if ( empty( $ids ) ) {
			$state['status']      = 'done';
			$state['finished_at'] = time();
			$this->set_bulk_state( $state );

			wp_send_json_success(
				[
					'status'    => 'done',
					'total'     => (int) ( $state['total'] ?? 0 ),
					'processed' => (int) ( $state['processed'] ?? 0 ),
					'message'   => __( 'Bulk completed.', 'gtlss' ),
				],
				200
			);
		}

		$chunk = array_slice( $ids, 0, $batch_size );
		$rest  = array_slice( $ids, count( $chunk ) );

		$client              = new \GTLSS\AI\Client();
		$processed_in_chunk  = 0;

		foreach ( $chunk as $post_id ) {
			$post_id = (int) $post_id;

			$post = get_post( $post_id );
			if ( ! $post instanceof \WP_Post ) {
				$processed_in_chunk++;
				continue;
			}

			$source = wp_strip_all_tags( (string) $post->post_content );
			$source = trim( $source );
			if ( '' === $source ) {
				$processed_in_chunk++;
				continue;
			}

			$result = $client->generate_bullets( $source );

			if ( is_wp_error( $result ) ) {
				if ( 'gtlss_rate_limited' === $result->get_error_code() ) {
					$hits                   = isset( $state['rate_limit_hits'] ) ? (int) $state['rate_limit_hits'] + 1 : 1;
					$remaining_chunk        = array_slice( $chunk, $processed_in_chunk );
					$state['ids']           = array_values( array_merge( $remaining_chunk, $rest ) );
					$state['rate_limit_hits'] = $hits;
					$state['last_error']    = $result->get_error_message();

					if ( $hits >= 3 ) {
						$stop_message        = __( 'Bulk stopped: 3 consecutive rate limit errors (429). Wait a few minutes, reduce batch size to 1, then try again.', 'gtlss' );
						$state['status']     = 'error';
						$state['last_error'] = $stop_message;
						$this->set_bulk_state( $state );

						wp_send_json_error(
							[
								'code'    => 'rate_limited_stop',
								'message' => $stop_message,
							],
							429
						);
					}

					$state['status'] = 'rate_limited';
					$this->set_bulk_state( $state );

					wp_send_json_success(
						[
							'status'    => 'rate_limited',
							'total'     => (int) ( $state['total'] ?? 0 ),
							'processed' => (int) ( $state['processed'] ?? 0 ),
							'retry'     => $hits,
							'message'   => $result->get_error_message(),
						],
						200
					);
				}

				$state['status']     = 'error';
				$state['last_error'] = $result->get_error_message();
				$state['last_post']  = $post_id;
				$this->set_bulk_state( $state );

				update_post_meta( $post_id, '_gtlss_ai_last_error', $result->get_error_message() );

				wp_send_json_error(
					[
						'code'    => 'ai_error',
						'message' => $result->get_error_message(),
					],
					500
				);
			}

			$bullets = is_array( $result ) ? $result : [];
			if ( empty( $bullets ) ) {
				$processed_in_chunk++;
				continue;
			}

			update_post_meta( $post_id, '_gtlss_ai_bullets', $bullets );
			update_post_meta( $post_id, '_gtlss_ai_updated_at', time() );
			update_post_meta(
				$post_id,
				'_gtlss_ai_source_hash',
				hash( 'sha256', (string) wp_strip_all_tags( (string) $post->post_content ) )
			);
			delete_post_meta( $post_id, '_gtlss_ai_last_error' );

			$state['processed']  = (int) ( $state['processed'] ?? 0 ) + 1;
			$state['last_post']  = $post_id;
			$state['last_error'] = '';
			$processed_in_chunk++;
		}

		$state['ids']             = array_values( $rest );
		$state['rate_limit_hits'] = 0;

		if ( empty( $state['ids'] ) ) {
			$state['status']      = 'done';
			$state['finished_at'] = time();
		} else {
			$state['status'] = 'running';
		}

		$this->set_bulk_state( $state );

		wp_send_json_success(
			[
				'status'    => (string) $state['status'],
				'total'     => (int) ( $state['total'] ?? 0 ),
				'processed' => (int) ( $state['processed'] ?? 0 ),
				'remaining' => is_array( $state['ids'] ) ? count( $state['ids'] ) : 0,
				'last_post' => (int) ( $state['last_post'] ?? 0 ),
			],
			200
		);
	}

	public function ajax_bulk_status(): void {
		check_ajax_referer( self::NONCE_ACTION_BULK, 'nonce' );

		if ( ! Security::can_manage_settings() ) {
			wp_send_json_error(
				[
					'code'    => 'forbidden',
					'message' => __( 'Insufficient permissions.', 'gtlss' ),
				],
				403
			);
		}

		$state = $this->get_bulk_state();

		wp_send_json_success(
			[
				'status'     => isset( $state['status'] ) ? (string) $state['status'] : 'idle',
				'total'      => isset( $state['total'] ) ? (int) $state['total'] : 0,
				'processed'  => isset( $state['processed'] ) ? (int) $state['processed'] : 0,
				'remaining'  => isset( $state['ids'] ) && is_array( $state['ids'] ) ? count( $state['ids'] ) : 0,
				'last_error' => isset( $state['last_error'] ) ? (string) $state['last_error'] : '',
			],
			200
		);
	}

	public function ajax_bulk_cancel(): void {
		check_ajax_referer( self::NONCE_ACTION_BULK, 'nonce' );

		if ( ! Security::can_manage_settings() ) {
			wp_send_json_error(
				[
					'code'    => 'forbidden',
					'message' => __( 'Insufficient permissions.', 'gtlss' ),
				],
				403
			);
		}

		$state = $this->get_bulk_state();
		if ( empty( $state ) ) {
			wp_send_json_success(
				[
					'status'  => 'idle',
					'message' => __( 'No active bulk.', 'gtlss' ),
				],
				200
			);
		}

		$state['status'] = 'cancelled';
		$state['ids']    = [];
		$this->set_bulk_state( $state );

		wp_send_json_success(
			[
				'status'  => 'cancelled',
				'message' => __( 'Bulk cancelled.', 'gtlss' ),
			],
			200
		);
	}

	public function ajax_bulk_erase(): void {
		check_ajax_referer( self::NONCE_ACTION_BULK, 'nonce' );

		if ( ! Security::can_manage_settings() ) {
			wp_send_json_error(
				[
					'code'    => 'forbidden',
					'message' => __( 'Insufficient permissions.', 'gtlss' ),
				],
				403
			);
		}

		global $wpdb;

		$meta_keys = [
			'_gtlss_ai_bullets',
			'_gtlss_ai_updated_at',
			'_gtlss_ai_source_hash',
			'_gtlss_ai_model',
			'_gtlss_ai_last_error',
		];

		$deleted = 0;
		foreach ( $meta_keys as $meta_key ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s",
					$meta_key
				)
			);
			if ( false !== $rows ) {
				$deleted += (int) $rows;
			}
		}

		// Reset bulk state so the next start finds a clean slate.
		$this->reset_bulk_state();

		wp_send_json_success(
			[
				'deleted' => $deleted,
				'message' => __( 'All summaries deleted.', 'gtlss' ),
			],
			200
		);
	}

	/* ==========================================================
	 * Internal state helpers (connection + bulk)
	 * ======================================================= */

	private function get_connection_state(): array {
		$state = get_option( self::OPTION_CONNECTION_STATE, [] );
		return is_array( $state ) ? $state : [];
	}

	private function set_connection_state( string $status, string $api_key, int $checked_at ): void {
		$this->upsert_option( self::OPTION_CONNECTION_STATE, [
			'status'     => $status,
			'checked_at' => $checked_at,
			'key_fp'     => $this->fingerprint_key( $api_key ),
		] );
	}

	private function reset_connection_state(): void {
		delete_option( self::OPTION_CONNECTION_STATE );
	}

	private function fingerprint_key( string $api_key ): string {
		$api_key = trim( $api_key );
		return '' !== $api_key ? hash( 'sha256', $api_key ) : '';
	}

	private function get_bulk_state(): array {
		$state = get_option( self::OPTION_BULK_STATE, [] );
		return is_array( $state ) ? $state : [];
	}

	private function set_bulk_state( array $state ): void {
		$this->upsert_option( self::OPTION_BULK_STATE, $state );
	}

	private function reset_bulk_state(): void {
		delete_option( self::OPTION_BULK_STATE );
	}

	/**
	 * Insert or update a WordPress option stored without autoload.
	 * Used for transient-like state options (connection state, bulk state).
	 *
	 * @param string $option_name Option name.
	 * @param mixed  $value       Value to store.
	 */
	private function upsert_option( string $option_name, $value ): void {
		if ( false === get_option( $option_name, false ) ) {
			add_option( $option_name, $value, '', 'no' );
			return;
		}
		update_option( $option_name, $value );
	}
}