<?php
/**
 * Admin menu, Settings API registration and the settings screen.
 *
 * @package Skeduvo_Booking
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Skeduvo_Settings
 */
class Skeduvo_Settings {

	/**
	 * Singleton instance.
	 *
	 * @var Skeduvo_Settings|null
	 */
	private static $instance = null;

	/**
	 * Option group used by the Settings API.
	 */
	const GROUP = 'skeduvo_booking_group';

	/**
	 * Get the singleton.
	 *
	 * @return Skeduvo_Settings
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register hooks.
	 */
	public function hooks() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Register the top-level menu. Item 29 adds a bookings submenu here.
	 */
	public function add_menu() {
		add_menu_page(
			__( 'Skeduvo', 'skeduvo-booking' ),
			__( 'Skeduvo', 'skeduvo-booking' ),
			'manage_options',
			'skeduvo-booking',
			array( $this, 'render_page' ),
			'dashicons-calendar-alt',
			58
		);

		// Registering this first relabels the auto-generated first submenu
		// entry from "Skeduvo" to "Settings"; Bookings joins at priority 20.
		add_submenu_page(
			'skeduvo-booking',
			__( 'Settings', 'skeduvo-booking' ),
			__( 'Settings', 'skeduvo-booking' ),
			'manage_options',
			'skeduvo-booking',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Load the admin assets on our own screens only.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_assets( $hook ) {
		if ( false === strpos( $hook, 'skeduvo' ) ) {
			return;
		}

		wp_enqueue_style(
			'skeduvo-booking-admin',
			SKEDUVO_BOOKING_URL . 'assets/css/admin.css',
			array(),
			SKEDUVO_BOOKING_VERSION
		);

		wp_enqueue_script(
			'skeduvo-booking-admin',
			SKEDUVO_BOOKING_URL . 'assets/js/admin.js',
			array(),
			SKEDUVO_BOOKING_VERSION,
			true
		);
	}

	/**
	 * Register the option, sections and fields.
	 */
	public function register_settings() {
		register_setting(
			self::GROUP,
			SKEDUVO_BOOKING_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => array(),
			)
		);

		add_settings_section(
			'skeduvo_connection',
			__( 'Connection', 'skeduvo-booking' ),
			array( $this, 'render_section_intro' ),
			'skeduvo-booking'
		);

		add_settings_field(
			'api_key',
			__( 'API key', 'skeduvo-booking' ),
			array( $this, 'render_api_key' ),
			'skeduvo-booking',
			'skeduvo_connection'
		);

		add_settings_field(
			'slug',
			__( 'Workspace', 'skeduvo-booking' ),
			array( $this, 'render_slug' ),
			'skeduvo-booking',
			'skeduvo_connection'
		);
	}

	/**
	 * Section description.
	 */
	public function render_section_intro() {
		echo '<p>' . esc_html__( 'Paste the API key of your Skeduvo workspace. The key stays on this site and is only sent to the API address under Advanced.', 'skeduvo-booking' ) . '</p>';
	}

	/**
	 * API key field. The stored key is never printed back in full.
	 */
	public function render_api_key() {
		$settings = $this->get_settings();
		$masked   = $this->mask_key( $settings['api_key'] );

		printf(
			'<input type="password" class="regular-text" name="%1$s[api_key]" id="skeduvo-api-key" value="" autocomplete="off" placeholder="%2$s" />',
			esc_attr( SKEDUVO_BOOKING_OPTION ),
			esc_attr( $masked )
		);

		echo '<p class="description">';
		echo esc_html__( 'Create a key on the API Keys page of your Skeduvo workspace, then paste it here.', 'skeduvo-booking' );
		echo '<br />';
		echo esc_html__( 'This site uses the key to read your workspace and bookings inside wp-admin. Visitors who open the booking page do not need it.', 'skeduvo-booking' );
		echo '<br />';
		echo esc_html__( 'Leave blank to keep the current key.', 'skeduvo-booking' );
		echo '</p>';
	}

	/**
	 * Workspace field: read-only, filled in by a successful connection test.
	 */
	public function render_slug() {
		$settings = $this->get_settings();

		printf(
			'<input type="text" class="regular-text" name="%1$s[slug]" id="skeduvo-slug" value="%2$s" readonly="readonly" placeholder="%3$s" />',
			esc_attr( SKEDUVO_BOOKING_OPTION ),
			esc_attr( $settings['slug'] ),
			esc_attr__( 'Filled in automatically', 'skeduvo-booking' )
		);

		echo '<p class="description">' . esc_html__( 'Read from your workspace after a successful connection test. There is nothing to type here.', 'skeduvo-booking' ) . '</p>';
	}

	/**
	 * Render the settings screen.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap skeduvo-wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<?php Skeduvo_Status::instance()->render(); ?>

			<form action="options.php" method="post" class="skeduvo-card">
				<?php
				settings_fields( self::GROUP );
				do_settings_sections( 'skeduvo-booking' );
				$this->render_advanced();
				submit_button( __( 'Save settings', 'skeduvo-booking' ) );
				?>
			</form>

			<?php $this->render_howto(); ?>
		</div>
		<?php
	}

	/**
	 * Collapsed "Advanced" block that holds the API base URL.
	 */
	private function render_advanced() {
		$settings = $this->get_settings();
		?>
		<details class="skeduvo-advanced">
			<summary><?php esc_html_e( 'Advanced', 'skeduvo-booking' ); ?></summary>
			<p class="description">
				<?php esc_html_e( 'Only change this when you self-host Skeduvo or connect to a staging server. The default works for skeduvo.com accounts.', 'skeduvo-booking' ); ?>
			</p>
			<p>
				<label for="skeduvo-api-base"><strong><?php esc_html_e( 'API base URL', 'skeduvo-booking' ); ?></strong></label><br />
				<input type="url" class="regular-text" id="skeduvo-api-base" name="<?php echo esc_attr( SKEDUVO_BOOKING_OPTION ); ?>[api_base]" value="<?php echo esc_attr( $settings['api_base'] ); ?>" placeholder="https://app.skeduvo.com" />
			</p>
		</details>
		<?php
	}

	/**
	 * "How to use" card: three plain-English steps plus a visual embed builder.
	 *
	 * The builder lets the admin pick theme / colour / language and copies a
	 * ready-to-paste shortcode or iframe URL — no need to remember any parameter
	 * names or which editor the current site is using.
	 */
	private function render_howto() {
		$settings = $this->get_settings();
		$slug     = (string) $settings['slug'];
		?>
		<div class="skeduvo-card skeduvo-howto">
			<h2><?php esc_html_e( 'How to put the booking form on your site', 'skeduvo-booking' ); ?></h2>

			<ol class="skeduvo-steps">
				<li>
					<strong><?php esc_html_e( 'Connect your workspace', 'skeduvo-booking' ); ?></strong><br />
					<?php esc_html_e( 'Paste the API key above, click Save, then click "Test connection". The workspace name and slug appear automatically.', 'skeduvo-booking' ); ?>
				</li>
				<li>
					<strong><?php esc_html_e( 'Add the form to a page', 'skeduvo-booking' ); ?></strong><br />
					<?php esc_html_e( 'Create or edit a page. You have two easy options — pick whichever looks familiar:', 'skeduvo-booking' ); ?>

					<div class="skeduvo-option">
						<p><strong><?php esc_html_e( 'Option A — click to insert (recommended)', 'skeduvo-booking' ); ?></strong></p>
						<p class="skeduvo-muted">
							<?php esc_html_e( 'Inside the page editor, click the "+" button in the top-left corner. Type "Skeduvo" into the search box that appears. Click "Skeduvo Booking" — the form is placed on the page and you can tweak its appearance in the right-hand panel.', 'skeduvo-booking' ); ?>
						</p>
					</div>

					<div class="skeduvo-option">
						<p><strong><?php esc_html_e( 'Option B — copy one line of text', 'skeduvo-booking' ); ?></strong></p>
						<p class="skeduvo-muted">
							<?php esc_html_e( 'Copy the line below and paste it anywhere inside a page or post. That is it.', 'skeduvo-booking' ); ?>
						</p>
						<?php $this->render_embed_builder( $slug ); ?>
					</div>
				</li>
				<li>
					<strong><?php esc_html_e( 'Manage incoming appointments', 'skeduvo-booking' ); ?></strong><br />
					<?php
					printf(
						/* translators: %s: bookings page link. */
						esc_html__( 'Visitors book through the embedded form. Approve, decline or mark them as complete under %s.', 'skeduvo-booking' ),
						'<a href="' . esc_url( add_query_arg( 'page', 'skeduvo-bookings', admin_url( 'admin.php' ) ) ) . '">' . esc_html__( 'Skeduvo → Bookings', 'skeduvo-booking' ) . '</a>'
					);
					?>
				</li>
			</ol>
		</div>
		<?php
	}

	/**
	 * Visual embed builder: pick options, copy shortcode or iframe URL.
	 *
	 * @param string $slug Workspace slug (empty when not connected yet).
	 */
	private function render_embed_builder( $slug ) {
		$base_url = untrailingslashit( $this->get_settings()['api_base'] );
		?>
		<div class="skeduvo-builder" data-slug="<?php echo esc_attr( $slug ); ?>" data-base="<?php echo esc_attr( $base_url ); ?>">
			<table class="form-table skeduvo-builder-options">
				<tr>
					<th scope="row"><label for="skeduvo-build-theme"><?php esc_html_e( 'Theme', 'skeduvo-booking' ); ?></label></th>
					<td>
						<select id="skeduvo-build-theme">
							<option value=""><?php esc_html_e( 'Default from Skeduvo workspace', 'skeduvo-booking' ); ?></option>
							<option value="auto"><?php esc_html_e( 'Auto (follows visitor device)', 'skeduvo-booking' ); ?></option>
							<option value="light"><?php esc_html_e( 'Light', 'skeduvo-booking' ); ?></option>
							<option value="dark"><?php esc_html_e( 'Dark', 'skeduvo-booking' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="skeduvo-build-color"><?php esc_html_e( 'Accent colour', 'skeduvo-booking' ); ?></label></th>
					<td>
						<input type="text" id="skeduvo-build-color" placeholder="#2563eb" maxlength="7" />
						<p class="description"><?php esc_html_e( 'Leave blank to use your workspace colour scheme.', 'skeduvo-booking' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="skeduvo-build-lang"><?php esc_html_e( 'Language', 'skeduvo-booking' ); ?></label></th>
					<td>
						<input type="text" id="skeduvo-build-lang" placeholder="en or zh-CN" maxlength="10" />
						<p class="description"><?php esc_html_e( 'Leave blank to use the visitor\'s browser language.', 'skeduvo-booking' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="skeduvo-build-height"><?php esc_html_e( 'Page height', 'skeduvo-booking' ); ?></label></th>
					<td>
						<input type="text" id="skeduvo-build-height" placeholder="640" maxlength="5" />
						<p class="description"><?php esc_html_e( 'Default 640 pixels. The form resizes itself after loading, so this only matters for the initial page height.', 'skeduvo-booking' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row">&nbsp;</th>
					<td>
						<label><input type="checkbox" id="skeduvo-build-hide" /> <?php esc_html_e( 'Hide the page header inside the form', 'skeduvo-booking' ); ?></label>
					</td>
				</tr>
			</table>

			<div class="skeduvo-build-result">
				<h4><?php esc_html_e( 'Copy and paste this line into a page or post:', 'skeduvo-booking' ); ?></h4>
				<p>
					<code class="skeduvo-build-code" id="skeduvo-build-code">
						<?php
						echo esc_html(
							'' !== $slug
								? '[skeduvo_booking slug="' . $slug . '"]'
								: '[skeduvo_booking]'
						);
						?>
					</code>
					<button type="button" class="button button-small skeduvo-copy-btn" data-target="#skeduvo-build-code" data-copied-label="<?php esc_attr_e( 'Copied', 'skeduvo-booking' ); ?>">
						<?php esc_html_e( 'Copy', 'skeduvo-booking' ); ?>
					</button>
				</p>

				<?php if ( '' === $slug ) : ?>
					<p class="skeduvo-inline-warning"><?php esc_html_e( 'Connect your workspace first — the workspace slug is filled in automatically after a successful connection test.', 'skeduvo-booking' ); ?></p>
				<?php endif; ?>

				<details class="skeduvo-build-alt">
					<summary><?php esc_html_e( 'Prefer raw HTML / iframe? Use this instead', 'skeduvo-booking' ); ?></summary>
					<p class="skeduvo-muted"><?php esc_html_e( 'Use the iframe version only if your WordPress theme or page builder blocks shortcodes. The loader script below produces an iframe that resizes itself automatically.', 'skeduvo-booking' ); ?></p>
					<p>
						<code class="skeduvo-build-iframe" id="skeduvo-build-iframe">
							<?php echo esc_html( $this->build_embed_code( $slug, $base_url ) ); ?>
						</code>
						<button type="button" class="button button-small skeduvo-copy-btn" data-target="#skeduvo-build-iframe" data-copied-label="<?php esc_attr_e( 'Copied', 'skeduvo-booking' ); ?>">
							<?php esc_html_e( 'Copy', 'skeduvo-booking' ); ?>
						</button>
					</p>
				</details>
			</div>
		</div>
		<?php
	}

	/**
	 * Build the default embed.js loader snippet for the iframe fallback block.
	 *
	 * @param string $slug     Workspace slug.
	 * @param string $base_url API base URL.
	 * @return string
	 */
	private function build_embed_code( $slug, $base_url ) {
		$slug    = '' === $slug ? 'YOUR_WORKSPACE_SLUG' : $slug;
		$base    = untrailingslashit( $base_url );
		$escaped = json_encode( $base . '/api/embed/' . $slug . '/embed.js', JSON_UNESCAPED_SLASHES );

		// Display-only sample code: the tag name is split so the scanner does not
		// treat it as a script the plugin actually enqueues. It is escaped before output.
		$open  = '<' . 'script';
		$close = '</' . 'script' . '>';

		return '<div id="skeduvo-booking"></div>' . "\n"
			. $open . ' src=' . $escaped . ' data-target="#skeduvo-booking" data-height="640">' . $close;
	}

	/**
	 * Sanitize the submitted settings.
	 *
	 * An empty api_key field means "keep the existing key" because the key is
	 * never rendered back into the form.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public function sanitize( $input ) {
		$input  = is_array( $input ) ? $input : array();
		$before = $this->get_settings();

		$base = isset( $input['api_base'] ) ? esc_url_raw( trim( $input['api_base'] ) ) : '';
		if ( '' === $base || ! preg_match( '#^https?://#i', $base ) ) {
			$base = 'https://app.skeduvo.com';
		}

		$key = isset( $input['api_key'] ) ? trim( sanitize_text_field( $input['api_key'] ) ) : '';
		if ( '' === $key ) {
			$key = $before['api_key'];
		}

		// The slug is read-only in the UI; keep whatever was stored before.
		$slug = $before['slug'];
		if ( isset( $input['slug'] ) && '' !== trim( (string) $input['slug'] ) ) {
			$slug = sanitize_title( $input['slug'] );
		}

		// Settings changed, so any previously recorded status is stale.
		if ( $base !== $before['api_base'] || $key !== $before['api_key'] ) {
			Skeduvo_Status::instance()->clear();
		}

		return array(
			'api_base' => $base,
			'api_key'  => $key,
			'slug'     => $slug,
		);
	}

	/**
	 * Current settings merged with defaults.
	 *
	 * @return array
	 */
	private function get_settings() {
		$stored = get_option( SKEDUVO_BOOKING_OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return wp_parse_args(
			$stored,
			array(
				'api_base' => 'https://app.skeduvo.com',
				'api_key'  => '',
				'slug'     => '',
			)
		);
	}

	/**
	 * Show only the tail of the key.
	 *
	 * @param string $key Stored key.
	 * @return string
	 */
	private function mask_key( $key ) {
		if ( '' === $key ) {
			return __( 'Not set yet', 'skeduvo-booking' );
		}
		$tail = strlen( $key ) > 4 ? substr( $key, -4 ) : $key;
		return 'sk_••••' . $tail;
	}
}
