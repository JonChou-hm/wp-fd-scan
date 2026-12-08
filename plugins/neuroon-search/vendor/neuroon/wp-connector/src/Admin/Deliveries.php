<?php

namespace Neuroon\Connector\Admin;

use Neuroon\Connector\Capabilities\Capabilities;
use Neuroon\Connector\State\Fact;
use Neuroon\Connector\Tracker\FactRegistry;
use Neuroon\Connector\Tracker\Tracker;
use Neuroon\Connector\Transport\ChannelState;

defined( 'ABSPATH' ) || exit;

final class Deliveries {
	const STYLE_HANDLE = 'neuroon-connector-deliveries';

	private const LAST  = 'nrn_connector_last_delivery';
	private const LIMIT = 10;

	private $facts;
	private $tracker;
	private $channel;
	private $capabilities;

	public function __construct( FactRegistry $facts, Tracker $tracker, ChannelState $channel, Capabilities $capabilities ) {
		$this->facts        = $facts;
		$this->tracker      = $tracker;
		$this->channel      = $channel;
		$this->capabilities = $capabilities;
	}

	public function boot( Admin $admin ): void {
		add_action(
			'init',
			function () use ( $admin ) {
				$admin->add_section( 'deliveries', __( 'Deliveries', 'neuroon-connector' ), array( $this, 'render' ), true );
			},
			3
		);
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_styles' ) );
	}

	public function enqueue_styles( string $hook ): void {
		if ( false === strpos( $hook, Menu::PARENT ) ) {
			return;
		}
		wp_enqueue_style( self::STYLE_HANDLE, plugins_url( 'assets/deliveries.css', dirname( __DIR__, 2 ) . '/composer.json' ), array(), null );
	}

	public function render(): void {
		$this->render_channel();
		$this->render_facts();
		$this->render_last();
		$this->render_reconciliation();
		$this->render_problems();
	}

	private function render_reconciliation(): void {
		$last = get_option( 'nrn_connector_last_reconciliation', null );
		if ( ! is_array( $last ) ) {
			return;
		}
		$reason = isset( $last['reason'] ) ? (string) $last['reason'] : '';
		echo '<p>' . esc_html(
			sprintf(
				/* translators: 1: end of the window, 2: part number, 3: result of the run */
				__( 'Daily reconciliation: window ending %1$s, part %2$s: %3$s.', 'neuroon-connector' ),
				isset( $last['window_end'] ) ? (string) $last['window_end'] : '',
				isset( $last['part'] ) ? (string) $last['part'] : '',
				DeliveryTexts::reconciliation( isset( $last['outcome'] ) ? (string) $last['outcome'] : '' )
			)
		);
		if ( '' !== $reason ) {
			echo ' ' . esc_html( DeliveryTexts::reconciliation_reason( $reason, (string) $this->capabilities->min_version() ) ) . ' <code>' . esc_html( $reason ) . '</code>';
		}
		echo '</p>';
	}

	private function render_channel(): void {
		$reason = $this->channel->reason();
		if ( null !== $reason ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( $this->channel_text( $reason ) ) . '</p></div>';
		}
	}

	private function render_facts(): void {
		$state_titles = array(
			Fact::QUEUED => __( 'Queued', 'neuroon-connector' ),
			Fact::SENT   => __( 'Sent', 'neuroon-connector' ),
			Fact::FAILED => __( 'Failed', 'neuroon-connector' ),
			Fact::HELD   => __( 'Held', 'neuroon-connector' ),
		);
		$status_title = __( 'Status', 'neuroon-connector' );
		echo '<div class="neuroon-deliveries-scroll"><table class="widefat striped neuroon-deliveries-table"><caption class="screen-reader-text">' . esc_html__( 'How many facts are in each state', 'neuroon-connector' ) . '</caption><thead><tr>';
		foreach ( array_merge( array( __( 'Fact', 'neuroon-connector' ) ), array_values( $state_titles ), array( $status_title ) ) as $title ) {
			echo '<th scope="col">' . esc_html( $title ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $this->facts->all() as $type => $fact ) {
			$counts   = $fact->states()->counts();
			$decision = $this->tracker->decide( $fact );
			echo '<tr><td>';
			$this->render_fact_cell( (string) $type );
			echo '</td>';
			foreach ( $state_titles as $state => $title ) {
				echo '<td data-label="' . esc_attr( $title ) . '">' . esc_html( (string) ( isset( $counts[ $state ] ) ? $counts[ $state ] : 0 ) ) . '</td>';
			}
			echo '<td data-label="' . esc_attr( $status_title ) . '">' . esc_html( $decision->allowed() ? __( 'Working', 'neuroon-connector' ) : DeliveryTexts::decision( $decision->reason(), (string) $this->capabilities->min_version() ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	private function render_last(): void {
		$last = get_option( self::LAST, null );
		if ( ! is_array( $last ) ) {
			echo '<p>' . esc_html__( 'Nothing has been delivered yet.', 'neuroon-connector' ) . '</p>';
			return;
		}
		$type    = isset( $last['type'] ) ? (string) $last['type'] : '';
		$outcome = isset( $last['outcome'] ) ? (string) $last['outcome'] : '';
		echo '<p title="' . esc_attr( $type . ' · ' . $outcome ) . '">' . esc_html(
			sprintf(
				/* translators: 1: name of the fact, 2: fact reference, 3: moment, 4: result of the delivery */
				__( 'Last delivery: %1$s %2$s at %3$s. Result: %4$s.', 'neuroon-connector' ),
				DeliveryTexts::fact( $type ),
				isset( $last['ref'] ) ? (string) $last['ref'] : '',
				isset( $last['at'] ) ? (string) $last['at'] : '',
				DeliveryTexts::delivery_outcome( $outcome )
			)
		) . '</p>';
		if ( '' !== $outcome ) {
			echo '<p class="description">' . esc_html(
				sprintf(
					/* translators: %s: raw outcome code of the last delivery, for support */
					__( 'Outcome code: %s', 'neuroon-connector' ),
					$outcome
				)
			) . '</p>';
		}
	}

	private function render_problems(): void {
		foreach ( $this->facts->all() as $type => $fact ) {
			$rows = $fact->states()->recent( array( Fact::FAILED, Fact::HELD ), self::LIMIT );
			if ( array() === $rows ) {
				continue;
			}
			echo '<h3>';
			$this->render_fact_cell( (string) $type );
			echo '</h3><ul>';
			foreach ( $rows as $row ) {
				echo '<li>' . esc_html( $row['ref'] . ' · ' . DeliveryTexts::state( $row['state'] ) . ' · ' );
				$this->render_reason( $row['reason'] );
				echo esc_html( ' · ' . $row['at'] ) . '</li>';
			}
			echo '</ul>';
		}
	}

	private function render_fact_cell( string $type ): void {
		echo esc_html( DeliveryTexts::fact( $type ) ) . ' <code>' . esc_html( $type ) . '</code>';
	}

	private function render_reason( string $reason ): void {
		echo esc_html( DeliveryTexts::reason( $reason ) );
		if ( '' !== $reason ) {
			echo ' <code>' . esc_html( $reason ) . '</code>';
		}
	}

	private function channel_text( string $reason ): string {
		switch ( $reason ) {
			case 'http_401':
				return __( 'Neuroon does not recognise the API key of this store. Nothing is sent and nothing is lost: reconnect the store.', 'neuroon-connector' );
			case 'http_404':
				return __( 'Neuroon does not know this store. Nothing is sent and nothing is lost: check the connection.', 'neuroon-connector' );
			case 'shop.mismatch':
				return __( 'The API key belongs to another store. Nothing is sent and nothing is lost: reconnect the right store.', 'neuroon-connector' );
			case 'origin.mismatch':
				return sprintf(
					/* translators: %s: address of this site */
					__( 'The address Neuroon has for this store is not the address of this site (%s). Nothing is sent and nothing is lost until you choose, at the top of this page, "I moved to this address" or "It is a copy (testing or staging)".', 'neuroon-connector' ),
					get_site_url()
				);
			default:
				return sprintf(
					/* translators: %s: error code */
					__( 'Neuroon refused the requests (%s). Nothing is sent and nothing is lost until it is fixed.', 'neuroon-connector' ),
					$reason
				);
		}
	}
}
