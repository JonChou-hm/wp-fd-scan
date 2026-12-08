<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Tag_Steward_Operation_Store {
	const PREFIX = 'tag_steward_operation_';
	const ACTIVE_TTL  = DAY_IN_SECONDS;
	const HISTORY_TTL = 30 * DAY_IN_SECONDS;
	const MAX_HISTORY = 20;

	public function create( array $record ) {
		$this->cleanup_expired();
		$id = wp_generate_uuid4();
		$record['id']         = $id;
		$record['created_at'] = gmdate( 'c' );
		$record['expires_at'] = time() + self::ACTIVE_TTL;
		add_option( self::PREFIX . $id, $record, '', false );
		return $record;
	}

	public function get( $id ) {
		$id = sanitize_text_field( $id );
		if ( ! wp_is_uuid( $id ) ) {
			return new WP_Error( 'tag_steward_invalid_operation_id', __( 'The operation ID is invalid.', 'tag-steward' ), array( 'status' => 400 ) );
		}
		$record = get_option( self::PREFIX . $id );
		if ( ! is_array( $record ) ) {
			return new WP_Error( 'tag_steward_operation_missing', __( 'The prepared operation was not found.', 'tag-steward' ), array( 'status' => 404 ) );
		}
		if ( time() > (int) $record['expires_at'] ) {
			return new WP_Error( 'tag_steward_operation_expired', __( 'The prepared operation has expired. Build and confirm a new preview.', 'tag-steward' ), array( 'status' => 409 ) );
		}
		if ( get_current_user_id() !== (int) $record['user_id'] ) {
			return new WP_Error( 'tag_steward_operation_owner', __( 'This operation belongs to another administrator.', 'tag-steward' ), array( 'status' => 403 ) );
		}
		return $record;
	}

	public function save( array $record ) {
		if ( $this->is_terminal( isset( $record['status'] ) ? $record['status'] : '' ) && empty( $record['history_expires_at'] ) ) {
			$record['history_expires_at'] = time() + self::HISTORY_TTL;
			$record['expires_at']         = $record['history_expires_at'];
		}
		update_option( self::PREFIX . $record['id'], $record, false );
		$this->cleanup_expired();
		return $record;
	}

	public function list_for_current_user( $limit = self::MAX_HISTORY ) {
		$this->cleanup_expired();
		$records = array();
		foreach ( $this->operation_option_names() as $name ) {
			$record = get_option( $name );
			if ( ! is_array( $record ) || get_current_user_id() !== (int) $record['user_id'] ) {
				continue;
			}
			$records[] = $this->summary( $record );
		}
		usort( $records, static function ( $a, $b ) { return strcmp( $b['created_at'], $a['created_at'] ); } );
		return array_slice( $records, 0, min( self::MAX_HISTORY, max( 1, absint( $limit ) ) ) );
	}

	public function history_record( $id ) {
		return $this->get( $id );
	}

	public function clear_history_for_current_user() {
		$this->cleanup_expired();
		$deleted = 0;
		foreach ( $this->operation_option_names() as $name ) {
			if ( 0 === strpos( $name, self::PREFIX . 'lock_' ) ) {
				continue;
			}
			$record = get_option( $name );
			if ( ! is_array( $record ) || get_current_user_id() !== (int) $record['user_id'] ) {
				continue;
			}
			if ( ! $this->is_terminal( isset( $record['status'] ) ? $record['status'] : '' ) ) {
				return new WP_Error( 'tag_steward_history_active', __( 'History cannot be cleared while you have a prepared or running Tag Steward operation.', 'tag-steward' ), array( 'status' => 409 ) );
			}
		}
		foreach ( $this->operation_option_names() as $name ) {
			if ( 0 === strpos( $name, self::PREFIX . 'lock_' ) ) {
				continue;
			}
			$record = get_option( $name );
			if ( is_array( $record ) && get_current_user_id() === (int) $record['user_id'] && $this->is_terminal( isset( $record['status'] ) ? $record['status'] : '' ) && delete_option( $name ) ) {
				$deleted++;
			}
		}
		return $deleted;
	}

	private function cleanup_expired() {
		global $wpdb;
		$names = $this->operation_option_names();
		$terminal_by_user = array();
		foreach ( $names as $name ) {
			if ( 0 === strpos( $name, self::PREFIX . 'lock_' ) ) {
				$created = (int) get_option( $name );
				if ( $created && time() - $created > 300 ) {
					delete_option( $name );
				}
				continue;
			}
			$record = get_option( $name );
			if ( ! is_array( $record ) ) {
				continue;
			}
			if ( $this->is_terminal( isset( $record['status'] ) ? $record['status'] : '' ) ) {
				if ( empty( $record['history_expires_at'] ) ) {
					$terminal_date = isset( $record['completed_at'] ) ? $record['completed_at'] : ( isset( $record['cancelled_at'] ) ? $record['cancelled_at'] : ( isset( $record['stopped_at'] ) ? $record['stopped_at'] : $record['created_at'] ) );
					$terminal_time = strtotime( $terminal_date );
					$record['history_expires_at'] = ( $terminal_time ? $terminal_time : time() ) + self::HISTORY_TTL;
					$record['expires_at']         = $record['history_expires_at'];
					update_option( $name, $record, false );
				}
				if ( time() <= (int) $record['expires_at'] ) {
					$terminal_by_user[ (int) $record['user_id'] ][] = array( 'name' => $name, 'created_at' => $record['created_at'] );
				}
			}
			if ( time() > (int) $record['expires_at'] ) {
				delete_option( $name );
			}
		}
		foreach ( $terminal_by_user as $records ) {
			usort( $records, static function ( $a, $b ) { return strcmp( $b['created_at'], $a['created_at'] ); } );
			foreach ( array_slice( $records, self::MAX_HISTORY ) as $expired ) {
				delete_option( $expired['name'] );
			}
		}
	}

	private function operation_option_names() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Operation records are non-autoloaded options and must be enumerated by their private prefix for expiry and per-user retention cleanup.
		$option_names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( self::PREFIX ) . '%'
			)
		);
		return $option_names;
	}

	private function is_terminal( $status ) {
		return in_array( $status, array( 'completed', 'completed_with_warnings', 'cancelled', 'stopped' ), true );
	}

	private function summary( array $record ) {
		$report = isset( $record['report'] ) && is_array( $record['report'] ) ? $record['report'] : array();
		return array(
			'id'                => $record['id'],
			'created_at'        => $record['created_at'],
			'finished_at'       => isset( $record['completed_at'] ) ? $record['completed_at'] : ( isset( $record['cancelled_at'] ) ? $record['cancelled_at'] : ( isset( $record['stopped_at'] ) ? $record['stopped_at'] : '' ) ),
			'expires_at'        => gmdate( 'c', (int) $record['expires_at'] ),
			'taxonomy'          => isset( $record['plan']['taxonomy'] ) ? $record['plan']['taxonomy'] : '',
			'operation'         => isset( $record['plan']['operation'] ) ? $record['plan']['operation'] : '',
			'status'            => $record['status'],
			'confirmation_text' => isset( $record['confirmation_text'] ) ? $record['confirmation_text'] : '',
			'total_items'       => isset( $record['items'] ) ? count( $record['items'] ) : 0,
			'processed_items'   => isset( $record['cursor'] ) ? (int) $record['cursor'] : 0,
			'successes'         => isset( $report['successes'] ) ? count( $report['successes'] ) : 0,
			'skips'             => isset( $report['skips'] ) ? count( $report['skips'] ) : 0,
			'failures'          => isset( $report['failures'] ) ? count( $report['failures'] ) : 0,
			'term_actions'      => isset( $report['term_actions'] ) ? count( $report['term_actions'] ) : 0,
			'deletions'         => isset( $report['deletions'] ) ? count( $report['deletions'] ) : 0,
		);
	}
}
