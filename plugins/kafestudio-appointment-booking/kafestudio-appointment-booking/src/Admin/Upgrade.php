<?php
/**
 * Free version: « Upgrade to Pro » banner and page, presenting the Pro version and its buy link.
 *
 * WordPress.org rules respected:
 * - nothing is locked: everything in this plugin works;
 * - nothing is asked, stored or downloaded here (rule 8): the Pro version is a separate plugin;
 * - the banner only shows on the plugin's own screens, and can be hidden.
 *
 * Not shown when an add-on turns the ksbd_upgrade_page filter off.
 */

namespace KafeStudio\BookingDeposit\Admin;

defined( 'ABSPATH' ) || exit;

final class Upgrade {

	public const SLUG       = 'ksbd-pro';
	private const HIDE_META = 'ksbd_hide_pro_banner';

	/** Product and paid plan « Pro » of the shop, for the buy link. */
	private const FS_PRODUCT_ID = '44939';
	private const FS_PLAN_ID    = '79224';

	public function register(): void {
		add_action( 'ksbd_admin_menu', [ $this, 'menu' ], 10, 2 );
		add_action( 'admin_post_ksbd_hide_pro_banner', [ $this, 'hideBanner' ] );
		add_action( 'ksbd_admin_header', [ $this, 'banner' ] );
		add_filter( 'plugin_action_links_' . plugin_basename( KSBD_FILE ), [ $this, 'actionLink' ], 20 );
	}

	public static function url( array $args = [] ): string {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::SLUG ) );
	}

	/** Buying page of the shop (in euros, in the plugin language). */
	public static function pricingUrl(): string {
		$url = 'https://checkout.freemius.com/mode/page/plugin/' . self::FS_PRODUCT_ID . '/plan/' . self::FS_PLAN_ID . '/?billing_cycle=annual&currency=eur&language=' . \KafeStudio\BookingDeposit\Language::pageLang();
		return (string) apply_filters( 'ksbd_pricing_url', $url );
	}

	public function menu( string $parent, string $cap ): void {
		add_submenu_page( $parent, __( 'Kafé Appointment Booking Pro', 'kafestudio-appointment-booking' ), __( 'Upgrade to Pro', 'kafestudio-appointment-booking' ), $cap, self::SLUG, [ $this, 'render' ] );
	}

	public function actionLink( array $links ): array {
		$links[] = '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Upgrade to Pro', 'kafestudio-appointment-booking' ) . '</a>';
		return $links;
	}

	// ------------------------------------------------------------------ banner

	public function banner(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen is shown, read only.
		if ( self::SLUG === $page || get_user_meta( get_current_user_id(), self::HIDE_META, true ) ) {
			return;
		}
		$hide = wp_nonce_url( admin_url( 'admin-post.php?action=ksbd_hide_pro_banner' ), 'ksbd_hide_pro_banner' );
		?>
		<div class="ksbd-banner">
			<div class="ksbd-banner__text">
				<strong><?php esc_html_e( 'Pro version: no more missed appointments that cost you an hour.', 'kafestudio-appointment-booking' ); ?></strong>
				<span><?php esc_html_e( 'Deposit or full payment by card when booking, kept in case of no-show; text message reminder the day before; Google Calendar; waiting list; gift vouchers.', 'kafestudio-appointment-booking' ); ?></span>
			</div>
			<a class="button button-primary" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Discover the Pro version', 'kafestudio-appointment-booking' ); ?></a>
			<a class="ksbd-banner__hide" href="<?php echo esc_url( $hide ); ?>"><?php esc_html_e( 'Hide', 'kafestudio-appointment-booking' ); ?></a>
		</div>
		<?php
	}

	public function hideBanner(): void {
		check_admin_referer( 'ksbd_hide_pro_banner' );
		if ( ! current_user_can( Admin::cap() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'kafestudio-appointment-booking' ), 403 );
		}
		update_user_meta( get_current_user_id(), self::HIDE_META, 1 );
		wp_safe_redirect( wp_get_referer() ?: Admin::url() );
		exit;
	}

	// ------------------------------------------------------------------ page

	public function render(): void {
		?>
		<div class="wrap ksbd-admin">
			<h1><?php esc_html_e( 'Kafé Appointment Booking Pro', 'kafestudio-appointment-booking' ); ?></h1>

			<div class="ksbd-up__hero">
				<h2><?php esc_html_e( 'A missed appointment no longer costs you an hour of turnover', 'kafestudio-appointment-booking' ); ?></h2>
				<p><?php esc_html_e( 'When you work alone, a client who does not come is an hour lost for good. With a deposit paid when booking, clients come, or warn in time.', 'kafestudio-appointment-booking' ); ?></p>
				<span class="ksbd-up__price"><?php esc_html_e( '€99 per year, one site, everything included', 'kafestudio-appointment-booking' ); ?></span><br>
				<a class="button button-primary button-hero" href="<?php echo esc_url( self::pricingUrl() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See the prices and buy', 'kafestudio-appointment-booking' ); ?></a>
			</div>

			<div class="ksbd-up__cols">
				<section class="ksbd-card">
					<h3><?php esc_html_e( 'What the Pro version adds', 'kafestudio-appointment-booking' ); ?></h3>
					<ul class="ksbd-up__list">
						<li><?php esc_html_e( 'Deposit (fixed or percentage) or full payment by card with Stripe when booking. Refunded if the client cancels in time, kept in case of no-show, according to the conditions shown.', 'kafestudio-appointment-booking' ); ?></li>
						<li><?php esc_html_e( 'Text message reminder the day before, with the provider of your choice (Brevo, Twilio, OVHcloud) and your own account.', 'kafestudio-appointment-booking' ); ?></li>
						<li><?php esc_html_e( 'Google Calendar: your personal appointments block the times, and bookings appear in your calendar.', 'kafestudio-appointment-booking' ); ?></li>
						<li><?php esc_html_e( 'Waiting list: clients are told by e-mail as soon as a time becomes free.', 'kafestudio-appointment-booking' ); ?></li>
						<li><?php esc_html_e( 'Gift vouchers accepted as payment (with the plugin “Kafé Gift Vouchers for Stripe”).', 'kafestudio-appointment-booking' ); ?></li>
						<li><?php esc_html_e( 'A step-by-step guide to connect Stripe, text messages and Google Calendar.', 'kafestudio-appointment-booking' ); ?></li>
					</ul>
				</section>
				<section class="ksbd-card">
					<h3><?php esc_html_e( 'Already in your free version', 'kafestudio-appointment-booking' ); ?></h3>
					<ul class="ksbd-up__list ksbd-up__list--free">
						<li><?php esc_html_e( 'Services with duration, price and break time', 'kafestudio-appointment-booking' ); ?></li>
						<li><?php esc_html_e( 'Opening hours, lunch break and holidays', 'kafestudio-appointment-booking' ); ?></li>
						<li><?php esc_html_e( 'Online booking, without WooCommerce', 'kafestudio-appointment-booking' ); ?></li>
						<li><?php esc_html_e( 'Confirmation and reminder e-mails, with the calendar file', 'kafestudio-appointment-booking' ); ?></li>
						<li><?php esc_html_e( 'Cancel or move by link, within your time limit', 'kafestudio-appointment-booking' ); ?></li>
						<li><?php esc_html_e( 'Several practitioners, each with her own agenda, hours and services', 'kafestudio-appointment-booking' ); ?></li>
					</ul>
					<p class="description"><?php esc_html_e( 'None of this goes away: the Pro version installs over this one and keeps your appointments and settings.', 'kafestudio-appointment-booking' ); ?></p>
				</section>
			</div>

			<section class="ksbd-card" id="switch">
				<h3><?php esc_html_e( 'How to switch to the Pro version', 'kafestudio-appointment-booking' ); ?></h3>
				<ol class="ksbd-up__steps">
					<li>
						<strong><?php esc_html_e( 'Download the Pro version.', 'kafestudio-appointment-booking' ); ?></strong>
						<?php
						printf(
							/* translators: %s: link to the customer area of the shop */
							esc_html__( 'The link is in the e-mail received after your purchase, or in your %s.', 'kafestudio-appointment-booking' ),
							'<a href="https://users.freemius.com/" target="_blank" rel="noopener">' . esc_html__( 'customer area', 'kafestudio-appointment-booking' ) . '</a>'
						);
						?>
					</li>
					<li>
						<strong><?php esc_html_e( 'Install it instead of this one.', 'kafestudio-appointment-booking' ); ?></strong>
						<?php esc_html_e( 'Plugins › Add New › Upload Plugin, then “Replace current with uploaded”. Your appointments and settings are kept.', 'kafestudio-appointment-booking' ); ?>
					</li>
					<li>
						<strong><?php esc_html_e( 'Activate it.', 'kafestudio-appointment-booking' ); ?></strong>
						<?php esc_html_e( 'The Pro version opens its own activation screen. A guide then helps you connect Stripe step by step.', 'kafestudio-appointment-booking' ); ?>
					</li>
				</ol>
				<p class="ksbd-up__warn">
					<?php esc_html_e( 'Do not delete this plugin before installing the Pro version: replace it. Your appointments stay in any case, but replacing avoids any interruption of your booking page.', 'kafestudio-appointment-booking' ); ?>
				</p>
			</section>
		</div>
		<?php
	}
}
