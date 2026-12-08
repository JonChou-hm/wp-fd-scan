<?php

namespace Neuroon\Connector\Admin;

use Neuroon\Connector\Backfill\OrderHistory;
use Neuroon\Connector\Backfill\Pace;
use Neuroon\Connector\Consent\MerchantSwitch;

defined( 'ABSPATH' ) || exit;

final class HistoryCard {
	private const ACTIONS = array( 'start', 'pause', 'resume', 'cancel' );
	private const NONCE   = 'nrn_connector_nonce';

	private $history;
	private $merchant;
	private $actions;

	public function __construct( OrderHistory $history, MerchantSwitch $merchant, HistoryActions $actions ) {
		$this->history  = $history;
		$this->merchant = $merchant;
		$this->actions  = $actions;
	}

	public function boot( Admin $admin ): void {
		add_action(
			'init',
			function () use ( $admin ) {
				$admin->add_section( 'history', __( 'Order history', 'neuroon-connector' ), array( $this, 'render' ) );
			},
			4
		);
		foreach ( self::ACTIONS as $action ) {
			add_action(
				'admin_post_nrn_connector_history_' . $action,
				function () use ( $admin, $action ) {
					$admin->guard( 'nrn_connector_history_' . $action );
					$admin->finish( call_user_func( array( $this->actions, $action ) ) );
				}
			);
		}
	}

	public function render(): void {
		if ( ! $this->merchant->is_on() ) {
			echo '<p>' . esc_html__( 'Turn on the store-data switch to import the order history.', 'neuroon-connector' ) . '</p>';
			return;
		}
		$state = $this->history->state();
		switch ( $state['status'] ) {
			case OrderHistory::RUNNING:
				$this->line_running( $state );
				$this->button( 'pause', __( 'Pause', 'neuroon-connector' ) );
				$this->cancel_button();
				break;
			case OrderHistory::WAITING:
				$this->line_waiting( $state );
				$this->button( 'pause', __( 'Pause', 'neuroon-connector' ) );
				$this->cancel_button();
				break;
			case OrderHistory::PAUSED:
				echo '<p role="status">' . esc_html__( 'Paused. Nothing is sent until you resume it.', 'neuroon-connector' ) . '</p>';
				$this->button( 'resume', __( 'Resume', 'neuroon-connector' ) );
				$this->cancel_button();
				break;
			case OrderHistory::STOPPED:
				/* translators: %s: sentence saying why the import stopped */
				echo '<p role="status">' . esc_html( sprintf( __( 'Stopped. %s Fix it and resume.', 'neuroon-connector' ), HistoryTexts::reason( (string) $state['reason'] ) ) ) . '</p>';
				$this->button( 'resume', __( 'Resume', 'neuroon-connector' ) );
				$this->cancel_button();
				break;
			case OrderHistory::COMPLETED:
				/* translators: 1: orders reviewed, 2: facts sent */
				echo '<p role="status">' . esc_html( sprintf( __( 'Completed: %1$s orders reviewed, %2$s facts sent.', 'neuroon-connector' ), (string) $state['scanned'], (string) $state['emitted'] ) ) . '</p>';
				$this->button( 'start', __( 'Import again', 'neuroon-connector' ) );
				break;
			default:
				if ( OrderHistory::CANCELLED === $state['status'] ) {
					echo '<p role="status">' . esc_html__( 'Cancelled.', 'neuroon-connector' ) . '</p>';
				}
				$this->intro();
				$this->button( 'start', __( 'Import the last 24 months', 'neuroon-connector' ) );
		}
	}

	private function intro(): void {
		/* translators: %d: orders per minute */
		echo '<p>' . esc_html( sprintf( __( 'Send Neuroon the orders of the last 24 months, with their original dates, so that reports and segments start with history. It runs slowly on purpose (about %d orders per minute) and you can pause or cancel it at any time.', 'neuroon-connector' ), Pace::rate( null ) ) ) . '</p>';
	}

	private function line_running( array $state ): void {
		/* translators: 1: percentage of the period covered, 2: orders reviewed, 3: facts sent */
		echo '<p role="status">' . esc_html( sprintf( __( 'Running: %1$s of the period covered, %2$s orders reviewed, %3$s facts sent.', 'neuroon-connector' ), $this->percentage(), (string) $state['scanned'], (string) $state['emitted'] ) ) . '</p>';
	}

	private function line_waiting( array $state ): void {
		/* translators: 1: percentage of the period covered, 2: orders reviewed, 3: facts sent, 4: sentence saying why the import waits */
		echo '<p role="status">' . esc_html( sprintf( __( 'Waiting: %1$s of the period covered, %2$s orders reviewed, %3$s facts sent. %4$s', 'neuroon-connector' ), $this->percentage(), (string) $state['scanned'], (string) $state['emitted'], HistoryTexts::reason( (string) $state['reason'] ) ) ) . '</p>';
	}

	private function percentage(): string {
		return (int) round( $this->history->progress() * 100 ) . ' %';
	}

	private function cancel_button(): void {
		$this->button( 'cancel', __( 'Cancel the import', 'neuroon-connector' ) );
	}

	private function button( string $action, string $label ): void {
		$name = 'nrn_connector_history_' . $action;
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( $name ) . '" />';
		echo '<input type="hidden" name="' . esc_attr( self::NONCE ) . '" value="' . esc_attr( wp_create_nonce( $name ) ) . '" />';
		echo '<p><button type="submit" class="button">' . esc_html( $label ) . '</button></p>';
		echo '</form>';
	}
}
