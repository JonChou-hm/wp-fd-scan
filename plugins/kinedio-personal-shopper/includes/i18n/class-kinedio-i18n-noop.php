<?php
/**
 * Default implementation: monolingual, no WPML bridge.
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_I18n_Noop
 */
class Kinedio_I18n_Noop implements Kinedio_I18n_Provider {

	/**
	 * User locale: browser hint from AJAX (kinedio_user_locale filter) or site default.
	 *
	 * @return string
	 */
	public function get_user_locale() {
		$detected = apply_filters( 'kinedio_user_locale', '' );
		if ( is_string( $detected ) && '' !== trim( $detected ) ) {
			return $detected;
		}
		return Kinedio_I18n::get_site_default_locale();
	}

	/**
	 * Store locale.
	 *
	 * @return string
	 */
	public function get_store_locale() {
		return Kinedio_I18n::get_site_default_locale();
	}

	/**
	 * Textual snapshot for the prompt.
	 *
	 * @param array $raw_snapshot Snapshot data.
	 * @return string
	 */
	public function format_taxonomy_snapshot_block( array $raw_snapshot ) {
		$lines   = array();
		$lines[] = '=== STORE TAXONOMY SNAPSHOT ===';
		$lines[] = 'Version: ' . ( isset( $raw_snapshot['version'] ) ? (string) $raw_snapshot['version'] : '0' );
		if ( ! empty( $raw_snapshot['truncated'] ) ) {
			$lines[] = 'Note: truncated to popular terms — use list_taxonomies for unknown terms.';
		}
		if ( ! empty( $raw_snapshot['categories'] ) && is_array( $raw_snapshot['categories'] ) ) {
			$lines[] = 'product_cat (slug → label, count):';
			foreach ( $raw_snapshot['categories'] as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$slug    = isset( $row['slug'] ) ? $row['slug'] : '';
				$label   = isset( $row['label'] ) ? $row['label'] : $slug;
				$count   = isset( $row['count'] ) ? (int) $row['count'] : 0;
				$lines[] = "  - {$slug} — {$label} ({$count})";
			}
		}
		if ( ! empty( $raw_snapshot['tags'] ) && is_array( $raw_snapshot['tags'] ) ) {
			$lines[] = 'product_tag:';
			foreach ( $raw_snapshot['tags'] as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$slug    = isset( $row['slug'] ) ? $row['slug'] : '';
				$label   = isset( $row['label'] ) ? $row['label'] : $slug;
				$count   = isset( $row['count'] ) ? (int) $row['count'] : 0;
				$lines[] = "  - {$slug} — {$label} ({$count})";
			}
		}
		if ( ! empty( $raw_snapshot['attributes'] ) && is_array( $raw_snapshot['attributes'] ) ) {
			foreach ( $raw_snapshot['attributes'] as $tax => $terms ) {
				$lines[] = $tax . ': ' . implode( ', ', array_slice( array_map( 'strval', (array) $terms ), 0, 40 ) );
			}
		}
		if ( ! empty( $raw_snapshot['custom_taxonomies'] ) && is_array( $raw_snapshot['custom_taxonomies'] ) ) {
			$lines[] = 'Custom product taxonomies (use taxonomy slug as key in search_catalog.attributes; values = term slug arrays):';
			foreach ( $raw_snapshot['custom_taxonomies'] as $tax => $rows ) {
				if ( ! is_array( $rows ) ) {
					continue;
				}
				$lines[] = $tax . ' (slug → label, count):';
				foreach ( $rows as $row ) {
					if ( ! is_array( $row ) ) {
						continue;
					}
					$slug    = isset( $row['slug'] ) ? $row['slug'] : '';
					$label   = isset( $row['label'] ) ? $row['label'] : $slug;
					$count   = isset( $row['count'] ) ? (int) $row['count'] : 0;
					$lines[] = "  - {$slug} — {$label} ({$count})";
				}
			}
		}
		$lines[] = '=== END SNAPSHOT ===';
		$lines[] = 'Use canonical slugs from this snapshot in search_catalog (attributes / custom taxonomies). Shopper-facing reply language follows REPLY_LANGUAGE_POLICY in the session block.';
		return implode( "\n", $lines );
	}

	/**
	 * Product permalink.
	 *
	 * @param int $product_id Product ID.
	 * @return string
	 */
	public function get_product_permalink( $product_id ) {
		$url = get_permalink( (int) $product_id );
		return $url ? (string) $url : '';
	}
}
