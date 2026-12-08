<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

class Language_Polylang implements Language_Provider {

	private $stack = array();

	public static function detect() {
		return function_exists( 'pll_languages_list' ) && function_exists( 'pll_get_post_language' );
	}

	public function id() {
		return 'polylang';
	}

	public function all() {
		$langs = function_exists( 'pll_languages_list' ) ? pll_languages_list( array( 'fields' => 'slug' ) ) : array();
		$langs = is_array( $langs ) ? array_values( array_filter( $langs, 'is_string' ) ) : array();
		return empty( $langs ) ? array( $this->default_language() ) : $langs;
	}

	public function current() {
		$lang = function_exists( 'pll_current_language' ) ? pll_current_language( 'slug' ) : '';
		return is_string( $lang ) && '' !== $lang ? $lang : $this->default_language();
	}

	public function default_language() {
		$lang = function_exists( 'pll_default_language' ) ? pll_default_language( 'slug' ) : '';
		return is_string( $lang ) && '' !== $lang ? $lang : 'default';
	}

	public function of_product( $id ) {
		$lang = function_exists( 'pll_get_post_language' ) ? pll_get_post_language( (int) $id, 'slug' ) : '';
		return array( is_string( $lang ) && '' !== $lang ? $lang : $this->default_language() );
	}

	public function products( $lang, $after_id, $limit ) {
		return Languages::filter_page( $this, $lang, $after_id, $limit );
	}

	public function switch_to( $lang ) {
		$pll = function_exists( 'PLL' ) ? PLL() : null;
		if ( ! is_object( $pll ) || ! isset( $pll->model ) || ! is_object( $pll->model ) ) {
			$this->stack[] = null;
			return;
		}
		$this->stack[] = isset( $pll->curlang ) ? $pll->curlang : null;
		$language      = method_exists( $pll->model, 'get_language' ) ? $pll->model->get_language( $lang ) : null;
		if ( $language ) {
			$pll->curlang = $language;
		}
	}

	public function restore() {
		if ( empty( $this->stack ) ) {
			return;
		}
		$previous = array_pop( $this->stack );
		$pll      = function_exists( 'PLL' ) ? PLL() : null;
		if ( is_object( $pll ) && null !== $previous ) {
			$pll->curlang = $previous;
		}
	}
}
