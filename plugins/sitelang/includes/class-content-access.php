<?php
/**
 * Compatibility layer for old callers; local translations are never plan-locked.
 *
 * @package SiteLangWC
 */

namespace SiteLangWC;

defined( 'ABSPATH' ) || exit;

final class Content_Access {
	public function __construct( Languages $languages, Mapping_Repository $mapping, Entitlements $entitlements ) {}

	public function init() {}

	public function filter_frontend_ready_translation( $ready, $translation_id, $row ) {
		return (bool) $ready;
	}

	public function filter_frontend_languages( array $languages ) {
		return $languages;
	}

	public function maybe_block_locked_request() {}

	public function admin_notice() {}

	public function is_language_unlocked( $language ) {
		return true;
	}

	public function is_translation_unlocked( $translation_id, $row = null ) {
		return true;
	}

	public function has_locked_content() {
		return false;
	}

	public function clear_cache() {
		delete_transient( 'sitelang_content_access_manifest' );
	}
}
