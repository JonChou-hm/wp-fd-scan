<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', [ 'CCODR_UI', 'add_admin_menu' ] );

class CCODR_UI {

	public static function init() {
		add_action( 'admin_menu', [ __CLASS__, 'add_admin_menu' ] );
		add_action( 'admin_post_ccodr_save_settings', [ __CLASS__, 'save_settings' ] );
	}

	public static function add_admin_menu() {
		add_menu_page(
			__( 'Controlled COD', 'controlled-cod-restriction' ),
			__( 'Controlled COD', 'controlled-cod-restriction' ),
			'manage_options',
			'controlled-cod',
			[ __CLASS__, 'render_admin_page' ],
			'dashicons-cart',
			56
		);

	}
	public static function render_admin_page() {
		?>
		<div class="wrap ccodr-admin-wrap">
			<?php 
				self::render_header(); 
				self::render_body();
				self::render_footer();?>
		</div>
		<?php
	}

	private static function render_header() {

		$is_pro    = function_exists( 'ccodr_fs' ) && ccodr_fs()->can_use_premium_code();
		$plan_name = $is_pro ? __( 'Pro', 'controlled-cod-restriction' ) : __( 'Free', 'controlled-cod-restriction' );
		?>
		<div class="ccodr-admin-wrapper">
			<h1><!-- For admin notices --></h1>
			<header class="ccodr-admin-header">
				<div class="ccodr-header-left">
					<span class="ccodr-plan-label"><?php esc_html_e( 'Current Plan:', 'controlled-cod-restriction' ); ?></span>
					<strong class="ccodr-plan-value"><?php echo esc_html( $plan_name ); ?></strong>
				</div>

				<div class="ccodr-header-center">
					<img src="<?php echo esc_url( CCODR_URL . 'admin/img/ccodr-plugin-icon.png' ); ?>" alt="<?php esc_attr_e( 'Controlled COD', 'controlled-cod-restriction' ); ?>" class="ccodr-header-icon">
					<h2 class="ccodr-header-title"><?php esc_html_e( 'Controlled COD Restriction', 'controlled-cod-restriction' ); ?></h2>
				</div>

				<div class="ccodr-header-right">
						<a href="<?php echo esc_url( ccodr_fs()->get_upgrade_url() ); ?>" class="ccodr-upgrade-btn">
							<?php esc_html_e( 'Become Master 🔓', 'controlled-cod-restriction' ); ?>
						</a>
				</div>
			</header>
		</div>
		<?php
	}

	private static function render_body() {

		$defaults = [
			'max_cod_total'      => '',
			'allowed_categories' => [],
			'cod_tax_enabled'    => '',
			'tax_type'           => 'percentage',
			'tax_amount'         => '',
			'auto_block'         => '',
		];

		$settings   = (array) get_option( 'ccodr_settings', $defaults );
		$settings   = wp_parse_args( $settings, $defaults );
		$wc_settings = get_option( 'woocommerce_controlled_cod_settings', [] );
		$is_enabled  = isset( $wc_settings['enabled'] ) && $wc_settings['enabled'] === 'yes';


		$is_pro     = function_exists( 'ccodr_fs' ) && ccodr_fs()->can_use_premium_code();

		$shortcode = '[controlled_cod_categories_grid]';

		$args = [
			'taxonomy'   => 'product_cat',
			'orderby'    => 'name',
			'order'      => 'ASC',
			'hide_empty' => false,
		];

		$categories     = get_terms( $args );
		$category_array = [];

		if ( ! is_wp_error( $categories ) && ! empty( $categories ) ) {
			foreach ( $categories as $category ) {
				$category_array[] = [
					'name' => $category->name,
					'slug' => $category->slug,
				];
			}
		}

		$gateway_settings_url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=controlled_cod' );
		?>
		<div class="ccodr-status-bar <?php echo $is_enabled ? 'enabled' : 'disabled'; ?>">
			<span>
				<?php
				if ( $is_enabled ) {
					/* translators: shown when gateway is enabled */
					printf( esc_html__( 'Controlled COD is currently %s', 'controlled-cod-restriction' ), '<strong>' . esc_html__( 'Enabled ✔', 'controlled-cod-restriction' ) . '</strong>' );
				} else {
					/* translators: shown when gateway is disabled */
					printf( esc_html__( 'Controlled COD is currently %s', 'controlled-cod-restriction' ), '<strong>' . esc_html__( 'Disabled ✗', 'controlled-cod-restriction' ) . '</strong>' );
				}
				?>
			</span>

			<a href="<?php echo esc_url( $gateway_settings_url ); ?>" class="ccodr-status-btn">
				<?php echo esc_html( $is_enabled ? __( 'Disable Gateway', 'controlled-cod-restriction' ) : __( 'Enable Gateway', 'controlled-cod-restriction' ) ); ?>
			</a>
		</div>

		<?php

		if ( isset( $_GET['ccodr_notice'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only displaying admin notice, no data modification.
			$notice_type = sanitize_text_field( wp_unslash( $_GET['ccodr_notice'] ) );
	
		if ( $notice_type === 'saved' ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved successfully.', 'controlled-cod-restriction' ) . '</p></div>';
		} elseif ( $notice_type === 'invalid_nonce' ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Security check failed. Please try again.', 'controlled-cod-restriction' ) . '</p></div>';
		}
		}
		?>

		<div class="ccodr-admin-body">
			
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ccodr-settings-form">
				<?php wp_nonce_field( 'ccodr_save_settings', 'ccodr_nonce' ); ?>
				<input type="hidden" name="action" value="ccodr_save_settings">


				<!-- General settings -->
				<div class="ccodr-card">
					<h3><?php esc_html_e( 'General Settings', 'controlled-cod-restriction' ); ?></h3>

					<label class="ccodr-field">
						<span class="ccodr-label"><?php esc_html_e( 'Max COD Order Total:', 'controlled-cod-restriction' ); ?></span>
						<input type="number" name="max_cod_total" value="<?php echo esc_attr( $settings['max_cod_total'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. 3000', 'controlled-cod-restriction' ); ?>">
						<span class="ccodr-tooltip" title="<?php esc_attr_e( 'Orders with total greater than this amount will not be eligible for COD. Leave empty to disable this check.', 'controlled-cod-restriction' ); ?>">&#10067;</span>
					</label>

					<label class="ccodr-field">
						<span class="ccodr-label"><?php esc_html_e( 'Allowed Categories:', 'controlled-cod-restriction' ); ?></span>
						<?php
							$settings = get_option( 'ccodr_settings', [] );
							$selected_cats = isset( $settings['allowed_categories'] ) ? (array) $settings['allowed_categories'] : [];
						?>

						<select id="ccodr-category-selector" name="allowed_categories[]" multiple="multiple">
							<?php foreach ( $category_array as $category ) : ?>
							<?php $is_selected = in_array( $category['slug'], $selected_cats, true ); ?>
						<option value="<?php echo esc_attr( $category['slug'] ); ?>" <?php selected( $is_selected ); ?>>
							<?php echo esc_html( $category['name'] ); ?>
						</option>
							<?php endforeach; ?>
						</select>
						<span class="ccodr-tooltip" title="<?php esc_attr_e( 'Select categories where COD is allowed. Leave empty to allow COD for all categories.', 'controlled-cod-restriction' ); ?>">&#10067;</span>
					</label>
				<?php esc_html_e('Subcategories will be automatically included if parent category is selected.', 'controlled-cod-restriction'); ?>

				</div>

				<!-- Pro Features -->
				<div class="ccodr-card ccodr-pro-card <?php echo $is_pro ? 'ccodr-pro-active' : 'ccodr-pro-locked'; ?>">
					<hr style="color: transparent;">
					<h3><?php esc_html_e( 'Advanced Features', 'controlled-cod-restriction' ); ?></h3>

					<div class="ccodr-pro-overlay">
						<a href="<?php echo esc_url( ccodr_fs()->get_upgrade_url() ); ?>" class="ccodr-upgrade-btn" target="_blank">
							<?php esc_html_e( '🔒 Upgrade to Pro', 'controlled-cod-restriction' ); ?>
						</a>
					</div>
					<div class="ccodr-shortcode-info">
					<?php
					
					
						printf( esc_html__( 'Use shortcode  █████████████████████ to display COD categories to customers.', 'controlled-cod-restriction' ));
					?>
					</div>
					<label class="ccodr-field ccodr-inline">
						<input type="checkbox" name="auto_block" value="yes">
						<span class="ccodr-label"><?php esc_html_e( 'Enable Auto User Block/Unblock (on failed orders)', 'controlled-cod-restriction' ); ?></span>
						<span class="ccodr-tooltip" title="<?php esc_attr_e( 'Automatically block users who fail COD orders and unblock them on successful prepaid orders.', 'controlled-cod-restriction' ); ?>">&#10067;</span>
					</label>

					<label class="ccodr-field ccodr-inline">
						<input type="checkbox" name="cod_tax_enabled" value="yes">
						<span class="ccodr-label"><?php esc_html_e( 'Enable COD Tax/Fee', 'controlled-cod-restriction' ); ?></span>
						<span class="ccodr-tooltip" title="<?php esc_attr_e( 'Apply an additional COD fee which is taxable.', 'controlled-cod-restriction' ); ?>">&#10067;</span>
					</label>

					<label class="ccodr-field ccodr-inline">
						<span class="ccodr-label"><?php esc_html_e( 'Fee Name', 'controlled-cod-restriction' ); ?></span>
						<input type="text" name="fee_name" placeholder="<?php echo esc_attr__( 'e.g. COD Fee', 'controlled-cod-restriction' ); ?>">

					</label>

					<div class="ccodr-field">
						<span class="ccodr-label"><?php esc_html_e( 'Fee Type', 'controlled-cod-restriction' ); ?></span>
						<label class="ccodr-inline">
							<input type="radio" name="tax_type" value="percentage">
							<?php esc_html_e( 'Percentage (%)', 'controlled-cod-restriction' ); ?>
						</label>
						<label class="ccodr-inline">
							<input type="radio" name="tax_type" value="fixed">
							<?php esc_html_e( 'Fixed Amount', 'controlled-cod-restriction' ); ?>
						</label>
					</div>

					<label class="ccodr-field">
						<span class="ccodr-label"><?php esc_html_e( 'Fee Amount', 'controlled-cod-restriction' ); ?></span>
						<input type="number" step="0.01" name="tax_amount" placeholder="<?php esc_attr_e( 'e.g. 5 for 5% or fixed', 'controlled-cod-restriction' ); ?>">
					</label>

					<?php if ( ! $is_pro ) : ?>
						<p class="description"><?php esc_html_e( 'These features require the Pro plan.', 'controlled-cod-restriction' ); ?></p>
					<?php endif; ?>
				</div>

				<div class="ccodr-button" >
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Save Settings', 'controlled-cod-restriction' ); ?></button>
				</div>
			</form>
		</div>
		<?php
	}

	public static function save_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Insufficient permissions', 'controlled-cod-restriction' ) );
	}

	if (
		! isset( $_POST['ccodr_nonce'] ) ||
		! wp_verify_nonce(
			sanitize_text_field( wp_unslash( $_POST['ccodr_nonce'] ) ),
			'ccodr_save_settings'
		)
	) {
		wp_die( esc_html__( 'Security check failed', 'controlled-cod-restriction' ) );
	}

	$max_cod_total     = isset( $_POST['max_cod_total'] ) ? floatval( wp_unslash( $_POST['max_cod_total'] ) ) : '';
	$allowed_cats_post = isset( $_POST['allowed_categories'] )
		? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['allowed_categories'] ) )
		: [];


	$new_settings = [
		'max_cod_total'      => $max_cod_total,
		'allowed_categories' => $allowed_cats_post,
	];

	update_option( 'ccodr_settings', $new_settings );

	$redirect = add_query_arg( 'ccodr_notice', 'saved', admin_url( 'admin.php?page=controlled-cod' ) );
	wp_safe_redirect( esc_url_raw( $redirect ) );
	exit;
}

private static function render_footer() {
	?>
	<footer class="ccodr-admin-footer">
		<p>
			<?php echo esc_html__( 'Controlled COD Restriction, Powered by Anything Makers ⚡', 'controlled-cod-restriction' ); ?>
			<br>
			<small>
				<?php esc_html_e( 'Connect with the developer:', 'controlled-cod-restriction' ); ?>
				<a class="ccodr-link" href="https://www.linkedin.com/in/sh3kh-abuzar" target="_blank" rel="noopener noreferrer">
					LinkedIn Profile
				</a>
			</small>
		</p>
	</footer>
	<?php
}
}

CCODR_UI::init();
add_action( 'admin_post_ccodr_send_support_message', [ 'ccodr_UI', 'handle_support_message' ] );