<?php
/**
 * Submissions Manager
 *
 * Orchestrates form submission storage and retrieval.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Forms\Submissions;

use MobiusStudio\SweipeWidgets\Forms\Classes\FormRecord;
use MobiusStudio\SweipeWidgets\Forms\Classes\UploadStorage;
use MobiusStudio\SweipeWidgets\Forms\Submissions\Database\Migration;
use MobiusStudio\SweipeWidgets\Forms\Submissions\Database\Query;

/**
 * Class SubmissionsManager
 *
 * Manages form submission storage.
 */
class SubmissionsManager {

	/**
	 * Query builder instance.
	 *
	 * @var Query
	 */
	private Query $query;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->query = new Query();
	}

	/**
	 * Initialize the manager.
	 *
	 * @return void
	 */
	public function init(): void {
		// Run migrations on admin init.
		add_action( 'admin_init', array( $this, 'maybe_migrate' ) );
	}

	/**
	 * Run migrations if needed.
	 *
	 * @return void
	 */
	public function maybe_migrate(): void {
		Migration::run();
	}

	/**
	 * Save form submission.
	 *
	 * @param FormRecord $record Form submission record.
	 * @return int|false Submission ID or false on failure.
	 */
	public function save( FormRecord $record ) {
		$meta = $record->get_meta();

		$data = array(
			'form_id'        => $record->get_form_id(),
			'form_name'      => $record->get_form_name(),
			'post_id'        => $meta['post_id'] ?? 0,
			'user_id'        => $meta['user_id'] ?? null,
			'user_ip'        => $meta['user_ip'] ?? '',
			'user_agent'     => $meta['user_agent'] ?? '',
			'referrer'       => $meta['referrer'] ?? '',
			'page_url'       => $meta['page_url'] ?? '',
			'status'         => 'unread',
			'created_at'     => $meta['date'] ?? current_time( 'mysql' ),
			'created_at_gmt' => current_time( 'mysql', true ),
		);

		$values = array();
		foreach ( $record->get_fields() as $field_id => $field ) {
			$values[ $field_id ] = array(
				'label' => $field['label'] ?? '',
				'type'  => $field['type'] ?? 'text',
				'value' => $field['value'] ?? '',
			);
		}

		return $this->query->insert( $data, $values );
	}

	/**
	 * Get submission by ID.
	 *
	 * @param int $id Submission ID.
	 * @return array|null
	 */
	public function get( int $id ): ?array {
		return $this->query->find_with_values( $id );
	}

	/**
	 * Get all submissions with optional filters.
	 *
	 * @param array $args Query arguments.
	 * @return array
	 */
	public function get_all( array $args = array() ): array {
		$query = $this->query->reset();

		if ( ! empty( $args['form_id'] ) ) {
			$query->form( $args['form_id'] );
		}

		if ( ! empty( $args['status'] ) && 'all' !== $args['status'] ) {
			$query->status( $args['status'] );
		}

		if ( ! empty( $args['search'] ) ) {
			$query->search( $args['search'] );
		}

		if ( ! empty( $args['date_from'] ) ) {
			$query->date_range(
				$args['date_from'],
				$args['date_to'] ?? null
			);
		}

		$orderby = $args['orderby'] ?? 'created_at';
		$order   = $args['order'] ?? 'DESC';
		$query->order_by( $orderby, $order );

		if ( isset( $args['page'] ) && isset( $args['per_page'] ) ) {
			$query->paginate( (int) $args['page'], (int) $args['per_page'] );
		} elseif ( isset( $args['limit'] ) ) {
			$query->limit( (int) $args['limit'] );
			if ( isset( $args['offset'] ) ) {
				$query->offset( (int) $args['offset'] );
			}
		}

		return $query->get();
	}

	/**
	 * Count submissions with optional filters.
	 *
	 * @param array $args Query arguments.
	 * @return int
	 */
	public function count( array $args = array() ): int {
		$query = $this->query->reset();

		if ( ! empty( $args['form_id'] ) ) {
			$query->form( $args['form_id'] );
		}

		if ( ! empty( $args['status'] ) && 'all' !== $args['status'] ) {
			$query->status( $args['status'] );
		}

		if ( ! empty( $args['search'] ) ) {
			$query->search( $args['search'] );
		}

		return $query->count();
	}

	/**
	 * Delete submission.
	 *
	 * @param int $id Submission ID.
	 * @return bool
	 */
	public function delete( int $id ): bool {
		$this->delete_uploaded_files( array( $id ) );

		return $this->query->delete( $id );
	}

	/**
	 * Delete multiple submissions.
	 *
	 * @param array $ids Submission IDs.
	 * @return int Number of deleted rows.
	 */
	public function delete_many( array $ids ): int {
		$this->delete_uploaded_files( $ids );

		return $this->query->delete_many( $ids );
	}

	/**
	 * Remove the files a submission's upload fields stored, before the rows that point at
	 * them go. Only upload fields are read, and UploadStorage only ever deletes inside its
	 * own folder, so a value that merely names a file cannot reach anything else.
	 *
	 * @param array $ids Submission IDs.
	 * @return void
	 */
	private function delete_uploaded_files( array $ids ): void {
		foreach ( array_filter( array_map( 'absint', $ids ) ) as $id ) {
			foreach ( $this->query->get_values( $id ) as $value ) {
				if ( 'upload' === ( $value['field_type'] ?? '' ) && ! empty( $value['value'] ) ) {
					UploadStorage::delete( (string) $value['value'] );
				}
			}
		}
	}

	/**
	 * Mark submission as read.
	 *
	 * @param int $id Submission ID.
	 * @return bool
	 */
	public function mark_read( int $id ): bool {
		return $this->query->update( $id, array( 'status' => 'read' ) );
	}

	/**
	 * Mark multiple submissions as read.
	 *
	 * @param array $ids Submission IDs.
	 * @return int Number of updated rows.
	 */
	public function mark_read_many( array $ids ): int {
		return $this->query->mark_read( $ids );
	}

	/**
	 * Mark submission as unread.
	 *
	 * @param int $id Submission ID.
	 * @return bool
	 */
	public function mark_unread( int $id ): bool {
		return $this->query->update( $id, array( 'status' => 'unread' ) );
	}

	/**
	 * Mark multiple submissions as unread.
	 *
	 * @param array $ids Submission IDs.
	 * @return int Number of updated rows.
	 */
	public function mark_unread_many( array $ids ): int {
		return $this->query->mark_unread( $ids );
	}

	/**
	 * Get unique forms.
	 *
	 * @return array
	 */
	public function get_forms(): array {
		return $this->query->get_forms();
	}

	/**
	 * Get status counts.
	 *
	 * @return array
	 */
	public function get_status_counts(): array {
		return $this->query->get_status_counts();
	}

	/**
	 * Get query builder.
	 *
	 * @return Query
	 */
	public function query(): Query {
		return $this->query->reset();
	}

	/**
	 * Format submission for display.
	 *
	 * @param array $submission Raw submission data.
	 * @return array Formatted submission.
	 */
	public function format_submission( array $submission ): array {
		$formatted = array(
			'id'         => (int) $submission['id'],
			'form_id'    => $submission['form_id'],
			'form_name'  => $submission['form_name'],
			'status'     => $submission['status'],
			'created_at' => $submission['created_at'],
			'post_id'    => (int) $submission['post_id'],
			'post_title' => '',
			'user_id'    => $submission['user_id'] ? (int) $submission['user_id'] : null,
			'user_name'  => '',
			'user_ip'    => $submission['user_ip'],
			'user_agent' => $submission['user_agent'],
			'referrer'   => $submission['referrer'],
			'page_url'   => $submission['page_url'],
			'fields'     => array(),
		);

		// Get post title.
		if ( $formatted['post_id'] ) {
			$formatted['post_title'] = get_the_title( $formatted['post_id'] );
		}

		// Get user name.
		if ( $formatted['user_id'] ) {
			$user = get_userdata( $formatted['user_id'] );
			if ( $user ) {
				$formatted['user_name'] = $user->display_name;
			}
		}

		// Format field values.
		if ( isset( $submission['values'] ) && is_array( $submission['values'] ) ) {
			foreach ( $submission['values'] as $value ) {
				$field_value = $value['value'];

				// Try to decode JSON.
				$decoded = json_decode( $field_value, true );
				if ( json_last_error() === JSON_ERROR_NONE ) {
					$field_value = $decoded;
				}

				$formatted['fields'][ $value['field_id'] ] = array(
					'id'    => $value['field_id'],
					'label' => $value['field_label'],
					'type'  => $value['field_type'],
					'value' => $field_value,
				);
			}
		}

		return $formatted;
	}

	/**
	 * Get main field value for list display.
	 *
	 * Returns the first text-like field value.
	 *
	 * @param array $submission Submission with values.
	 * @return string
	 */
	public function get_main_field_value( array $submission ): string {
		$text_types = array( 'text', 'email', 'textarea', 'url', 'tel' );

		if ( ! isset( $submission['values'] ) || ! is_array( $submission['values'] ) ) {
			return '';
		}

		foreach ( $submission['values'] as $value ) {
			if ( in_array( $value['field_type'], $text_types, true ) && ! empty( $value['value'] ) ) {
				$text = $value['value'];
				if ( strlen( $text ) > 50 ) {
					$text = substr( $text, 0, 50 ) . '...';
				}
				return $text;
			}
		}

		return '';
	}
}
