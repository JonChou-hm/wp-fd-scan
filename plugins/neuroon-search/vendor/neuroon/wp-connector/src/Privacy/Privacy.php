<?php

namespace Neuroon\Connector\Privacy;

use Neuroon\Connector\Connection\Connection;
use Neuroon\Connector\Transport\Routes;

defined( 'ABSPATH' ) || exit;

final class Privacy {
	private $connection;
	private $relay;
	private $purge;

	public function __construct( Connection $connection, Relay $relay, PendingPurge $purge ) {
		$this->connection = $connection;
		$this->relay      = $relay;
		$this->purge      = $purge;
	}

	public function boot(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
	}

	public function register_exporter( $exporters ) {
		$exporters['neuroon-connector'] = array(
			'exporter_friendly_name' => __( 'Neuroon', 'neuroon-connector' ),
			'callback'               => array( $this, 'export' ),
		);
		return $exporters;
	}

	public function register_eraser( $erasers ) {
		$erasers['neuroon-connector'] = array(
			'eraser_friendly_name' => __( 'Neuroon', 'neuroon-connector' ),
			'callback'             => array( $this, 'erase' ),
		);
		return $erasers;
	}

	public function export( $email_address, $page = 1 ) {
		if ( ! $this->connection->is_connected() ) {
			return $this->without_connection(
				array(
					'data' => array(),
					'done' => true,
				)
			);
		}
		$answer = $this->relay->request( Routes::privacy_export(), (string) $email_address, 'export' );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		if ( empty( $answer['matched'] ) ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}
		$receipt = (string) $answer['receiptId'];
		return array(
			'data' => array(
				array(
					'group_id'          => 'neuroon',
					'group_label'       => __( 'Neuroon', 'neuroon-connector' ),
					'group_description' => __( 'What Neuroon holds about this person for this store.', 'neuroon-connector' ),
					'item_id'           => 'neuroon-' . $receipt,
					'data'              => array(
						array(
							'name'  => __( 'Receipt', 'neuroon-connector' ),
							'value' => $receipt,
						),
						array(
							'name'  => __( 'Scope', 'neuroon-connector' ),
							'value' => (string) $answer['scope'],
						),
						array(
							'name'  => __( 'Export (JSON)', 'neuroon-connector' ),
							'value' => (string) wp_json_encode( $answer['export'], JSON_PRETTY_PRINT ),
						),
					),
				),
			),
			'done' => true,
		);
	}

	public function erase( $email_address, $page = 1 ) {
		if ( ! $this->connection->is_connected() ) {
			return $this->without_connection( $this->erased( false, false, array() ) );
		}
		$email  = (string) $email_address;
		$answer = $this->relay->request( Routes::privacy_erasure(), $email, 'erasure' );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$purged = $this->purge->purge( $email, $this->relay->customer_id_of( sanitize_email( $email ) ) );
		if ( empty( $answer['matched'] ) ) {
			return $this->erased( $purged > 0, false, array() );
		}
		$report = ErasureReport::from( isset( $answer['erasure'] ) ? $answer['erasure'] : null );
		$removed = $report->removed() || $purged > 0;
		return $this->erased( $removed, $report->retained(), $report->messages( (string) $answer['receiptId'], (string) $answer['scope'], $removed ) );
	}

	private function without_connection( array $nothing_to_report ) {
		if ( $this->connection->ever_connected() ) {
			return new \WP_Error(
				'neuroon_privacy_disconnected',
				__( 'Neuroon is disconnected from this store, so this request cannot be completed. Reconnect the store from the Neuroon screen and try again. Nothing was changed.', 'neuroon-connector' )
			);
		}
		return $nothing_to_report;
	}

	private function erased( bool $removed, bool $retained, array $messages ): array {
		return array(
			'items_removed'  => $removed,
			'items_retained' => $retained,
			'messages'       => $messages,
			'done'           => true,
		);
	}
}
