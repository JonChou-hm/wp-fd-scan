<?php
/** Admin log presentation and sanitized export. */

namespace CepCerto\Presentation\Admin;

use CepCerto\Application\Log\LogReaderService;

final class LogController {
	/** @var LogReaderService */
	private $reader;

	public function __construct( LogReaderService $reader ) {
		$this->reader = $reader;
	}

	public function register() {
		add_action( 'admin_post_cepcerto_download_log', array( $this, 'download' ) );
	}

	public function render() {
		$minutes = isset( $_GET['minutes'] ) ? absint( wp_unslash( $_GET['minutes'] ) ) : 10; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$minutes = min( max( 1, $minutes ), 10080 );
		$view    = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'table'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$view    = in_array( $view, array( 'table', 'raw' ), true ) ? $view : 'table';
		$result  = $this->reader->recent( $minutes );
		$base    = add_query_arg( array( 'page' => 'cepcerto', 'tab' => 'logs' ), admin_url( 'admin.php' ) );
		$model   = array(
			'minutes' => $minutes,
			'view' => $view,
			'rows' => $result['rows'],
			'raw' => $result['raw'],
			'table_url' => add_query_arg( array( 'minutes' => $minutes, 'view' => 'table' ), $base ),
			'raw_url' => add_query_arg( array( 'minutes' => $minutes, 'view' => 'raw' ), $base ),
			'download_url' => wp_nonce_url( admin_url( 'admin-post.php?action=cepcerto_download_log' ), 'cepcerto_download_log' ),
		);
		$view_file = CEPCERTO_PLUGIN_DIR . 'views/admin/logs.php';
		if ( is_readable( $view_file ) ) {
			require $view_file;
		}
	}

	public function download() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Sem permissão.', 'cepcerto' ) );
		}
		check_admin_referer( 'cepcerto_download_log' );
		$export = $this->reader->export();
		if ( ! $export['file'] ) {
			wp_die( esc_html__( 'Arquivo de log não encontrado.', 'cepcerto' ) );
		}
		$content = (string) $export['content'];
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=cepcerto-sanitized-' . basename( (string) $export['file'] ) );
		header( 'Content-Length: ' . strlen( $content ) );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain-text attachment sanitized by the application service.
		echo $content;
		exit;
	}
}
