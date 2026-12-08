<?php
/**
 * Thin, defensive wrapper around Elementor.
 *
 * Every other class talks to Elementor only through here, and every method
 * degrades gracefully when Elementor is not active.
 *
 * @package Content_Transfer_For_Elementor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Elementor compatibility layer.
 */
final class SynWP_CT_Elementor {

	/**
	 * Whether Elementor is loaded and usable.
	 *
	 * @return bool
	 */
	public static function is_active() {
		return did_action( 'elementor/loaded' ) && class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance );
	}

	/**
	 * Active Elementor version, or null.
	 *
	 * @return string|null
	 */
	public static function version() {
		return defined( 'ELEMENTOR_VERSION' ) ? (string) ELEMENTOR_VERSION : null;
	}

	/**
	 * Active Elementor Pro version, or null.
	 *
	 * @return string|null
	 */
	public static function pro_version() {
		return defined( 'ELEMENTOR_PRO_VERSION' ) ? (string) ELEMENTOR_PRO_VERSION : null;
	}

	/**
	 * Whether Elementor is enabled for a post type on this site.
	 *
	 * @param string $post_type Post type.
	 * @return bool
	 */
	public static function is_enabled_for_post_type( $post_type ) {
		// Elementor's own template library is always edited with Elementor.
		if ( 'elementor_library' === $post_type ) {
			return true;
		}

		$types = get_option( 'elementor_cpt_support', array( 'page', 'post' ) );

		return is_array( $types ) && in_array( $post_type, $types, true );
	}

	/**
	 * Whether an element or widget type is registered on this site.
	 *
	 * @param string      $el_type     Element type (`section`, `container`, `widget`, ...).
	 * @param string|null $widget_type Widget type when $el_type is `widget`.
	 * @return bool|null Null when Elementor is inactive and it can't be known.
	 */
	public static function is_registered( $el_type, $widget_type = null ) {
		if ( ! self::is_active() ) {
			return null;
		}

		try {
			$plugin = \Elementor\Plugin::$instance;

			if ( 'widget' === $el_type ) {
				$widget = null !== $widget_type ? $plugin->widgets_manager->get_widget_types( $widget_type ) : null;

				// Elementor Free registers locked placeholders for Pro widgets; those don't count.
				return null !== $widget && false === stripos( get_class( $widget ), 'Promotion' );
			}

			return null !== $plugin->elements_manager->get_element_types( $el_type );
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/**
	 * Whether Elementor Free registered a locked "Pro" placeholder for a widget type.
	 *
	 * @param string $widget_type Widget type.
	 * @return bool
	 */
	public static function is_pro_placeholder( $widget_type ) {
		if ( ! self::is_active() ) {
			return false;
		}

		try {
			$widget = \Elementor\Plugin::$instance->widgets_manager->get_widget_types( $widget_type );
		} catch ( \Throwable $e ) {
			return false;
		}

		return null !== $widget && false !== stripos( get_class( $widget ), 'Promotion' );
	}

	/**
	 * Whether the Flexbox Container feature is active.
	 *
	 * @return bool|null Null when unknown.
	 */
	public static function is_container_active() {
		if ( ! self::is_active() || ! isset( \Elementor\Plugin::$instance->experiments ) ) {
			return null;
		}

		try {
			return (bool) \Elementor\Plugin::$instance->experiments->is_feature_active( 'container' );
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/**
	 * Saves elements and page settings through Elementor's document API.
	 *
	 * @param int   $post_id  Post ID.
	 * @param array $elements Elementor elements.
	 * @param array $settings Page settings.
	 * @return true|WP_Error
	 */
	public static function save_document( $post_id, array $elements, array $settings ) {
		if ( ! self::is_active() || ! isset( \Elementor\Plugin::$instance->documents ) ) {
			return new WP_Error( 'synwp_ct_elementor_inactive', __( 'The Elementor plugin is not active.', 'synapsewp-content-transfer-for-elementor' ) );
		}

		try {
			$document = \Elementor\Plugin::$instance->documents->get( $post_id, false );

			if ( ! $document ) {
				return new WP_Error( 'synwp_ct_no_document', __( 'The Elementor plugin could not load a document for this post.', 'synapsewp-content-transfer-for-elementor' ) );
			}

			$saved = $document->save(
				array(
					'elements' => $elements,
					'settings' => $settings,
				)
			);
		} catch ( \Throwable $e ) {
			return new WP_Error( 'synwp_ct_document_save_failed', $e->getMessage() );
		}

		if ( ! $saved ) {
			return new WP_Error( 'synwp_ct_document_save_failed', __( 'The Elementor plugin refused to save the document.', 'synapsewp-content-transfer-for-elementor' ) );
		}

		return true;
	}

	/**
	 * Clears Elementor's generated CSS so it is rebuilt on the next view.
	 */
	public static function clear_cache() {
		if ( ! self::is_active() || ! isset( \Elementor\Plugin::$instance->files_manager ) ) {
			return;
		}

		try {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		} catch ( \Throwable $e ) {
			// A cache that couldn't be cleared is regenerated by Elementor later anyway.
			unset( $e );
		}
	}

	/**
	 * "Edit with Elementor" URL for a post, or null if not applicable.
	 *
	 * @param int $post_id Post ID.
	 * @return string|null
	 */
	public static function edit_url( $post_id ) {
		if ( ! self::is_active() || 'builder' !== get_post_meta( $post_id, '_elementor_edit_mode', true ) ) {
			return null;
		}

		return add_query_arg(
			array(
				'post'   => (int) $post_id,
				'action' => 'elementor',
			),
			admin_url( 'post.php' )
		);
	}
}
