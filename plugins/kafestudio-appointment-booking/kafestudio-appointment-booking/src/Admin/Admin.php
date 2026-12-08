<?php
/**
 * « Appointments » menu and what the pages share (notices, styles, checks).
 */

namespace KafeStudio\BookingDeposit\Admin;

defined( 'ABSPATH' ) || exit;

final class Admin {

	public const SLUG = 'ksbd';

	public static function cap(): string {
		return (string) apply_filters( 'ksbd_capability', 'manage_options' );
	}

	public function register(): void {
		add_action( 'admin_menu', [ $this, 'menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'assets' ] );
		( new AgendaPage() )->register();
		( new ServicesPage() )->register();
		( new HoursPage() )->register();
		( new SettingsPage() )->register();
		( new StaffPage() )->register();
	}

	public function menu(): void {
		$cap = self::cap();
		add_menu_page(
			__( 'Appointments', 'kafestudio-appointment-booking' ),
			__( 'Appointments', 'kafestudio-appointment-booking' ),
			$cap,
			self::SLUG,
			[ new AgendaPage(), 'render' ],
			'dashicons-calendar-alt',
			26
		);
		// Same slug as the top-level page: no callback here, or the agenda would be rendered twice.
		add_submenu_page( self::SLUG, __( 'Agenda', 'kafestudio-appointment-booking' ), __( 'Agenda', 'kafestudio-appointment-booking' ), $cap, self::SLUG );
		add_submenu_page( self::SLUG, __( 'Services', 'kafestudio-appointment-booking' ), __( 'Services', 'kafestudio-appointment-booking' ), $cap, 'ksbd-services', [ new ServicesPage(), 'render' ] );
		add_submenu_page( self::SLUG, __( 'Opening hours and time off', 'kafestudio-appointment-booking' ), __( 'Opening hours', 'kafestudio-appointment-booking' ), $cap, 'ksbd-hours', [ new HoursPage(), 'render' ] );
		add_submenu_page( self::SLUG, __( 'Practitioners', 'kafestudio-appointment-booking' ), __( 'Practitioners', 'kafestudio-appointment-booking' ), $cap, StaffPage::PAGE, [ new StaffPage(), 'render' ] );
		add_submenu_page( self::SLUG, __( 'Booking settings', 'kafestudio-appointment-booking' ), __( 'Settings', 'kafestudio-appointment-booking' ), $cap, 'ksbd-settings', [ new SettingsPage(), 'render' ] );
		do_action( 'ksbd_admin_menu', self::SLUG, $cap );
	}

	public function assets( string $hook ): void {
		if ( ! self::isOurScreen() ) {
			return;
		}
		wp_enqueue_style( 'ksbd-admin', KSBD_URL . 'assets/admin.css', [], \KafeStudio\BookingDeposit\Front\Shortcode::ver( 'admin.css' ) );
		wp_enqueue_script( 'ksbd-admin', KSBD_URL . 'assets/admin.js', [], \KafeStudio\BookingDeposit\Front\Shortcode::ver( 'admin.js' ), true );
	}

	public static function isOurScreen(): bool {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		return self::SLUG === $page || str_starts_with( $page, 'ksbd-' );
	}

	public static function url( string $page = self::SLUG, array $args = [] ): string {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . $page ) );
	}

	/** Checks rights and nonce of an admin-post action; stops otherwise. */
	public static function guard( string $action ): void {
		if ( ! current_user_can( self::cap() ) || ! check_admin_referer( $action ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'kafestudio-appointment-booking' ), 403 );
		}
	}

	/** Back to a page with a message. */
	public static function back( string $page, string $type, string $message, array $args = [] ): void {
		set_transient( 'ksbd_notice_' . get_current_user_id(), [ $type, $message ], 60 );
		wp_safe_redirect( self::url( $page, $args ) );
		exit;
	}

	public static function notice(): void {
		$key = 'ksbd_notice_' . get_current_user_id();
		$n   = get_transient( $key );
		if ( is_array( $n ) ) {
			delete_transient( $key );
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $n[0] ), esc_html( $n[1] ) );
		}
	}

	/** Header of every page: title, notice, then what add-ons print (ksbd_admin_header). */
	public static function header( string $title, string $action = '' ): void {
		echo '<div class="wrap ksbd-admin"><h1 class="wp-heading-inline">' . esc_html( $title ) . '</h1>';
		if ( $action ) {
			echo wp_kses( $action, [ 'a' => [ 'href' => [], 'class' => [] ] ] );
		}
		echo '<hr class="wp-header-end">';
		self::notice();
		do_action( 'ksbd_admin_header' );
	}

	public static function footer(): void {
		echo '</div>';
	}

	public static function postUrl(): string {
		return admin_url( 'admin-post.php' );
	}
}
