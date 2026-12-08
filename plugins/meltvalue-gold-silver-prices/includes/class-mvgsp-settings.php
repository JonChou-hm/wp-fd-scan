<?php
/**
 * Settings page and stored defaults.
 *
 * @package MeltValue_Prices
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings under Settings > MeltValue Prices.
 */
final class MVGSP_Settings {

	const OPTION = 'mvgsp_settings';
	const PAGE   = 'mvgsp-settings';

	/**
	 * Metals the plugin can show, in display order.
	 *
	 * @return array<string,string> Slug => label.
	 */
	public static function metals() {
		return array(
			'gold'      => __( 'Gold', 'meltvalue-gold-silver-prices' ),
			'silver'    => __( 'Silver', 'meltvalue-gold-silver-prices' ),
			'platinum'  => __( 'Platinum', 'meltvalue-gold-silver-prices' ),
			'palladium' => __( 'Palladium', 'meltvalue-gold-silver-prices' ),
		);
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'metals'       => array( 'gold', 'silver' ),
			'unit'         => 'oz',
			'show_change'  => 1,
			'theme'        => 'light',
			'title'        => __( 'Live Gold & Silver Prices', 'meltvalue-gold-silver-prices' ),
			// Off by default: when on, visitors' browsers contact MeltValue.com (guideline 7).
			'live_updates' => 0,
			// Off until the site owner opts in (WordPress.org guideline 10).
			'show_links'   => 0,
		);
	}

	/**
	 * Saved settings merged over the defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * Hooks the admin screens.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_mvgsp_enable_links', array( __CLASS__, 'enable_links' ) );
		add_action( 'admin_notices', array( __CLASS__, 'activation_notice' ) );
	}

	/**
	 * One-time notice on the Plugins screen right after activation.
	 */
	public static function activation_notice() {
		if ( ! get_transient( 'mvgsp_activated' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}
		delete_transient( 'mvgsp_activated' );
		printf(
			'<div class="notice notice-success is-dismissible"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			esc_html__( 'MeltValue Gold & Silver Prices is ready. Add the block, the widget or the [meltvalue_prices] shortcode to show prices.', 'meltvalue-gold-silver-prices' ),
			esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ),
			esc_html__( 'Choose your defaults', 'meltvalue-gold-silver-prices' )
		);
	}

	/**
	 * Turns the credit link on from the one-click button on the settings page.
	 */
	public static function enable_links() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'meltvalue-gold-silver-prices' ) );
		}
		check_admin_referer( 'mvgsp_enable_links' );
		$s               = self::get();
		$s['show_links'] = 1;
		update_option( self::OPTION, $s );
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::PAGE . '&mvgsp_links=1' ) );
		exit;
	}

	/**
	 * Adds the settings page.
	 */
	public static function menu() {
		add_options_page(
			__( 'MeltValue Prices', 'meltvalue-gold-silver-prices' ),
			__( 'MeltValue Prices', 'meltvalue-gold-silver-prices' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'page' )
		);
	}

	/**
	 * Registers the option with its sanitizer.
	 */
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
	 * Cleans submitted settings.
	 *
	 * @param mixed $input Raw form input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$out   = self::defaults();

		$metals = isset( $input['metals'] ) && is_array( $input['metals'] ) ? array_map( 'sanitize_key', $input['metals'] ) : array();
		$metals = array_values( array_intersect( array_keys( self::metals() ), $metals ) );
		$out['metals'] = $metals ? $metals : array( 'gold' );

		$out['unit']         = isset( $input['unit'] ) && 'gram' === $input['unit'] ? 'gram' : 'oz';
		$out['theme']        = isset( $input['theme'] ) && 'dark' === $input['theme'] ? 'dark' : 'light';
		$out['title']        = isset( $input['title'] ) ? sanitize_text_field( wp_unslash( $input['title'] ) ) : '';
		$out['show_change']  = empty( $input['show_change'] ) ? 0 : 1;
		$out['live_updates'] = empty( $input['live_updates'] ) ? 0 : 1;
		$out['show_links']   = empty( $input['show_links'] ) ? 0 : 1;

		return $out;
	}

	/**
	 * Renders the settings page.
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s    = self::get();
		$name = self::OPTION;

		wp_enqueue_style( 'mvgsp-prices' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'MeltValue Gold & Silver Prices', 'meltvalue-gold-silver-prices' ); ?></h1>

			<?php if ( ! $s['show_links'] ) : ?>
				<div class="notice notice-info inline" style="padding:12px 14px">
					<p style="margin:0 0 8px"><strong><?php esc_html_e( 'Credit the free price source?', 'meltvalue-gold-silver-prices' ); ?></strong>
					<?php esc_html_e( 'MeltValue.com provides these prices at no cost. Turning on the credit adds a small "Prices from MeltValue.com" link under each price box and links each metal name to its MeltValue.com price page, where your visitors can check melt values for their own gold and silver.', 'meltvalue-gold-silver-prices' ); ?></p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0">
						<input type="hidden" name="action" value="mvgsp_enable_links" />
						<?php wp_nonce_field( 'mvgsp_enable_links' ); ?>
						<?php submit_button( __( 'Turn on the credit link', 'meltvalue-gold-silver-prices' ), 'secondary', 'submit', false ); ?>
					</form>
				</div>
			<?php endif; ?>
			<p><?php esc_html_e( 'These are the defaults for every price box on your site. A block or shortcode can override them.', 'meltvalue-gold-silver-prices' ); ?></p>

			<form method="post" action="options.php">
				<?php settings_fields( self::PAGE ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Metals', 'meltvalue-gold-silver-prices' ); ?></th>
						<td>
							<fieldset>
								<?php foreach ( self::metals() as $slug => $label ) : ?>
									<label style="margin-right:16px">
										<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[metals][]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $s['metals'], true ) ); ?> />
										<?php echo esc_html( $label ); ?>
									</label>
								<?php endforeach; ?>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="mvgsp-unit"><?php esc_html_e( 'Price unit', 'meltvalue-gold-silver-prices' ); ?></label></th>
						<td>
							<select id="mvgsp-unit" name="<?php echo esc_attr( $name ); ?>[unit]">
								<option value="oz" <?php selected( $s['unit'], 'oz' ); ?>><?php esc_html_e( 'Per troy ounce', 'meltvalue-gold-silver-prices' ); ?></option>
								<option value="gram" <?php selected( $s['unit'], 'gram' ); ?>><?php esc_html_e( 'Per gram', 'meltvalue-gold-silver-prices' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="mvgsp-title"><?php esc_html_e( 'Heading', 'meltvalue-gold-silver-prices' ); ?></label></th>
						<td><input id="mvgsp-title" type="text" class="regular-text" name="<?php echo esc_attr( $name ); ?>[title]" value="<?php echo esc_attr( $s['title'] ); ?>" />
						<p class="description"><?php esc_html_e( 'Leave blank to hide the heading.', 'meltvalue-gold-silver-prices' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="mvgsp-theme"><?php esc_html_e( 'Style', 'meltvalue-gold-silver-prices' ); ?></label></th>
						<td>
							<select id="mvgsp-theme" name="<?php echo esc_attr( $name ); ?>[theme]">
								<option value="light" <?php selected( $s['theme'], 'light' ); ?>><?php esc_html_e( 'Light', 'meltvalue-gold-silver-prices' ); ?></option>
								<option value="dark" <?php selected( $s['theme'], 'dark' ); ?>><?php esc_html_e( 'Dark', 'meltvalue-gold-silver-prices' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Options', 'meltvalue-gold-silver-prices' ); ?></th>
						<td>
							<fieldset>
								<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[show_change]" value="1" <?php checked( $s['show_change'], 1 ); ?> /> <?php esc_html_e( "Show today's price change", 'meltvalue-gold-silver-prices' ); ?></label><br />
								<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[live_updates]" value="1" <?php checked( $s['live_updates'], 1 ); ?> /> <?php esc_html_e( 'Refresh prices every minute while a visitor has the page open', 'meltvalue-gold-silver-prices' ); ?></label>
								<p class="description" style="margin:2px 0 8px 24px"><?php esc_html_e( "Each visitor's browser then requests prices from MeltValue.com, which shares their IP address with MeltValue.com. Without this, your site still refreshes prices every five minutes.", 'meltvalue-gold-silver-prices' ); ?></p>
								<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[show_links]" value="1" <?php checked( $s['show_links'], 1 ); ?> /> <?php esc_html_e( 'Link to MeltValue.com, the price source, from the price box', 'meltvalue-gold-silver-prices' ); ?></label>
							</fieldset>
							<p class="description"><?php esc_html_e( 'Prices are provided free by MeltValue.com. A credit link is appreciated and lets your visitors check melt values for their own gold and silver.', 'meltvalue-gold-silver-prices' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( 'Preview', 'meltvalue-gold-silver-prices' ); ?></h2>
			<div style="max-width:380px"><?php echo wp_kses( MVGSP_Render::render( array(), false ), MVGSP_Render::allowed_html() ); ?></div>

			<h2><?php esc_html_e( 'How to add prices', 'meltvalue-gold-silver-prices' ); ?></h2>
			<ul style="list-style:disc;padding-left:20px">
				<li><?php esc_html_e( 'Block editor: add the "Live Gold & Silver Prices" block.', 'meltvalue-gold-silver-prices' ); ?></li>
				<li><?php esc_html_e( 'Widgets: add the "MeltValue Gold & Silver Prices" widget to a sidebar or footer.', 'meltvalue-gold-silver-prices' ); ?></li>
				<li>
					<?php esc_html_e( 'Anywhere else: paste this shortcode.', 'meltvalue-gold-silver-prices' ); ?>
					<code>[meltvalue_prices]</code>
					<?php esc_html_e( 'Options:', 'meltvalue-gold-silver-prices' ); ?>
					<code>[meltvalue_prices metals="gold,silver,platinum" unit="gram" theme="dark" show_change="no" title="Metal Prices"]</code>
				</li>
			</ul>
		</div>
		<?php
	}
}
