<?php
/**
 * The owner's one screen: WooCommerce → 0cean.
 *
 * @package Open_Network_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

final class Opnet_Admin {

	const PAGE   = '0cean-for-woocommerce';
	const NOTICE = 'opnet_notice_';

	public static function hooks() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_post_opnet_save', array( __CLASS__, 'save' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( OPNET_FILE ), array( __CLASS__, 'links' ) );
	}

	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( '0cean', '0cean-for-woocommerce' ),
			__( '0cean', '0cean-for-woocommerce' ),
			'manage_woocommerce',
			self::PAGE,
			array( __CLASS__, 'page' )
		);
	}

	/**
	 * @param string[] $links The plugin's links in the plugins list.
	 * @return string[]
	 */
	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::address() ) . '">' . esc_html__( 'Settings', '0cean-for-woocommerce' ) . '</a>' );
		return $links;
	}

	private static function address() {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	/**
	 * @param string $kind "success", "warning" or "error".
	 * @param string $text What to tell the owner.
	 */
	private static function notice( $kind, $text ) {
		set_transient(
			self::NOTICE . get_current_user_id(),
			array(
				'kind' => $kind,
				'text' => $text,
			),
			5 * MINUTE_IN_SECONDS
		);
	}

	/** Keep the settings; with "tell", also name the store's domain to the network. */
	public static function save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', '0cean-for-woocommerce' ) );
		}
		check_admin_referer( 'opnet_save' );

		$known      = Opnet_Settings::categories();
		$posted     = isset( $_POST['opnet_categories'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['opnet_categories'] ) ) : array();
		$categories = array();
		foreach ( $posted as $slug ) {
			if ( isset( $known[ $slug ] ) ) {
				$categories[] = $slug;
			}
		}
		$categories = array_values( array_unique( $categories ) );
		$too_many   = count( $categories ) > Opnet_Settings::MAX_CATEGORIES;
		$name       = isset( $_POST['opnet_name'] ) ? sanitize_text_field( wp_unslash( $_POST['opnet_name'] ) ) : '';
		$network    = isset( $_POST['opnet_network'] ) ? sanitize_text_field( wp_unslash( $_POST['opnet_network'] ) ) : '';
		$network    = untrailingslashit( esc_url_raw( $network, array( 'https', 'http' ) ) );
		// 0cean's own address is kept as empty, so that it stays whatever 0cean's own address is in a later version.
		if ( untrailingslashit( OPNET_NETWORK ) === $network ) {
			$network = '';
		}

		Opnet_Settings::save(
			array(
				'listed'     => ! empty( $_POST['opnet_listed'] ),
				'name'       => $name,
				'categories' => array_slice( $categories, 0, Opnet_Settings::MAX_CATEGORIES ),
				'sign'       => ! empty( $_POST['opnet_sign'] ),
				// Empty keeps 0cean's own address (Opnet_Settings::get()).
				'network'    => $network,
			)
		);

		if ( $too_many ) {
			/* translators: %d: the most kinds of product a store may choose. */
			self::notice( 'warning', sprintf( __( 'Saved. A store is asked in at most %d kinds of product, so only the first ones were kept.', '0cean-for-woocommerce' ), Opnet_Settings::MAX_CATEGORIES ) );
		} elseif ( ! empty( $_POST['opnet_tell'] ) ) {
			$settings = Opnet_Settings::get();
			self::tell( $settings['network'] );
		} else {
			self::notice( 'success', __( 'Saved.', '0cean-for-woocommerce' ) );
		}
		wp_safe_redirect( self::address() );
		exit;
	}

	/**
	 * Name the store's domain to the network, which then reads the join file. Nothing else is sent.
	 *
	 * @param string $network The network's address.
	 */
	private static function tell( $network ) {
		$res = wp_remote_post(
			$network . '/v1/stores',
			array(
				'timeout' => 40,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( array( 'domain' => Opnet_Settings::domain() ) ),
			)
		);
		if ( is_wp_error( $res ) ) {
			/* translators: %s: why the network could not be reached. */
			self::notice( 'error', sprintf( __( 'Saved, but the network could not be reached: %s', '0cean-for-woocommerce' ), $res->get_error_message() ) );
			return;
		}
		$said    = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$message = is_array( $said ) && isset( $said['message'] ) && is_string( $said['message'] ) ? sanitize_text_field( $said['message'] ) : '';
		$ok      = is_array( $said ) && ! empty( $said['ok'] );
		if ( '' === $message ) {
			/* translators: %d: an HTTP status code. */
			$message = sprintf( __( 'The network answered with status %d.', '0cean-for-woocommerce' ), (int) wp_remote_retrieve_response_code( $res ) );
		}
		/* translators: %s: what the network answered. */
		self::notice( $ok ? 'success' : 'error', sprintf( __( 'The network says: %s', '0cean-for-woocommerce' ), $message ) );
	}

	public static function page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$s      = Opnet_Settings::get();
		$stats  = Opnet_Settings::stats();
		$known  = Opnet_Settings::categories();
		$can    = Opnet_Sign::ready();
		$keys   = $s['sign'] ? Opnet_Sign::keys( true ) : null;
		$key    = $keys ? $keys['public'] : '';
		$https  = 0 === strpos( home_url(), 'https://' );
		$folder = Opnet_Join_File::folder();
		$notice = get_transient( self::NOTICE . get_current_user_id() );
		if ( $notice ) {
			delete_transient( self::NOTICE . get_current_user_id() );
		}
		$in = $s['listed'] && $s['categories'];
		?>
		<div class="wrap">
			<h1><?php esc_html_e( '0cean', '0cean-for-woocommerce' ); ?></h1>
			<p style="max-width:760px">
				<?php esc_html_e( 'AI agents ask every store that sells a kind of product, and each store answers by itself: product, price, stock and a link to buy at the store. The buyer pays you, in your store, and your store pays 0cean nothing. No place in it can be bought.', '0cean-for-woocommerce' ); ?>
			</p>

			<?php if ( is_array( $notice ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notice['kind'] ); ?> is-dismissible"><p><?php echo esc_html( $notice['text'] ); ?></p></div>
			<?php endif; ?>
			<?php if ( ! Opnet_Settings::open() ) : ?>
				<div class="notice notice-warning"><p><?php esc_html_e( 'Your store is in "coming soon" mode, so buyers cannot see it yet. Agents get no offers until the store is live.', '0cean-for-woocommerce' ); ?></p></div>
			<?php endif; ?>
			<?php if ( ! $https ) : ?>
				<div class="notice notice-warning"><p><?php esc_html_e( 'This store\'s address does not start with https. The network reads stores over https only.', '0cean-for-woocommerce' ); ?></p></div>
			<?php endif; ?>
			<?php if ( '' !== $folder ) : ?>
				<div class="notice notice-warning"><p>
					<?php
					/* translators: 1: the folder this site is in, for example "/shop". 2: the address where the network reads a store's join file. */
					echo esc_html( sprintf( __( 'This site is in a folder of its domain (%1$s). The network reads a store\'s join file only at the root of the domain, %2$s, so it cannot read this store\'s. The join file below opens for a look, but the store can join only from the root of its domain.', '0cean-for-woocommerce' ), $folder, 'https://' . Opnet_Settings::domain() . OPNET_JOIN_PATH ) );
					?>
				</p></div>
			<?php endif; ?>

			<table class="widefat striped" style="max-width:760px;margin:16px 0">
				<tbody>
					<tr>
						<th scope="row" style="width:220px"><?php esc_html_e( 'This store', '0cean-for-woocommerce' ); ?></th>
						<td>
							<?php
							if ( ! $s['listed'] ) {
								esc_html_e( 'Out of the network: no agent is sent here.', '0cean-for-woocommerce' );
							} elseif ( ! $s['categories'] ) {
								esc_html_e( 'Not set up yet: choose what the store sells.', '0cean-for-woocommerce' );
							} elseif ( ! Opnet_Settings::open() ) {
								esc_html_e( 'Set up, and waiting for the store to go live.', '0cean-for-woocommerce' );
							} else {
								esc_html_e( 'Ready to answer agents.', '0cean-for-woocommerce' );
							}
							?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Join file', '0cean-for-woocommerce' ); ?></th>
						<td><a href="<?php echo esc_url( Opnet_Join_File::address() ); ?>" target="_blank" rel="noopener"><code><?php echo esc_html( Opnet_Join_File::address() ); ?></code></a></td>
					</tr>
					<?php if ( $in ) : ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Answering address', '0cean-for-woocommerce' ); ?></th>
							<td><code><?php echo esc_html( Opnet_Settings::endpoint() ); ?></code></td>
						</tr>
					<?php endif; ?>
					<?php if ( '' !== $key ) : ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Public key', '0cean-for-woocommerce' ); ?></th>
							<td><code><?php echo esc_html( $key ); ?></code></td>
						</tr>
					<?php endif; ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Requests answered', '0cean-for-woocommerce' ); ?></th>
						<td>
							<?php
							echo esc_html( number_format_i18n( $stats['asked'] ) );
							if ( $stats['last'] ) {
								/* translators: %s: how long ago, for example "5 minutes". */
								echo ' · ' . esc_html( sprintf( __( 'last one %s ago', '0cean-for-woocommerce' ), human_time_diff( $stats['last'] ) ) );
							}
							?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Receipts signed', '0cean-for-woocommerce' ); ?></th>
						<td><?php echo esc_html( number_format_i18n( $stats['receipts'] ) ); ?></td>
					</tr>
				</tbody>
			</table>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="opnet_save">
				<?php wp_nonce_field( 'opnet_save' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'In the network', '0cean-for-woocommerce' ); ?></th>
						<td>
							<label><input type="checkbox" name="opnet_listed" value="1" <?php checked( $s['listed'] ); ?>> <?php esc_html_e( 'Let AI agents ask this store', '0cean-for-woocommerce' ); ?></label>
							<p class="description"><?php esc_html_e( 'Untick to leave. Then tell the network, and no agent is sent here until you tick it again.', '0cean-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="opnet_name"><?php esc_html_e( 'Store name', '0cean-for-woocommerce' ); ?></label></th>
						<td>
							<input type="text" class="regular-text" id="opnet_name" name="opnet_name" value="<?php echo esc_attr( $s['name'] ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" maxlength="80">
							<p class="description"><?php esc_html_e( 'As agents will see it. Empty means the site\'s title.', '0cean-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'What the store sells', '0cean-for-woocommerce' ); ?></th>
						<td>
							<fieldset style="columns:3 180px;max-width:760px">
								<?php foreach ( $known as $slug => $title ) : ?>
									<label style="display:block;margin:0 0 6px"><input type="checkbox" name="opnet_categories[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $s['categories'], true ) ); ?>> <?php echo esc_html( $title ); ?></label>
								<?php endforeach; ?>
							</fieldset>
							<p class="description">
								<?php
								/* translators: %d: the most kinds of product a store may choose. */
								echo esc_html( sprintf( __( 'Choose one to %d. Agents\' requests for these kinds of product are sent to your store.', '0cean-for-woocommerce' ), Opnet_Settings::MAX_CATEGORIES ) );
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Signed offers', '0cean-for-woocommerce' ); ?></th>
						<td>
							<label><input type="checkbox" name="opnet_sign" value="1" <?php checked( $s['sign'] && $can ); ?> <?php disabled( ! $can ); ?>> <?php esc_html_e( 'Sign my offers and my receipts', '0cean-for-woocommerce' ); ?></label>
							<p class="description">
								<?php
								if ( $can ) {
									esc_html_e( 'An agent then holds your own signed word on the price for 30 minutes, and a paid order can become a signed deal that counts for your store. The private key stays on this site.', '0cean-for-woocommerce' );
								} else {
									esc_html_e( 'This server cannot sign (PHP has no sodium). Your offers are still sent, and the network signs what your store answered, as a witness.', '0cean-for-woocommerce' );
								}
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="opnet_network"><?php esc_html_e( 'The network\'s address', '0cean-for-woocommerce' ); ?></label></th>
						<td>
							<input type="url" class="regular-text code" id="opnet_network" name="opnet_network" value="<?php echo esc_attr( Opnet_Settings::network_given() ); ?>" placeholder="<?php echo esc_attr( OPNET_NETWORK ); ?>">
							<p class="description">
								<?php
								esc_html_e( 'Where "Save and tell the network" sends your store\'s domain. Only the domain is sent; the network then reads your join file.', '0cean-for-woocommerce' );
								echo ' ';
								/* translators: %s: 0cean's own address, https://get0cean.com. */
								echo esc_html( sprintf( __( 'Left empty, it is 0cean\'s own address, %s.', '0cean-for-woocommerce' ), OPNET_NETWORK ) );
								?>
							</p>
						</td>
					</tr>
				</table>
				<p class="submit">
					<button type="submit" class="button button-primary" name="opnet_tell" value="1"><?php esc_html_e( 'Save and tell the network', '0cean-for-woocommerce' ); ?></button>
					<button type="submit" class="button"><?php esc_html_e( 'Save only', '0cean-for-woocommerce' ); ?></button>
				</p>
			</form>
		</div>
		<?php
	}
}
