<?php
/**
 * Native WordPress Admin Suite & 40-Module Configurator.
 *
 * @package Cartselix_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'admin_menu',
	function () {
		if ( class_exists( 'WooCommerce' ) ) {
			add_submenu_page(
				'woocommerce',
				__( 'Cartselix Conversion Suite for WooCommerce', 'cartselix-conversion-suite-for-woocommerce' ),
				__( 'Cartselix Suite', 'cartselix-conversion-suite-for-woocommerce' ),
				'manage_options',
				'cartselix-suite',
				'cartselix_render_admin_dashboard'
			);
		} else {
			add_options_page(
				__( 'Cartselix Conversion Suite for WooCommerce', 'cartselix-conversion-suite-for-woocommerce' ),
				__( 'Cartselix Suite', 'cartselix-conversion-suite-for-woocommerce' ),
				'manage_options',
				'cartselix-suite',
				'cartselix_render_admin_dashboard'
			);
		}
	}
);

add_action(
	'admin_enqueue_scripts',
	function ( $hook_suffix ) {
		if ( false === strpos( (string) $hook_suffix, 'cartselix-suite' ) ) {
			return;
		}
		wp_enqueue_style( 'cartselix-admin-suite', CARTSELIX_PLUGIN_URL . 'admin/admin-suite.css', array(), CARTSELIX_VERSION );
		wp_enqueue_script( 'cartselix-admin-suite', CARTSELIX_PLUGIN_URL . 'admin/admin-suite.js', array(), CARTSELIX_VERSION, true );
		wp_localize_script(
			'cartselix-admin-suite',
			'CARTSELIX_ADMIN',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'cartselix_admin_nonce' ),
			)
		);
	}
);

add_action(
	'admin_post_cartselix_save_settings',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized', 'cartselix-conversion-suite-for-woocommerce' ) );
		}
		check_admin_referer( 'cartselix_save_settings_nonce' );

		$settings = cartselix_get_settings();
		$defaults = cartselix_get_default_features();
		$notice   = 'saved';

		if ( ! empty( $_POST['cartselix_enable_all'] ) ) {
			foreach ( $defaults as $fid => $_val ) {
				$settings['features'][ $fid ] = true;
			}
			$notice = 'all_enabled';
		} elseif ( ! empty( $_POST['cartselix_reset_defaults'] ) ) {
			$settings['features'] = $defaults;
			$notice               = 'reset_done';
		} else {
			$posted_features = isset( $_POST['features'] ) && is_array( $_POST['features'] )
				? array_map( 'sanitize_text_field', wp_unslash( $_POST['features'] ) )
				: array();
			foreach ( $defaults as $fid => $_val ) {
				$settings['features'][ $fid ] = ! empty( $posted_features[ $fid ] );
			}
		}

		if ( isset( $_POST['promo_text'] ) ) {
			$settings['promo_text'] = sanitize_text_field( wp_unslash( $_POST['promo_text'] ) );
		}
		if ( isset( $_POST['coupon_code'] ) ) {
			$settings['coupon_code'] = strtoupper( sanitize_text_field( wp_unslash( $_POST['coupon_code'] ) ) );
		}
		if ( isset( $_POST['qty2_discount_pct'] ) ) {
			$settings['qty2_discount_pct'] = max( 1, min( 60, absint( wp_unslash( $_POST['qty2_discount_pct'] ) ) ) );
		}
		if ( isset( $_POST['qty3_discount_pct'] ) ) {
			$settings['qty3_discount_pct'] = max( 1, min( 75, absint( wp_unslash( $_POST['qty3_discount_pct'] ) ) ) );
		}
		if ( isset( $_POST['bogo_discount_pct'] ) ) {
			$settings['bogo_discount_pct'] = max( 5, min( 100, absint( wp_unslash( $_POST['bogo_discount_pct'] ) ) ) );
		}
		if ( isset( $_POST['fbt_discount_pct'] ) ) {
			$settings['fbt_discount_pct'] = max( 5, min( 50, absint( wp_unslash( $_POST['fbt_discount_pct'] ) ) ) );
		}
		if ( isset( $_POST['free_ship_goal'] ) ) {
			$settings['free_ship_goal'] = max( 0, (float) sanitize_text_field( wp_unslash( $_POST['free_ship_goal'] ) ) );
		}
		if ( isset( $_POST['tier_disc_goal'] ) ) {
			$settings['tier_disc_goal'] = max( 0, (float) sanitize_text_field( wp_unslash( $_POST['tier_disc_goal'] ) ) );
		}
		if ( isset( $_POST['free_gift_goal'] ) ) {
			$settings['free_gift_goal'] = max( 0, (float) sanitize_text_field( wp_unslash( $_POST['free_gift_goal'] ) ) );
		}
		if ( isset( $_POST['goal_gift_threshold'] ) ) {
			$settings['goal_gift_threshold'] = max( 0, (float) sanitize_text_field( wp_unslash( $_POST['goal_gift_threshold'] ) ) );
		}
		if ( isset( $_POST['countdown_minutes'] ) ) {
			$settings['countdown_minutes'] = max( 5, min( 1440, absint( wp_unslash( $_POST['countdown_minutes'] ) ) ) );
		}
		if ( isset( $_POST['low_stock_threshold'] ) ) {
			$settings['low_stock_threshold'] = max( 1, min( 99, absint( wp_unslash( $_POST['low_stock_threshold'] ) ) ) );
		}
		if ( isset( $_POST['whatsapp'] ) ) {
			$raw_wa               = sanitize_text_field( wp_unslash( $_POST['whatsapp'] ) );
			$settings['whatsapp'] = substr( (string) preg_replace( '/[^0-9]/', '', $raw_wa ), 0, 15 );
		}
		if ( isset( $_POST['gdpr_text'] ) ) {
			$settings['gdpr_text'] = sanitize_text_field( wp_unslash( $_POST['gdpr_text'] ) );
		}
		if ( isset( $_POST['accent_color'] ) ) {
			$hex = sanitize_hex_color( wp_unslash( $_POST['accent_color'] ) );
			if ( $hex ) {
				$settings['accent_color'] = $hex;
			}
		}

		update_option( CARTSELIX_OPTION_KEY, $settings );
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'         => 'cartselix-suite',
					'vb_msg'       => $notice,
					'vb_msg_nonce' => wp_create_nonce( 'cartselix_admin_msg' ),
				),
				admin_url( class_exists( 'WooCommerce' ) ? 'admin.php' : 'options-general.php' )
			)
		);
		exit;
	}
);

/**
 * Render the Cartselix Conversion Suite Admin Screen.
 */
function cartselix_render_admin_dashboard() {
	$settings = cartselix_get_settings();
	$catalog  = cartselix_get_module_catalog();
	$audit    = Cartselix_Risk_Scanner::run_audit( $settings );
	$features = $settings['features'];
	$msg_code = '';
	if ( isset( $_GET['vb_msg'], $_GET['vb_msg_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['vb_msg_nonce'] ) ), 'cartselix_admin_msg' ) ) {
		$msg_code = sanitize_key( wp_unslash( $_GET['vb_msg'] ) );
	}

	$wc_products = array();
	if ( function_exists( 'wc_get_products' ) ) {
		$wc_products = wc_get_products(
			array(
				'status' => 'publish',
				'limit'  => 50,
			)
		);
	}
	$captured_leads = get_option( 'cartselix_captured_leads', array() );
	$lead_count     = is_array( $captured_leads ) ? count( $captured_leads ) : 0;
	?>
	<div class="vba-wrap">
		<header class="vba-topbar">
			<div class="vba-brand">
				<span class="vba-mark" aria-hidden="true">CS</span>
				<div>
					<h1 class="vba-title"><?php esc_html_e( 'Cartselix Conversion Suite for WooCommerce', 'cartselix-conversion-suite-for-woocommerce' ); ?></h1>
					<p class="vba-sub"><?php esc_html_e( 'Configure storefront conversion widgets, WooCommerce cart discount rules, reviews, and GDPR consent.', 'cartselix-conversion-suite-for-woocommerce' ); ?></p>
				</div>
			</div>
			<div class="vba-pills">
				<span class="vba-pill vba-pill-ok"><?php esc_html_e( 'HPOS Compatible', 'cartselix-conversion-suite-for-woocommerce' ); ?></span>
				<span class="vba-pill">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %d: captured subscriber lead count */
							__( 'Opt-In Leads: %d', 'cartselix-conversion-suite-for-woocommerce' ),
							(int) $lead_count
						)
					);
					?>
				</span>
				<span class="vba-pill vba-pill-ok">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %d: active module count */
							__( '%d / 40 Modules Enabled', 'cartselix-conversion-suite-for-woocommerce' ),
							(int) $audit['active_count']
						)
					);
					?>
				</span>
			</div>
		</header>

		<?php if ( 'saved' === $msg_code || 'all_enabled' === $msg_code || 'reset_done' === $msg_code ) : ?>
			<div class="notice notice-success is-dismissible"><p><strong><?php esc_html_e( 'Settings saved.', 'cartselix-conversion-suite-for-woocommerce' ); ?></strong> <?php esc_html_e( 'Your storefront modules and WooCommerce cart discount rules have been updated.', 'cartselix-conversion-suite-for-woocommerce' ); ?></p></div>
		<?php endif; ?>

		<section class="vba-audit-card">
			<div class="vba-audit-hd">
				<div>
					<div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.04em;color:#525852;"><?php esc_html_e( 'Store Configuration & Consent Overview', 'cartselix-conversion-suite-for-woocommerce' ); ?></div>
					<div style="display:flex;align-items:baseline;gap:10px;margin-top:4px;">
						<span class="vba-score-num"><?php echo esc_html( $audit['health_score'] ); ?>/100</span>
						<span class="vba-pill <?php echo esc_attr( 'CONFIGURED' === $audit['status'] ? 'vba-pill-ok' : 'vba-pill-warn' ); ?>"><?php echo esc_html( $audit['status'] ); ?></span>
					</div>
				</div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;gap:8px;flex-wrap:wrap;">
					<input type="hidden" name="action" value="cartselix_save_settings" />
					<?php wp_nonce_field( 'cartselix_save_settings_nonce' ); ?>
					<button type="submit" name="cartselix_enable_all" value="1" class="vba-btn vba-btn-primary">
						<?php esc_html_e( 'Enable All 40 Modules', 'cartselix-conversion-suite-for-woocommerce' ); ?>
					</button>
					<button type="submit" name="cartselix_reset_defaults" value="1" class="vba-btn vba-btn-outline">
						<?php esc_html_e( 'Reset to Recommended (12)', 'cartselix-conversion-suite-for-woocommerce' ); ?>
					</button>
				</form>
			</div>
			<div class="vba-alerts-grid">
				<?php foreach ( $audit['alerts'] as $alert ) : ?>
					<div class="vba-alert <?php echo esc_attr( 'pass' === $alert['severity'] ? 'is-pass' : '' ); ?>">
						<strong><?php echo esc_html( $alert['title'] ); ?></strong>
						<p><?php echo esc_html( $alert['detail'] ); ?></p>
					</div>
				<?php endforeach; ?>
			</div>
		</section>

		<section class="vba-cloud-bar">
			<div>
				<strong style="font-size:14px;"><?php esc_html_e( 'Quick-Start Setup Guide (All 40 Modules Ready)', 'cartselix-conversion-suite-for-woocommerce' ); ?></strong>
				<div style="font-size:12.5px;color:#525852;margin-top:2px;"><?php esc_html_e( '1) Toggle any modules below, 2) Customize volume discounts, cart goals, coupon code, and GDPR banner text, 3) Click Save All Cartselix Settings.', 'cartselix-conversion-suite-for-woocommerce' ); ?></div>
			</div>
			<div style="display:flex;gap:8px;flex-wrap:wrap;">
				<a href="#vba-settings-anchor" class="vba-btn vba-btn-outline"><?php esc_html_e( 'Discount & Banner Settings', 'cartselix-conversion-suite-for-woocommerce' ); ?></a>
				<a href="<?php echo esc_url( 'https://cartselix.pages.dev/' ); ?>" target="_blank" rel="noopener noreferrer" class="vba-btn vba-btn-outline"><?php esc_html_e( 'Live Demo & Docs', 'cartselix-conversion-suite-for-woocommerce' ); ?></a>
				<a href="<?php echo esc_url( 'https://wordpress.org/support/plugin/cartselix-conversion-suite-for-woocommerce/reviews/#new-post' ); ?>" target="_blank" rel="noopener noreferrer" class="vba-btn vba-btn-outline"><?php esc_html_e( 'Rate on WordPress.org', 'cartselix-conversion-suite-for-woocommerce' ); ?></a>
				<a href="<?php echo esc_url( 'https://cartselix.pages.dev/#pricing' ); ?>" target="_blank" rel="noopener noreferrer" class="vba-btn vba-btn-primary"><?php esc_html_e( 'Pro HPOS Concierge & Multi-Store', 'cartselix-conversion-suite-for-woocommerce' ); ?></a>
			</div>
		</section>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="cartselix_save_settings" />
			<?php wp_nonce_field( 'cartselix_save_settings_nonce' ); ?>

			<div class="vba-toolbar">
				<div class="vba-tabs">
					<button type="button" class="vba-tab active" data-vba-cat="all"><?php esc_html_e( 'All Modules (40)', 'cartselix-conversion-suite-for-woocommerce' ); ?></button>
					<button type="button" class="vba-tab" data-vba-cat="conversion"><?php esc_html_e( 'Conversion & GDPR (20)', 'cartselix-conversion-suite-for-woocommerce' ); ?></button>
					<button type="button" class="vba-tab" data-vba-cat="aov"><?php esc_html_e( 'Bundles & Cart (10)', 'cartselix-conversion-suite-for-woocommerce' ); ?></button>
					<button type="button" class="vba-tab" data-vba-cat="reviews"><?php esc_html_e( 'Reviews & Schema (6)', 'cartselix-conversion-suite-for-woocommerce' ); ?></button>
					<button type="button" class="vba-tab" data-vba-cat="boosters"><?php esc_html_e( 'Wishlist & SEO (4)', 'cartselix-conversion-suite-for-woocommerce' ); ?></button>
					<button type="button" class="vba-tab" id="vba-check-visible-btn"><?php esc_html_e( 'Select Visible', 'cartselix-conversion-suite-for-woocommerce' ); ?></button>
				</div>
				<input type="search" id="vba-module-search" class="vba-search" placeholder="<?php esc_attr_e( 'Search 40 modules...', 'cartselix-conversion-suite-for-woocommerce' ); ?>" />
			</div>

			<p id="vba-empty-filter" style="display:none;padding:18px;background:#fff;border:1px solid #dde2dc;border-radius:12px;text-align:center;color:#525852;">
				<?php esc_html_e( 'No modules match your current search query.', 'cartselix-conversion-suite-for-woocommerce' ); ?>
			</p>

			<div class="vba-modules-grid">
				<?php foreach ( $catalog as $fid => $meta ) : ?>
					<?php
					$enabled  = ! empty( $features[ $fid ] );
					$search_s = $meta['num'] . ' ' . $meta['name'] . ' ' . $meta['desc'] . ' ' . $fid;
					?>
					<div class="vba-mod"
						data-vba-card="1"
						data-vba-cat-item="<?php echo esc_attr( $meta['cat'] ); ?>"
						data-vba-tier="<?php echo esc_attr( $meta['tier'] ); ?>"
						data-vba-search="<?php echo esc_attr( $search_s ); ?>">
						<div>
							<div class="vba-mod-top">
								<div>
									<div class="vba-mod-num">#<?php echo esc_html( str_pad( (string) $meta['num'], 2, '0', STR_PAD_LEFT ) ); ?></div>
									<h3 class="vba-mod-title"><?php echo esc_html( $meta['name'] ); ?></h3>
								</div>
								<label class="vba-switch" aria-label="<?php echo esc_attr( $meta['name'] ); ?>">
									<input type="checkbox" name="features[<?php echo esc_attr( $fid ); ?>]" value="1" <?php checked( $enabled ); ?> />
									<span class="vba-slider"></span>
								</label>
							</div>
							<p class="vba-mod-desc"><?php echo esc_html( $meta['desc'] ); ?></p>
						</div>
						<div class="vba-mod-foot">
							<span class="vba-impact"><?php echo esc_html( $meta['impact'] ); ?></span>
							<span style="color:#6b726b;text-transform:uppercase;"><?php esc_html_e( 'Ready', 'cartselix-conversion-suite-for-woocommerce' ); ?></span>
						</div>
					</div>
				<?php endforeach; ?>
			</div>

			<div id="vba-settings-anchor" class="vba-settings-grid">
				<div class="vba-panel">
					<h3><?php esc_html_e( 'Pricing Rules & Cart Reward Thresholds', 'cartselix-conversion-suite-for-woocommerce' ); ?></h3>
					<div class="vba-field-row">
						<div class="vba-field">
							<label for="vba-qty2"><?php esc_html_e( 'Buy 2 Volume Discount (%)', 'cartselix-conversion-suite-for-woocommerce' ); ?></label>
							<input id="vba-qty2" type="number" min="1" max="60" name="qty2_discount_pct" value="<?php echo esc_attr( $settings['qty2_discount_pct'] ); ?>" />
						</div>
						<div class="vba-field">
							<label for="vba-qty3"><?php esc_html_e( 'Buy 3+ Pack Discount (%)', 'cartselix-conversion-suite-for-woocommerce' ); ?></label>
							<input id="vba-qty3" type="number" min="1" max="75" name="qty3_discount_pct" value="<?php echo esc_attr( $settings['qty3_discount_pct'] ); ?>" />
						</div>
					</div>
					<div class="vba-field-row">
						<div class="vba-field">
							<label for="vba-bogo"><?php esc_html_e( 'BOGO 2nd Item Off (%)', 'cartselix-conversion-suite-for-woocommerce' ); ?></label>
							<input id="vba-bogo" type="number" min="5" max="100" name="bogo_discount_pct" value="<?php echo esc_attr( $settings['bogo_discount_pct'] ); ?>" />
						</div>
						<div class="vba-field">
							<label for="vba-fbt"><?php esc_html_e( 'FBT Bundle Savings (%)', 'cartselix-conversion-suite-for-woocommerce' ); ?></label>
							<input id="vba-fbt" type="number" min="5" max="50" name="fbt_discount_pct" value="<?php echo esc_attr( $settings['fbt_discount_pct'] ); ?>" />
						</div>
					</div>
					<div class="vba-field-row">
						<div class="vba-field">
							<label for="vba-ship-goal"><?php esc_html_e( 'Free Shipping Goal', 'cartselix-conversion-suite-for-woocommerce' ); ?></label>
							<input id="vba-ship-goal" type="number" step="1" min="0" name="free_ship_goal" value="<?php echo esc_attr( $settings['free_ship_goal'] ); ?>" />
						</div>
						<div class="vba-field">
							<label for="vba-tier-goal"><?php esc_html_e( '10% Cart Milestone Goal', 'cartselix-conversion-suite-for-woocommerce' ); ?></label>
							<input id="vba-tier-goal" type="number" step="1" min="0" name="tier_disc_goal" value="<?php echo esc_attr( $settings['tier_disc_goal'] ); ?>" />
						</div>
					</div>
					<div class="vba-field-row">
						<div class="vba-field">
							<label for="vba-gift-goal"><?php esc_html_e( 'Free Gift Unlock Goal', 'cartselix-conversion-suite-for-woocommerce' ); ?></label>
							<input id="vba-gift-goal" type="number" step="1" min="0" name="free_gift_goal" value="<?php echo esc_attr( $settings['free_gift_goal'] ); ?>" />
						</div>
						<div class="vba-field">
							<label for="vba-tier3-goal"><?php esc_html_e( '3-Tier Top Gift Threshold', 'cartselix-conversion-suite-for-woocommerce' ); ?></label>
							<input id="vba-tier3-goal" type="number" step="1" min="0" name="goal_gift_threshold" value="<?php echo esc_attr( $settings['goal_gift_threshold'] ); ?>" />
						</div>
					</div>
				</div>

				<div class="vba-panel">
					<h3><?php esc_html_e( 'Storefront Copy, Timers & Brand Styling', 'cartselix-conversion-suite-for-woocommerce' ); ?></h3>
					<div class="vba-field">
						<label for="vba-promo"><?php esc_html_e( 'Top Announcement Bar Message', 'cartselix-conversion-suite-for-woocommerce' ); ?></label>
						<input id="vba-promo" type="text" name="promo_text" value="<?php echo esc_attr( $settings['promo_text'] ); ?>" />
					</div>
					<div class="vba-field-row">
						<div class="vba-field">
							<label for="vba-coupon"><?php esc_html_e( 'Featured Coupon Code', 'cartselix-conversion-suite-for-woocommerce' ); ?></label>
							<input id="vba-coupon" type="text" name="coupon_code" value="<?php echo esc_attr( $settings['coupon_code'] ); ?>" />
						</div>
						<div class="vba-field">
							<label for="vba-accent"><?php esc_html_e( 'Primary Brand Accent Hex', 'cartselix-conversion-suite-for-woocommerce' ); ?></label>
							<input id="vba-accent" type="text" name="accent_color" value="<?php echo esc_attr( $settings['accent_color'] ); ?>" />
						</div>
					</div>
					<div class="vba-field-row">
						<div class="vba-field">
							<label for="vba-cd-min"><?php esc_html_e( 'Offer Countdown (Minutes)', 'cartselix-conversion-suite-for-woocommerce' ); ?></label>
							<input id="vba-cd-min" type="number" min="5" max="1440" name="countdown_minutes" value="<?php echo esc_attr( $settings['countdown_minutes'] ); ?>" />
						</div>
						<div class="vba-field">
							<label for="vba-stock"><?php esc_html_e( 'Low-Stock Threshold (Managed Stock)', 'cartselix-conversion-suite-for-woocommerce' ); ?></label>
							<input id="vba-stock" type="number" min="1" max="99" name="low_stock_threshold" value="<?php echo esc_attr( $settings['low_stock_threshold'] ); ?>" />
						</div>
					</div>
					<div class="vba-field-row">
						<div class="vba-field">
							<label for="vba-wa"><?php esc_html_e( 'Click-to-Chat Phone Number (Digits Only, Optional)', 'cartselix-conversion-suite-for-woocommerce' ); ?></label>
							<input id="vba-wa" type="text" name="whatsapp" value="<?php echo esc_attr( $settings['whatsapp'] ); ?>" placeholder="e.g. 15551234567" />
						</div>
						<div class="vba-field">
							<label for="vba-gdpr"><?php esc_html_e( 'GDPR Consent Banner Text', 'cartselix-conversion-suite-for-woocommerce' ); ?></label>
							<input id="vba-gdpr" type="text" name="gdpr_text" value="<?php echo esc_attr( $settings['gdpr_text'] ); ?>" />
						</div>
					</div>
				</div>
			</div>

			<div class="vba-panel" style="margin-bottom:22px;">
				<h3><?php esc_html_e( 'Bulk CSV Review Importer (Unverified Import — Standard 4-Column CSV)', 'cartselix-conversion-suite-for-woocommerce' ); ?></h3>
				<p style="margin:0 0 12px;font-size:12.5px;color:#525852;"><?php esc_html_e( 'Imported reviews are saved strictly as standard unverified product comments. WooCommerce verified-owner status is never assigned to CSV imports.', 'cartselix-conversion-suite-for-woocommerce' ); ?></p>
				<div class="vba-field-row">
					<div class="vba-field">
						<label for="vba-csv-product"><?php esc_html_e( 'Target WooCommerce Product', 'cartselix-conversion-suite-for-woocommerce' ); ?></label>
						<select id="vba-csv-product">
							<option value=""><?php esc_html_e( 'Select a published product...', 'cartselix-conversion-suite-for-woocommerce' ); ?></option>
							<?php foreach ( $wc_products as $wcp ) : ?>
								<?php if ( is_a( $wcp, 'WC_Product' ) ) : ?>
									<option value="<?php echo esc_attr( $wcp->get_id() ); ?>"><?php echo esc_html( $wcp->get_name() . ' (#' . $wcp->get_id() . ')' ); ?></option>
								<?php endif; ?>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="vba-field" style="display:flex;align-items:flex-end;">
						<button type="button" id="vba-csv-import-btn" class="vba-btn vba-btn-outline"><?php esc_html_e( 'Import CSV Reviews to Product', 'cartselix-conversion-suite-for-woocommerce' ); ?></button>
					</div>
				</div>
				<div class="vba-field" style="margin-bottom:4px;">
					<label for="vba-csv-textarea"><?php esc_html_e( 'CSV Rows (author,rating,title,body — up to 200 rows per batch)', 'cartselix-conversion-suite-for-woocommerce' ); ?></label>
					<textarea id="vba-csv-textarea" rows="3" placeholder="<?php esc_attr_e( "author,rating,title,body\nAlex M.,5,Great quality,Accurate sizing and sturdy stitching.", 'cartselix-conversion-suite-for-woocommerce' ); ?>"></textarea>
				</div>
				<div id="vba-csv-status" style="font-size:12.5px;font-weight:600;color:#054d28;"></div>
			</div>

			<div class="vba-save-bar">
				<span style="font-size:13px;"><?php esc_html_e( 'Changes sync immediately with storefront widgets and WooCommerce HPOS cart fees.', 'cartselix-conversion-suite-for-woocommerce' ); ?></span>
				<button type="submit" name="submit_settings" value="1" class="vba-btn vba-btn-primary"><?php esc_html_e( 'Save All Cartselix Settings', 'cartselix-conversion-suite-for-woocommerce' ); ?></button>
			</div>
		</form>
	</div>
	<?php
}
