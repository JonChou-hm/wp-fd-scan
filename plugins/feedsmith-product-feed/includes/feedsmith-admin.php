<?php
/**
 * Admin page: WooCommerce > Feedsmith.
 *
 * @package Feedsmith_Product_Feed
 */

defined( 'ABSPATH' ) || exit;

/**
 * Add the page under WooCommerce.
 */
function feedsmith_admin_menu() {
	$hook = add_submenu_page(
		'woocommerce',
		__( 'Feedsmith Product Feed', 'feedsmith-product-feed' ),
		__( 'Feedsmith', 'feedsmith-product-feed' ),
		'manage_woocommerce',
		'feedsmith-product-feed',
		'feedsmith_admin_page'
	);
	if ( $hook ) {
		add_action( 'admin_print_scripts-' . $hook, 'feedsmith_admin_script' );
	}
}
add_action( 'admin_menu', 'feedsmith_admin_menu', 60 );

/**
 * Copy-button script, on this page only.
 */
function feedsmith_admin_script() {
	wp_enqueue_script( 'feedsmith-admin', plugins_url( 'assets/admin.js', __DIR__ ), array(), FEEDSMITH_VERSION, true );
}

/**
 * Read-only field with a copy button.
 *
 * @param string $id    Element ID.
 * @param string $value Value to show.
 */
function feedsmith_copy_field( $id, $value ) {
	?>
	<input type="text" readonly class="regular-text code" style="width: 100%; max-width: 46em;" id="<?php echo esc_attr( $id ); ?>" value="<?php echo esc_attr( $value ); ?>" />
	<button type="button" class="button feedsmith-copy" data-target="<?php echo esc_attr( $id ); ?>" data-copied="<?php esc_attr_e( 'Copied', 'feedsmith-product-feed' ); ?>">
		<?php esc_html_e( 'Copy', 'feedsmith-product-feed' ); ?>
	</button>
	<?php
}

/**
 * Render the page and handle the "generate key" form.
 */
function feedsmith_admin_page() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'You do not have permission to view this page.', 'feedsmith-product-feed' ) );
	}

	$new_key   = '';
	$submitted = isset( $_POST['feedsmith_generate_key'] );
	if ( $submitted ) {
		check_admin_referer( 'feedsmith_generate_key' );
		$new_key = feedsmith_generate_key();
	}
	$has_key = '' !== feedsmith_key_hash();

	$saved = isset( $_POST['feedsmith_save_settings'] );
	if ( $saved ) {
		check_admin_referer( 'feedsmith_save_settings' );
		$meta_keys = isset( $_POST['feedsmith_meta_keys'] ) && is_string( $_POST['feedsmith_meta_keys'] ) ? sanitize_textarea_field( wp_unslash( $_POST['feedsmith_meta_keys'] ) ) : '';
		update_option(
			FEEDSMITH_SETTINGS_OPTION,
			array(
				'cost'      => isset( $_POST['feedsmith_cost'] ),
				'sales'     => isset( $_POST['feedsmith_sales'] ),
				'meta_keys' => feedsmith_sanitize_meta_keys( $meta_keys ),
			),
			false
		);
	}
	$settings = feedsmith_settings();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Feedsmith Product Feed', 'feedsmith-product-feed' ); ?></h1>

		<?php if ( '' !== $new_key ) : ?>
			<div class="notice notice-success inline">
				<p><strong><?php esc_html_e( 'Your new connection key. Copy it now: it will not be shown again.', 'feedsmith-product-feed' ); ?></strong></p>
				<p><?php feedsmith_copy_field( 'feedsmith-key', $new_key ); ?></p>
				<p><?php esc_html_e( 'Any earlier key has stopped working.', 'feedsmith-product-feed' ); ?></p>
			</div>
		<?php elseif ( $submitted ) : ?>
			<div class="notice notice-error inline">
				<p><?php esc_html_e( 'A key could not be generated on this server. No changes were made.', 'feedsmith-product-feed' ); ?></p>
			</div>
		<?php endif; ?>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="feedsmith-url"><?php esc_html_e( 'Feed URL', 'feedsmith-product-feed' ); ?></label></th>
				<td><?php feedsmith_copy_field( 'feedsmith-url', esc_url_raw( rest_url( 'feedsmith/v1/products' ) ) ); ?></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Connection key', 'feedsmith-product-feed' ); ?></th>
				<td>
					<p>
						<?php
						if ( $has_key ) {
							esc_html_e( 'A key exists. Only a hash of it is stored, so it cannot be shown again.', 'feedsmith-product-feed' );
						} else {
							esc_html_e( 'No key yet. The feed is closed until you generate one.', 'feedsmith-product-feed' );
						}
						?>
					</p>
					<form method="post">
						<?php wp_nonce_field( 'feedsmith_generate_key' ); ?>
						<p>
							<button type="submit" name="feedsmith_generate_key" value="1" class="<?php echo esc_attr( $has_key ? 'button' : 'button button-primary' ); ?>">
								<?php
								if ( $has_key ) {
									esc_html_e( 'Generate new key', 'feedsmith-product-feed' );
								} else {
									esc_html_e( 'Generate key', 'feedsmith-product-feed' );
								}
								?>
							</button>
						</p>
						<?php if ( $has_key ) : ?>
							<p class="description"><?php esc_html_e( 'Generating a new key disconnects Feedsmith until you paste the new key there.', 'feedsmith-product-feed' ); ?></p>
						<?php endif; ?>
					</form>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Optional data', 'feedsmith-product-feed' ); ?></h2>
		<?php if ( $saved ) : ?>
			<div class="notice notice-success inline"><p><?php esc_html_e( 'Settings saved.', 'feedsmith-product-feed' ); ?></p></div>
		<?php endif; ?>
		<p><?php esc_html_e( 'The feed always includes custom fields whose name does not start with an underscore. Everything below is off until you turn it on.', 'feedsmith-product-feed' ); ?></p>
		<form method="post">
			<?php wp_nonce_field( 'feedsmith_save_settings' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Cost of goods', 'feedsmith-product-feed' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="feedsmith_cost" value="1" <?php checked( $settings['cost'] ); ?> />
							<?php esc_html_e( 'Include cost of goods', 'feedsmith-product-feed' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Your unit costs are commercially sensitive. Turn this on only if you want rules based on margin.', 'feedsmith-product-feed' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Sales count', 'feedsmith-product-feed' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="feedsmith_sales" value="1" <?php checked( $settings['sales'] ); ?> />
							<?php esc_html_e( 'Include sales count', 'feedsmith-product-feed' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'The lifetime number sold that WooCommerce keeps on each product. Orders are never read.', 'feedsmith-product-feed' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="feedsmith-meta-keys"><?php esc_html_e( 'Extra custom fields', 'feedsmith-product-feed' ); ?></label></th>
					<td>
						<textarea id="feedsmith-meta-keys" name="feedsmith_meta_keys" rows="6" class="large-text code"><?php echo esc_textarea( implode( "\n", $settings['meta_keys'] ) ); ?></textarea>
						<p class="description"><?php esc_html_e( 'One field name per line, up to 50. Use this for private fields (names that start with an underscore), such as a supplier code. Names that look like passwords, tokens, licences or payment details are always left out.', 'feedsmith-product-feed' ); ?></p>
					</td>
				</tr>
			</table>
			<p><button type="submit" name="feedsmith_save_settings" value="1" class="button button-primary"><?php esc_html_e( 'Save settings', 'feedsmith-product-feed' ); ?></button></p>
		</form>

		<h2><?php esc_html_e( 'How to connect', 'feedsmith-product-feed' ); ?></h2>
		<ol>
			<li><?php esc_html_e( 'Generate a key and copy it.', 'feedsmith-product-feed' ); ?></li>
			<li><?php esc_html_e( 'In Feedsmith, add a shop and choose WooCommerce as the source.', 'feedsmith-product-feed' ); ?></li>
			<li><?php esc_html_e( 'Paste the feed URL and the key.', 'feedsmith-product-feed' ); ?></li>
		</ol>
		<p class="description"><?php esc_html_e( 'The feed is read-only. It lists published, catalogue-visible products and never changes your store.', 'feedsmith-product-feed' ); ?></p>
	</div>
	<?php
}
