<?php
/**
 * Settings screen.
 *
 * @package DisputeCraft
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles plugin options and the admin settings page.
 */
class DisputeCraft_Settings {

	const OPTION = 'disputecraft_settings';

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Default option values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'equifax'      => "Equifax Information Services LLC\nP.O. Box 740256\nAtlanta, GA 30374",
			'experian'     => "Experian\nP.O. Box 4500\nAllen, TX 75013",
			'transunion'   => "TransUnion Consumer Solutions\nP.O. Box 2000\nChester, PA 19016",
			'accent'       => '#1f4fd1',
			'default_lang' => 'en',
			'disclaimer'   => __( 'This tool creates letter templates for your own use. It is not legal advice. Review every letter before you mail it.', 'disputecraft' ),
			'credit_link'  => 0,
		);
	}

	/**
	 * Current options merged with defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::defaults() );
	}

	/**
	 * Store defaults on activation without overwriting.
	 */
	public static function activate() {
		if ( false === get_option( self::OPTION ) ) {
			add_option( self::OPTION, self::defaults() );
		}
	}

	/**
	 * Register the settings page.
	 */
	public static function menu() {
		add_options_page(
			__( 'DisputeCraft', 'disputecraft' ),
			__( 'DisputeCraft', 'disputecraft' ),
			'manage_options',
			'disputecraft',
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Register the option with sanitization.
	 */
	public static function register() {
		register_setting(
			'disputecraft',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Sanitize submitted options.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$defaults = self::defaults();
		$input    = is_array( $input ) ? $input : array();
		$input    = array_map(
			function ( $v ) {
				return is_scalar( $v ) ? preg_replace( array( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '/<!--.*?-->/s', '/<\/?[a-zA-Z][a-zA-Z0-9:-]*(?:\s[^<>]*)?\/?>/', '/</' ), array( '', '', '', '&lt;' ), wp_check_invalid_utf8( (string) $v, true ) ) : '';
			},
			$input
		);
		$out      = array();

		foreach ( array( 'equifax', 'experian', 'transunion' ) as $bureau ) {
			$value          = isset( $input[ $bureau ] ) ? sanitize_textarea_field( wp_unslash( $input[ $bureau ] ) ) : '';
			$out[ $bureau ] = '' === trim( $value ) ? $defaults[ $bureau ] : $value;
		}

		$accent        = isset( $input['accent'] ) ? sanitize_hex_color( $input['accent'] ) : '';
		$out['accent'] = $accent ? $accent : $defaults['accent'];

		$lang                = isset( $input['default_lang'] ) ? sanitize_key( $input['default_lang'] ) : 'en';
		$out['default_lang'] = in_array( $lang, array( 'en', 'es' ), true ) ? $lang : 'en';

		$out['disclaimer']  = isset( $input['disclaimer'] ) ? sanitize_textarea_field( wp_unslash( $input['disclaimer'] ) ) : '';
		$out['credit_link'] = empty( $input['credit_link'] ) ? 0 : 1;

		return $out;
	}

	/**
	 * Output the settings page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$o    = self::get();
		$name = self::OPTION;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'DisputeCraft Settings', 'disputecraft' ); ?></h1>
			<p>
				<?php
				printf(
					/* translators: %s: shortcode */
					esc_html__( 'Add the generator to any page with the DisputeCraft block or the shortcode %s.', 'disputecraft' ),
					'<code>[disputecraft]</code>'
				);
				?>
			</p>
			<form method="post" action="options.php">
				<?php settings_fields( 'disputecraft' ); ?>
				<table class="form-table" role="presentation">
					<?php
					$bureaus = array(
						'equifax'    => __( 'Equifax mailing address', 'disputecraft' ),
						'experian'   => __( 'Experian mailing address', 'disputecraft' ),
						'transunion' => __( 'TransUnion mailing address', 'disputecraft' ),
					);
					foreach ( $bureaus as $key => $label ) :
						?>
						<tr>
							<th scope="row"><label for="dc-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
							<td>
								<textarea id="dc-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $name . '[' . $key . ']' ); ?>" rows="3" cols="40"><?php echo esc_textarea( $o[ $key ] ); ?></textarea>
								<p class="description"><?php esc_html_e( 'Confirm the current dispute address on the bureau website before publishing.', 'disputecraft' ); ?></p>
							</td>
						</tr>
					<?php endforeach; ?>
					<tr>
						<th scope="row"><label for="dc-accent"><?php esc_html_e( 'Accent color', 'disputecraft' ); ?></label></th>
						<td><input type="text" id="dc-accent" name="<?php echo esc_attr( $name . '[accent]' ); ?>" value="<?php echo esc_attr( $o['accent'] ); ?>" class="regular-text" placeholder="#1f4fd1"></td>
					</tr>
					<tr>
						<th scope="row"><label for="dc-lang"><?php esc_html_e( 'Default letter language', 'disputecraft' ); ?></label></th>
						<td>
							<select id="dc-lang" name="<?php echo esc_attr( $name . '[default_lang]' ); ?>">
								<option value="en" <?php selected( $o['default_lang'], 'en' ); ?>><?php esc_html_e( 'English', 'disputecraft' ); ?></option>
								<option value="es" <?php selected( $o['default_lang'], 'es' ); ?>><?php esc_html_e( 'Spanish', 'disputecraft' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="dc-disclaimer"><?php esc_html_e( 'Disclaimer', 'disputecraft' ); ?></label></th>
						<td><textarea id="dc-disclaimer" name="<?php echo esc_attr( $name . '[disclaimer]' ); ?>" rows="3" cols="60"><?php echo esc_textarea( $o['disclaimer'] ); ?></textarea></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Credit link', 'disputecraft' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $name . '[credit_link]' ); ?>" value="1" <?php checked( $o['credit_link'], 1 ); ?>> <?php esc_html_e( 'Show a small "Powered by DisputeCraft" link under the generator (optional).', 'disputecraft' ); ?></label></td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
			<?php self::pro_box(); ?>
		</div>
		<?php
	}
	/**
	 * Small "Pro" box on the settings page (hidden when Pro is active).
	 */
	public static function pro_box() {
		if ( class_exists( 'DisputeCraft_Pro' ) ) {
			return;
		}
		?>
		<div style="max-width:720px;margin:24px 0;padding:16px 20px;border-radius:12px;background:#f6f7fb;border:1px solid #dcdcde">
			<h2 style="margin-top:0"><?php esc_html_e( 'DisputeCraft Pro', 'disputecraft' ); ?></h2>
			<ul style="list-style:disc;margin-left:20px">
					<li><?php esc_html_e( '10 more letter types (609, debt validation, goodwill, pay-for-delete…)', 'disputecraft' ); ?></li>
					<li><?php esc_html_e( 'Real PDF letters', 'disputecraft' ); ?></li>
					<li><?php esc_html_e( '"Email me my letters" lead capture + CSV + webhook', 'disputecraft' ); ?></li>
					<li><?php esc_html_e( 'App promo box', 'disputecraft' ); ?></li>
			</ul>
			<p><a class="button button-primary" href="https://md5to.com/plugins/disputecraft/?utm_source=plugin&amp;utm_medium=settings" target="_blank" rel="noopener"><?php esc_html_e( 'See Pro features', 'disputecraft' ); ?></a></p>
		</div>
		<?php
	}
}
