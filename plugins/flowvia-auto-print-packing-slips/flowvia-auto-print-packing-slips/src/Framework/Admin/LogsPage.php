<?php
/**
 * Log viewer: pick a day, see the newest lines, download or clear. Logs are stored in the database.
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Framework\Admin;

use Flowvia\AutoPrintPackingSlips\Framework\Plugin;

defined( 'ABSPATH' ) || exit;

final class LogsPage extends AdminPage {

	private const MAX_LINES = 500;

	public function __construct( Plugin $plugin, private string $parent_slug ) {
		parent::__construct( $plugin );
	}

	public function slug(): string {
		return $this->plugin->slug() . '-logs';
	}

	public function title(): string {
		return __( 'Logs', 'flowvia-auto-print-packing-slips' );
	}

	public function menu_title(): string {
		return __( 'Packing Slips Logs', 'flowvia-auto-print-packing-slips' );
	}

	public function parent(): string {
		return $this->parent_slug;
	}

	public function load(): void {
		parent::load();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked in download().
		if ( isset( $_GET['download'] ) ) {
			$this->download();
		}
	}

	public function render(): void {
		$logger   = $this->plugin->logger();
		$days     = $logger->days();
		$selected = isset( $_GET['file'] ) ? self::day_param( wp_unslash( $_GET['file'] ) ) : ( $days[0] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read-only selection, sanitized in day_param().
		$selected = in_array( $selected, $days, true ) ? $selected : ( $days[0] ?? '' );
		$lines    = '' !== $selected ? $logger->read( $selected, self::MAX_LINES ) : array();

		$this->plugin->view()->display(
			'framework/logs',
			array(
				'flowvia_auto_print_packing_slips_page'      => $this,
				'flowvia_auto_print_packing_slips_title'     => $this->plugin->name() . ' – ' . $this->title(),
				'flowvia_auto_print_packing_slips_files'     => $days,
				'flowvia_auto_print_packing_slips_selected'  => $selected,
				'flowvia_auto_print_packing_slips_lines'     => $lines,
				'flowvia_auto_print_packing_slips_max_lines' => self::MAX_LINES,
			)
		);
	}

	public function nonce_html(): void {
		$this->nonce();
	}

	public function download_url( string $file ): string {
		return wp_nonce_url( $this->url( array( 'download' => $file ) ), $this->nonce_action() . '_download' );
	}

	protected function handle_post(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in load().
		if ( isset( $_POST['clear_logs'] ) ) {
			$this->plugin->logger()->delete_all();
			$this->plugin->notices()->flash( __( 'Logs deleted.', 'flowvia-auto-print-packing-slips' ) );
		}
		$this->redirect_back();
	}

	private function download(): void {
		check_admin_referer( $this->nonce_action() . '_download' );
		if ( ! current_user_can( $this->capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'flowvia-auto-print-packing-slips' ), 403 );
		}
		$day = self::day_param( wp_unslash( $_GET['download'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in day_param().
		if ( ! in_array( $day, $this->plugin->logger()->days(), true ) ) {
			wp_die( esc_html__( 'Log file not found.', 'flowvia-auto-print-packing-slips' ), 404 );
		}
		$lines = $this->plugin->logger()->read( $day );
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $this->plugin->slug() . '-' . $day . '"' );
		echo $lines ? implode( PHP_EOL, $lines ) . PHP_EOL : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain-text download.
		exit;
	}

	/** A day name ("YYYY-MM-DD.log") from the request; anything else becomes an empty string. */
	private static function day_param( $value ): string {
		$value = sanitize_text_field( (string) $value );
		return preg_match( '/^\d{4}-\d{2}-\d{2}\.log$/D', $value ) ? $value : '';
	}
}
