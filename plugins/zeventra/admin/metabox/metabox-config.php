<?php

use Zeventra\Admin\PluginOptions\Framework;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

Framework::zozo_eventbuilder_set_section( array(
	'title' => __( 'Event Information', 'zeventra' ),
	'id'    => 'zozo_event_datetime_section',
) );
Framework::zozo_eventbuilder_sub_section( array(
	'title'  => __( 'Event Information', 'zeventra' ),
	'id'     => 'zozo_event_datetime_sub',
	'fields' => array(
		array(
			'id'          => 'zozo_event_information_intro',
			'type'        => 'info',
			'title'       => __( 'Event Information', 'zeventra' ),
			'description' => __( 'Set the event status, dates, times, and color.', 'zeventra' ),
		),
		array(
			'id'          => 'zozo_start_date',
			'type'        => 'date',
			'title'       => __( 'Start Date', 'zeventra' ),
			'storage'     => 'post_meta',
			'meta_key'    => '_zozo_start_date',
			'default'     => '',
			'allow_empty' => true,
		),
		array(
			'id'          => 'zozo_end_date',
			'type'        => 'date',
			'title'       => __( 'End Date', 'zeventra' ),
			'storage'     => 'post_meta',
			'meta_key'    => '_zozo_end_date',
			'default'     => '',
			'allow_empty' => true,
		),
		array(
			'id'          => 'zozo_start_time',
			'type'        => 'time',
			'title'       => __( 'Start Time', 'zeventra' ),
			'storage'     => 'post_meta',
			'meta_key'    => '_zozo_start_time',
			'default'     => '',
			'allow_empty' => true,
		),
		array(
			'id'          => 'zozo_end_time',
			'type'        => 'time',
			'title'       => __( 'End Time', 'zeventra' ),
			'storage'     => 'post_meta',
			'meta_key'    => '_zozo_end_time',
			'default'     => '',
			'allow_empty' => true,
		),
		array(
			'id'          => 'zozo_event_color',
			'type'        => 'color',
			'title'       => __( 'Event Color', 'zeventra' ),
			'storage'     => 'post_meta',
			'meta_key'    => '_zozo_event_color',
			'default'     => '#2196f3',
			'allow_empty' => false,
		),
		array(
			'id'          => 'zozo_event_status',
			'type'        => 'select',
			'title'       => __( 'Event Status', 'zeventra' ),
			'storage'     => 'post_meta',
			'meta_key'    => '_zozo_event_status',
			'choices'     => array(
				'Schedule'     => __( 'Schedule', 'zeventra' ),
				'On Date'      => __( 'On Date', 'zeventra' ),
				'Postponed'    => __( 'Postponed', 'zeventra' ),
				'Cancelled'    => __( 'Cancelled', 'zeventra' ),
				'Moved Online' => __( 'Moved Online', 'zeventra' ),
			),
			'default'     => 'Schedule',
			'allow_empty' => false,
		),
	),
) );
Framework::zozo_eventbuilder_sub_section( array(
	'title'  => __( 'Recurring Schedule', 'zeventra' ),
	'id'     => 'zozo_event_repeating_sub',
	'fields' => array(
		array(
			'id'          => 'zozo_event_recurring_intro',
			'type'        => 'info',
			'title'       => __( 'Recurring Schedule', 'zeventra' ),
			'description' => __( 'Set whether this event repeats and choose how often it occurs.', 'zeventra' ),
		),
		array(
			'id'          => 'zozo_event_repeating',
			'type'        => 'select',
			'title'       => __( 'Repeat', 'zeventra' ),
			'storage'     => 'post_meta',
			'meta_key'    => '_zozo_event_repeating',
			'choices'     => array(
				''        => __( 'None', 'zeventra' ),
				'weekly'  => __( 'Weekly', 'zeventra' ),
				'monthly' => __( 'Monthly', 'zeventra' ),
				'yearly'  => __( 'Yearly', 'zeventra' ),
			),
			'default'     => '',
			'allow_empty' => true,
		),
		array(
			'id'          => 'zozo_event_repeat_every',
			'type'        => 'number',
			'title'       => __( 'Repeat every', 'zeventra' ),
			'description' => __( 'How often the event repeats. For example, 2 means every 2 weeks, months, or years. If each occurrence lasts longer than this interval, occurrences will overlap (you will see an advisory warning).', 'zeventra' ),
			'storage'     => 'post_meta',
			'meta_key'    => '_zozo_event_repeat_every',
			'min'         => 1,
			'step'        => 1,
			'default'     => 1,
			'allow_empty' => false,
			'required'    => array( 'zozo_event_repeating', '=', array( 'weekly', 'monthly', 'yearly' ) ),
		),
		array(
			'id'          => 'zozo_event_repeat_count',
			'type'        => 'number',
			'title'       => __( 'Number of occurrences', 'zeventra' ),
			'description' => __( 'Total occurrences including the first date. Leave empty for no count limit. If Repeat until is also set, the earlier limit stops the series.', 'zeventra' ),
			'storage'     => 'post_meta',
			'meta_key'    => '_zozo_event_repeat_count',
			'min'         => 1,
			'step'        => 1,
			'default'     => '',
			'allow_empty' => true,
			'placeholder' => __( 'Leave empty for unlimited', 'zeventra' ),
			'required'    => array( 'zozo_event_repeating', '=', array( 'weekly', 'monthly', 'yearly' ) ),
		),
		array(
			'id'          => 'zozo_event_repeat_until',
			'type'        => 'date',
			'title'       => __( 'Repeat until', 'zeventra' ),
			'description' => __( 'Inclusive last date an occurrence may start. Each occurrence keeps its original duration and may end after this date. Must be on or after the event start date. If a count is also set, the earlier limit stops the series. Leave empty for no date limit.', 'zeventra' ),
			'storage'     => 'post_meta',
			'meta_key'    => '_zozo_event_repeat_until',
			'default'     => '',
			'allow_empty' => true,
			'required'    => array( 'zozo_event_repeating', '=', array( 'weekly', 'monthly', 'yearly' ) ),
		),
	),
) );
Framework::zozo_eventbuilder_sub_section( array(
	'title'  => __( 'Gallery & Documents', 'zeventra' ),
	'id'     => 'zozo_event_media_sub',
	'fields' => array(
		array(
			'id'          => 'zozo_event_media_intro',
			'type'        => 'info',
			'title'       => __( 'Gallery & Documents', 'zeventra' ),
			'description' => __( 'Add photos and PDF documents that visitors can view or download.', 'zeventra' ),
		),
		array(
			'id'          => 'zozo_event_gallery',
			'type'        => 'event_gallery',
			'title'       => __( 'Event Gallery', 'zeventra' ),
			'description' => __( 'Add photos to showcase this event.', 'zeventra' ),
			'storage'     => 'post_meta',
			'meta_key'    => '_zozo_event_gallery',
			'default'     => array(),
			'allow_empty' => true,
		),
		array(
			'id'          => 'zozo_file_uploads',
			'type'        => 'event_files',
			'title'       => __( 'Event Docs', 'zeventra' ),
			'description' => __( 'Upload PDF documents related to this event.', 'zeventra' ),
			'storage'     => 'post_meta',
			'meta_key'    => '_zozo_file_uploads',
			'default'     => array(),
			'allow_empty' => true,
		),
	),
) );
Framework::zozo_eventbuilder_sub_section( array(
	'title'  => __( 'Additional Information', 'zeventra' ),
	'id'     => 'zozo_event_extra_data_sub',
	'fields' => array(
		array(
			'id'          => 'zozo_event_extra_data_intro',
			'type'        => 'info',
			'title'       => __( 'Additional Information', 'zeventra' ),
			'description' => __( 'Manage the extra details displayed for this event using the custom fields configured in plugin settings.', 'zeventra' ),
		),
		array(
			'id'    => 'zozo_event_extra_data',
			'type'  => 'event_extra_data',
			'title' => '',
		),
	),
) );
Framework::zozo_eventbuilder_end_section();

Framework::zozo_eventbuilder_set_section( array(
	'title' => __( 'Booking', 'zeventra' ),
	'id'    => 'zozo_event_booking_section',
) );
Framework::zozo_eventbuilder_sub_section( array(
	'title'  => __( 'Booking Settings', 'zeventra' ),
	'id'     => 'zozo_event_booking_sub',
	'fields' => array(
		array(
			'id'          => 'zozo_event_booking_intro',
			'type'        => 'info',
			'title'       => __( 'Booking Settings', 'zeventra' ),
			'description' => __( 'Control how visitors book this event, including availability, pricing, and booking dates.', 'zeventra' ),
		),
		array(
			'id'   => 'zozo_event_booking',
			'type' => 'event_booking',
		),
	),
) );
Framework::zozo_eventbuilder_sub_section( array(
	'title'  => __( 'Tickets & Check-in', 'zeventra' ),
	'id'     => 'zozo_event_ticket_sub',
	'fields' => array(
		array(
			'id'          => 'zozo_event_ticket_intro',
			'type'        => 'info',
			'title'       => __( 'Tickets & Check-in', 'zeventra' ),
			'description' => __( 'Configure ticket QR check-in and optional notes printed on attendee ticket PDFs.', 'zeventra' ),
		),
		array(
			'id'   => 'zozo_event_ticket',
			'type' => 'event_ticket',
		),
	),
) );
Framework::zozo_eventbuilder_sub_section( array(
	'title'  => __( 'RSVP', 'zeventra' ),
	'id'     => 'zozo_event_rsvp_sub',
	'fields' => array(
		array(
			'id'          => 'zozo_event_rsvp_intro',
			'type'        => 'info',
			'title'       => __( 'RSVP', 'zeventra' ),
			'description' => __( 'Collect Yes / Maybe / No responses independently of ticket bookings. Enable RSVP here, then place the RSVP Form section in Layout & Display (Event Page Sections) to choose where it appears.', 'zeventra' ),
		),
		array(
			'id'   => 'zozo_event_rsvp',
			'type' => 'event_rsvp',
		),
	),
) );
Framework::zozo_eventbuilder_end_section();

Framework::zozo_eventbuilder_set_section(array(
    'title' => __('Layout & Display', 'zeventra'),
    'id'    => 'zozo_event_layouts_section',
));
Framework::zozo_eventbuilder_sub_section(array(
    'title'  => __('Layout & Display', 'zeventra'),
    'id'     => 'zozo_event_single_sub',
    'fields' => array(
		array(
			'id'          => 'zozo_event_layout_intro',
			'type'        => 'info',
			'title'       => __( 'Layout & Display', 'zeventra' ),
			'description' => __( 'Choose how this event page looks and which layout options it uses.', 'zeventra' ),
		),
        array(
            'id'      => 'zozo_event_settings_option',
            'type'    => 'select',
            'title'   => __('Settings source', 'zeventra'),
            'description' => __('Use the plugin defaults or customize the layout for this event only.', 'zeventra'),
            'choices' => array(
                'default' => __('Default', 'zeventra'),
                'custom'  => __('Custom', 'zeventra'),
            ),
            'default' => 'default',
        ),
        array(
            'id'          => 'zozo_event_show_page_title',
            'type'        => 'toggle',
            'title'       => __('Show page title', 'zeventra'),
            'default'     => true,
            'description' => __('Show or hide the page title on this event page.', 'zeventra'),
            'required' => array('zozo_event_settings_option', '=', array('custom')),
        ),
        array(
			'id'          => 'zozo_layout_width',
			'type'        => 'select',
			'title'       => __( 'Content width', 'zeventra' ),
			'description' => __( 'Choose whether the main content area is boxed or full width. The header always spans the full page width.', 'zeventra' ),
			'choices'     => array(
				'boxed'     => __( 'Boxed', 'zeventra' ),
				'fullwidth' => __( 'Full Width', 'zeventra' ),
			),
			'default'     => 'boxed',
            'required' => array('zozo_event_settings_option', '=', array('custom')),
		),
        array(
			'id'          => 'zozo_event_header_items',
			'type'        => 'dragdrop',
			'title'       => __( 'Header items', 'zeventra' ),
			'description' => __( 'Choose and reorder the items shown in the event header.', 'zeventra' ),
			'default'     => array(
				'enabled'  => array(
					'gallery'   => __( 'Gallery', 'zeventra' ),
					'title'     => __( 'Title', 'zeventra' ),
					'thumbnail' => __( 'Featured Image', 'zeventra' ),
					'map'       => __( 'Location Map', 'zeventra' ),
				),
				'disabled' => array(
					'countdown'     => __( 'Countdown', 'zeventra' ),
					'meta_top'      => __( 'Top Meta', 'zeventra' ),
					'meta_bottom'   => __( 'Bottom Meta', 'zeventra' ),
					'event_actions' => __( 'Event Actions', 'zeventra' ),
				),
			),
            'required' => array('zozo_event_settings_option', '=', array('custom')),
		),
		array(
			'id'          => 'zozo_event_top_meta_items',
			'type'        => 'dragdrop',
			'title'       => __( 'Top meta items', 'zeventra' ),
			'description' => __( 'Choose which details appear in the header top meta area when Top Meta is enabled.', 'zeventra' ),
			'default'     => array(
				'left'     => array(
					'event_date' => __( 'Date', 'zeventra' ),
					'event_time' => __( 'Time', 'zeventra' ),
				),
				'right'    => array(
					'event_location' => __( 'Location', 'zeventra' ),
				),
				'disabled' => array(
					'event_status'     => __( 'Status', 'zeventra' ),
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
            'required' => array('zozo_event_settings_option', '=', array('custom')),
		),
		array(
			'id'          => 'zozo_event_bottom_meta_items',
			'type'        => 'dragdrop',
			'title'       => __( 'Bottom meta items', 'zeventra' ),
			'description' => __( 'Choose which details appear in the header bottom meta area when Bottom Meta is enabled.', 'zeventra' ),
			'default'     => array(
				'left'     => array(
					'event_date' => __( 'Date', 'zeventra' ),
					'event_time' => __( 'Time', 'zeventra' ),
				),
				'right'    => array(
					'event_location' => __( 'Location', 'zeventra' ),
				),
				'disabled' => array(
					'event_status'     => __( 'Status', 'zeventra' ),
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
            'required' => array('zozo_event_settings_option', '=', array('custom')),
		),
		array(
			'id'          => 'zozo_event_section_order',
			'type'        => 'dragdrop',
			'title'       => __( 'Page sections', 'zeventra' ),
			'description' => __( 'Reorder or hide the content sections shown below the event header.', 'zeventra' ),
			'default'     => array(
				'enabled'  => array(
					'event_labels' => __( 'Event Labels', 'zeventra' ),
					'excerpt'      => __( 'Description', 'zeventra' ),
					'details'      => __( 'Event Details', 'zeventra' ),
					'map'          => __( 'Location Map', 'zeventra' ),
					'booking'      => __( 'Booking', 'zeventra' ),
					'navigation'   => __( 'Navigation', 'zeventra' ),
				),
				'disabled' => array(
					'title'           => __( 'Event Title', 'zeventra' ),
					'featured'        => __( 'Featured Image', 'zeventra' ),
					'gallery'         => __( 'Gallery', 'zeventra' ),
					'custom'          => __( 'Custom Fields', 'zeventra' ),
					'event_countdown' => __( 'Event Countdown', 'zeventra' ),
					'speakers'        => __( 'Speakers', 'zeventra' ),
					'organizer'       => __( 'Organizer Details', 'zeventra' ),
					'location'        => __( 'Location Details', 'zeventra' ),
					'top_meta'        => __( 'Top Meta', 'zeventra' ),
					'bottom_meta'     => __( 'Bottom Meta', 'zeventra' ),
                    'event_schedule_list'   => __( 'Event Schedule List', 'zeventra' ),
					'event_schedule_tabs'   => __( 'Event Schedule Tabs', 'zeventra' ),
					'event_schedule_slider' => __( 'Event Schedule Slider', 'zeventra' ),
					'rsvp'            => __( 'RSVP Form', 'zeventra' ),
				),
			),
            'required' => array('zozo_event_settings_option', '=', array('custom')),
		),
		array(
			'id'          => 'zozo_event_details_items',
			'type'        => 'dragdrop',
			'title'       => __( 'Event details fields', 'zeventra' ),
			'description' => __( 'Choose which event details are shown and set their display order.', 'zeventra' ),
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
            'required' => array('zozo_event_settings_option', '=', array('custom')),
		),
		array(
			'id'          => 'zozo_sidebar_alignment',
			'type'        => 'select',
			'title'       => __( 'Sidebar layout', 'zeventra' ),
			'description' => __( 'Choose whether this event page shows a sidebar and on which side.', 'zeventra' ),
			'choices'     => array(
				'none'  => __( 'No Sidebar', 'zeventra' ),
				'right' => __( 'Right Sidebar', 'zeventra' ),
				'left'  => __( 'Left Sidebar', 'zeventra' ),
				'both'  => __( 'Both Sidebars', 'zeventra' ),
			),
			'default'     => 'none',
            'required' => array('zozo_event_settings_option', '=', array('custom')),
		),
		array(
			'id'          => 'zozo_sidebar_right_widgets',
			'type'        => 'select',
			'title'       => __( 'Right sidebar widgets', 'zeventra' ),
			'description' => __( 'Choose the widget area shown in the right sidebar.', 'zeventra' ),
			'choices'     => function_exists( 'zozo_get_widget_area_choices' ) ? zozo_get_widget_area_choices() : array(),
			'default'     => 'zozo-event-right-sidebar',
			'required'    => array( 'zozo_sidebar_alignment', '=', array( 'right', 'both' ) ),
		),
        array(
			'id'          => 'zozo_sidebar_left_widgets',
			'type'        => 'select',
			'title'       => __( 'Left sidebar widgets', 'zeventra' ),
			'description' => __( 'Choose the widget area shown in the left sidebar.', 'zeventra' ),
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
			'id'          => 'zozo_related_events_intro',
			'type'        => 'info',
			'title'       => __( 'Related Events', 'zeventra' ),
			'description' => __( 'Related Events render at the bottom of the single-event page. The plugin-level setting is the master switch; Custom lets you override matching and layout for this event.', 'zeventra' ),
		),

        array(
            'id'          => 'zozo_related_event_settings_option',
            'type'        => 'select',
            'title'       => __( 'Settings source', 'zeventra' ),
            'description' => __( 'Use plugin defaults, or customize Related Events for this event only.', 'zeventra' ),
            'choices'     => array(
                'default' => __( 'Plugin Defaults', 'zeventra' ),
                'custom'  => __( 'Custom', 'zeventra' ),
            ),
            'default'     => 'default',
        ),

		array(
			'id'          => 'zozo_enable_related_events',
			'type'        => 'toggle',
			'title'       => __( 'Enable Related Events', 'zeventra' ),
			'description' => __( 'Show related events at the bottom of this event page. Requires Related Events to also be enabled in plugin settings.', 'zeventra' ),
			'storage'     => 'post_meta',
			'meta_key'    => '_zozo_enable_related_events',
			'default'     => false,
			'allow_empty' => false,
			'required'    => array( 'zozo_related_event_settings_option', '=', array( 'custom' ) ),
		),

        array(
            'id'          => 'zozo_single_related_events_by',
            'type'        => 'select',
            'title'       => __('Match related events by', 'zeventra'),
            'description' => __('Choose how related events are selected.', 'zeventra'),
            'choices'     => array(
                'category'  => __('Category', 'zeventra'),
                'tag'       => __('Tag', 'zeventra'),
                'label'     => __('Label', 'zeventra'),
                'organizer' => __('Organizer', 'zeventra'),
                'location'  => __('Location', 'zeventra'),
                'all'       => __('All Taxonomies', 'zeventra'),
            ),
            
            'default'     => 'category',
            'required'    => array( 'zozo_enable_related_events', '=', array( 'true' ) ),
        ),
        array(
            'id'          => 'zozo_single_related_events_count',
            'type'        => 'slider',
            'title'       => __('Number of related events', 'zeventra'),
            'min'         => 2,
            'max'         => 12,
            'step'        => 1,
            'default'     => 3,
            'required'    => array( 'zozo_enable_related_events', '=', array( 'true' ) ),
        ),
        array(
            'id'      => 'zozo_single_related_events_orderby',
            'type'    => 'select',
            'title'   => __('Order by', 'zeventra'),
            'choices' => array(
                'date'       => __('Date', 'zeventra'),
                'title'      => __('Title', 'zeventra'),
                'rand'       => __('Random', 'zeventra'),
                'menu_order' => __('Menu Order', 'zeventra'),
            ),
            'default' => 'date',
            'required' => array( 'zozo_enable_related_events', '=', array( 'true' ) ),
        ),
        array(
            'id'       => 'zozo_related_events_layout',
            'type'     => 'select',
            'title'    => __('Layout', 'zeventra'),
            'description' => __('Display related events in a grid or slider.', 'zeventra'),
            'choices'  => array(
                'grid'   => __('Grid', 'zeventra'),
                'slider' => __('Slider', 'zeventra'),
            ),
            'default'  => 'grid',
            'required' => array( 'zozo_enable_related_events', '=', array( 'true' ) ),
        ),
        array(
            'id'       => 'zozo_related_events_columns',
            'type'     => 'select',
            'title'    => __('Grid columns', 'zeventra'),
            'choices'  => array(
                '2' => __('2 Columns', 'zeventra'),
                '3' => __('3 Columns', 'zeventra'),
                '4' => __('4 Columns', 'zeventra'),
            ),
            'default'  => '3',
            'required' => array(
                'zozo_related_events_layout',
                '=',
                array( 'grid' ),
            ),
        ),
        array(
            'id'       => 'zozo_related_slider_autoplay',
            'type'     => 'toggle',
            'title'    => __('Slider autoplay', 'zeventra'),
            'description' => __('Automatically advance slides in the related events slider.', 'zeventra'),
            'default'  => true,
            'on'       => __('Enable', 'zeventra'),
            'off'      => __('Disable', 'zeventra'),
            'required' => array(
                'zozo_related_events_layout',
                '=',
                array( 'slider' ),
            )
        ),

        array(
            'id'       => 'zozo_related_slider_delay',
            'type'     => 'slider',
            'title'    => __('Autoplay delay', 'zeventra'),
            'description' => __('Time between slides in milliseconds.', 'zeventra'),
            'min'      => 1000,
            'max'      => 10000,
            'step'     => 500,
            'default'  => 4000,
            'required' => array(
                'zozo_related_slider_autoplay',
                '=',
                array( 'true' ),
            ),
        ),

        array(
            'id'       => 'zozo_related_slider_navigation',
            'type'     => 'toggle',
            'title'    => __('Show navigation arrows', 'zeventra'),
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
            'title'    => __('Show pagination', 'zeventra'),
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
            'title'    => __('Slider effect', 'zeventra'),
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

Framework::zozo_eventbuilder_end_section();