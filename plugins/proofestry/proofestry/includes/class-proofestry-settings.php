<?php
/**
 * Settings page (Settings, Proofestry): the API key, what to do on upload, and the disclosure details used when marking.
 *
 * @package Proofestry
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Proofestry_Settings {

	const PAGE = 'proofestry';

	/**
	 * @return void
	 */
	public function hooks() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'register' ) );
		add_action( 'admin_post_proofestry_check', array( $this, 'check_connection' ) );
		add_action( 'admin_notices', array( $this, 'notices' ) );
	}

	/**
	 * The stored API key (empty when unset). Never print it.
	 *
	 * @return string
	 */
	public static function key() {
		return (string) get_option( 'proofestry_api_key', '' );
	}

	/**
	 * @param string $name    Option name without the prefix.
	 * @param mixed  $default Default.
	 * @return mixed
	 */
	public static function get( $name, $default = '' ) {
		return get_option( 'proofestry_' . $name, $default );
	}

	/**
	 * @return void
	 */
	public function menu() {
		add_options_page( __( 'Proofestry', 'proofestry' ), __( 'Proofestry', 'proofestry' ), 'manage_options', self::PAGE, array( $this, 'render' ) );
	}

	/**
	 * @return void
	 */
	public function register() {
		register_setting( 'proofestry', 'proofestry_api_key', array( 'type' => 'string', 'sanitize_callback' => array( $this, 'sanitize_key_option' ), 'default' => '' ) );
		foreach ( array( 'clean_uploads' => 1, 'scan_uploads' => 1, 'block_high_risk' => 0, 'privacy_media' => 1, 'check_provenance' => 0, 'check_redactions' => 0, 'timestamp_uploads' => 0, 'snapshot_links' => 0, 'show_badge' => 0 ) as $name => $default ) {
			register_setting( 'proofestry', 'proofestry_' . $name, array( 'type' => 'boolean', 'sanitize_callback' => array( $this, 'sanitize_bool' ), 'default' => (bool) $default ) );
		}
		foreach ( array( 'provider_name', 'system_name', 'system_version' ) as $name ) {
			register_setting( 'proofestry', 'proofestry_' . $name, array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field', 'default' => '' ) );
		}
		register_setting( 'proofestry', 'proofestry_default_profile', array( 'type' => 'string', 'sanitize_callback' => array( $this, 'sanitize_profile' ), 'default' => 'eu-ai-act-art50' ) );
	}

	/**
	 * Keep the stored key when the field is left blank; accept only a key-shaped value.
	 *
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	public function sanitize_key_option( $value ) {
		$value = is_string( $value ) ? trim( $value ) : '';
		if ( '' === $value ) {
			return self::key();
		}
		if ( ! Proofestry_Client::looks_like_key( $value ) ) {
			add_settings_error( 'proofestry_api_key', 'proofestry_bad_key', __( 'That does not look like a Proofestry API key (it starts with pf_live_ or pf_test_). The previous key was kept.', 'proofestry' ) );
			return self::key();
		}
		return $value;
	}

	/**
	 * @param mixed $value Submitted value.
	 * @return int
	 */
	public function sanitize_bool( $value ) {
		return empty( $value ) ? 0 : 1;
	}

	/**
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	public function sanitize_profile( $value ) {
		return in_array( $value, array( 'eu-ai-act-art50', 'ca-ai-transparency-act', 'provenance-only' ), true ) ? $value : 'eu-ai-act-art50';
	}

	/**
	 * The key with all but the last four characters hidden.
	 *
	 * @return string
	 */
	private function masked_key() {
		$key = self::key();
		return '' === $key ? '' : substr( $key, 0, 8 ) . str_repeat( "\xE2\x80\xA2", 8 ) . substr( $key, -4 );
	}

	/**
	 * Handle the "Check connection" button: call the usage endpoint and remember the answer for the page (never the key).
	 *
	 * @return void
	 */
	public function check_connection() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'proofestry' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'proofestry_check' );
		$result = ( new Proofestry_Client( self::key() ) )->usage();
		set_transient( 'proofestry_check_' . get_current_user_id(), is_wp_error( $result ) ? array( 'error' => $result->get_error_message() ) : $result, 120 );
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::PAGE ) );
		exit;
	}

	/**
	 * Show (once) the problems the media hooks recorded for this user.
	 *
	 * @return void
	 */
	public function notices() {
		$key   = 'proofestry_notice_' . get_current_user_id();
		$notes = get_transient( $key );
		if ( empty( $notes ) || ! is_array( $notes ) ) {
			return;
		}
		delete_transient( $key );
		foreach ( array_slice( array_unique( $notes ), 0, 3 ) as $note ) {
			echo '<div class="notice notice-warning is-dismissible"><p><strong>Proofestry:</strong> ' . esc_html( $note ) . '</p></div>';
		}
	}

	/**
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$check = get_transient( 'proofestry_check_' . get_current_user_id() );
		delete_transient( 'proofestry_check_' . get_current_user_id() );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Proofestry', 'proofestry' ); ?></h1>
			<p><?php esc_html_e( 'Proofestry removes location and device data from the photos you upload, scans documents for hidden content, and can mark AI-generated images with a disclosure. It works with files up to 1 GiB. It needs an API key from a Proofestry subscription.', 'proofestry' ); ?>
				<a href="https://www.proofestry.com/pricing/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get a key', 'proofestry' ); ?></a></p>

			<?php if ( is_array( $check ) ) : ?>
				<?php if ( isset( $check['error'] ) ) : ?>
					<div class="notice notice-error inline"><p><?php echo esc_html( $check['error'] ); ?></p></div>
				<?php else : ?>
					<div class="notice notice-success inline"><p>
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: plan name, 2: units left, 3: units per minute */
								__( 'Connected. Plan: %1$s. Units left now: %2$s (refills at %3$s a minute).', 'proofestry' ),
								isset( $check['tier'] ) ? (string) $check['tier'] : '?',
								isset( $check['bucket']['remaining'] ) ? (string) (int) $check['bucket']['remaining'] : '?',
								isset( $check['limits']['units_per_min'] ) ? (string) (int) $check['limits']['units_per_min'] : '?'
							)
						);
						?>
					</p></div>
				<?php endif; ?>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'proofestry' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="proofestry_api_key"><?php esc_html_e( 'API key', 'proofestry' ); ?></label></th>
						<td>
							<input type="password" id="proofestry_api_key" name="proofestry_api_key" value="" class="regular-text" autocomplete="off" placeholder="<?php echo esc_attr( '' === $this->masked_key() ? 'pf_live_...' : $this->masked_key() ); ?>">
							<p class="description"><?php esc_html_e( 'Paste a key to set or replace it; leave blank to keep the current one. It is stored in your database and sent only to Proofestry.', 'proofestry' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'On upload', 'proofestry' ); ?></th>
						<td>
							<label><input type="checkbox" name="proofestry_clean_uploads" value="1" <?php checked( 1, (int) self::get( 'clean_uploads', 1 ) ); ?>> <?php esc_html_e( 'Remove location, device and other private metadata from JPEG, PNG and WebP images (1 unit each). Images over 1 MB, up to 1 GiB, are cleaned in the background.', 'proofestry' ); ?></label><br>
							<label><input type="checkbox" name="proofestry_scan_uploads" value="1" <?php checked( 1, (int) self::get( 'scan_uploads', 1 ) ); ?>> <?php esc_html_e( 'Scan PDF, Office and text files for hidden content, scripts and instructions aimed at AI (2 units each). Files over 4 MB, up to 1 GiB, are scanned in the background.', 'proofestry' ); ?></label><br>
							<label><input type="checkbox" name="proofestry_block_high_risk" value="1" <?php checked( 1, (int) self::get( 'block_high_risk', 0 ) ); ?>> <?php esc_html_e( 'Reject uploads the scan rates high risk (files up to 4 MB). Off by default: a scan reports signals, not verdicts.', 'proofestry' ); ?></label><br>
							<label><input type="checkbox" name="proofestry_privacy_media" value="1" <?php checked( 1, (int) self::get( 'privacy_media', 1 ) ); ?>> <?php esc_html_e( 'Check HEIC photos and videos for location and device data and show it in the Media Library (1 unit each). They cannot be cleaned, only flagged.', 'proofestry' ); ?></label><br>
							<label><input type="checkbox" name="proofestry_check_provenance" value="1" <?php checked( 1, (int) self::get( 'check_provenance', 0 ) ); ?>> <?php esc_html_e( 'Check images for Content Credentials and AI-generation signals (1 unit each).', 'proofestry' ); ?></label><br>
							<label><input type="checkbox" name="proofestry_check_redactions" value="1" <?php checked( 1, (int) self::get( 'check_redactions', 0 ) ); ?>> <?php esc_html_e( 'Check PDFs for black-box redactions that leave the text underneath readable (3 units each).', 'proofestry' ); ?></label><br>
							<label><input type="checkbox" name="proofestry_timestamp_uploads" value="1" <?php checked( 1, (int) self::get( 'timestamp_uploads', 0 ) ); ?>> <?php esc_html_e( 'Timestamp every upload: an independent proof that the file existed at that time. Only the file\'s SHA-256 is sent, never the file (2 units each).', 'proofestry' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'When you publish', 'proofestry' ); ?></th>
						<td>
							<label><input type="checkbox" name="proofestry_snapshot_links" value="1" <?php checked( 1, (int) self::get( 'snapshot_links', 0 ) ); ?>> <?php esc_html_e( 'Record the links to other sites in a post (up to 10): what each page said and when, with an independent timestamp (3 units a link). The pages are fetched by Proofestry, not stored.', 'proofestry' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'When you mark an image as AI-generated', 'proofestry' ); ?></th>
						<td>
							<p><label><?php esc_html_e( 'Profile', 'proofestry' ); ?>
								<select name="proofestry_default_profile">
									<?php
									foreach ( array( 'eu-ai-act-art50' => 'EU AI Act, Article 50', 'ca-ai-transparency-act' => 'California AI Transparency Act', 'provenance-only' => 'Provenance only' ) as $value => $label ) {
										echo '<option value="' . esc_attr( $value ) . '"' . selected( $value, (string) self::get( 'default_profile', 'eu-ai-act-art50' ), false ) . '>' . esc_html( $label ) . '</option>';
									}
									?>
								</select></label></p>
							<p><label><?php esc_html_e( 'Provider (who provides the AI system)', 'proofestry' ); ?><br>
								<input type="text" class="regular-text" name="proofestry_provider_name" maxlength="100" value="<?php echo esc_attr( (string) self::get( 'provider_name', '' ) ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>"></label></p>
							<p><label><?php esc_html_e( 'AI system name', 'proofestry' ); ?><br>
								<input type="text" class="regular-text" name="proofestry_system_name" maxlength="100" value="<?php echo esc_attr( (string) self::get( 'system_name', '' ) ); ?>"></label></p>
							<p><label><?php esc_html_e( 'AI system version', 'proofestry' ); ?><br>
								<input type="text" class="regular-text" name="proofestry_system_version" maxlength="50" value="<?php echo esc_attr( (string) self::get( 'system_version', '' ) ); ?>"></label></p>
							<p><label><input type="checkbox" name="proofestry_show_badge" value="1" <?php checked( 1, (int) self::get( 'show_badge', 0 ) ); ?>> <?php esc_html_e( 'Show a small "Content Credentials" badge under images you marked, in posts and pages.', 'proofestry' ); ?></label></p>
							<p class="description"><?php esc_html_e( 'Marking is something you choose for each image (Media, edit an image, "Mark as AI-generated"). Marking uses 30 units. Marks help meet disclosure rules; they do not guarantee compliance, and the signing profiles are in beta.', 'proofestry' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( 'Connection', 'proofestry' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="proofestry_check">
				<?php wp_nonce_field( 'proofestry_check' ); ?>
				<?php submit_button( __( 'Check connection', 'proofestry' ), 'secondary', 'submit', false ); ?>
			</form>
			<p class="description"><?php esc_html_e( 'If a Proofestry call fails, your upload still goes through unchanged. The plugin never blocks an upload because of an error.', 'proofestry' ); ?></p>
		</div>
		<?php
	}
}
