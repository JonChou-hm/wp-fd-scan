<?php
/**
 * Whole-site export and import.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Transfer;

use Hosturia\Builder\Data\DocumentRepository;
use Hosturia\Builder\Data\SettingsRepository;
use Hosturia\Builder\Data\TemplateRepository;
use Hosturia\Builder\Styling\StyleTokens;
use Hosturia\Builder\ThemeBuilder\TemplatePostType;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Move every builder design from one site to another (staging to live, an
 * old site to a new one): pages, templates, global colors and fonts,
 * in one JSON file.
 *
 * Pages are matched by content type and slug: an existing page gets the
 * design, a missing one is created as a draft. Templates arrive as inactive
 * drafts.
 */
final class SiteTransfer {

	public const KIND = 'site';

	private const MAX_ITEMS = 500;

	/**
	 * Constructor.
	 *
	 * @param TemplateTransfer   $designs   Single design transfer.
	 * @param DocumentRepository $documents Documents.
	 * @param TemplateRepository $templates Templates.
	 * @param SettingsRepository $settings  Settings.
	 * @param StyleTokens        $tokens    Design tokens.
	 */
	public function __construct(
		private readonly TemplateTransfer $designs,
		private readonly DocumentRepository $documents,
		private readonly TemplateRepository $templates,
		private readonly SettingsRepository $settings,
		private readonly StyleTokens $tokens
	) {}

	/**
	 * Everything the current user may edit, in one array. A design the user
	 * cannot edit (someone else's draft or private page, or templates without
	 * the template capability) is left out, as in a single export.
	 *
	 * @return array<string, mixed>
	 */
	public function export(): array {
		$pages     = array();
		$templates = array();

		foreach ( array_slice( array_keys( $this->documents->all_assets() ), 0, self::MAX_ITEMS ) as $post_id ) {
			$item = TransferAccess::can_export( (int) $post_id ) ? $this->designs->export( (int) $post_id ) : null;
			if ( null === $item ) {
				continue;
			}
			if ( 'template' === $item['kind'] ) {
				$templates[] = $item;
			} elseif ( in_array( get_post_status( (int) $post_id ), array( 'publish', 'draft', 'private', 'pending' ), true ) ) {
				$pages[] = $item;
			}
		}

		return array(
			'format'    => TemplateTransfer::FORMAT,
			'version'   => TemplateTransfer::VERSION,
			'kind'      => self::KIND,
			'source'    => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			'tokens'    => (array) $this->settings->get( 'tokens' ),
			'templates' => $templates,
			'pages'     => $pages,
		);
	}

	/**
	 * Import a site file. Returns a report: counts and per-item errors.
	 *
	 * @param mixed $data Decoded JSON.
	 * @return array<string, mixed>|WP_Error
	 */
	public function import( mixed $data ): array|WP_Error {
		if ( ! is_array( $data ) || TemplateTransfer::FORMAT !== ( $data['format'] ?? '' ) || self::KIND !== ( $data['kind'] ?? '' ) ) {
			return new WP_Error( 'hosturia_builder_import_format', __( 'This is not a Hosturia Builder site export file.', 'hosturia-builder' ), array( 'status' => 400 ) );
		}

		$report = array(
			'tokens'    => false,
			'templates' => 0,
			'pages'     => 0,
			'errors'    => array(),
		);

		if ( is_array( $data['tokens'] ?? null ) ) {
			$all           = $this->settings->all();
			$all['tokens'] = $this->tokens->sanitize_tokens( $data['tokens'], (array) ( $this->settings->defaults()['tokens'] ?? array() ) );
			$this->settings->update( $all );
			$report['tokens'] = true;
		}

		foreach ( array_slice( (array) ( $data['templates'] ?? array() ), 0, self::MAX_ITEMS ) as $item ) {
			$result = $this->designs->import_template( $item );
			$this->count( $result, 'templates', $item, $report );
		}

		foreach ( array_slice( (array) ( $data['pages'] ?? array() ), 0, self::MAX_ITEMS ) as $item ) {
			$target = is_array( $item ) ? $this->find_page( (string) ( $item['type'] ?? 'page' ), (string) ( $item['slug'] ?? '' ) ) : 0;
			$result = $target > 0 && ! current_user_can( 'edit_post', $target ) ? new WP_Error( 'hosturia_builder_forbidden', __( 'You cannot edit this page.', 'hosturia-builder' ) ) : $this->designs->import_page( $item, $target );
			$this->count( $result, 'pages', $item, $report );
		}

		return $report;
	}

	/**
	 * Add an import result to the report.
	 *
	 * @param int|WP_Error         $result Result.
	 * @param string               $key    Report key.
	 * @param mixed                $item   Imported item (for the error message).
	 * @param array<string, mixed> $report Report (by reference).
	 */
	private function count( int|WP_Error $result, string $key, mixed $item, array &$report ): void {
		if ( is_wp_error( $result ) ) {
			$report['errors'][] = sanitize_text_field( (string) ( is_array( $item ) ? ( $item['title'] ?? '' ) : '' ) ) . ': ' . $result->get_error_message();
			return;
		}
		++$report[ $key ];
	}

	/**
	 * Existing post of a type and slug, or 0.
	 *
	 * @param string $type Post type (page or post).
	 * @param string $slug Slug.
	 */
	private function find_page( string $type, string $slug ): int {
		$type = in_array( $type, array( 'page', 'post' ), true ) ? $type : 'page';
		$slug = sanitize_title( $slug );
		if ( '' === $slug || TemplatePostType::name() === $type ) {
			return 0;
		}
		$found = get_posts(
			array(
				'post_type'   => $type,
				'name'        => $slug,
				'post_status' => array( 'publish', 'draft', 'private', 'pending' ),
				'numberposts' => 1,
				'fields'      => 'ids',
			)
		);

		return (int) ( $found[0] ?? 0 );
	}
}
