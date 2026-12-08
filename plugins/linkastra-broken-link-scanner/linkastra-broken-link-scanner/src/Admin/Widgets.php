<?php
/**
 * WordPress Dashboard widget and optional admin-bar counter.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Admin;

use Linkastra\BrokenLinkScanner\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dashboard widget + admin-bar node. Both read cached counts (Status::cached_counts()).
 */
final class Widgets {

	/** Widget ID. */
	const WIDGET_ID = 'linkastra_bls_widget';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'wp_dashboard_setup', array( $this, 'add_widget' ) );
		add_action( 'admin_bar_menu', array( $this, 'admin_bar' ), 90 );
	}

	/**
	 * Add the Dashboard widget (if enabled and allowed).
	 *
	 * @return void
	 */
	public function add_widget() {
		if ( ! Settings::get( 'dashboard_widget' ) || ! current_user_can( AdminPage::capability() ) ) {
			return;
		}

		wp_add_dashboard_widget( self::WIDGET_ID, __( 'Broken links (Linkastra)', 'linkastra-broken-link-scanner' ), array( $this, 'render_widget' ) );
	}

	/**
	 * Render the Dashboard widget.
	 *
	 * @return void
	 */
	public function render_widget() {
		$data   = Status::cached_counts();
		$counts = $data['counts'];

		if ( ! $data['job_id'] ) {
			echo '<p>' . esc_html__( 'No scan has run yet.', 'linkastra-broken-link-scanner' ) . '</p>';
			echo '<p><a class="button button-primary" href="' . esc_url( add_query_arg( 'page', AdminPage::SLUG, admin_url( 'tools.php' ) ) ) . '">' . esc_html__( 'Start your first scan', 'linkastra-broken-link-scanner' ) . '</a></p>';
			return;
		}

		echo '<ul class="linkastra-widget-counts">';
		foreach ( array( 'broken', 'server_error', 'blocked', 'unverified' ) as $status ) {
			$n = isset( $counts[ $status ] ) ? (int) $counts[ $status ] : 0;
			printf(
				'<li><a href="%1$s"><strong>%2$s</strong> %3$s</a></li>',
				esc_url( DashboardTab::results_url( $status ) ),
				esc_html( number_format_i18n( $n ) ),
				esc_html( Labels::status( $status ) )
			);
		}
		echo '</ul>';

		$status = Status::snapshot();
		if ( $status['active'] ) {
			echo '<p>' . esc_html( $status['state_label'] ) . '</p>';
		} elseif ( $status['last'] ) {
			/* translators: %s: date and time. */
			echo '<p>' . esc_html( sprintf( __( 'Last scan: %s', 'linkastra-broken-link-scanner' ), $status['last']['finished'] ) ) . '</p>';
		}

		echo '<p><a href="' . esc_url( add_query_arg( 'page', AdminPage::SLUG, admin_url( 'tools.php' ) ) ) . '">' . esc_html__( 'Open the report', 'linkastra-broken-link-scanner' ) . '</a></p>';
	}

	/**
	 * Admin-bar counter (admin screens only, opt-in, capability-gated).
	 *
	 * @param \WP_Admin_Bar $bar Admin bar.
	 * @return void
	 */
	public function admin_bar( $bar ) {
		if ( ! is_admin() || ! Settings::get( 'admin_bar_counter' ) || ! current_user_can( AdminPage::capability() ) ) {
			return;
		}

		$data   = Status::cached_counts();
		$broken = isset( $data['counts']['broken'] ) ? (int) $data['counts']['broken'] : 0;

		$bar->add_node(
			array(
				'id'    => 'linkastra-bls',
				/* translators: %s: number of broken links. */
				'title' => esc_html( sprintf( __( 'Broken links: %s', 'linkastra-broken-link-scanner' ), number_format_i18n( $broken ) ) ),
				'href'  => DashboardTab::results_url( 'broken' ),
			)
		);
	}
}
