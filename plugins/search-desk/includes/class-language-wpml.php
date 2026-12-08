<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

class Language_Wpml implements Language_Provider {

	private $stack = array();

	public static function detect() {
		return defined( 'ICL_SITEPRESS_VERSION' ) && has_filter( 'wpml_active_languages' );
	}

	public function id() {
		return 'wpml';
	}

	public function all() {
		$langs = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
		$out   = array();
		foreach ( is_array( $langs ) ? $langs : array() as $code => $lang ) {
			$code = is_array( $lang ) && isset( $lang['code'] ) ? $lang['code'] : $code;
			if ( is_string( $code ) && '' !== $code ) {
				$out[] = $code;
			}
		}
		return empty( $out ) ? array( $this->default_language() ) : $out;
	}

	public function current() {
		$lang = apply_filters( 'wpml_current_language', null );
		return is_string( $lang ) && '' !== $lang && 'all' !== $lang ? $lang : $this->default_language();
	}

	public function default_language() {
		$lang = apply_filters( 'wpml_default_language', null );
		return is_string( $lang ) && '' !== $lang ? $lang : 'default';
	}

	public function of_product( $id ) {
		$lang = apply_filters(
			'wpml_element_language_code',
			null,
			array(
				'element_id'   => (int) $id,
				'element_type' => 'post_product',
			)
		);
		$lang = is_string( $lang ) && '' !== $lang ? $lang : $this->default_language();
		$out  = array( $lang );
		if ( $lang === $this->default_language() && apply_filters( 'wpml_is_display_as_translated_post_type', false, 'product' ) ) {
			$trid         = apply_filters( 'wpml_element_trid', null, (int) $id, 'post_product' );
			$translations = $trid ? apply_filters( 'wpml_get_element_translations', null, $trid, 'post_product' ) : array();
			foreach ( $this->all() as $other ) {
				if ( $other !== $lang && ! isset( $translations[ $other ] ) ) {
					$out[] = $other;
				}
			}
		}
		return $out;
	}

	public function products( $lang, $after_id, $limit ) {
		return Languages::filter_page( $this, $lang, $after_id, $limit );
	}

	public function switch_to( $lang ) {
		$this->stack[] = $this->current();
		do_action( 'wpml_switch_language', $lang );
	}

	public function restore() {
		if ( ! empty( $this->stack ) ) {
			do_action( 'wpml_switch_language', array_pop( $this->stack ) );
		}
	}
}
