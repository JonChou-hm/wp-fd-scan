<?php
/**
 * Admin settings page
 *
 * @package Airgentic
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Airgentic Admin Settings Class
 */
class Airgentic_Admin_Settings {

	/**
	 * Option group name
	 *
	 * @var string
	 */
	private const OPTION_GROUP = 'airgentic';

	/**
	 * Option name
	 *
	 * @var string
	 */
	private const OPTION_NAME = 'airgentic_options';

	/**
	 * Constructor
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_post_airgentic_create_search_page', array( $this, 'handle_create_search_page' ) );
		add_action( 'admin_notices', array( $this, 'maybe_search_page_notice' ) );
	}

	/**
	 * Add settings page to WordPress admin
	 */
	public function add_settings_page() {
		add_options_page(
			__( 'Airgentic Settings', 'airgentic' ),
			__( 'Airgentic', 'airgentic' ),
			'manage_options',
			'airgentic',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Register plugin settings
	 */
	public function register_settings() {
		register_setting(
			self::OPTION_GROUP,
			self::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_options' ),
				'default'           => Airgentic::default_options(),
			)
		);

		add_settings_section(
			'airgentic_main',
			__( 'Configuration', 'airgentic' ),
			array( $this, 'render_section_info' ),
			self::OPTION_GROUP
		);

		add_settings_field(
			'account_id',
			__( 'Account ID', 'airgentic' ) . ' <span style="color:red;">*</span>',
			array( $this, 'render_text_field' ),
			self::OPTION_GROUP,
			'airgentic_main',
			array(
				'label_for'   => 'account_id',
				'description' => __( 'Required. Your Airgentic account identifier.', 'airgentic' ),
			)
		);

		add_settings_field(
			'service_id',
			__( 'Service ID', 'airgentic' ) . ' <span style="color:red;">*</span>',
			array( $this, 'render_text_field' ),
			self::OPTION_GROUP,
			'airgentic_main',
			array(
				'label_for'   => 'service_id',
				'description' => __( 'Required. Your service identifier (typically "website").', 'airgentic' ),
			)
		);

		add_settings_field(
			'enable_on_front',
			__( 'Enable on Front-end', 'airgentic' ),
			array( $this, 'render_checkbox_field' ),
			self::OPTION_GROUP,
			'airgentic_main',
			array(
				'label_for' => 'enable_on_front',
				'label'     => __( 'Load Airgentic on all front-end pages', 'airgentic' ),
			)
		);

		add_settings_field(
			'testing_mode',
			__( 'Testing Mode', 'airgentic' ),
			array( $this, 'render_testing_mode_field' ),
			self::OPTION_GROUP,
			'airgentic_main',
			array( 'label_for' => 'testing_mode' )
		);

		add_settings_field(
			'traffic_percent',
			__( 'Show to % of visitors', 'airgentic' ),
			array( $this, 'render_traffic_percent_field' ),
			self::OPTION_GROUP,
			'airgentic_main',
			array( 'label_for' => 'traffic_percent' )
		);

		add_settings_section(
			'airgentic_search',
			__( 'Site Search', 'airgentic' ),
			array( $this, 'render_search_section_info' ),
			self::OPTION_GROUP
		);

		add_settings_field(
			'search_mode',
			__( 'Search mode', 'airgentic' ),
			array( $this, 'render_search_mode_field' ),
			self::OPTION_GROUP,
			'airgentic_search',
			array( 'label_for' => 'search_mode' )
		);

		add_settings_field(
			'search_page_id',
			__( 'Search page', 'airgentic' ),
			array( $this, 'render_search_page_field' ),
			self::OPTION_GROUP,
			'airgentic_search',
			array( 'label_for' => 'search_page_id' )
		);

		add_settings_field(
			'rewrite_search_forms',
			__( 'Rewrite WordPress search forms', 'airgentic' ),
			array( $this, 'render_checkbox_field' ),
			self::OPTION_GROUP,
			'airgentic_search',
			array(
				'label_for' => 'rewrite_search_forms',
				'label'     => __( 'Point the Search block, Search widget, and theme search form at the Airgentic search page (inline mode)', 'airgentic' ),
			)
		);

		add_settings_field(
			'redirect_s',
			__( 'Redirect WordPress searches', 'airgentic' ),
			array( $this, 'render_checkbox_field' ),
			self::OPTION_GROUP,
			'airgentic_search',
			array(
				'label_for' => 'redirect_s',
				'label'     => __( 'Redirect ?s= searches to the Airgentic search page (inline mode)', 'airgentic' ),
			)
		);

		add_settings_field(
			'search_input_id',
			__( 'Non-WordPress search input', 'airgentic' ),
			array( $this, 'render_text_field' ),
			self::OPTION_GROUP,
			'airgentic_search',
			array(
				'label_for'   => 'search_input_id',
				'placeholder' => 'searchInput or .header-search',
				'description' => __( 'Leave blank in inline mode. A WordPress search form (Search block, Search widget, or a theme form with an input named s) is found automatically. Fill this in only for a search box that is not a WordPress form: the HTML id of the text field, or a class name with a leading dot. Use the text field, not the icon that opens it. In overlay mode this field is required, and names the text field that opens the popup.', 'airgentic' ),
			)
		);

		add_settings_field(
			'search_button_id',
			__( 'Non-WordPress search button', 'airgentic' ),
			array( $this, 'render_text_field' ),
			self::OPTION_GROUP,
			'airgentic_search',
			array(
				'label_for'   => 'search_button_id',
				'placeholder' => 'searchButton',
				'description' => __( 'Leave blank in inline mode. A WordPress search button submits its form and needs no id. Fill this in only for a non-WordPress search box whose button does not submit the form, or in overlay mode when that button should open the popup. Not the icon that opens a search overlay.', 'airgentic' ),
			)
		);
	}

	/**
	 * Render main section information
	 */
	public function render_section_info() {
		echo '<p>' . esc_html__( 'Configure your Airgentic account details below. You can find these in your Airgentic admin dashboard.', 'airgentic' ) . '</p>';
	}

	/**
	 * Render Site Search section information
	 */
	public function render_search_section_info() {
		echo '<p>' . esc_html__( 'Inline search (recommended) uses a results page on your site. Overlay search opens Airgentic in a popup instead. Existing installs that already set a search input ID keep overlay mode until you change it.', 'airgentic' ) . '</p>';
	}

	/**
	 * Render text field
	 *
	 * @param array $args Field arguments.
	 */
	public function render_text_field( $args ) {
		$options     = Airgentic::get_plugin_options();
		$id          = $args['label_for'];
		$value       = isset( $options[ $id ] ) ? $options[ $id ] : '';
		$placeholder = isset( $args['placeholder'] ) ? $args['placeholder'] : '';

		printf(
			'<input type="text" id="%1$s" name="%2$s[%1$s]" value="%3$s" class="regular-text" placeholder="%4$s" />',
			esc_attr( $id ),
			esc_attr( self::OPTION_NAME ),
			esc_attr( $value ),
			esc_attr( $placeholder )
		);

		if ( ! empty( $args['description'] ) ) {
			echo '<p class="description">' . esc_html( $args['description'] ) . '</p>';
		}
	}

	/**
	 * Render checkbox field
	 *
	 * @param array $args Field arguments.
	 */
	public function render_checkbox_field( $args ) {
		$options = Airgentic::get_plugin_options();
		$id      = $args['label_for'];
		$checked = ! empty( $options[ $id ] );
		$label   = isset( $args['label'] ) ? $args['label'] : '';

		printf(
			'<label><input type="checkbox" id="%1$s" name="%2$s[%1$s]" value="1" %3$s /> %4$s</label>',
			esc_attr( $id ),
			esc_attr( self::OPTION_NAME ),
			checked( $checked, true, false ),
			esc_html( $label )
		);
	}

	/**
	 * Render Testing Mode checkbox.
	 */
	public function render_testing_mode_field() {
		$options = Airgentic::get_plugin_options();
		$checked = ! empty( $options['testing_mode'] );

		printf(
			'<label><input type="checkbox" id="testing_mode" name="%1$s[testing_mode]" value="1" %2$s /> %3$s</label>',
			esc_attr( self::OPTION_NAME ),
			checked( $checked, true, false ),
			esc_html__( 'Only logged-in WordPress users can see Airgentic', 'airgentic' )
		);
		echo '<p class="description">' . esc_html__( 'On by default for new installs. Log in to WordPress and browse the live site to preview chat and search. Turn Testing Mode off when you are ready for visitors. Show to % of visitors is ignored while Testing Mode is on (logged-in users always see Airgentic at 100%). Existing sites keep Testing Mode off until you turn it on.', 'airgentic' ) . '</p>';
	}

	/**
	 * Render the traffic-percent number field.
	 */
	public function render_traffic_percent_field() {
		$options = Airgentic::get_plugin_options();
		$value   = $options['traffic_percent'];
		$testing = ! empty( $options['testing_mode'] );
		$name    = self::OPTION_NAME . '[traffic_percent]';

		printf(
			'<input type="number" id="traffic_percent" name="%1$s" value="%2$s" class="small-text" min="0" max="100" step="1" placeholder="100"%3$s />',
			esc_attr( $name ),
			esc_attr( '' === $value ? '' : (string) $value ),
			disabled( $testing, true, false )
		);
		if ( $testing ) {
			printf(
				'<input type="hidden" id="traffic_percent_hidden" name="%1$s" value="%2$s" />',
				esc_attr( $name ),
				esc_attr( '' === $value ? '' : (string) $value )
			);
		}
		echo '<p class="description">' . esc_html__( 'Applies after you turn Testing Mode off. Leave blank (or 100) to show Airgentic to every visitor. Set 20 to show the floating chat widget to about 20% of browsers, chosen once per visitor. Dedicated search and Service Hub pages always load so those pages are never empty. Staff can append ?airgentic=1 or ?airgentic=0 to a URL to force on or off.', 'airgentic' ) . '</p>';
	}

	/**
	 * Render search mode select
	 */
	public function render_search_mode_field() {
		$options = Airgentic::get_plugin_options();
		$mode    = $options['search_mode'];

		$choices = array(
			'none'    => __( 'Disabled', 'airgentic' ),
			'inline'  => __( 'Inline search (recommended) — a results page on your site', 'airgentic' ),
			'overlay' => __( 'Overlay search — popup on the current page', 'airgentic' ),
		);

		echo '<select id="search_mode" name="' . esc_attr( self::OPTION_NAME ) . '[search_mode]">';
		foreach ( $choices as $value => $label ) {
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( $value ),
				selected( $mode, $value, false ),
				esc_html( $label )
			);
		}
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'Ask Airgentic support to confirm inline search is enabled for your service before choosing Inline search.', 'airgentic' ) . '</p>';
	}

	/**
	 * Render search page dropdown
	 */
	public function render_search_page_field() {
		$options = Airgentic::get_plugin_options();
		$page_id = absint( $options['search_page_id'] );

		wp_dropdown_pages(
			array(
				'name'              => self::OPTION_NAME . '[search_page_id]',
				'id'                => 'search_page_id',
				'echo'              => 1,
				'show_option_none' => __( '— Select a page —', 'airgentic' ),
				'option_none_value' => '0',
				'selected'          => $page_id,
			)
		);

		echo '<p class="description">' . esc_html__( 'Used for inline search. The page should contain the [airgentic_search] shortcode. Use the button below to create one, or pick an existing page.', 'airgentic' ) . '</p>';
	}

	/**
	 * Sanitize options
	 *
	 * @param array $input Raw input values.
	 * @return array Sanitized values.
	 */
	public function sanitize_options( $input ) {
		if ( ! is_array( $input ) ) {
			$input = array();
		}

		$sanitized = array();

		$sanitized['account_id'] = isset( $input['account_id'] ) ? sanitize_text_field( $input['account_id'] ) : '';
		$sanitized['service_id'] = isset( $input['service_id'] ) ? sanitize_text_field( $input['service_id'] ) : '';

		$sanitized['search_input_id']  = isset( $input['search_input_id'] ) ? $this->sanitize_selector( $input['search_input_id'] ) : '';
		$sanitized['search_button_id'] = isset( $input['search_button_id'] ) ? $this->sanitize_selector( $input['search_button_id'] ) : '';

		$sanitized['enable_on_front']      = ! empty( $input['enable_on_front'] ) ? 1 : 0;
		$sanitized['testing_mode']         = ! empty( $input['testing_mode'] ) ? 1 : 0;
		$sanitized['rewrite_search_forms'] = ! empty( $input['rewrite_search_forms'] ) ? 1 : 0;
		$sanitized['redirect_s']           = ! empty( $input['redirect_s'] ) ? 1 : 0;
		$sanitized['traffic_percent']      = Airgentic::normalise_traffic_percent( $input['traffic_percent'] ?? '' );

		$mode = isset( $input['search_mode'] ) ? sanitize_key( $input['search_mode'] ) : 'none';
		$sanitized['search_mode'] = in_array( $mode, array( 'none', 'inline', 'overlay' ), true ) ? $mode : 'none';

		$sanitized['search_page_id'] = isset( $input['search_page_id'] ) ? absint( $input['search_page_id'] ) : 0;

		return $sanitized;
	}

	/**
	 * Sanitize an element id, class name, or comma-separated list of either.
	 *
	 * @param string $value Raw value.
	 * @return string Sanitized value.
	 */
	private function sanitize_selector( $value ) {
		$value = is_string( $value ) ? trim( $value ) : '';
		return preg_replace( '/[^A-Za-z0-9_.,\s-]/', '', $value );
	}

	/**
	 * Create a Search page that contains the Site Search shortcode.
	 */
	public function handle_create_search_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to create a search page.', 'airgentic' ) );
		}

		check_admin_referer( 'airgentic_create_search_page' );

		$options = Airgentic::get_plugin_options();
		$status  = 'created';
		$page_id = absint( $options['search_page_id'] );

		if ( $page_id && 'publish' === get_post_status( $page_id ) ) {
			$page    = get_post( $page_id );
			$status  = $this->ensure_search_shortcode_on_page( $page );
			$page_id = (int) $page->ID;
		} else {
			$existing = get_page_by_path( 'search' );
			if ( $existing instanceof WP_Post && 'page' === $existing->post_type ) {
				$status  = $this->ensure_search_shortcode_on_page( $existing );
				$page_id = (int) $existing->ID;
			} else {
				$page_id = wp_insert_post(
					array(
						'post_title'   => __( 'Search', 'airgentic' ),
						'post_name'    => 'search',
						'post_status'  => 'publish',
						'post_type'    => 'page',
						'post_content' => '[airgentic_search]',
					),
					true
				);

				if ( is_wp_error( $page_id ) || ! $page_id ) {
					$redirect = add_query_arg(
						array(
							'page'                   => 'airgentic',
							'airgentic-search-page' => 'error',
						),
						admin_url( 'options-general.php' )
					);
					wp_safe_redirect( $redirect );
					exit;
				}

				$status = 'created';
			}
		}

		$options['search_page_id'] = $page_id;
		if ( 'none' === $options['search_mode'] ) {
			$options['search_mode'] = 'inline';
		}
		update_option( self::OPTION_NAME, $options );

		$redirect = add_query_arg(
			array(
				'page'                   => 'airgentic',
				'airgentic-search-page' => $status,
			),
			admin_url( 'options-general.php' )
		);
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Append the search shortcode to a page if it is missing.
	 *
	 * @param WP_Post $page Page object.
	 * @return string Notice code: created or updated.
	 */
	private function ensure_search_shortcode_on_page( $page ) {
		if ( ! $page instanceof WP_Post ) {
			return 'error';
		}

		if ( false !== strpos( $page->post_content, '[airgentic_search]' ) ) {
			return 'exists';
		}

		$updated = wp_update_post(
			array(
				'ID'           => $page->ID,
				'post_content' => rtrim( $page->post_content ) . "\n\n[airgentic_search]",
			),
			true
		);

		return is_wp_error( $updated ) ? 'error' : 'updated';
	}

	/**
	 * Show a notice after creating or updating the search page.
	 */
	public function maybe_search_page_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only query flag after admin-post redirect.
		if ( empty( $_GET['page'] ) || 'airgentic' !== $_GET['page'] || empty( $_GET['airgentic-search-page'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$code = sanitize_key( wp_unslash( $_GET['airgentic-search-page'] ) );

		$messages = array(
			'created' => array(
				'updated',
				__( 'Search page created. It contains the [airgentic_search] shortcode. Choose Inline search and save settings if you have not already.', 'airgentic' ),
			),
			'updated' => array(
				'updated',
				__( 'The selected Search page did not include the shortcode, so [airgentic_search] was added.', 'airgentic' ),
			),
			'exists'  => array(
				'updated',
				__( 'That page already contains the Site Search shortcode. It is now selected as your Search page.', 'airgentic' ),
			),
			'error'   => array(
				'error',
				__( 'The Search page could not be created. Create a page manually, add [airgentic_search], and select it above.', 'airgentic' ),
			),
		);

		if ( ! isset( $messages[ $code ] ) ) {
			return;
		}

		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $messages[ $code ][0] ),
			esc_html( $messages[ $code ][1] )
		);
	}

	/**
	 * Render settings page
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Checking WordPress-set flag, Settings API handles nonces via settings_fields()
		if ( isset( $_GET['settings-updated'] ) ) {
			add_settings_error(
				'airgentic_messages',
				'airgentic_message',
				__( 'Settings saved successfully.', 'airgentic' ),
				'updated'
			);
		}

		settings_errors( 'airgentic_messages' );
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<form action="options.php" method="post">
				<?php
				settings_fields( self::OPTION_GROUP );
				do_settings_sections( self::OPTION_GROUP );
				submit_button( __( 'Save Settings', 'airgentic' ) );
				?>
			</form>

			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" style="margin-top: 1em;">
				<?php wp_nonce_field( 'airgentic_create_search_page' ); ?>
				<input type="hidden" name="action" value="airgentic_create_search_page" />
				<?php
				submit_button(
					__( 'Create Search page', 'airgentic' ),
					'secondary',
					'submit',
					false
				);
				?>
				<p class="description">
					<?php esc_html_e( 'Creates a published page titled Search (slug: search) containing [airgentic_search]. If that slug already exists, the shortcode is added to the existing page. This does not run on plugin activation.', 'airgentic' ); ?>
				</p>
			</form>

			<hr style="margin: 30px 0;">

			<h2><?php esc_html_e( 'How to Use', 'airgentic' ); ?></h2>

			<h3><?php esc_html_e( 'Step 1: Enable the plugin', 'airgentic' ); ?></h3>
			<p><?php esc_html_e( 'Enter your Account ID and Service ID above, and ensure "Enable on Front-end" is checked. New installs start in Testing Mode, so only logged-in WordPress users see Airgentic.', 'airgentic' ); ?></p>

			<h3><?php esc_html_e( 'Step 2: Preview, then go live', 'airgentic' ); ?></h3>
			<p><?php esc_html_e( 'Stay logged in and browse the live site to check the hover widget, search, and Service Hub. Turn Testing Mode off when you are ready for visitors.', 'airgentic' ); ?></p>
			<p><?php esc_html_e( 'After Testing Mode is off, optionally set Show to % of visitors (for example 20) to roll the floating chat widget out to a subset of browsers. Leave it blank to show it to everyone. Dedicated search and Service Hub pages always load.', 'airgentic' ); ?></p>

			<h3><?php esc_html_e( 'Step 3: Service Hub (optional)', 'airgentic' ); ?></h3>
			<p><?php esc_html_e( 'Add this shortcode to any page or post where you want the full chat window:', 'airgentic' ); ?></p>
			<p><code>[airgentic_service_hub]</code></p>
			<p><?php esc_html_e( 'The shortcode outputs:', 'airgentic' ); ?> <code>&lt;div id="airgentic"&gt;&lt;/div&gt;</code></p>

			<h3><?php esc_html_e( 'Step 4: Site Search — inline (recommended)', 'airgentic' ); ?></h3>
			<ol>
				<li><?php esc_html_e( 'Set Search mode to Inline search.', 'airgentic' ); ?></li>
				<li><?php esc_html_e( 'Click Create Search page, or create a page yourself and add [airgentic_search].', 'airgentic' ); ?></li>
				<li><?php esc_html_e( 'Leave Rewrite WordPress search forms and Redirect WordPress searches checked so header search submits to that page as /search?query=…', 'airgentic' ); ?></li>
				<li><?php esc_html_e( 'Save settings. Try a search from your header.', 'airgentic' ); ?></li>
			</ol>
			<p><?php esc_html_e( 'The search shortcode outputs:', 'airgentic' ); ?> <code>&lt;div data-airgentic="search"&gt;&lt;/div&gt;</code></p>
			<p><?php esc_html_e( 'If your header search is custom HTML (not the WordPress Search block or widget), enter its input id or class above.', 'airgentic' ); ?></p>

			<h3><?php esc_html_e( 'Step 5: Overlay search (alternative)', 'airgentic' ); ?></h3>
			<p><?php esc_html_e( 'Set Search mode to Overlay search and enter the id or class of your search input. No search page is required. Do not also put [airgentic_search] on a page.', 'airgentic' ); ?></p>

			<h3><?php esc_html_e( 'Getting your credentials', 'airgentic' ); ?></h3>
			<p>
				<?php
				printf(
					/* translators: %s: Airgentic website URL */
					esc_html__( 'You can find your Account ID and Service ID in your %s.', 'airgentic' ),
					'<a href="https://www.airgentic.com" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Airgentic admin dashboard', 'airgentic' ) . '</a>'
				);
				?>
			</p>

			<hr style="margin: 30px 0;">

			<h2><?php esc_html_e( 'Need Help?', 'airgentic' ); ?></h2>
			<p>
				<?php
				printf(
					/* translators: %s: Airgentic WordPress integration guide URL */
					esc_html__( 'Install guide: %s', 'airgentic' ),
					'<a href="https://www.airgentic.com/integrations/wordpress" target="_blank" rel="noopener noreferrer">www.airgentic.com/integrations/wordpress</a>'
				);
				?>
			</p>
			<p>
				<?php
				printf(
					/* translators: %s: Airgentic Site Search integration guide URL */
					esc_html__( 'Site Search details: %s', 'airgentic' ),
					'<a href="https://help.airgentic.com/help/site-search-website-integration" target="_blank" rel="noopener noreferrer">help.airgentic.com/help/site-search-website-integration</a>'
				);
				?>
			</p>
		</div>
		<script>
		(function () {
			var mode = document.getElementById('testing_mode');
			var percent = document.getElementById('traffic_percent');
			if (!mode || !percent) {
				return;
			}
			function syncTestingMode() {
				var hidden = document.getElementById('traffic_percent_hidden');
				if (mode.checked) {
					percent.disabled = true;
					if (!hidden) {
						hidden = document.createElement('input');
						hidden.type = 'hidden';
						hidden.id = 'traffic_percent_hidden';
						hidden.name = percent.name;
						percent.parentNode.appendChild(hidden);
					}
					hidden.value = percent.value;
				} else {
					percent.disabled = false;
					if (hidden) {
						hidden.parentNode.removeChild(hidden);
					}
				}
			}
			mode.addEventListener('change', syncTestingMode);
			percent.addEventListener('input', function () {
				var hidden = document.getElementById('traffic_percent_hidden');
				if (hidden) {
					hidden.value = percent.value;
				}
			});
			syncTestingMode();
		})();
		</script>
		<?php
	}
}

new Airgentic_Admin_Settings();
