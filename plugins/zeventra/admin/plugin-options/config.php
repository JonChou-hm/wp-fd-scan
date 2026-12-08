<?php

use Zeventra\Admin\PluginOptions\Framework;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

Framework::zozo_eventbuilder_set_section(array(
    'title' => __('Colors Setting', 'zeventra'),
    'id'    => 'appearance_section',
));
Framework::zozo_eventbuilder_sub_section(array(
    'title'  => __('Colors', 'zeventra'),
    'id'     => 'appearance_section_sub',
    'fields' => array(
        array(
            'id'          => 'primary_color',
            'type'        => 'color',
            'color-type'  => 'normal',
            'title'       => __( 'Primary Color', 'zeventra' ),
            'description' => __( 'Set the primary color used throughout the event booking interface and plugin styling.', 'zeventra' ),
            'default'     => array(
                'normal' => '#00AFFF',
            ),
        ),
        array(
            'id'          => 'secondary_color',
            'type'        => 'color',
            'color-type'  => 'normal',
            'title'       => __( 'Secondary Color', 'zeventra' ),
            'description' => __( 'Set the secondary color used throughout the event booking interface and plugin styling.', 'zeventra' ),
            'default'     => array(
                'normal' => '#001119',
            ),
        ),
    ),
));
Framework::zozo_eventbuilder_end_section();

Framework::zozo_eventbuilder_set_section(array(
    'title' => __('Page Title', 'zeventra'),
    'id'    => 'zozo_page_title',
));
Framework::zozo_eventbuilder_sub_section(array(
    'title'  => __('Page Title Settings', 'zeventra'),
    'id'     => 'zozo_page_title_sub',
    'fields' => array(
        array(
            'id'      => 'show_page_title',
            'type'    => 'toggle',
            'title'   => __('Show Page Title', 'zeventra'),
            'default' => true,
            'description' => __('Enable or disable the page title section.', 'zeventra'),
        ),
        array(
            'id'          => 'page_title_bg',
            'type'        => 'background',
            'title'       => __('Page Title Background', 'zeventra'),
            'description' => __('Upload background image for page title area.', 'zeventra'),
            'required'    => array('show_page_title', '=', array('true')),
        ),
        array(
            'id'      => 'zozo_page_title_alignment',
            'type'    => 'select',
            'title'   => __('Page Title Alignment', 'zeventra'),
            'choices' => array(
                'left'   => 'Left',
                'center' => 'Center',
                'right'  => 'Right',
            ),
            'default' => 'center',
            'required'    => array('show_page_title', '=', array('true')),
        ),
        array(
            'id'          => 'page_title_color',
            'type'        => 'color',
            'title'       => __('Page Title Color', 'zeventra'),
            'description' => __('Set the color of the page title text.', 'zeventra'),
            'default'     => '#ffffff',
            'alpha'       => true,
            'required'    => array('show_page_title', '=', array('true')),
        ),
        array(
            'id'          => 'breadcrumb_color',
            'type'        => 'color',
            'title'       => __('Breadcrumb Color', 'zeventra'),
            'description' => __('Set breadcrumb text color.', 'zeventra'),
            'default'     => '#ffffff',
            'alpha'       => true,
            'required'    => array('show_page_title', '=', array('true')),
        ),
        array(
            'id'          => 'breadcrumb_link_color',
            'type'        => 'color',
            'color-type'  => 'normal,hover',
            'title'       => __('Breadcrumb Link Color', 'zeventra'),
            'description' => __('Set breadcrumb link color.', 'zeventra'),
            'default'     => '#ffffff',
            'alpha'       => true,
            'required'    => array('show_page_title', '=', array('true')),
        ),
        array(
            'id'      => 'enable_overlay',
            'type'    => 'toggle',
            'title'   => __('Enable Overlay', 'zeventra'),
            'default' => true,
            'required'    => array('show_page_title', '=', array('true')),
        ),
        array(
            'id'          => 'page_title_overlay',
            'type'        => 'color',
            'title'       => __('Overlay Color', 'zeventra'),
            'description' => __('Choose overlay color.', 'zeventra'),
            'default'     => '#7e73733d',
            'alpha'       => true,
            'required'    => array('enable_overlay', '=', array('true')),
        ),
    ),
));
Framework::zozo_eventbuilder_end_section();

Framework::zozo_eventbuilder_set_section(array(
    'title' => __('General Settings', 'zeventra'),
    'id'    => 'zozo_general_settings',
));
Framework::zozo_eventbuilder_sub_section(array(
    'title'  => __('General Settings', 'zeventra'),
    'id'     => 'zozo_general_settings_sub',
    'fields' => array(
        array(
            'id'          => 'zozo_event_time_format',
            'type'        => 'select',
            'title'       => __('Event Time Format', 'zeventra'),
            'description' => __('Choose how event times are displayed across the site (12-hour with AM/PM or 24-hour).', 'zeventra'),
            'choices'     => array(
                '12' => __('12-hour', 'zeventra'),
                '24' => __('24-hour', 'zeventra'),
            ),
            'default'     => '24',
        ),
        array(
            'id'          => 'zozo_event_rewrite_slug',
            'type'        => 'text',
            'title'       => __( 'Event URL Slug', 'zeventra' ),
            'description' => __( 'Customize the URL slug used for events. After changing the slug, save the permalink settings to apply the new event URLs.', 'zeventra' ),
            'default'     => 'zozo-events',
        ),
		array(
			'id'          => 'google_maps_api_key',
			'type'        => 'text',
			'title'       => __( 'Google Maps API Key', 'zeventra' ),
			'description' => __( 'Browser key for the Multi-event Map View (Maps JavaScript API). Restrict the key by HTTP referrer in Google Cloud Console. Google Maps usage may incur billing. Single-event and venue archive embeds do not require this key.', 'zeventra' ),
			'default'     => '',
		),
    ),
));
Framework::zozo_eventbuilder_end_section();

Framework::zozo_eventbuilder_set_section(array(
    'title' => __('Event Single', 'zeventra'),
    'id'    => 'zozo_event_single',
));
Framework::zozo_eventbuilder_sub_section(array(
    'title'  => __('Event Single Settings', 'zeventra'),
    'id'     => 'zozo_event_single_sub',
    'fields' => array(
        array(
            'id'          => 'zozo_event_show_page_title',
            'type'        => 'toggle',
            'title'       => __('Enable Page Title', 'zeventra'),
            'default'     => true,
            'description' => __('Enable or disable the page title section on single event pages.', 'zeventra'),
        ),
        array(
			'id'          => 'zozo_layout_width',
			'type'        => 'select',
			'title'       => __( 'Event Content Layout Width', 'zeventra' ),
			'description' => __( 'Controls the content container below the event header. The header always spans full width. Choose Boxed or Full Width for the content area.', 'zeventra' ),
			'choices'     => array(
				'boxed'     => __( 'Boxed', 'zeventra' ),
				'fullwidth' => __( 'Full Width', 'zeventra' ),
			),
			'default'     => 'boxed',
		),
        array(
			'id'          => 'zozo_event_header_items',
			'type'        => 'dragdrop',
			'title'       => __( 'Event Header Items', 'zeventra' ),
			'description' => __( 'Enable, disable and reorder items shown in the full-width event header.', 'zeventra' ),
			'default'     => array(
				'enabled'  => array(
					'thumbnail' => __( 'Featured Image', 'zeventra' ),
					'title'     => __( 'Title', 'zeventra' ),
					
				),
				'disabled' => array(
					'countdown'     => __( 'Countdown', 'zeventra' ),
                    'gallery'   => __( 'Gallery', 'zeventra' ),
                    'map'       => __( 'Location Map', 'zeventra' ),
					'meta_top'      => __( 'Top Meta', 'zeventra' ),
					'meta_bottom'   => __( 'Bottom Meta', 'zeventra' ),
					'event_actions' => __( 'Event Actions', 'zeventra' ),
				),
			),
		),
        array(
			'id'          => 'zozo_event_top_meta_items',
			'type'        => 'dragdrop',
			'title'       => __( 'Event Top Meta Items', 'zeventra' ),
			'description' => __( 'Meta items shown in the header top meta area (when Top Meta is enabled in Header Items).', 'zeventra' ),
			'default'     => array(
				'left'     => array(
					'event_date' => __( 'Date', 'zeventra' ),
					'event_time' => __( 'Time', 'zeventra' ),
				),
				'right'    => array(
                    'event_cost'       => __( 'Price / Cost', 'zeventra' ),
				),
				'disabled' => array(
					'event_status'     => __( 'Status', 'zeventra' ),
					'event_location' => __( 'Location', 'zeventra' ),
					'event_organizer'  => __( 'Organizer', 'zeventra' ),
					'event_labels'     => __( 'Labels', 'zeventra' ),
					'event_categories' => __( 'Categories', 'zeventra' ),
					'event_tags'       => __( 'Tags', 'zeventra' ),
					'post_date'        => __( 'Published Date', 'zeventra' ),
					'post_author'      => __( 'Author', 'zeventra' ),
					'social_share'     => __( 'Social Share', 'zeventra' ),
				),
			),
		),
        array(
			'id'          => 'zozo_event_bottom_meta_items',
			'type'        => 'dragdrop',
			'title'       => __( 'Event Bottom Meta Items', 'zeventra' ),
			'description' => __( 'Meta items shown in the header bottom meta area (when Bottom Meta is enabled in Header Items).', 'zeventra' ),
			'default'     => array(
				'left'     => array(),
				'right'    => array(),
				'disabled' => array(
                    'event_date' => __( 'Date', 'zeventra' ),
					'event_time' => __( 'Time', 'zeventra' ),
					'event_status'     => __( 'Status', 'zeventra' ),
                    'event_location' => __( 'Location', 'zeventra' ),
					'event_cost'       => __( 'Price / Cost', 'zeventra' ),
					'event_organizer'  => __( 'Organizer', 'zeventra' ),
					'event_labels'     => __( 'Labels', 'zeventra' ),
					'event_categories' => __( 'Categories', 'zeventra' ),
					'event_tags'       => __( 'Tags', 'zeventra' ),
					'post_date'        => __( 'Published Date', 'zeventra' ),
					'post_author'      => __( 'Author', 'zeventra' ),
					'social_share'     => __( 'Social Share', 'zeventra' ),
				),
			),
		),
        array(
			'id'          => 'zozo_event_section_order',
			'type'        => 'dragdrop',
			'title'       => __( 'Event Page Sections', 'zeventra' ),
			'description' => __( 'Drag and drop to reorder content sections below the header. Disable any section you do not want to display. The legacy Feature+Title (hero) key is ignored when the modern header is used.', 'zeventra' ),
			'default'     => array(
				'enabled'  => array(
					'excerpt'      => __( 'Description', 'zeventra' ),
					'details'      => __( 'Event Details', 'zeventra' ),
                    'organizer'    => __( 'Organizer Details', 'zeventra' ),
					'map'          => __( 'Location Map', 'zeventra' ),
					'booking'      => __( 'Booking', 'zeventra' ),
                    'speakers'        => __( 'Speakers', 'zeventra' ),
					'navigation'   => __( 'Navigation', 'zeventra' ),
				),
				'disabled' => array(
					'title'                 => __( 'Event Title', 'zeventra' ),
                    'event_labels'          => __( 'Event Labels', 'zeventra' ),
					'featured'              => __( 'Featured Image', 'zeventra' ),
					'gallery'               => __( 'Gallery', 'zeventra' ),
					'custom'                => __( 'Custom Fields', 'zeventra' ),
					'event_countdown'       => __( 'Event Countdown', 'zeventra' ),
					'location'              => __( 'Location Details', 'zeventra' ),
					'top_meta'              => __( 'Top Meta', 'zeventra' ),
					'bottom_meta'           => __( 'Bottom Meta', 'zeventra' ),
                    'event_schedule_list'   => __( 'Event Schedule List', 'zeventra' ),
					'event_schedule_tabs'   => __( 'Event Schedule Tabs', 'zeventra' ),
					'event_schedule_slider' => __( 'Event Schedule Slider', 'zeventra' ),
					'rsvp'                  => __( 'RSVP Form', 'zeventra' ),
				),
			),
		),
        array(
			'id'          => 'zozo_event_details_items',
			'type'        => 'dragdrop',
			'title'       => __( 'Event Details Fields', 'zeventra' ),
			'description' => __( 'Control which event detail fields are shown and arrange their display order.', 'zeventra' ),
			'default'     => array(
				'enabled'  => array(
					'event_date'      => __( 'Event Date', 'zeventra' ),
					'event_time'      => __( 'Event Time', 'zeventra' ),
					'event_location'  => __( 'Event Location', 'zeventra' ),
					'event_organizer' => __( 'Event Organizer', 'zeventra' ),
					'event_cost'      => __( 'Event Cost', 'zeventra' ),
					'event_repeating' => __( 'Event Repeating', 'zeventra' ),
					'event_status'    => __( 'Event Status', 'zeventra' ),
				),
				'disabled' => array(
					'event_capacity'   => __( 'Event Capacity', 'zeventra' ),
					'event_categories' => __( 'Event Categories', 'zeventra' ),
					'event_tags'       => __( 'Event Tags', 'zeventra' ),
					'event_labels'     => __( 'Event Labels', 'zeventra' ),
				),
			),
		),
        array(
			'id'          => 'zozo_sidebar_alignment',
			'type'        => 'select',
			'title'       => __( 'Sidebar Type', 'zeventra' ),
			'description' => __( 'Choose which sidebar layout to display on the single event page.', 'zeventra' ),
			'choices'     => array(
				'none'  => __( 'No Sidebar', 'zeventra' ),
				'right' => __( 'Right Sidebar', 'zeventra' ),
				'left'  => __( 'Left Sidebar', 'zeventra' ),
				'both'  => __( 'Both Sidebars', 'zeventra' ),
			),
			'default'     => 'none',
		),
		array(
			'id'          => 'zozo_sidebar_right_widgets',
			'type'        => 'select',
			'title'       => __( 'Right Sidebar Widget', 'zeventra' ),
			'description' => __( 'Select the widget area from Appearance → Widgets to display in the right sidebar.', 'zeventra' ),
			'choices'     => function_exists( 'zozo_get_widget_area_choices' ) ? zozo_get_widget_area_choices() : array(),
			'default'     => 'zozo-event-right-sidebar',
			'required'    => array( 'zozo_sidebar_alignment', '=', array( 'right', 'both' ) ),
		),
		array(
			'id'          => 'zozo_sidebar_left_widgets',
			'type'        => 'select',
			'title'       => __( 'Left Sidebar Widget', 'zeventra' ),
			'description' => __( 'Select the widget area from Appearance → Widgets to display in the left sidebar.', 'zeventra' ),
			'choices'     => function_exists( 'zozo_get_widget_area_choices' ) ? zozo_get_widget_area_choices() : array(),
			'default'     => 'zozo-event-left-sidebar',
			'required'    => array( 'zozo_sidebar_alignment', '=', array( 'left', 'both' ) ),
		),
    ),
));
Framework::zozo_eventbuilder_sub_section(array(
    'title'  => __('Related Events', 'zeventra'),
    'id'     => 'related_event_section_sub',
    'fields' => array(
        array(
            'id'          => 'zozo_single_related_events',
            'type'        => 'toggle',
            'title'       => __('Enable Related Events', 'zeventra'),
            'default'     => true,
            'description' => __('Enable or disable related events section on single event pages.', 'zeventra'),
        ),
        array(
            'id'          => 'zozo_single_related_events_count',
            'type'        => 'number',
            'title'       => __('Number of Related Events', 'zeventra'),
            'min'         => 2,
            'max'         => 12,
            'step'        => 1,
            'default'     => 3,
            'required'    => array( 'zozo_single_related_events', '=', array( 'true' ) ),
        ),
        array(
            'id'          => 'zozo_single_related_events_by',
            'type'        => 'select',
            'title'       => __('Related Events Based On', 'zeventra'),
            'description' => __('Choose how related events are matched. Visibility is controlled by Related Events in Event Page Sections.', 'zeventra'),
            'choices'     => array(
                'category'  => __('Category', 'zeventra'),
                'tag'       => __('Tag', 'zeventra'),
                'label'     => __('Label', 'zeventra'),
                'organizer' => __('Organizer', 'zeventra'),
                'location'  => __('Location', 'zeventra'),
                'all'       => __('All Taxonomies', 'zeventra'),
            ),
            'default'     => 'category',
            'required'    => array( 'zozo_single_related_events', '=', array( 'true' ) ),
        ),
        array(
            'id'      => 'zozo_single_related_events_orderby',
            'type'    => 'select',
            'title'   => __('Order By', 'zeventra'),
            'choices' => array(
                'date'       => __('Date', 'zeventra'),
                'title'      => __('Title', 'zeventra'),
                'rand'       => __('Random', 'zeventra'),
                'menu_order' => __('Menu Order', 'zeventra'),
            ),
            'default' => 'date',
            'required'    => array( 'zozo_single_related_events', '=', array( 'true' ) ),
        ),
        array(
            'id'       => 'zozo_related_events_layout',
            'type'     => 'select',
            'title'    => __('Related Events Layout', 'zeventra'),
            'choices'  => array(
                'grid'   => __('Grid', 'zeventra'),
                'slider' => __('Slider', 'zeventra'),
            ),
            'default'  => 'grid',
            'required' => array( 'zozo_single_related_events', '=', array( 'true' ) ),
        ),
        array(
            'id'       => 'zozo_related_events_columns',
            'type'     => 'select',
            'title'    => __('Grid Columns', 'zeventra'),
            'choices'  => array(
                '2' => __('2 Columns', 'zeventra'),
                '3' => __('3 Columns', 'zeventra'),
                '4' => __('4 Columns', 'zeventra'),
            ),
            'default'  => '2',
            'required' => array('zozo_related_events_layout','=',array( 'grid' )),
        ),
        array(
            'id'       => 'zozo_related_slider_autoplay',
            'type'     => 'toggle',
            'title'    => __('Enable Slider Autoplay', 'zeventra'),
            'default'  => true,
            'on'       => __('Enable', 'zeventra'),
            'off'      => __('Disable', 'zeventra'),
            'required' => array(
                'zozo_related_events_layout',
                '=',
                array( 'slider' ),
            ),
        ),

        array(
            'id'       => 'zozo_related_slider_delay',
            'type'     => 'number',
            'title'    => __('Autoplay Delay (ms)', 'zeventra'),
            'min'      => 1000,
            'max'      => 10000,
            'step'     => 500,
            'default'  => 4000,
            'required' => array( 'zozo_related_slider_autoplay', '=', array( 'true' ), ),
        ),

        array(
            'id'       => 'zozo_related_slider_navigation',
            'type'     => 'toggle',
            'title'    => __('Show Navigation Arrows', 'zeventra'),
            'default'  => true,
            'on'       => __('Enable', 'zeventra'),
            'off'      => __('Disable', 'zeventra'),
            'required' => array(
                'zozo_related_events_layout',
                '=',
                array( 'slider' ),
            ),
        ),

        array(
            'id'       => 'zozo_related_slider_pagination',
            'type'     => 'toggle',
            'title'    => __('Show Pagination', 'zeventra'),
            'default'  => true,
            'on'       => __('Enable', 'zeventra'),
            'off'      => __('Disable', 'zeventra'),
            'required' => array(
                'zozo_related_events_layout',
                '=',
                array( 'slider' ),
            ),
        ),
        array(
            'id'       => 'zozo_related_slider_effect',
            'type'     => 'select',
            'title'    => __('Slider Effect', 'zeventra'),
            'choices'  => array(
                'slide'     => __('Slide', 'zeventra'),
                'coverflow' => __('Coverflow', 'zeventra'),
                'cube'      => __('Cube', 'zeventra'),
                'fade'      => __('Fade', 'zeventra'),
                'flip'      => __('Flip', 'zeventra'),
            ),
            'default'  => 'slide',
            'required' => array(
                'zozo_related_events_layout',
                '=',
                array( 'slider' ),
            ),
        ),
    )
 ));
 
    Framework::zozo_eventbuilder_sub_section(array(
        'title'  => __('Schedule Layout Controls', 'zeventra'),
        'id'     => 'zozo_schedule_layout_controls',
        'fields' => array(
            
            array(
                'id'          => 'zozo_schedule_slider_pagination',
                'type'        => 'toggle',
                'title'       => __('Enable Slider Pagination', 'zeventra'),
                'description' => __('Show or hide slider pagination dots.', 'zeventra'),
                'default'     => true,
                'on'          => __('Enable', 'zeventra'),
                'off'         => __('Disable', 'zeventra'),
            ),

            array(
                'id'          => 'zozo_schedule_slider_navigation',
                'type'        => 'toggle',
                'title'       => __('Enable Slider Navigation', 'zeventra'),
                'description' => __('Show or hide next and previous navigation arrows.', 'zeventra'),
                'default'     => true,
                'on'          => __('Enable', 'zeventra'),
                'off'         => __('Disable', 'zeventra'),
            ),

            array(
                'id'          => 'zozo_schedule_slider_autoplay',
                'type'        => 'toggle',
                'title'       => __('Enable Slider Autoplay', 'zeventra'),
                'description' => __('Enable or disable automatic slide transition.', 'zeventra'),
                'default'     => true,
                'on'          => __('Enable', 'zeventra'),
                'off'         => __('Disable', 'zeventra'),
            ),

            array(
                'id'          => 'zozo_schedule_slider_autoplay_delay',
                'type'        => 'slider',
                'title'       => __('Autoplay Delay (ms)', 'zeventra'),
                'description' => __('Controls autoplay slide transition delay in milliseconds.', 'zeventra'),
                'min'         => 1000,
                'max'         => 10000,
                'step'        => 500,
                'default'     => 4000,
                'required'    => array(
                    'zozo_schedule_slider_autoplay',
                    '=',
                    array('true')
                ),
            ),

        ),
    ));

Framework::zozo_eventbuilder_end_section();

Framework::zozo_eventbuilder_set_section(array(
    'title' => __('Organizer Settings', 'zeventra'),
    'id'    => 'zozo_organizer_events_display',
));
Framework::zozo_eventbuilder_sub_section(array(
    'title'  => __('Organizer Settings', 'zeventra'),
    'id'     => 'zozo_organizer_events_display_sub',
    'fields' => array(

        array(
            'id'          => 'zozo_organizers_rewrite_slug',
            'type'        => 'text',
            'title'       => __( 'Organizers URL Slug', 'zeventra' ),
            'description' => __( 'Customize the URL slug used for event organizers. After changing the slug, save the permalink settings to apply the new organizer URLs', 'zeventra' ),
            'default'     => 'organizer',
        ),

        array(
            'id'          => 'zozo_org_show_page_title',
            'type'        => 'toggle',
            'title'       => __('Enable Page Title', 'zeventra'),
            'default'     => true,
            'description' => __('Enable or disable the page title section on organizer pages.', 'zeventra'),
        ),

        array(
            'id'          => 'zozo_org_layout_width',
            'type'        => 'select',
            'title'       => __('Container Width', 'zeventra'),
            'description' => __('Choose organizer page layout width.', 'zeventra'),
            'choices'     => array(
                'boxed'     => __('Boxed', 'zeventra'),
                'fullwidth' => __('Full Width', 'zeventra'),
            ),
            'default'     => 'boxed',
        ),
        array(
            'id'          => 'zozo_organizer_section_order',
            'type'        => 'multicheck',
            'title'       => __('Organizer Page Layout', 'zeventra'),
            'description' => __('Choose which sections to display on the organizer page. Layout order is fixed.', 'zeventra'),
            'items'       => array(
                'org-thum'      => __('Organizer Thumbnail', 'zeventra'),
                'org-name'      => __('Organizer Name', 'zeventra'),
                'designation'   => __('Designation', 'zeventra'),
                'email'         => __('Organizer Email', 'zeventra'),
                'phone'         => __('Organizer Phone', 'zeventra'),
                'experience'    => __('Experience', 'zeventra'),
                'working_days'  => __('Working Days', 'zeventra'),
                'website'       => __('Organizer Website', 'zeventra'),
                'facebook'      => __('Facebook', 'zeventra'),
                'instagram'     => __('Instagram', 'zeventra'),
                'twitter'       => __('Twitter (X)', 'zeventra'),
                'linkedin'      => __('LinkedIn', 'zeventra'),
                'description'   => __('Organizer Description', 'zeventra'),
                'skills'        => __('Skills', 'zeventra'),
                'events'        => __('Events', 'zeventra'),
                'navigation'    => __('Navigation', 'zeventra'),
            ),
            'default'     => array(
                'org-thum',
                'org-name',
                'designation',
                'email',
                'phone',
                'experience',
                'working_days',
                'website',
                'facebook',
                'instagram',
                'twitter',
                'linkedin',
                'description',
                'skills',
                'events',
                'navigation',
            ),
        ),
        array(
            'id'          => 'zozo_org_sidebar_alignment',
            'type'        => 'select',
            'title'       => __('Sidebar Position', 'zeventra'),
            'description' => __('Choose where the organizer sidebar should appear.', 'zeventra'),
            'choices'     => array(
                'none'  => __('No Sidebar', 'zeventra'),
                'right' => __('Right Sidebar', 'zeventra'),
                'left'  => __('Left Sidebar', 'zeventra'),
            ),
            'default'     => 'none',
        ),
        array(
            'id'          => 'zozo_org_sidebar_right_widgets',
            'type'        => 'select',
            'title'       => __('Right Sidebar Widget', 'zeventra'),
            'description' => __('Select the widget area from Appearance → Widgets to display in the right sidebar.', 'zeventra'),
            'choices'     => function_exists( 'zozo_get_widget_area_choices' ) ? zozo_get_widget_area_choices() : array(),
            'default'     => 'zozo-event-right-sidebar',
            'required'    => array('zozo_org_sidebar_alignment', '=', array('right')),
        ),
        array(
            'id'          => 'zozo_org_sidebar_left_widgets',
            'type'        => 'select',
            'title'       => __('Left Sidebar Widget', 'zeventra'),
            'description' => __('Select the widget area from Appearance → Widgets to display in the left sidebar.', 'zeventra'),
            'choices'     => function_exists( 'zozo_get_widget_area_choices' ) ? zozo_get_widget_area_choices() : array(),
            'default'     => 'zozo-event-left-sidebar',
            'required'    => array('zozo_org_sidebar_alignment', '=', array('left')),
        ),
        array(
            'id'      => 'zozo_organizer_events_layout',
            'type'    => 'select',
            'title'   => __('Display Style', 'zeventra'),
            'description' => __('Choose how to show events for each Organizer realted events.', 'zeventra'),
            'choices' => array(
                'slider' => __('Slider', 'zeventra'),
                'grid'   => __('Grid', 'zeventra'),
            ),
            'default' => 'grid',
        ),
        array(
            'id'       => 'zozo_organizer_events_limit',
            'type'     => 'number',
            'title'    => __('Number of Events to Show', 'zeventra'),
            'min'      => 1,
            'max'      => 20,
            'step'     => 1,
            'default'  => 6,
        ),
        array(
            'id'       => 'zozo_organizer_slider_effect',
            'type'     => 'select',
            'title'    => __('Slide Effect', 'zeventra'),
            'choices'  => array(
                'slide'     => __('Slide', 'zeventra'),
                'fade'      => __('Fade', 'zeventra'),
                'coverflow' => __('Coverflow', 'zeventra'),
                'cube'      => __('Cube', 'zeventra'),
                'cards'     => __('Cards', 'zeventra'),
            ),
            'default'  => 'slide',
            'required' => array('zozo_organizer_events_layout', '=', array('slider')),
        ),
        array(
            'id'       => 'zozo_organizer_slider_autoplay',
            'type'     => 'toggle',
            'title'    => __('Enable Auto Slide', 'zeventra'),
            'default'  => false,
            'required' => array('zozo_organizer_events_layout', '=', array('slider')),
        ),
        array(
            'id'       => 'zozo_organizer_slider_pause_on_hover',
            'type'     => 'toggle',
            'title'    => __('Pause Autoplay on Hover', 'zeventra'),
            'default'  => false,
            'required' => array('zozo_organizer_slider_autoplay', '=', array('true')),
        ),
        array(
            'id'       => 'zozo_organizer_slider_autoplay_direction',
            'type'     => 'select',
            'title'    => __('Autoplay Direction', 'zeventra'),
            'choices'  => array(
                'next' => __('Forward', 'zeventra'),
                'prev' => __('Backward', 'zeventra'),
            ),
            'default'  => 'next',
            'required' => array('zozo_organizer_slider_autoplay', '=', array('true')),
        ),
        array(
            'id'       => 'zozo_organizer_slider_autoplay_delay',
            'type'     => 'number',
            'title'    => __('Autoplay Delay (ms)', 'zeventra'),
            'min'      => 1000,
            'max'      => 10000,
            'step'     => 500,
            'default'  => 3000,
            'required' => array('zozo_organizer_slider_autoplay', '=', array('true')),
        ),
        array(
            'id'       => 'zozo_organizer_grid_columns',
            'type'     => 'select',
            'title'    => __('Number of Columns', 'zeventra'),
            'choices'  => array(
                '2' => __('2 Columns', 'zeventra'),
                '3' => __('3 Columns', 'zeventra'),
                '4' => __('4 Columns', 'zeventra'),
            ),
            'default'  => '2',
            'required' => array('zozo_organizer_events_layout', '=', array('grid')),
        ),
    ),
));
Framework::zozo_eventbuilder_end_section();

Framework::zozo_eventbuilder_set_section(array(
    'title' => __('Speaker Settings', 'zeventra'),
    'id'    => 'zozo_speaker_events_display',
));

Framework::zozo_eventbuilder_sub_section(array(
    'title'  => __('Speaker Settings', 'zeventra'),
    'id'     => 'zozo_speaker_events_display_sub',
    'fields' => array(

        array(
            'id'          => 'zozo_speakers_rewrite_slug',
            'type'        => 'text',
            'title'       => __( 'Speakers URL Slug', 'zeventra' ),
            'description' => __( 'Customize the URL slug used for event speakers. After changing the slug, save the permalink settings to apply the new speaker URLs', 'zeventra' ),
            'default'     => 'speakers',
        ),
        array(
            'id'          => 'zozo_speaker_show_page_title',
            'type'        => 'toggle',
            'title'       => __('Enable Page Title', 'zeventra'),
            'default'     => true,
            'description' => __('Enable or disable the page title section on speaker pages.', 'zeventra'),
        ),
        array(
            'id'          => 'zozo_speaker_layout_width',
            'type'        => 'select',
            'title'       => __('Container Width', 'zeventra'),
            'description' => __('Choose speaker page layout width.', 'zeventra'),
            'choices'     => array(
                'boxed'     => __('Boxed', 'zeventra'),
                'fullwidth' => __('Full Width', 'zeventra'),
            ),
            'default'     => 'boxed',
        ),
        array(
            'id'          => 'zozo_speaker_section_order',
            'type'        => 'multicheck',
            'title'       => __('Speaker Page Layout', 'zeventra'),
            'description' => __('Choose which sections to display on the speaker page. Layout order is fixed.', 'zeventra'),
            'items'       => array(
                'image'            => __('Speaker Thumbnail', 'zeventra'),
                'designation'      => __('Designation', 'zeventra'),
                'title'            => __('Speaker Name', 'zeventra'),
                'description'      => __('Short Description', 'zeventra'),
                'website'          => __('Website', 'zeventra'),
                'social_share'     => __('Social Links', 'zeventra'),
                'email'            => __('Email', 'zeventra'),
                'phone'            => __('Phone', 'zeventra'),
                'experience'       => __('Experience', 'zeventra'),
                'language'         => __('Languages', 'zeventra'),
                'working_days'     => __('Working Days', 'zeventra'),
                'bio'              => __('Biography', 'zeventra'),
                'skills'           => __('Skills', 'zeventra'),
                'related_sessions' => __('Related Sessions', 'zeventra'),
                'navigation'       => __('Navigation', 'zeventra'),
            ),
            'default'     => array(
                'image',
                'designation',
                'title',
                'description',
                'website',
                'social_share',
                'email',
                'phone',
                'experience',
                'language',
                'working_days',
                'bio',
                'skills',
                'related_sessions',
                'navigation',
            ),
        ),
        array(
            'id'          => 'speaker_related_sessions_filter',
            'type'        => 'toggle',
            'title'       => __('Enable Filter', 'zeventra'),
            'description' => __('Display the Upcoming/Past/Sort filter.', 'zeventra'),
            'default'     => true,
        ),
        array(
            'id'          => 'speaker_related_sessions_pagination',
            'type'        => 'toggle',
            'title'       => __('Enable Pagination', 'zeventra'),
            'description' => __('Enable client-side pagination for the session list.', 'zeventra'),
            'default'     => true,
        ),
        array(
            'id'          => 'speaker_related_sessions_per_page',
            'type'        => 'number',
            'title'       => __('Sessions Per Page', 'zeventra'),
            'description' => __('Number of sessions displayed per page.', 'zeventra'),
            'default'     => 3,
            'min'         => 1,
            'max'         => 50,
            'step'        => 1,
            'required'    => array(
                'speaker_related_sessions_pagination',
                '=',
                array('true')
            ),
        ),
        array(
            'id'          => 'zozo_speaker_sidebar_alignment',
            'type'        => 'select',
            'title'       => __('Sidebar Position', 'zeventra'),
            'description' => __('Choose where the speaker sidebar should appear.', 'zeventra'),
            'choices'     => array(
                'none'  => __('No Sidebar', 'zeventra'),
                'right' => __('Right Sidebar', 'zeventra'),
                'left'  => __('Left Sidebar', 'zeventra'),
            ),
            'default'     => 'none',
        ),
        array(
            'id'          => 'zozo_speaker_sidebar_right_widgets',
            'type'        => 'select',
            'title'       => __('Right Sidebar Widget', 'zeventra'),
            'description' => __('Select the widget area from Appearance → Widgets to display in the right sidebar.', 'zeventra'),
            'choices'     => function_exists( 'zozo_get_widget_area_choices' ) ? zozo_get_widget_area_choices() : array(),
            'default'     => 'zozo-event-right-sidebar',
            'required'    => array('zozo_speaker_sidebar_alignment', '=', array('right')),
        ),
        array(
            'id'          => 'zozo_speaker_sidebar_left_widgets',
            'type'        => 'select',
            'title'       => __('Left Sidebar Widget', 'zeventra'),
            'description' => __('Select the widget area from Appearance → Widgets to display in the left sidebar.', 'zeventra'),
            'choices'     => function_exists( 'zozo_get_widget_area_choices' ) ? zozo_get_widget_area_choices() : array(),
            'default'     => 'zozo-event-left-sidebar',
            'required'    => array('zozo_speaker_sidebar_alignment', '=', array('left')),
        ),
    ),
));

Framework::zozo_eventbuilder_end_section();

Framework::zozo_eventbuilder_set_section(array(
    'title' => __('Location Settings', 'zeventra'),
    'id'    => 'zozo_location_events_display',
));
Framework::zozo_eventbuilder_sub_section(array(
    'title'  => __('Location Settings', 'zeventra'),
    'id'     => 'zozo_location_events_display_sub',
    'fields' => array(

        array(
            'id'          => 'zozo_locations_rewrite_slug',
            'type'        => 'text',
            'title'       => __( 'Location URL Slug', 'zeventra' ),
            'description' => __( 'Customize the URL slug used for event locations. After changing the slug, save the permalink settings to apply the new location URLs', 'zeventra' ),
            'default'     => 'location',
        ),
        array(
            'id'          => 'zozo_location_show_page_title',
            'type'        => 'toggle',
            'title'       => __('Enable Page Title', 'zeventra'),
            'default'     => true,
            'description' => __('Enable or disable the page title section on location pages.', 'zeventra'),
        ),
        array(
            'id'          => 'zozo_location_layout_width',
            'type'        => 'select',
            'title'       => __('Container Width', 'zeventra'),
            'description' => __('Choose location page layout width.', 'zeventra'),
            'choices'     => array(
                'boxed'     => __('Boxed', 'zeventra'),
                'fullwidth' => __('Full Width', 'zeventra'),
            ),
            'default'     => 'boxed',
        ),
        array(
            'id'          => 'zozo_location_section_order',
            'type'        => 'multicheck',
            'title'       => __('Location Page Layout', 'zeventra'),
            'description' => __('Choose which sections to display on the location page. Layout order is fixed.', 'zeventra'),
            'items'       => array(
                'title'        => __('Location Name', 'zeventra'),
                'description'  => __('Description', 'zeventra'),
                'image'        => __('Thumbnail', 'zeventra'),
                'city'         => __('City', 'zeventra'),
                'state'        => __('State', 'zeventra'),
                'country'      => __('Country', 'zeventra'),
                'google_map'   => __('Google Map', 'zeventra'),
                'events'       => __('Events', 'zeventra'),
                'navigation'   => __('Navigation', 'zeventra'),
            ),
            'default'     => array(
                'title',
                'description',
                'image',
                'city',
                'state',
                'country',
                'working_days',
                'google_map',
                'events',
                'navigation',
            ),
        ),
        array(
            'id'          => 'zozo_loc_sidebar_alignment',
            'type'        => 'select',
            'title'       => __('Sidebar Position', 'zeventra'),
            'description' => __('Choose where the location sidebar should appear.', 'zeventra'),
            'choices'     => array(
                'none'  => __('No Sidebar', 'zeventra'),
                'right' => __('Right Sidebar', 'zeventra'),
                'left'  => __('Left Sidebar', 'zeventra'),
            ),
            'default'     => 'right',
        ),
        array(
            'id'          => 'zozo_loc_sidebar_right_widgets',
            'type'        => 'select',
            'title'       => __('Right Sidebar Widget', 'zeventra'),
            'description' => __('Select the widget area from Appearance → Widgets to display in the right sidebar.', 'zeventra'),
            'choices'     => function_exists( 'zozo_get_widget_area_choices' ) ? zozo_get_widget_area_choices() : array(),
            'default'     => 'zozo-event-right-sidebar',
            'required'    => array('zozo_loc_sidebar_alignment', '=', array('right')),
        ),
        array(
            'id'          => 'zozo_loc_sidebar_left_widgets',
            'type'        => 'select',
            'title'       => __('Left Sidebar Widget', 'zeventra'),
            'description' => __('Select the widget area from Appearance → Widgets to display in the left sidebar.', 'zeventra'),
            'choices'     => function_exists( 'zozo_get_widget_area_choices' ) ? zozo_get_widget_area_choices() : array(),
            'default'     => 'zozo-event-left-sidebar',
            'required'    => array('zozo_loc_sidebar_alignment', '=', array('left')),
        ),
        array(
            'id'      => 'zozo_location_events_layout',
            'type'    => 'select',
            'title'   => __('Display Style', 'zeventra'),
            'description' => __('Choose how to show events for each Location realted events.', 'zeventra'),
            'choices' => array(
                'slider' => 'Slider',
                'grid'   => 'Grid',
            ),
            'default' => 'grid',
        ),
        array(
            'id'      => 'zozo_location_events_limit',
            'type'    => 'number',
            'title'   => __('Number of Events to Show', 'zeventra'),
            'min'     => 1,
            'max'     => 20,
            'step'    => 1,
            'default' => 6,
        ),
        array(
            'id'       => 'zozo_location_slider_autoplay',
            'type'     => 'toggle',
            'title'    => __('Enable Auto Slide', 'zeventra'),
            'default'  => false,
            'required' => array('zozo_location_events_layout', '=', array('slider')),
        ),
        array(
            'id'       => 'zozo_location_slider_pause_on_hover',
            'type'     => 'toggle',
            'title'    => __('Pause on Hover', 'zeventra'),
            'default'  => false,
            'required' => array('zozo_location_slider_autoplay', '=', array('true')),
        ),
        array(
            'id'       => 'zozo_location_slider_autoplay_direction',
            'type'     => 'select',
            'title'    => __('Autoplay Direction', 'zeventra'),
            'choices'  => array(
                'next' => __('Forward', 'zeventra'),
                'prev' => __('Backward', 'zeventra'),
            ),
            'default'  => 'next',
            'required' => array('zozo_location_slider_autoplay', '=', array('true')),
        ),
        array(
            'id'       => 'zozo_location_slider_effect',
            'type'     => 'select',
            'title'    => __('Slide Effect', 'zeventra'),
            'choices'  => array(
                'slide'     => __('Slide', 'zeventra'),
                'fade'      => __('Fade', 'zeventra'),
                'coverflow' => __('Coverflow', 'zeventra'),
                'flip'      => __('Flip', 'zeventra'),
                'cards'     => __('Cards', 'zeventra'),
            ),
            'default'  => 'slide',
            'required' => array('zozo_location_events_layout', '=', array('slider')),
        ),
        array(
            'id'       => 'zozo_location_slider_autoplay_delay',
            'type'     => 'number',
            'title'    => __('Autoplay Delay (ms)', 'zeventra'),
            'description' => __('Set the time between automatic slides in milliseconds.', 'zeventra'),
            'min'      => 1000,
            'max'      => 10000,
            'step'     => 500,
            'default'  => 3000,
            'required' => array('zozo_location_slider_autoplay', '=', array('true')),
        ),
        array(
            'id'       => 'zozo_location_grid_columns',
            'type'     => 'select',
            'title'    => __('Number of Columns', 'zeventra'),
            'choices'  => array(
                '2' => __('2 Columns', 'zeventra'),
                '3' => __('3 Columns', 'zeventra'),
                '4' => __('4 Columns', 'zeventra'),
            ),
            'default'  => '2',
            'required' => array('zozo_location_events_layout', '=', array('grid')),
        ),
    ),
));

Framework::zozo_eventbuilder_end_section();

Framework::zozo_eventbuilder_set_section(array(
    'title' => __('Event Tags Settings', 'zeventra'),
    'id'    => 'zozo_tags_profile',
));
Framework::zozo_eventbuilder_sub_section(array(
    'title'  => __('Event Tags Settings', 'zeventra'),
    'id'     => 'zozo_tags_profile_sub',
    'fields' => array(

        array(
            'id'          => 'zozo_tags_rewrite_slug',
            'type'        => 'text',
            'title'       => __('Event Tag URL Slug', 'zeventra'),
            'description' => __('Set the URL slug used for event tag pages. Example: event-tag. After changing the slug, save the permalink settings to apply the new tag URLs', 'zeventra'),
            'default'     => 'event-tag',
        ),
        array(
            'id'          => 'zozo_tags_show_page_title',
            'type'        => 'toggle',
            'title'       => __('Enable Page Title', 'zeventra'),
            'default'     => true,
            'description' => __('Enable or disable the page title section on event tag pages.', 'zeventra'),
        ),
        array(
            'id'      => 'zozo_tags_alignment',
            'type'    => 'select',
            'title'   => __('Tags Alignment', 'zeventra'),
            'choices' => array(
                'left'   => 'Left',
                'center' => 'Center',
                'right'  => 'Right',
            ),
            'default' => 'Left',
        ),
        array(
            'id'          => 'zozo_tag_section_order',
            'type'        => 'multicheck',
            'title'       => __('Tag Page Layout', 'zeventra'),
            'description' => __('Choose which sections to display on the tag page. Layout order is fixed.', 'zeventra'),
            'items'       => array(
                'tag-name'    => __('Tag Name', 'zeventra'),
                'tag-thum'    => __('Tag Thumbnail', 'zeventra'),
                'description' => __('Description', 'zeventra'),
                'event_count' => __('Event Count Badge', 'zeventra'),
                'events'      => __('Events', 'zeventra'),
                'navigation'  => __('Navigation', 'zeventra'),
            ),
            'default'     => array(
                'tag-name',
                'description',
                'event_count',
                'events',
                'navigation',
            ),
        ),
        array(
            'id'      => 'zozo_tags_events_layout',
            'type'    => 'select',
            'title'   => __('Display Style', 'zeventra'),
            'description' => __('Choose how to show events for each tag.', 'zeventra'),
            'choices' => array(
                'slider' => 'Slider',
                'grid'   => 'Grid',
            ),
            'default' => 'grid',
        ),
        array(
            'id'      => 'zozo_tags_events_limit',
            'type'    => 'number',
            'title'   => __('Number of Events to Show', 'zeventra'),
            'min'     => 1,
            'max'     => 20,
            'step'    => 1,
            'default' => 6,
        ),
        array(
            'id'       => 'zozo_tags_slider_autoplay',
            'type'     => 'toggle',
            'title'    => __('Enable Auto Slide', 'zeventra'),
            'default'  => false,
            'required' => array('zozo_tags_events_layout', '=', array('slider')),
        ),
        array(
            'id'       => 'zozo_tags_slider_autoplay_delay',
            'type'     => 'number',
            'title'    => __('Autoplay Delay (ms)', 'zeventra'),
            'description' => __('Set the time between automatic slides in milliseconds.', 'zeventra'),
            'min'      => 1000,
            'max'      => 10000,
            'step'     => 500,
            'default'  => 3000,
            'required' => array('zozo_tags_slider_autoplay', '=', array('true')),
        ),
        array(
            'id'       => 'zozo_tags_slider_pause_on_hover',
            'type'     => 'toggle',
            'title'    => __('Pause on Hover', 'zeventra'),
            'default'  => true,
            'required' => array('zozo_tags_slider_autoplay', '=', array('true')),
        ),
        array(
            'id'       => 'zozo_tags_slider_autoplay_direction',
            'type'     => 'select',
            'title'    => __('Autoplay Direction', 'zeventra'),
            'choices'  => array(
                'next' => __('Forward', 'zeventra'),
                'prev' => __('Backward', 'zeventra'),
            ),
            'default'  => 'next',
            'required' => array('zozo_tags_slider_autoplay', '=', array('true')),
        ),
        array(
            'id'       => 'zozo_tags_slider_effect',
            'type'     => 'select',
            'title'    => __('Slide Effect', 'zeventra'),
            'choices'  => array(
                'slide'     => __('Slide', 'zeventra'),
                'fade'      => __('Fade', 'zeventra'),
                'coverflow' => __('Coverflow', 'zeventra'),
                'flip'      => __('Flip', 'zeventra'),
                'cards'     => __('Cards', 'zeventra'),
            ),
            'default'  => 'slide',
            'required' => array('zozo_tags_events_layout', '=', array('slider')),
        ),
        array(
            'id'       => 'zozo_tags_grid_columns',
            'type'     => 'select',
            'title'    => __('Number of Columns', 'zeventra'),
            'choices'  => array(
                '2' => __('2 Columns', 'zeventra'),
                '3' => __('3 Columns', 'zeventra'),
                '4' => __('4 Columns', 'zeventra'),
            ),
            'default'  => '2',
            'required' => array('zozo_tags_events_layout', '=', array('grid')),
        ),
    ),
));
Framework::zozo_eventbuilder_end_section();

Framework::zozo_eventbuilder_set_section(array(
    'title' => __('Event Categories Settings', 'zeventra'),
    'id'    => 'zozo_categories_profile',
));
Framework::zozo_eventbuilder_sub_section(array(
    'title'  => __('Event Categories Settings', 'zeventra'),
    'id'     => 'zozo_categories_profile_sub',
    'fields' => array(

        array(
            'id'          => 'zozo_categories_rewrite_slug',
            'type'        => 'text',
            'title'       => __( 'Category URL Slug', 'zeventra' ),
            'description' => __( 'Set the URL slug used for event category pages. After changing the slug, save the permalink settings to apply the new categorie URLs', 'zeventra' ),
            'default'     => 'event-category',
        ),
        array(
            'id'          => 'zozo_categories_show_page_title',
            'type'        => 'toggle',
            'title'       => __('Enable Page Title', 'zeventra'),
            'default'     => true,
            'description' => __('Enable or disable the page title section on event category pages.', 'zeventra'),
        ),
        array(
            'id'      => 'zozo_categories_alignment',
            'type'    => 'select',
            'title'   => __('Categories Alignment', 'zeventra'),
            'choices' => array(
                'left'   => 'Left',
                'center' => 'Center',
                'right'  => 'Right',
            ),
            'default' => 'left',
        ),
        array(
            'id'          => 'zozo_category_section_order',
            'type'        => 'multicheck',
            'title'       => __('Category Page Layout', 'zeventra'),
            'description' => __('Choose which sections to display on the category page. Layout order is fixed.', 'zeventra'),
            'items'       => array(
                'cat-name'    => __('Category Name', 'zeventra'),
                'cat-thum'    => __('Category Thumbnail', 'zeventra'),
                'description' => __('Description', 'zeventra'),
                'event_count' => __('Event Count Badge', 'zeventra'),
                'events'      => __('Events', 'zeventra'),
                'navigation'  => __('Navigation', 'zeventra'),
            ),
            'default'     => array(
                'cat-name',
                'description',
                'event_count',
                'events',
                'navigation',
            ),
        ),
        array(
            'id'      => 'zozo_categories_events_layout',
            'type'    => 'select',
            'title'   => __('Display Style', 'zeventra'),
            'description' => __('Choose how to show events for each category.', 'zeventra'),
            'choices' => array(
                'slider' => 'Slider',
                'grid'   => 'Grid',
            ),
            'default' => 'grid',
        ),
        array(
            'id'      => 'zozo_categories_events_limit',
            'type'    => 'number',
            'title'   => __('Number of Events to Show', 'zeventra'),
            'min'     => 1,
            'max'     => 20,
            'step'    => 1,
            'default' => 6,
        ),
        array(
            'id'       => 'zozo_categories_slider_autoplay',
            'type'     => 'toggle',
            'title'    => __('Enable Auto Slide', 'zeventra'),
            'default'  => false,
            'required' => array('zozo_categories_events_layout', '=', array('slider')),
        ),
        array(
            'id'       => 'zozo_categories_slider_pause_on_hover',
            'type'     => 'toggle',
            'title'    => __('Pause on Hover', 'zeventra'),
            'default'  => true,
            'required' => array('zozo_categories_slider_autoplay', '=', array('true')),
        ),
        array(
            'id'       => 'zozo_categories_slider_autoplay_direction',
            'type'     => 'select',
            'title'    => __('Autoplay Direction', 'zeventra'),
            'choices'  => array(
                'next' => 'Forward',
                'prev' => 'Backward',
            ),
            'default'  => 'next',
            'required' => array('zozo_categories_slider_autoplay', '=', array('true')),
        ),
        array(
            'id'       => 'zozo_categories_slider_effect',
            'type'     => 'select',
            'title'    => __('Slide Effect', 'zeventra'),
            'choices'  => array(
                'slide'     => 'Slide',
                'fade'      => 'Fade',
                'coverflow' => 'Coverflow',
                'flip'      => 'Flip',
                'cards'     => 'Cards',
            ),
            'default'  => 'slide',
            'required' => array('zozo_categories_events_layout', '=', array('slider')),
        ),
        array(
            'id'       => 'zozo_categories_slider_autoplay_delay',
            'type'     => 'number',
            'title'    => __('Autoplay Delay (ms)', 'zeventra'),
            'description' => __('Set the time between automatic slides in milliseconds.', 'zeventra'),
            'min'      => 1000,
            'max'      => 10000,
            'step'     => 500,
            'default'  => 3000,
            'required' => array('zozo_categories_slider_autoplay', '=', array('true')),
        ),
        array(
            'id'       => 'zozo_categories_grid_columns',
            'type'     => 'select',
            'title'    => __('Number of Columns', 'zeventra'),
            'choices'  => array(
                '2' => __('2 Columns', 'zeventra'),
                '3' => __('3 Columns', 'zeventra'),
                '4' => __('4 Columns', 'zeventra'),
            ),
            'default'  => '2',
            'required' => array('zozo_categories_events_layout', '=', array('grid')),
        ),
    ),
));
Framework::zozo_eventbuilder_end_section();

Framework::zozo_eventbuilder_set_section(array(
    'title' => __('Event Labels Settings', 'zeventra'),
    'id'    => 'zozo_label_profile',
));
Framework::zozo_eventbuilder_sub_section(array(
    'title'  => __('Event Labels Settings', 'zeventra'),
    'id'     => 'zozo_label_profile_sub',
    'fields' => array(

        array(
            'id'          => 'zozo_labels_rewrite_slug',
            'type'        => 'text',
            'title'       => __( 'Label URL Slug', 'zeventra' ),
            'description' => __( 'Customize the URL slug used for event labels. After changing the slug, save the permalink settings to apply the new label URLs', 'zeventra' ),
            'default'     => 'event-label',
        ),
        array(
            'id'          => 'zozo_label_show_page_title',
            'type'        => 'toggle',
            'title'       => __('Enable Page Title', 'zeventra'),
            'default'     => true,
            'description' => __('Enable or disable the page title section on event label pages.', 'zeventra'),
        ),
        array(
            'id'      => 'zozo_label_alignment',
            'type'    => 'select',
            'title'   => __('Label Alignment', 'zeventra'),
            'choices' => array(
                'left'   => 'Left',
                'center' => 'Center',
                'right'  => 'Right',
            ),
            'default' => 'Left',
        ),
        array(
            'id'          => 'zozo_label_section_order',
            'type'        => 'multicheck',
            'title'       => __('Label Page Layout', 'zeventra'),
            'description' => __('Choose which sections to display on the label page. Layout order is fixed.', 'zeventra'),
            'items'       => array(
                'label-name'  => __('Label Name', 'zeventra'),
                'label-thum'  => __('Label Thumbnail', 'zeventra'),
                'description' => __('Description', 'zeventra'),
                'event_count' => __('Event Count Badge', 'zeventra'),
                'events'      => __('Events', 'zeventra'),
                'navigation'  => __('Navigation', 'zeventra'),
            ),
            'default'     => array(
                'label-name',
                'description',
                'event_count',
                'events',
                'navigation',
            ),
        ),
        array(
            'id'      => 'zozo_label_events_layout',
            'type'    => 'select',
            'title'   => __('Display Style', 'zeventra'),
            'description' => __('Choose how to show events for each label.', 'zeventra'),
            'choices' => array(
                'slider' => 'Slider',
                'grid'   => 'Grid',
            ),
            'default' => 'grid',
        ),
        array(
            'id'      => 'zozo_label_events_limit',
            'type'    => 'number',
            'title'   => __('Number of Events to Show', 'zeventra'),
            'min'     => 1,
            'max'     => 20,
            'step'    => 1,
            'default' => 6,
        ),
        array(
            'id'       => 'zozo_label_slider_autoplay',
            'type'     => 'toggle',
            'title'    => __('Enable Auto Slide', 'zeventra'),
            'default'  => false,
            'required' => array('zozo_label_events_layout', '=', array('slider')),
        ),
        array(
            'id'       => 'zozo_label_slider_pause_on_hover',
            'type'     => 'toggle',
            'title'    => __('Pause on Hover', 'zeventra'),
            'default'  => true,
            'required' => array('zozo_label_slider_autoplay', '=', array('true')),
        ),
        array(
            'id'       => 'zozo_label_slider_autoplay_direction',
            'type'     => 'select',
            'title'    => __('Autoplay Direction', 'zeventra'),
            'choices'  => array(
                'next' => 'Forward',
                'prev' => 'Backward',
            ),
            'default'  => 'next',
            'required' => array('zozo_label_slider_autoplay', '=', array('true')),
        ),
        array(
            'id'       => 'zozo_label_slider_effect',
            'type'     => 'select',
            'title'    => __('Slide Effect', 'zeventra'),
            'choices'  => array(
                'slide'     => 'Slide',
                'fade'      => 'Fade',
                'coverflow' => 'Coverflow',
                'flip'      => 'Flip',
                'cards'     => 'Cards',
            ),
            'default'  => 'slide',
            'required' => array('zozo_label_events_layout', '=', array('slider')),
        ),
        array(
            'id'       => 'zozo_label_slider_autoplay_delay',
            'type'     => 'number',
            'title'    => __('Autoplay Delay (ms)', 'zeventra'),
            'description' => __('Set the time between automatic slides in milliseconds.', 'zeventra'),
            'min'      => 1000,
            'max'      => 10000,
            'step'     => 500,
            'default'  => 3000,
            'required' => array('zozo_label_slider_autoplay', '=', array('true')),
        ),
        array(
            'id'       => 'zozo_label_grid_columns',
            'type'     => 'select',
            'title'    => __('Number of Columns', 'zeventra'),
            'choices'  => array(
                '2' => __('2 Columns', 'zeventra'),
                '3' => __('3 Columns', 'zeventra'),
                '4' => __('4 Columns', 'zeventra'),
            ),
            'default'  => '2',
            'required' => array('zozo_label_events_layout', '=', array('grid')),
        ),
    ),
));
Framework::zozo_eventbuilder_end_section();

/*............................................................................*/

Framework::zozo_eventbuilder_set_section(array(
    'title' => __('Schedule Single Settings', 'zeventra'),
    'id'    => 'zozo_schedule_settings',
));
Framework::zozo_eventbuilder_sub_section(array(
    'title'  => __('Schedule Layout Controls', 'zeventra'),
    'id'     => 'zozo_schedule_single_layout_controls',
    'fields' => array(

        array(
            'id'          => 'zozo_schedule_rewrite_slug',
            'type'        => 'text',
            'title'       => __( 'Schedule URL Slug', 'zeventra' ),
            'description' => __( 'Customize the URL slug used for event schedules. After changing the slug, save the permalink settings to apply the new schedule URLs', 'zeventra' ),
            'default'     => 'schedule',
        ),

        array(
            'id'          => 'zozo_single_schedule_slider_pagination',
            'type'        => 'toggle',
            'title'       => __('Enable Slider Pagination', 'zeventra'),
            'description' => __('Show or hide slider pagination dots.', 'zeventra'),
            'default'     => true,
            'on'          => __('Enable', 'zeventra'),
            'off'         => __('Disable', 'zeventra'),
        ),

        array(
            'id'          => 'zozo_single_schedule_slider_navigation',
            'type'        => 'toggle',
            'title'       => __('Enable Slider Navigation', 'zeventra'),
            'description' => __('Show or hide next and previous navigation arrows.', 'zeventra'),
            'default'     => true,
            'on'          => __('Enable', 'zeventra'),
            'off'         => __('Disable', 'zeventra'),
        ),

        array(
            'id'          => 'zozo_single_schedule_slider_autoplay',
            'type'        => 'toggle',
            'title'       => __('Enable Slider Autoplay', 'zeventra'),
            'description' => __('Enable or disable automatic slide transition.', 'zeventra'),
            'default'     => true,
            'on'          => __('Enable', 'zeventra'),
            'off'         => __('Disable', 'zeventra'),
        ),

        array(
            'id'          => 'zozo_single_schedule_slider_autoplay_delay',
            'type'        => 'slider',
            'title'       => __('Autoplay Delay (ms)', 'zeventra'),
            'description' => __('Controls autoplay slide transition delay in milliseconds.', 'zeventra'),
            'min'         => 1000,
            'max'         => 10000,
            'step'        => 500,
            'default'     => 4000,
            'required'    => array(
                'zozo_single_schedule_slider_autoplay',
                '=',
                array('true')
            ),
        ),

    ),
));
Framework::zozo_eventbuilder_end_section();

/*............................................................................*/

// Archive page setting 

Framework::zozo_eventbuilder_set_section(array(
    'title' => __('Event Taxonomy Archives', 'zeventra'),
    'id'    => 'event_taxonomy_archives',
));

Framework::zozo_eventbuilder_sub_section(array(
    'title'  => __('Event Taxonomy Archives', 'zeventra'),
    'id'     => 'event_taxonomy_archives_sub',
    'fields' => array(
        array(
            'id'      => 'zozo_taxonomy_events_layout',
            'type'    => 'select',
            'title'   => __('Archive Page Events Layout', 'zeventra'),
            'description' => __('Choose how to show events o Archive Page.', 'zeventra'),
            'choices' => array(
                'slider' => __('Slider', 'zeventra'),
                'grid'   => __('Grid', 'zeventra'),
            ),
            'default' => 'grid',
        ),
        array(
            'id'      => 'zozo_taxonomy_events_limit',
            'type'    => 'number',
            'title'   => __('Events Per Page', 'zeventra'),
            'default' => 6,
            'min'     => 1,
            'max'     => 50,
        ),
        array(
            'id'       => 'zozo_taxonomy_slider_autoplay',
            'type'     => 'toggle',
            'title'    => __('Enable Slider Autoplay', 'zeventra'),
            'default'  => true,
            'required' => array('zozo_taxonomy_events_layout', '=', array('slider')),
        ),
        array(
            'id'       => 'zozo_taxonomy_slider_autoplay_delay',
            'type'     => 'slider',
            'title'    => __('Autoplay Delay (ms)', 'zeventra'),
            'default'  => 3300,
            'min'      => 500,
            'max'      => 15000,
            'step'     => 100,
            'required' => array('zozo_taxonomy_slider_autoplay', '=', array('true')),
        ),
        array(
            'id'       => 'zozo_taxonomy_slider_effect',
            'type'     => 'select',
            'title'    => __('Slider Effect', 'zeventra'),
            'choices'  => array(
                'slide'     => __('Slide', 'zeventra'),
                'fade'      => __('Fade', 'zeventra'),
                'cube'      => __('Cube', 'zeventra'),
                'coverflow' => __('Coverflow', 'zeventra'),
                'flip'      => __('Flip', 'zeventra'),
            ),
            'default'  => 'slide',
            'required' => array('zozo_taxonomy_events_layout', '=', array('slider')),
            
        ),
        array(
            'id'       => 'zozo_taxonomy_slider_pause_on_hover',
            'type'     => 'toggle',
            'title'    => __('Pause on Hover', 'zeventra'),
            'default'  => true,
            'required' => array('zozo_taxonomy_slider_autoplay', '=', array('true')),
        ),
        array(
            'id'       => 'zozo_taxonomy_slider_autoplay_direction',
            'type'     => 'select',
            'title'    => __('Autoplay Direction', 'zeventra'),
            'choices'  => array(
                'next' => __('Forward', 'zeventra'),
                'prev' => __('Reverse', 'zeventra'),
            ),
            'default'  => 'next',
            'required' => array('zozo_taxonomy_slider_autoplay', '=', array('true')),
        ),
        array(
            'id'       => 'zozo_taxonomy_grid_item_size',
            'type'     => 'dimension',
            'title'    => __('Grid Item Size', 'zeventra'),
            'units'    => array('px','%'),
            'default'  => array('width'=>'300px','height'=>'auto'),
            'required' => array('zozo_taxonomy_events_layout', '=', array('grid')),
        ),
        array(
            'id'       => 'zozo_taxonomy_grid_columns',
            'type'     => 'select',
            'title'    => __('Grid Columns', 'zeventra'),
            'choices'  => array(
                '2' => __('2 Columns', 'zeventra'),
                '3' => __('3 Columns', 'zeventra'),
                '4' => __('4 Columns', 'zeventra'),
            ),
            'default' =>'2',
            'required' => array('zozo_taxonomy_events_layout', '=', array('grid')),
        ),
    ),
));
Framework::zozo_eventbuilder_end_section();


/*............................................................................*/

// Upload setting 

Framework::zozo_eventbuilder_set_section(array(
    'title' => __('Uploads Settings', 'zeventra'),
    'id'    => 'zozo_upload_settings',
));

Framework::zozo_eventbuilder_sub_section(array(
    'title'  => __('Uploads Settings', 'zeventra'),
    'id'     => 'zozo_upload_settings_sub',
    'fields' => array(
        array(
            'id'    => 'upload_info',
            'type'  => 'info',
            'title' => __('Event Docs Restrictions', 'zeventra'),
            'description' => __('Control maximum PDF size and how many PDF documents can be attached per event. Event Docs accept PDF files only.', 'zeventra'),
        ),
        array(
            'id'      => 'zozo_upload_max_size',
            'type'    => 'number',
            'title'   => __('Maximum File Size (MB)', 'zeventra'),
            'default' => 5,
            'min'     => 1,
            'max'     => 100,
        ),
        array(
            'id'      => 'zozo_max_files_per_upload',
            'type'    => 'number',
            'title'   => __('Max Files Allowed Per Upload', 'zeventra'),
            'default' => 5,
            'min'     => 1,
            'max'     => 50,
        ),
    ),
));

Framework::zozo_eventbuilder_end_section();

/*............................................................................*/

// Custome feild setting
Framework::zozo_eventbuilder_set_section(array(
    'title' => __('Custom Fields', 'zeventra'),
    'id'    => 'event_custom_fields_section',
));

Framework::zozo_eventbuilder_sub_section(array(
    'title'  => __('Custom Fields', 'zeventra'),
    'id'     => 'event_custom_fields_sub',
    'fields' => array(
        array(
            'id'      => 'enable_custom_fields',
            'type'    => 'toggle',
            'title'   => __('Enable Custom Fields Display', 'zeventra'),
            'description' => __('Turn ON to show custom fields on the front end.', 'zeventra'),
            'default' => false,
        ),
        array(
            'id'      => 'event_custom_fields_repeater',
            'type'    => 'repeater',
            'title'   => __('Event Custom Fields', 'zeventra'),
            'default' => array(),
            'options' => array(
                'text'      => __('Text', 'zeventra'),
                'textarea'  => __('Textarea', 'zeventra'),
                'checkbox'  => __('Checkbox', 'zeventra'),
                'url'       => __('Url', 'zeventra'),
                'date'      => __('Date', 'zeventra'),
            ),
            'required' => array( 'enable_custom_fields', '=', array( 'true' ) ),
        ),

    ),
));

Framework::zozo_eventbuilder_end_section();

/*............................................................................*/

Framework::zozo_eventbuilder_set_section( array(
	'title' => __( 'Page Templates', 'zeventra' ),
	'id'    => 'zozo_page_templates',
) );

Framework::zozo_eventbuilder_sub_section(
	array(
		'title'  => __( 'Booking Pages', 'zeventra' ),
		'id'     => 'zozo_booking_pages',
		'fields' => array(

			array(
				'id'          => 'zozo_page_templates_intro',
				'type'        => 'info',
				'title'       => __( 'Shortcode pages', 'zeventra' ),
				'description' => __( 'Assign published pages that contain the required shortcodes. Leave on automatic detection to use the newest matching page. RSVP, event listings, maps, and the user button embed anywhere and do not need a dedicated page here.', 'zeventra' ),
			),

			array(
				'id'          => 'zozo_booking_form_page',
				'type'        => 'select',
				'title'       => __( 'Booking Form Page', 'zeventra' ),
				'description' => class_exists( 'Zeventra_EB_Booking_Pages' )
					? Zeventra_EB_Booking_Pages::get_field_description(
						Zeventra_EB_Booking_Pages::SHORTCODE_BOOKING_FORM,
						__( 'Select the published page that contains [zozo_event_booking_form]. Leave on automatic detection to use the newest matching page.', 'zeventra' )
					)
					: __( 'Select the published page that contains [zozo_event_booking_form].', 'zeventra' ),
				'choices'     => class_exists( 'Zeventra_EB_Booking_Pages' )
					? Zeventra_EB_Booking_Pages::get_page_choices( Zeventra_EB_Booking_Pages::SHORTCODE_BOOKING_FORM )
					: array( '0' => __( 'Use automatic detection', 'zeventra' ) ),
				'default'     => '0',
			),

			array(
				'id'          => 'zozo_booking_payment_page',
				'type'        => 'select',
				'title'       => __( 'Payment Page', 'zeventra' ),
				'description' => class_exists( 'Zeventra_EB_Booking_Pages' )
					? Zeventra_EB_Booking_Pages::get_field_description(
						Zeventra_EB_Booking_Pages::SHORTCODE_PAYMENT,
						__( 'Select the published page that contains [zozo_event_payment]. Leave on automatic detection to use the newest matching page.', 'zeventra' )
					)
					: __( 'Select the published page that contains [zozo_event_payment].', 'zeventra' ),
				'choices'     => class_exists( 'Zeventra_EB_Booking_Pages' )
					? Zeventra_EB_Booking_Pages::get_page_choices( Zeventra_EB_Booking_Pages::SHORTCODE_PAYMENT )
					: array( '0' => __( 'Use automatic detection', 'zeventra' ) ),
				'default'     => '0',
			),

			array(
				'id'          => 'zozo_booking_success_page',
				'type'        => 'select',
				'title'       => __( 'Booking Confirmation Page', 'zeventra' ),
				'description' => class_exists( 'Zeventra_EB_Booking_Pages' )
					? Zeventra_EB_Booking_Pages::get_field_description(
						Zeventra_EB_Booking_Pages::SHORTCODE_SUCCESS,
						__( 'Select the published page that contains [zozo_payment_success]. Leave on automatic detection to use the newest matching page.', 'zeventra' )
					)
					: __( 'Select the published page that contains [zozo_payment_success].', 'zeventra' ),
				'choices'     => class_exists( 'Zeventra_EB_Booking_Pages' )
					? Zeventra_EB_Booking_Pages::get_page_choices( Zeventra_EB_Booking_Pages::SHORTCODE_SUCCESS )
					: array( '0' => __( 'Use automatic detection', 'zeventra' ) ),
				'default'     => '0',
			),

		),
	)
);

Framework::zozo_eventbuilder_sub_section(
	array(
		'title'  => __( 'Account Pages', 'zeventra' ),
		'id'     => 'zozo_account_pages',
		'fields' => array(

			array(
				'id'          => 'zozo_login_page',
				'type'        => 'select',
				'title'       => __( 'Login Page', 'zeventra' ),
				'description' => class_exists( 'Zeventra_EB_Booking_Pages' )
					? Zeventra_EB_Booking_Pages::get_field_description(
						Zeventra_EB_Booking_Pages::SHORTCODE_LOGIN,
						__( 'Select the published page that contains [zozo_login_form]. Leave on automatic detection to use a matching page, or WordPress login as a last resort.', 'zeventra' )
					)
					: __( 'Select the published page that contains [zozo_login_form].', 'zeventra' ),
				'choices'     => class_exists( 'Zeventra_EB_Booking_Pages' )
					? Zeventra_EB_Booking_Pages::get_page_choices( Zeventra_EB_Booking_Pages::SHORTCODE_LOGIN )
					: array( '0' => __( 'Use automatic detection', 'zeventra' ) ),
				'default'     => '0',
			),

			array(
				'id'          => 'zozo_register_page',
				'type'        => 'select',
				'title'       => __( 'Registration Page', 'zeventra' ),
				'description' => class_exists( 'Zeventra_EB_Booking_Pages' )
					? Zeventra_EB_Booking_Pages::get_field_description(
						Zeventra_EB_Booking_Pages::SHORTCODE_REGISTER,
						__( 'Select the published page that contains [zozo_register_form]. Leave on automatic detection to use a matching page, or WordPress registration as a last resort.', 'zeventra' )
					)
					: __( 'Select the published page that contains [zozo_register_form].', 'zeventra' ),
				'choices'     => class_exists( 'Zeventra_EB_Booking_Pages' )
					? Zeventra_EB_Booking_Pages::get_page_choices( Zeventra_EB_Booking_Pages::SHORTCODE_REGISTER )
					: array( '0' => __( 'Use automatic detection', 'zeventra' ) ),
				'default'     => '0',
			),

		),
	)
);

Framework::zozo_eventbuilder_sub_section(
	array(
		'title'  => __( 'Calendar Page', 'zeventra' ),
		'id'     => 'zozo_calendar_pages',
		'fields' => array(

			array(
				'id'          => 'zozo_full_calendar_page',
				'type'        => 'select',
				'title'       => __( 'Full Calendar Page', 'zeventra' ),
				'description' => class_exists( 'Zeventra_EB_Booking_Pages' )
					? Zeventra_EB_Booking_Pages::get_field_description(
						Zeventra_EB_Booking_Pages::SHORTCODE_FULL_CALENDAR,
						__( 'Select the published page that contains [event_builder_full_calendar] or [event_builder_full_calendar2]. Used by the “View Full Calendar” button on single events.', 'zeventra' )
					)
					: __( 'Select the published page that contains a Full Calendar shortcode.', 'zeventra' ),
				'choices'     => class_exists( 'Zeventra_EB_Booking_Pages' )
					? Zeventra_EB_Booking_Pages::get_page_choices( Zeventra_EB_Booking_Pages::SHORTCODE_FULL_CALENDAR )
					: array( '0' => __( 'Use automatic detection', 'zeventra' ) ),
				'default'     => '0',
			),

		),
	)
);

Framework::zozo_eventbuilder_sub_section(
	array(
		'title'  => __( 'Scan and Create', 'zeventra' ),
		'id'     => 'zozo_page_templates_actions',
		'fields' => array(

			array(
				'id'          => 'zozo_booking_pages_repair_info',
				'type'        => 'info',
				'title'       => __( 'Scan and repair', 'zeventra' ),
				'description' => class_exists( 'Zeventra_EB_Booking_Pages' )
					? Zeventra_EB_Booking_Pages::get_repair_field_description()
					: __( 'Scan published pages for Page Templates shortcodes. Unique matches can be assigned when a role has no valid explicit selection.', 'zeventra' ),
			),

			array(
				'id'          => 'zozo_page_templates_create_info',
				'type'        => 'info',
				'title'       => __( 'Create missing pages', 'zeventra' ),
				'description' => class_exists( 'Zeventra_EB_Booking_Pages' )
					? Zeventra_EB_Booking_Pages::get_create_field_description()
					: __( 'Create published pages for roles that have no matching page yet.', 'zeventra' ),
			),

		),
	)
);

Framework::zozo_eventbuilder_end_section();

/*............................................................................*/

Framework::zozo_eventbuilder_set_section(array(
    'title' => __('Payment Settings', 'zeventra'),
    'id'    => 'zozo_payment_settings',
));

Framework::zozo_eventbuilder_sub_section(array(
    'title'  => __('Currency Settings', 'zeventra'),
    'id'     => 'zozo_payment_currency_settings',
    'fields' => array(

        array(
            'id'      => 'dashboard_currency',
            'type'    => 'select',
            'title'   => __('Dashboard Currency', 'zeventra'),
            'choices' => array(
                'USD' => __( 'US Dollar ($)', 'zeventra' ),
                'EUR' => __( 'Euro (€)', 'zeventra' ),
                'GBP' => __( 'British Pound (£)', 'zeventra' ),
                'INR' => __( 'Indian Rupee (₹)', 'zeventra' ),
                'AUD' => __( 'Australian Dollar (A$)', 'zeventra' ),
                'CAD' => __( 'Canadian Dollar (C$)', 'zeventra' ),
            ),
            'default' => 'USD',
        ),

        array(
            'id'      => 'currency_position',
            'type'    => 'select',
            'title'   => __('Currency Position', 'zeventra'),
            'choices' => array(
                'left'        => __('Left ($99)', 'zeventra'),
                'right'       => __('Right (99$)', 'zeventra'),
                'left_space'  => __('Left with Space ($ 99)', 'zeventra'),
                'right_space' => __('Right with Space (99 $)', 'zeventra'),
            ),
            'default' => 'left',
        ),

        array(
            'id'      => 'usd_to_inr',
            'type'    => 'text',
            'title'   => __( 'USD → INR Rate', 'zeventra' ),
            'default' => '85',
        ),

        array(
            'id'      => 'usd_to_eur',
            'type'    => 'text',
            'title'   => __( 'USD → EUR Rate', 'zeventra' ),
            'default' => '0.92',
        ),

        array(
            'id'      => 'usd_to_gbp',
            'type'    => 'text',
            'title'   => __( 'USD → GBP Rate', 'zeventra' ),
            'default' => '0.79',
        ),

        array(
            'id'      => 'usd_to_aud',
            'type'    => 'text',
            'title'   => __( 'USD → AUD Rate', 'zeventra' ),
            'default' => '1.52',
        ),

        array(
            'id'      => 'usd_to_cad',
            'type'    => 'text',
            'title'   => __( 'USD → CAD Rate', 'zeventra' ),
            'default' => '1.36',
        ),

        array(
            'name'        => esc_html__( 'Refund Support Email', 'zeventra' ),
            'id'          => 'zozo_refund_email',
            'type'        => 'text',
            'default'     => get_option( 'admin_email' ),
            'placeholder' => esc_html__( 'support@example.com', 'zeventra' ),
            'description'        => esc_html__(
                'This email address will be displayed on purchaser and attendee tickets for refund and booking enquiries.',
                'zeventra'
            ),
        ),

        array(
            'name'        => esc_html__( 'Refund Support Phone', 'zeventra' ),
            'id'          => 'zozo_refund_phone',
            'type'        => 'text',
            'default'     => '',
            'placeholder' => esc_html__( '+1 234 567 8900', 'zeventra' ),
            'description'        => esc_html__(
                'This phone number will be displayed on purchaser and attendee tickets for refund and booking enquiries.',
                'zeventra'
            ),
        ),

    ),
));

Framework::zozo_eventbuilder_sub_section(

	array(
		'title'  => __( 'Payment Gateways', 'zeventra' ),
		'id'     => 'zozo_payment_gateways',
		'fields' => array(

			array(
				'id'      => 'enable_stripe',
				'type'    => 'toggle',
				'title'   => __( 'Enable Stripe', 'zeventra' ),
				'default' => true,
			),

			array(
				'id'       => 'stripe_publishable_key',
				'type'     => 'text',
				'title'    => __( 'Stripe Publishable Key', 'zeventra' ),
				'required' => array( 'enable_stripe', '=', array( 'true' ) ),
			),

			array(
				'id'           => 'stripe_secret_key',
				'type'         => 'password',
				'title'        => __( 'Stripe Secret Key', 'zeventra' ),
				'required'     => array( 'enable_stripe', '=', array( 'true' ) ),
			),

			array(
				'id'          => 'stripe_webhook_url_info',
				'type'        => 'info',
				'title'       => __( 'Stripe Webhook URL', 'zeventra' ),
				'description' => __(
					'Add this URL as a webhook endpoint in your Stripe Dashboard. New installations should use this canonical endpoint.',
					'zeventra'
				),
				'content'     => class_exists( 'Zeventra_EB_Stripe_Webhook' )
					? Zeventra_EB_Stripe_Webhook::get_webhook_url()
					: home_url( '/api/stripe/webhook/' ),
				'required'    => array( 'enable_stripe', '=', array( 'true' ) ),
			),

			array(
				'id'       => 'stripe_webhook_secret',
				'type'     => 'text',
				'title'    => __( 'Stripe Webhook Secret', 'zeventra' ),
				'required' => array( 'enable_stripe', '=', array( 'true' ) ),
			),

			array(
				'id'      => 'enable_manual_payment',
				'type'    => 'toggle',
				'title'   => __( 'Enable Manual Payment', 'zeventra' ),
				'default' => true,
			),

			array(
				'id'      => 'enable_paypal',
				'type'    => 'toggle',
				'title'   => __( 'Enable PayPal', 'zeventra' ),
				'default' => false,
			),

			array(
				'id'       => 'paypal_environment',
				'type'     => 'select',
				'title'    => __( 'PayPal Environment', 'zeventra' ),
				'choices'  => array(
					'sandbox' => __( 'Sandbox', 'zeventra' ),
					'live'    => __( 'Live', 'zeventra' ),
				),
				'default'  => 'sandbox',
				'required' => array( 'enable_paypal', '=', array( 'true' ) ),
			),

			array(
				'id'       => 'paypal_client_id',
				'type'     => 'text',
				'title'    => __( 'PayPal Client ID', 'zeventra' ),
				'required' => array( 'enable_paypal', '=', array( 'true' ) ),
			),

			array(
				'id'           => 'paypal_client_secret',
				'type'         => 'password',
				'title'        => __( 'PayPal Client Secret', 'zeventra' ),
				'required'     => array( 'enable_paypal', '=', array( 'true' ) ),
			),

			array(
				'id'          => 'paypal_webhook_url_info',
				'type'        => 'info',
				'title'       => __( 'PayPal Webhook URL', 'zeventra' ),
				'description' => __(
					'Add this URL as a webhook endpoint in your PayPal Developer Dashboard (Sandbox or Live matching the environment above). Subscribe to PAYMENT.CAPTURE.COMPLETED, PAYMENT.CAPTURE.DENIED, and PAYMENT.CAPTURE.REFUNDED.',
					'zeventra'
				),
				'content'     => class_exists( 'Zeventra_EB_PayPal_Webhook' )
					? Zeventra_EB_PayPal_Webhook::get_webhook_url()
					: home_url( '/api/paypal/webhook/' ),
				'required'    => array( 'enable_paypal', '=', array( 'true' ) ),
			),

			array(
				'id'       => 'paypal_webhook_id',
				'type'     => 'text',
				'title'    => __( 'PayPal Webhook ID', 'zeventra' ),
				'required' => array( 'enable_paypal', '=', array( 'true' ) ),
			),

		),
	)
);

Framework::zozo_eventbuilder_sub_section(
	array(
		'title'  => __( 'Booking Cleanup', 'zeventra' ),
		'id'     => 'zozo_booking_cleanup',
		'fields' => array(

			array(
				'id'          => 'cleanup_info',
				'type'        => 'info',
				'title'       => __( 'Manual cleanup only', 'zeventra' ),
				'description' => __(
					'Cleanup runs only when an administrator clicks Run Cleanup Now on the Booking Analytics Dashboard. No statuses delete bookings until you enable them below. Paid, refunded, and checked-in stay off by default.',
					'zeventra'
				),
			),

			array(
				'id'      => 'cleanup_mode',
				'type'    => 'select',
				'title'   => __( 'Cleanup Cutoff Mode', 'zeventra' ),
				'choices' => array(
					'days'  => __( 'Days', 'zeventra' ),
					'hours' => __( 'Hours', 'zeventra' ),
				),
				'default' => 'days',
			),

			array(
				'id'          => 'cleanup_days',
				'type'        => 'number',
				'title'       => __( 'Cleanup After (Days)', 'zeventra' ),
				'min'         => 1,
				'step'        => 1,
				'default'     => 1,
				'description' => __(
					'Bookings older than this many days may be eligible when a matching status toggle is enabled.',
					'zeventra'
				),
				'required'    => array( 'cleanup_mode', '=', array( 'days' ) ),
			),

			array(
				'id'          => 'cleanup_hours',
				'type'        => 'number',
				'title'       => __( 'Cleanup After (Hours)', 'zeventra' ),
				'min'         => 1,
				'step'        => 1,
				'default'     => 24,
				'description' => __(
					'Bookings older than this many hours may be eligible when a matching status toggle is enabled.',
					'zeventra'
				),
				'required'    => array( 'cleanup_mode', '=', array( 'hours' ) ),
			),

			array(
				'id'          => 'cleanup_cancelled',
				'type'        => 'toggle',
				'title'       => __( 'Delete Cancelled Bookings', 'zeventra' ),
				'default'     => false,
				'description' => __( 'Allow cleanup of cancelled bookings older than the cutoff.', 'zeventra' ),
			),

			array(
				'id'          => 'cleanup_pending',
				'type'        => 'toggle',
				'title'       => __( 'Delete Pending / Unpaid Bookings', 'zeventra' ),
				'default'     => false,
				'description' => __( 'Allow cleanup of pending or unpaid bookings older than the cutoff.', 'zeventra' ),
			),

			array(
				'id'          => 'cleanup_failed',
				'type'        => 'toggle',
				'title'       => __( 'Delete Failed Bookings', 'zeventra' ),
				'default'     => false,
				'description' => __( 'Allow cleanup of failed-payment bookings older than the cutoff.', 'zeventra' ),
			),

			array(
				'id'          => 'cleanup_paid',
				'type'        => 'toggle',
				'title'       => __( 'Delete Paid Bookings', 'zeventra' ),
				'default'     => false,
				'description' => __( 'Off by default. Enable only if you intentionally want paid bookings removed after the cutoff.', 'zeventra' ),
			),

			array(
				'id'          => 'cleanup_refunded',
				'type'        => 'toggle',
				'title'       => __( 'Delete Refunded Bookings', 'zeventra' ),
				'default'     => false,
				'description' => __( 'Off by default. Enable only if you intentionally want refunded bookings removed after the cutoff.', 'zeventra' ),
			),

			array(
				'id'          => 'cleanup_checkedin',
				'type'        => 'toggle',
				'title'       => __( 'Delete Checked-In Bookings', 'zeventra' ),
				'default'     => false,
				'description' => __( 'Off by default. Enable only if you intentionally want checked-in bookings removed after the cutoff.', 'zeventra' ),
			),

			array(
				'id'          => 'cleanup_ticket_pdf',
				'type'        => 'toggle',
				'title'       => __( 'Delete Ticket PDFs', 'zeventra' ),
				'default'     => false,
				'description' => __( 'When deleting an eligible booking, also remove its stored ticket PDF files.', 'zeventra' ),
			),

			array(
				'id'          => 'cleanup_qr',
				'type'        => 'toggle',
				'title'       => __( 'Delete QR Assets', 'zeventra' ),
				'default'     => false,
				'description' => __( 'When deleting an eligible booking, also remove stored QR image files.', 'zeventra' ),
			),

			array(
				'id'          => 'cleanup_attendee_pdf',
				'type'        => 'toggle',
				'title'       => __( 'Delete Attendee PDFs', 'zeventra' ),
				'default'     => false,
				'description' => __( 'When deleting an eligible booking, also remove attendee ticket PDF files.', 'zeventra' ),
			),

			array(
				'id'          => 'cleanup_uploads',
				'type'        => 'toggle',
				'title'       => __( 'Delete Booking Uploads', 'zeventra' ),
				'default'     => false,
				'description' => __( 'When deleting an eligible booking, also remove attachments parented to that booking.', 'zeventra' ),
			),

		),
	)
);

Framework::zozo_eventbuilder_end_section();