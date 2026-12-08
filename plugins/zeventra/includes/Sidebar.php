<?php

use Zeventra\Helper;

/**
 * Zeventra – Sidebar Widgets
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


if ( ! function_exists( 'zozo_eb_get_all_registered_wp_widgets' ) ) {
	/**
	 * Dynamically list every widget registered with the WordPress Widgets API.
	 * Mirrors Appearance → Widgets (core, theme, plugin, and custom widgets).
	 *
	 * @return array<string,string> id_base => widget name
	 */
	function zozo_eb_get_all_registered_wp_widgets() {
		global $wp_widget_factory;

		$widgets = array();

		if ( empty( $wp_widget_factory ) || empty( $wp_widget_factory->widgets ) || ! is_array( $wp_widget_factory->widgets ) ) {
			return $widgets;
		}

		foreach ( $wp_widget_factory->widgets as $widget_obj ) {
			if ( ! $widget_obj instanceof WP_Widget ) {
				continue;
			}

			$id_base = isset( $widget_obj->id_base ) ? (string) $widget_obj->id_base : '';
			$name    = isset( $widget_obj->name ) ? (string) $widget_obj->name : '';

			if ( '' === $id_base ) {
				continue;
			}

			$widgets[ $id_base ] = $name !== '' ? $name : $id_base;
		}

		/**
		 * Filter the widgets available in Event Builder sidebar drag & drop controls.
		 *
		 * @param array<string,string> $widgets id_base => name
		 */
		return apply_filters( 'zozo_eb_registered_sidebar_widgets', $widgets );
	}
}

if ( ! function_exists( 'zozo_get_widget_area_choices' ) ) {
	/**
	 * Registered widget areas for sidebar select controls.
	 *
	 * @return array<string, string>
	 */
	function zozo_get_widget_area_choices() {
		global $wp_registered_sidebars;

		$choices = array(
			'' => __( '— Select Widget Area —', 'zeventra' ),
		);

		if ( ! empty( $wp_registered_sidebars ) && is_array( $wp_registered_sidebars ) ) {
			foreach ( $wp_registered_sidebars as $sidebar ) {
				if ( empty( $sidebar['id'] ) || empty( $sidebar['name'] ) ) {
					continue;
				}
				$choices[ $sidebar['id'] ] = $sidebar['name'];
			}
		}

		return $choices;
	}
}

if ( ! function_exists( 'zozo_eb_get_tax_single_sidebar_option_keys' ) ) {
	/**
	 * Option key map for taxonomy/single sidebar contexts (not Event Single).
	 *
	 * @param string $context organizer|location|speaker|category|tag|label
	 * @return array{enable:string,align:string,left:string,right:string}|array{}
	 */
	function zozo_eb_get_tax_single_sidebar_option_keys( $context ) {
		$map = array(
			'organizer' => array(
				'align'  => 'zozo_org_sidebar_alignment',
				'left'   => 'zozo_org_sidebar_left_widgets',
				'right'  => 'zozo_org_sidebar_right_widgets',
			),
			'location'  => array(
				'align'  => 'zozo_loc_sidebar_alignment',
				'left'   => 'zozo_loc_sidebar_left_widgets',
				'right'  => 'zozo_loc_sidebar_right_widgets',
			),
			'speaker'   => array(
				'align'  => 'zozo_speaker_sidebar_alignment',
				'left'   => 'zozo_speaker_sidebar_left_widgets',
				'right'  => 'zozo_speaker_sidebar_right_widgets',
			),
			'category'  => array(
				'align'  => 'zozo_event_category_sidebar_alignment',
				'left'   => 'zozo_event_category_sidebar_left_widgets',
				'right'  => 'zozo_event_category_sidebar_right_widgets',
			),
			'tag'       => array(
				'align'  => 'zozo_tag_sidebar_alignment',
				'left'   => 'zozo_tag_sidebar_left_widgets',
				'right'  => 'zozo_tag_sidebar_right_widgets',
			),
			'label'     => array(
				'align'  => 'zozo_event_label_sidebar_alignment',
				'left'   => 'zozo_event_label_sidebar_left_widgets',
				'right'  => 'zozo_event_label_sidebar_right_widgets',
			),
		);

		$context = sanitize_key( (string) $context );
		return isset( $map[ $context ] ) ? $map[ $context ] : array();
	}
}

if ( ! function_exists( 'zozo_eb_get_tax_single_sidebar_config' ) ) {
	/**
	 * Resolve Left/Right sidebar config for Organizer/Location/Speaker/Category/Tag/Label singles.
	 * Does not support "both" sidebars (Event Single only).
	 *
	 * @param string     $context Context key.
	 * @param array|null $opts    Plugin options; defaults to zozo_eventcalendar.
	 * @return array{
	 *   enabled:bool,position:string,has_left:bool,has_right:bool,
	 *   left_widgets:string,right_widgets:string,active_widgets:string,
	 *   main_col:string,container_class:string
	 * }
	 */
	function zozo_eb_get_tax_single_sidebar_config( $context, $opts = null ) {
		if ( ! is_array( $opts ) ) {
			$opts = get_option( 'zozo_eventcalendar', array() );
			if ( ! is_array( $opts ) ) {
				$opts = array();
			}
		}

		$keys = zozo_eb_get_tax_single_sidebar_option_keys( $context );

		$defaults = array(
			'enabled'          => false,
			'position'         => 'right',
			'has_left'         => false,
			'has_right'        => false,
			'left_widgets'     => 'zozo-event-left-sidebar',
			'right_widgets'    => 'zozo-event-right-sidebar',
			'active_widgets'   => 'zozo-event-right-sidebar',
			'main_col'         => 'col-lg-12',
			'container_class'  => 'no-sidebar',
		);

		if ( empty( $keys ) ) {
			return $defaults;
		}

		$enabled  = isset( $opts[ $keys['align'] ] ) && $opts[ $keys['align'] ] !== 'none';
		$position = isset( $opts[ $keys['align'] ] ) && $opts[ $keys['align'] ] !== 'none' ? sanitize_key( (string) $opts[ $keys['align'] ] ) : 'right';
		if ( ! in_array( $position, array( 'left', 'right' ), true ) ) {
			$position = 'right';
		}

		$left_widgets = ! empty( $opts[ $keys['left'] ] )
			? sanitize_key( (string) $opts[ $keys['left'] ] )
			: 'zozo-event-left-sidebar';
		$right_widgets = ! empty( $opts[ $keys['right'] ] )
			? sanitize_key( (string) $opts[ $keys['right'] ] )
			: 'zozo-event-right-sidebar';

		$has_left  = $enabled && 'left' === $position;
		$has_right = $enabled && 'right' === $position;

		return array(
			'enabled'         => $enabled,
			'position'        => $position,
			'has_left'        => $has_left,
			'has_right'       => $has_right,
			'left_widgets'    => $left_widgets,
			'right_widgets'   => $right_widgets,
			'active_widgets'  => $has_left ? $left_widgets : $right_widgets,
			'main_col'        => $enabled ? 'col-lg-8' : 'col-lg-12',
			'container_class' => $enabled ? 'has-sidebar' : 'no-sidebar',
		);
	}
}

if ( ! function_exists( 'zozo_eb_get_default_sidebar_widgets_dragdrop' ) ) {
	/**
	 * Default Enabled/Disabled drag-drop map built from all registered WP widgets.
	 * Prefer previously-default Event Builder widgets in Enabled when available.
	 *
	 * @return array{enabled:array<string,string>,disabled:array<string,string>}
	 */
	function zozo_eb_get_default_sidebar_widgets_dragdrop() {
		$all = zozo_eb_get_all_registered_wp_widgets();

		// Backward-compatible preferred defaults when those widgets exist.
		$preferred_enabled = array(
			'zozo_event_location_widget',
			'zozo_event_organizer_widget',
		);

		$enabled  = array();
		$disabled = array();

		if ( empty( $all ) ) {
			// Fallback when widgets_init has not run yet (e.g. early activation).
			return array(
				'enabled'  => array(
					'zozo_event_location_widget'  => esc_html__( 'Zeventra – Location Details', 'zeventra' ),
					'zozo_event_organizer_widget' => esc_html__( 'Zeventra – Organizer Details', 'zeventra' ),
				),
				'disabled' => array(
					'zozo_event_search'             => esc_html__( 'Zeventra – Search', 'zeventra' ),
					'zozo_event_details_widget'     => esc_html__( 'Zeventra – Event Details', 'zeventra' ),
					'zozo_event_speakers_widget'    => esc_html__( 'Zeventra – Speakers', 'zeventra' ),
					'zozo_event_countdown_widget'   => esc_html__( 'Zeventra – Countdown', 'zeventra' ),
					'zozo_eb_ticket_booking_widget' => esc_html__( 'Zeventra Ticket Booking', 'zeventra' ),
				),
			);
		}

		foreach ( $preferred_enabled as $id_base ) {
			if ( isset( $all[ $id_base ] ) ) {
				$enabled[ $id_base ] = $all[ $id_base ];
			}
		}

		foreach ( $all as $id_base => $label ) {
			if ( isset( $enabled[ $id_base ] ) ) {
				continue;
			}
			$disabled[ $id_base ] = $label;
		}

		return array(
			'enabled'  => $enabled,
			'disabled' => $disabled,
		);
	}
}

if ( ! function_exists( 'zozo_eb_get_sidebar_widget_class_map' ) ) {
	/**
	 * Map widget id_base => PHP class name from the live Widgets API.
	 *
	 * @return array<string,string>
	 */
	function zozo_eb_get_sidebar_widget_class_map() {
		global $wp_widget_factory;

		$map = array();

		if ( ! empty( $wp_widget_factory->widgets ) && is_array( $wp_widget_factory->widgets ) ) {
			foreach ( $wp_widget_factory->widgets as $widget_obj ) {
				if ( ! $widget_obj instanceof WP_Widget ) {
					continue;
				}
				$id_base = isset( $widget_obj->id_base ) ? (string) $widget_obj->id_base : '';
				if ( '' === $id_base ) {
					continue;
				}
				$map[ $id_base ] = get_class( $widget_obj );
			}
		}

		// Preserve known Event Builder mappings as a safety net.
		$legacy = array(
			'zozo_event_search'             => 'Zeventra_Event_Search_Widget',
			'zozo_event_location_widget'    => 'Zeventra_Sidebar_Event_Location_Widget',
			'zozo_event_organizer_widget'   => 'Zeventra_Sidebar_Event_Organizer_Widget',
			'zozo_event_details_widget'     => 'Zeventra_Sidebar_Event_Details_Widget',
			'zozo_event_speakers_widget'    => 'Zeventra_Sidebar_Event_Speakers_Widget',
			'zozo_event_countdown_widget'   => 'Zeventra_Event_Countdown_Wp_Widget',
			'zozo_eb_ticket_booking_widget' => 'Zeventra_EB_Ticket_Booking_Widget',
			'zozo_latest_events'            => 'Zeventra_Latest_Events_Widget',
		);

		foreach ( $legacy as $id_base => $class_name ) {
			if ( empty( $map[ $id_base ] ) && class_exists( $class_name ) ) {
				$map[ $id_base ] = $class_name;
			}
		}

		/**
		 * Filter sidebar widget class map used by the_widget() renderer.
		 *
		 * @param array<string,string> $map id_base => class
		 */
		return apply_filters( 'zozo_eb_sidebar_widget_class_map', $map );
	}
}

if ( ! function_exists( 'zozo_eb_sidebar_has_dragdrop_config' ) ) {
    function zozo_eb_sidebar_has_dragdrop_config( $widgets_config ) {
        if ( empty( $widgets_config ) || ! is_array( $widgets_config ) ) {
            return false;
        }

        return ! empty( $widgets_config['enabled'] ) || ! empty( $widgets_config['disabled'] );
    }
}

if ( ! function_exists( 'zozo_eb_normalize_sidebar_widgets_config' ) ) {
    function zozo_eb_normalize_sidebar_widgets_config( $widgets_config ) {
        $defaults = zozo_eb_get_default_sidebar_widgets_dragdrop();

        if ( class_exists( 'Zeventra_Framework' ) ) {
            return Zeventra_Framework::check_drag_drop_field_values( $widgets_config, $defaults );
        }

        if ( empty( $widgets_config ) || ! is_array( $widgets_config ) ) {
            return $defaults;
        }

        $enabled  = ( isset( $widgets_config['enabled'] ) && is_array( $widgets_config['enabled'] ) )
            ? $widgets_config['enabled']
            : array();
        $disabled = ( isset( $widgets_config['disabled'] ) && is_array( $widgets_config['disabled'] ) )
            ? $widgets_config['disabled']
            : array();
        $all_keys = array_keys( $defaults['enabled'] + $defaults['disabled'] );

        foreach ( $all_keys as $widget_key ) {
            if ( isset( $enabled[ $widget_key ] ) || isset( $disabled[ $widget_key ] ) ) {
                continue;
            }

            if ( isset( $defaults['enabled'][ $widget_key ] ) ) {
                $disabled[ $widget_key ] = $defaults['enabled'][ $widget_key ];
            }
        }

        return array(
            'enabled'  => $enabled,
            'disabled' => $disabled,
        );
    }
}

if ( ! function_exists( 'zozo_eb_get_sidebar_widget_default_instance' ) ) {
    function zozo_eb_get_sidebar_widget_default_instance( $widget_id ) {
        $defaults = array(
            'zozo_event_location_widget'    => array(
                'show_thumb'     => 1,
                'show_state'     => 1,
                'show_city'      => 1,
                'show_country'   => 1,
                'show_latitude'  => 1,
                'show_longitude' => 1,
                'show_desc'      => 1,
            ),
            'zozo_event_organizer_widget'   => array(
                'show_designation' => 1,
                'show_phone'       => 1,
                'show_email'       => 1,
                'show_website'     => 1,
                'show_social'      => 1,
            ),
            'zozo_event_details_widget'     => array(
                'show_date'      => 1,
                'show_time'      => 1,
                'show_location'  => 1,
                'show_organizer' => 1,
                'show_cost'      => 1,
                'show_status'    => 1,
            ),
            'zozo_eb_ticket_booking_widget' => array(
                'title' => '',
            ),
        );

        return isset( $defaults[ $widget_id ] ) ? $defaults[ $widget_id ] : array();
    }
}

if ( ! function_exists( 'zozo_eb_get_saved_sidebar_widget_instance' ) ) {
    function zozo_eb_get_saved_sidebar_widget_instance( $widget_id, $side = 'right' ) {
        $sidebar_id       = ( 'left' === $side ) ? 'zozo-event-left-sidebar' : 'zozo-event-right-sidebar';
        $sidebars_widgets = get_option( 'sidebars_widgets', array() );
        if ( ! is_array( $sidebars_widgets ) ) {
            $sidebars_widgets = array();
        }
        if ( isset( $sidebars_widgets['array_version'] ) ) {
            unset( $sidebars_widgets['array_version'] );
        }
        /**
         * Filters the list of sidebars and their widgets.
         *
         * Uses the public sidebars_widgets option and filter instead of private Core APIs.
         *
         * @param array $sidebars_widgets An associative array of sidebars and their widgets.
         */
        $sidebars_widgets = apply_filters( 'sidebars_widgets', $sidebars_widgets ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.
        $search_sidebars  = array_unique(
            array( $sidebar_id, 'zozo-event-left-sidebar', 'zozo-event-right-sidebar' )
        );
        $widget_option    = get_option( 'widget_' . $widget_id, array() );

        if ( is_array( $sidebars_widgets ) ) {
            foreach ( $search_sidebars as $search_sidebar ) {
                if ( empty( $sidebars_widgets[ $search_sidebar ] ) || ! is_array( $sidebars_widgets[ $search_sidebar ] ) ) {
                    continue;
                }

                foreach ( $sidebars_widgets[ $search_sidebar ] as $registered_widget_id ) {
                    if ( strpos( $registered_widget_id, $widget_id . '-' ) !== 0 ) {
                        continue;
                    }

                    $number = (int) substr( $registered_widget_id, strlen( $widget_id ) + 1 );

                    if ( isset( $widget_option[ $number ] ) && is_array( $widget_option[ $number ] ) ) {
                        return $widget_option[ $number ];
                    }
                }
            }
        }

        if ( is_array( $widget_option ) ) {
            foreach ( $widget_option as $key => $value ) {
                if ( is_numeric( $key ) && is_array( $value ) ) {
                    return $value;
                }
            }
        }

        return zozo_eb_get_sidebar_widget_default_instance( $widget_id );
    }
}

if ( ! function_exists( 'zozo_eb_render_event_sidebar_widgets' ) ) {
    function zozo_eb_render_event_sidebar_widgets( $side, $widgets_config ) {
        $side = ( 'left' === $side ) ? 'left' : 'right';

        if ( is_string( $widgets_config ) && '' !== $widgets_config ) {
            if ( is_active_sidebar( $widgets_config ) ) {
                dynamic_sidebar( $widgets_config );
            }
            return;
        }

        if ( ! zozo_eb_sidebar_has_dragdrop_config( $widgets_config ) ) {
            $sidebar_id = ( 'left' === $side ) ? 'zozo-event-left-sidebar' : 'zozo-event-right-sidebar';

            if ( is_active_sidebar( $sidebar_id ) ) {
                dynamic_sidebar( $sidebar_id );
            }

            return;
        }

        $widgets_config = zozo_eb_normalize_sidebar_widgets_config( $widgets_config );
        $enabled        = isset( $widgets_config['enabled'] ) && is_array( $widgets_config['enabled'] )
            ? $widgets_config['enabled']
            : array();

        if ( empty( $enabled ) ) {
            return;
        }

        $class_map   = zozo_eb_get_sidebar_widget_class_map();
        $widget_args = array(
            'before_widget' => '<div class="zozo-event-box widget">',
            'after_widget'  => '</div>',
            'before_title'  => '<h2 class="widget-title">',
            'after_title'   => '</h2>',
        );

        foreach ( $enabled as $widget_id => $widget_label ) {
            if ( empty( $class_map[ $widget_id ] ) || ! class_exists( $class_map[ $widget_id ] ) ) {
                continue;
            }

            $widget_class = $class_map[ $widget_id ];
            $instance     = zozo_eb_get_saved_sidebar_widget_instance( $widget_id, $side );

            the_widget( $widget_class, $instance, $widget_args );
        }
    }
}