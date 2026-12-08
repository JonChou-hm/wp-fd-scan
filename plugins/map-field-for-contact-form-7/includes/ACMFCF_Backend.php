<?php
/**
 * Admin settings page for Map Field for Contact Form 7 Pro.
 */
class ACMFCF_Backend {

	public function __construct() {
		add_action( 'admin_menu',             array( $this, 'MFCF_cf7_address_autocomplete_menu_item' ) );
		add_action( 'admin_init',             array( $this, 'MFCF_cf7_address_autocomplete_display_gpa_fields' ) );
		add_action( 'admin_enqueue_scripts',  array( $this, 'MFCF_admin_enqueue_styles' ) );
	}

	public function MFCF_cf7_address_autocomplete_menu_item() {
		add_submenu_page(
			'wpcf7',
			__( 'Google Place API', 'map-field-for-contact-form-7' ),
			__( 'Google Place API', 'map-field-for-contact-form-7' ),
			'manage_options',
			'map-field-for-contact-form-7',
			array( $this, 'MFCF_cf7_google_place_admin' )
		);
	}

	/**
	 * Enqueue admin stylesheet only on this plugin's settings page.
	 *
	 * @param string $hook  The current admin page hook suffix.
	 */
	public function MFCF_admin_enqueue_styles( $hook ) {
		// The hook for a CF7 sub-page is  "contact_page_{slug}"
		if ( 'contact_page_map-field-for-contact-form-7' !== $hook ) {
			return;
		}
		wp_enqueue_style(
			'mfcf-admin-style',
			MFCF_PLUGIN_URL . 'assents/css/admin.css',
			array(),
			'1.0.0'
		);
	}

	public function MFCF_cf7_google_place_admin() {
		$mfcf_country_code       = get_option( 'mfcf_country_code', '' );
		$mfcf_address_option     = get_option( 'mfcf_address_option', array() );
		if ( empty( $mfcf_address_option ) ) $mfcf_address_option = array();
		$mfcf_place_types        = get_option( 'mfcf_place_types', '' );
		$mfcf_map_height_desktop = get_option( 'mfcf_map_height_desktop', '300' );
		$mfcf_map_height_mobile  = get_option( 'mfcf_map_height_mobile', '200' );
		$mfcf_default_lat        = get_option( 'mfcf_default_lat', '20.5937' );
		$mfcf_default_lng        = get_option( 'mfcf_default_lng', '78.9629' );
		?>

<div class="mfcf-wrap">

	<!-- Hero -->
	<div class="mfcf-hero">
		<div class="mfcf-hero-icon">🗺️</div>
		<div>
			<h1><?php esc_html_e( 'Map Field for Contact Form 7', 'map-field-for-contact-form-7' ); ?></h1>
			<p><?php esc_html_e( 'Google Places autocomplete with live map, draggable marker and address components.', 'map-field-for-contact-form-7' ); ?></p>
		</div>
		<div class="mfcf-hero-links">
			<a href="https://www.codesmade.com/create-google-map-place-api-key/" target="_blank" rel="noopener">📄 Docs</a>
			<a href="https://wordpress.org/support/plugin/autocomplete-location-field-contact-form-7/reviews/" target="_blank" rel="noopener">⭐ Review</a>
			<a href="https://www.codesmade.com/contact-us/" target="_blank" rel="noopener">💬 Support</a>
		</div>
	</div>

	<form method="post" action="options.php">
		<?php settings_fields( 'mfcf_section' ); ?>

		<!-- ── API Key ────────────────────────────────────────── -->
		<div class="mfcf-card">
			<div class="mfcf-card-head">
				<div class="mfcf-icon mfcf-icon-blue">🔑</div>
				<div><h2><?php esc_html_e( 'Google Places API Key', 'map-field-for-contact-form-7' ); ?></h2>
				<p><?php esc_html_e( 'Required to power address autocomplete and the embedded map.', 'map-field-for-contact-form-7' ); ?></p></div>
			</div>
			<div class="mfcf-card-body">
				<div class="mfcf-row">
					<div class="mfcf-label"><?php esc_html_e( 'API Key', 'map-field-for-contact-form-7' ); ?><small><?php esc_html_e( 'Required', 'map-field-for-contact-form-7' ); ?></small></div>
					<div>
						<input type="text" class="mfcf-input" name="mfcf_cf7_geo_api_key"
							value="<?php echo esc_attr( get_option( 'mfcf_cf7_geo_api_key' ) ); ?>"
							placeholder="AIzaSy..." autocomplete="off" />
						<p class="mfcf-hint"><?php esc_html_e( 'Enable the "Places API" and "Maps JavaScript API" in your Google Cloud Console.', 'map-field-for-contact-form-7' ); ?>
						<a href="https://www.codesmade.com/create-google-map-place-api-key/" target="_blank" rel="noopener"><?php esc_html_e( 'How to get a key →', 'map-field-for-contact-form-7' ); ?></a></p>
					</div>
				</div>
			</div>
		</div>

		<!-- ── Map Settings ───────────────────────────────────── -->
		<div class="mfcf-card">
			<div class="mfcf-card-head">
				<div class="mfcf-icon mfcf-icon-green">📐</div>
				<div><h2><?php esc_html_e( 'Map Settings', 'map-field-for-contact-form-7' ); ?></h2>
				<p><?php esc_html_e( 'Map is always visible. Configure its size and default centre point.', 'map-field-for-contact-form-7' ); ?></p></div>
			</div>
			<div class="mfcf-card-body">

				<div class="mfcf-row">
					<div class="mfcf-label"><?php esc_html_e( 'Desktop Height', 'map-field-for-contact-form-7' ); ?><small>&gt; 768 px</small></div>
					<div>
						<div class="mfcf-input-row">
							<input type="number" class="mfcf-input-sm" name="mfcf_map_height_desktop"
								min="100" max="1200" step="10"
								value="<?php echo esc_attr( $mfcf_map_height_desktop ); ?>" />
							<span>px</span>
						</div>
						<p class="mfcf-hint"><?php esc_html_e( 'Default: 300 px', 'map-field-for-contact-form-7' ); ?></p>
					</div>
				</div>

				<div class="mfcf-row">
					<div class="mfcf-label"><?php esc_html_e( 'Mobile Height', 'map-field-for-contact-form-7' ); ?><small>≤ 768 px</small></div>
					<div>
						<div class="mfcf-input-row">
							<input type="number" class="mfcf-input-sm" name="mfcf_map_height_mobile"
								min="100" max="800" step="10"
								value="<?php echo esc_attr( $mfcf_map_height_mobile ); ?>" disabled />
							<span>px</span>
						</div>
						<p class="mfcf-hint"><?php esc_html_e( 'Default: 200 px', 'map-field-for-contact-form-7' ); ?></p>
						<p class="mfcf-hint"><a href="https://www.codesmade.com/store/map-field-for-contact-form-7-pro/" target="_blank" >Get Pro Version</a></p>
					</div>
				</div>

				<div class="mfcf-row">
					<div class="mfcf-label"><?php esc_html_e( 'Default Centre', 'map-field-for-contact-form-7' ); ?><small><?php esc_html_e( 'Before address selected', 'map-field-for-contact-form-7' ); ?></small></div>
					<div>
						<div class="mfcf-two-col">
							<div>
								<div class="mfcf-input-row">
									<span style="width:70px;flex-shrink:0">📍 Lat</span>
									<input type="text" class="mfcf-input" name="mfcf_default_lat"
										value="<?php echo esc_attr( $mfcf_default_lat ); ?>"
										placeholder="20.5937" />
								</div>
							</div>
							<div>
								<div class="mfcf-input-row">
									<span style="width:70px;flex-shrink:0">📍 Lng</span>
									<input type="text" class="mfcf-input" name="mfcf_default_lng"
										value="<?php echo esc_attr( $mfcf_default_lng ); ?>"
										placeholder="78.9629" />
								</div>
							</div>
						</div>
						<p class="mfcf-hint"><?php esc_html_e( 'Decimal coordinates. Example — London: 51.5074 / -0.1278 · New York: 40.7128 / -74.0060', 'map-field-for-contact-form-7' ); ?></p>
					</div>
				</div>

			</div>
		</div>

		<!-- ── Autocomplete Options ───────────────────────────── -->
		<div class="mfcf-card">
			<div class="mfcf-card-head">
				<div class="mfcf-icon mfcf-icon-orange">🔍</div>
				<div><h2><?php esc_html_e( 'Autocomplete Options', 'map-field-for-contact-form-7' ); ?></h2>
				<p><?php esc_html_e( 'Filter suggestions by country or place type.', 'map-field-for-contact-form-7' ); ?></p></div>
			</div>
			<div class="mfcf-card-body">

				<div class="mfcf-row">
					<div class="mfcf-label"><?php esc_html_e( 'Country Filter', 'map-field-for-contact-form-7' ); ?><small><?php esc_html_e( 'Optional', 'map-field-for-contact-form-7' ); ?></small></div>
					<div>
						<input type="text" class="mfcf-input" name="mfcf_country_code"
							value="<?php echo esc_attr( $mfcf_country_code ); ?>"
							placeholder="e.g. in, us, gb" disabled />
						<p class="mfcf-hint"><?php esc_html_e( 'Comma-separated ISO 3166-1 alpha-2 codes. Leave blank to allow all countries.', 'map-field-for-contact-form-7' ); ?>
						<a href="https://codesmade.com/demo/country-code-list/" target="_blank" rel="noopener"><?php esc_html_e( 'Country code list →', 'map-field-for-contact-form-7' ); ?></a></p>
						<p class="mfcf-hint"><a href="https://www.codesmade.com/store/map-field-for-contact-form-7-pro/" target="_blank" >Get Pro Version</a></p>
					</div>
				</div>

				<div class="mfcf-row">
					<div class="mfcf-label"><?php esc_html_e( 'Place Types', 'map-field-for-contact-form-7' ); ?><small><?php esc_html_e( 'Optional', 'map-field-for-contact-form-7' ); ?></small></div>
					<div>
						<input type="text" class="mfcf-input" name="mfcf_place_types"
							value="<?php echo esc_attr( $mfcf_place_types ); ?>"
							placeholder="e.g. airport, restaurant" />
						<p class="mfcf-hint"><?php esc_html_e( 'Comma-separated Google place types. Leave blank for all types.', 'map-field-for-contact-form-7' ); ?></p>
					</div>
				</div>

			</div>
		</div>

		<!-- ── Address Sub-fields ─────────────────────────────── -->
		<div class="mfcf-card">
			<div class="mfcf-card-head">
				<div class="mfcf-icon mfcf-icon-purple">🏠</div>
				<div><h2><?php esc_html_e( 'Address Sub-fields', 'map-field-for-contact-form-7' ); ?></h2>
				<p><?php esc_html_e( 'Tick the extra fields to display below the autocomplete input.', 'map-field-for-contact-form-7' ); ?></p></div>
			</div>
			<div class="mfcf-card-body">
				<div class="mfcf-checkbox-grid">
					<?php
					$opts = array(
						'street_number'              => '🏘 Street No.',
						'postcode'                   => '📮 Postcode',
						'locality'                   => '🏙 City',
						'administrative_area_level_1'=> '🗾 State',
						'country'                    => '🌍 Country',
					);
					foreach ( $opts as $val => $label ) : ?>
					<label class="mfcf-check-item">
						<input type="checkbox" name="mfcf_address_option[]" value="<?php echo esc_attr( $val ); ?>"
							<?php checked( in_array( $val, $mfcf_address_option ) ); ?> disabled />
						<span><?php echo esc_html( $label ); ?></span>
					</label>
					<?php endforeach; ?>
					<p class="mfcf-hint"><a href="https://www.codesmade.com/store/map-field-for-contact-form-7-pro/" target="_blank" >Get Pro Version</a></p>
				</div>
			</div>
		</div>

		<!-- ── Field Labels / Translation ────────────────────── -->
		<div class="mfcf-card">
			<div class="mfcf-card-head">
				<div class="mfcf-icon mfcf-icon-teal">🌐</div>
				<div><h2><?php esc_html_e( 'Field Labels', 'map-field-for-contact-form-7' ); ?></h2>
				<p><?php esc_html_e( 'Customise or translate the labels shown on the form.', 'map-field-for-contact-form-7' ); ?></p></div>
			</div>
			<div class="mfcf-card-body">
				<?php
				$labels = array(
					'mfcf_tr_enter_loc' => array( 'Enter a location',                'Autocomplete placeholder' ),
					'mfcf_tr_apartment' => array( 'Apartment, unit, suite, or floor #', 'Street Number label' ),
					'mfcf_tr_city'      => array( 'City',                             'City label' ),
					'mfcf_tr_state'     => array( 'State/Province',                   'State label' ),
					'mfcf_tr_postalcode'=> array( 'Postal code',                      'Postcode label' ),
					'mfcf_tr_country'   => array( 'Country/Region',                   'Country label' ),
				);
				foreach ( $labels as $key => $info ) : ?>
				<div class="mfcf-row">
					<div class="mfcf-label">
						<?php echo esc_html( $info[1] ); ?>
						<small><?php echo esc_html( $info[0] ); ?></small>
					</div>
					<div>
						<input type="text" class="mfcf-input" name="<?php echo esc_attr( $key ); ?>"
							value="<?php echo esc_attr( get_option( $key, $info[0] ) ); ?>"
							placeholder="<?php echo esc_attr( $info[0] ); ?>" disabled />
						 <p class="mfcf-hint"><a href="https://www.codesmade.com/store/map-field-for-contact-form-7-pro/" target="_blank" >Get Pro Version</a></p>
							
					</div>
				</div>
				<?php endforeach; ?>
			</div>
		</div>

		<!-- Save -->
		<div class="mfcf-save-wrap">
			<?php submit_button( __( '💾  Save Settings', 'map-field-for-contact-form-7' ) ); ?>
		</div>

	</form>
</div>
		<?php
	}

	public function MFCF_cf7_address_autocomplete_display_gpa_fields() {
		$str = array( 'type' => 'string', 'sanitize_callback' => array( $this, 'MFCF_sanitize_setting' ) );
		$int = array( 'type' => 'integer', 'sanitize_callback' => 'absint' );
		$crd = array( 'type' => 'string',  'sanitize_callback' => array( $this, 'MFCF_sanitize_coordinate' ) );

		register_setting( 'mfcf_section', 'mfcf_cf7_geo_api_key',      $str );
		register_setting( 'mfcf_section', 'mfcf_country_code',          $str );
		register_setting( 'mfcf_section', 'mfcf_address_option',        array( 'type' => 'array', 'sanitize_callback' => array( $this, 'MFCF_sanitize_setting' ) ) );
		register_setting( 'mfcf_section', 'mfcf_place_types',           $str );
		register_setting( 'mfcf_section', 'mfcf_map_height_desktop',    $int );
		register_setting( 'mfcf_section', 'mfcf_map_height_mobile',     $int );
		register_setting( 'mfcf_section', 'mfcf_default_lat',           $crd );
		register_setting( 'mfcf_section', 'mfcf_default_lng',           $crd );
		register_setting( 'mfcf_section', 'mfcf_tr_enter_loc',          $str );
		register_setting( 'mfcf_section', 'mfcf_tr_apartment',          $str );
		register_setting( 'mfcf_section', 'mfcf_tr_city',               $str );
		register_setting( 'mfcf_section', 'mfcf_tr_state',              $str );
		register_setting( 'mfcf_section', 'mfcf_tr_postalcode',         $str );
		register_setting( 'mfcf_section', 'mfcf_tr_country',            $str );
	}

	public function MFCF_sanitize_setting( $value ) {
		if ( is_array( $value ) ) return array_map( 'sanitize_text_field', $value );
		return sanitize_text_field( $value );
	}

	public function MFCF_sanitize_coordinate( $value ) {
		$value = trim( $value );
		if ( preg_match( '/^-?\d{1,3}(\.\d+)?$/', $value ) ) return $value;
		return '';
	}
}
?>
