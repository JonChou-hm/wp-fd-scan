<?php
/**
 * Settings → 96Astro API: the key, the default place and the limits that protect the owner's credits.
 *
 * @package Astro96_API
 */

defined( 'ABSPATH' ) || exit;

/**
 * One option row, `astro96_settings`, not autoloaded.
 */
class Astro96_Settings {

	const OPTION = 'astro96_settings';
	const PAGE   = 'astro96-api';

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'api_key'        => '',
			'place_name'     => 'New Delhi, India',
			'latitude'       => '28.6139',
			'longitude'      => '77.2090',
			'timezone'       => 'Asia/Kolkata',
			'chart_style'    => 'north',
			'form_per_hour'  => 20,
			'cache_hours'    => 6,
			'brand_name'     => '',
			'brand_accent'   => '',
			'brand_footer'   => '',
			'brand_website'  => '',
		);
	}

	/**
	 * The PDF branding for sold reports, or null when none is set.
	 *
	 * @return array|null
	 */
	public static function branding() {
		$b = array_filter(
			array(
				'brand_name'  => (string) self::get( 'brand_name' ),
				'accent'      => (string) self::get( 'brand_accent' ),
				'footer_note' => (string) self::get( 'brand_footer' ),
				'website'     => (string) self::get( 'brand_website' ),
			),
			'strlen'
		);
		return $b ? $b : null;
	}

	/**
	 * One setting.
	 *
	 * @param string $name Setting name.
	 * @return mixed
	 */
	public static function get( $name ) {
		$all = wp_parse_args( (array) get_option( self::OPTION, array() ), self::defaults() );
		return isset( $all[ $name ] ) ? $all[ $name ] : null;
	}

	/** Hooks. */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ASTRO96_FILE ), array( __CLASS__, 'action_link' ) );
	}

	/** Settings page under Settings. */
	public static function menu() {
		add_options_page( __( '96Astro API', 'astro96-api' ), __( '96Astro API', 'astro96-api' ), 'manage_options', self::PAGE, array( __CLASS__, 'page' ) );
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_link( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Settings', 'astro96-api' ) . '</a>' );
		return $links;
	}

	/** Register the option with its sanitizer. */
	public static function register() {
		register_setting(
			self::PAGE,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Clean every field. An empty key field keeps the stored key (the field never shows it).
	 *
	 * @param array $input Raw form values.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$old = wp_parse_args( (array) get_option( self::OPTION, array() ), self::defaults() );
		$in  = is_array( $input ) ? $input : array();
		$out = $old;

		$key = isset( $in['api_key'] ) ? trim( sanitize_text_field( $in['api_key'] ) ) : '';
		if ( ! empty( $in['clear_key'] ) ) {
			$out['api_key'] = '';
		} elseif ( '' !== $key ) {
			if ( preg_match( '/^sk_(test|live)_[A-Za-z0-9_\-]{8,}$/', $key ) ) {
				$out['api_key'] = $key;
			} else {
				add_settings_error( self::OPTION, 'astro96_key', __( 'That does not look like a 96Astro API key (sk_test_… or sk_live_…). The previous key was kept.', 'astro96-api' ) );
			}
		}

		$out['place_name'] = isset( $in['place_name'] ) ? sanitize_text_field( $in['place_name'] ) : $old['place_name'];
		$lat               = isset( $in['latitude'] ) ? (float) $in['latitude'] : (float) $old['latitude'];
		$lon               = isset( $in['longitude'] ) ? (float) $in['longitude'] : (float) $old['longitude'];
		if ( $lat >= -90 && $lat <= 90 && $lon >= -180 && $lon <= 180 ) {
			$out['latitude']  = (string) $lat;
			$out['longitude'] = (string) $lon;
		} else {
			add_settings_error( self::OPTION, 'astro96_coords', __( 'Latitude must be between -90 and 90 and longitude between -180 and 180.', 'astro96-api' ) );
		}
		$tz = isset( $in['timezone'] ) ? sanitize_text_field( $in['timezone'] ) : $old['timezone'];
		if ( in_array( $tz, timezone_identifiers_list(), true ) ) {
			$out['timezone'] = $tz;
		} else {
			add_settings_error( self::OPTION, 'astro96_tz', __( 'Choose an IANA time zone such as Asia/Kolkata.', 'astro96-api' ) );
		}
		$style              = isset( $in['chart_style'] ) ? sanitize_key( $in['chart_style'] ) : $old['chart_style'];
		$out['chart_style'] = in_array( $style, array( 'north', 'south', 'east' ), true ) ? $style : 'north';
		$out['form_per_hour'] = isset( $in['form_per_hour'] ) ? max( 1, min( 1000, absint( $in['form_per_hour'] ) ) ) : $old['form_per_hour'];
		$out['cache_hours']   = isset( $in['cache_hours'] ) ? max( 1, min( 48, absint( $in['cache_hours'] ) ) ) : $old['cache_hours'];
		$out['brand_name']    = isset( $in['brand_name'] ) ? substr( sanitize_text_field( $in['brand_name'] ), 0, 60 ) : $old['brand_name'];
		$accent               = isset( $in['brand_accent'] ) ? trim( sanitize_text_field( $in['brand_accent'] ) ) : $old['brand_accent'];
		$out['brand_accent']  = preg_match( '/^#[0-9a-fA-F]{6}$/', $accent ) ? $accent : '';
		$out['brand_footer']  = isset( $in['brand_footer'] ) ? substr( sanitize_text_field( $in['brand_footer'] ), 0, 200 ) : $old['brand_footer'];
		$out['brand_website'] = isset( $in['brand_website'] ) ? substr( sanitize_text_field( $in['brand_website'] ), 0, 200 ) : $old['brand_website'];
		return $out;
	}

	/** The settings screen. */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s       = wp_parse_args( (array) get_option( self::OPTION, array() ), self::defaults() );
		$has_key = '' !== $s['api_key'];
		$name    = self::OPTION;
		$test    = null;
		if ( isset( $_GET['astro96_test'] ) && check_admin_referer( 'astro96_test' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$test = Astro96_Client::call( 'utilities', 'find-sun-sign', array( 'datetime' => '2000-01-01T12:00:00', 'timezone' => 'UTC', 'latitude' => 0, 'longitude' => 0 ) );
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( '96Astro API', 'astro96-api' ); ?></h1>
			<p>
				<?php
				printf(
					/* translators: %s: link to the 96Astro API sign-up page */
					esc_html__( 'Get a key at %s. A sandbox key (sk_test_…) is free for testing; a live key (sk_live_…) spends your account\'s credits.', 'astro96-api' ),
					'<a href="https://96astroapi.com/signup" target="_blank" rel="noopener">96astroapi.com</a>'
				);
				?>
			</p>
			<?php if ( null !== $test ) : ?>
				<div class="notice <?php echo is_wp_error( $test ) ? 'notice-error' : 'notice-success'; ?>"><p>
					<?php echo is_wp_error( $test ) ? esc_html( $test->get_error_message() ) : esc_html__( 'Connected: the key works.', 'astro96-api' ); ?>
				</p></div>
			<?php endif; ?>
			<?php settings_errors( self::OPTION ); ?>
			<form method="post" action="options.php">
				<?php settings_fields( self::PAGE ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="astro96-key"><?php esc_html_e( 'API key', 'astro96-api' ); ?></label></th>
						<td>
							<input type="password" id="astro96-key" class="regular-text" autocomplete="off" name="<?php echo esc_attr( $name ); ?>[api_key]" value="" placeholder="<?php echo $has_key ? esc_attr( substr( $s['api_key'], 0, 12 ) . '…' ) : 'sk_test_…'; ?>" />
							<p class="description"><?php echo $has_key ? esc_html__( 'A key is saved. Leave empty to keep it, or enter a new one.', 'astro96-api' ) : esc_html__( 'Stored on this server only; visitors never see it.', 'astro96-api' ); ?></p>
							<?php if ( $has_key ) : ?>
								<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[clear_key]" value="1" /> <?php esc_html_e( 'Remove the saved key', 'astro96-api' ); ?></label>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Default place', 'astro96-api' ); ?></th>
						<td>
							<p><label><?php esc_html_e( 'Name shown', 'astro96-api' ); ?><br><input type="text" class="regular-text" name="<?php echo esc_attr( $name ); ?>[place_name]" value="<?php echo esc_attr( $s['place_name'] ); ?>" /></label></p>
							<p>
								<label><?php esc_html_e( 'Latitude', 'astro96-api' ); ?> <input type="number" step="0.0001" min="-90" max="90" name="<?php echo esc_attr( $name ); ?>[latitude]" value="<?php echo esc_attr( $s['latitude'] ); ?>" /></label>
								<label><?php esc_html_e( 'Longitude', 'astro96-api' ); ?> <input type="number" step="0.0001" min="-180" max="180" name="<?php echo esc_attr( $name ); ?>[longitude]" value="<?php echo esc_attr( $s['longitude'] ); ?>" /></label>
							</p>
							<p><label><?php esc_html_e( 'Time zone', 'astro96-api' ); ?> <input type="text" name="<?php echo esc_attr( $name ); ?>[timezone]" value="<?php echo esc_attr( $s['timezone'] ); ?>" placeholder="Asia/Kolkata" /></label></p>
							<p class="description"><?php esc_html_e( 'Used by the panchang and horoscope when a shortcode does not name a place.', 'astro96-api' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="astro96-style"><?php esc_html_e( 'Chart style', 'astro96-api' ); ?></label></th>
						<td>
							<select id="astro96-style" name="<?php echo esc_attr( $name ); ?>[chart_style]">
								<?php foreach ( array( 'north' => __( 'North Indian', 'astro96-api' ), 'south' => __( 'South Indian', 'astro96-api' ), 'east' => __( 'East Indian', 'astro96-api' ) ) as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $s['chart_style'], $value ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="astro96-rate"><?php esc_html_e( 'Form limit per visitor', 'astro96-api' ); ?></label></th>
						<td>
							<input type="number" id="astro96-rate" min="1" max="1000" name="<?php echo esc_attr( $name ); ?>[form_per_hour]" value="<?php echo esc_attr( $s['form_per_hour'] ); ?>" /> <?php esc_html_e( 'kundli or matching results an hour', 'astro96-api' ); ?>
							<p class="description"><?php esc_html_e( 'Protects your credits from a visitor or bot submitting the forms over and over.', 'astro96-api' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="astro96-cache"><?php esc_html_e( 'Cache', 'astro96-api' ); ?></label></th>
						<td>
							<input type="number" id="astro96-cache" min="1" max="48" name="<?php echo esc_attr( $name ); ?>[cache_hours]" value="<?php echo esc_attr( $s['cache_hours'] ); ?>" /> <?php esc_html_e( 'hours', 'astro96-api' ); ?>
							<p class="description"><?php esc_html_e( 'The same panchang, horoscope or birth details are calculated once in this time and then served from cache, at no cost.', 'astro96-api' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Report branding', 'astro96-api' ); ?></th>
						<td>
							<p><label><?php esc_html_e( 'Brand name', 'astro96-api' ); ?><br><input type="text" class="regular-text" maxlength="60" name="<?php echo esc_attr( $name ); ?>[brand_name]" value="<?php echo esc_attr( $s['brand_name'] ); ?>" /></label></p>
							<p><label><?php esc_html_e( 'Accent colour', 'astro96-api' ); ?> <input type="text" maxlength="7" placeholder="#1f4fd1" name="<?php echo esc_attr( $name ); ?>[brand_accent]" value="<?php echo esc_attr( $s['brand_accent'] ); ?>" /></label></p>
							<p><label><?php esc_html_e( 'Footer note', 'astro96-api' ); ?><br><input type="text" class="regular-text" maxlength="200" name="<?php echo esc_attr( $name ); ?>[brand_footer]" value="<?php echo esc_attr( $s['brand_footer'] ); ?>" /></label></p>
							<p><label><?php esc_html_e( 'Website', 'astro96-api' ); ?><br><input type="text" class="regular-text" maxlength="200" name="<?php echo esc_attr( $name ); ?>[brand_website]" value="<?php echo esc_attr( $s['brand_website'] ); ?>" /></label></p>
							<p class="description"><?php esc_html_e( 'Printed on the PDF reports you sell with WooCommerce (the "96Astro report" tab of a product).', 'astro96-api' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<?php if ( $has_key ) : ?>
				<p><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'options-general.php?page=' . self::PAGE . '&astro96_test=1' ), 'astro96_test' ) ); ?>"><?php esc_html_e( 'Test the connection', 'astro96-api' ); ?></a></p>
			<?php endif; ?>
			<h2><?php esc_html_e( 'Shortcodes', 'astro96-api' ); ?></h2>
			<p><?php esc_html_e( 'Or add the same four as blocks in the editor (search "96Astro").', 'astro96-api' ); ?></p>
			<ul>
				<li><code>[astro96_panchang]</code> <?php esc_html_e( 'today\'s panchang for the default place; attributes: date="2026-10-19", place, lat, lon, tz', 'astro96-api' ); ?></li>
				<li><code>[astro96_horoscope sign="aries" period="daily"]</code> <?php esc_html_e( 'period: daily, weekly, monthly or yearly', 'astro96-api' ); ?></li>
				<li><code>[astro96_kundli]</code> <?php esc_html_e( 'a birth details form that shows the chart and planet positions; attribute: style="north|south|east"', 'astro96-api' ); ?></li>
				<li><code>[astro96_match]</code> <?php esc_html_e( 'a kundli matching form (Ashtakoot and Manglik)', 'astro96-api' ); ?></li>
				<li><code>[astro96_western]</code> <?php esc_html_e( 'a Western natal wheel with the Sun, Moon and rising sign', 'astro96-api' ); ?></li>
				<li><code>[astro96_numerology]</code> <?php esc_html_e( 'radical, destiny, name and Kua numbers from a name and birth details', 'astro96-api' ); ?></li>
			</ul>
		</div>
		<?php
	}
}
