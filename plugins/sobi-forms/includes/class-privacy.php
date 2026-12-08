<?php
/**
 * WordPress Privacy API — personal data export & erasure for submissions (#070).
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers exporters/erasers with Tools → Export / Erase Personal Data.
 */
class Sobiforms_Privacy {

	const EXPORTER_ID = 'sobi-forms-submissions';
	const ERASER_ID   = 'sobi-forms-submissions';
	const PAGE_SIZE   = 10;

	/**
	 * Hook exporters, erasers, and privacy policy suggestion.
	 */
	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'add_privacy_policy_content' ) );
	}

	/**
	 * @param array<string, array<string, mixed>> $exporters Exporters.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_exporter( $exporters ) {
		$exporters[ self::EXPORTER_ID ] = array(
			'exporter'              => __( 'Sobi Forms Submissions', 'sobi-forms' ),
			'callback'            => array( __CLASS__, 'export_personal_data' ),
			'exporter_description'  => __( 'Form submissions stored in the Sobi Forms inbox.', 'sobi-forms' ),
		);

		return $exporters;
	}

	/**
	 * @param array<string, array<string, mixed>> $erasers Erasers.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_eraser( $erasers ) {
		$erasers[ self::ERASER_ID ] = array(
			'exporter'             => __( 'Sobi Forms Submissions', 'sobi-forms' ),
			'callback'           => array( __CLASS__, 'erase_personal_data' ),
			'exporter_description' => __( 'Form submissions stored in the Sobi Forms inbox.', 'sobi-forms' ),
		);

		return $erasers;
	}

	/**
	 * Suggested text for Settings → Privacy → Privacy Policy Guide.
	 */
	public static function add_privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content = '<p>' . esc_html__(
			'When Save to inbox is enabled on a form, Sobi Forms stores submission field values, optional admin notes, and a one-way hash of the visitor IP on your WordPress database. Uploaded files are stored privately under wp-content/uploads/sobiforms/. You can export or permanently erase matching submissions through Tools → Export Personal Data and Tools → Erase Personal Data using the person’s email address.',
			'sobi-forms'
		) . '</p>';

		wp_add_privacy_policy_content(
			__( 'Sobi Forms', 'sobi-forms' ),
			wp_kses_post( $content )
		);
	}

	/**
	 * Privacy exporter callback.
	 *
	 * @param string $email_address Email from the privacy request.
	 * @param int    $page          1-based page.
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export_personal_data( $email_address, $page = 1 ) {
		$page = max( 1, absint( $page ) );
		$ids  = Sobiforms_Submission_Store::get_ids_matching_email( $email_address );
		$slice = array_slice( $ids, ( $page - 1 ) * self::PAGE_SIZE, self::PAGE_SIZE );
		$done  = ( ( $page * self::PAGE_SIZE ) >= count( $ids ) );

		$data = array();
		foreach ( $slice as $id ) {
			$row = Sobiforms_Submission_Store::get_by_id( $id );
			if ( ! $row ) {
				continue;
			}
			$group = self::build_export_group( $row );
			if ( $group ) {
				$data[] = $group;
			}
		}

		return array(
			'data' => $data,
			'done' => $done,
		);
	}

	/**
	 * Privacy eraser callback.
	 *
	 * @param string $email_address Email from the privacy request.
	 * @param int    $page          1-based page.
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public static function erase_personal_data( $email_address, $page = 1 ) {
		// Erasers ignore $page and drain the next batch of remaining matches each pass.
		unset( $page );
		$ids   = Sobiforms_Submission_Store::get_ids_matching_email( $email_address );
		$slice = array_slice( $ids, 0, self::PAGE_SIZE );
		$done  = count( $ids ) <= self::PAGE_SIZE;

		$removed = 0;
		if ( ! empty( $slice ) ) {
			$removed = Sobiforms_Submission_Store::delete_ids( $slice );
		}

		$messages = array();
		if ( $removed > 0 ) {
			$messages[] = sprintf(
				/* translators: %d: number of submissions removed */
				_n(
					'Sobi Forms removed %d submission.',
					'Sobi Forms removed %d submissions.',
					$removed,
					'sobi-forms'
				),
				$removed
			);
		}

		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => $messages,
			'done'           => $done,
		);
	}

	/**
	 * Build one exporter group for a hydrated submission row.
	 *
	 * @param array<string, mixed> $row Hydrated submission.
	 * @return array<string, mixed>|null
	 */
	public static function build_export_group( array $row ) {
		$id = absint( $row['id'] ?? 0 );
		if ( ! $id ) {
			return null;
		}

		$form_id = absint( $row['form_id'] ?? 0 );
		$form    = $form_id ? Sobiforms_Form_Repository::get_by_id( $form_id ) : null;
		$title   = is_array( $form ) && ! empty( $form['title'] )
			? (string) $form['title']
			: sprintf(
				/* translators: %d: form ID */
				__( 'Form #%d', 'sobi-forms' ),
				$form_id
			);

		$items   = array();
		$items[] = array(
			'name'  => __( 'Form', 'sobi-forms' ),
			'value' => $title,
		);
		$items[] = array(
			'name'  => __( 'Submission ID', 'sobi-forms' ),
			'value' => (string) $id,
		);
		$items[] = array(
			'name'  => __( 'Submitted at', 'sobi-forms' ),
			'value' => (string) ( $row['created_at'] ?? '' ),
		);

		$spam = (string) ( $row['spam_status'] ?? '' );
		if ( Sobiforms_Submission_Store::SPAM_SPAM === $spam ) {
			$items[] = array(
				'name'  => __( 'Status', 'sobi-forms' ),
				'value' => __( 'Spam', 'sobi-forms' ),
			);
		} elseif ( ! empty( $row['trashed_at'] ) ) {
			$items[] = array(
				'name'  => __( 'Status', 'sobi-forms' ),
				'value' => __( 'Trashed', 'sobi-forms' ),
			);
		}

		if ( ! empty( $row['source_title'] ) || ! empty( $row['source_path'] ) ) {
			$source = trim(
				(string) ( $row['source_title'] ?? '' ) . ' ' . (string) ( $row['source_path'] ?? '' )
			);
			$items[] = array(
				'name'  => __( 'Source page', 'sobi-forms' ),
				'value' => $source,
			);
		}

		if ( ! empty( $row['source_post_id'] ) ) {
			$items[] = array(
				'name'  => __( 'Source post ID', 'sobi-forms' ),
				'value' => (string) absint( $row['source_post_id'] ),
			);
		}

		$page_meta = is_array( $row['page_meta'] ?? null ) ? $row['page_meta'] : array();
		if ( ! empty( $page_meta ) ) {
			$encoded = wp_json_encode( $page_meta );
			$items[] = array(
				'name'  => __( 'Page meta snapshot', 'sobi-forms' ),
				'value' => is_string( $encoded ) ? $encoded : '',
			);
		}

		$values = is_array( $row['values'] ?? null ) ? $row['values'] : array();
		foreach ( $values as $field_id => $item ) {
			$field_id = (string) $field_id;
			if ( '' === $field_id || '_' === $field_id[0] || ! is_array( $item ) ) {
				continue;
			}
			$type = (string) ( $item['type'] ?? '' );
			if ( in_array( $type, array( 'title', 'paragraph', 'page_break' ), true ) ) {
				continue;
			}

			$label = (string) ( $item['label'] ?? $field_id );
			if ( 'file' === $type ) {
				$name = (string) ( $item['original_name'] ?? '' );
				$items[] = array(
					'name'  => $label,
					'value' => $name
						? sprintf(
							/* translators: %s: original file name */
							__( 'Uploaded file: %s (stored on the site)', 'sobi-forms' ),
							$name
						)
						: __( 'Uploaded file (stored on the site)', 'sobi-forms' ),
				);
				continue;
			}

			$display = Sobiforms_Submission_Store::format_field_display( $item );
			if ( '' === $display ) {
				continue;
			}
			$items[] = array(
				'name'  => $label,
				'value' => $display,
			);
		}

		$note = trim( (string) ( $row['admin_note'] ?? '' ) );
		if ( '' !== $note ) {
			$items[] = array(
				'name'  => __( 'Admin note', 'sobi-forms' ),
				'value' => $note,
			);
		}

		return array(
			'group_id'          => self::EXPORTER_ID,
			'group_label'       => __( 'Sobi Forms Submissions', 'sobi-forms' ),
			'group_description' => __( 'Form submissions stored in the Sobi Forms inbox.', 'sobi-forms' ),
			'item_id'           => 'sobiforms-submission-' . $id,
			'data'              => $items,
		);
	}
}
