<?php
/**
 * Lightweight WPML / Polylang compatibility.
 *
 * Condition keys stay language-neutral; labels use WordPress i18n.
 * Meta `_sncm_condition` must be copied (not free-text translated) across
 * product and variation translations.
 *
 * @package Sanestly\ConditionManager
 */

namespace Sanestly\ConditionManager\Infrastructure;

use Sanestly\ConditionManager\Condition\ConditionMeta;

defined( 'ABSPATH' ) || exit;

/**
 * Registers public multilingual APIs so condition meta is copied, not translated.
 */
final class Multilingual {

	/**
	 * Hook copy behaviour for Polylang and programmatic WPML config merges.
	 *
	 * Primary declaration for both WPML and Polylang is `wpml-config.xml`
	 * (custom-field action="copy"). These filters reinforce that contract.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'pll_copy_post_metas', array( __CLASS__, 'pll_copy_post_metas' ), 10, 1 );
		add_filter( 'wpml_config_array', array( __CLASS__, 'wpml_config_array' ), 10, 1 );
	}

	/**
	 * Ensure Polylang copies `_sncm_condition` when syncing post metas.
	 *
	 * @param mixed $metas Meta keys to copy.
	 * @return array<int, string>
	 */
	public static function pll_copy_post_metas( $metas ) {
		if ( ! is_array( $metas ) ) {
			$metas = array();
		}
		$key = ConditionMeta::KEY;
		if ( ! in_array( $key, $metas, true ) ) {
			$metas[] = $key;
		}
		return $metas;
	}

	/**
	 * Merge `_sncm_condition` → copy into WPML config arrays when present.
	 *
	 * @param mixed $config WPML config array.
	 * @return mixed
	 */
	public static function wpml_config_array( $config ) {
		if ( ! is_array( $config ) ) {
			return $config;
		}

		if ( ! isset( $config['wpml-config'] ) || ! is_array( $config['wpml-config'] ) ) {
			$config['wpml-config'] = array();
		}
		if ( ! isset( $config['wpml-config']['custom-fields'] ) || ! is_array( $config['wpml-config']['custom-fields'] ) ) {
			$config['wpml-config']['custom-fields'] = array();
		}
		if ( ! isset( $config['wpml-config']['custom-fields']['custom-field'] ) || ! is_array( $config['wpml-config']['custom-fields']['custom-field'] ) ) {
			$config['wpml-config']['custom-fields']['custom-field'] = array();
		}

		$fields = &$config['wpml-config']['custom-fields']['custom-field'];
		$key    = ConditionMeta::KEY;

		foreach ( $fields as $field ) {
			if ( is_array( $field ) && isset( $field['value'] ) && $key === $field['value'] ) {
				return $config;
			}
			if ( is_string( $field ) && $key === $field ) {
				return $config;
			}
		}

		$fields[] = array(
			'value' => $key,
			'attr'  => array(
				'action' => 'copy',
			),
		);

		return $config;
	}
}
