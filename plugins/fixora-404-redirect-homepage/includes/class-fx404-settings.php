<?php
/**
 * Settings screen (Settings API).
 *
 * @package Fixora404RedirectHomepage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin settings for Fixora 404 Redirect Homepage.
 */
class FX404_Settings {

	/**
	 * Singleton instance.
	 *
	 * @var FX404_Settings|null
	 */
	private static $instance = null;

	/**
	 * Settings page slug.
	 */
	const PAGE_SLUG = 'fixora-404-redirect-homepage';

	/**
	 * Option names.
	 */
	const OPTION_MODE        = 'fx404_redirect_mode';
	const OPTION_TYPE        = 'fx404_redirect_type';
	const OPTION_DESTINATION = 'fx404_redirect_destination';
	const OPTION_PAGE_ID     = 'fx404_redirect_page_id';
	const OPTION_LOG_ENABLED = 'fx404_log_enabled';
	const OPTION_LOG         = 'fx404_404_log';

	/**
	 * Settings group for Settings API.
	 */
	const SETTINGS_GROUP = 'fx404_settings_group';

	/**
	 * Admin notice after privileged actions.
	 *
	 * @var string
	 */
	private $admin_notice = '';

	/**
	 * Result message from self-test redirect.
	 *
	 * @var string
	 */
	private $test_result_message = '';

	/**
	 * Whether the self-test passed.
	 *
	 * @var bool
	 */
	private $test_result_pass = false;

	/**
	 * Get singleton instance.
	 *
	 * @return FX404_Settings
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_init', array( $this, 'handle_privileged_actions' ), 5 );
		add_action( 'admin_menu', array( $this, 'add_options_page' ) );
		add_action( 'admin_notices', array( $this, 'render_admin_notices' ) );
	}

	/**
	 * Handle clear-log and test-redirect actions (nonce + capability).
	 */
	public function handle_privileged_actions() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( isset( $_POST['fx404_clear_log'] ) ) {
			check_admin_referer( 'fx404_clear_log_action', 'fx404_clear_log_nonce' );
			update_option( self::OPTION_LOG, array(), false );
			$this->admin_notice = __( '404 redirect log cleared.', 'fixora-404-redirect-homepage' );
			return;
		}

		if ( isset( $_POST['fx404_test_redirect'] ) ) {
			check_admin_referer( 'fx404_test_redirect_action', 'fx404_test_redirect_nonce' );
			$this->run_redirect_self_test();
		}
	}

	/**
	 * Self-test: request a random nonexistent URL and verify redirect headers.
	 */
	private function run_redirect_self_test() {
		$redirect = FX404_Redirect::instance();

		if ( ! $redirect->is_enabled() ) {
			$this->test_result_pass    = false;
			$this->test_result_message = __( 'Redirect is Off. Turn it On and save before testing.', 'fixora-404-redirect-homepage' );
			return;
		}

		$slug       = 'fx404-test-' . wp_generate_password( 12, false, false );
		$test_url   = home_url( '/' . $slug . '/' );
		$expected   = $redirect->get_destination_url();
		$status_exp = $redirect->get_redirect_status();

		$fx404_sslverify = false;
		if ( function_exists( 'wp_get_environment_type' ) && 'local' !== wp_get_environment_type() ) {
			$fx404_sslverify = true;
		}

		$response = wp_remote_get(
			$test_url,
			array(
				'timeout'     => 15,
				'redirection' => 0,
				'sslverify'   => $fx404_sslverify,
			)
		);

		if ( is_wp_error( $response ) ) {
			$this->test_result_pass    = false;
			$this->test_result_message = sprintf(
				/* translators: %s: error message */
				__( 'Test request failed: %s', 'fixora-404-redirect-homepage' ),
				esc_html( $response->get_error_message() )
			);
			return;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 301 !== $code && 302 !== $code ) {
			$this->test_result_pass    = false;
			$this->test_result_message = sprintf(
				/* translators: 1: HTTP status code, 2: expected status */
				__( 'Expected HTTP %2$d redirect, got %1$d.', 'fixora-404-redirect-homepage' ),
				$code,
				$status_exp
			);
			return;
		}

		if ( $code !== $status_exp ) {
			$this->test_result_pass    = false;
			$this->test_result_message = sprintf(
				/* translators: 1: received status, 2: configured status */
				__( 'Redirect status was %1$d but settings specify %2$d.', 'fixora-404-redirect-homepage' ),
				$code,
				$status_exp
			);
			return;
		}

		$location = wp_remote_retrieve_header( $response, 'location' );
		if ( ! is_string( $location ) || '' === $location ) {
			$this->test_result_pass    = false;
			$this->test_result_message = __( 'Redirect response had no Location header.', 'fixora-404-redirect-homepage' );
			return;
		}

		$location_norm = $this->normalize_url_for_admin_compare( $location );
		$expected_norm = $this->normalize_url_for_admin_compare( $expected );

		if ( $location_norm !== $expected_norm ) {
			$this->test_result_pass    = false;
			$this->test_result_message = sprintf(
				/* translators: 1: Location header, 2: expected URL */
				__( 'Location was %1$s but expected %2$s.', 'fixora-404-redirect-homepage' ),
				esc_html( $location ),
				esc_html( $expected )
			);
			return;
		}

		$this->test_result_pass    = true;
		$this->test_result_message = sprintf(
			/* translators: 1: HTTP status, 2: destination URL */
			__( 'PASS: missing URL returned HTTP %1$d to %2$s.', 'fixora-404-redirect-homepage' ),
			$code,
			esc_html( $expected )
		);
	}

	/**
	 * Normalize URL for comparing Location header to destination.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private function normalize_url_for_admin_compare( $url ) {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) ) {
			return '';
		}
		$path = isset( $parts['path'] ) ? untrailingslashit( $parts['path'] ) : '';
		if ( '' === $path || '/' === $path ) {
			$path = '';
		}
		$query = '';
		if ( ! empty( $parts['query'] ) && is_string( $parts['query'] ) ) {
			parse_str( $parts['query'], $args );
			if ( is_array( $args ) && ! empty( $args ) ) {
				ksort( $args );
				$query = http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
			}
		}
		if ( '' === $query ) {
			return $path;
		}
		return $path . '?' . $query;
	}

	/**
	 * Register options and fields.
	 */
	public function register_settings() {
		register_setting(
			self::SETTINGS_GROUP,
			self::OPTION_MODE,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_mode' ),
				'default'           => fx404_default_redirect_mode(),
			)
		);

		register_setting(
			self::SETTINGS_GROUP,
			self::OPTION_TYPE,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_redirect_type' ),
				'default'           => '302',
			)
		);

		register_setting(
			self::SETTINGS_GROUP,
			self::OPTION_DESTINATION,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_destination' ),
				'default'           => 'home',
			)
		);

		register_setting(
			self::SETTINGS_GROUP,
			self::OPTION_PAGE_ID,
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_page_id' ),
				'default'           => 0,
			)
		);

		register_setting(
			self::SETTINGS_GROUP,
			self::OPTION_LOG_ENABLED,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_log_enabled' ),
				'default'           => 'on',
			)
		);

		add_settings_section(
			'fx404_main_section',
			__( '404 redirect', 'fixora-404-redirect-homepage' ),
			array( $this, 'render_section_description' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			'fx404_redirect_mode_field',
			__( 'Redirect missing pages', 'fixora-404-redirect-homepage' ),
			array( $this, 'render_mode_field' ),
			self::PAGE_SLUG,
			'fx404_main_section'
		);

		add_settings_field(
			'fx404_redirect_type_field',
			__( 'Redirect type', 'fixora-404-redirect-homepage' ),
			array( $this, 'render_type_field' ),
			self::PAGE_SLUG,
			'fx404_main_section'
		);

		add_settings_field(
			'fx404_redirect_destination_field',
			__( 'Redirect destination', 'fixora-404-redirect-homepage' ),
			array( $this, 'render_destination_field' ),
			self::PAGE_SLUG,
			'fx404_main_section'
		);

		add_settings_field(
			'fx404_log_enabled_field',
			__( '404 redirect log', 'fixora-404-redirect-homepage' ),
			array( $this, 'render_log_enabled_field' ),
			self::PAGE_SLUG,
			'fx404_main_section'
		);
	}

	/**
	 * Sanitize redirect mode.
	 *
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	public function sanitize_mode( $value ) {
		$value = is_string( $value ) ? sanitize_key( $value ) : '';
		if ( in_array( $value, array( 'on', 'off' ), true ) ) {
			return $value;
		}
		return fx404_default_redirect_mode();
	}

	/**
	 * Sanitize redirect HTTP status type.
	 *
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	public function sanitize_redirect_type( $value ) {
		$value = is_string( $value ) ? sanitize_key( $value ) : '';
		if ( in_array( $value, array( '301', '302' ), true ) ) {
			return $value;
		}
		return '302';
	}

	/**
	 * Sanitize destination choice.
	 *
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	public function sanitize_destination( $value ) {
		$value = is_string( $value ) ? sanitize_key( $value ) : '';
		if ( in_array( $value, array( 'home', 'page' ), true ) ) {
			return $value;
		}
		return 'home';
	}

	/**
	 * Sanitize selected page ID.
	 *
	 * @param mixed $value Submitted value.
	 * @return int
	 */
	public function sanitize_page_id( $value ) {
		$page_id = absint( $value );
		if ( $page_id > 0 && 'publish' === get_post_status( $page_id ) ) {
			return $page_id;
		}
		return 0;
	}

	/**
	 * Sanitize log enabled flag.
	 *
	 * @param mixed $value Submitted value.
	 * @return string
	 */
	public function sanitize_log_enabled( $value ) {
		$value = is_string( $value ) ? sanitize_key( $value ) : '';
		return ( 'on' === $value ) ? 'on' : 'off';
	}

	/**
	 * Add settings page under Settings.
	 */
	public function add_options_page() {
		add_options_page(
			__( 'Fixora 404 Redirect Homepage', 'fixora-404-redirect-homepage' ),
			__( 'Fixora 404 Redirect', 'fixora-404-redirect-homepage' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_options_page' )
		);
	}

	/**
	 * Show notices for clear-log and similar actions.
	 */
	public function render_admin_notices() {
		if ( '' === $this->admin_notice ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || 'settings_page_' . self::PAGE_SLUG !== $screen->id ) {
			return;
		}
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $this->admin_notice ) . '</p></div>';
	}

	/**
	 * Section intro.
	 */
	public function render_section_description() {
		echo '<p>' . esc_html__(
			'Configure 404 redirect behavior: send visitors who hit a missing page to your homepage or another page on this site.',
			'fixora-404-redirect-homepage'
		) . '</p>';
	}

	/**
	 * Redirect on/off field.
	 */
	public function render_mode_field() {
		$current = get_option( self::OPTION_MODE, fx404_default_redirect_mode() );
		?>
		<fieldset>
			<legend class="screen-reader-text">
				<span><?php esc_html_e( 'Redirect missing pages', 'fixora-404-redirect-homepage' ); ?></span>
			</legend>
			<label>
				<input type="radio" name="<?php echo esc_attr( self::OPTION_MODE ); ?>" id="fx404_redirect_mode_on" value="on" <?php checked( $current, 'on' ); ?> />
				<?php esc_html_e( 'On', 'fixora-404-redirect-homepage' ); ?>
			</label>
			<br />
			<label>
				<input type="radio" name="<?php echo esc_attr( self::OPTION_MODE ); ?>" id="fx404_redirect_mode_off" value="off" <?php checked( $current, 'off' ); ?> />
				<?php esc_html_e( 'Off', 'fixora-404-redirect-homepage' ); ?>
			</label>
		</fieldset>
		<?php
	}

	/**
	 * Redirect type field (301 / 302).
	 */
	public function render_type_field() {
		$current = get_option( self::OPTION_TYPE, '302' );
		?>
		<fieldset>
			<legend class="screen-reader-text">
				<span><?php esc_html_e( 'Redirect type', 'fixora-404-redirect-homepage' ); ?></span>
			</legend>
			<label>
				<input type="radio" name="<?php echo esc_attr( self::OPTION_TYPE ); ?>" id="fx404_redirect_type_302" value="302" <?php checked( $current, '302' ); ?> />
				<?php esc_html_e( '302 (temporary, default)', 'fixora-404-redirect-homepage' ); ?>
			</label>
			<br />
			<label>
				<input type="radio" name="<?php echo esc_attr( self::OPTION_TYPE ); ?>" id="fx404_redirect_type_301" value="301" <?php checked( $current, '301' ); ?> />
				<?php esc_html_e( '301 (permanent)', 'fixora-404-redirect-homepage' ); ?>
			</label>
		</fieldset>
		<?php
	}

	/**
	 * Destination field (homepage or page).
	 */
	public function render_destination_field() {
		$destination = get_option( self::OPTION_DESTINATION, 'home' );
		$page_id     = absint( get_option( self::OPTION_PAGE_ID, 0 ) );
		?>
		<fieldset>
			<legend class="screen-reader-text">
				<span><?php esc_html_e( 'Redirect destination', 'fixora-404-redirect-homepage' ); ?></span>
			</legend>
			<label>
				<input type="radio" name="<?php echo esc_attr( self::OPTION_DESTINATION ); ?>" id="fx404_redirect_destination_home" value="home" <?php checked( $destination, 'home' ); ?> />
				<?php esc_html_e( 'Site homepage', 'fixora-404-redirect-homepage' ); ?>
			</label>
			<br />
			<label>
				<input type="radio" name="<?php echo esc_attr( self::OPTION_DESTINATION ); ?>" id="fx404_redirect_destination_page" value="page" <?php checked( $destination, 'page' ); ?> />
				<?php esc_html_e( 'A page on this site', 'fixora-404-redirect-homepage' ); ?>
			</label>
			<p>
				<label for="fx404_redirect_page_id"><?php esc_html_e( 'Choose page', 'fixora-404-redirect-homepage' ); ?></label><br />
				<?php
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core dropdown markup from get_pages_dropdown_markup().
				echo $this->get_pages_dropdown_markup( $page_id );
				?>
			</p>
		</fieldset>
		<?php
	}

	/**
	 * Build page dropdown markup for destination setting.
	 *
	 * @param int $page_id Selected page ID.
	 * @return string
	 */
	private function get_pages_dropdown_markup( $page_id ) {
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_dropdown_pages() returns escaped HTML.
		$markup = wp_dropdown_pages(
			array(
				'name'              => self::OPTION_PAGE_ID,
				'id'                => 'fx404_redirect_page_id',
				'selected'          => absint( $page_id ),
				'echo'              => 0,
				'show_option_none'  => __( '— Select —', 'fixora-404-redirect-homepage' ),
				'option_none_value' => '0',
			)
		);
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		return is_string( $markup ) ? $markup : '';
	}

	/**
	 * Log enabled checkbox.
	 */
	public function render_log_enabled_field() {
		$current = get_option( self::OPTION_LOG_ENABLED, 'on' );
		?>
		<input type="hidden" name="<?php echo esc_attr( self::OPTION_LOG_ENABLED ); ?>" value="off" />
		<label for="fx404_log_enabled">
			<input type="checkbox" name="<?php echo esc_attr( self::OPTION_LOG_ENABLED ); ?>" id="fx404_log_enabled" value="on" <?php checked( $current, 'on' ); ?> />
			<?php esc_html_e( 'Record the last 50 redirected 404 URLs (path, query, and referer — no IP addresses)', 'fixora-404-redirect-homepage' ); ?>
		</label>
		<?php
	}

	/**
	 * Render 404 log table.
	 */
	private function render_log_table() {
		$log = get_option( self::OPTION_LOG, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		$count = count( $log );

		echo '<h2>' . esc_html__( '404 redirect log', 'fixora-404-redirect-homepage' ) . '</h2>';
		echo '<p>' . esc_html(
			sprintf(
				/* translators: %d: number of log entries */
				_n( '%d entry stored (max 50).', '%d entries stored (max 50).', $count, 'fixora-404-redirect-homepage' ),
				$count
			)
		) . '</p>';

		if ( empty( $log ) ) {
			echo '<p>' . esc_html__( 'No redirected 404s logged yet.', 'fixora-404-redirect-homepage' ) . '</p>';
			return;
		}

		echo '<table class="widefat striped"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Date', 'fixora-404-redirect-homepage' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Requested URL', 'fixora-404-redirect-homepage' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Referer', 'fixora-404-redirect-homepage' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $log as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$date      = isset( $row['date'] ) ? (string) $row['date'] : '';
			$requested = isset( $row['requested'] ) ? (string) $row['requested'] : '';
			$referer   = isset( $row['referer'] ) ? (string) $row['referer'] : '';
			echo '<tr>';
			echo '<td>' . esc_html( $date ) . '</td>';
			echo '<td><code>' . esc_html( $requested ) . '</code></td>';
			echo '<td>' . ( '' !== $referer ? esc_html( $referer ) : '<em>' . esc_html__( '(none)', 'fixora-404-redirect-homepage' ) . '</em>' ) . '</td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
	}

	/**
	 * Render settings page.
	 */
	public function render_options_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<form action="options.php" method="post">
				<?php
				settings_fields( self::SETTINGS_GROUP );
				do_settings_sections( self::PAGE_SLUG );
				submit_button();
				?>
			</form>

			<?php $this->render_log_table(); ?>

			<form method="post" action="">
				<?php wp_nonce_field( 'fx404_clear_log_action', 'fx404_clear_log_nonce' ); ?>
				<p>
					<button type="submit" name="fx404_clear_log" class="button button-secondary" value="1">
						<?php esc_html_e( 'Clear log', 'fixora-404-redirect-homepage' ); ?>
					</button>
				</p>
			</form>

			<h2><?php esc_html_e( 'Test redirect now', 'fixora-404-redirect-homepage' ); ?></h2>
			<p><?php esc_html_e( 'Requests a random missing URL on this site and checks that it redirects to your configured destination.', 'fixora-404-redirect-homepage' ); ?></p>
			<?php if ( '' !== $this->test_result_message ) : ?>
				<div class="notice <?php echo $this->test_result_pass ? 'notice-success' : 'notice-error'; ?> inline">
					<p><?php echo esc_html( $this->test_result_message ); ?></p>
				</div>
			<?php endif; ?>
			<form method="post" action="">
				<?php wp_nonce_field( 'fx404_test_redirect_action', 'fx404_test_redirect_nonce' ); ?>
				<p>
					<button type="submit" name="fx404_test_redirect" class="button button-secondary" value="1">
						<?php esc_html_e( 'Test redirect now', 'fixora-404-redirect-homepage' ); ?>
					</button>
				</p>
			</form>
		</div>
		<?php
	}
}
