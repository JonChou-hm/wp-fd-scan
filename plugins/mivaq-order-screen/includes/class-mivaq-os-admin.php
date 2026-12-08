<?php
/**
 * Admin settings page.
 *
 * @package Mivaq_Order_Screen
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds WooCommerce → Order Screen with the screen link, setup steps and all settings.
 */
class Mivaq_OS_Admin {

	const PAGE_SLUG = 'mivaq-order-screen';
	const GROUP     = 'mivaq_os';

	/**
	 * Admin page hook suffix.
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'option_page_capability_' . self::GROUP, array( __CLASS__, 'settings_capability' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MIVAQ_OS_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Add the submenu under WooCommerce.
	 */
	public static function menu() {
		self::$hook = (string) add_submenu_page(
			'woocommerce',
			__( 'Order Screen', 'mivaq-order-screen' ),
			__( 'Order Screen', 'mivaq-order-screen' ),
			'manage_woocommerce',
			self::PAGE_SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Load the colour picker and media library on our page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public static function assets( $hook_suffix ) {
		if ( '' === self::$hook || $hook_suffix !== self::$hook ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'wp-color-picker' );
		$ver = MIVAQ_OS_VERSION . '.' . (int) filemtime( MIVAQ_OS_DIR . 'assets/admin.js' );
		wp_enqueue_script( 'mivaq-os-admin', plugins_url( 'assets/admin.js', MIVAQ_OS_FILE ), array( 'jquery', 'wp-color-picker' ), $ver, true );
		wp_add_inline_script(
			'mivaq-os-admin',
			'window.MivaqOSAdmin = ' . wp_json_encode(
				array(
					'chooseLogo' => __( 'Choose a logo', 'mivaq-order-screen' ),
					'useLogo'    => __( 'Use this logo', 'mivaq-order-screen' ),
				),
				JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
			) . ';',
			'before'
		);
	}

	/**
	 * Shop managers may save these settings.
	 *
	 * @return string
	 */
	public static function settings_capability() {
		return 'manage_woocommerce';
	}

	/**
	 * Register the option.
	 */
	public static function register_settings() {
		register_setting(
			self::GROUP,
			MIVAQ_OS_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => mivaq_os_defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Allowed values for choice settings.
	 *
	 * @return array
	 */
	public static function choices() {
		return array(
			'poll_seconds' => array( 5, 10, 15, 30 ),
			'layout'       => array( 'standalone', 'website' ),
			'theme'        => array( 'dark', 'light' ),
			'card_size'    => array( 'small', 'medium', 'large' ),
			'font_size'    => array( 'normal', 'large', 'xlarge' ),
			'alarm_sound'  => array( 'classic', 'chime', 'bell', 'siren' ),
		);
	}

	/**
	 * On/off settings.
	 *
	 * @return string[]
	 */
	public static function toggles() {
		return array(
			'show_on_hold',
			'alarm_repeat',
			'notifications',
			'use_preparing',
			'confirm_complete',
			'show_address',
			'show_phone',
			'show_payment',
			'show_note',
			'show_images',
			'show_stats',
			'show_print',
			'show_fullscreen',
			'show_credit',
		);
	}

	/**
	 * Sanitize settings. Every value is checked against a fixed type or list.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = mivaq_os_defaults();
		$out      = array();

		$out['late_minutes'] = isset( $input['late_minutes'] ) ? min( 120, max( 1, absint( $input['late_minutes'] ) ) ) : $defaults['late_minutes'];
		$out['alarm_volume'] = isset( $input['alarm_volume'] ) ? min( 100, max( 10, absint( $input['alarm_volume'] ) ) ) : $defaults['alarm_volume'];

		foreach ( self::choices() as $key => $allowed ) {
			$value       = isset( $input[ $key ] ) ? $input[ $key ] : $defaults[ $key ];
			$value       = is_int( $defaults[ $key ] ) ? absint( $value ) : sanitize_key( (string) $value );
			$out[ $key ] = in_array( $value, $allowed, true ) ? $value : $defaults[ $key ];
		}

		foreach ( self::toggles() as $key ) {
			$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}

		foreach ( array( 'accent_color', 'late_color' ) as $key ) {
			$color       = isset( $input[ $key ] ) ? sanitize_hex_color( (string) $input[ $key ] ) : '';
			$out[ $key ] = $color ? $color : $defaults[ $key ];
		}

		// Optional: empty means "use the theme's own colour".
		$brand              = isset( $input['brand_color'] ) ? sanitize_hex_color( (string) $input['brand_color'] ) : '';
		$out['brand_color'] = $brand ? $brand : '';

		foreach ( array( 'screen_title', 'accept_label', 'complete_label' ) as $key ) {
			$out[ $key ] = isset( $input[ $key ] ) ? mb_substr( sanitize_text_field( (string) $input[ $key ] ), 0, 60 ) : '';
		}

		$logo_id        = isset( $input['logo_id'] ) ? absint( $input['logo_id'] ) : 0;
		$out['logo_id'] = ( $logo_id && wp_attachment_is_image( $logo_id ) ) ? $logo_id : 0;

		return $out;
	}

	/**
	 * Links on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		$settings = '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ) . '">' . esc_html__( 'Settings', 'mivaq-order-screen' ) . '</a>';
		array_unshift( $links, $settings );
		return $links;
	}

	/**
	 * Field name helper.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	private static function name( $key ) {
		return MIVAQ_OS_OPTION . '[' . $key . ']';
	}

	/**
	 * Output an on/off checkbox row.
	 *
	 * @param array  $s     Settings.
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @param string $help  Optional help text.
	 */
	private static function toggle_row( $s, $key, $label, $help = '' ) {
		?>
		<tr>
			<th scope="row"><?php echo esc_html( $label ); ?></th>
			<td>
				<label>
					<input type="checkbox" name="<?php echo esc_attr( self::name( $key ) ); ?>" value="1" <?php checked( 1, (int) $s[ $key ] ); ?> />
					<?php esc_html_e( 'On', 'mivaq-order-screen' ); ?>
				</label>
				<?php if ( $help ) : ?>
					<p class="description"><?php echo esc_html( $help ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Output a select row.
	 *
	 * @param array  $s       Settings.
	 * @param string $key     Setting key.
	 * @param string $label   Label.
	 * @param array  $options Value => label.
	 */
	private static function select_row( $s, $key, $label, $options ) {
		$id = 'mivaq-os-' . str_replace( '_', '-', $key );
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( self::name( $key ) ); ?>">
					<?php foreach ( $options as $value => $text ) : ?>
						<option value="<?php echo esc_attr( (string) $value ); ?>" <?php selected( (string) $s[ $key ], (string) $value ); ?>><?php echo esc_html( $text ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
		<?php
	}

	/**
	 * Output a text row.
	 *
	 * @param array  $s           Settings.
	 * @param string $key         Setting key.
	 * @param string $label       Label.
	 * @param string $placeholder Placeholder.
	 */
	private static function text_row( $s, $key, $label, $placeholder ) {
		$id = 'mivaq-os-' . str_replace( '_', '-', $key );
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td><input id="<?php echo esc_attr( $id ); ?>" type="text" class="regular-text" maxlength="60" name="<?php echo esc_attr( self::name( $key ) ); ?>" value="<?php echo esc_attr( (string) $s[ $key ] ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" /></td>
		</tr>
		<?php
	}

	/**
	 * Output a colour row.
	 *
	 * @param array  $s     Settings.
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 */
	private static function color_row( $s, $key, $label ) {
		$defaults = mivaq_os_defaults();
		?>
		<tr>
			<th scope="row"><?php echo esc_html( $label ); ?></th>
			<td>
				<input type="text" class="mivaq-os-color" name="<?php echo esc_attr( self::name( $key ) ); ?>" value="<?php echo esc_attr( (string) $s[ $key ] ); ?>" data-default-color="<?php echo esc_attr( $defaults[ $key ] ); ?>" />
				<?php if ( '' === $defaults[ $key ] ) : ?>
					<p class="description"><?php esc_html_e( 'Leave empty to use the screen theme colour.', 'mivaq-order-screen' ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Render the settings page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$s          = mivaq_os_settings();
		$screen_url = Mivaq_OS_Screen::url();
		$users_url  = admin_url( 'user-new.php' );
		$logo_url   = $s['logo_id'] ? wp_get_attachment_image_url( (int) $s['logo_id'], 'medium' ) : '';
		?>
		<div class="wrap mivaq-os-admin">
			<h1><?php esc_html_e( 'Order Screen', 'mivaq-order-screen' ); ?></h1>

			<div class="card" style="max-width:820px">
				<h2><?php esc_html_e( 'Order screen link', 'mivaq-order-screen' ); ?></h2>
				<p><code><?php echo esc_html( $screen_url ); ?></code></p>
				<p><a class="button button-primary" href="<?php echo esc_url( $screen_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open order screen', 'mivaq-order-screen' ); ?></a></p>
				<h3><?php esc_html_e( 'Set up the shop device', 'mivaq-order-screen' ); ?></h3>
				<ol>
					<li>
						<?php
						printf(
							/* translators: %s: link to the Add New User screen. */
							esc_html__( 'Create a staff login: %s, and choose the role "Order Staff". Staff with this role can only see the order screen.', 'mivaq-order-screen' ),
							'<a href="' . esc_url( $users_url ) . '">' . esc_html__( 'Users → Add New User', 'mivaq-order-screen' ) . '</a>'
						);
						?>
					</li>
					<li><?php esc_html_e( 'On the shop tablet or computer, open the order screen link and log in with the staff account. Tick "Remember Me".', 'mivaq-order-screen' ); ?></li>
					<li><?php esc_html_e( 'Tap "Start shift" each day so the alarm can play, and keep the volume up.', 'mivaq-order-screen' ); ?></li>
					<li><?php esc_html_e( 'Keep the browser open and the device plugged in, and turn off sleep mode. The alarm also rings when another tab is open.', 'mivaq-order-screen' ); ?></li>
				</ol>
				<p><?php esc_html_e( 'Staff logins stay signed in for 14 days, then ask for the password again. If a device is lost or a staff member leaves, change that account\'s password to sign it out immediately.', 'mivaq-order-screen' ); ?></p>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>

				<div class="card" style="max-width:820px">
					<h2><?php esc_html_e( 'Appearance', 'mivaq-order-screen' ); ?></h2>
					<table class="form-table" role="presentation">
						<?php
						self::select_row(
							$s,
							'layout',
							__( 'Layout', 'mivaq-order-screen' ),
							array(
								'standalone' => __( 'Full screen app (cleanest for a shop tablet)', 'mivaq-order-screen' ),
								'website'    => __( 'Inside your website (with your site header and footer)', 'mivaq-order-screen' ),
							)
						);
						?>
						<?php self::text_row( $s, 'screen_title', __( 'Screen title', 'mivaq-order-screen' ), get_bloginfo( 'name' ) ); ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Logo', 'mivaq-order-screen' ); ?></th>
							<td>
								<input type="hidden" id="mivaq-os-logo-id" name="<?php echo esc_attr( self::name( 'logo_id' ) ); ?>" value="<?php echo esc_attr( (string) (int) $s['logo_id'] ); ?>" />
								<img id="mivaq-os-logo-preview" src="<?php echo esc_url( (string) $logo_url ); ?>" alt="" style="max-height:60px;display:<?php echo $logo_url ? 'block' : 'none'; ?>;margin-bottom:8px" />
								<button type="button" class="button" id="mivaq-os-logo-select"><?php esc_html_e( 'Choose logo', 'mivaq-order-screen' ); ?></button>
								<button type="button" class="button-link-delete" id="mivaq-os-logo-remove" style="display:<?php echo $logo_url ? 'inline-block' : 'none'; ?>;margin-left:8px"><?php esc_html_e( 'Remove', 'mivaq-order-screen' ); ?></button>
							</td>
						</tr>
						<?php
						self::select_row(
							$s,
							'theme',
							__( 'Theme', 'mivaq-order-screen' ),
							array(
								'dark'  => __( 'Dark (best for kitchens)', 'mivaq-order-screen' ),
								'light' => __( 'Light', 'mivaq-order-screen' ),
							)
						);
						self::color_row( $s, 'brand_color', __( 'Brand colour (top bar and start screen)', 'mivaq-order-screen' ) );
						self::color_row( $s, 'accent_color', __( 'Button colour', 'mivaq-order-screen' ) );
						self::color_row( $s, 'late_color', __( 'Late order colour', 'mivaq-order-screen' ) );
						self::select_row(
							$s,
							'card_size',
							__( 'Card size', 'mivaq-order-screen' ),
							array(
								'small'  => __( 'Small (fits the most orders)', 'mivaq-order-screen' ),
								'medium' => __( 'Medium (recommended)', 'mivaq-order-screen' ),
								'large'  => __( 'Large (easy to read from a distance)', 'mivaq-order-screen' ),
							)
						);
						self::select_row(
							$s,
							'font_size',
							__( 'Text size', 'mivaq-order-screen' ),
							array(
								'normal' => __( 'Normal', 'mivaq-order-screen' ),
								'large'  => __( 'Large', 'mivaq-order-screen' ),
								'xlarge' => __( 'Extra large (read from a distance)', 'mivaq-order-screen' ),
							)
						);
						?>
					</table>
				</div>

				<div class="card" style="max-width:820px">
					<h2><?php esc_html_e( 'Alarm', 'mivaq-order-screen' ); ?></h2>
					<table class="form-table" role="presentation">
						<?php
						self::select_row(
							$s,
							'alarm_sound',
							__( 'Alarm sound', 'mivaq-order-screen' ),
							array(
								'classic' => __( 'Classic beep', 'mivaq-order-screen' ),
								'chime'   => __( 'Chime', 'mivaq-order-screen' ),
								'bell'    => __( 'Bell', 'mivaq-order-screen' ),
								'siren'   => __( 'Siren (loudest)', 'mivaq-order-screen' ),
							)
						);
						?>
						<tr>
							<th scope="row"><label for="mivaq-os-volume"><?php esc_html_e( 'Alarm volume', 'mivaq-order-screen' ); ?></label></th>
							<td>
								<input id="mivaq-os-volume" type="range" min="10" max="100" step="5" name="<?php echo esc_attr( self::name( 'alarm_volume' ) ); ?>" value="<?php echo esc_attr( (string) (int) $s['alarm_volume'] ); ?>" />
								<span><?php echo esc_html( (string) (int) $s['alarm_volume'] ); ?>%</span>
								<p class="description"><?php esc_html_e( 'Also keep the device volume up. Use "Test alarm" on the screen to hear it.', 'mivaq-order-screen' ); ?></p>
							</td>
						</tr>
						<?php
						self::toggle_row( $s, 'alarm_repeat', __( 'Keep ringing until accepted', 'mivaq-order-screen' ), __( 'Recommended. If off, the alarm rings once for each new order.', 'mivaq-order-screen' ) );
						self::toggle_row( $s, 'notifications', __( 'Desktop notifications', 'mivaq-order-screen' ), __( 'Shows a pop-up for new orders when the browser is in the background.', 'mivaq-order-screen' ) );
						?>
					</table>
				</div>

				<div class="card" style="max-width:820px">
					<h2><?php esc_html_e( 'Orders and workflow', 'mivaq-order-screen' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="mivaq-os-late"><?php esc_html_e( 'Mark orders as late after', 'mivaq-order-screen' ); ?></label></th>
							<td>
								<input id="mivaq-os-late" type="number" min="1" max="120" step="1" class="small-text" name="<?php echo esc_attr( self::name( 'late_minutes' ) ); ?>" value="<?php echo esc_attr( (string) (int) $s['late_minutes'] ); ?>" />
								<?php esc_html_e( 'minutes', 'mivaq-order-screen' ); ?>
							</td>
						</tr>
						<?php
						self::select_row(
							$s,
							'poll_seconds',
							__( 'Check for new orders every', 'mivaq-order-screen' ),
							array(
								5  => __( '5 seconds', 'mivaq-order-screen' ),
								10 => __( '10 seconds (recommended)', 'mivaq-order-screen' ),
								15 => __( '15 seconds', 'mivaq-order-screen' ),
								30 => __( '30 seconds', 'mivaq-order-screen' ),
							)
						);
						self::toggle_row( $s, 'use_preparing', __( 'Use the "Preparing" step', 'mivaq-order-screen' ), __( 'On: New → Preparing → Sent. Off: one tap marks a new order as sent.', 'mivaq-order-screen' ) );
						self::toggle_row( $s, 'confirm_complete', __( 'Tap twice to complete', 'mivaq-order-screen' ), __( 'Prevents completing an order by accident.', 'mivaq-order-screen' ) );
						self::toggle_row( $s, 'show_on_hold', __( 'Also show "On hold" orders', 'mivaq-order-screen' ), __( 'For example bank transfer orders waiting for payment.', 'mivaq-order-screen' ) );
						self::text_row( $s, 'accept_label', __( 'Accept button text', 'mivaq-order-screen' ), __( 'Accept order', 'mivaq-order-screen' ) );
						self::text_row( $s, 'complete_label', __( 'Complete button text', 'mivaq-order-screen' ), __( 'Sent / Collected', 'mivaq-order-screen' ) );
						?>
					</table>
				</div>

				<div class="card" style="max-width:820px">
					<h2><?php esc_html_e( 'What to show on the screen', 'mivaq-order-screen' ); ?></h2>
					<table class="form-table" role="presentation">
						<?php
						self::toggle_row( $s, 'show_stats', __( 'Today\'s summary', 'mivaq-order-screen' ), __( 'Orders today, orders sent and average preparation time.', 'mivaq-order-screen' ) );
						self::toggle_row( $s, 'show_images', __( 'Product pictures', 'mivaq-order-screen' ) );
						self::toggle_row( $s, 'show_address', __( 'Customer address', 'mivaq-order-screen' ) );
						self::toggle_row( $s, 'show_phone', __( 'Customer phone', 'mivaq-order-screen' ) );
						self::toggle_row( $s, 'show_note', __( 'Customer note', 'mivaq-order-screen' ) );
						self::toggle_row( $s, 'show_payment', __( 'Payment method', 'mivaq-order-screen' ) );
						self::toggle_row( $s, 'show_print', __( 'Print ticket button', 'mivaq-order-screen' ), __( 'Prints a kitchen ticket for an order.', 'mivaq-order-screen' ) );
						self::toggle_row( $s, 'show_fullscreen', __( 'Full screen button', 'mivaq-order-screen' ) );
						self::toggle_row( $s, 'show_credit', __( 'Show "Created by Mivaq" on the screen', 'mivaq-order-screen' ) );
						?>
					</table>
				</div>

				<?php submit_button(); ?>
			</form>

			<p class="description">
				<?php
				printf(
					/* translators: %s: Mivaq website link. */
					esc_html__( 'Order Screen by %s', 'mivaq-order-screen' ),
					'<a href="https://mivaq.com/" target="_blank" rel="noopener noreferrer">Mivaq</a>'
				);
				?>
			</p>
		</div>
		<?php
	}
}
