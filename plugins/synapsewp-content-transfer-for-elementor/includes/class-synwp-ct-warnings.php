<?php
/**
 * Detects things in an imported page that need manual attention.
 *
 * Warnings never block an import.
 *
 * @package Content_Transfer_For_Elementor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Import warnings scanner.
 */
final class SynWP_CT_Warnings {

	/**
	 * Widget types that ship with Elementor Pro.
	 */
	const PRO_WIDGETS = array(
		'animated-headline',
		'archive-posts',
		'author-box',
		'blockquote',
		'call-to-action',
		'code-highlight',
		'countdown',
		'flip-box',
		'form',
		'gallery',
		'global',
		'hotspot',
		'login',
		'loop-carousel',
		'loop-grid',
		'lottie',
		'media-carousel',
		'mega-menu',
		'nav-menu',
		'nested-carousel',
		'off-canvas',
		'paypal-button',
		'portfolio',
		'post-comments',
		'post-info',
		'post-navigation',
		'posts',
		'price-list',
		'price-table',
		'progress-tracker',
		'reviews',
		'search',
		'search-form',
		'share-buttons',
		'sitemap',
		'slides',
		'stripe-button',
		'table-of-contents',
		'template',
		'testimonial-carousel',
		'video-playlist',
	);

	/**
	 * Widget type prefixes that ship with Elementor Pro.
	 */
	const PRO_WIDGET_PREFIXES = array( 'theme-', 'woocommerce-', 'wc-', 'facebook-' );

	/**
	 * Warnings that apply to the whole file (version differences).
	 *
	 * @param array $source        `source` block of the file.
	 * @param bool  $has_elementor Whether any page in the file uses Elementor.
	 * @return string[]
	 */
	public static function for_file( array $source, $has_elementor ) {
		if ( ! $has_elementor ) {
			return array();
		}

		$warnings = array();
		$local    = SynWP_CT_Elementor::version();
		$remote   = isset( $source['elementor_version'] ) && is_string( $source['elementor_version'] ) ? $source['elementor_version'] : '';

		if ( null === $local ) {
			$warnings[] = __( 'The Elementor plugin is not active on this site. The Elementor data was saved, but the content will not render as designed until Elementor is activated.', 'synapsewp-content-transfer-for-elementor' );
		} elseif ( '' !== $remote && $remote !== $local ) {
			/* translators: 1: Elementor version on the source site, 2: Elementor version on this site. */
			$warnings[] = sprintf( __( 'The Elementor version differs: the file was exported with %1$s, this site runs %2$s.', 'synapsewp-content-transfer-for-elementor' ), $remote, $local );
		}

		$local_pro  = SynWP_CT_Elementor::pro_version();
		$remote_pro = isset( $source['elementor_pro_version'] ) && is_string( $source['elementor_pro_version'] ) ? $source['elementor_pro_version'] : '';

		if ( '' !== $remote_pro && null === $local_pro ) {
			/* translators: %s: Elementor Pro version on the source site. */
			$warnings[] = sprintf( __( 'The source site runs Elementor Pro %s, but Elementor Pro is not active here.', 'synapsewp-content-transfer-for-elementor' ), $remote_pro );
		} elseif ( '' !== $remote_pro && $remote_pro !== $local_pro ) {
			/* translators: 1: Elementor Pro version on the source site, 2: Elementor Pro version on this site. */
			$warnings[] = sprintf( __( 'The Elementor Pro version differs: the file was exported with %1$s, this site runs %2$s.', 'synapsewp-content-transfer-for-elementor' ), $remote_pro, $local_pro );
		}

		return $warnings;
	}

	/**
	 * Warnings for one page.
	 *
	 * @param array  $elements      Elementor elements (may be empty).
	 * @param array  $page_settings Elementor page settings.
	 * @param string $content       Post content.
	 * @param bool   $same_site     Whether the file came from this site.
	 * @return string[]
	 */
	public static function for_page( array $elements, array $page_settings, $content, $same_site ) {
		$warnings     = array();
		$widget_types = array();
		$el_types     = array();
		$references   = array();

		SynWP_CT_Tree::walk_elements(
			$elements,
			function ( $element ) use ( &$widget_types, &$el_types, &$references ) {
				$el_type  = isset( $element['elType'] ) && is_string( $element['elType'] ) ? $element['elType'] : '';
				$settings = isset( $element['settings'] ) && is_array( $element['settings'] ) ? $element['settings'] : array();

				if ( 'widget' === $el_type && isset( $element['widgetType'] ) && is_string( $element['widgetType'] ) ) {
					$widget_types[ $element['widgetType'] ] = true;
					self::collect_widget_references( $element['widgetType'], $settings, $element, $references );
				} elseif ( '' !== $el_type ) {
					$el_types[ $el_type ] = true;
				}
			}
		);

		$warnings = array_merge( $warnings, self::availability_warnings( array_keys( $widget_types ), array_keys( $el_types ) ) );

		// IDs, menus and globals only point at the wrong thing when the page moved to another site.
		if ( $same_site ) {
			return $warnings;
		}

		foreach ( self::find_template_shortcodes( array( $elements, $content ) ) as $template_id ) {
			/* translators: %s: template ID. */
			$references[] = sprintf( __( '[elementor-template] shortcode pointing at template #%s', 'synapsewp-content-transfer-for-elementor' ), $template_id );
		}

		$dynamic = self::find_dynamic_tags( $elements );
		if ( $dynamic ) {
			/* translators: %s: comma-separated list of dynamic tag names. */
			$references[] = sprintf( __( 'Dynamic tags (may reference posts, popups or fields by ID): %s', 'synapsewp-content-transfer-for-elementor' ), implode( ', ', $dynamic ) );
		}

		foreach ( array_unique( $references ) as $reference ) {
			/* translators: %s: description of a widget or setting that references something by ID. */
			$warnings[] = sprintf( __( 'Check by hand: %s', 'synapsewp-content-transfer-for-elementor' ), $reference );
		}

		$globals = self::find_globals( array( $elements, $page_settings ) );
		if ( $globals ) {
			/* translators: %s: comma-separated list of global colour/font IDs. */
			$warnings[] = sprintf( __( 'Uses global colours/fonts from the source site\'s Kit (%s). This site\'s Kit values are used instead, so colours and fonts may differ.', 'synapsewp-content-transfer-for-elementor' ), implode( ', ', $globals ) );
		}

		return $warnings;
	}

	/**
	 * Warnings for widget/element types that won't render here.
	 *
	 * @param string[] $widget_types Widget types used.
	 * @param string[] $el_types     Non-widget element types used.
	 * @return string[]
	 */
	private static function availability_warnings( array $widget_types, array $el_types ) {
		$warnings    = array();
		$pro_active  = null !== SynWP_CT_Elementor::pro_version();
		$pro_missing = array();
		$unavailable = array();

		foreach ( $widget_types as $type ) {
			$registered = SynWP_CT_Elementor::is_registered( 'widget', $type );

			if ( ! $pro_active && self::is_pro_widget( $type ) && true !== $registered ) {
				$pro_missing[] = $type;
			} elseif ( false === $registered ) {
				$unavailable[] = $type;
			}
		}

		if ( $pro_missing ) {
			/* translators: %s: comma-separated list of widget types. */
			$warnings[] = sprintf( __( 'Uses Elementor Pro widgets, but Elementor Pro is not active: %s. They will not render until Pro is activated.', 'synapsewp-content-transfer-for-elementor' ), implode( ', ', $pro_missing ) );
		}

		if ( $unavailable ) {
			/* translators: %s: comma-separated list of widget types. */
			$warnings[] = sprintf( __( 'Uses widgets that are not registered on this site (missing add-on plugin?): %s.', 'synapsewp-content-transfer-for-elementor' ), implode( ', ', $unavailable ) );
		}

		if ( in_array( 'container', $el_types, true ) && false === SynWP_CT_Elementor::is_container_active() ) {
			$warnings[] = __( 'Uses Flexbox Containers, but the Container feature is not active on this site (Elementor → Settings → Features).', 'synapsewp-content-transfer-for-elementor' );
		}

		$unknown = array();
		foreach ( $el_types as $type ) {
			if ( 'container' !== $type && false === SynWP_CT_Elementor::is_registered( $type ) ) {
				$unknown[] = $type;
			}
		}

		if ( $unknown ) {
			/* translators: %s: comma-separated list of element types. */
			$warnings[] = sprintf( __( 'Uses element types that are not available on this site: %s.', 'synapsewp-content-transfer-for-elementor' ), implode( ', ', $unknown ) );
		}

		return $warnings;
	}

	/**
	 * Whether a widget type belongs to Elementor Pro.
	 *
	 * @param string $type Widget type.
	 * @return bool
	 */
	private static function is_pro_widget( $type ) {
		if ( in_array( $type, self::PRO_WIDGETS, true ) || SynWP_CT_Elementor::is_pro_placeholder( $type ) ) {
			return true;
		}

		foreach ( self::PRO_WIDGET_PREFIXES as $prefix ) {
			if ( 0 === strpos( $type, $prefix ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Notes widgets whose settings point at site-specific IDs.
	 *
	 * @param string $type       Widget type.
	 * @param array  $settings   Widget settings.
	 * @param array  $element    Whole element.
	 * @param array  $references Collected descriptions.
	 */
	private static function collect_widget_references( $type, array $settings, array $element, array &$references ) {
		$scalar = function ( $key ) use ( $settings ) {
			return isset( $settings[ $key ] ) && is_scalar( $settings[ $key ] ) ? (string) $settings[ $key ] : '';
		};

		switch ( $type ) {
			case 'template':
				/* translators: %s: template ID. */
				$references[] = sprintf( __( 'Template widget pointing at template #%s', 'synapsewp-content-transfer-for-elementor' ), $scalar( 'template_id' ) );
				break;

			case 'global':
				$template_id = isset( $element['templateID'] ) && is_scalar( $element['templateID'] ) ? (string) $element['templateID'] : '';
				/* translators: %s: template ID. */
				$references[] = sprintf( __( 'Global widget linked to template #%s', 'synapsewp-content-transfer-for-elementor' ), $template_id );
				break;

			case 'loop-grid':
			case 'loop-carousel':
				/* translators: %s: template ID. */
				$references[] = sprintf( __( 'Loop widget using loop template #%s', 'synapsewp-content-transfer-for-elementor' ), $scalar( 'template_id' ) );
				break;

			case 'form':
				/* translators: %s: form name. */
				$references[] = sprintf( __( 'Form widget "%s" (email recipients, integrations and submission actions)', 'synapsewp-content-transfer-for-elementor' ), $scalar( 'form_name' ) );
				break;

			case 'login':
				$references[] = __( 'Login widget (redirect URLs)', 'synapsewp-content-transfer-for-elementor' );
				break;

			case 'nav-menu':
				/* translators: %s: menu slug or ID. */
				$references[] = sprintf( __( 'Nav Menu widget pointing at menu "%s"', 'synapsewp-content-transfer-for-elementor' ), $scalar( 'menu' ) );
				break;

			case 'mega-menu':
				$references[] = __( 'Mega Menu widget', 'synapsewp-content-transfer-for-elementor' );
				break;

			case 'wp-widget-nav_menu':
				$menu = isset( $settings['wp']['nav_menu'] ) && is_scalar( $settings['wp']['nav_menu'] ) ? (string) $settings['wp']['nav_menu'] : '';
				/* translators: %s: menu ID. */
				$references[] = sprintf( __( 'WordPress Menu widget pointing at menu #%s', 'synapsewp-content-transfer-for-elementor' ), $menu );
				break;

			case 'shortcode':
				if ( false !== strpos( $scalar( 'shortcode' ), '[elementor-template' ) ) {
					break; // Reported by find_template_shortcodes().
				}
				/* translators: %s: shortcode text. */
				$references[] = sprintf( __( 'Shortcode widget: %s', 'synapsewp-content-transfer-for-elementor' ), wp_html_excerpt( $scalar( 'shortcode' ), 80, '…' ) );
				break;

			default:
				if ( isset( $element['templateID'] ) ) {
					/* translators: %s: template ID. */
					$references[] = sprintf( __( 'Global widget linked to template #%s', 'synapsewp-content-transfer-for-elementor' ), is_scalar( $element['templateID'] ) ? (string) $element['templateID'] : '' );
				} elseif ( 0 === strpos( $type, 'wp-widget-' ) ) {
					/* translators: %s: widget type. */
					$references[] = sprintf( __( 'WordPress widget "%s" (its settings may reference IDs)', 'synapsewp-content-transfer-for-elementor' ), $type );
				}
		}
	}

	/**
	 * Template IDs used by [elementor-template] shortcodes in any string.
	 *
	 * @param mixed $node Decoded value.
	 * @return string[]
	 */
	private static function find_template_shortcodes( $node ) {
		$ids  = array();
		$scan = function ( $value ) use ( &$ids ) {
			if ( is_string( $value ) && false !== strpos( $value, '[elementor-template' ) && preg_match_all( '/\[elementor-template[^\]]*?\bid=["\']?(\d+)/', $value, $matches ) ) {
				foreach ( $matches[1] as $id ) {
					$ids[ $id ] = $id;
				}
			}
		};

		$scan( $node );
		SynWP_CT_Tree::walk_values(
			$node,
			function ( $key, $value ) use ( $scan ) {
				$scan( $value );
			}
		);

		return array_values( $ids );
	}

	/**
	 * Names of dynamic tags used anywhere in the tree.
	 *
	 * @param array $elements Elementor elements.
	 * @return string[]
	 */
	private static function find_dynamic_tags( array $elements ) {
		$names = array();

		SynWP_CT_Tree::walk_values(
			$elements,
			function ( $key, $value ) use ( &$names ) {
				if ( '__dynamic__' !== $key || ! is_array( $value ) ) {
					return;
				}

				foreach ( $value as $tag ) {
					if ( is_string( $tag ) && preg_match_all( '/\bname="([\w\-]+)"/', $tag, $matches ) ) {
						foreach ( $matches[1] as $name ) {
							$names[ $name ] = $name;
						}
					}
				}
			}
		);

		return array_values( $names );
	}

	/**
	 * Global colour/typography IDs referenced through `__globals__`.
	 *
	 * @param mixed $node Decoded value.
	 * @return string[] Like "colors: primary".
	 */
	private static function find_globals( $node ) {
		$globals = array();

		SynWP_CT_Tree::walk_values(
			$node,
			function ( $key, $value ) use ( &$globals ) {
				if ( '__globals__' !== $key || ! is_array( $value ) ) {
					return;
				}

				foreach ( $value as $reference ) {
					if ( is_string( $reference ) && preg_match( '#^globals/([\w\-]+)\?id=([\w\-]+)#', $reference, $matches ) ) {
						$label             = $matches[1] . ': ' . $matches[2];
						$globals[ $label ] = $label;
					}
				}
			}
		);

		ksort( $globals );

		/**
		 * Filters the global colour/font references the import warns about,
		 * for example to drop ones an add-on has mapped to this site's Kit.
		 *
		 * @param string[] $globals References like "colors: primary".
		 */
		return array_values( (array) apply_filters( 'synwp_ct_page_globals', array_values( $globals ) ) );
	}
}
