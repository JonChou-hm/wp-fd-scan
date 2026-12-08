<?php
/**
 * Front-end tab output.
 *
 * @package TabKit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds custom tabs and applies default tab overrides on the product page.
 */
class TabKit_Frontend {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_filter( 'woocommerce_product_tabs', array( __CLASS__, 'filter_tabs' ), 98 );
		// Runs late so it sees tabs added by YIKES whatever priority it uses.
		add_filter( 'woocommerce_product_tabs', array( __CLASS__, 'hide_migrated_yikes_tabs' ), 999 );
	}

	/**
	 * Hide YIKES tabs that were already imported into TabKit, so customers never
	 * see the same tab twice while both plugins are active. YIKES data is untouched.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function hide_migrated_yikes_tabs( $tabs ) {
		try {
			return self::do_hide_migrated_yikes_tabs( $tabs );
		} catch ( Throwable $e ) {
			self::log_error( $e );
			return $tabs;
		}
	}

	/**
	 * Unguarded body of hide_migrated_yikes_tabs().
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	private static function do_hide_migrated_yikes_tabs( $tabs ) {
		global $product;
		if ( ! $product instanceof WC_Product || ! is_array( $tabs ) ) {
			return $tabs;
		}
		return self::remove_migrated_yikes_tabs( $tabs, $product->get_id() );
	}

	/**
	 * Remove from $tabs every YIKES tab of a product that has a TabKit copy.
	 *
	 * @param array $tabs       Tabs.
	 * @param int   $product_id Product ID.
	 * @return array
	 */
	public static function remove_migrated_yikes_tabs( $tabs, $product_id ) {
		$migrated = array();
		foreach ( tabkit_get_product_tabs( $product_id ) as $tab ) {
			if ( 0 === strpos( (string) $tab['source'], 'yikes:' ) ) {
				$migrated[] = substr( $tab['source'], 6 );
			}
		}
		if ( ! $migrated ) {
			return $tabs;
		}
		$core = array( 'description', 'additional_information', 'reviews' );
		foreach ( $migrated as $yid ) {
			if ( isset( $tabs[ $yid ] ) && ! in_array( $yid, $core, true ) && 0 !== strpos( $yid, 'tabkit-' ) ) {
				unset( $tabs[ $yid ] );
			}
		}
		return $tabs;
	}

	/**
	 * Filter WooCommerce product tabs.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function filter_tabs( $tabs ) {
		try {
			return self::do_filter_tabs( $tabs );
		} catch ( Throwable $e ) {
			// Fall back to the untouched WooCommerce tabs.
			self::log_error( $e );
			return $tabs;
		}
	}

	/**
	 * Unguarded body of filter_tabs().
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	private static function do_filter_tabs( $tabs ) {
		global $product;
		if ( ! $product instanceof WC_Product ) {
			return $tabs;
		}
		$product_id = $product->get_id();

		// Default tab overrides.
		$defaults = get_post_meta( $product_id, TABKIT_META_DEFAULTS, true );
		if ( is_array( $defaults ) ) {
			foreach ( $defaults as $key => $conf ) {
				if ( ! isset( $tabs[ $key ] ) || ! is_array( $conf ) ) {
					continue;
				}
				if ( ! empty( $conf['hidden'] ) ) {
					unset( $tabs[ $key ] );
					continue;
				}
				if ( ! empty( $conf['title'] ) ) {
					$tabs[ $key ]['title'] = $conf['title'];
				}
				if ( isset( $conf['priority'] ) && '' !== $conf['priority'] ) {
					$tabs[ $key ]['priority'] = (int) $conf['priority'];
				}
			}
		}

		// Custom and saved tabs.
		$priority = 50;
		foreach ( tabkit_get_product_tabs( $product_id ) as $tab ) {
			$resolved = self::resolve( $tab );
			if ( ! $resolved ) {
				continue;
			}
			$id = 'tabkit-' . $tab['key'];
			while ( isset( $tabs[ $id ] ) ) {
				$id .= '-x';
			}
			$tabs[ $id ] = array(
				'title'          => $resolved['title'],
				'priority'       => $priority,
				'callback'       => array( __CLASS__, 'render' ),
				'tabkit_content' => $resolved['content'],
				'tabkit_title'   => $resolved['title'],
			);
			++$priority;
		}
		return $tabs;
	}

	/**
	 * Resolve a stored tab into title and content.
	 *
	 * @param array $tab Tab.
	 * @return array|null
	 */
	public static function resolve( $tab ) {
		if ( 'saved' === $tab['type'] ) {
			$post = get_post( (int) $tab['saved_id'] );
			if ( ! $post || TabKit_Saved_Tabs::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
				return null;
			}
			return array(
				'title'   => $post->post_title,
				'content' => $post->post_content,
			);
		}
		if ( '' === $tab['title'] ) {
			return null;
		}
		return array(
			'title'   => $tab['title'],
			'content' => $tab['content'],
		);
	}

	/**
	 * Render a tab panel.
	 *
	 * @param string $key Tab key.
	 * @param array  $tab Tab data.
	 */
	public static function render( $key, $tab ) {
		ob_start();
		try {
			self::do_render( $tab );
			ob_end_flush();
		} catch ( Throwable $e ) {
			// Discard partial output so the page markup stays intact.
			ob_end_clean();
			self::log_error( $e );
		}
	}

	/**
	 * Log a caught error, only when WP_DEBUG is on.
	 *
	 * @param Throwable $e Error.
	 */
	private static function log_error( $e ) {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Only when WP_DEBUG is on.
			error_log( sprintf( 'TabKit: %s caught: %s in %s:%d', get_class( $e ), $e->getMessage(), $e->getFile(), $e->getLine() ) );
		}
	}

	/**
	 * Unguarded body of render().
	 *
	 * @param array $tab Tab data.
	 */
	private static function do_render( $tab ) {
		$settings = tabkit_get_settings();
		if ( ! empty( $settings['show_heading'] ) ) {
			echo '<h2>' . esc_html( $tab['tabkit_title'] ) . '</h2>';
		}
		$content = isset( $tab['tabkit_content'] ) ? $tab['tabkit_content'] : '';
		if ( 'the_content' === $settings['content_filter'] ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter.
			$content = apply_filters( 'the_content', $content );
		} else {
			$content = wpautop( do_shortcode( $content ) );
		}
		echo wp_kses_post( $content );
	}
}
