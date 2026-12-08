<?php
/**
 * Settings storage and the settings screen.
 *
 * @package CounterPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Holds every option the till uses.
 */
class CounterPOS_Settings {

	const OPTION = 'counterpos_settings';

	/**
	 * Register the setting.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Defaults for every option.
	 *
	 * @return array
	 */
	public static function defaults() {
		$standaard = array(
			'scan_gap'       => 120,
			'chunk_length'   => 0,
			'scanner_profile' => '',
			'keyboard_layout' => 'auto',
			'barcode_meta'   => '',
			'order_status'   => 'completed',
			'payment_title'  => __( 'Counter', 'tillbon' ),
			'payment_methods' => "Cash\nCard",
			'cash_method'     => 'Cash',
			'customer_id'    => 0,
			'allow_attach'   => 1,
			'card_meta'      => 'counterpos_card',
			'card_prefix'    => '',
			'allow_card_link' => 1,
			'shop_name'      => get_bloginfo( 'name' ),
			'receipt_footer' => '',
			'report_email'   => '',
		);

		/**
		 * Filter the defaults, so an add-on can bring its own settings.
		 *
		 * @param array $standaard Default values.
		 */
		return (array) apply_filters( 'counterpos_default_settings', $standaard );
	}

	/**
	 * Read all settings, merged over the defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$stored = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );
	}

	/**
	 * Known scanner models and what to expect from them.
	 *
	 * These are starting points, not magic. The buffering copes with any of
	 * them; what the profile really buys you is knowing what the scanner
	 * should be doing, so the test screen can say "your Honeywell ought to be
	 * sending Enter and it is not" instead of shrugging.
	 *
	 * @return array[]
	 */
	public static function profiles() {
		return array(
			'honeywell' => array(
				'label'  => __( 'Honeywell Voyager (1200g, 1250g, 1400g)', 'tillbon' ),
				'gap'    => 120,
				'chunk'  => 0,
				'suffix' => 'enter',
			),
			'zebra'     => array(
				'label'  => __( 'Zebra or Symbol (LS2208, DS2208, DS2278)', 'tillbon' ),
				'gap'    => 120,
				'chunk'  => 0,
				'suffix' => '',
			),
			'datalogic' => array(
				'label'  => __( 'Datalogic QuickScan', 'tillbon' ),
				'gap'    => 120,
				'chunk'  => 0,
				'suffix' => '',
			),
			'generic'   => array(
				'label'  => __( 'Inexpensive USB scanner (Netum, Inateck, Tera, Eyoyo and the like)', 'tillbon' ),
				'gap'    => 150,
				'chunk'  => 0,
				'suffix' => 'enter',
			),
		);
	}

	/**
	 * The keyboard layout choices, worded as the problem rather than the layout.
	 *
	 * Naming these after keyboards invites the wrong answer: a shopkeeper with
	 * a Belgian keyboard picks "Belgian" and wrecks scans that were arriving
	 * perfectly well. What matters is whether the scanner itself is still set
	 * to US.
	 *
	 * @return array
	 */
	public static function layouts() {
		return array(
			''     => __( 'Off, pass scans through unchanged', 'tillbon' ),
			'auto' => __( 'Automatic (recommended)', 'tillbon' ),
			'be'   => __( 'Scanner is set to US, this computer is Belgian AZERTY', 'tillbon' ),
			'fr'   => __( 'Scanner is set to US, this computer is French AZERTY', 'tillbon' ),
			'de'   => __( 'Scanner is set to US, this computer is German QWERTZ', 'tillbon' ),
		);
	}

	/**
	 * The payment methods to choose from at the till.
	 *
	 * @return string[]
	 */
	public static function payment_methods() {
		$ruw   = (string) self::get( 'payment_methods' );
		$lijst = array();

		foreach ( preg_split( '/\r\n|\r|\n/', $ruw ) as $regel ) {
			$regel = trim( $regel );
			if ( '' !== $regel ) {
				$lijst[] = $regel;
			}
		}

		if ( ! $lijst ) {
			$lijst[] = (string) self::get( 'payment_title' );
		}

		// Not limited by the subscription on purpose. The day close is free,
		// and it only counts the method marked as cash; allow one method only
		// and every Bancontact sale would be counted into the drawer. A
		// figure that is confidently wrong is worse than no figure.
		return array_slice( array_values( array_unique( $lijst ) ), 0, 8 );
	}

	/**
	 * Read one setting.
	 *
	 * @param string $key Setting name.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Register the option with the settings API.
	 */
	public static function register() {
		register_setting(
			'counterpos',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Clean everything coming from the settings form.
	 *
	 * @param mixed $input Raw form input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$out = self::defaults();
		if ( ! is_array( $input ) ) {
			return $out;
		}

		$out['scan_gap']     = max( 20, min( 2000, absint( $input['scan_gap'] ?? 120 ) ) );
		$out['chunk_length'] = max( 0, min( 32, absint( $input['chunk_length'] ?? 0 ) ) );
		$out['barcode_meta'] = sanitize_key( $input['barcode_meta'] ?? '' );

		$profiel = sanitize_key( $input['scanner_profile'] ?? '' );
		$out['scanner_profile'] = array_key_exists( $profiel, self::profiles() ) ? $profiel : '';

		$indeling = sanitize_key( $input['keyboard_layout'] ?? 'auto' );
		$out['keyboard_layout'] = array_key_exists( $indeling, self::layouts() ) ? $indeling : 'auto';
		$out['customer_id']  = absint( $input['customer_id'] ?? 0 );
		$out['allow_attach'] = empty( $input['allow_attach'] ) ? 0 : 1;

		$out['card_meta']       = sanitize_key( $input['card_meta'] ?? 'counterpos_card' );
		$out['card_prefix']     = sanitize_text_field( $input['card_prefix'] ?? '' );
		$out['allow_card_link'] = empty( $input['allow_card_link'] ) ? 0 : 1;
		if ( '' === $out['card_meta'] ) {
			$out['card_meta'] = 'counterpos_card';
		}

		$statuses = array_keys( wc_get_order_statuses() );
		$status   = 'wc-' . sanitize_key( $input['order_status'] ?? 'completed' );
		$out['order_status'] = in_array( $status, $statuses, true ) ? substr( $status, 3 ) : 'completed';

		$out['payment_title']   = sanitize_text_field( $input['payment_title'] ?? '' );
		$out['payment_methods'] = sanitize_textarea_field( $input['payment_methods'] ?? '' );
		$out['cash_method']     = sanitize_text_field( $input['cash_method'] ?? '' );

		$out['shop_name']      = sanitize_text_field( $input['shop_name'] ?? '' );
		$out['receipt_footer'] = sanitize_textarea_field( $input['receipt_footer'] ?? '' );

		$adressen = array();
		foreach ( preg_split( '/[\s,;]+/', (string) ( $input['report_email'] ?? '' ) ) as $adres ) {
			$adres = sanitize_email( $adres );
			if ( $adres && is_email( $adres ) ) {
				$adressen[] = $adres;
			}
		}
		$out['report_email'] = implode( ', ', array_unique( $adressen ) );

		/**
		 * Let an add-on clean its own settings. Everything is rebuilt from the
		 * defaults here, so without this an add-on's values would be thrown
		 * away the moment anyone saved this form.
		 *
		 * @param array $out   Cleaned settings.
		 * @param array $input Raw form input.
		 */
		return (array) apply_filters( 'counterpos_sanitize_settings', $out, $input );
	}

	/**
	 * Render the settings screen.
	 */
	public static function render_page() {
		if ( ! counterpos_can_use() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'tillbon' ) );
		}
		$s = self::all();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Tillbon settings', 'tillbon' ); ?></h1>
			<?php settings_errors(); ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'counterpos' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="cp-profile"><?php esc_html_e( 'Scanner', 'tillbon' ); ?></label></th>
						<td>
							<select name="<?php echo esc_attr( self::OPTION ); ?>[scanner_profile]" id="cp-profile">
								<option value=""><?php esc_html_e( 'Not specified', 'tillbon' ); ?></option>
								<?php foreach ( self::profiles() as $sleutel => $profiel ) : ?>
									<option value="<?php echo esc_attr( $sleutel ); ?>" <?php selected( $s['scanner_profile'], $sleutel ); ?>><?php echo esc_html( $profiel['label'] ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description">
								<?php esc_html_e( 'Optional. The till reads any of these without being told, so this is not required. What it does buy you is that the test screen knows what your scanner ought to be doing and can tell you when it is not.', 'tillbon' ); ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . CounterPOS_Scanner_Page::SLUG ) ); ?>"><?php esc_html_e( 'Test your scanner', 'tillbon' ); ?></a>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cp-layout"><?php esc_html_e( 'Keyboard layout', 'tillbon' ); ?></label></th>
						<td>
							<select name="<?php echo esc_attr( self::OPTION ); ?>[keyboard_layout]" id="cp-layout">
								<?php foreach ( self::layouts() as $sleutel => $label ) : ?>
									<option value="<?php echo esc_attr( $sleutel ); ?>" <?php selected( $s['keyboard_layout'], $sleutel ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'A scanner sends key positions, not characters, and every scanner leaves the factory set to a US keyboard. On a Belgian or French computer the digits then arrive as accented letters and punctuation instead. Automatic repairs that, and only ever touches a code made up entirely of those characters, so it cannot damage a scan that was already correct. Pick one of the lines below only if your scanner still produces wrong characters.', 'tillbon' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cp-gap"><?php esc_html_e( 'Scan pause (ms)', 'tillbon' ); ?></label></th>
						<td>
							<input name="<?php echo esc_attr( self::OPTION ); ?>[scan_gap]" id="cp-gap" type="number" min="20" max="2000" value="<?php echo esc_attr( $s['scan_gap'] ); ?>" class="small-text">
							<p class="description"><?php esc_html_e( 'A barcode is considered finished after this much keyboard silence. Needed for scanners that send no Enter key. Raise it if long codes get cut in half; lower it if two quick scans end up glued together.', 'tillbon' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cp-chunk"><?php esc_html_e( 'Fixed barcode length', 'tillbon' ); ?></label></th>
						<td>
							<input name="<?php echo esc_attr( self::OPTION ); ?>[chunk_length]" id="cp-chunk" type="number" min="0" max="32" value="<?php echo esc_attr( $s['chunk_length'] ); ?>" class="small-text">
							<p class="description"><?php esc_html_e( 'Leave at 0 unless every barcode you scan has the same length. If set, the till also splits a run of digits into pieces of this length, which rescues scans that arrived glued together.', 'tillbon' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cp-meta"><?php esc_html_e( 'Extra barcode field', 'tillbon' ); ?></label></th>
						<td>
							<input name="<?php echo esc_attr( self::OPTION ); ?>[barcode_meta]" id="cp-meta" type="text" value="<?php echo esc_attr( $s['barcode_meta'] ); ?>" class="regular-text" placeholder="_barcode">
							<p class="description"><?php esc_html_e( 'Optional. The till already searches the WooCommerce GTIN field and the SKU. Name a custom field here if your barcodes live somewhere else as well.', 'tillbon' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cp-status"><?php esc_html_e( 'Order status after a sale', 'tillbon' ); ?></label></th>
						<td>
							<select name="<?php echo esc_attr( self::OPTION ); ?>[order_status]" id="cp-status">
								<?php foreach ( wc_get_order_statuses() as $key => $label ) : ?>
									<option value="<?php echo esc_attr( substr( $key, 3 ) ); ?>" <?php selected( $s['order_status'], substr( $key, 3 ) ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Completed is the normal choice: WooCommerce then books the stock off itself. Pick Pending payment while you are still trying the till out, because that is the one status that leaves your stock alone. Beware that On hold does reduce stock.', 'tillbon' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cp-pays"><?php esc_html_e( 'Payment methods', 'tillbon' ); ?></label></th>
						<td>
							<textarea name="<?php echo esc_attr( self::OPTION ); ?>[payment_methods]" id="cp-pays" rows="4" class="large-text code"><?php echo esc_textarea( $s['payment_methods'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'One per line, up to eight. These appear as buttons at the till and the chosen one is written on the order. The first is the default.', 'tillbon' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cp-cash"><?php esc_html_e( 'Which of those is cash', 'tillbon' ); ?></label></th>
						<td>
							<select name="<?php echo esc_attr( self::OPTION ); ?>[cash_method]" id="cp-cash">
								<option value=""><?php esc_html_e( 'None, do not check the drawer', 'tillbon' ); ?></option>
								<?php foreach ( self::payment_methods() as $wijze ) : ?>
									<option value="<?php echo esc_attr( $wijze ); ?>" <?php selected( $s['cash_method'], $wijze ); ?>><?php echo esc_html( $wijze ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Only this one lands in the drawer, so only this one is counted at the day close.', 'tillbon' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cp-report"><?php esc_html_e( 'Day report by e-mail', 'tillbon' ); ?></label></th>
						<td>
							<input name="<?php echo esc_attr( self::OPTION ); ?>[report_email]" id="cp-report" type="text" value="<?php echo esc_attr( $s['report_email'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>">
							<p class="description"><?php esc_html_e( 'Optional. When the till is closed, the day report goes to these addresses: turnover, payment methods, returns, VAT per rate, the cash check and the best sellers. Separate several addresses with a comma, for instance your own and your accountant\'s. Leave empty to send nothing.', 'tillbon' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cp-pay"><?php esc_html_e( 'Fallback payment method', 'tillbon' ); ?></label></th>
						<td>
							<input name="<?php echo esc_attr( self::OPTION ); ?>[payment_title]" id="cp-pay" type="text" value="<?php echo esc_attr( $s['payment_title'] ); ?>" class="regular-text">
							<p class="description"><?php esc_html_e( 'Used only when the list above is empty.', 'tillbon' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cp-cust"><?php esc_html_e( 'Default customer', 'tillbon' ); ?></label></th>
						<td>
							<input name="<?php echo esc_attr( self::OPTION ); ?>[customer_id]" id="cp-cust" type="number" min="0" value="<?php echo esc_attr( $s['customer_id'] ); ?>" class="small-text">
							<p class="description"><?php esc_html_e( 'User ID the counter sales are booked on. 0 means guest.', 'tillbon' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Unknown barcodes', 'tillbon' ); ?></th>
						<td>
							<label>
								<input name="<?php echo esc_attr( self::OPTION ); ?>[allow_attach]" type="checkbox" value="1" <?php checked( $s['allow_attach'], 1 ); ?>>
								<?php esc_html_e( 'Let me attach an unknown barcode to a product from the till', 'tillbon' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Writes the scanned code to the product GTIN field. Handy for working through products that still carry an in-house code.', 'tillbon' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cp-cardmeta"><?php esc_html_e( 'Customer card field', 'tillbon' ); ?></label></th>
						<td>
							<input name="<?php echo esc_attr( self::OPTION ); ?>[card_meta]" id="cp-cardmeta" type="text" value="<?php echo esc_attr( $s['card_meta'] ); ?>" class="regular-text">
							<p class="description"><?php esc_html_e( 'The user field the card number is kept in. Leave as it is unless you already store card numbers somewhere else.', 'tillbon' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cp-cardprefix"><?php esc_html_e( 'Customer card prefix', 'tillbon' ); ?></label></th>
						<td>
							<input name="<?php echo esc_attr( self::OPTION ); ?>[card_prefix]" id="cp-cardprefix" type="text" value="<?php echo esc_attr( $s['card_prefix'] ); ?>" class="regular-text" placeholder="PF-">
							<p class="description"><?php esc_html_e( 'Optional. If your cards all start with the same characters, fill them in here and the till knows straight away that a scan is a card and not an article.', 'tillbon' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Unknown cards', 'tillbon' ); ?></th>
						<td>
							<label>
								<input name="<?php echo esc_attr( self::OPTION ); ?>[allow_card_link]" type="checkbox" value="1" <?php checked( $s['allow_card_link'], 1 ); ?>>
								<?php esc_html_e( 'Let me hand out a card from the till by scanning it onto the selected customer', 'tillbon' ); ?>
							</label>
						</td>
					</tr>
					<?php
					/**
					 * Room for the Pro add-on to add its own rows to this table.
					 *
					 * @param array $s The current settings.
					 */
					do_action( 'counterpos_settings_rows', $s );
					?>
					<tr>
						<th scope="row"><label for="cp-shop"><?php esc_html_e( 'Name on the receipt', 'tillbon' ); ?></label></th>
						<td><input name="<?php echo esc_attr( self::OPTION ); ?>[shop_name]" id="cp-shop" type="text" value="<?php echo esc_attr( $s['shop_name'] ); ?>" class="regular-text"></td>
					</tr>
					<tr>
						<th scope="row"><label for="cp-foot"><?php esc_html_e( 'Footer on the receipt', 'tillbon' ); ?></label></th>
						<td><textarea name="<?php echo esc_attr( self::OPTION ); ?>[receipt_footer]" id="cp-foot" rows="3" class="large-text"><?php echo esc_textarea( $s['receipt_footer'] ); ?></textarea></td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<?php
			/**
			 * Below the form: where the Pro add-on puts its licence box.
			 */
			do_action( 'counterpos_settings_after' );
			?>
		</div>
		<?php
	}
}
