<?php
/**
 * Plugin settings admin page.
 *
 * @package ContentVisibility
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and renders plugin settings.
 */
final class Content_Visibility_Admin_Settings {

	private static ?self $instance = null;

	private string|false $page_hook = false;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {}

	public function init(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_content_visibility_test_openai', array( $this, 'handle_ajax_test_openai' ) );
	}

	public function register_menu(): void {
		$this->page_hook = add_submenu_page(
			'content-publicity',
			__( 'Content Visibility Settings', 'content-publicity' ),
			__( 'Settings', 'content-publicity' ),
			'manage_options',
			'content-publicity-settings',
			array( $this, 'render_page' )
		);
	}

	public function register_settings(): void {
		register_setting(
			'content_visibility_settings_group',
			Content_Visibility_Settings::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => Content_Visibility_Settings::defaults(),
			)
		);
	}

	/**
	 * @param mixed $input Raw settings input.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( $input ): array {
		if ( ! is_array( $input ) ) {
			return Content_Visibility_Settings::get();
		}

		// Unchecked checkboxes are omitted from the form POST.
		$input['scan_media']    = ! empty( $input['scan_media'] );
		$input['scan_comments'] = ! empty( $input['scan_comments'] );

		$ai_bool_fields = array(
			'ai_readable_llms_enabled',
			'ai_readable_summaries_enabled',
			'ai_readable_include_posts',
			'ai_readable_include_pages',
			'ai_readable_include_products',
			'ai_readable_include_media_alt',
			'ai_readable_include_full_content',
			'ai_readable_use_openai_enhance',
		);

		foreach ( $ai_bool_fields as $field ) {
			$input[ $field ] = ! empty( $input[ $field ] );
		}

		$current   = Content_Visibility_Settings::get();
		$sanitized = Content_Visibility_Settings::sanitize( array_merge( $current, $input ) );
		if ( $sanitized['ai_readable_llms_enabled'] && ! $current['ai_readable_llms_enabled'] ) {
			$status = Content_Visibility_AI_Readable_Endpoints::check_public_llms();
			if ( ! in_array( $status, array( 'missing', 'plugin' ), true ) ) {
				$sanitized['ai_readable_llms_enabled'] = false;
				add_settings_error( Content_Visibility_Settings::OPTION_KEY, 'llms-not-published', self::llms_status_message( $status ) );
			}
		}
		Content_Visibility_AI_Readable_Files::invalidate_llms_cache();

		return $sanitized;
	}

	/**
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( $hook_suffix !== $this->page_hook ) {
			return;
		}

		wp_enqueue_style(
			'content-visibility-admin',
			CONTENT_VISIBILITY_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			CONTENT_VISIBILITY_VERSION
		);

		wp_enqueue_script(
			'content-visibility-admin',
			CONTENT_VISIBILITY_PLUGIN_URL . 'assets/js/admin.js',
			array(),
			CONTENT_VISIBILITY_VERSION,
			true
		);

		wp_localize_script(
			'content-visibility-admin',
			'contentVisibilitySettings',
			array(
				'ajaxUrl'            => admin_url( 'admin-ajax.php' ),
				'nonce'              => wp_create_nonce( 'content_visibility_settings' ),
				'testingLabel'       => __( 'Testing connection…', 'content-publicity' ),
				'testButtonLabel'    => __( 'Test connection', 'content-publicity' ),
				'hasStoredKey'       => Content_Visibility_Settings::has_openai_api_key(),
				'missingKeyLabel'    => __( 'Enter an OpenAI API key before testing.', 'content-publicity' ),
				'requestFailedLabel' => __( 'The connection test request failed. Please try again.', 'content-publicity' ),
			)
		);
	}

	/**
	 * AJAX handler for the OpenAI connection test button.
	 */
	public function handle_ajax_test_openai(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You do not have permission to perform this action.', 'content-publicity' ),
					'code'    => 'forbidden',
				),
				403
			);
		}

		check_ajax_referer( 'content_visibility_settings', 'nonce' );

		$submitted_key = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['api_key'] ) ) : '';
		$api_key       = '' !== trim( $submitted_key ) ? trim( $submitted_key ) : Content_Visibility_Settings::get_openai_api_key();
		$result        = Content_Visibility_OpenAI_Client::test_connection( $api_key );

		if ( ! empty( $result['success'] ) ) {
			wp_send_json_success(
				array(
					'message'     => (string) ( $result['message'] ?? '' ),
					'description' => (string) ( $result['description'] ?? '' ),
					'code'        => (string) ( $result['code'] ?? 'ok' ),
				)
			);
		}

		wp_send_json_error(
			array(
				'message' => (string) ( $result['message'] ?? '' ),
				'code'    => (string) ( $result['code'] ?? 'api_error' ),
			)
		);
	}

	/** Explain the observed state of the public URL. */
	private static function llms_status_message( string $status ): string {
		return match ( $status ) {
			'plugin'   => __( 'Verified: Content Visibility is serving your public /llms.txt.', 'content-publicity' ),
			'physical' => __( 'A physical llms.txt file exists in your public site root. Content Visibility leaves it in place.', 'content-publicity' ),
			'existing' => __( 'Your public /llms.txt URL is already served by another source. Content Visibility leaves it in place.', 'content-publicity' ),
			'missing'  => __( 'The public URL does not currently serve an llms.txt file.', 'content-publicity' ),
			default    => __( 'Unable to verify the public /llms.txt URL. Check the site address, redirects and cache, then try again.', 'content-publicity' ),
		};
	}

	/** Render plugin settings. */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'content-publicity' ) );
		}

		$settings    = Content_Visibility_Settings::get();
		$post_types  = get_post_types( array( 'public' => true ), 'objects' );
		$selected    = Content_Visibility_Settings::get_post_types();
		$has_api_key = Content_Visibility_Settings::has_openai_api_key();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check of the configured public URL.
		$verify = isset( $_GET['cv_verify_llms'] ) && is_string( $_GET['cv_verify_llms'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['cv_verify_llms'] ) ), 'cv_verify_llms' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only post-save status indicator.
		$saved = isset( $_GET['settings-updated'] ) && is_string( $_GET['settings-updated'] ) && 'true' === sanitize_key( wp_unslash( $_GET['settings-updated'] ) );
		$has_physical_llms = Content_Visibility_AI_Readable_Endpoints::has_physical_llms_file();
		$llms_status = $verify || ( $saved && $settings['ai_readable_llms_enabled'] ) ? Content_Visibility_AI_Readable_Endpoints::check_public_llms() : '';
		?>
		<div class="wrap content-visibility-settings">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<?php settings_errors( Content_Visibility_Settings::OPTION_KEY ); ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'content_visibility_settings_group' ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="cv-openai-api-key"><?php esc_html_e( 'OpenAI API Key', 'content-publicity' ); ?></label></th>
						<td>
							<input
								id="cv-openai-api-key"
								type="password"
								class="regular-text"
								name="<?php echo esc_attr( Content_Visibility_Settings::OPTION_KEY ); ?>[openai_api_key]"
								value=""
								autocomplete="off"
								placeholder="<?php echo esc_attr( $has_api_key ? '••••••••••••••••' : '' ); ?>"
							/>
							<button type="button" class="button button-secondary content-visibility-test-openai">
								<?php esc_html_e( 'Test connection', 'content-publicity' ); ?>
							</button>
							<div
								class="content-visibility-openai-test-result"
								id="content-visibility-openai-test-result"
								role="status"
								aria-live="polite"
								hidden
							></div>
							<p class="description">
								<?php esc_html_e( 'Add your OpenAI API key to generate a prioritized improvement plan from your completed scan findings.', 'content-publicity' ); ?>
							</p>
							<p class="description">
								<?php esc_html_e( 'OpenAI bills API usage directly. Connect a key to generate plans and optional enhanced summaries. The local scan runs on your site.', 'content-publicity' ); ?>
							</p>
							<p><a href="https://platform.openai.com/api-keys" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Create an OpenAI API key', 'content-publicity' ); ?></a></p>
							<p class="description">
								<?php esc_html_e( 'Test whether WordPress can connect to OpenAI with this key.', 'content-publicity' ); ?>
							</p>
							<?php if ( $has_api_key ) : ?>
								<p class="description">
									<?php esc_html_e( 'Leave the field blank when saving to keep the current key.', 'content-publicity' ); ?>
								</p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Post types to scan', 'content-publicity' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Post types to scan', 'content-publicity' ); ?></legend>
								<?php foreach ( $post_types as $post_type ) : ?>
									<label>
										<input
											type="checkbox"
											name="<?php echo esc_attr( Content_Visibility_Settings::OPTION_KEY ); ?>[post_types][]"
											value="<?php echo esc_attr( $post_type->name ); ?>"
											<?php checked( in_array( $post_type->name, $selected, true ) ); ?>
										/>
										<?php echo esc_html( $post_type->labels->name ); ?>
									</label><br />
								<?php endforeach; ?>
							</fieldset>
							<p class="description">
								<?php esc_html_e( 'Published content from these post types is included in each full-site scan. Products are always included when WooCommerce is active.', 'content-publicity' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cv-batch-size"><?php esc_html_e( 'Scan batch size', 'content-publicity' ); ?></label></th>
						<td>
							<input
								id="cv-batch-size"
								type="number"
								min="1"
								max="1000"
								class="small-text"
								name="<?php echo esc_attr( Content_Visibility_Settings::OPTION_KEY ); ?>[scan_batch_size]"
								value="<?php echo esc_attr( (string) ( $settings['scan_batch_size'] ?? 50 ) ); ?>"
							/>
							<p class="description">
								<?php esc_html_e( 'Number of posts or media items processed per request during a full-site scan. Lower values are safer on shared hosting.', 'content-publicity' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Scan media', 'content-publicity' ); ?></th>
						<td>
							<label for="cv-scan-media">
								<input
									id="cv-scan-media"
									type="checkbox"
									name="<?php echo esc_attr( Content_Visibility_Settings::OPTION_KEY ); ?>[scan_media]"
									value="1"
									<?php checked( ! empty( $settings['scan_media'] ) ); ?>
								/>
								<?php esc_html_e( 'Include image attachments (file size checks)', 'content-publicity' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Scan comments', 'content-publicity' ); ?></th>
						<td>
							<label for="cv-scan-comments">
								<input
									id="cv-scan-comments"
									type="checkbox"
									name="<?php echo esc_attr( Content_Visibility_Settings::OPTION_KEY ); ?>[scan_comments]"
									value="1"
									<?php checked( ! empty( $settings['scan_comments'] ) ); ?>
								/>
								<?php esc_html_e( 'Include comment-based visibility checks', 'content-publicity' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cv-max-comments"><?php esc_html_e( 'Max comments inspected', 'content-publicity' ); ?></label></th>
						<td>
							<input
								id="cv-max-comments"
								type="number"
								min="1"
								max="1000"
								class="small-text"
								name="<?php echo esc_attr( Content_Visibility_Settings::OPTION_KEY ); ?>[max_comments_inspected]"
								value="<?php echo esc_attr( (string) ( $settings['max_comments_inspected'] ?? 100 ) ); ?>"
							/>
							<p class="description">
								<?php esc_html_e( 'Maximum number of recent approved comments inspected for repeated questions at the end of a scan.', 'content-publicity' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cv-large-media"><?php esc_html_e( 'Large media threshold (KB)', 'content-publicity' ); ?></label></th>
						<td>
							<input
								id="cv-large-media"
								type="number"
								min="1"
								max="1000"
								class="small-text"
								name="<?php echo esc_attr( Content_Visibility_Settings::OPTION_KEY ); ?>[large_media_threshold_kb]"
								value="<?php echo esc_attr( (string) $settings['large_media_threshold_kb'] ); ?>"
							/>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cv-heavy-pages"><?php esc_html_e( 'Heavy page word threshold', 'content-publicity' ); ?></label></th>
						<td>
							<input
								id="cv-heavy-pages"
								type="number"
								min="1"
								max="1000"
								class="small-text"
								name="<?php echo esc_attr( Content_Visibility_Settings::OPTION_KEY ); ?>[heavy_page_word_threshold]"
								value="<?php echo esc_attr( (string) $settings['heavy_page_word_threshold'] ); ?>"
							/>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cv-support-threshold"><?php esc_html_e( 'Support page word threshold', 'content-publicity' ); ?></label></th>
						<td>
							<input
								id="cv-support-threshold"
								type="number"
								min="1"
								max="1000"
								class="small-text"
								name="<?php echo esc_attr( Content_Visibility_Settings::OPTION_KEY ); ?>[weak_support_word_threshold]"
								value="<?php echo esc_attr( (string) $settings['weak_support_word_threshold'] ); ?>"
							/>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cv-product-threshold"><?php esc_html_e( 'Thin product word threshold', 'content-publicity' ); ?></label></th>
						<td>
							<input
								id="cv-product-threshold"
								type="number"
								min="1"
								max="1000"
								class="small-text"
								name="<?php echo esc_attr( Content_Visibility_Settings::OPTION_KEY ); ?>[thin_product_word_threshold]"
								value="<?php echo esc_attr( (string) $settings['thin_product_word_threshold'] ); ?>"
							/>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'AI-Readable Files', 'content-publicity' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Configure public machine-readable outputs generated from published WordPress content only.', 'content-publicity' ); ?>
				</p>
				<table class="form-table" role="presentation">
					<tr id="cv-llms-section">
						<th scope="row"><?php esc_html_e( 'Enable llms.txt endpoint', 'content-publicity' ); ?></th>
						<td>
							<label for="cv-ai-readable-llms">
								<input id="cv-ai-readable-llms" type="checkbox" name="<?php echo esc_attr( Content_Visibility_Settings::OPTION_KEY ); ?>[ai_readable_llms_enabled]" value="1" <?php checked( ! empty( $settings['ai_readable_llms_enabled'] ) ); ?> <?php disabled( $has_physical_llms && ! $settings['ai_readable_llms_enabled'] ); ?> />
								<?php esc_html_e( 'Serve /llms.txt from published public content', 'content-publicity' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Review the generated file, select the checkbox and save settings to publish.', 'content-publicity' ); ?></p>
							<?php if ( $has_physical_llms || '' !== $llms_status ) : ?>
								<p role="status"><?php echo esc_html( self::llms_status_message( $has_physical_llms ? 'physical' : $llms_status ) ); ?></p>
							<?php endif; ?>
							<p><a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=content-publicity-settings' ), 'cv_verify_llms', 'cv_verify_llms' ) . '#cv-llms-section' ); ?>"><?php esc_html_e( 'Check public /llms.txt', 'content-publicity' ); ?></a></p>
							<details class="content-visibility-llms-preview">
								<summary><?php esc_html_e( 'Preview generated /llms.txt', 'content-publicity' ); ?></summary>
								<pre><?php echo esc_html( Content_Visibility_AI_Readable_Files::build_llms_txt() ); ?></pre>
							</details>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Enable per-page summaries', 'content-publicity' ); ?></th>
						<td>
							<label for="cv-ai-readable-summaries">
								<input id="cv-ai-readable-summaries" type="checkbox" name="<?php echo esc_attr( Content_Visibility_Settings::OPTION_KEY ); ?>[ai_readable_summaries_enabled]" value="1" <?php checked( ! empty( $settings['ai_readable_summaries_enabled'] ) ); ?> />
								<?php esc_html_e( 'Expose generated /content-visibility-ai/{post_id}.md summaries', 'content-publicity' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Turns on automatically after summaries are generated from the dashboard.', 'content-publicity' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Include content types', 'content-publicity' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( Content_Visibility_Settings::OPTION_KEY ); ?>[ai_readable_include_posts]" value="1" <?php checked( ! empty( $settings['ai_readable_include_posts'] ) ); ?> /> <?php esc_html_e( 'Posts', 'content-publicity' ); ?></label><br />
							<label><input type="checkbox" name="<?php echo esc_attr( Content_Visibility_Settings::OPTION_KEY ); ?>[ai_readable_include_pages]" value="1" <?php checked( ! empty( $settings['ai_readable_include_pages'] ) ); ?> /> <?php esc_html_e( 'Pages', 'content-publicity' ); ?></label><br />
							<?php if ( Content_Visibility_Scan_Signals::is_woocommerce_active() ) : ?>
								<label><input type="checkbox" name="<?php echo esc_attr( Content_Visibility_Settings::OPTION_KEY ); ?>[ai_readable_include_products]" value="1" <?php checked( ! empty( $settings['ai_readable_include_products'] ) ); ?> /> <?php esc_html_e( 'Products', 'content-publicity' ); ?></label>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Summary content', 'content-publicity' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( Content_Visibility_Settings::OPTION_KEY ); ?>[ai_readable_include_media_alt]" value="1" <?php checked( ! empty( $settings['ai_readable_include_media_alt'] ) ); ?> /> <?php esc_html_e( 'Include media alt text summaries', 'content-publicity' ); ?></label><br />
							<label><input type="checkbox" name="<?php echo esc_attr( Content_Visibility_Settings::OPTION_KEY ); ?>[ai_readable_include_full_content]" value="1" <?php checked( ! empty( $settings['ai_readable_include_full_content'] ) ); ?> /> <?php esc_html_e( 'Include longer content excerpts (still concise, not full post dumps)', 'content-publicity' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'OpenAI enhancement', 'content-publicity' ); ?></th>
						<td>
							<label for="cv-ai-readable-openai">
								<input id="cv-ai-readable-openai" type="checkbox" name="<?php echo esc_attr( Content_Visibility_Settings::OPTION_KEY ); ?>[ai_readable_use_openai_enhance]" value="1" <?php checked( ! empty( $settings['ai_readable_use_openai_enhance'] ) ); ?> <?php disabled( ! $has_api_key ); ?> />
								<?php esc_html_e( 'Use OpenAI to enhance summaries when you click Generate on the dashboard', 'content-publicity' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Optional. Requires a saved OpenAI API key. Never runs automatically.', 'content-publicity' ); ?></p>
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Save settings', 'content-publicity' ) ); ?>
			</form>
		</div>
		<?php
	}
}
