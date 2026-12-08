<?php
/**
 * Personal data tools for form submissions.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Forms;

defined( 'ABSPATH' ) || exit;

/**
 * Adds submissions to WordPress's "Export personal data" and "Erase
 * personal data" tools (Tools → Privacy), matched by the email address
 * the visitor entered.
 */
final class SubmissionPrivacy {

	private const PAGE_SIZE = 50;

	/**
	 * Register the exporter and the eraser.
	 */
	public function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'add_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'add_eraser' ) );
	}

	/**
	 * Register the exporter.
	 *
	 * @param array<string, mixed> $exporters Exporters.
	 * @return array<string, mixed>
	 */
	public function add_exporter( array $exporters ): array {
		$exporters['hosturia-builder-forms'] = array(
			'exporter_friendly_name' => __( 'Form submissions (Hosturia Builder)', 'hosturia-builder' ),
			'callback'               => array( $this, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array<string, mixed> $erasers Erasers.
	 * @return array<string, mixed>
	 */
	public function add_eraser( array $erasers ): array {
		$erasers['hosturia-builder-forms'] = array(
			'eraser_friendly_name' => __( 'Form submissions (Hosturia Builder)', 'hosturia-builder' ),
			'callback'             => array( $this, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * Export the submissions of an email address.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page (1-based).
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public function export( string $email, int $page = 1 ): array {
		$ids  = $this->find( $email, $page );
		$data = array();

		foreach ( $ids as $id ) {
			$fields = array();
			foreach ( (array) get_post_meta( $id, SubmissionPostType::META_FIELDS, true ) as $value ) {
				$fields[] = array(
					'name'  => (string) ( $value['label'] ?? '' ),
					'value' => (string) ( $value['value'] ?? '' ),
				);
			}
			$fields[] = array(
				'name'  => __( 'Date', 'hosturia-builder' ),
				'value' => (string) get_the_date( 'c', $id ),
			);
			$data[]   = array(
				'group_id'    => 'hosturia-builder-forms',
				'group_label' => __( 'Form submissions', 'hosturia-builder' ),
				'item_id'     => 'submission-' . $id,
				'data'        => $fields,
			);
		}

		return array(
			'data' => $data,
			'done' => count( $ids ) < self::PAGE_SIZE,
		);
	}

	/**
	 * Delete the submissions of an email address.
	 *
	 * @param string $email Email address.
	 * @return array{items_removed: bool, items_retained: bool, messages: array<int, string>, done: bool}
	 */
	public function erase( string $email ): array {
		$ids = $this->find( $email, 1 );
		foreach ( $ids as $id ) {
			wp_delete_post( $id, true );
		}

		return array(
			'items_removed'  => array() !== $ids,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $ids ) < self::PAGE_SIZE,
		);
	}

	/**
	 * Submission ids of an email address.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page (1-based).
	 * @return int[]
	 */
	private function find( string $email, int $page ): array {
		$email = strtolower( sanitize_email( $email ) );
		if ( '' === $email ) {
			return array();
		}

		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => SubmissionPostType::NAME,
					'post_status'    => 'any',
					'posts_per_page' => self::PAGE_SIZE,
					'paged'          => max( 1, $page ),
					'fields'         => 'ids',
					'meta_key'       => SubmissionPostType::META_EMAIL, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Privacy tool, admin only.
					'meta_value'     => $email, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				)
			)
		);
	}
}
