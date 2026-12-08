<?php
/**
 * Centralized dependency loader.
 *
 * @package Zeventra_Event_Builder
 */

namespace Zeventra;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads plugin PHP dependencies in the established bootstrap order.
 */
class Dependencies {

	/**
	 * Constructor — load all dependencies immediately.
	 */
	public function __construct() {
		$this->load_dependencies();
	}

	/**
	 * Orchestrate dependency groups.
	 *
	 * @return void
	 */
	public function load_dependencies() {
		$this->load_vendor();
		$this->load_helpers();
		$this->load_cpts();
		$this->load_core();
		$this->load_bookings();
		$this->load_rsvp();
		$this->load_admins();
	}

	/**
	 * Composer autoload (Dompdf + related). Stripe uses its own init path.
	 *
	 * @return void
	 */
	public function load_vendor() {
		$autoload = ZEVENTRA_PLUGIN_DIR . 'booking-system/vendor/autoload.php';

		if ( file_exists( $autoload ) ) {
			require_once $autoload;
		}
	}

	/**
	 * Shared helpers, functions, auth shortcodes, sidebar widget.
	 *
	 * @return void
	 */
	public function load_helpers() {
		$files = array(
			'includes/helper/Helper.php',
			'inc/helper/class-event-query-helper.php',
			'inc/helper/eb-meta-helper.php',
			'inc/helper/eb-recurrence-helper.php',
			'inc/helper/eb-recurrence-daily-migration.php',
			'includes/Functions.php',
			'includes/PageTitle.php',
			'includes/membership/Login.php',
			'includes/membership/Register.php',
			'includes/sidebar-widgets/event-search.php',
			'includes/sidebar-widgets/latest-events.php',
			'includes/sidebar-widgets/event-location.php',
			'includes/sidebar-widgets/event-organizer.php',
			'includes/sidebar-widgets/event-details.php',
			'includes/sidebar-widgets/event-speaker.php',
			'includes/sidebar-widgets/event-tickect.php',
			'includes/sidebar-widgets/event-countdown.php',
			'includes/sidebar-widgets/monthly-events-calendar.php',
			'includes/Sidebar.php',
		);

		$this->require_files( $files );
	}

	/**
	 * Event CPTs and taxonomies.
	 *
	 * @return void
	 */
	public function load_cpts() {
		$cpts = array(
			'post-types' => array( 'event', 'schedule' ),
			'taxonomies' => array( 'category', 'tag', 'label', 'organizer', 'location', 'speaker' ),
		);

		foreach ( $cpts as $type => $files ) {
			foreach ( $files as $file ) {
				$this->require_file( 'cpts/' . $type . '/' . $file . '.php' );
			}
		}
	}

	/**
	 * Frontend templates, AJAX, shortcodes, privacy, event meta settings.
	 *
	 * @return void
	 */
	public function load_core() {
		$files = array(
			'includes/elementor/Elementor.php',
			'classes/class-event-templates.php',
			'classes/class-event-single.php',
			'includes/AjaxHandlers.php',
			'includes/ajax/class-frontend-ajax.php',
			'includes/ajax/class-grid-view.php',
			'includes/ajax/class-list-view.php',
			'includes/Shortcodes.php',
			'includes/Privacy.php',
			'includes/map/class-events-map.php',
			'includes/map/class-single-map.php',
			'includes/archive/class-archive-filters.php',
		);

		$this->require_files( $files );

		if ( class_exists( 'Zeventra_EB_Events_Map' ) ) {
			new \Zeventra_EB_Events_Map();
		}

		if ( class_exists( '\Zeventra_EB_Frontend_Ajax' ) ) {
			\Zeventra_EB_Frontend_Ajax::init();
		}

		if ( class_exists( '\Zeventra_EB_Grid_View' ) ) {
			\Zeventra_EB_Grid_View::init();
		}

		if ( class_exists( '\Zeventra_EB_List_View' ) ) {
			\Zeventra_EB_List_View::init();
		}

		if ( class_exists( 'Zeventra_EB_Archive_Filters' ) ) {
			\Zeventra_EB_Archive_Filters::init();
		}
	}

	/**
	 * Full booking system.
	 *
	 * Loaded on every request (not gated by is_admin): booking forms, payments,
	 * Stripe webhooks, emails, QR/PDF, cleanup/cron, and CPTs must be available
	 * for frontend POST, AJAX, REST, cron, and payment-return contexts.
	 *
	 * Admin-only booking UI files are also loaded here to preserve the previous
	 * always-on include list and avoid missing admin-post handlers.
	 *
	 * @return void
	 */
	public function load_bookings() {
		$files = array(
			// Helpers first (capacity, QR, core check-in).
			'booking-system/helpers/class-booking-functions.php',
			'booking-system/helpers/class-booking-pages.php',
			'booking-system/helpers/class-booking-core.php',
			'booking-system/helpers/class-qr-checkin-result.php',
			'booking-system/helpers/class-booking-qr.php',
			'booking-system/helpers/class-attendee-qr.php',

			// Booking CPTs.
			'booking-system/post-types/zozo-booking-cpt.php',
			'booking-system/post-types/class-attendee-cpt.php',
			'booking-system/post-types/class-coupon-cpt.php',

			// Payments: Gateway before Stripe (extends).
			'booking-system/payments/class-booking-gateway-abstract.php',
			'booking-system/payments/class-booking-payment.php',
			'booking-system/payments/class-booking-coupon.php',
			'booking-system/payments/class-booking-stripe.php',
			'booking-system/payments/class-booking-stripe-webhook.php',
			'booking-system/payments/class-booking-paypal.php',
			'booking-system/payments/class-booking-paypal-webhook.php',
			'booking-system/payments/class-booking-ticket-pdf.php',
			'booking-system/payments/class-attendee-ticket-pdf.php',
			'booking-system/payments/class-payment-success-page.php',

			// Frontend booking/payment UI.
			'booking-system/frontend/class-attendee-fields.php',
			'booking-system/frontend/class-event-booking-form.php',
			'booking-system/frontend/class-event-payment-page.php',

			// Emails (hooks zozo_booking_created on frontend too).
			'booking-system/admin/class-booking-email.php',

			// Cleanup / cron / admin-post.
			'booking-system/class-booking-cleanup.php',

			// Admin booking UI + dashboard (safe always; hooks are admin-scoped).
			'booking-system/admin/class-booking-admin-metabox.php',
			'booking-system/admin/class-booking-payment-status-metabox.php',
			'booking-system/admin/class-event-booking-metabox.php',
			'booking-system/admin/class-event-attendees-metabox.php',
			'booking-system/admin/class-booking-csv-export.php',
			'booking-system/admin/dashboard/class-booking-dashboard-stats.php',
			'booking-system/admin/dashboard/class-booking-dashboard-chart.php',
			'booking-system/admin/dashboard/class-booking-dashboard-export.php',
			'booking-system/admin/dashboard/class-booking-dashboard.php',
		);

		$this->require_files( $files );
	}

	/**
	 * RSVP module (independent of bookings / tickets / capacity).
	 *
	 * Always loaded: public AJAX form + confirmation emails must work on frontend.
	 *
	 * @return void
	 */
	public function load_rsvp() {
		$files = array(
			'rsvp/class-rsvp-cpt.php',
			'rsvp/class-rsvp-email.php',
			'rsvp/class-rsvp-form.php',
			'rsvp/class-rsvp-admin.php',
		);

		$this->require_files( $files );
	}

	/**
	 * wp-admin UI classes (menus, plugin options, event metaboxes).
	 *
	 * Uses is_admin() which is also true for admin-ajax.php.
	 *
	 * @return void
	 */
	public function load_admins() {
		if ( ! is_admin() ) {
			return;
		}

		$files = array(
			'admin/class-zozo-admin.php',
			'admin/deactivation-feedback/class-zeventra-deactivation-feedback.php',
			'admin/plugin-options/class-plugin-options.php',
			'admin/metabox/metabox-contents.php',
			'admin/metabox/meta-single-layouts.php',
		);

		$this->require_files( $files );
	}

	/**
	 * Require a list of plugin-relative files.
	 *
	 * @param array $files Relative paths.
	 * @return void
	 */
	private function require_files( $files ) {
		foreach ( $files as $file ) {
			$this->require_file( $file );
		}
	}

	/**
	 * Require one plugin-relative file.
	 *
	 * Required plugin files must exist. Vendor autoload is handled separately
	 * as optional (file_exists there only).
	 *
	 * @param string $relative Relative path from plugin root.
	 * @return void
	 */
	private function require_file( $relative ) {
		$path = ZEVENTRA_PLUGIN_DIR . ltrim( $relative, '/\\' );

		if ( ! file_exists( $path ) ) {
			return;
		}

		require_once $path;
	}
}

new Dependencies();
