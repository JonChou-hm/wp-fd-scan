<?php
/**
 * Pro Features tab — upsell + license activation (free plugin).
 *
 * @package Quick_Booking_Widget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

QBWDGT_License_Client::load();

/**
 * Handle license activation / deactivation POST from this page.
 * Stay on the same screen (no redirect) — some hosts strip ?page= and dump users on blank admin.php.
 */
function qbwdgt_pro_features_handle_license_post() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	if ( isset( $_POST['qbwdgt_free_activate_license'] ) ) {
		check_admin_referer( 'qbwdgt_free_license_nonce', 'qbwdgt_free_license_nonce' );

		$license_key = isset( $_POST['qbwdgt_pro_license_key'] ) ? QBWDGT_License_Client::normalize_license_key( sanitize_text_field( wp_unslash( $_POST['qbwdgt_pro_license_key'] ) ) ) : '';
		$result      = QBWDGT_License_Client::verify( $license_key, true );

		if ( ! empty( $result['valid'] ) ) {
			$stored = QBWDGT_License_Client::store_active_license( $license_key, $result );
			if ( ! $stored ) {
				QBWDGT_License_Client::set_admin_flash(
					'invalid',
					__( 'License verified with Gumroad but could not be saved. Please try again. If it keeps failing, contact support with a screenshot of this message.', 'quick-booking-widget' )
				);
			} else {
				QBWDGT_License_Client::set_admin_flash( 'activated' );
			}
		} else {
			QBWDGT_License_Client::set_admin_flash(
				'invalid',
				isset( $result['message'] ) ? (string) $result['message'] : __( 'License could not be validated.', 'quick-booking-widget' )
			);
		}
		return;
	}

	if ( isset( $_POST['qbwdgt_free_deactivate_license'] ) ) {
		check_admin_referer( 'qbwdgt_free_license_nonce', 'qbwdgt_free_license_nonce' );
		QBWDGT_License_Client::clear_license();
		QBWDGT_License_Client::set_admin_flash( 'deactivated' );
	}
}
add_action( 'admin_init', 'qbwdgt_pro_features_handle_license_post' );

/**
 * Pro feature list for marketing cards.
 *
 * @return array<int,array{title:string,desc:string,tier:string,page:string}>
 */
function qbwdgt_get_pro_feature_cards() {
	return array(
		array( 'title' => __( 'Blocked Dates', 'quick-booking-widget' ), 'desc' => __( 'Block holidays and maintenance days.', 'quick-booking-widget' ), 'tier' => 'pro', 'page' => 'quick-bookings-pro-blocked-dates' ),
		array( 'title' => __( 'Services', 'quick-booking-widget' ), 'desc' => __( 'Manage bookable services, duration, price, and providers.', 'quick-booking-widget' ), 'tier' => 'pro', 'page' => 'quick-bookings-pro-resources' ),
		array( 'title' => __( 'WooCommerce', 'quick-booking-widget' ), 'desc' => __( 'Checkout with any WooCommerce gateway.', 'quick-booking-widget' ), 'tier' => 'pro', 'page' => 'quick-bookings-pro-woocommerce' ),
		array( 'title' => __( 'Payments', 'quick-booking-widget' ), 'desc' => __( 'Cash on Delivery, PayPal, Stripe, Credit Card — enable and reorder.', 'quick-booking-widget' ), 'tier' => 'pro', 'page' => 'quick-bookings-pro-payments' ),
		array( 'title' => __( 'Deposit Payments', 'quick-booking-widget' ), 'desc' => __( 'Collect partial deposits upfront.', 'quick-booking-widget' ), 'tier' => 'business', 'page' => 'quick-bookings-pro-deposits' ),
		array( 'title' => __( 'WhatsApp Notifications', 'quick-booking-widget' ), 'desc' => __( 'Booking confirmations via WhatsApp.', 'quick-booking-widget' ), 'tier' => 'business', 'page' => 'quick-bookings-pro-notifications' ),
		array( 'title' => __( 'Custom Email Templates', 'quick-booking-widget' ), 'desc' => __( 'Branded HTML confirmation emails.', 'quick-booking-widget' ), 'tier' => 'pro', 'page' => 'quick-bookings-pro-email-templates' ),
		array( 'title' => __( 'Customer Portal', 'quick-booking-widget' ), 'desc' => __( 'Customers manage their bookings online.', 'quick-booking-widget' ), 'tier' => 'pro', 'page' => 'quick-bookings-pro-customer-portal' ),
		array( 'title' => __( 'Analytics Dashboard', 'quick-booking-widget' ), 'desc' => __( 'Bookings, customers, payments, revenue, trends & conversion.', 'quick-booking-widget' ), 'tier' => 'ultimate', 'page' => 'quick-bookings-pro-analytics' ),
		array( 'title' => __( 'Google / Outlook Calendar', 'quick-booking-widget' ), 'desc' => __( 'Two-way calendar sync.', 'quick-booking-widget' ), 'tier' => 'business', 'page' => 'quick-bookings-pro-calendars' ),
		array( 'title' => __( 'Booking Reminders', 'quick-booking-widget' ), 'desc' => __( 'Email + SMS (Twilio) reminders before appointments.', 'quick-booking-widget' ), 'tier' => 'business', 'page' => 'quick-bookings-pro-reminders' ),
		array( 'title' => __( 'Cancellation & Reschedule', 'quick-booking-widget' ), 'desc' => __( 'Secure customer self-service links.', 'quick-booking-widget' ), 'tier' => 'business', 'page' => 'quick-bookings-pro-cancellation' ),
		array( 'title' => __( 'Staff Management', 'quick-booking-widget' ), 'desc' => __( 'Staff list, hours, days off, services — Bookly-style.', 'quick-booking-widget' ), 'tier' => 'business', 'page' => 'quick-bookings-pro-staff' ),
		array( 'title' => __( 'Online Meetings', 'quick-booking-widget' ), 'desc' => __( 'Zoom and Google Meet links.', 'quick-booking-widget' ), 'tier' => 'pro', 'page' => 'quick-bookings-pro-online-meetings' ),
		array( 'title' => __( 'Service Categories', 'quick-booking-widget' ), 'desc' => __( 'Organize services into groups.', 'quick-booking-widget' ), 'tier' => 'business', 'page' => 'quick-bookings-pro-categories' ),
		array( 'title' => __( 'Recurring Appointments', 'quick-booking-widget' ), 'desc' => __( 'Repeat booking patterns.', 'quick-booking-widget' ), 'tier' => 'business', 'page' => 'quick-bookings-pro-recurring' ),
		array( 'title' => __( 'Timezone Conversion', 'quick-booking-widget' ), 'desc' => __( 'International customer time zones.', 'quick-booking-widget' ), 'tier' => 'business', 'page' => 'quick-bookings-pro-timezone' ),
		array( 'title' => __( 'Conditional Fields', 'quick-booking-widget' ), 'desc' => __( 'Dynamic form fields.', 'quick-booking-widget' ), 'tier' => 'business', 'page' => 'quick-bookings-pro-conditional' ),
		array( 'title' => __( 'Booking Approval', 'quick-booking-widget' ), 'desc' => __( 'Admin approval workflow.', 'quick-booking-widget' ), 'tier' => 'business', 'page' => 'quick-bookings-pro-approval' ),
		array( 'title' => __( 'Waiting List', 'quick-booking-widget' ), 'desc' => __( 'Queue customers when fully booked.', 'quick-booking-widget' ), 'tier' => 'business', 'page' => 'quick-bookings-pro-waiting-list' ),
		array( 'title' => __( 'Gutenberg Block', 'quick-booking-widget' ), 'desc' => __( 'Block editor booking form.', 'quick-booking-widget' ), 'tier' => 'ultimate', 'page' => 'quick-bookings-pro-gutenberg' ),
		array( 'title' => __( 'Customer History', 'quick-booking-widget' ), 'desc' => __( 'Track repeat customers.', 'quick-booking-widget' ), 'tier' => 'ultimate', 'page' => 'quick-bookings-pro-customer-history' ),
		array( 'title' => __( 'Custom Fields Builder', 'quick-booking-widget' ), 'desc' => __( 'Add custom booking form fields.', 'quick-booking-widget' ), 'tier' => 'pro', 'page' => 'quick-bookings-pro-custom-fields' ),
		array( 'title' => __( 'AI Chat Assistant', 'quick-booking-widget' ), 'desc' => __( 'Claude-powered booking help on your site.', 'quick-booking-widget' ), 'tier' => 'ultimate', 'page' => 'quick-bookings-pro-chat' ),
		array( 'title' => __( 'Auto Booking Approval', 'quick-booking-widget' ), 'desc' => __( 'Auto-confirm free slots; email + WhatsApp alerts.', 'quick-booking-widget' ), 'tier' => 'business', 'page' => 'quick-bookings-pro-approval' ),
		array( 'title' => __( 'Staff Portal', 'quick-booking-widget' ), 'desc' => __( 'Staff manage profile and calendar hours.', 'quick-booking-widget' ), 'tier' => 'business', 'page' => 'quick-bookings-pro-staff' ),
	);
}

/**
 * Whether Pro plugin zip is on disk.
 *
 * @return bool
 */
function qbwdgt_pro_plugin_files_exist() {
	return file_exists( WP_PLUGIN_DIR . '/quick-booking-widget-pro/quick-booking-widget-pro.php' );
}

/**
 * Whether Pro plugin is active.
 *
 * @return bool
 */
function qbwdgt_pro_plugin_is_active() {
	if ( ! function_exists( 'is_plugin_active' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	return is_plugin_active( 'quick-booking-widget-pro/quick-booking-widget-pro.php' );
}

/**
 * Whether a feature card should link to its settings screen.
 *
 * @param array<string,string> $feature Feature card data.
 * @param bool                 $is_licensed License active.
 * @param bool                 $pro_active Pro plugin active.
 * @return bool
 */
function qbwdgt_pro_feature_card_is_clickable( $feature, $is_licensed, $pro_active ) {
	// License + Pro active + page slug → always open settings (tier notice shown on that page if needed).
	return (bool) ( $is_licensed && $pro_active && ! empty( $feature['page'] ) );
}

/**
 * Render Pro Features admin page.
 */
function qbwdgt_pro_features_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$buy_url         = defined( 'QBWDGT_GUMROAD_BUY_URL' ) ? QBWDGT_GUMROAD_BUY_URL : 'https://tariqayesha1.gumroad.com/l/tweoln';
	$is_licensed     = QBWDGT_License_Client::is_license_valid();
	$license_key     = get_option( QBWDGT_License_Client::OPTION_KEY, '' );
	$license_email   = get_option( QBWDGT_License_Client::OPTION_EMAIL, '' );
	$license_tier    = get_option( QBWDGT_License_Client::OPTION_TIER, 'pro' );
	$license_expiry  = get_option( QBWDGT_License_Client::OPTION_EXPIRY, '' );
	$pro_exists      = qbwdgt_pro_plugin_files_exist();
	$pro_active      = qbwdgt_pro_plugin_is_active();
	$plugins_url     = admin_url( 'plugins.php' );
	?>
	<div class="wrap qb-admin-wrap">
		<h1 class="qb-admin-heading">
			<span class="qb-admin-icon">⭐</span>
			<?php esc_html_e( 'Pro Features', 'quick-booking-widget' ); ?>
		</h1>

		<?php
		$flash = QBWDGT_License_Client::consume_admin_flash();
		// Legacy query-arg fallback (older builds / bookmarks).
		if ( ! $flash ) {
			$legacy = isset( $_GET['qbwdgt_license_result'] ) ? sanitize_key( wp_unslash( $_GET['qbwdgt_license_result'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( $legacy ) {
				$flash = array(
					'code'    => $legacy,
					'message' => isset( $_GET['qbwdgt_license_message'] ) ? sanitize_text_field( wp_unslash( $_GET['qbwdgt_license_message'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				);
			}
		}
		if ( $flash && 'activated' === $flash['code'] ) :
			?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'License activated successfully!', 'quick-booking-widget' ); ?></p></div>
			<?php
		elseif ( $flash && 'deactivated' === $flash['code'] ) :
			?>
			<div class="notice notice-info is-dismissible"><p><?php esc_html_e( 'License deactivated.', 'quick-booking-widget' ); ?></p></div>
			<?php
		elseif ( $flash && in_array( $flash['code'], array( 'invalid', 'error' ), true ) ) :
			?>
			<div class="notice notice-error is-dismissible"><p><?php echo esc_html( ! empty( $flash['message'] ) ? $flash['message'] : __( 'License could not be validated.', 'quick-booking-widget' ) ); ?></p></div>
		<?php endif; ?>

		<?php if ( $is_licensed ) : ?>
			<div class="qb-pro-license-panel qb-pro-license-active">
				<h2><?php esc_html_e( 'License Active', 'quick-booking-widget' ); ?></h2>
				<table class="widefat striped" style="max-width:560px;">
					<tr>
						<th><?php esc_html_e( 'License Key', 'quick-booking-widget' ); ?></th>
						<td><code><?php echo esc_html( QBWDGT_License_Client::mask_license_key( $license_key ) ); ?></code></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Licensed Email', 'quick-booking-widget' ); ?></th>
						<td><?php echo esc_html( $license_email ? $license_email : '—' ); ?></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Tier', 'quick-booking-widget' ); ?></th>
						<td><?php echo esc_html( QBWDGT_License_Client::tier_label( $license_tier ) ); ?></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Expiry', 'quick-booking-widget' ); ?></th>
						<td><?php echo esc_html( $license_expiry ? $license_expiry : __( 'Lifetime', 'quick-booking-widget' ) ); ?></td>
					</tr>
				</table>

				<?php if ( ! $pro_active ) : ?>
					<div class="notice notice-info inline" style="margin:16px 0;">
						<p>
							<?php if ( $pro_exists ) : ?>
								<?php esc_html_e( 'Pro plugin detected but not activated.', 'quick-booking-widget' ); ?>
								<a href="<?php echo esc_url( $plugins_url ); ?>" class="button button-primary"><?php esc_html_e( 'Activate now', 'quick-booking-widget' ); ?></a>
							<?php else : ?>
								<?php
								printf(
									/* translators: %s: Gumroad download link */
									esc_html__( 'License activated! Install the Pro plugin to unlock features — download from %s, then Plugins → Add New → Upload Plugin.', 'quick-booking-widget' ),
									'<a href="' . esc_url( $buy_url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Gumroad', 'quick-booking-widget' ) . '</a>'
								);
								?>
							<?php endif; ?>
						</p>
					</div>
				<?php else : ?>
					<p class="description" style="margin-top:12px;">
						<?php esc_html_e( 'All feature cards below are unlocked. Click any card to open its settings screen.', 'quick-booking-widget' ); ?>
					</p>
				<?php endif; ?>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=qbwdgt-pro-features' ) ); ?>" style="margin-top:16px;">
					<?php wp_nonce_field( 'qbwdgt_free_license_nonce', 'qbwdgt_free_license_nonce' ); ?>
					<input type="hidden" name="page" value="qbwdgt-pro-features">
					<button type="submit" name="qbwdgt_free_deactivate_license" class="button button-secondary" onclick="return confirm('<?php echo esc_js( __( 'Deactivate this license on this site?', 'quick-booking-widget' ) ); ?>');">
						<?php esc_html_e( 'Deactivate License', 'quick-booking-widget' ); ?>
					</button>
				</form>
			</div>
		<?php else : ?>
			<div class="qb-pro-hero">
				<p class="description" style="font-size:15px;max-width:720px;">
					<?php esc_html_e( 'Upgrade to Quick Booking Widget Pro for payments, resources, notifications, analytics, and 30+ advanced features.', 'quick-booking-widget' ); ?>
				</p>
				<p>
					<a href="<?php echo esc_url( $buy_url ); ?>" target="_blank" rel="noopener" class="button button-primary button-hero">
						<?php esc_html_e( 'Buy Pro on Gumroad →', 'quick-booking-widget' ); ?>
					</a>
				</p>
			</div>
		<?php endif; ?>

		<h2 class="qb-pro-grid-heading"><?php echo $is_licensed ? esc_html__( 'Unlocked Pro Features', 'quick-booking-widget' ) : esc_html__( 'Pro Feature Overview', 'quick-booking-widget' ); ?></h2>
		<div class="qb-pro-feature-grid">
			<?php foreach ( qbwdgt_get_pro_feature_cards() as $feature ) : ?>
				<?php
				$card_class = 'qb-pro-feature-card';
				$link_url   = '';
				$tier       = isset( $feature['tier'] ) ? $feature['tier'] : 'pro';
				$is_clickable = qbwdgt_pro_feature_card_is_clickable( $feature, $is_licensed, $pro_active );

				if ( $is_clickable ) {
					$card_class .= ' qb-pro-feature-card--linked qb-pro-feature-card--unlocked';
					$link_url = admin_url( 'admin.php?page=' . $feature['page'] );
				} elseif ( $is_licensed && $pro_active && QBWDGT_License_Client::is_license_valid_for_tier( $tier ) ) {
					$card_class .= ' qb-pro-feature-card--unlocked';
				}
				?>
				<?php if ( $link_url ) : ?>
					<a class="<?php echo esc_attr( $card_class ); ?>" href="<?php echo esc_url( $link_url ); ?>">
				<?php else : ?>
					<div class="<?php echo esc_attr( $card_class ); ?>">
				<?php endif; ?>
					<h3><?php echo esc_html( $feature['title'] ); ?></h3>
					<p><?php echo esc_html( $feature['desc'] ); ?></p>
					<span class="qb-pro-tier-badge qb-pro-tier-badge--<?php echo esc_attr( $tier ); ?>"><?php echo esc_html( ucfirst( $tier ) ); ?></span>
					<?php if ( $link_url ) : ?>
						<span class="qb-pro-open-hint"><?php esc_html_e( 'Open settings →', 'quick-booking-widget' ); ?></span>
					<?php elseif ( $is_licensed && ! $pro_active ) : ?>
						<span class="qb-pro-open-hint"><?php esc_html_e( 'Activate Pro plugin to open', 'quick-booking-widget' ); ?></span>
					<?php endif; ?>
				<?php if ( $link_url ) : ?>
					</a>
				<?php else : ?>
					</div>
				<?php endif; ?>
			<?php endforeach; ?>
		</div>

		<?php if ( ! $is_licensed ) : ?>
			<div class="qb-pro-license-panel" id="qb-activate-license">
				<h2><?php esc_html_e( 'Already purchased? Activate your license', 'quick-booking-widget' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Enter the license key from your Gumroad receipt email.', 'quick-booking-widget' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=qbwdgt-pro-features' ) ); ?>">
					<?php wp_nonce_field( 'qbwdgt_free_license_nonce', 'qbwdgt_free_license_nonce' ); ?>
					<input type="hidden" name="page" value="qbwdgt-pro-features">
					<table class="form-table">
						<tr>
							<th scope="row"><label for="qbwdgt_pro_license_key"><?php esc_html_e( 'License Key', 'quick-booking-widget' ); ?></label></th>
							<td>
								<input type="text" id="qbwdgt_pro_license_key" name="qbwdgt_pro_license_key" class="regular-text" placeholder="XXXXXXXX-XXXXXXXX-XXXXXXXX" required>
							</td>
						</tr>
					</table>
					<button type="submit" name="qbwdgt_free_activate_license" class="button button-primary">
						<?php esc_html_e( 'Activate License', 'quick-booking-widget' ); ?>
					</button>
				</form>
			</div>
		<?php endif; ?>
	</div>

	<style>
		.qb-pro-grid-heading {
			margin: 24px 0 12px;
			font-size: 18px;
			font-weight: 700;
		}
		.qb-pro-feature-grid {
			display: grid;
			grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
			gap: 14px;
			margin: 24px 0;
		}
		.qb-pro-feature-card {
			background: #fff;
			border: 1px solid #e0e0e0;
			border-radius: 10px;
			padding: 16px;
			box-shadow: 0 2px 8px rgba(0,0,0,.04);
			position: relative;
		}
		.qb-pro-feature-card--linked {
			display: block;
			text-decoration: none;
			color: inherit;
			transition: border-color .2s, box-shadow .2s, transform .2s;
		}
		.qb-pro-feature-card--linked:hover,
		.qb-pro-feature-card--linked:focus {
			border-color: #f55d2c;
			box-shadow: 0 8px 22px rgba(245, 93, 44, 0.18);
			transform: translateY(-2px);
			outline: none;
		}
		.qb-pro-open-hint {
			display: block;
			margin-top: 10px;
			font-size: 12px;
			font-weight: 600;
			color: #2271b1;
		}
		.qb-pro-feature-card--linked .qb-pro-open-hint {
			color: #f55d2c;
		}
		.qb-pro-feature-card--unlocked {
			border-color: #46b450;
			box-shadow: 0 0 0 1px rgba(70, 180, 80, 0.2);
		}
		.qb-pro-feature-card h3 {
			margin: 0 0 8px;
			font-size: 14px;
			font-weight: 700;
		}
		.qb-pro-feature-card p {
			margin: 0;
			font-size: 12px;
			color: #555;
			line-height: 1.45;
		}
		.qb-pro-tier-badge {
			display: inline-block;
			margin-top: 10px;
			font-size: 10px;
			font-weight: 700;
			text-transform: uppercase;
			letter-spacing: .06em;
			background: #f0f6fc;
			color: #2271b1;
			padding: 3px 8px;
			border-radius: 4px;
		}
		.qb-pro-tier-badge--business {
			background: #eef3ff;
			color: #3858e9;
		}
		.qb-pro-tier-badge--ultimate {
			background: #f3e8ff;
			color: #7c3aed;
		}
		.qb-pro-license-panel {
			background: #fff;
			border: 1px solid #ddd;
			border-radius: 10px;
			padding: 20px 24px;
			max-width: 720px;
			margin-top: 24px;
		}
		.qb-pro-license-active {
			border-color: #46b450;
			box-shadow: 0 0 0 1px #46b45033;
		}
		.qb-pro-hero {
			background: linear-gradient(135deg, #1a1a2e 0%, #16213e 100%);
			color: #fff;
			padding: 28px 32px;
			border-radius: 12px;
			margin-bottom: 8px;
		}
		.qb-pro-hero .description { color: #e8e8e8 !important; }
	</style>
	<?php
}

/**
 * Dismissible admin notice nudging users to Pro Features tab.
 */
function qbwdgt_pro_tab_admin_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( get_option( 'qbwdgt_pro_tab_notice_dismissed' ) ) {
		return;
	}
	if ( QBWDGT_License_Client::is_license_valid() ) {
		return;
	}

	$screen = get_current_screen();
	if ( ! $screen || false === strpos( $screen->id, 'quick-bookings' ) ) {
		return;
	}
	if ( 'quick-bookings_page_qbwdgt-pro-features' === $screen->id ) {
		return;
	}

	$url = admin_url( 'admin.php?page=qbwdgt-pro-features' );
	?>
	<div class="notice notice-info is-dismissible" data-qbwdgt-dismiss="pro-tab">
		<p>
			<strong><?php esc_html_e( 'New:', 'quick-booking-widget' ); ?></strong>
			<?php esc_html_e( 'Activate your Pro license right from WordPress →', 'quick-booking-widget' ); ?>
			<a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Pro Features', 'quick-booking-widget' ); ?></a>
		</p>
	</div>
	<script>
	(function($){
		$(document).on('click', '.notice[data-qbwdgt-dismiss="pro-tab"] .notice-dismiss', function(){
			$.post(ajaxurl, { action: 'qbwdgt_dismiss_pro_tab_notice', nonce: '<?php echo esc_js( wp_create_nonce( 'qbwdgt_dismiss_notice' ) ); ?>' });
		});
	})(jQuery);
	</script>
	<?php
}
add_action( 'admin_notices', 'qbwdgt_pro_tab_admin_notice' );

/**
 * AJAX dismiss Pro tab notice.
 */
function qbwdgt_dismiss_pro_tab_notice() {
	check_ajax_referer( 'qbwdgt_dismiss_notice', 'nonce' );
	if ( current_user_can( 'manage_options' ) ) {
		update_option( 'qbwdgt_pro_tab_notice_dismissed', '1' );
	}
	wp_die();
}
add_action( 'wp_ajax_qbwdgt_dismiss_pro_tab_notice', 'qbwdgt_dismiss_pro_tab_notice' );
