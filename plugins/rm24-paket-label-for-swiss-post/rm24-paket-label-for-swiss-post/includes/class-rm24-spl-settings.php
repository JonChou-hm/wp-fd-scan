<?php
/**
 * Settings: sender, label sheets, printer calibration.
 *
 * @package RM24_Paket_Label_For_Swiss_Post
 */

defined( 'ABSPATH' ) || exit;

/**
 * RM24 Paket-Label for Swiss Post – settings.
 */
class RM24_SPL_Settings {

	const OPTION = 'rm24_spl_options';
	const GROUP  = 'rm24_spl_settings';

	/**
	 * Hook suffix of the page.
	 *
	 * @var string
	 */
	public static $hook = '';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_filter( 'rm24_hub_settings_url', array( __CLASS__, 'hub_settings_url' ), 10, 2 );
		add_filter( 'rm24_hub_pro_url', array( __CLASS__, 'hub_pro_url' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( RM24_SPL_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Label sheets.
	 *
	 * @return array<string, array{label:string, cols:int, rows:int, w:float, h:float}>
	 */
	public static function sheets() {
		/**
		 * Label sheets (A4). Width/height of one label in mm.
		 *
		 * @param array $sheets Sheets.
		 */
		return (array) apply_filters(
			'rm24_spl_sheets',
			array(
				'a7' => array(
					'label' => __( 'A4 sheet with 8 labels, 105 × 74 mm (e.g. HERMA 5062)', 'rm24-paket-label-for-swiss-post' ),
					'cols'  => 2,
					'rows'  => 4,
					'w'     => 105,
					'h'     => 74.25,
				),
				'a6' => array(
					'label' => __( 'A4 sheet with 4 labels, 105 × 148 mm (e.g. HERMA 5063)', 'rm24-paket-label-for-swiss-post' ),
					'cols'  => 2,
					'rows'  => 2,
					'w'     => 105,
					'h'     => 148.5,
				),
			)
		);
	}

	/**
	 * Defaults (version 1.0 settings are taken over).
	 *
	 * @return array
	 */
	public static function defaults() {
		$old = static function ( $key, $default = '' ) {
			$v = get_option( 'rm24_sp_' . $key, '' );
			return '' !== (string) $v ? (string) $v : $default;
		};
		return array(
			'sender_company' => $old( 'sender_company', wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
			'sender_name'    => $old( 'sender_name' ),
			'sender_street'  => $old( 'sender_street', (string) get_option( 'woocommerce_store_address', '' ) ),
			'sender_zip'     => $old( 'sender_postcode', (string) get_option( 'woocommerce_store_postcode', '' ) ),
			'sender_city'    => $old( 'sender_city', (string) get_option( 'woocommerce_store_city', '' ) ),
			'sender_country' => 'CH',
			'sender_phone'   => $old( 'sender_phone' ),
			'sender_email'   => $old( 'sender_email', (string) get_option( 'admin_email' ) ),
			'sheet'          => '4er' === get_option( 'rm24_sp_default_sheet_parcel' ) ? 'a6' : 'a7',
			'show_sender'    => 1,
			'show_order'     => 1,
			'show_phone'     => 0,
			'offset_x'       => 0,
			'offset_y'       => 0,
		);
	}

	/**
	 * Settings with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$stored = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );
	}

	/**
	 * Settings URL.
	 *
	 * @return string
	 */
	public static function url() {
		return admin_url( 'admin.php?page=rm24-swiss-post-label' );
	}

	/**
	 * Capability.
	 *
	 * @return string
	 */
	public static function capability() {
		return 'manage_woocommerce';
	}

	/**
	 * RM24 → Swiss Post labels.
	 */
	public static function menu() {
		self::$hook = (string) add_submenu_page(
			'rm24-hub',
			__( 'RM24 Paket-Label for Swiss Post', 'rm24-paket-label-for-swiss-post' ),
			__( 'Swiss Post labels', 'rm24-paket-label-for-swiss-post' ),
			self::capability(),
			'rm24-swiss-post-label',
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Settings link in the RM24 overview.
	 *
	 * @param string $url  URL.
	 * @param string $file Plugin file.
	 * @return string
	 */
	public static function hub_settings_url( $url, $file ) {
		return plugin_basename( RM24_SPL_FILE ) === $file ? self::url() : $url;
	}

	/**
	 * "Get PRO" link in the RM24 overview.
	 *
	 * @param string $url  URL.
	 * @param string $file Plugin file.
	 * @return string
	 */
	public static function hub_pro_url( $url, $file ) {
		return plugin_basename( RM24_SPL_FILE ) === $file ? RM24_SPL_PRO_URL : $url;
	}

	/**
	 * Plugin list link.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'rm24-paket-label-for-swiss-post' ) . '</a>' );
		return $links;
	}

	/**
	 * Register the option.
	 */
	public static function register() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
			)
		);
	}

	/**
	 * Sanitize.
	 *
	 * @param mixed $input Input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? wp_unslash( $input ) : array();
		$d     = self::defaults();
		$out   = array();
		foreach ( array( 'sender_company', 'sender_name', 'sender_street', 'sender_zip', 'sender_city', 'sender_phone' ) as $key ) {
			$out[ $key ] = isset( $input[ $key ] ) ? sanitize_text_field( $input[ $key ] ) : '';
		}
		$email                 = isset( $input['sender_email'] ) ? sanitize_email( $input['sender_email'] ) : '';
		$out['sender_email']   = is_email( $email ) ? $email : '';
		$country               = isset( $input['sender_country'] ) ? strtoupper( sanitize_key( $input['sender_country'] ) ) : 'CH';
		$out['sender_country'] = 2 === strlen( $country ) ? $country : 'CH';
		$out['sheet']          = isset( $input['sheet'] ) && isset( self::sheets()[ $input['sheet'] ] ) ? $input['sheet'] : $d['sheet'];
		foreach ( array( 'show_sender', 'show_order', 'show_phone' ) as $key ) {
			$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
		}
		foreach ( array( 'offset_x', 'offset_y' ) as $key ) {
			$out[ $key ] = isset( $input[ $key ] ) ? max( -10, min( 10, round( (float) str_replace( ',', '.', (string) $input[ $key ] ), 1 ) ) ) : 0;
		}
		return $out;
	}

	/**
	 * Text input row.
	 *
	 * @param string $key   Key.
	 * @param string $label Label.
	 * @param array  $o     Options.
	 * @param string $type  Input type.
	 */
	private static function field( $key, $label, array $o, $type = 'text' ) {
		printf(
			'<tr><th scope="row"><label for="rm24-spl-%1$s">%2$s</label></th><td><input type="%5$s" class="regular-text" id="rm24-spl-%1$s" name="%3$s[%1$s]" value="%4$s"></td></tr>',
			esc_attr( $key ),
			esc_html( $label ),
			esc_attr( self::OPTION ),
			esc_attr( $o[ $key ] ),
			esc_attr( $type )
		);
	}

	/**
	 * Checkbox row.
	 *
	 * @param string $key   Key.
	 * @param string $label Label.
	 * @param array  $o     Options.
	 */
	private static function checkbox( $key, $label, array $o ) {
		printf(
			'<label class="rm24-spl-check"><input type="checkbox" name="%1$s[%2$s]" value="1"%3$s> %4$s</label>',
			esc_attr( self::OPTION ),
			esc_attr( $key ),
			checked( ! empty( $o[ $key ] ), true, false ),
			esc_html( $label )
		);
	}

	/**
	 * Settings page.
	 */
	public static function render() {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}
		$o    = self::all();
		$name = self::OPTION;
		?>
		<div class="wrap rm24-wrap rm24-spl">
			<?php
			if ( class_exists( 'RM24_Hub' ) ) {
				RM24_Hub::page_header( __( 'RM24 Paket-Label for Swiss Post', 'rm24-paket-label-for-swiss-post' ), RM24_SPL_VERSION, __( 'Print address labels for your WooCommerce orders on A4 label sheets.', 'rm24-paket-label-for-swiss-post' ) );
			}
			settings_errors();
			/**
			 * Top of the settings page (RM24 Paket-Label for Swiss Post PRO: license).
			 */
			do_action( 'rm24_spl_settings_top' );
			?>
			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>
				<div class="rm24-card">
					<h2><?php esc_html_e( 'Sender', 'rm24-paket-label-for-swiss-post' ); ?></h2>
					<p class="rm24-muted"><?php esc_html_e( 'Printed in small letters above the recipient on every label.', 'rm24-paket-label-for-swiss-post' ); ?></p>
					<table class="form-table" role="presentation">
						<?php
						self::field( 'sender_company', __( 'Company', 'rm24-paket-label-for-swiss-post' ), $o );
						self::field( 'sender_name', __( 'Contact person', 'rm24-paket-label-for-swiss-post' ), $o );
						self::field( 'sender_street', __( 'Street and number', 'rm24-paket-label-for-swiss-post' ), $o );
						?>
						<tr>
							<th scope="row"><label for="rm24-spl-sender_zip"><?php esc_html_e( 'Postcode and city', 'rm24-paket-label-for-swiss-post' ); ?></label></th>
							<td class="rm24-spl-inline">
								<input type="text" class="small-text" id="rm24-spl-sender_zip" name="<?php echo esc_attr( $name ); ?>[sender_zip]" value="<?php echo esc_attr( $o['sender_zip'] ); ?>" aria-label="<?php esc_attr_e( 'Postcode', 'rm24-paket-label-for-swiss-post' ); ?>">
								<input type="text" class="regular-text" name="<?php echo esc_attr( $name ); ?>[sender_city]" value="<?php echo esc_attr( $o['sender_city'] ); ?>" aria-label="<?php esc_attr_e( 'City', 'rm24-paket-label-for-swiss-post' ); ?>">
								<input type="text" class="rm24-spl-country" maxlength="2" name="<?php echo esc_attr( $name ); ?>[sender_country]" value="<?php echo esc_attr( $o['sender_country'] ); ?>" aria-label="<?php esc_attr_e( 'Country code', 'rm24-paket-label-for-swiss-post' ); ?>">
							</td>
						</tr>
						<?php
						self::field( 'sender_phone', __( 'Phone', 'rm24-paket-label-for-swiss-post' ), $o );
						self::field( 'sender_email', __( 'Email', 'rm24-paket-label-for-swiss-post' ), $o, 'email' );
						?>
					</table>
				</div>

				<div class="rm24-card">
					<h2><?php esc_html_e( 'Labels', 'rm24-paket-label-for-swiss-post' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="rm24-spl-sheet"><?php esc_html_e( 'Default label sheet', 'rm24-paket-label-for-swiss-post' ); ?></label></th>
							<td>
								<select id="rm24-spl-sheet" name="<?php echo esc_attr( $name ); ?>[sheet]">
									<?php foreach ( self::sheets() as $key => $sheet ) : ?>
										<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $o['sheet'], $key ); ?>><?php echo esc_html( $sheet['label'] ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Content', 'rm24-paket-label-for-swiss-post' ); ?></th>
							<td>
								<?php
								self::checkbox( 'show_sender', __( 'Sender line', 'rm24-paket-label-for-swiss-post' ), $o );
								self::checkbox( 'show_order', __( 'Order number', 'rm24-paket-label-for-swiss-post' ), $o );
								self::checkbox( 'show_phone', __( 'Phone number of the recipient', 'rm24-paket-label-for-swiss-post' ), $o );
								?>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Printer calibration', 'rm24-paket-label-for-swiss-post' ); ?></th>
							<td class="rm24-spl-inline">
								<label><?php esc_html_e( 'Horizontal (mm)', 'rm24-paket-label-for-swiss-post' ); ?> <input type="number" class="small-text" step="0.1" min="-10" max="10" name="<?php echo esc_attr( $name ); ?>[offset_x]" value="<?php echo esc_attr( $o['offset_x'] ); ?>"></label>
								<label><?php esc_html_e( 'Vertical (mm)', 'rm24-paket-label-for-swiss-post' ); ?> <input type="number" class="small-text" step="0.1" min="-10" max="10" name="<?php echo esc_attr( $name ); ?>[offset_y]" value="<?php echo esc_attr( $o['offset_y'] ); ?>"></label>
								<p class="description"><?php esc_html_e( 'If the print is shifted, move it here. Positive values move it to the right and down. Always print the PDF at 100 % (actual size).', 'rm24-paket-label-for-swiss-post' ); ?></p>
							</td>
						</tr>
					</table>
				</div>
				<?php
				if ( has_action( 'rm24_spl_settings_pro' ) ) {
					/**
					 * PRO settings inside the form (RM24 Paket-Label for Swiss Post PRO: Swiss Post API).
					 */
					do_action( 'rm24_spl_settings_pro' );
				} else {
					?>
					<div class="rm24-card">
						<h2><?php esc_html_e( 'Franked labels with tracking number', 'rm24-paket-label-for-swiss-post' ); ?> <?php echo RM24_SPL_Orders::pro_badge(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static markup. ?></h2>
						<?php
						if ( class_exists( 'RM24_Hub' ) ) {
							RM24_Hub::pro_notice( RM24_SPL_PRO_URL, __( 'RM24 Paket-Label for Swiss Post PRO creates franked parcel labels with barcode and tracking number directly through the Swiss Post interface (PostPac Priority, Economy, bulky goods, signature) and sends the tracking link to your customers.', 'rm24-paket-label-for-swiss-post' ) );
						}
						?>
					</div>
					<?php
				}
				submit_button( __( 'Save changes', 'rm24-paket-label-for-swiss-post' ) );
				?>
			</form>
		</div>
		<?php
	}
}
