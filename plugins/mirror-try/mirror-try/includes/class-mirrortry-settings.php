<?php
/**
 * Settings → Mirror Try: the public key and the two Try on switches, in one option.
 *
 * @package MirrorTry
 */

defined( 'ABSPATH' ) || exit;

final class Mirrortry_Settings {

	const OPTION = 'mirrortry_settings';

	/** The last connection check (connected / not_connected), apart from the form's option: its sanitizer keeps only the form's fields. */
	const STATUS_OPTION = 'mirrortry_status';

	/** The production platform (where embed.js and /v1 live). */
	const DEFAULT_API = 'https://app.mirrortry.com';

	/** A public key: mt_pub_ and letters or digits. Never the secret key. */
	public static function valid_key( $key ) {
		return is_string( $key ) && 1 === preg_match( '/^mt_pub_[A-Za-z0-9]+$/', $key );
	}

	/** The platform: MIRRORTRY_API (wp-config.php, local development) or the production one. */
	public static function api( $override ) {
		return untrailingslashit( $override ? $override : self::DEFAULT_API );
	}

	/** The stored settings, with defaults. */
	public static function get() {
		$s = get_option( self::OPTION, array() );
		return array(
			'key'           => isset( $s['key'] ) ? (string) $s['key'] : '',
			'product_pages' => isset( $s['product_pages'] ) ? (bool) $s['product_pages'] : true,
			'grids'         => isset( $s['grids'] ) ? (bool) $s['grids'] : true,
			'status'        => (string) get_option( self::STATUS_OPTION, '' ),
		);
	}

	/** register_setting's sanitize callback: a bad key is dropped, not stored. */
	public static function sanitize( $input, $old ) {
		$input = is_array( $input ) ? $input : array();
		$key   = isset( $input['key'] ) ? sanitize_text_field( $input['key'] ) : '';
		return array(
			'key'           => self::valid_key( $key ) ? $key : '',
			'product_pages' => ! empty( $input['product_pages'] ),
			'grids'         => ! empty( $input['grids'] ),
		);
	}

	public static function register() {
		add_action( 'admin_init', array( __CLASS__, 'admin_init' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'check' ), 10, 0 );
		add_action( 'add_option_' . self::OPTION, array( __CLASS__, 'check' ), 10, 0 );
	}

	public static function admin_init() {
		register_setting(
			'mirrortry',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => function ( $input ) {
					$s = Mirrortry_Settings::sanitize( $input, array() );
					if ( isset( $input['key'] ) && '' !== trim( (string) $input['key'] ) && '' === $s['key'] ) {
						add_settings_error( Mirrortry_Settings::OPTION, 'mirrortry_key', __( 'That is not a public key. It starts with mt_pub_.', 'mirror-try' ) );
					}
					return $s;
				},
			)
		);
	}

	public static function menu() {
		add_options_page( __( 'Mirror Try', 'mirror-try' ), __( 'Mirror Try', 'mirror-try' ), 'manage_options', 'mirror-try', array( __CLASS__, 'page' ) );
	}

	/** Until a key is set, every admin page says so (only to those who can set it). */
	public static function notice() {
		if ( ! current_user_can( 'manage_options' ) || '' !== self::get()['key'] ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && 'settings_page_mirror-try' === $screen->id ) {
			return;
		}
		printf(
			'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
			esc_html__( 'Mirror Try is not showing yet: it needs your public key.', 'mirror-try' ),
			esc_url( admin_url( 'options-general.php?page=mirror-try' ) ),
			esc_html__( 'Add it', 'mirror-try' )
		);
	}

	/**
	 * After a save: ask the platform whether this site may use the key (its /v1/config, from this site's origin).
	 * It cannot say why not, so one message covers all of it. A failed check never blocks the save.
	 */
	public static function check() {
		$s = get_option( self::OPTION, array() );
		if ( ! is_array( $s ) ) {
			return;
		}
		$status = '';
		if ( ! empty( $s['key'] ) ) {
			$home   = wp_parse_url( home_url() );
			$origin = $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
			$r      = wp_remote_get(
				Mirrortry_Plugin::api() . '/v1/config?key=' . rawurlencode( $s['key'] ),
				array(
					'timeout' => 5,
					'headers' => array( 'Origin' => $origin ),
				)
			);
			$body   = is_wp_error( $r ) ? null : json_decode( wp_remote_retrieve_body( $r ), true );
			$status = is_array( $body ) && ! empty( $body['active'] ) ? 'connected' : 'not_connected';
		}
		update_option( self::STATUS_OPTION, $status, false );
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s   = self::get();
		$woo = class_exists( 'WooCommerce' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Mirror Try', 'mirror-try' ); ?></h1>
			<?php if ( 'connected' === $s['status'] ) : ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'Connected.', 'mirror-try' ); ?></p></div>
			<?php elseif ( 'not_connected' === $s['status'] ) : ?>
				<div class="notice notice-error inline"><p><?php esc_html_e( 'Not connected yet: check the public key, add this site\'s domain in the Mirror Try dashboard, and check your plan.', 'mirror-try' ); ?></p></div>
			<?php endif; ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'mirrortry' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="mirrortry-key"><?php esc_html_e( 'Public key', 'mirror-try' ); ?></label></th>
						<td>
							<input id="mirrortry-key" class="regular-text code" name="<?php echo esc_attr( self::OPTION ); ?>[key]" value="<?php echo esc_attr( $s['key'] ); ?>" placeholder="mt_pub_…" autocomplete="off">
							<p class="description"><?php esc_html_e( 'From the Mirror Try dashboard. Also add this site\'s domain there, or the mirror stays hidden.', 'mirror-try' ); ?></p>
						</td>
					</tr>
					<?php if ( $woo ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Try on buttons', 'mirror-try' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[product_pages]" value="1" <?php checked( $s['product_pages'] ); ?>> <?php esc_html_e( 'On product pages', 'mirror-try' ); ?></label><br>
							<label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[grids]" value="1" <?php checked( $s['grids'] ); ?>> <?php esc_html_e( 'On shop and category pages', 'mirror-try' ); ?></label>
						</td>
					</tr>
					<?php else : ?>
						<input type="hidden" name="<?php echo esc_attr( self::OPTION ); ?>[product_pages]" value="<?php echo $s['product_pages'] ? '1' : ''; ?>">
						<input type="hidden" name="<?php echo esc_attr( self::OPTION ); ?>[grids]" value="<?php echo $s['grids'] ? '1' : ''; ?>">
					<?php endif; ?>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
