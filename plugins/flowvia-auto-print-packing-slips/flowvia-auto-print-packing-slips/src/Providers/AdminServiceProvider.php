<?php
/**
 * Admin screens (print queue and printer, settings, logs), plugin-list links and the
 * suggested privacy policy text.
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Providers;

use Flowvia\AutoPrintPackingSlips\Admin\AppPage;
use Flowvia\AutoPrintPackingSlips\Admin\SettingsPage;
use Flowvia\AutoPrintPackingSlips\Framework\Admin\LogsPage;
use Flowvia\AutoPrintPackingSlips\Framework\ServiceProvider;

defined( 'ABSPATH' ) || exit;

final class AdminServiceProvider extends ServiceProvider {

	public function boot(): void {
		if ( ! is_admin() ) {
			return;
		}

		$app = new AppPage( $this->plugin );
		$app->register();
		// Settings and Logs are registered under WooCommerce like the main screen, so WordPress
		// opens the WooCommerce menu on them. Their own menu lines are hidden: they are shown as
		// tabs next to Print queue and Printer, and the menu keeps one "Auto Print – Packing Slips" item.
		$settings = new SettingsPage( $this->plugin, $app->parent() );
		$settings->register();
		$logs = new LogsPage( $this->plugin, $app->parent() );
		$logs->register();

		$tab_pages = array(
			$settings->slug() => 'settings',
			$logs->slug()     => 'logs',
		);
		$current   = static function () use ( $tab_pages ): string {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen check.
			$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
			return $tab_pages[ $page ] ?? '';
		};
		add_action(
			'admin_enqueue_scripts',
			static function () use ( $tab_pages ): void {
				$selectors = array();
				foreach ( array_keys( $tab_pages ) as $slug ) {
					$selectors[] = '#adminmenu a[href="admin.php?page=' . sanitize_key( $slug ) . '"]';
				}
				wp_add_inline_style( 'admin-menu', implode( ', ', $selectors ) . ' { display: none; }' );
			}
		);
		// On Settings and Logs, mark "Auto Print – Packing Slips" as the current menu item.
		add_filter(
			'submenu_file',
			static fn( $submenu_file ) => '' !== $current() ? $app->slug() : $submenu_file,
			PHP_INT_MAX
		);
		// Browser tab title: "Packing Slips Settings" instead of just "Settings".
		add_filter(
			'admin_title',
			static fn( $admin_title ) => '' !== $current() ? $app->title() . ' ' . $admin_title : $admin_title
		);
		add_action(
			'flowvia_auto_print_packing_slips_after_page_header',
			static function ( $page ) use ( $app, $tab_pages ): void {
				$active = $tab_pages[ $page->slug() ] ?? '';
				if ( '' !== $active ) {
					self::tabs( $app, $active );
				}
			}
		);

		add_filter(
			'plugin_action_links_' . $this->plugin->basename(),
			static function ( array $links ) use ( $app, $settings ): array {
				array_unshift(
					$links,
					sprintf( '<a href="%s">%s</a>', esc_url( $app->url() ), esc_html__( 'Open', 'flowvia-auto-print-packing-slips' ) ),
					sprintf( '<a href="%s">%s</a>', esc_url( $settings->url() ), esc_html__( 'Settings', 'flowvia-auto-print-packing-slips' ) )
				);
				return $links;
			}
		);

		add_action( 'admin_init', array( $this, 'privacy_policy' ) );
	}

	/** The same tabs as on the Packing Slips screen, for the Settings and Logs screens. */
	private static function tabs( AppPage $app, string $active ): void {
		$tabs = array(
			'queue'    => array( $app->url() . '#queue', 'list-view', __( 'Print queue', 'flowvia-auto-print-packing-slips' ) ),
			'printers' => array( $app->url() . '#printers', 'printer', __( 'Printer', 'flowvia-auto-print-packing-slips' ) ),
			'settings' => array( $app->settings_url(), 'admin-generic', __( 'Settings', 'flowvia-auto-print-packing-slips' ) ),
			'logs'     => array( $app->logs_url(), 'media-text', __( 'Logs', 'flowvia-auto-print-packing-slips' ) ),
		);
		echo '<nav class="nav-tab-wrapper fv-page-tabs">';
		foreach ( $tabs as $key => $tab ) {
			printf(
				'<a href="%1$s" class="nav-tab%2$s"%3$s><span class="dashicons dashicons-%4$s" aria-hidden="true"></span>%5$s</a>',
				esc_url( $tab[0] ),
				$key === $active ? ' nav-tab-active' : '',
				$key === $active ? ' aria-current="page"' : '',
				esc_attr( $tab[1] ),
				esc_html( $tab[2] )
			);
		}
		echo '</nav>';
	}

	/** Suggested text for Settings → Privacy → Policy Guide. */
	public function privacy_policy(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$content = '<p class="privacy-policy-tutorial">' . esc_html__( 'Flowvia Auto Print – Packing Slips emails a packing slip for each order to the shop\'s printer. The printer maker\'s cloud service (e.g. Epson Connect or HP ePrint) receives the email and prints it, so mention that service in your policy.', 'flowvia-auto-print-packing-slips' ) . '</p>'
			. '<strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'flowvia-auto-print-packing-slips' ) . ' </strong>'
			. '<p>' . esc_html__( 'When you place an order, we print a packing slip with your name, contact details, addresses, order note and the items you ordered, so that we can pack your order. The packing slip is sent to our printer through the printer maker\'s print service. A copy is stored on our website so that it can be printed again if needed. Finished jobs are removed by daily cleanup after the configured retention period (30 days by default). Unfinished jobs remain until resolved or manually deleted. A marker that prevents repeated automatic printing remains on the order. Copies held by email and printer services follow their own retention policies.', 'flowvia-auto-print-packing-slips' ) . '</p>';
		wp_add_privacy_policy_content( $this->plugin->name(), wp_kses_post( $content ) );
	}
}
