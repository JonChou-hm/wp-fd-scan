<?php
/**
 * Site-wide look of the FAQ: one of the styles plus optional colours and sizes,
 * passed to the stylesheet as CSS custom properties.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OliForge_FAQ_Appearance {

	const OPTION = 'oliforge_faq_appearance';
	const GROUP  = 'oliforge_faq_appearance_group';
	const PAGE   = 'oliforge-faq-appearance';

	/** Colour settings: key => CSS custom property. */
	const COLORS = array(
		'accent'     => '--oliforge-faq-accent',
		'text'       => '--oliforge-faq-text',
		'background' => '--oliforge-faq-bg',
		'border'     => '--oliforge-faq-border',
	);

	/** Size settings in pixels: key => array( CSS custom property, maximum ). */
	const SIZES = array(
		'radius' => array( '--oliforge-faq-radius', 40 ),
		'gap'    => array( '--oliforge-faq-gap', 60 ),
	);

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
	}

	/** @return string[] Style slug => label. */
	public static function looks() {
		return array(
			'cards' => __( 'Cards', 'oliforge-faq' ),
			'lines' => __( 'Lines', 'oliforge-faq' ),
			'plain' => __( 'Plain', 'oliforge-faq' ),
		);
	}

	/** @return string[] Icon slug => label. */
	public static function icons() {
		return array(
			'plus'    => __( 'Plus / minus', 'oliforge-faq' ),
			'chevron' => __( 'Chevron (down / up)', 'oliforge-faq' ),
		);
	}

	public static function defaults() {
		return array( 'look' => 'cards', 'icon' => 'plus' ) + array_fill_keys( array_merge( array_keys( self::COLORS ), array_keys( self::SIZES ) ), '' );
	}

	/**
	 * Saves the settings once. Sites that already had FAQs (versions before 0.3.0) keep their
	 * white cards with a grey border; new sites start with the colours of the theme.
	 */
	public static function maybe_install() {
		if ( false !== get_option( self::OPTION ) ) {
			return;
		}
		$settings = self::defaults();
		$existing = get_posts(
			array(
				'post_type'      => OliForge_FAQ_Plugin::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		if ( $existing ) {
			$settings['background'] = '#ffffff';
			$settings['border']     = '#dcdcde';
		}
		add_option( self::OPTION, $settings );
	}

	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$clean = self::defaults();
		if ( isset( $input['look'] ) && array_key_exists( $input['look'], self::looks() ) ) {
			$clean['look'] = $input['look'];
		}
		if ( isset( $input['icon'] ) && array_key_exists( $input['icon'], self::icons() ) ) {
			$clean['icon'] = $input['icon'];
		}
		foreach ( array_keys( self::COLORS ) as $key ) {
			$color         = isset( $input[ $key ] ) && is_string( $input[ $key ] ) ? sanitize_hex_color( trim( $input[ $key ] ) ) : '';
			$clean[ $key ] = $color ? $color : '';
		}
		foreach ( self::SIZES as $key => $size ) {
			$value         = isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? trim( (string) $input[ $key ] ) : '';
			$clean[ $key ] = is_numeric( $value ) ? (string) max( 0, min( $size[1], (int) $value ) ) : '';
		}
		return $clean;
	}

	public static function get() {
		return self::sanitize( get_option( self::OPTION, array() ) );
	}

	/**
	 * CSS for the saved settings. :where() has no specificity, so any rule of the theme or
	 * of the site's own CSS overrides it.
	 */
	public static function inline_css() {
		$settings = self::get();
		$css      = '';
		foreach ( self::COLORS as $key => $property ) {
			if ( '' !== $settings[ $key ] ) {
				$css .= $property . ':' . $settings[ $key ] . ';';
			}
		}
		foreach ( self::SIZES as $key => $size ) {
			if ( '' !== $settings[ $key ] ) {
				$css .= $size[0] . ':' . (int) $settings[ $key ] . 'px;';
			}
		}
		return $css ? ':where(.oliforge-faq){' . $css . '}' : '';
	}

	/* ---------- Admin ---------- */

	public function menu() {
		add_submenu_page(
			'edit.php?post_type=' . OliForge_FAQ_Plugin::POST_TYPE,
			__( 'Appearance', 'oliforge-faq' ),
			__( 'Appearance', 'oliforge-faq' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render_page' )
		);
	}

	public function register_setting() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
			)
		);
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings     = self::get();
		$descriptions = array(
			'cards' => __( 'Each question in its own box.', 'oliforge-faq' ),
			'lines' => __( 'Questions separated by thin lines.', 'oliforge-faq' ),
			'plain' => __( 'No decoration: the theme and the browser decide.', 'oliforge-faq' ),
		);
		$colors       = array(
			'accent'     => __( 'Accent color', 'oliforge-faq' ),
			'text'       => __( 'Text color', 'oliforge-faq' ),
			'background' => __( 'Background', 'oliforge-faq' ),
			'border'     => __( 'Border and lines', 'oliforge-faq' ),
		);
		$sizes        = array(
			'radius' => __( 'Corner radius (cards)', 'oliforge-faq' ),
			'gap'    => __( 'Space between questions', 'oliforge-faq' ),
		);
		?>
		<div class="wrap oliforge-faq-appearance"><hr class="wp-header-end">
			<?php settings_errors(); ?>
			<div class="oliforge-faq-appearance__banner">
				<span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
				<p>
					<strong><?php esc_html_e( 'These are the defaults for the whole site.', 'oliforge-faq' ); ?></strong>
					<?php esc_html_e( 'Individual settings for a single FAQ can be set right in the editor: in the block settings, in the Elementor widget (Content and Style tabs) or in the shortcode. They override the settings on this page.', 'oliforge-faq' ); ?>
				</p>
			</div>
			<div class="oliforge-faq-appearance__grid">
				<form class="oliforge-card" method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
					<?php settings_fields( self::GROUP ); ?>
					<h2><?php esc_html_e( 'Style', 'oliforge-faq' ); ?></h2>
					<fieldset class="oliforge-faq-looks">
						<legend class="screen-reader-text"><?php esc_html_e( 'Style', 'oliforge-faq' ); ?></legend>
						<?php foreach ( self::looks() as $slug => $label ) : ?>
							<label>
								<input type="radio" name="<?php echo esc_attr( self::OPTION ); ?>[look]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( $settings['look'], $slug ); ?>>
								<span><strong><?php echo esc_html( $label ); ?></strong> <span class="description"><?php echo esc_html( $descriptions[ $slug ] ); ?></span></span>
							</label>
						<?php endforeach; ?>
					</fieldset>

					<h2><?php esc_html_e( 'Icon', 'oliforge-faq' ); ?></h2>
					<fieldset class="oliforge-faq-looks oliforge-faq-icons">
						<legend class="screen-reader-text"><?php esc_html_e( 'Icon', 'oliforge-faq' ); ?></legend>
						<?php foreach ( self::icons() as $slug => $label ) : ?>
							<label>
								<input type="radio" name="<?php echo esc_attr( self::OPTION ); ?>[icon]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( $settings['icon'], $slug ); ?>>
								<span><strong><?php echo esc_html( $label ); ?></strong></span>
							</label>
						<?php endforeach; ?>
					</fieldset>

					<h2><?php esc_html_e( 'Colors and sizes', 'oliforge-faq' ); ?></h2>
					<p class="oliforge-lede"><?php esc_html_e( 'Leave a field empty to use the theme.', 'oliforge-faq' ); ?></p>
					<table class="form-table" role="presentation">
						<?php foreach ( $colors as $key => $label ) : ?>
							<tr>
								<th scope="row"><label for="oliforge-faq-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
								<td><input type="text" class="oliforge-faq-color" id="oliforge-faq-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( self::OPTION . '[' . $key . ']' ); ?>" value="<?php echo esc_attr( $settings[ $key ] ); ?>" data-property="<?php echo esc_attr( self::COLORS[ $key ] ); ?>"></td>
							</tr>
						<?php endforeach; ?>
						<?php foreach ( $sizes as $key => $label ) : ?>
							<tr>
								<th scope="row"><label for="oliforge-faq-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
								<td><input type="number" class="small-text oliforge-faq-size" id="oliforge-faq-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( self::OPTION . '[' . $key . ']' ); ?>" value="<?php echo esc_attr( $settings[ $key ] ); ?>" min="0" max="<?php echo (int) self::SIZES[ $key ][1]; ?>" step="1" data-property="<?php echo esc_attr( self::SIZES[ $key ][0] ); ?>"> px</td>
							</tr>
						<?php endforeach; ?>
					</table>
					<p class="submit">
						<?php submit_button( __( 'Save changes', 'oliforge-faq' ), 'primary', 'submit', false ); ?>
						<button type="button" class="button oliforge-faq-secondary" id="oliforge-faq-reset"><?php esc_html_e( 'Clear colors and sizes', 'oliforge-faq' ); ?></button>
					</p>
				</form>

				<div class="oliforge-faq-appearance__side">
					<div class="oliforge-card">
						<div class="oliforge-faq-preview-head">
							<h2><?php esc_html_e( 'Preview', 'oliforge-faq' ); ?></h2>
							<span role="group" aria-label="<?php esc_attr_e( 'Preview background', 'oliforge-faq' ); ?>">
								<button type="button" class="button oliforge-faq-scheme" data-scheme="light" aria-pressed="true"><?php esc_html_e( 'Light page', 'oliforge-faq' ); ?></button>
								<button type="button" class="button oliforge-faq-scheme" data-scheme="dark" aria-pressed="false"><?php esc_html_e( 'Dark page', 'oliforge-faq' ); ?></button>
							</span>
						</div>
						<div class="oliforge-faq-stage" data-scheme="light">
							<div class="oliforge-faq oliforge-faq--<?php echo esc_attr( $settings['look'] ); ?> oliforge-faq--icon-<?php echo esc_attr( $settings['icon'] ); ?>" id="oliforge-faq-preview">
								<details class="oliforge-faq__item" open>
									<summary class="oliforge-faq__question"><?php esc_html_e( 'How long does delivery take?', 'oliforge-faq' ); ?></summary>
									<div class="oliforge-faq__answer"><p><?php esc_html_e( 'Usually two working days.', 'oliforge-faq' ); ?></p></div>
								</details>
								<details class="oliforge-faq__item">
									<summary class="oliforge-faq__question"><?php esc_html_e( 'Can I return an item?', 'oliforge-faq' ); ?></summary>
									<div class="oliforge-faq__answer"><p><?php esc_html_e( 'Yes, within 14 days.', 'oliforge-faq' ); ?></p></div>
								</details>
							</div>
						</div>
						<p class="description"><?php esc_html_e( 'On your site the fonts and link colors come from the theme.', 'oliforge-faq' ); ?></p>
					</div>

					<div class="oliforge-card">
						<h2><?php esc_html_e( 'One FAQ with its own style', 'oliforge-faq' ); ?></h2>
						<p><?php esc_html_e( 'Shortcode:', 'oliforge-faq' ); ?> <code>[oliforge_faq id="123" style="lines" icon="chevron"]</code></p>
						<p><?php esc_html_e( 'The block and the Elementor widget have the same choice in their settings.', 'oliforge-faq' ); ?></p>
						<h2><?php esc_html_e( 'Own CSS', 'oliforge-faq' ); ?></h2>
						<pre class="oliforge-faq-code">.oliforge-faq {
<?php echo esc_html( '    ' . implode( ": …;\n    ", array_merge( array_values( self::COLORS ), array_column( self::SIZES, 0 ) ) ) . ': …;' ); ?>

}</pre>
					</div>
				</div>
			</div>
		</div>
		<?php
	}
}
