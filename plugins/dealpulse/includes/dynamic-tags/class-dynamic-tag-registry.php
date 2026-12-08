<?php
/**
 * Dynamic tag registry and renderer.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dynamic tag loader.
 */
class WPEXT_Dealpulse_Dynamic_Tag_Registry {

	/** @var array<string, WPEXT_Dealpulse_Dynamic_Tag> */
	private static $tags = array();

	/** @var array<string, string> */
	private static $groups = array();

	/** @var array<string, mixed> */
	private static $data = array();

	/** @var bool */
	private static $loaded = false;

	/**
	 * Load tag files and fire extension hook.
	 *
	 * @return void
	 */
	public static function load() {
		if ( self::$loaded ) {
			return;
		}

		require_once WPEXT_DEALPULSE_PATH . 'includes/dynamic-tags/abstract-class-dynamic-tag.php';
		require_once WPEXT_DEALPULSE_PATH . 'includes/dynamic-tags/tags-basic.php';

		$dir = WPEXT_DEALPULSE_PATH . 'includes/dynamic-tags/tags/';
		if ( is_dir( $dir ) ) {
			foreach ( glob( $dir . 'class-tag-*.php' ) as $file ) {
				require_once $file;
			}
		}

		/**
		 * Register additional dynamic tags from add-ons.
		 */
		do_action( 'wpext_dealpulse_dynamic_tags_loaded' );

		self::$loaded = true;
	}

	/**
	 * Summary.
	 * @param string                      $group_key   Group slug.
	 * @param WPEXT_Dealpulse_Dynamic_Tag $tag         Tag instance.
	 * @param string                      $group_label Admin group label.
	 * @return void
	 */
	public static function register( $group_key, $tag, $group_label = '' ) {
		if ( ! $tag instanceof WPEXT_Dealpulse_Dynamic_Tag || '' === $tag->get_name() ) {
			return;
		}

		self::$tags[ $tag->get_name() ] = $tag;

		if ( '' !== $group_label && ! isset( self::$groups[ $group_key ] ) ) {
			self::$groups[ sanitize_key( $group_key ) ] = $group_label;
		}
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $data Runtime context.
	 * @return void
	 */
	public static function set_data( $data ) {
		if ( ! is_array( $data ) ) {
			return;
		}

		self::load();

		foreach ( $data as $key => $value ) {
			self::$data[ $key ] = $value;
		}
	}

	/**
	 * Summary.
	 * @param string $key Context key.
	 * @return mixed
	 */
	public static function get_data( $key = '' ) {
		if ( '' === $key ) {
			return self::$data;
		}

		return self::$data[ $key ] ?? null;
	}

	/**
	 * Replace {{tags}} in text.
	 *
	 * @param string               $text    Content.
	 * @param array<string, mixed> $context Runtime context.
	 * @return string
	 */
	public static function replace( $text, $context = array() ) {
		if ( '' === $text || ! is_string( $text ) ) {
			return '';
		}

		self::load();
		self::set_data( $context );

		$tags = self::$tags;
		uasort(
			$tags,
			static function ( $a, $b ) {
				return (int) $a->get_localize_data()['priority'] - (int) $b->get_localize_data()['priority'];
			}
		);

		foreach ( $tags as $tag ) {
			$token = $tag->get_token();
			if ( false === strpos( $text, $token ) ) {
				continue;
			}

			$value = $tag->get_value( self::$data );
			$value = WPEXT_Dealpulse_Security::sanitize_dynamic_tag_value( $value );
			$value = apply_filters(
				'wpext_dealpulse_dynamic_tag_output',
				$value,
				$tag->get_name(),
				self::$data
			);
			$value = apply_filters(
				"wpext_dealpulse_dynamic_tag_output_{$tag->get_name()}",
				$value,
				self::$data
			);
			$value = WPEXT_Dealpulse_Security::sanitize_dynamic_tag_value( $value );

			$text = str_replace( $token, $value, $text );
		}

		/**
		 * Final pass after all tags (legacy merge tag filter).
		 *
		 * @param string               $text    Parsed text.
		 * @param array<string, mixed> $context Context.
		 */
		$text = apply_filters( 'wpext_dealpulse_merge_tags', $text, $context );

		return WPEXT_Dealpulse_Security::sanitize_storefront_html( $text );
	}

	/**
	 * Grouped tags for admin picker modal.
	 *
	 * @param string $context Context filter: deal|product|cart|all.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_admin_groups( $context = 'deal' ) {
		self::load();

		$grouped = array();

		foreach ( self::$groups as $group_key => $group_label ) {
			$items = array();

			foreach ( self::$tags as $tag ) {
				if ( $tag->get_group_key() !== $group_key ) {
					continue;
				}

				if ( 'all' !== $context && ! $tag->supports_context( $context ) ) {
					continue;
				}

				$items[] = $tag->get_localize_data();
			}

			if ( empty( $items ) ) {
				continue;
			}

			usort(
				$items,
				static function ( $a, $b ) {
					return (int) $a['priority'] - (int) $b['priority'];
				}
			);

			$grouped[] = array(
				'key'   => $group_key,
				'label' => $group_label,
				'tags'  => $items,
			);
		}

		/**
		 * Filter grouped dynamic tags for admin UI.
		 *
		 * @param array<int, array<string, mixed>> $grouped Groups.
		 * @param string                           $context Context key.
		 */
		return apply_filters( 'wpext_dealpulse_dynamic_tag_groups', $grouped, $context );
	}

	/**
	 * Flat export for JS localize.
	 *
	 * @return array<string, mixed>
	 */
	public static function export_for_admin() {
		return array(
			'groups'   => self::get_admin_groups( 'all' ),
			'contexts' => array(
				array(
					'value' => 'deal',
					'label' => __( 'Deal content', 'dealpulse' ),
				),
				array(
					'value' => 'product',
					'label' => __( 'Product page', 'dealpulse' ),
				),
				array(
					'value' => 'cart',
					'label' => __( 'Cart & checkout', 'dealpulse' ),
				),
			),
		);
	}
}

/**
 * Summary.
 * @param string                      $group_key   Group slug.
 * @param WPEXT_Dealpulse_Dynamic_Tag $tag         Tag instance.
 * @param string                      $group_label Group label.
 * @return void
 */
function wpext_dealpulse_register_dynamic_tag( $group_key, $tag, $group_label = '' ) {
	WPEXT_Dealpulse_Dynamic_Tag_Registry::register( $group_key, $tag, $group_label );
}
