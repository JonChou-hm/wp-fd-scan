<?php

namespace Neuroon\Connector\Admin;

use Neuroon\Connector\Backfill\OrderHistory;

defined( 'ABSPATH' ) || exit;

final class HistoryActions {
	private $history;

	public function __construct( OrderHistory $history ) {
		$this->history = $history;
	}

	public function start(): array {
		$result = $this->history->start();
		if ( '' === $result['reason'] ) {
			return $this->notice( 'success', __( 'The import started.', 'neuroon-connector' ) );
		}
		if ( 'already_running' === $result['reason'] ) {
			return $this->notice( 'info', HistoryTexts::reason( 'already_running' ) );
		}
		/* translators: %s: sentence saying why the import cannot start */
		return $this->notice( 'error', sprintf( __( 'The import cannot start. %s', 'neuroon-connector' ), HistoryTexts::reason( $result['reason'] ) ) );
	}

	public function pause(): array {
		$this->history->pause();
		return $this->notice( 'success', __( 'The import is paused.', 'neuroon-connector' ) );
	}

	public function resume(): array {
		$result = $this->history->resume();
		if ( '' !== $result['reason'] ) {
			/* translators: %s: sentence saying why the import cannot continue */
			return $this->notice( 'error', sprintf( __( 'The import cannot continue. %s', 'neuroon-connector' ), HistoryTexts::reason( $result['reason'] ) ) );
		}
		return $this->notice( 'success', __( 'The import continues.', 'neuroon-connector' ) );
	}

	public function cancel(): array {
		$this->history->cancel();
		return $this->notice( 'success', __( 'The import was cancelled.', 'neuroon-connector' ) );
	}

	private function notice( string $type, string $message ): array {
		return array(
			'type'    => $type,
			'message' => $message,
		);
	}
}
